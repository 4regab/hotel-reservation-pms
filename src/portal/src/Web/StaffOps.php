<?php
declare(strict_types=1);

namespace Portal\Web;

use Closure;
use Lib\ApiException;
use Lib\Router;
use Lib\Uuid;

/** Housekeeping board, maintenance blocks, the manager's approvals queue, rates and OTA partner allotments. */
final class StaffOps
{
    public static function register(Router $router, Closure $web): void
    {
        $g = fn (string $path, callable $h) => $router->add('GET', $path, $web($h));
        $p = fn (string $path, callable $h) => $router->add('POST', $path, $web($h));

        $g('/staff/housekeeping', self::housekeeping(...));
        $p('/staff/housekeeping/rooms/{id}/status', self::roomStatus(...));
        $p('/staff/housekeeping/tasks/{id}/clean', self::markClean(...));
        $p('/staff/housekeeping/tasks/{id}/inspect', self::inspect(...));
        $g('/staff/maintenance', self::maintenance(...));
        $p('/staff/maintenance', self::maintenancePost(...));

        $g('/staff/approvals', self::approvals(...));
        $p('/staff/approvals/refunds/{id}/{verb}', self::refundDecision(...));
        $p('/staff/approvals/maintenance/{id}/{verb}', self::maintenanceDecision(...));
        $p('/staff/approvals/overrides/{id}/{verb}', self::overrideDecision(...));
        $p('/staff/approvals/exports/{id}/{verb}', self::exportDecision(...));
        $p('/staff/approvals/guarantees/{id}/decline', self::guaranteeDecline(...));
        $p('/staff/ota/allotments/{id}/{verb}', self::allotmentDecision(...));

        $g('/staff/settings', self::settings(...));
        $p('/staff/settings/room-types/{id}', self::settingsPost(...));

        $g('/staff/ota', self::ota(...));
        $p('/staff/ota/allotments', self::allotmentRequest(...));
        $p('/staff/ota/import', self::otaImport(...));
        $g('/staff/ota/template.csv', self::otaTemplate(...));
    }

    // ---- housekeeping -----------------------------------------------------------------------------------------

    public static function housekeeping(Ctx $c): array
    {
        $c->require('housekeeping', 'manager', 'reception');   // reception only looks (the view hides every action for them)
        // Only rooms of the types that are for sale: a retired or test room type never shows up on the board or in its counts.
        $types = StaffSite::activeTypes($c);
        $rooms = StaffSite::sellableRooms($c);
        $mine = array_column($rooms, 'roomId');
        $tasks = array_values(array_filter($c->svc('roomops', 'GET', '/internal/cleaning-tasks')['tasks'], fn ($t) => in_array($t['roomId'], $mine, true)));
        $byRoom = [];
        foreach ($tasks as $t) {
            $byRoom[$t['roomId']] = $t;
        }
        $floors = [];
        foreach ($rooms as $r) {
            $floors[$r['floor']][] = $r;
        }
        ksort($floors);
        $counts = array_count_values(array_column($rooms, 'readiness'));
        // A repair that is running, coming up or waiting for the manager shows on its room's row. Finished and declined ones do not.
        $today = today();
        $blocks = [];
        foreach ($c->svc('roomops', 'GET', '/internal/maintenance-blocks')['blocks'] as $b) {
            if ($b['status'] !== 'REJECTED' && $b['endDate'] > $today && in_array($b['roomId'], $mine, true)) {
                $blocks[$b['roomId']][] = $b;
            }
        }
        $names = $c->accounts->names(array_values(array_filter(array_unique(array_column($tasks, 'assignee')))));
        return View::page($c, 'staff/housekeeping', ['tasks' => $tasks, 'floors' => $floors, 'byRoom' => $byRoom, 'types' => $types, 'counts' => $counts, 'me' => $c->user()['accountId'],
            'report' => $c->q('report'), 'blocks' => $blocks, 'names' => $names, 'readOnly' => $c->role() === 'reception', 'requestId' => Uuid::v4(), 'today' => $today, 'rooms' => $rooms], 'Housekeeping');
    }

