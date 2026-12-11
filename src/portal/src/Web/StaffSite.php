<?php
declare(strict_types=1);

namespace Portal\Web;

use Closure;
use Lib\ApiException;
use Lib\Rbac;
use Lib\Router;
use Lib\Uuid;

/** Staff area: dashboard, front desk, reservation actions, walk-in booking and guest search. */
final class StaffSite
{
    public static function register(Router $router, Closure $web): void
    {
        $g = fn (string $path, callable $h) => $router->add('GET', $path, $web($h));
        $p = fn (string $path, callable $h) => $router->add('POST', $path, $web($h));

        $g('/staff', self::dashboard(...));
        $g('/staff/account', GuestSite::profile(...));
        $g('/staff/reception', self::reception(...));
        $g('/staff/reservations/{id}', self::reservation(...));
        foreach (['check-in' => 'checkIn', 'check-out' => 'checkOut', 'charge' => 'charge', 'cancel' => 'cancel', 'no-show' => 'noShow', 'request-guarantee' => 'requestGuarantee',
            'approve-guarantee' => 'approveGuarantee', 'onsite-payment' => 'onsitePayment', 'request-override' => 'requestOverride'] as $path => $method) {
            $p('/staff/reservations/{id}/' . $path, [self::class, $method]);
        }
        $g('/staff/walk-in', self::walkIn(...));
        $p('/staff/walk-in', self::walkInBook(...));
        $g('/staff/guests', self::guests(...));

        StaffOps::register($router, $web);
        StaffFinance::register($router, $web);
        StaffAdmin::register($router, $web);
    }

    /** Parse "1,250.50" into centavos. */
    public static function centavos(string $v): int
    {
        $v = str_replace([',', ' '], '', $v);
        if (!is_numeric($v) || (float) $v <= 0 || (float) $v > 5000000) {
            throw new ApiException(422, 'INVALID_REQUEST', 'Enter an amount in pesos, for example 1250.50.');
        }
        return (int) round((float) $v * 100);
    }

