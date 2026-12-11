<?php
declare(strict_types=1);

// Tear model tests drive the real app through this file. One JSON action comes in on stdin and one JSON reply goes out on stdout.
// Every call is its own PHP process, so two actions in one Tear round overlap in SQL Server for real (the PHP built-in
// server handles one request at a time per port, so parallel HTTP calls could not overlap).
// Needs the same environment as the e2e tests (scripts/dev-env.ps1). Data it makes: tear-*@example.test guests, the inactive
// "Tear Lab (test)" room type in Booking, rooms named Z<hex> in Room Operations, payments whose booking id starts with 7ea40000-.
// Every model deletes what it made when a trial ends. After a run that was killed halfway, sweep everything with:
//   echo {"op":"cleanupAll"} | php tests/tear/act.php
// Nothing here touches src/.
require dirname(__DIR__) . '/e2e/lib.php';

use Booking\BookingRepository;
use Booking\BookingWorkflow;
use Booking\InventoryAllocator;
use Lib\ApiException;
use Lib\Db;
use Lib\Dates;
use Lib\InsufficientStock;
use Lib\Uuid;

const TEAR_TYPE_ID = '7ea40000-0000-4000-8000-0000000000aa';
const TEAR_ACCOUNT = '7ea40000-0000-4000-8000-000000000001';
const TEAR_STAFF = '7ea40000-0000-4000-8000-000000000002';