    public static function roomStatus(Ctx $c, string $id): array
    {
        $c->require('housekeeping', 'manager');
        return $c->act(function () use ($c, $id): void {
            $status = $c->post('status');
            $reason = $c->post('reason');
            if ($status === 'OUT_OF_SERVICE' && $reason === '') {
                throw new ApiException(422, 'INVALID_REQUEST', 'Say why the room is going out of service.');
            }
            $c->svc('roomops', 'PATCH', '/internal/rooms/' . $id . '/status', ['status' => $status, 'expectedVersion' => (int) $c->post('version')] + ($reason !== '' ? ['reason' => $reason] : []));
        }, 'Room updated.', '/staff/housekeeping');
    }
    public static function markClean(Ctx $c, string $id): array
    {
        $c->require('housekeeping', 'manager');
        return $c->act(fn () => $c->svc('roomops', 'POST', '/internal/cleaning-tasks/' . $id . '/clean', []), 'Marked clean. It now waits for inspection.', '/staff/housekeeping');
    }

    public static function inspect(Ctx $c, string $id): array
    {
        $c->require('housekeeping', 'manager');
        return $c->act(fn () => $c->svc('roomops', 'POST', '/internal/cleaning-tasks/' . $id . '/inspect', []), 'Inspected. The room is ready for sale.', '/staff/housekeeping');
    }

    // ---- maintenance ------------------------------------------------------------------------------------------

    public static function maintenance(Ctx $c): array
    {
        $c->require('housekeeping', 'maintenance', 'manager', 'reception');
        if ($c->role() === 'housekeeping') {
            // Housekeepers report a repair from the Housekeeping board, so this page is not theirs. They are sent there, not refused.
            return View::redirect('/staff/housekeeping');
        }
        $blocks = $c->svc('roomops', 'GET', '/internal/maintenance-blocks')['blocks'];
        $rooms = [];
        if ($c->can('maintenance.request')) {
            $rooms = StaffSite::sellableRooms($c);
            $mine = array_column($rooms, 'roomId');
            $blocks = array_values(array_filter($blocks, fn ($b) => in_array($b['roomId'], $mine, true)));
        }
        return View::page($c, 'staff/maintenance', ['blocks' => $blocks, 'rooms' => $rooms, 'requestId' => Uuid::v4(), 'today' => today()], 'Maintenance');
    }

    public static function maintenancePost(Ctx $c): array
    {
        $c->require('housekeeping', 'maintenance', 'manager');
        // Housekeeping reports from its own board and always returns there. Everyone else goes back to the page they used.
        $back = $c->role() === 'housekeeping' ? '/staff/housekeeping' : $c->backTo('/staff/maintenance');
        try {
            $c->checkCsrf();
            $c->svc('roomops', 'POST', '/internal/maintenance-blocks', ['requestId' => $c->post('requestId'), 'roomId' => $c->post('roomId'), 'startDate' => $c->post('startDate'), 'endDate' => $c->post('endDate'), 'reason' => $c->post('reason')]);
            $c->flash('ok', 'Room blocked. It will not be sold for those dates.');
        } catch (ApiException $e) {
            if ($e->errorCode === 'MAINTENANCE_CONFLICT') {
                // Not a success: the room is NOT blocked yet. Shown as a warning so nobody thinks the work is covered.
                $c->flash('warn', 'The room is not blocked yet. A guest or a full house is in the way, so the request went to the manager to decide.');
            } else {
                $c->flash('error', Ctx::friendly($e));
            }
        }
        return View::redirect($back);
    }

    // ---- approvals --------------------------------------------------------------------------------------------

    public static function approvals(Ctx $c): array
    {
        $c->require('manager');
        $get = function (string $svc, string $path, string $key) use ($c): array {
            try {
                return $c->svc($svc, 'GET', $path)[$key];
            } catch (ApiException) {
                return [];
            }
        };
        $one = function (string $id) use ($c): ?array {
            try {
                return $c->svc('booking', 'GET', '/internal/reservations/' . $id);
            } catch (ApiException) {
                return null;
            }
        };
        $refunds = $get('billing', '/internal/refunds?status=REQUESTED', 'refunds');
        $overrides = $get('roomops', '/internal/arrival-overrides', 'overrides');
        $exports = array_values(array_filter($get('billing', '/internal/exports', 'exports'), fn ($e) => $e['status'] === 'REQUESTED'));
        $res = [];
        foreach ($refunds as $r) {
            $res[$r['reservationId']] ??= $one($r['reservationId']);
        }
        foreach ($overrides as $o) {
            $res[$o['reservationId']] ??= $one($o['reservationId']);
        }
        $names = $c->accounts->names(array_merge(array_column($refunds, 'requestedBy'), array_column($overrides, 'requestedBy'), array_column($exports, 'requestedBy')));
        return View::page($c, 'staff/approvals', [
            'refunds' => $refunds, 'refundRes' => array_filter($res), 'me' => $c->user()['accountId'], 'names' => $names,
            'guarantees' => $get('booking', '/internal/reservations?guaranteeRequested=1', 'reservations'),
            'conflicts' => $get('roomops', '/internal/maintenance-blocks?status=CONFLICT', 'blocks'),
            'overrides' => $overrides,
            'allotments' => $get('booking', '/internal/ota/allotments?status=PENDING', 'allotments'),
            'exports' => $exports,
        ], 'Approvals');
    }

