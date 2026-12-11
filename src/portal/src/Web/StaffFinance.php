<?php
declare(strict_types=1);

namespace Portal\Web;

use Closure;
use Lib\ApiException;
use Lib\Dates;
use Lib\Http;
use Lib\Router;
use Lib\Routing;

/** Cashier and finance pages (payments, reconciliation, refunds, accounting exports) and the reports dashboard. */
final class StaffFinance
{
    public static function register(Router $router, Closure $web): void
    {
        $g = fn (string $path, callable $h) => $router->add('GET', $path, $web($h));
        $p = fn (string $path, callable $h) => $router->add('POST', $path, $web($h));
        $g('/staff/finance', self::finance(...));
        $p('/staff/finance/reconcile/{id}', self::reconcile(...));
        $p('/staff/finance/reconcile-batch', self::reconcileBatch(...));
        $p('/staff/finance/refunds', self::refundRequest(...));
        $p('/staff/finance/exports', self::exportRequest(...));
        $g('/staff/finance/exports/{id}/download', self::exportDownload(...));
        $g('/staff/reports', self::reports(...));
        $g('/staff/staying', self::stayingPage(...));
    }

    /**
     * Guests checked in right now, soonest to leave first, each with what they owe at this moment.
     * Only the first $limit get their bill read (one call each), so the dashboard stays quick; the rest have due = null.
     * @return ?array{total:int,rows:list<array{r:array,due:?int}>} null when Booking does not answer
     */
    public static function guestsStaying(Ctx $c, int $limit): ?array
    {
        try {
            $all = $c->svc('booking', 'GET', '/internal/reservations?status=CHECKED_IN&order=arrival&limit=200')['reservations'];
        } catch (ApiException) {
            return null;
        }
        usort($all, fn ($a, $b) => [$a['checkOut'], $a['guestName']] <=> [$b['checkOut'], $b['guestName']]);
        $rows = [];
        foreach (array_slice($all, 0, $limit) as $r) {
            try {
                [$st, $f] = $c->svcRaw('billing', 'GET', '/internal/folios/' . $r['reservationId']);
                $due = $st === 200 && ($f['folioOpen'] ?? false) ? (int) $f['balanceMinor'] : null;
            } catch (ApiException) {
                $due = null;
            }
            $rows[] = ['r' => $r, 'due' => $due];
        }
        return ['total' => count($all), 'rows' => $rows];
    }

    /** When a staying guest leaves, in words: "leaves today", "leaves 14 Dec" or "was due out 11 Dec". */
    public static function leaves(string $checkOut): string
    {
        $today = today();
        return $checkOut < $today ? 'was due out ' . d_short($checkOut) : ($checkOut === $today ? 'leaves today' : 'leaves ' . d_short($checkOut));
    }

    /** What a staying guest owes now, as a badge. "Paid so far" because the stay is still open: new charges can still come. */
    public static function dueBadge(?int $due): ?array
    {
        return $due === null ? null : ($due > 0 ? ['badge-red', php_money($due) . ' due'] : ['badge-green', 'Paid so far']);
    }

    /** GET /staff/staying: every guest checked in now, with their balance and a way into their bill (the cashier's list). */
    public static function stayingPage(Ctx $c): array
    {
        $c->require('cashier', 'manager');
        return View::page($c, 'staff/staying', ['staying' => self::guestsStaying($c, 200)], 'Guests staying');
    }

    /** Booking codes and guest names for a list of reservation ids. @return array<string,array{0:string,1:string}> */
    public static function codesFor(Ctx $c, array $reservationIds): array
    {
        $codes = [];
        foreach (array_chunk(array_values(array_unique($reservationIds)), 80) as $chunk) {
            foreach ($c->svc('booking', 'GET', '/internal/reservations?limit=200&ids=' . implode(',', $chunk))['reservations'] as $r) {
                $codes[$r['reservationId']] = [$r['code'], $r['guestName']];
            }
        }
        return $codes;
    }