    /**
     * The room types that are for sale, by id. Rooms of any other type (retired, or made by a test run) never show up in staff counts,
     * lists or forms. Asked once per request.
     * @return array<string,string> roomTypeId => name
     */
    public static function activeTypes(Ctx $c): array
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            foreach ($c->svc('booking', 'GET', '/internal/room-types')['roomTypes'] as $t) {
                if ($t['active']) {
                    $cache[$t['roomTypeId']] = $t['name'];
                }
            }
        }
        return $cache;
    }

    /** Rooms of the types that are for sale. @return list<array> */
    public static function sellableRooms(Ctx $c): array
    {
        $types = self::activeTypes($c);
        return array_values(array_filter($c->svc('roomops', 'GET', '/internal/rooms')['rooms'], fn ($r) => isset($types[$r['roomTypeId']])));
    }

    /**
     * The front desk lists, built once so a dashboard number always equals the length of the list it links to.
     * Arrivals include guests who are late (arrival date already passed). Departures include overdue ones.
     * @return array{arrivals:list<array>,inhouse:list<array>,departures:list<array>,late:int,overdue:int}
     */
    public static function frontDeskLists(Ctx $c, string $today): array
    {
        $arrivals = $c->svc('booking', 'GET', '/internal/reservations?status=CONFIRMED&to=' . $today . '&order=arrival&limit=200')['reservations'];
        $inhouse = $c->svc('booking', 'GET', '/internal/reservations?status=CHECKED_IN&order=arrival&limit=200')['reservations'];
        $departures = array_values(array_filter($inhouse, fn ($r) => $r['checkOut'] <= $today));
        return [
            'arrivals' => $arrivals, 'inhouse' => $inhouse, 'departures' => $departures,
            'late' => count(array_filter($arrivals, fn ($r) => $r['checkIn'] < $today)), 'overdue' => count(array_filter($departures, fn ($r) => $r['checkOut'] < $today)),
        ];
    }

    // ---- dashboard ------------------------------------------------------------------------------------------

    public static function dashboard(Ctx $c): array
    {
        $u = $c->require(...array_filter(Rbac::ROLES, fn ($r) => $r !== 'guest'));
        $role = $u['role'];
        $d = StaffDashboard::build($c, $role);
        return View::page($c, 'staff/dashboard', $d + ['role' => $role, 'name' => (string) ($c->account()['full_name'] ?? '')], 'Staff dashboard');
    }
    // ---- front desk -----------------------------------------------------------------------------------------

    public static function reception(Ctx $c): array
    {
        $c->require('reception', 'manager');
        $today = today();
        $q = $c->q('q');
        $tab = in_array($c->q('tab'), ['arrivals', 'inhouse', 'departures', 'upcoming'], true) ? $c->q('tab') : 'arrivals';
        $fd = self::frontDeskLists($c, $today);
        // Upcoming is a window of 14 days that starts tomorrow or on a day the person picks, so any day ahead can be reached.
        $tomorrow = plus_days($today, 1);
        $from = \Lib\Dates::isDate($c->q('from')) && $c->q('from') >= $tomorrow ? $c->q('from') : $tomorrow;
        $until = \Lib\Dates::isDate($c->q('to')) && $c->q('to') >= $from && $c->q('to') <= plus_days($from, 59) ? $c->q('to') : plus_days($from, 13);
        $window = fn (string $a, string $b) => $c->svc('booking', 'GET', '/internal/reservations?status=CONFIRMED,HELD&from=' . $a . '&to=' . $b . '&order=arrival&limit=200')['reservations'];
        $upcoming = $tab === 'upcoming' && $q === '' ? $window($from, $until) : $window($tomorrow, plus_days($tomorrow, 13));
        $lists = ['arrivals' => $fd['arrivals'], 'inhouse' => $fd['inhouse'], 'departures' => $fd['departures'], 'upcoming' => $upcoming];
        $rows = $q !== '' ? $c->svc('booking', 'GET', '/internal/reservations?limit=50&q=' . rawurlencode($q))['reservations'] : $lists[$tab];
        $ids = array_column(array_filter($rows, fn ($r) => in_array($r['status'], ['CHECKED_IN', 'CHECKED_OUT'], true)), 'reservationId');
        $stays = [];
        if ($ids) {
            foreach ($c->svc('roomops', 'GET', '/internal/stays?reservationIds=' . implode(',', array_slice($ids, 0, 100)))['stays'] as $s) {
                $stays[$s['reservationId']] = implode(', ', array_column($s['rooms'], 'roomNumber'));
            }
        }
        // What each departing guest still owes: the main fact a departure needs.
        $due = [];
        if ($tab === 'departures' && $q === '') {
            foreach (array_slice($rows, 0, 50) as $r) {
                [$st, $f] = $c->svcRaw('billing', 'GET', '/internal/folios/' . $r['reservationId']);
                if ($st === 200 && $f['folioOpen']) {
                    $due[$r['reservationId']] = (int) $f['balanceMinor'];
                }
            }
        }
        $counts = ['arrivals' => count($fd['arrivals']), 'inhouse' => count($fd['inhouse']), 'departures' => count($fd['departures']), 'upcoming' => count($upcoming) >= 200 ? '200+' : count($upcoming)];
        return View::page($c, 'staff/reception', ['rows' => $rows, 'tab' => $tab, 'q' => $q, 'counts' => $counts, 'stays' => $stays, 'today' => $today, 'due' => $due, 'late' => $fd['late'], 'overdue' => $fd['overdue'], 'from' => $from, 'until' => $until,
            'capped' => $tab === 'upcoming' && $q === '' && count($upcoming) >= 200], 'Front desk');
    }

    public static function reservation(Ctx $c, string $id): array
    {
        $c->require('reception', 'manager', 'cashier');
        $r = $c->svc('booking', 'GET', '/internal/reservations/' . $id);
        $role = $c->role();
        $folio = null;
        $stay = null;
        $readyRooms = [];
        $override = null;
        $syncing = false;
        // Room Operations knows about a stay the moment it starts or ends. Booking hears about it a few seconds later through the outbox.
        // Until then, trust the stay so a clerk never sees a stale page (and never clicks Check in twice).
        if (in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'], true) && $role !== 'cashier') {
            $stay = ($c->svc('roomops', 'GET', '/internal/stays?reservationIds=' . $r['reservationId'])['stays'][0] ?? null);
            if ($stay !== null) {
                $now = $stay['checkedOutAt'] !== null ? 'CHECKED_OUT' : 'CHECKED_IN';
                if ($r['status'] !== $now && ($r['status'] === 'CONFIRMED' || $now === 'CHECKED_OUT')) {
                    $r['status'] = $now;
                    $syncing = true;
                }
            }
        }
        if (in_array($r['status'], ['CHECKED_IN', 'CHECKED_OUT'], true)) {
            [$st, $f] = $c->svcRaw('billing', 'GET', '/internal/folios/' . $r['reservationId']);
            $folio = $st === 200 ? $f : null;
        }
        // Payments, refunds and charges for every booking, so "where is the money?" can be answered at the desk.
        [$st, $receipt] = $c->svcRaw('billing', 'GET', '/internal/receipts/' . $r['reservationId']);
        $receipt = $st === 200 ? $receipt : null;
        // A walk-in payment is recorded at once, but the booking confirms a few seconds later. Until then never offer the payment again.
        $paying = $r['status'] === 'HELD' && $receipt !== null && $receipt['payments'] !== [];
        if ($paying) {
            $syncing = true;
        }
        if ($r['status'] === 'CONFIRMED' && in_array($role, ['reception', 'manager'], true)) {
            $readyRooms = array_values(array_filter($c->svc('roomops', 'GET', '/internal/rooms?roomTypeId=' . $r['roomTypeId'])['rooms'], fn ($x) => $x['readiness'] === 'READY'));
            if ($r['checkIn'] > today()) {
                $override = $c->svc('roomops', 'GET', '/internal/arrival-overrides/' . $r['reservationId']);
                // The service answers with an empty record (status null) when nobody asked yet: that means "no request", not a request.
                $override = ($override['status'] ?? null) === null ? null : $override;
            }
        }
        $cancel = GuestSite::cancelPreview($r);
        $noShowDue = $r['status'] === 'CONFIRMED' && time() >= \Lib\Dates::arrivalAt($r['checkIn']) + 4 * 3600;
        return View::page($c, 'staff/reservation', ['r' => $r, 'folio' => $folio, 'stay' => $stay, 'ready' => $readyRooms, 'override' => $override, 'cancel' => $cancel, 'noShowDue' => $noShowDue, 'startedAt' => gmdate('c'),
            'syncing' => $syncing, 'paying' => $paying, 'receipt' => $receipt], 'Booking ' . $r['code']);
    }
    private static function back(string $id): string
    {
        return '/staff/reservations/' . $id;
    }

    public static function checkIn(Ctx $c, string $id): array
    {
        $c->require('reception', 'manager');
        return $c->act(function () use ($c, $id): void {
            $rooms = array_values(array_filter((array) ($_POST['roomIds'] ?? []), fn ($x) => is_string($x) && Uuid::isValid($x)));
            $body = ['reservationId' => $id, 'identityVerified' => $c->postFlag('identityVerified'), 'identityDocType' => $c->post('identityDocType'), 'queueStartedAt' => $c->post('queueStartedAt')];
            if ($rooms !== []) {
                $body['roomIds'] = $rooms;
            }
            if ($c->post('overrideReason') !== '') {
                $body['overrideReason'] = $c->post('overrideReason');
            }
            $c->svc('roomops', 'POST', '/internal/stays/check-in', $body, 'ci-' . $id);
        }, 'Guest checked in. Their bill is opening.', self::back($id));
    }

    public static function checkOut(Ctx $c, string $id): array
    {
        $c->require('reception', 'manager');
        return $c->act(function () use ($c, $id): void {
            $body = ['reservationId' => $id, 'settleOnSite' => $c->postFlag('settleOnSite')];
            if ($c->post('method') !== '') {
                // the settle method travels to Billing through the check-out call: record it first when taking the balance now
                if ($body['settleOnSite']) {
                    $c->svc('billing', 'POST', '/internal/folios/' . $id . '/settle', ['method' => $c->post('method')]);
                }
            }
            $c->svc('roomops', 'POST', '/internal/stays/check-out', $body);
        }, 'Guest checked out. The room is waiting for housekeeping.', self::back($id));
    }

    public static function charge(Ctx $c, string $id): array
    {
        $c->require('cashier', 'manager');
        return $c->act(fn () => $c->svc('billing', 'POST', '/internal/folios/' . $id . '/charges', ['description' => $c->post('description'), 'amountMinor' => self::centavos($c->post('amount'))]), 'Charge added to the bill.', self::back($id));
    }

    public static function cancel(Ctx $c, string $id): array
    {
        $c->require('reception', 'manager');
        return $c->act(fn () => $c->svc('booking', 'POST', '/internal/reservations/' . $id . '/cancel', ['waivePenalty' => $c->postFlag('waive')]), 'Booking cancelled.', self::back($id));
    }

    public static function noShow(Ctx $c, string $id): array
    {
        $c->require('reception', 'manager');
        return $c->act(fn () => $c->svc('booking', 'POST', '/internal/reservations/' . $id . '/no-show', ['waivePenalty' => $c->postFlag('waive')]), 'Marked as no-show. Unused nights are back on sale.', self::back($id));
    }

    public static function requestGuarantee(Ctx $c, string $id): array
    {
        $c->require('reception', 'manager');
        return $c->act(fn () => $c->svc('booking', 'POST', '/internal/reservations/' . $id . '/request-guarantee', []), 'Sent to the manager for approval.', self::back($id));
    }

    public static function approveGuarantee(Ctx $c, string $id): array
    {
        $c->require('manager');
        return $c->act(fn () => $c->svc('booking', 'POST', '/internal/reservations/' . $id . '/approve-guarantee', []), 'Pay-at-hotel guarantee approved. The booking is confirmed.', $c->backTo(self::back($id)));
    }

    public static function onsitePayment(Ctx $c, string $id): array
    {
        $c->require('reception', 'manager', 'cashier');
        return $c->act(fn () => $c->svc('billing', 'POST', '/internal/reservations/' . $id . '/onsite-payment', ['method' => $c->post('method', 'CASH')]), 'Payment recorded. The booking confirms in a few seconds.', self::back($id));
    }

    public static function requestOverride(Ctx $c, string $id): array
    {
        $c->require('reception', 'manager');
        return $c->act(fn () => $c->svc('roomops', 'POST', '/internal/arrival-overrides', ['reservationId' => $id, 'reason' => $c->post('reason')]), 'Early arrival sent to the manager.', self::back($id));
    }

    // ---- walk-in --------------------------------------------------------------------------------------------

    public static function walkIn(Ctx $c): array
    {
        $c->require('reception', 'manager');
        $in = $c->q('checkIn', today());
        $out = $c->q('checkOut', plus_days(today(), 1));
        $adults = max(1, (int) $c->q('adults', '2'));
        $rooms = max(1, min(5, (int) $c->q('rooms', '1')));
        $res = null;
        $error = null;
        if ($c->q('checkIn') !== '') {
            [$st, $d] = $c->svcRaw('booking', 'GET', '/internal/availability?' . http_build_query(['checkIn' => $in, 'checkOut' => $out, 'quantity' => $rooms, 'adults' => $adults]));
            $st === 200 ? $res = $d : $error = (string) ($d['error']['message'] ?? 'Could not check availability.');
        }
        return View::page($c, 'staff/walkin', ['form' => ['checkIn' => $in, 'checkOut' => $out, 'adults' => $adults, 'rooms' => $rooms], 'res' => $res, 'error' => $error], 'Walk-in booking');
    }

    public static function walkInBook(Ctx $c): array
    {
        $c->require('reception', 'manager');
        $back = '/staff/walk-in?' . http_build_query(['checkIn' => $c->post('checkIn'), 'checkOut' => $c->post('checkOut'), 'adults' => $c->post('adults', '1'), 'rooms' => $c->post('rooms', '1')]);
        $newId = null;
        $result = $c->act(function () use ($c, &$newId): void {
            $g = $c->svc('booking', 'POST', '/internal/guests', ['fullName' => $c->post('fullName'), 'email' => $c->post('email'), 'phone' => $c->post('phone')]);
            $r = $c->svc('booking', 'POST', '/internal/reservations', [
                'quoteId' => $c->post('quoteId'), 'roomTypeId' => $c->post('roomTypeId'), 'checkIn' => $c->post('checkIn'), 'checkOut' => $c->post('checkOut'), 'quantity' => (int) $c->post('rooms', '1'),
                'adults' => (int) $c->post('adults', '1'), 'onBehalfOfGuestId' => $g['guestId'],
            ], 'walkin-' . Uuid::v4());
            $newId = $r['reservationId'];
        }, 'Room held for 10 minutes. Take payment to confirm it.', $back, $back);
        return $newId !== null ? View::redirect('/staff/reservations/' . $newId) : $result;
    }

    public static function guests(Ctx $c): array
    {
        $c->require('reception', 'manager', 'steward');
        $q = $c->q('q');
        $list = $c->svc('booking', 'GET', '/internal/guests' . ($q !== '' ? '?q=' . rawurlencode($q) : ''))['guests'];
        return View::page($c, 'staff/guests', ['guests' => $list, 'q' => $q], 'Guests');
    }
}