    private static function verb(string $v): string
    {
        return in_array($v, ['approve', 'reject', 'retry', 'return'], true) ? $v : throw new ApiException(404, 'NOT_FOUND');
    }

    public static function refundDecision(Ctx $c, string $id, string $verb): array
    {
        $c->require('manager');
        $verb = self::verb($verb);
        return $c->act(function () use ($c, $id, $verb): void {
            $c->svc('billing', 'POST', '/internal/refunds/' . $id . '/' . $verb, $verb === 'reject' ? ['note' => $c->post('note')] : []);
        }, $verb === 'approve' ? 'Refund approved and sent.' : 'Refund declined.', $c->backTo('/staff/approvals#a-ref'), $c->backTo('/staff/approvals#a-ref'));
    }

    public static function maintenanceDecision(Ctx $c, string $id, string $verb): array
    {
        $c->require('manager');
        $verb = self::verb($verb);
        return $c->act(function () use ($c, $id, $verb): void {
            $c->svc('roomops', 'POST', '/internal/maintenance-blocks/' . $id . '/' . $verb, ['note' => $c->post('note')]);
        }, $verb === 'retry' ? 'Block approved.' : 'Block rejected.', '/staff/approvals#a-m');
    }

    public static function overrideDecision(Ctx $c, string $id, string $verb): array
    {
        $c->require('manager');
        $verb = self::verb($verb);
        return $c->act(fn () => $c->svc('roomops', 'POST', '/internal/arrival-overrides/' . $id . '/' . $verb, []), $verb === 'approve' ? 'Early arrival approved.' : 'Early arrival declined.', '/staff/approvals#a-o');
    }

    public static function exportDecision(Ctx $c, string $id, string $verb): array
    {
        $c->require('manager');
        $verb = self::verb($verb);
        return $c->act(function () use ($c, $id, $verb): void {
            if ($verb === 'reject' && $c->post('note') === '') {
                throw new ApiException(422, 'INVALID_REQUEST', 'Say why you are rejecting this export.');
            }
            $c->svc('billing', 'POST', '/internal/exports/' . $id . '/' . $verb, $verb === 'reject' ? ['note' => $c->post('note')] : []);
        }, $verb === 'approve' ? 'Export approved. Finance can download it.' : 'Export rejected.', '/staff/approvals#a-e');
    }

    public static function guaranteeDecline(Ctx $c, string $id): array
    {
        $c->require('manager');
        return $c->act(fn () => $c->svc('booking', 'POST', '/internal/reservations/' . $id . '/decline-guarantee', []), 'Pay at hotel declined. The hold carries on until it ends, so reception can still take a payment.', '/staff/approvals#a-g');
    }

    public static function allotmentDecision(Ctx $c, string $id, string $verb): array
    {
        $c->require('manager');
        $verb = self::verb($verb);
        return $c->act(fn () => $c->svc('booking', 'POST', '/internal/ota/allotments/' . $id . '/' . $verb, []), match ($verb) {
            'approve' => 'Allotment approved. The rooms are set aside for the partner.', 'reject' => 'Allotment declined.', default => 'Unused rooms returned to direct sales.',
        }, $c->backTo('/staff/approvals#a-a'));
    }
    // ---- rates and room types -------------------------------------------------------------------------------

    public static function settings(Ctx $c): array
    {
        $c->require('manager');
        return View::page($c, 'staff/settings', ['types' => $c->svc('booking', 'GET', '/internal/room-types')['roomTypes']], 'Rates and room types');
    }