function out(mixed $v): never
{
    echo json_encode($v, JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

/** @return list<array> */
function rows(string $svc, string $sql, array $args = []): array
{
    $st = admin($svc)->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function exec1(string $svc, string $sql, array $args = []): int
{
    $st = admin($svc)->prepare($sql);
    $st->execute($args);
    return $st->rowCount();
}

/** Calls the private service the way the portal does: pair credential, optional signed user, optional raw body and extra headers. */
function http(string $svc, string $method, string $path, ?array $user, ?string $body, ?string $idem = null, array $extra = []): array
{
    $h = array_merge(Lib\ServiceAuth::headers('portal', $svc, $user, $idem), $extra);
    [$s, $t] = Lib\Http::call($method, svcUrl($svc) . $path, $h, $body, 30);
    $d = json_decode($t, true);
    return ['status' => $s, 'body' => is_array($d) ? $d : $t];
}

/**
 * Run one call in a transaction and, before it commits, take the Tear reservations' new events out of the stack's hands.
 * $deliver: handlers whose copy is marked delivered (Portal, Room Operations: reports, e-mails, arrivals must never see test events).
 * $hold: handlers whose copy waits for this test's own delivery (see deliverMoneyEvents): pushed an hour ahead so the job loop (every 2 s) skips it.
 * Doing this after the commit left a gap of a few milliseconds in which the job loop could win.
 * $ids says which reservations the call touched (given the call's result); only their events are changed, so two overlapping calls never wait on each other.
 */
function quiet(PDO $pdo, callable $fn, callable $ids, array $deliver = ['roomops', 'portal', 'billing', 'booking'], array $hold = []): mixed
{
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $mine = array_values(array_filter($ids($r), fn ($i) => is_string($i) && Uuid::isValid($i)));
        if ($mine) {
            $marks = implode(',', array_fill(0, count($mine), '?'));
            foreach ([[$deliver, "SET status = N'DELIVERED', delivered_at = SYSUTCDATETIME()"], [$hold, 'SET next_attempt_at = DATEADD(HOUR, 1, SYSUTCDATETIME())']] as [$handlers, $set]) {
                if ($handlers) {
                    $st = $pdo->prepare("UPDATE d {$set} FROM outbox_delivery d JOIN outbox o ON o.event_id = d.event_id
                        WHERE d.status = N'PENDING' AND d.handler_name IN ('" . implode("','", $handlers) . "') AND o.correlation_id IN ({$marks})");
                    $st->execute($mine);
                }
            }
        }
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Deliver, in this process, the Billing <-> Booking events of these reservations that quiet() held back. Booking's copy runs the real workflow
 * (inside quiet(), so the events it makes for Portal and Room Operations are taken out of the job loop's reach too); Billing's copy goes over HTTP.
 * Portal and Room Operations never get anything. Returns how many deliveries are still waiting.
 */
function deliverMoneyEvents(array $ids): int
{
    $ids = array_values(array_filter($ids, fn ($i) => is_string($i) && Uuid::isValid($i)));
    if (!$ids) {
        return 0;
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $left = 0;
    foreach (['billing', 'booking'] as $svc) {
        $pdo = Db::connect(strtoupper($svc));
        $st = $pdo->prepare("SELECT d.event_id, d.handler_name, o.payload FROM outbox_delivery d JOIN outbox o ON o.event_id = d.event_id
            WHERE d.status = N'PENDING' AND d.handler_name IN (N'booking', N'billing') AND o.correlation_id IN ({$marks}) ORDER BY o.created_at");
        $st->execute($ids);
        foreach ($st->fetchAll() as $row) {
            $e = json_decode((string) $row['payload'], true);
            $ok = false;
            try {
                if ($row['handler_name'] === 'booking') {
                    [$wf, , , $bpdo] = workflow();
                    $d = $e['data'];
                    $apply = match ($e['eventType']) {   // what Booking's /internal/events does
                        'PaymentCaptured' => fn () => $wf->onPaymentCaptured($d, is_string($e['occurredAt'] ?? null) ? $e['occurredAt'] : null),
                        'StayCheckedIn' => fn () => $wf->onStay('CHECKED_IN', (string) $d['reservationId']),
                        'StayCheckedOut' => fn () => $wf->onStay('CHECKED_OUT', (string) $d['reservationId']),
                        default => static function (): void {
                        },
                    };
                    quiet($bpdo, fn () => Lib\Inbox::once($bpdo, $e['eventId'], $apply), fn () => [$d['reservationId'] ?? ''], ['roomops', 'portal'], ['billing']);
                    $ok = true;
                } else {
                    [$status] = Lib\Http::call('POST', Lib\Routing::url('billing') . '/internal/events', Lib\ServiceAuth::headers($svc, 'billing'), (string) $row['payload'], 10);
                    $ok = $status >= 200 && $status < 300;
                }
            } catch (Throwable) {
                $ok = false;
            }
            if ($ok) {
                $pdo->prepare("UPDATE outbox_delivery SET status = N'DELIVERED', delivered_at = SYSUTCDATETIME() WHERE event_id = ? AND handler_name = ?")->execute([$row['event_id'], $row['handler_name']]);
            } else {
                $left++;
            }
        }
    }
    return $left;
}

/**
 * Undo what Portal did with Tear events that reached it (it adds them to today's report and queues e-mails). Normally nothing did; this is the
 * safety net for the refund model, whose approvals cannot run in one transaction (that would hide the race they test).
 * @param list<array{eventId:string,eventType:string,data:array}> $events
 */
function repairPortal(array $events): void
{
    $portal = admin('portal');
    $column = ['ReservationConfirmed' => 'confirmed', 'ReservationCancelled' => 'cancelled', 'PaymentCaptured' => 'revenue_minor', 'RefundCompleted' => 'refunded_minor', 'StayCheckedIn' => 'check_ins', 'StayCheckedOut' => 'check_outs'];
    foreach ($events as $e) {
        $seen = $portal->prepare('SELECT 1 FROM inbox WHERE event_id = ?');
        $seen->execute([$e['eventId']]);
        if ($seen->fetchColumn() === false || !isset($column[$e['eventType']])) {
            continue;
        }
        $col = $column[$e['eventType']];
        $n = in_array($col, ['revenue_minor', 'refunded_minor'], true) ? (int) ($e['data']['amountMinor'] ?? 0) : 1;
        $portal->prepare("UPDATE report_daily SET {$col} = CASE WHEN {$col} >= ? THEN {$col} - ? ELSE 0 END WHERE day = ?")->execute([$n, $n, Dates::manilaToday()]);
        $portal->prepare('DELETE FROM inbox WHERE event_id = ?')->execute([$e['eventId']]);
        $rid = (string) ($e['data']['reservationId'] ?? '');
        $portal->prepare('DELETE FROM email_log WHERE job_id IN (SELECT job_id FROM notification_job WHERE reservation_id = ?)')->execute([$rid]);
        $portal->prepare('DELETE FROM notification_job WHERE reservation_id = ?')->execute([$rid]);
    }
}

/** The events (with their data) in one service's outbox for the reservations selected by $where (a SQL condition on correlation_id). */
function eventsOf(string $svc, string $where, array $args = []): array
{
    return array_map(fn ($r) => ['eventId' => $r['event_id'], 'eventType' => $r['event_type']] + ['data' => json_decode((string) $r['payload'], true)['data'] ?? []],
        rows($svc, "SELECT event_id, event_type, payload FROM outbox WHERE {$where}", $args));
}
function workflow(): array
{
    $pdo = Db::connect('BOOKING');
    $repo = new BookingRepository($pdo);
    $inv = new InventoryAllocator($pdo);
    return [new BookingWorkflow($pdo, $repo, $inv), $inv, $repo, $pdo];
}

/** Billing / Booking / Room Operations rows of these money-flow reservations, then the Tear guest and every audit row of the Tear actors. */
function purgeMoney(array $ids): void
{
    $ids = array_values(array_filter($ids, fn ($i) => is_string($i) && Uuid::isValid($i)));
    if ($ids) {
        $in = "'" . implode("','", $ids) . "'";
        repairPortal([...eventsOf('billing', "correlation_id IN ({$in})"), ...eventsOf('booking', "correlation_id IN ({$in})")]);
        exec1('billing', "DELETE FROM audit_log WHERE target_type = N'refund' AND target_id IN (SELECT r.refund_id FROM refund r JOIN payment p ON p.payment_id = r.payment_id WHERE p.reservation_id IN ({$in}))");
        exec1('billing', "DELETE FROM audit_log WHERE target_id IN ({$in})");
        exec1('billing', "DELETE FROM refund WHERE payment_id IN (SELECT payment_id FROM payment WHERE reservation_id IN ({$in}))");
        exec1('billing', "DELETE FROM outbox_delivery WHERE event_id IN (SELECT event_id FROM outbox WHERE correlation_id IN ({$in}))");
        exec1('billing', "DELETE FROM outbox WHERE correlation_id IN ({$in})");
        exec1('billing', "DELETE FROM payment WHERE reservation_id IN ({$in})");
        exec1('billing', "DELETE FROM checkout_session WHERE reservation_id IN ({$in})");
        exec1('booking', "DELETE FROM outbox_delivery WHERE event_id IN (SELECT event_id FROM outbox WHERE correlation_id IN ({$in}))");
        exec1('booking', "DELETE FROM outbox WHERE correlation_id IN ({$in})");
        exec1('booking', "DELETE FROM allocation WHERE reservation_id IN ({$in})");
        exec1('booking', "DELETE FROM reservation WHERE reservation_id IN ({$in})");
        exec1('roomops', "DELETE FROM arrival WHERE reservation_id IN ({$in})");
    }
    exec1('billing', "DELETE FROM idempotency_key WHERE caller LIKE N'7ea40000%'");
    exec1('billing', "DELETE FROM audit_log WHERE actor_id LIKE N'7ea40000%'");
    exec1('booking', "DELETE FROM inventory_night WHERE room_type_id IN (SELECT room_type_id FROM room_type WHERE name = N'Standard') AND stay_date >= '2031-01-01' AND stay_date < '2031-02-01'");
    exec1('booking', "DELETE FROM idempotency_key WHERE caller LIKE N'7ea40000%'");
    exec1('booking', "DELETE FROM audit_log WHERE actor_id LIKE N'7ea40000%'");
    purgeGuest();
}

/** The Tear guest, once nothing refers to it. */
function purgeGuest(): void
{
    exec1('booking', "DELETE FROM guest WHERE (account_id = ? OR email LIKE N'tear-%@example.test') AND NOT EXISTS (SELECT 1 FROM reservation r WHERE r.guest_id = guest.guest_id)", [TEAR_ACCOUNT]);
}

/** Everything the booking model made: its room type with nights, reservations, events and audit rows, then the Tear guest. */
function purgeBooking(): void
{
    $ids = "SELECT reservation_id FROM reservation WHERE room_type_id = ?";
    repairPortal(eventsOf('booking', "correlation_id IN ({$ids})", [TEAR_TYPE_ID]));
    exec1('booking', "DELETE FROM outbox_delivery WHERE event_id IN (SELECT event_id FROM outbox WHERE correlation_id IN ({$ids}))", [TEAR_TYPE_ID]);
    exec1('booking', "DELETE FROM outbox WHERE correlation_id IN ({$ids})", [TEAR_TYPE_ID]);
    exec1('booking', "DELETE FROM allocation WHERE reservation_id IN ({$ids})", [TEAR_TYPE_ID]);
    exec1('booking', 'DELETE FROM reservation WHERE room_type_id = ?', [TEAR_TYPE_ID]);
    exec1('booking', 'DELETE FROM inventory_night WHERE room_type_id = ?', [TEAR_TYPE_ID]);
    exec1('booking', 'DELETE FROM room_type WHERE room_type_id = ?', [TEAR_TYPE_ID]);
    exec1('booking', 'DELETE FROM audit_log WHERE actor_id IN (?, ?)', [TEAR_ACCOUNT, TEAR_STAFF]);
    exec1('roomops', 'DELETE FROM arrival WHERE room_type_id = ?', [TEAR_TYPE_ID]);
    purgeGuest();
}

/** The refund model's payments (reservation ids that start with 7ea40000-), their refunds, events and audit rows. */
function purgeRefundFixtures(): void
{
    $own = "SELECT payment_id FROM payment WHERE reservation_id LIKE N'7ea40000-%'";
    repairPortal(eventsOf('billing', "correlation_id LIKE N'7ea40000-%'"));
    exec1('billing', "DELETE FROM audit_log WHERE target_type = N'refund' AND target_id IN (SELECT refund_id FROM refund WHERE payment_id IN ({$own}))");
    exec1('billing', "DELETE FROM refund WHERE payment_id IN ({$own})");
    exec1('billing', "DELETE FROM outbox_delivery WHERE event_id IN (SELECT event_id FROM outbox WHERE correlation_id LIKE N'7ea40000-%')");
    exec1('billing', "DELETE FROM outbox WHERE correlation_id LIKE N'7ea40000-%'");
    exec1('billing', "DELETE FROM payment WHERE reservation_id LIKE N'7ea40000-%'");
    exec1('billing', "DELETE FROM audit_log WHERE actor_id LIKE N'7ea40000%'");
    // Audit rows left by older runs that pointed at refunds which are gone (nothing else in the app deletes a refund).
    exec1('billing', "DELETE FROM audit_log WHERE target_type = N'refund' AND target_id NOT IN (SELECT refund_id FROM refund)");
}

/** The housekeeping model's rooms (all of the Tear room type) with their tasks and audit rows. */
function purgeRooms(): void
{
    exec1('roomops', 'DELETE FROM cleaning_task WHERE room_id IN (SELECT room_id FROM room WHERE room_type_id = ?)', [TEAR_TYPE_ID]);
    exec1('roomops', 'DELETE FROM room WHERE room_type_id = ?', [TEAR_TYPE_ID]);
    exec1('roomops', "DELETE FROM audit_log WHERE actor_id LIKE N'7ea40000%'");
}

$a = json_decode((string) stream_get_contents(STDIN), true);
if (!is_array($a) || !isset($a['op'])) {
    out(['crash' => 'bad action input']);
}

// Rounds of two actions set startAt (epoch ms), so both processes begin their database work in the same millisecond.
if (isset($a['startAt'])) {
    while ((microtime(true) * 1000) < (float) $a['startAt']) {
        usleep(200);
    }
}

try {
    switch ($a['op']) {
        // ---- generic ----------------------------------------------------------------------------------------------
        case 'sql':
            out(['rows' => rows($a['svc'], $a['q'], $a['args'] ?? [])]);
        case 'exec':
            out(['affected' => exec1($a['svc'], $a['q'], $a['args'] ?? [])]);
        case 'http':
            out(http($a['svc'], $a['method'], $a['path'], $a['user'] ?? null, isset($a['body']) ? json_encode($a['body']) : null, $a['idem'] ?? null));

        // ---- Booking: the private room type and workflow calls ---------------------------------------------------------
        case 'bookingSetup':
            // One inactive room type (never offered to guests), capacity 2. Each trial gets 3 fresh nights, 4 days after the last used ones.
            $b = admin('booking');
            if (!rows('booking', 'SELECT 1 AS x FROM room_type WHERE room_type_id = ?', [TEAR_TYPE_ID])) {
                $b->prepare("INSERT INTO room_type (room_type_id, name, capacity, nightly_rate_minor, currency, slug, active) VALUES (?, N'Tear Lab (test)', 2, 100000, N'PHP', N'tear-lab', 0)")->execute([TEAR_TYPE_ID]);
            }
            $max = rows('booking', 'SELECT CONVERT(VARCHAR(10), MAX(stay_date), 23) AS d FROM inventory_night WHERE room_type_id = ?', [TEAR_TYPE_ID])[0]['d'];
            $start = $max === null ? '2028-02-01' : (new DateTimeImmutable($max))->modify('+4 day')->format('Y-m-d');
            $end = (new DateTimeImmutable($start))->modify('+3 day')->format('Y-m-d');
            [$wf, $inv, $repo] = workflow();
            $inv->ensureNights(TEAR_TYPE_ID, Dates::nights($start, $end));
            $repo->upsertGuest(TEAR_ACCOUNT, ['fullName' => 'Tear Model', 'email' => 'tear-model@example.test', 'phone' => '+63 900 0000']);   // created once, outside the race
            out(['typeId' => TEAR_TYPE_ID, 'checkIn' => $start, 'checkOut' => $end]);

        case 'hold':
            [$wf, $inv, , $pdo] = workflow();
            $n = Dates::nights($a['checkIn'], $a['checkOut']);
            $inv->ensureNights(TEAR_TYPE_ID, $n);
            $q = ['roomTypeId' => TEAR_TYPE_ID, 'checkIn' => $a['checkIn'], 'checkOut' => $a['checkOut'], 'quantity' => $a['qty'], 'nightlyMinor' => 100000, 'totalMinor' => 100000 * $a['qty'] * count($n), 'currency' => 'PHP'];
            [$st, $body] = quiet($pdo, fn () => $wf->hold($a['account'] ?? TEAR_ACCOUNT, $q, null, ['fullName' => 'Tear Model', 'email' => 'tear-model@example.test', 'phone' => '+63 900 0000'], time(), ['adults' => 1]), fn ($r) => [$r[1]['reservationId']]);
            out(['status' => $st, 'id' => $body['reservationId']]);

        case 'expire':   // the sweeper's own call, with the clock set after the 10 minutes are up
            [$wf, , , $pdo] = workflow();
            $r = quiet($pdo, fn () => $wf->expire($a['id'], time() + 86400), fn () => [$a['id']]);
            out(['status' => 200, 'expired' => $r]);

        case 'expireNotDue':   // the same call with the real clock: a fresh hold must stay
            [$wf] = workflow();
            $r = $wf->expire($a['id'], time());
            out(['status' => 200, 'expired' => $r]);

        case 'cancel':
            [$wf, , , $pdo] = workflow();
            $res = quiet($pdo, fn () => $wf->cancel($a['id'], false, time()), fn () => [$a['id']]);
            out(['status' => $res[0], 'body' => $res[1]]);

        case 'pay':   // Billing's PaymentCaptured as Booking receives it
            [$wf, , , $pdo] = workflow();
            $r = rows('booking', 'SELECT quote_minor, currency FROM reservation WHERE reservation_id = ?', [$a['id']])[0];
            quiet($pdo, fn () => $wf->onPaymentCaptured(['reservationId' => $a['id'], 'paymentId' => Uuid::v4(), 'amountMinor' => (int) $r['quote_minor'], 'currency' => $r['currency']]), fn () => [$a['id']]);
            out(['status' => 200]);

        case 'noShow':   // reception records it after 18:00 Manila on the arrival date
            [$wf, , , $pdo] = workflow();
            $r = rows('booking', 'SELECT CONVERT(VARCHAR(10), check_in, 23) AS ci FROM reservation WHERE reservation_id = ?', [$a['id']])[0];
            $res = quiet($pdo, fn () => $wf->noShow($a['id'], ['accountId' => TEAR_STAFF, 'role' => 'reception'], false, Dates::arrivalAt($r['ci']) + 5 * 3600), fn () => [$a['id']]);
            out(['status' => $res[0], 'body' => $res[1]]);

        case 'stay':   // StayCheckedIn / StayCheckedOut as Booking receives them
            [$wf, , , $pdo] = workflow();
            quiet($pdo, fn () => $wf->onStay($a['to'], $a['id']), fn () => [$a['id']]);
            out(['status' => 200]);

        case 'guarantee':
            [$wf, , , $pdo] = workflow();
            $res = quiet($pdo, fn () => $wf->approveGuarantee($a['id'], time(), ['accountId' => TEAR_STAFF, 'role' => 'manager']), fn () => [$a['id']]);
            out(['status' => $res[0], 'body' => $res[1]]);

        case 'bookingObserve':
            $res = rows('booking', "SELECT reservation_id AS id, status, guarantee, quantity, CONVERT(VARCHAR(10), check_in, 23) AS ci, CONVERT(VARCHAR(10), check_out, 23) AS co
                FROM reservation WHERE room_type_id = ? AND check_in >= ? AND check_in < ? ORDER BY created_at, reservation_id", [TEAR_TYPE_ID, $a['checkIn'], $a['checkOut']]);
            $nights = rows('booking', "SELECT CONVERT(VARCHAR(10), stay_date, 23) AS d, capacity, blocked, held, confirmed, ota_remaining AS ota FROM inventory_night
                WHERE room_type_id = ? AND stay_date >= ? AND stay_date < ? ORDER BY stay_date", [TEAR_TYPE_ID, $a['checkIn'], $a['checkOut']]);
            $alloc = rows('booking', "SELECT a.reservation_id AS id, CONVERT(VARCHAR(10), a.stay_date, 23) AS d, a.quantity, a.state FROM allocation a
                JOIN reservation r ON r.reservation_id = a.reservation_id WHERE r.room_type_id = ? AND r.check_in >= ? AND r.check_in < ? ORDER BY a.reservation_id, a.stay_date", [TEAR_TYPE_ID, $a['checkIn'], $a['checkOut']]);
            out(['reservations' => $res, 'nights' => $nights, 'allocations' => $alloc]);

        case 'bookingPurge':   // removes everything the Tear room type ever got, then the room type and the Tear guest, so nothing stays on public pages
            purgeBooking();
            out(['ok' => true]);
        case 'cleanupAll':   // sweep after a killed run: every row any Tear model can leave behind (all tagged by 7ea40000-... ids, the Tear guest, Z-rooms or the Tear room type)
            $mine = array_column(rows('booking', 'SELECT reservation_id AS id FROM reservation WHERE room_type_id = ? OR guest_id IN (SELECT guest_id FROM guest WHERE account_id = ?)', [TEAR_TYPE_ID, TEAR_ACCOUNT]), 'id');
            purgeMoney($mine);
            purgeBooking();
            purgeRefundFixtures();
            purgeRooms();
            out(['ok' => true]);
        // ---- Money flow: real Standard room type, far-future nights, Billing HTTP + both outboxes ---------------------------------
        case 'moneyHold':
            [$wf, $inv, $repo, $pdo] = workflow();
            $type = rows('booking', 'SELECT room_type_id, nightly_rate_minor FROM room_type WHERE name = N\'Standard\'')[0];
            $n = Dates::nights($a['checkIn'], $a['checkOut']);
            $inv->ensureNights($type['room_type_id'], $n);
            $q = ['roomTypeId' => $type['room_type_id'], 'checkIn' => $a['checkIn'], 'checkOut' => $a['checkOut'], 'quantity' => 1, 'nightlyMinor' => (int) $type['nightly_rate_minor'], 'totalMinor' => (int) $type['nightly_rate_minor'] * count($n), 'currency' => 'PHP'];
            [$st, $body] = quiet($pdo, fn () => $wf->hold(TEAR_ACCOUNT, $q, null, ['fullName' => 'Tear Money', 'email' => 'tear-money@example.test', 'phone' => '+63 900 0000'], time(), ['adults' => 1]), fn ($r) => [$r[1]['reservationId']], ['roomops', 'portal'], ['booking', 'billing']);
            out(['status' => $st, 'id' => $body['reservationId']]);

        case 'moneyCheckout':   // the guest starts a hosted checkout (a new Idempotency-Key each time, like a second tab)
            $r = http('billing', 'POST', "/internal/reservations/{$a['id']}/checkout", ['accountId' => TEAR_ACCOUNT, 'role' => 'guest'], '{}', 'tear-' . Uuid::v4());
            out(['status' => $r['status'], 'sessionId' => $r['body']['sessionId'] ?? null, 'code' => $r['body']['error']['code'] ?? null]);

        case 'moneyPay':   // the provider's "paid" webhook for one session; same key = same provider event and payment ids
            $s = rows('billing', 'SELECT reservation_id, amount_minor, currency FROM checkout_session WHERE session_id = ?', [$a['sessionId']])[0];
            $ev = Billing\PayMongoAdapter::mockPaidEvent($a['sessionId'], $s['reservation_id'], (int) $s['amount_minor'], $s['currency']);
            $ev['data']['id'] = 'evt_tear_' . $a['key'];
            $ev['data']['attributes']['data']['attributes']['payments'][0]['id'] = 'pay_tear_' . $a['key'];
            // The webhook route's work, without the HTTP hop: the same PaymentProcessor, so its events can be marked delivered in the same transaction.
            $paid = Billing\PayMongoAdapter::parsePaid($ev) ?? out(['crash' => 'not a paid event']);
            $pdo = Db::connect('BILLING');
            $res = quiet($pdo, fn () => (new Billing\PaymentProcessor($pdo))->record($paid), fn () => [$s['reservation_id']], ['roomops', 'portal'], ['booking', 'billing']);
            out(['status' => 200, 'result' => $res]);

        case 'moneyCancel':
            [$wf, , , $pdo] = workflow();
            $res = quiet($pdo, fn () => $wf->cancel($a['id'], false, time()), fn () => [$a['id']], ['roomops', 'portal'], ['booking', 'billing']);
            out(['status' => $res[0], 'penalty' => $res[1]['penaltyMinor']]);

        case 'moneyExpire':
            [$wf, , , $pdo] = workflow();
            out(['status' => 200, 'expired' => quiet($pdo, fn () => $wf->expire($a['id'], time() + 86400), fn () => [$a['id']], ['roomops', 'portal'], ['booking', 'billing'])]);

        case 'drain':   // deliver the Billing and Booking events of these reservations (the stack's job loop would also do this, and hand Portal its copy)
            for ($i = 0; $i < 40; $i++) {
                $pending = deliverMoneyEvents($a['ids']);
                if ($pending === 0) {
                    break;
                }
                usleep(250000);
            }
            out(['pendingBeforeLastPass' => $pending]);

        case 'moneyObserve':
            $in = "'" . implode("','", array_map(fn ($i) => preg_replace('/[^0-9a-f-]/', '', $i), $a['ids'])) . "'";
            out([
                'reservations' => rows('booking', "SELECT reservation_id AS id, status, guarantee, quote_minor AS quote FROM reservation WHERE reservation_id IN ({$in})"),
                'payments' => rows('billing', "SELECT payment_id AS id, reservation_id AS rid, amount_minor AS amount, status FROM payment WHERE reservation_id IN ({$in}) ORDER BY created_at, payment_id"),
                'refunds' => rows('billing', "SELECT r.refund_id AS id, p.reservation_id AS rid, p.payment_id AS pid, r.amount_minor AS amount, r.approval, r.status, r.reason FROM refund r JOIN payment p ON p.payment_id = r.payment_id WHERE p.reservation_id IN ({$in}) ORDER BY r.created_at, r.refund_id"),
            ]);

        case 'moneyRefund':   // request / approve / reject through the real FolioService / FinanceService
            $pdo = Db::connect('BILLING');
            $folios = new Billing\FolioService($pdo, Billing\PayMongoAdapter::fromEnv());
            $user = $a['user'];
            // One action at a time here (no overlapping callers), so the whole call can run in one transaction with its events taken out of the job loop's reach.
            $res = quiet($pdo, fn () => match ($a['kind']) {
                'request' => $folios->requestRefund($a['paymentId'], (int) $a['amount'], $user['accountId'], 'MANUAL', $user),
                'approve' => $folios->approveRefund($a['refundId'], $user),
                'reject' => (new Billing\FinanceService($pdo))->rejectRefund($a['refundId'], 'tear', $user, null),
            }, fn () => [$a['reservationId']], ['roomops', 'portal'], ['booking', 'billing']);
            out(['status' => $res[0]]);

        case 'moneyPurge':
            purgeMoney($a['ids']);
            out(['ok' => true]);
        // ---- Room Operations: one private room per trial -------------------------------------------------------------
        case 'roomSetup':   // a room as check-out leaves it: DIRTY with one OPEN cleaning task
            $room = Uuid::v4();
            $number = 'Z' . substr(bin2hex(random_bytes(4)), 0, 6);
            exec1('roomops', "INSERT INTO room (room_id, room_type_id, room_number, readiness, version, floor) VALUES (?, ?, ?, N'DIRTY', 1, 9)", [$room, TEAR_TYPE_ID, $number]);
            exec1('roomops', "INSERT INTO cleaning_task (task_id, room_id, assignee, status, created_at) VALUES (?, ?, NULL, N'OPEN', SYSUTCDATETIME())", [Uuid::v4(), $room]);
            out(['roomId' => $room, 'roomNumber' => $number]);
        case 'roomObserve':
            out([
                'room' => rows('roomops', 'SELECT room_id AS id, room_number AS number, readiness, version FROM room WHERE room_id = ?', [$a['roomId']])[0] ?? null,
                'tasks' => rows('roomops', 'SELECT task_id AS id, status, assignee, inspected_by AS inspectedBy FROM cleaning_task WHERE room_id = ? ORDER BY created_at, task_id', [$a['roomId']]),
            ]);
        case 'roomTeardown':
            exec1('roomops', 'DELETE FROM cleaning_task WHERE room_id = ?', [$a['roomId']]);
            exec1('roomops', 'DELETE FROM room WHERE room_id = ?', [$a['roomId']]);
            exec1('roomops', 'DELETE FROM audit_log WHERE target_id = ?', [$a['roomId']]);
            out(['ok' => true]);

        // ---- Billing: refunds on a private captured payment ---------------------------------------------------------------
        case 'refundSetup':   // a captured on-site payment (no provider call on refund) for a reservation id that exists only here (the 7ea40000- prefix marks it for the sweep)
            $pid = Uuid::v4();
            $rid = '7ea40000-0000-4000-8000-' . bin2hex(random_bytes(6));
            exec1('billing', "INSERT INTO payment (payment_id, reservation_id, folio_id, provider, method, provider_payment_id, provider_event_id, amount_minor, currency, status, created_at)
                VALUES (?, ?, NULL, N'ONSITE', N'CASH', ?, NULL, 100000, N'PHP', N'CAPTURED', SYSUTCDATETIME())", [$pid, $rid, 'onsite-' . $pid]);
            out(['paymentId' => $pid, 'reservationId' => $rid]);

        case 'refundRequest':
        case 'refundApprove':
        case 'refundReject':
            $pdo = Db::connect('BILLING');
            $folios = new Billing\FolioService($pdo, Billing\PayMongoAdapter::fromEnv());
            $user = $a['user'];
            try {
                $res = match ($a['op']) {
                    'refundRequest' => $folios->requestRefund($a['paymentId'], (int) $a['amount'], $user['accountId'], 'MANUAL', $user),
                    'refundApprove' => $folios->approveRefund($a['refundId'], $user),
                    'refundReject' => (new Billing\FinanceService($pdo))->rejectRefund($a['refundId'], 'tear', $user, null),
                };
            } finally {
                exec1('billing', "UPDATE d SET status = N'DELIVERED', delivered_at = SYSUTCDATETIME() FROM outbox_delivery d JOIN outbox o ON o.event_id = d.event_id
                    WHERE d.status = N'PENDING' AND o.correlation_id = ?", [$a['reservationId']]);   // keep these events away from Booking and Portal
            }
            out(['status' => $res[0], 'body' => $res[1]]);

        case 'refundObserve':
            out([
                'payment' => rows('billing', 'SELECT amount_minor AS amount FROM payment WHERE payment_id = ?', [$a['paymentId']])[0] ?? null,
                'refunds' => rows('billing', 'SELECT refund_id AS id, amount_minor AS amount, approval, status, requested_by AS requestedBy, approved_by AS approvedBy FROM refund WHERE payment_id = ? ORDER BY created_at, refund_id', [$a['paymentId']]),
                'completedEvents' => rows('billing', "SELECT COUNT(*) AS n FROM outbox WHERE event_type = N'RefundCompleted' AND correlation_id = ?", [$a['reservationId']])[0]['n'],
            ]);
        case 'refundTeardown':
            repairPortal(eventsOf('billing', 'correlation_id = ?', [$a['reservationId']]));
            exec1('billing', "DELETE FROM audit_log WHERE target_type = N'refund' AND target_id IN (SELECT refund_id FROM refund WHERE payment_id = ?)", [$a['paymentId']]);
            exec1('billing', "DELETE FROM audit_log WHERE actor_id LIKE N'7ea40000%' AND target_type = N'refund'");
            exec1('billing', 'DELETE FROM refund WHERE payment_id = ?', [$a['paymentId']]);
            exec1('billing', 'DELETE FROM outbox_delivery WHERE event_id IN (SELECT event_id FROM outbox WHERE correlation_id = ?)', [$a['reservationId']]);
            exec1('billing', 'DELETE FROM outbox WHERE correlation_id = ?', [$a['reservationId']]);
            exec1('billing', 'DELETE FROM payment WHERE payment_id = ?', [$a['paymentId']]);
            out(['ok' => true]);

        default:
            out(['crash' => 'unknown op ' . $a['op']]);
    }
} catch (ApiException $e) {
    out(['status' => $e->status, 'error' => ['code' => $e->errorCode]]);
} catch (InsufficientStock $e) {
    out(['status' => 409, 'error' => ['code' => 'INSUFFICIENT_STOCK']]);
} catch (Throwable $e) {
    out(['crash' => get_class($e) . ': ' . $e->getMessage()]);
}