    public static function finance(Ctx $c): array
    {
        $c->require('cashier', 'manager');
        $tab = in_array($c->q('tab'), ['payments', 'refunds', 'exports'], true) ? $c->q('tab') : 'payments';
        $to = Dates::isDate($c->q('to')) ? $c->q('to') : today();
        $from = Dates::isDate($c->q('from')) ? $c->q('from') : plus_days($to, -13);
        $error = '';
        if ($tab === 'payments' && ($to < $from || (strtotime($to) - strtotime($from)) / 86400 > 400)) {
            // A bad range keeps the page and the form: say what is wrong and show the last 14 days.
            $error = 'Choose a range where "To" is on or after "From", at most 400 days apart. Showing the last 14 days instead.';
            $to = today();
            $from = plus_days($to, -13);
        }
        $vars = ['tab' => $tab, 'from' => $from, 'to' => $to, 'me' => $c->user()['accountId'], 'error' => $error];
        if ($tab === 'payments') {
            $filter = $c->q('show') === 'open' ? '&reconciled=0' : '';
            $pay = $c->svc('billing', 'GET', '/internal/payments?from=' . $from . '&to=' . $to . $filter)['payments'];
            $bq = $c->q('bq');
            // Find a booking by code, guest name or email, so the bill is one click away without the front desk page.
            $found = $bq !== '' ? $c->svc('booking', 'GET', '/internal/reservations?limit=20&q=' . rawurlencode($bq))['reservations'] : [];
            // 25 payments a page, so a phone does not scroll through hundreds of cards.
            $per = 25;
            $page = max(1, min((int) ceil(max(1, count($pay)) / $per), (int) $c->q('page', '1')));
            $slice = array_slice($pay, ($page - 1) * $per, $per);
            $vars += ['payments' => $slice, 'payTotal' => count($pay), 'page' => $page, 'per' => $per, 'codes' => self::codesFor($c, array_column($slice, 'reservationId')), 'show' => $c->q('show'), 'bq' => $bq, 'found' => $found, 'capped' => count($pay) >= 300];
        } elseif ($tab === 'refunds') {
            $status = in_array($c->q('status'), ['REQUESTED', 'COMPLETED', 'REJECTED'], true) ? $c->q('status') : '';
            $all = $c->svc('billing', 'GET', '/internal/refunds' . ($status !== '' ? '?status=' . $status : ''))['refunds'];
            // Requests still to decide come first, then sent refunds (latest sent on top), then declined ones.
            // Billing lists newest-asked first, so within a group that order stays when there is no sent time.
            $rank = ['REQUESTED' => 0, 'COMPLETED' => 1, 'REJECTED' => 2];
            usort($all, fn ($a, $b) => [$rank[$a['status']] ?? 3, (string) ($b['completedAt'] ?? '')] <=> [$rank[$b['status']] ?? 3, (string) ($a['completedAt'] ?? '')]);
            $per = 50;
            $page = max(1, min((int) ceil(max(1, count($all)) / $per), (int) $c->q('page', '1')));
            $slice = array_slice($all, ($page - 1) * $per, $per);
            $names = $c->accounts->names(array_column($slice, 'requestedBy'));
            $vars += ['refunds' => $slice, 'refundTotal' => count($all), 'page' => $page, 'per' => $per, 'status' => $status, 'codes' => self::codesFor($c, array_column($slice, 'reservationId')), 'names' => $names];
        } else {
            $vars += ['exports' => $c->svc('billing', 'GET', '/internal/exports')['exports']];
        }
        return View::page($c, 'staff/finance', $vars, 'Payments and finance');
    }

    public static function reconcile(Ctx $c, string $id): array
    {
        $c->require('cashier', 'manager');
        return $c->act(fn () => $c->svc('billing', 'POST', '/internal/payments/' . $id . '/reconcile', []), 'Payment matched.', $c->backTo('/staff/finance'));
    }

    public static function reconcileBatch(Ctx $c): array
    {
        $c->require('cashier', 'manager');
        return $c->act(function () use ($c): void {
            $r = $c->svc('billing', 'POST', '/internal/payments/batch/reconcile', ['date' => $c->post('date')]);
            $c->flash('ok', plural((int) $r['reconciled'], 'payment') . ' matched.');
        }, '', $c->backTo('/staff/finance'));
    }

    public static function refundRequest(Ctx $c): array
    {
        $u = $c->require('cashier', 'manager');
        return $c->act(function () use ($c): void {
            if (!in_array($c->post('reason'), ['GOODWILL', 'OVERCHARGE', 'DUPLICATE_PAYMENT', 'SERVICE_ISSUE'], true)) {
                throw new ApiException(422, 'INVALID_REQUEST', 'Choose a reason for the refund.');
            }
            $c->svc('billing', 'POST', '/internal/refunds', ['paymentId' => $c->post('paymentId'), 'amountMinor' => StaffSite::centavos($c->post('amount')), 'reason' => $c->post('reason', 'MANUAL')]);
        }, ($u['role'] === 'manager' ? 'Refund requested. Another manager must approve it.' : 'Refund requested. A manager must approve it.') . ' You can follow it on the Refunds tab.', $c->backTo('/staff/finance?tab=refunds'), $c->backTo('/staff/finance'));
    }
    public static function exportRequest(Ctx $c): array
    {
        $c->require('cashier', 'manager');
        return $c->act(fn () => $c->svc('billing', 'POST', '/internal/exports', ['from' => $c->post('from'), 'to' => $c->post('to')]), 'Export prepared. A manager must approve it before it can be downloaded.', '/staff/finance?tab=exports');
    }

    public static function exportDownload(Ctx $c, string $id): array
    {
        $c->require('cashier', 'manager');
        $d = $c->svc('billing', 'GET', '/internal/exports/' . $id . '/download');
        return View::download($d['csv'], $d['filename'], 'text/csv; charset=utf-8');
    }

    // ---- reports ----------------------------------------------------------------------------------------------

    public static function reports(Ctx $c): array
    {
        $c->require('manager', 'it', 'cashier');
        $today = today();
        $from = Dates::isDate($c->q('from')) ? $c->q('from') : plus_days($today, -29);
        $to = Dates::isDate($c->q('to')) ? $c->q('to') : plus_days($today, 14);
        $err = [];
        $call = function (string $svc, string $path) use ($c, &$err): ?array {
            try {
                return $c->svc($svc, 'GET', $path);
            } catch (ApiException $e) {
                $err[] = $svc;
                return null;
            }
        };
        $q = '?from=' . $from . '&to=' . $to;
        $occ = $call('booking', '/internal/reports/occupancy' . $q);
        $past = min($to, $today);
        $rev = $call('billing', '/internal/reports/revenue?from=' . $from . '&to=' . $past);
        $ops = $call('roomops', '/internal/reports/ops?from=' . $from . '&to=' . $past);
        $health = ['portal' => true];   // this server answers, or this page would not show. Same four services as the IT health page.
        foreach (['booking', 'roomops', 'billing'] as $svc) {
            [$code] = Http::call('GET', Routing::url($svc) . '/healthz', [], null, 3);
            $health[$svc] = $code === 200;
        }
        return View::page($c, 'staff/reports', ['occ' => $occ, 'rev' => $rev, 'ops' => $ops, 'health' => $health, 'from' => $from, 'to' => $to, 'today' => $today, 'unavailable' => $err], 'Reports');
    }
}