    public static function settingsPost(Ctx $c, string $id): array
    {
        $c->require('manager');
        return $c->act(function () use ($c, $id): void {
            $minor = StaffSite::centavos($c->post('rate'));
            if ($minor < 100000 || $minor > 5000000) {
                throw new ApiException(422, 'INVALID_REQUEST', 'Enter a nightly rate between PHP 1,000 and PHP 50,000.');
            }
            $c->svc('booking', 'PATCH', '/internal/room-types/' . $id, [
                'nightlyMinor' => $minor, 'tagline' => $c->post('tagline'), 'description' => $c->post('description'), 'active' => $c->postFlag('active'),
            ]);
        }, 'Saved. New searches use the new rate. Existing bookings keep the price they were given.', '/staff/settings');
    }

    // ---- OTA partners --------------------------------------------------------------------------------------

    public static function ota(Ctx $c): array
    {
        $c->require('reception', 'manager');
        return View::page($c, 'staff/ota', [
            'partners' => $c->svc('booking', 'GET', '/internal/ota/partners')['partners'], 'types' => StaffSite::activeTypes($c),
            'allotments' => $c->svc('booking', 'GET', '/internal/ota/allotments')['allotments'], 'imports' => $c->svc('booking', 'GET', '/internal/ota/imports')['imports'],
        ], 'Travel partners');
    }

    public static function allotmentRequest(Ctx $c): array
    {
        $c->require('reception', 'manager');
        return $c->act(function () use ($c): void {
            // Checked here first so a mistake gets a plain message that says what to fix, not a service error.
            if ($c->post('roomTypeId') === '' || $c->post('partnerId') === '') {
                throw new ApiException(422, 'INVALID_REQUEST', 'Choose a partner and a room type.');
            }
            if ($c->post('endDate') <= $c->post('startDate')) {
                throw new ApiException(422, 'INVALID_REQUEST', '"Until" must be after "From".');
            }
            $c->svc('booking', 'POST', '/internal/ota/allotments', ['partnerId' => $c->post('partnerId'), 'roomTypeId' => $c->post('roomTypeId'), 'startDate' => $c->post('startDate'), 'endDate' => $c->post('endDate'), 'quantity' => (int) $c->post('quantity')]);
        }, $c->role() === 'manager' ? 'Allotment approved. The rooms are set aside.' : 'Allotment request sent to the manager.', '/staff/ota');
    }

    public static function otaImport(Ctx $c): array
    {
        $c->require('reception', 'manager');
        try {
            $c->checkCsrf();
            $f = $_FILES['csv'] ?? null;
            if (!is_array($f) || ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
                throw new ApiException(422, 'INVALID_REQUEST', 'Choose a CSV file to upload.');
            }
            if ((int) $f['size'] > 262144) {
                throw new ApiException(422, 'INVALID_REQUEST', 'The file is larger than 256 KB.');
            }
            $res = $c->svc('booking', 'POST', '/internal/ota/import', ['partnerId' => $c->post('partnerId'), 'filename' => (string) $f['name'], 'csv' => (string) file_get_contents((string) $f['tmp_name'])]);
            return View::page($c, 'staff/ota_result', ['res' => $res], 'Import result');
        } catch (ApiException $e) {
            $c->flash('error', Ctx::friendly($e));
            return View::redirect('/staff/ota');
        }
    }

    public static function otaTemplate(Ctx $c): array
    {
        $c->require('reception', 'manager');
        // The example row uses an allotment that still has rooms left, so it imports as it is. Falls back to Standard in 30 days.
        $type = 'Standard';
        $d = plus_days(today(), 30);
        foreach ($c->svc('booking', 'GET', '/internal/ota/allotments?status=APPROVED')['allotments'] as $a) {
            $day = max($a['startDate'], plus_days(today(), 1));
            if ((int) $a['reservedNights'] > (int) $a['usedNights'] && $day < $a['endDate']) {
                $type = $a['roomTypeName'];
                $d = $day;
                break;
            }
        }
        $csv = 'external_booking_id,check_in,check_out,room_type,guest_name,guest_email,guest_phone,quantity,amount_php' . "\nEX-10001,{$d}," . plus_days($d, 1) . ",{$type},Maria Lourdes Santos,maria@example.test,+63 917 555 0100,1,7600.00\n";
        return View::download($csv, 'partner-import-template.csv', 'text/csv; charset=utf-8');
    }
}
