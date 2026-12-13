<?php
declare(strict_types=1);

namespace Portal\Web;

use Lib\ApiException;

/**
 * What each staff role sees first: a strip of a few numbers and the lists that say what to do now.
 * A number always comes from the same list that it links to, so the two never disagree (see StaffSite::frontDeskLists).
 * A service that does not answer gives a dash and a note, never a wrong number.
 */
final class StaffDashboard
{
    /**
     * @return array{strip:list<array{0:string,1:string,2:string,3:string,4:bool}>,lists:list<array>,primary:?array{0:string,1:string}}
     *   strip cell: label, value, link, note, warn. list: title, href, linkText, rows, empty, more (how many were left out), failed.
     *   row: title, sub, href, badge [class,label], end (plain text, on the right), action [label,href].
     */
    public static function build(Ctx $c, string $role): array
    {
        $today = today();
        $try = function (callable $f) {
            try {
                return $f();
            } catch (ApiException) {
                return null;
            }
        };
        $strip = [];
        $lists = [];
        $primary = null;
        $managerHk = ['notReady' => null, 'inspect' => null, 'out' => null, 'typeName' => []];
        $pay = null;
        $left = fn (?string $iso): ?int => $iso ? max(0, (int) ceil((strtotime($iso) - time()) / 60)) : null;
        $mins = fn (int $m): string => $m === 0 ? 'under a minute' : plural($m, 'minute');
        $row = fn (string $title, string $sub, string $href, ?array $badge = null, string $end = '', ?array $action = null): array => compact('title', 'sub', 'href', 'badge', 'end', 'action');
        $list = fn (string $title, string $href, string $linkText, ?array $items, string $empty, int $limit = 6): array => [
            'title' => $title, 'href' => $href, 'linkText' => $linkText, 'rows' => array_slice($items ?? [], 0, $limit), 'empty' => $empty,
            'more' => max(0, count($items ?? []) - $limit), 'failed' => $items === null, 'count' => $items === null ? null : count($items),
        ];
        $stay = fn (array $r): string => $r['code'] . ' · ' . $r['roomTypeName'] . ($r['quantity'] > 1 ? ' x ' . $r['quantity'] : '') . ' · ' . d_range($r['checkIn'], $r['checkOut']);
        $dash = fn ($v): string => $v === null ? '-' : (string) $v;

        $fd = in_array($role, ['reception', 'manager', 'housekeeping'], true) ? $try(fn () => StaffSite::frontDeskLists($c, $today)) : null;

        // Arrivals and departures (reception, manager). Departures show what each guest still owes.
        $arrivalRows = null;
        $departureRows = null;
        if ($fd !== null && in_array($role, ['reception', 'manager'], true)) {
            $arrivalRows = array_map(fn ($r) => $row($r['guestName'], $stay($r), '/staff/reservations/' . $r['reservationId'],
                $r['checkIn'] < $today ? ['badge-amber', 'Late'] : null, '', ['Check in', '/staff/reservations/' . $r['reservationId']]), $fd['arrivals']);
            $deps = $fd['departures'];
            usort($deps, fn ($a, $b) => [$a['checkOut'], $a['code']] <=> [$b['checkOut'], $b['code']]);
            $shown = array_slice($deps, 0, 6);
            $rooms = [];
            if ($shown) {
                foreach ($try(fn () => $c->svc('roomops', 'GET', '/internal/stays?reservationIds=' . implode(',', array_column($shown, 'reservationId')))['stays']) ?? [] as $s) {
                    $rooms[$s['reservationId']] = implode(', ', array_column($s['rooms'], 'roomNumber'));
                }
            }
            $departureRows = [];
            foreach ($deps as $i => $r) {
                $due = null;
                if ($i < 6) {
                    [$st, $f] = $c->svcRaw('billing', 'GET', '/internal/folios/' . $r['reservationId']);
                    $due = $st === 200 && $f['folioOpen'] ? (int) $f['balanceMinor'] : null;
                }
                $departureRows[] = $row($r['guestName'], $r['code'] . (isset($rooms[$r['reservationId']]) ? ' · Room ' . $rooms[$r['reservationId']] : '') . ' · leaves ' . d_short($r['checkOut']),
                    '/staff/reservations/' . $r['reservationId'], $r['checkOut'] < $today ? ['badge-amber', 'Overdue'] : ($due !== null && $due > 0 ? ['badge-red', php_money($due) . ' due'] : null), '', ['Check out', '/staff/reservations/' . $r['reservationId']]);
            }
        }

        if (in_array($role, ['reception', 'manager'], true)) {
            $strip[] = ['Arrivals today', $dash($fd === null ? null : count($fd['arrivals'])), '/staff/reception?tab=arrivals', $fd && $fd['late'] ? $fd['late'] . ' late' : '', (bool) ($fd && $fd['late'])];
            if ($role === 'reception') {
                $strip[] = ['In house', $dash($fd === null ? null : count($fd['inhouse'])), '/staff/reception?tab=inhouse', '', false];
            }
            $strip[] = ['Departures today', $dash($fd === null ? null : count($fd['departures'])), '/staff/reception?tab=departures', $fd && $fd['overdue'] ? $fd['overdue'] . ' overdue' : '', (bool) ($fd && $fd['overdue'])];
        }

        if ($role === 'reception') {
            $primary = ['New walk-in booking', '/staff/walk-in'];
            $holds = $try(fn () => array_values(array_filter($c->svc('booking', 'GET', '/internal/reservations?status=HELD&order=arrival&limit=50')['reservations'], fn ($r) => ($r['holdExpiresAt'] ?? null) && strtotime($r['holdExpiresAt']) > time())));
            if ($holds) {
                usort($holds, fn ($a, $b) => strcmp((string) $a['holdExpiresAt'], (string) $b['holdExpiresAt']));
            }
            $strip[] = ['On hold', $dash($holds === null ? null : count($holds)), '/staff/reception?tab=upcoming', $holds ? 'waiting for payment' : '', false];
            $lists[] = $list('Arrivals today', '/staff/reception?tab=arrivals', 'View all', $arrivalRows, 'No arrivals left today.');
            $lists[] = $list('Departures today', '/staff/reception?tab=departures', 'View all', $departureRows, 'No departures left today.');
            if ($holds) {
                $lists[] = $list('Holds to confirm', '/staff/reception?tab=upcoming', 'View all', array_map(function ($r) use ($left, $mins, $row) {
                    $m = $left($r['holdExpiresAt']);
                    return $row($r['guestName'], $r['code'] . ' · ' . $r['roomTypeName'] . ' · ' . php_money((int) ($r['amountMinor'] ?? 0)), '/staff/reservations/' . $r['reservationId'],
                        [$m !== null && $m <= 5 ? 'badge-red' : 'badge-amber', 'Ends in ' . $mins((int) $m)], '', ['Open', '/staff/reservations/' . $r['reservationId']]);
                }, $holds), '');
            }
        }

        if (in_array($role, ['housekeeping', 'manager'], true)) {
            $rooms = $try(fn () => StaffSite::sellableRooms($c));
            $mine = $rooms === null ? [] : array_column($rooms, 'roomId');
            $roomBy = $rooms === null ? [] : array_column($rooms, null, 'roomId');
            $tasks = $try(fn () => array_values(array_filter($c->svc('roomops', 'GET', '/internal/cleaning-tasks')['tasks'], fn ($x) => in_array($x['roomId'], $mine, true))));
            $counts = $rooms === null ? [] : array_count_values(array_column($rooms, 'readiness'));
            $by = ['OPEN' => [], 'IN_PROGRESS' => [], 'CLEANED' => []];
            foreach ($tasks ?? [] as $t) {
                $by[$t['status']][] = $t;
            }
            $notReady = $rooms === null ? null : ($counts['DIRTY'] ?? 0) + ($counts['CLEANING'] ?? 0);
            $names = $tasks ? $c->accounts->names(array_values(array_filter(array_unique(array_column($tasks, 'assignee'))))) : [];
            $who = fn (?string $id): string => $id !== null && isset($names[$id]) ? ' by ' . explode(' ', $names[$id])[0] : '';
            $typeName = StaffSite::activeTypes($c);
            $taskRow = fn (array $t, string $sub, ?array $badge) => $row('Room ' . $t['roomNumber'], 'Floor ' . $t['floor'] . ' · ' . ($typeName[$roomBy[$t['roomId']]['roomTypeId'] ?? ''] ?? '') . ' · ' . $sub, '/staff/housekeeping', $badge, '', ['Open', '/staff/housekeeping']);
            if ($role === 'housekeeping') {
                $strip[] = ['Rooms not ready', $dash($notReady), '/staff/housekeeping', $fd ? count($fd['arrivals']) . ' arriving today' : '', $fd !== null && count($fd['arrivals']) > 0 && ($notReady ?? 0) > 0];
                $strip[] = ['To clean', $dash($tasks === null ? null : count($by['OPEN'])), '/staff/housekeeping', '', false];
                $strip[] = ['Being cleaned', $dash($tasks === null ? null : count($by['IN_PROGRESS'])), '/staff/housekeeping', '', false];
                $strip[] = ['To inspect', $dash($tasks === null ? null : count($by['CLEANED'])), '/staff/housekeeping', '', false];
                $primary = ['Report a problem', '/staff/housekeeping?report=1#report'];
                $todo = $tasks === null ? null : array_merge(array_map(fn ($t) => $taskRow($t, 'needs cleaning since ' . staff_when($t['createdAt']), ['badge-amber', 'To clean']), $by['OPEN']),
                    array_map(fn ($t) => $taskRow($t, 'started' . $who($t['assignee'] ?? null), ['badge-blue', 'Being cleaned']), $by['IN_PROGRESS']));
                $lists[] = $list('Rooms to clean', '/staff/housekeeping', 'Open the board', $todo, 'Every room is clean.', 8);
                $lists[] = $list('Waiting for inspection', '/staff/housekeeping', 'Open the board', $tasks === null ? null : array_map(fn ($t) => $taskRow($t, 'cleaned ' . staff_when($t['cleanedAt'] ?? $t['createdAt']) . $who($t['assignee'] ?? null), null), $by['CLEANED']), 'Nothing to inspect.', 8);
            } else {
                $out = $rooms === null ? null : array_values(array_filter($rooms, fn ($r) => $r['readiness'] === 'OUT_OF_SERVICE'));
                $managerHk = ['notReady' => $notReady, 'inspect' => $tasks === null ? null : count($by['CLEANED']), 'out' => $out, 'typeName' => $typeName];
            }
        }

        if ($role === 'maintenance') {
            $blocks = $try(fn () => array_values(array_filter($c->svc('roomops', 'GET', '/internal/maintenance-blocks')['blocks'], fn ($x) => $x['status'] !== 'REJECTED' && $x['endDate'] > $today)));
            $wait = $blocks === null ? null : array_values(array_filter($blocks, fn ($x) => in_array($x['status'], ['PENDING', 'CONFLICT'], true)));
            $now = $blocks === null ? null : array_values(array_filter($blocks, fn ($x) => $x['status'] === 'APPROVED' && $x['startDate'] <= $today));
            $soon = $blocks === null ? null : array_values(array_filter($blocks, fn ($x) => $x['status'] === 'APPROVED' && $x['startDate'] > $today));
            $blockRow = fn (array $b, ?array $badge = null) => $row('Room ' . $b['roomNumber'], $b['reason'] . ' · ' . d_range($b['startDate'], $b['endDate']), '/staff/maintenance', $badge);
            $primary = ['Block a room', '/staff/maintenance'];
            $strip[] = ['Blocked now', $dash($now === null ? null : count($now)), '/staff/maintenance', '', false];
            $strip[] = ['Coming up', $dash($soon === null ? null : count($soon)), '/staff/maintenance', '', false];
            $strip[] = ['Waiting for manager', $dash($wait === null ? null : count($wait)), '/staff/maintenance', '', false];
            $lists[] = $list('Blocked now', '/staff/maintenance', 'Open the page', $now === null ? null : array_map($blockRow, $now), 'No room is blocked right now.');
            $lists[] = $list('Coming up', '/staff/maintenance', 'Open the page', $soon === null ? null : array_map($blockRow, $soon), 'No blocks are planned.');
            if ($wait) {
                $lists[] = $list('Waiting for the manager', '/staff/maintenance', 'Open the page', array_map(fn ($b) => $blockRow($b, ['badge-amber', 'Waiting']), $wait), '');
            }
        }

        if (in_array($role, ['cashier', 'manager'], true)) {
            $pay = $try(fn () => $c->svc('billing', 'GET', '/internal/payments?reconciled=0')['payments']);
            $ref = $try(fn () => $c->svc('billing', 'GET', '/internal/refunds?status=REQUESTED')['refunds']);
            if ($role === 'cashier') {
                $exp = $try(fn () => array_filter($c->svc('billing', 'GET', '/internal/exports')['exports'], fn ($e) => $e['status'] === 'REQUESTED'));
                if ($pay !== null) {
                    usort($pay, fn ($a, $b) => strcmp((string) $a['day'], (string) $b['day']));
                }
                $oldest = $pay ? d_short((string) $pay[0]['day']) : '';
                $strip[] = ['Payments to match', $dash($pay === null ? null : count($pay)), '/staff/finance?show=open', $oldest !== '' ? 'oldest ' . $oldest : '', false];
                $strip[] = ['Refunds waiting', $dash($ref === null ? null : count($ref)), '/staff/finance?tab=refunds&status=REQUESTED', 'for a manager', false];
                $strip[] = ['Exports waiting', $dash($exp === null ? null : count($exp)), '/staff/finance?tab=exports', 'for a manager', false];
                // Guests staying now, so a charge (minibar, laundry) is two clicks away: Open bill, then Add a charge.
                // The first 8, soonest to leave first; View all and See the rest open the Guests staying page with everyone.
                $staying = StaffFinance::guestsStaying($c, 8);
                $stayRows = $staying === null ? null : array_map(fn ($s) => $row($s['r']['guestName'],
                    $s['r']['code'] . ' · ' . $s['r']['roomTypeName'] . ($s['r']['quantity'] > 1 ? ' x ' . $s['r']['quantity'] : '') . ' · ' . StaffFinance::leaves($s['r']['checkOut']),
                    '/staff/reservations/' . $s['r']['reservationId'] . '#bill', StaffFinance::dueBadge($s['due']), '', ['Open bill', '/staff/reservations/' . $s['r']['reservationId'] . '#bill']), $staying['rows']);
                $strip[] = ['Guests staying', $dash($staying === null ? null : $staying['total']), '/staff/staying', 'add charges to a bill', false];
                $stayList = $list('Guests staying now', '/staff/staying', 'View all', $stayRows, 'No guests are checked in right now.', 8);
                // Only 8 bills were read, so the count and "Showing 8 of 16" come from the full list.
                $stayList['more'] = $staying === null ? 0 : max(0, $staying['total'] - count($stayRows));
                $stayList['count'] = $staying === null ? null : $staying['total'];
                $lists[] = $stayList;
                $codes = $pay ? $try(fn () => StaffFinance::codesFor($c, array_column(array_slice($pay, 0, 8), 'reservationId'))) ?? [] : [];
                $lists[] = $list('Payments to match', '/staff/finance?show=open', 'View all', $pay === null ? null : array_map(function ($p) use ($row, $codes) {
                    [$code, $name] = $codes[$p['reservationId']] ?? ['', ''];
                    return $row($name !== '' ? $name : 'Booking', trim($code . ' · ' . d_short((string) $p['day']) . ' · ' . staff_method($p['method'], $p['provider']), ' ·'), '/staff/reservations/' . $p['reservationId'], null, php_money((int) $p['amountMinor']));
                }, $pay), 'Every payment is matched.', 8);
                $rc = $ref ? $try(fn () => StaffFinance::codesFor($c, array_column(array_slice($ref, 0, 6), 'reservationId'))) ?? [] : [];
                $lists[] = $list('Refunds waiting for a manager', '/staff/finance?tab=refunds&status=REQUESTED', 'View all', $ref === null ? null : array_map(fn ($r) => $row('Refund of ' . php_money((int) $r['amountMinor']) . (($rc[$r['reservationId']][1] ?? '') !== '' ? ' for ' . $rc[$r['reservationId']][1] : ''), staff_reason($r['reason']) . ' · asked ' . staff_when($r['createdAt']), '/staff/finance?tab=refunds&status=REQUESTED', ['badge-amber', 'Waiting'], php_money((int) $r['amountMinor'])), $ref), 'No refunds are waiting.', 6);
            }
        }

        if ($role === 'manager') {
            $get = fn (string $svc, string $path, string $key) => $try(fn () => $c->svc($svc, 'GET', $path)[$key]);
            $refunds = $get('billing', '/internal/refunds?status=REQUESTED', 'refunds');
            $guar = $get('booking', '/internal/reservations?guaranteeRequested=1', 'reservations');
            $conf = $get('roomops', '/internal/maintenance-blocks?status=CONFLICT', 'blocks');
            $over = $get('roomops', '/internal/arrival-overrides', 'overrides');
            $allot = $get('booking', '/internal/ota/allotments?status=PENDING', 'allotments');
            $exports = $try(fn () => array_values(array_filter($c->svc('billing', 'GET', '/internal/exports')['exports'], fn ($e) => $e['status'] === 'REQUESTED')));
            $ids = array_values(array_unique(array_column($over ?? [], 'reservationId')));
            $overRes = $ids ? ($try(fn () => array_column($c->svc('booking', 'GET', '/internal/reservations?limit=200&ids=' . implode(',', $ids))['reservations'], null, 'reservationId')) ?? []) : [];
            $items = [];
            foreach ($guar ?? [] as $g) {
                $m = $left($g['holdExpiresAt'] ?? null);
                $items[] = [0, $m ?? 999, $row('Pay at hotel: ' . $g['guestName'], $g['code'] . ' · ' . $g['roomTypeName'] . ' · ' . php_money((int) $g['amountMinor']), '/staff/approvals#a-g', [$m !== null && $m <= 5 ? 'badge-red' : 'badge-amber', $m !== null ? 'Hold ends in ' . $mins($m) : 'Waiting'])];
            }
            foreach ($over ?? [] as $o) {
                $r = $overRes[$o['reservationId']] ?? null;
                $items[] = [1, 0, $row('Early arrival: ' . ($r['guestName'] ?? 'a guest'), ($r ? $r['code'] . ' · arrives ' . d_short($r['checkIn']) . ' · ' : '') . $o['reason'], '/staff/approvals#a-o', ['badge-amber', 'Waiting'])];
            }
            foreach ($conf ?? [] as $b) {
                $items[] = [2, 0, $row('Room ' . $b['roomNumber'] . ' block in conflict', $b['reason'] . ' · ' . d_range($b['startDate'], $b['endDate']), '/staff/approvals#a-m', ['badge-red', 'Needs a decision'])];
            }
            $rc2 = $refunds ? $try(fn () => StaffFinance::codesFor($c, array_column($refunds, 'reservationId'))) ?? [] : [];
            foreach ($refunds ?? [] as $r) {
                $items[] = [3, 0, $row('Refund of ' . php_money((int) $r['amountMinor']) . (($rc2[$r['reservationId']][1] ?? '') !== '' ? ' for ' . $rc2[$r['reservationId']][1] : ''), staff_reason($r['reason']) . ' · asked ' . staff_when($r['createdAt']), '/staff/approvals#a-ref', ['badge-amber', 'Waiting'])];
            }
            foreach ($exports ?? [] as $x) {
                $items[] = [4, 0, $row('Accounting export ' . $x['batchRef'], d_range($x['periodFrom'], $x['periodTo']) . ' · net ' . php_money((int) $x['totalMinor']), '/staff/approvals#a-e', ['badge-amber', 'Waiting'])];
            }
            foreach ($allot ?? [] as $a) {
                $items[] = [5, 0, $row('Partner rooms: ' . $a['partnerName'], $a['quantity'] . ' x ' . $a['roomTypeName'] . ' · ' . d_range($a['startDate'], $a['endDate']), '/staff/approvals#a-a', ['badge-amber', 'Waiting'])];
            }
            usort($items, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $waiting = array_column($items, 2);
            $allFailed = $refunds === null && $guar === null && $conf === null && $over === null && $allot === null && $exports === null;
            $strip = array_merge([['Waiting for you', $allFailed ? '-' : (string) count($waiting), '/staff/approvals', $waiting ? 'decisions' : '', count($waiting) > 0]], $strip);
            $strip[] = ['Rooms not ready', $dash($managerHk['notReady']), '/staff/housekeeping', $managerHk['inspect'] ? $managerHk['inspect'] . ' to inspect' : '', false];
            $strip[] = ['Payments to match', $dash($pay === null ? null : count($pay)), '/staff/finance?show=open', '', false];
            $primary = count($waiting) > 0 ? ['Open approvals', '/staff/approvals'] : null;
            $lists[] = $list('Waiting for you', '/staff/approvals', 'Open approvals', $allFailed ? null : $waiting, 'Nothing is waiting for your decision.', 8);
            $lists[] = $list('Departures today', '/staff/reception?tab=departures', 'View all', $departureRows, 'No departures left today.');
            $lists[] = $list('Arrivals today', '/staff/reception?tab=arrivals', 'View all', $arrivalRows, 'No arrivals left today.');
            $lists[] = $list('Rooms out of service', '/staff/housekeeping', 'Open housekeeping', $managerHk['out'] === null ? null : array_map(fn ($r) => $row('Room ' . $r['roomNumber'], 'Floor ' . $r['floor'] . ' · ' . ($managerHk['typeName'][$r['roomTypeId']] ?? ''), '/staff/housekeeping', ['badge-red', 'Out of service']), $managerHk['out']), 'Every room is available.');
        }

        if ($role === 'it') {
            $q = $try(fn () => $c->privacy->queue(''));
            $h = $try(fn () => $c->oversight->health($c->user()));
            $overdue = $q === null ? 0 : count(array_filter($q, fn ($r) => $r['overdue'] && in_array($r['status'], ['OPEN', 'IN_REVIEW'], true)));
            $up = $h === null ? null : count(array_filter($h['services'], fn ($s) => $s['ok']));
            $total = $h === null ? 0 : count($h['services']);
            $review = 0;
            $alerts = [];
            foreach ($h['outbox'] ?? [] as $svc => $o) {
                $review += (int) ($o['review'] ?? 0);
                foreach ($o['stuck'] ?? [] as $s) {
                    $alerts[] = $row(ucfirst($svc) . ': ' . $s['eventType'], 'To ' . $s['handler'] . ' · ' . $s['attempts'] . ' tries' . (!empty($s['lastError']) ? ' · ' . staff_error_label($s['lastError']) : ''), '/staff/admin/health', ['badge-amber', 'Stuck']);
                }
            }
            foreach ($h['services'] ?? [] as $s) {
                if (!$s['ok']) {
                    array_unshift($alerts, $row(ucfirst($s['name']) . ' is not answering', 'Check the service and its logs', '/staff/admin/health', ['badge-red', 'Down']));
                }
            }
            foreach ($h['notifications']['attention'] ?? [] as $j) {
                $alerts[] = $row(staff_job_label((string) $j['type']) . ' failed', staff_error_label($j['last_error'] ?? null) . ' · ' . ($j['attempts'] ?? 0) . ' tries', '/staff/admin/health', ['badge-amber', 'Failed']);
            }
            $strip[] = ['Open privacy requests', $dash($q === null ? null : count($q)), '/staff/admin/privacy', $overdue ? $overdue . ' overdue' : '', $overdue > 0];
            $strip[] = ['Services up', $up === null ? '-' : $up . ' of ' . $total, '/staff/admin/health', $up !== null && $up < $total ? ($total - $up) . ' down' : '', $up !== null && $up < $total];
            $strip[] = ['Events to review', $h === null ? '-' : (string) ($review + count(array_filter($alerts, fn ($a) => $a['badge'][1] === 'Stuck'))), '/staff/admin/health', '', false];
            $strip[] = ['Emails failed', $h === null ? '-' : (string) $h['emails']['failed'], '/staff/admin/health', 'last 7 days', $h !== null && $h['emails']['failed'] > 0];
            $types = privacy_types();
            $lists[] = $list('Privacy requests', '/staff/admin/privacy', 'View all', $q === null ? null : array_map(fn ($r) => $row(($types[$r['type']] ?? $r['type']) . ': ' . $r['full_name'], 'Filed ' . staff_when($r['created_at']) . ' · answer due ' . staff_when($r['due_at']), '/staff/admin/privacy/' . $r['request_id'],
                $r['overdue'] ? ['badge-red', 'Overdue'] : null, '', ['Open', '/staff/admin/privacy/' . $r['request_id']]), $q), 'No open requests.');
            $lists[] = $list('Needs a look', '/staff/admin/health', 'System health', $h === null ? null : $alerts, 'Everything is running.');
        }

        if ($role === 'steward') {
            $d = $try(fn () => $c->svc('booking', 'GET', '/internal/guests/duplicates'));
            $why = ['email' => 'same email', 'phone' => 'same phone', 'name' => 'same name'];
            $primary = ['Review duplicates', '/staff/guests/duplicates'];
            $strip[] = ['Possible duplicate groups', $dash($d === null ? null : count($d['groups'])), '/staff/guests/duplicates', '', false];
            $strip[] = ['Active guests', $dash($d === null ? null : $d['activeGuests']), '/staff/guests', '', false];
            $lists[] = $list('Possible duplicates', '/staff/guests/duplicates', 'Review all', $d === null ? null : array_map(function ($g) use ($row, $why) {
                $names = array_column($g['guests'], 'fullName');
                $p = $g['pairs'][0]['reasons'] ?? [];
                return $row($names[0] . ' and ' . (count($names) > 2 ? (count($names) - 1) . ' more' : $names[1]), implode(', ', array_map(fn ($r) => $why[$r] ?? $r, $p)), '/staff/guests/duplicates', null, '', ['Review', '/staff/guests/duplicates']);
            }, $d['groups']), 'No possible duplicates right now.');
        }

        return ['strip' => $strip, 'lists' => $lists, 'primary' => $primary];
    }
}
