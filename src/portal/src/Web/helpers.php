<?php
declare(strict_types=1);

// Template helpers (plain functions so views stay short). Loaded once by View.
use Portal\Fmt;
use Portal\Web\Ctx;

function e(mixed $s): string
{
    return Fmt::e($s === null ? '' : (string) $s);
}

function php_money(int $minor): string
{
    return Fmt::php($minor);
}

function d(string $ymd): string
{
    return Fmt::date($ymd);
}

function dt(?string $utc): string
{
    return Fmt::dateTime($utc);
}

function csrf_field(Ctx $c): string
{
    return '<input type="hidden" name="_csrf" value="' . e($c->csrf()) . '">';
}

/** A POST form opener with the CSRF field. Close with </form>. */
function form_open(Ctx $c, string $action, string $class = '', string $extra = ''): string
{
    return '<form method="post" action="' . e($action) . '"' . ($class !== '' ? ' class="' . e($class) . '"' : '') . ($extra !== '' ? ' ' . $extra : '') . '>' . csrf_field($c);
}

/** @return array{0:string,1:string} badge class and label for a status word */
function badge_for(string $status): array
{
    $map = [
        'CONFIRMED' => ['badge-green', 'Confirmed'], 'CHECKED_IN' => ['badge-blue', 'In house'], 'CHECKED_OUT' => ['badge-slate', 'Checked out'],
        'HELD' => ['badge-amber', 'On hold'], 'EXPIRED' => ['badge-slate', 'Expired'], 'CANCELLED' => ['badge-red', 'Cancelled'], 'NO_SHOW' => ['badge-red', 'No-show'],
        'READY' => ['badge-green', 'Ready'], 'OCCUPIED' => ['badge-blue', 'Occupied'], 'DIRTY' => ['badge-amber', 'Dirty'], 'CLEANING' => ['badge-blue', 'Cleaning'], 'OUT_OF_SERVICE' => ['badge-red', 'Out of service'],
        'OPEN' => ['badge-amber', 'Open'], 'IN_PROGRESS' => ['badge-blue', 'In progress'], 'CLEANED' => ['badge-blue', 'Awaiting inspection'], 'DONE' => ['badge-green', 'Done'],
        'PENDING' => ['badge-amber', 'Pending'], 'APPROVED' => ['badge-green', 'Approved'], 'REJECTED' => ['badge-red', 'Rejected'], 'CONFLICT' => ['badge-red', 'Conflict'], 'RETURNED' => ['badge-slate', 'Returned'],
        'REQUESTED' => ['badge-amber', 'Requested'], 'COMPLETED' => ['badge-green', 'Completed'], 'CAPTURED' => ['badge-green', 'Paid'], 'REVIEW' => ['badge-red', 'Needs review'],
        'IN_REVIEW' => ['badge-blue', 'In review'], 'SENT' => ['badge-green', 'Sent'], 'LOGGED' => ['badge-slate', 'Logged'], 'FAILED' => ['badge-red', 'Failed'],
        'PAID' => ['badge-green', 'Paid'], 'PAY_AT_HOTEL' => ['badge-blue', 'Pay at hotel'], 'OTA_PREPAID' => ['badge-blue', 'Paid by partner'], 'NONE' => ['badge-slate', 'Not paid'],
        'DIRECT' => ['badge-slate', 'Website'], 'WALK_IN' => ['badge-slate', 'Walk-in'], 'OTA' => ['badge-blue', 'Travel partner'],
    ];
    return $map[$status] ?? ['badge-slate', ucwords(strtolower(str_replace('_', ' ', $status)))];
}

function badge(string $status): string
{
    [$cls, $label] = badge_for($status);
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

/** Labelled text field. $extra is raw attribute text, for example 'required autocomplete="email"'. */
function field(string $label, string $name, string $type = 'text', string $value = '', string $extra = '', string $hint = '', string $error = ''): string
{
    $id = 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name);
    $describedBy = trim(($hint !== '' ? $id . '-hint ' : '') . ($error !== '' ? $id . '-error' : ''));
    return '<div><label class="label" for="' . e($id) . '">' . e($label) . '</label><input class="input" id="' . e($id) . '" name="' . e($name) . '" type="' . e($type) . '" value="' . e($value) . '" ' . $extra
        . ($error !== '' ? ' aria-invalid="true"' : '') . ($describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '') . '>'
        . ($hint !== '' ? '<p class="hint" id="' . e($id) . '-hint">' . e($hint) . '</p>' : '')
        . ($error !== '' ? '<p class="mt-1.5 text-sm font-medium text-red-800" id="' . e($id) . '-error">' . e($error) . '</p>' : '') . '</div>';
}

/** @param array<string,string> $options value => label */
function select_field(string $label, string $name, array $options, string $selected = '', string $extra = ''): string
{
    $id = 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name);
    $o = '';
    foreach ($options as $v => $l) {
        $o .= '<option value="' . e((string) $v) . '"' . ((string) $v === $selected ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return '<div><label class="label" for="' . e($id) . '">' . e($label) . '</label><select class="input" id="' . e($id) . '" name="' . e($name) . '" ' . $extra . '>' . $o . '</select></div>';
}

function textarea_field(string $label, string $name, string $value = '', string $extra = '', string $hint = ''): string
{
    $id = 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name);
    return '<div><label class="label" for="' . e($id) . '">' . e($label) . '</label><textarea class="input" id="' . e($id) . '" name="' . e($name) . '" rows="3" ' . $extra . '>' . e($value) . '</textarea>'
        . ($hint !== '' ? '<p class="hint">' . e($hint) . '</p>' : '') . '</div>';
}

function checkbox_field(string $label, string $name, bool $checked = false, string $extra = ''): string
{
    $id = 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name);
    return '<div class="flex items-start gap-3"><input class="mt-0.5 size-5 shrink-0 rounded accent-clay-700" type="checkbox" id="' . e($id) . '" name="' . e($name) . '" value="1"' . ($checked ? ' checked' : '') . ' ' . $extra . '>'
        . '<label for="' . e($id) . '" class="text-sm text-ink-800">' . e($label) . '</label></div>';
}

/** Small inline icons (outline style, drawn here so no icon font or CDN is needed). */
function icon(string $name, string $class = 'size-5'): string
{
    $paths = [
        'check' => 'M4.5 12.75l6 6 9-13.5',
        'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 8.25h18M4.5 5.25h15a1.5 1.5 0 011.5 1.5v12a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 18.75v-12a1.5 1.5 0 011.5-1.5z',
        'user' => 'M15.75 6.75a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.5 20.25a7.5 7.5 0 0115 0',
        'bed' => 'M3 18.75V6M3 13.5h18v5.25M21 13.5v-1.5a3 3 0 00-3-3h-7.5v4.5M6.75 11.25a1.5 1.5 0 100-3 1.5 1.5 0 000 3z',
        'clock' => 'M12 6v6l3.75 2.25M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'shield' => 'M12 3l7.5 3v5.25c0 4.5-3 8.25-7.5 9.75-4.5-1.5-7.5-5.25-7.5-9.75V6L12 3zM9 12l2 2 4-4',
        'print' => 'M6.75 9V3.75h10.5V9M6.75 18H5.25a1.5 1.5 0 01-1.5-1.5v-6A1.5 1.5 0 015.25 9h13.5a1.5 1.5 0 011.5 1.5v6a1.5 1.5 0 01-1.5 1.5h-1.5M6.75 14.25h10.5V21H6.75v-6.75z',
        'download' => 'M12 3v12m0 0l-4.5-4.5M12 15l4.5-4.5M4.5 20.25h15',
        'menu' => 'M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5',
        'x' => 'M6 6l12 12M18 6L6 18',
        'alert' => 'M12 9v3.75m0 3.75h.008M10.29 3.86L1.82 18a1.5 1.5 0 001.29 2.25h16.78A1.5 1.5 0 0021.18 18L12.71 3.86a1.5 1.5 0 00-2.42 0z',
        'key' => 'M15.75 5.25a4.5 4.5 0 11-3.8 6.9L4.5 19.5v-3h-3v-3h3l5.4-5.4a4.5 4.5 0 015.85-2.85zM16.5 8.25h.01',
        'coffee' => 'M4.5 9h12v6a4.5 4.5 0 01-4.5 4.5H9A4.5 4.5 0 014.5 15V9zM16.5 10.5h1.5a2.25 2.25 0 010 4.5h-1.5M7.5 3.75c0 1.5 1.5 1.5 1.5 3M11.25 3.75c0 1.5 1.5 1.5 1.5 3',
        'shower' => 'M6 20.25V6.75a3 3 0 013-3h2.25M11.25 3.75h4.5M13.5 8.25v.01M16.5 8.25v.01M10.5 11.25v.01M13.5 11.25v.01M16.5 11.25v.01M12 14.25v.01M15 14.25v.01',
        'sparkle' => 'M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3zM18.5 16l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2z',
        'phone' => 'M6.75 2.25h10.5a1.5 1.5 0 011.5 1.5v16.5a1.5 1.5 0 01-1.5 1.5H6.75a1.5 1.5 0 01-1.5-1.5V3.75a1.5 1.5 0 011.5-1.5zM11.25 18.75h1.5',
        'wifi' => 'M8.4 15.4a5 5 0 017.2 0M5.3 12.3a9.4 9.4 0 0113.4 0M2.2 9.2a13.8 13.8 0 0119.6 0M12 19.2h.01',
        'search' => 'M21 21l-5.2-5.2M17.25 10.5a6.75 6.75 0 11-13.5 0 6.75 6.75 0 0113.5 0z',
        'arrow' => 'M7 17L17 7M8.25 7H17v8.75',
        'pin' => 'M12 21s-6.75-5.4-6.75-11.25a6.75 6.75 0 0113.5 0C18.75 15.6 12 21 12 21zM12 12.25a2.5 2.5 0 100-5 2.5 2.5 0 000 5z',
        'expand' => 'M3.75 8.25V3.75h4.5M20.25 8.25V3.75h-4.5M3.75 15.75v4.5h4.5M20.25 15.75v4.5h-4.5',
        'home' => 'M3 10.5L12 3.75l9 6.75M5.25 9v11.25h13.5V9M9.75 20.25v-6h4.5v6',
        'desk' => 'M3 9.75h18M4.5 9.75v10.5M19.5 9.75v10.5M8.25 6.75h7.5a1.5 1.5 0 011.5 1.5v1.5h-10.5v-1.5a1.5 1.5 0 011.5-1.5zM12 3.75v3',
        'globe' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3c2.25 2.4 3.4 5.4 3.4 9s-1.15 6.6-3.4 9c-2.25-2.4-3.4-5.4-3.4-9S9.75 5.4 12 3z',
        'wrench' => 'M14.7 6.3a4.5 4.5 0 005.86 5.86L13.5 19.2a2.12 2.12 0 01-3-3l7.04-7.04A4.5 4.5 0 0011.7 3.3l3 3z',
        'cash' => 'M2.25 7.5h19.5v10.5H2.25V7.5zM12 15.75a3 3 0 100-6 3 3 0 000 6zM5.25 10.5v3M18.75 10.5v3',
        'chart' => 'M3.75 20.25h16.5M6.75 16.5v-4.5M11.25 16.5V7.5M15.75 16.5v-6M20.25 16.5V4.5',
        'sliders' => 'M4.5 6h9M17.25 6h2.25M4.5 12h3M11.25 12h8.25M4.5 18h9M17.25 18h2.25M15.375 7.875a1.875 1.875 0 100-3.75 1.875 1.875 0 000 3.75zM9.375 13.875a1.875 1.875 0 100-3.75 1.875 1.875 0 000 3.75zM15.375 19.875a1.875 1.875 0 100-3.75 1.875 1.875 0 000 3.75z',
        'list' => 'M8.25 6.75h12M8.25 12h12M8.25 17.25h12M3.75 6.75h.01M3.75 12h.01M3.75 17.25h.01',
        'pulse' => 'M2.25 12h4.5l2.25-6 4.5 12 2.25-6h6',
        'logout' => 'M15.75 9V5.25a1.5 1.5 0 00-1.5-1.5h-7.5a1.5 1.5 0 00-1.5 1.5v13.5a1.5 1.5 0 001.5 1.5h7.5a1.5 1.5 0 001.5-1.5V15M12 12h9m0 0l-3-3m3 3l-3 3',
        'users' => 'M15 19.5a6 6 0 00-12 0M9 11.25a3.75 3.75 0 100-7.5 3.75 3.75 0 000 7.5zM21 19.5a5.25 5.25 0 00-4.5-5.2M15.75 4.1a3.75 3.75 0 010 7.05',
    ];
    $p = $paths[$name] ?? $paths['check'];
    return '<svg class="' . e($class) . '" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="' . e($p) . '"/></svg>';
}

/**
 * Split a tax-inclusive room total for display. Prices already include the Philippines' 12% VAT, so this only
 * shows what the total is made of; it never changes an amount.
 * @return array{rate:?int,net:int,vat:int} rate per room per night (null when it does not divide evenly)
 */
function price_parts(int $totalMinor, int $nights, int $rooms = 1): array
{
    $units = max(1, $nights) * max(1, $rooms);
    $net = (int) round($totalMinor / 1.12);
    return ['rate' => $totalMinor % $units === 0 ? intdiv($totalMinor, $units) : null, 'net' => $net, 'vat' => $totalMinor - $net];
}

/** The price breakdown rows used on the booking, payment and checkout pages. */
function price_rows(int $totalMinor, int $nights, int $rooms = 1): string
{
    $p = price_parts($totalMinor, $nights, $rooms);
    $what = $nights . ($nights === 1 ? ' night' : ' nights') . ($rooms > 1 ? ' x ' . $rooms . ' rooms' : '');
    $row = fn (string $k, string $v, string $cls = '') => '<div class="flex justify-between gap-3 ' . $cls . '"><dt class="min-w-0 text-ink-600">' . $k . '</dt><dd class="shrink-0 whitespace-nowrap tabular-nums text-ink-950">' . $v . '</dd></div>';
    return ($p['rate'] !== null ? $row(e(php_money($p['rate'])) . ' x ' . e($what), e(php_money($totalMinor))) : $row('Room, ' . e($what), e(php_money($totalMinor))))
        . $row('Price before VAT', e(php_money($p['net'])), 'text-sm')
        . $row('VAT (12%)', e(php_money($p['vat'])), 'text-sm')
        . '<div class="flex items-baseline justify-between gap-3 border-t border-ink-200 pt-3"><dt class="font-semibold text-ink-950">Total <span class="block text-xs font-normal text-ink-600">VAT included</span></dt><dd class="font-display text-2xl font-medium tabular-nums text-ink-950 sm:text-3xl">' . e(php_money($totalMinor)) . '</dd></div>';
}

/** Today's date in Manila as Y-m-d. */
function today(): string
{
    return Lib\Dates::manilaToday();
}

function plus_days(string $ymd, int $n): string
{
    return (new DateTimeImmutable($ymd))->modify(($n >= 0 ? '+' : '') . $n . ' day')->format('Y-m-d');
}

// ==== guest bot (phase 1) =====================================================================================
// Helpers for the guest pages. The staff bot does not edit this block.

/** Is free cancellation still open for a stay that starts on $checkIn? Check-in is 2:00 PM Manila time. */
function cancel_window(string $checkIn, int $hours, ?int $now = null): array
{
    $until = Lib\Dates::arrivalAt($checkIn) - $hours * 3600;
    return ['free' => ($now ?? time()) <= $until, 'until' => $until];
}

/** A moment in Manila time, in plain words: "Fri 18 Dec, 2:00 PM". The year is added when it is not this year: "Mon 18 Jan 2027, 2:00 PM". */
function manila_when(int $ts): string
{
    $t = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('Asia/Manila'));
    return $t->format('D j M' . ($t->format('Y') !== (new DateTimeImmutable(today()))->format('Y') ? ' Y' : '') . ', g:i A');
}

function nights_label(int $n): string
{
    return $n . ($n === 1 ? ' night' : ' nights');
}

/** Plain name for how a payment was made (never the raw code). */
function pay_method_label(?string $method, ?string $provider = null): string
{
    return match (strtoupper((string) $method)) {
        'CARD' => 'Card', 'CARD_TERMINAL' => 'Card at the front desk', 'GCASH' => 'GCash', 'PAYMAYA' => 'Maya', 'CASH' => 'Cash',
        default => match (strtoupper((string) $provider)) { 'PAYMONGO' => 'Online payment', '' => 'Payment', default => ucfirst(strtolower((string) $provider)) },
    };
}

/**
 * What a closed booking really cost. Cancelled and no-show bookings keep only the penalty (when the guest paid);
 * the rest goes back to the guest. $rc is the Billing receipt, when known, to tell "refunded" from "refund pending".
 * @return array{closed:bool,booked:int,charged?:int,refund?:int,label?:string,class?:string}
 */
function booking_money(array $r, ?array $rc = null): array
{
    $booked = (int) $r['amountMinor'];
    if (!in_array($r['status'], ['CANCELLED', 'NO_SHOW', 'EXPIRED'], true)) {
        return ['closed' => false, 'booked' => $booked];
    }
    $paid = $r['guarantee'] === 'PAID';
    $kept = $paid ? min((int) $r['penaltyMinor'], $booked) : 0;
    $back = $paid ? $booked - $kept : 0;
    $done = $rc !== null && $back > 0 && array_sum(array_map(fn ($x) => $x['status'] === 'COMPLETED' ? (int) $x['amountMinor'] : 0, $rc['refunds'])) >= $back;
    [$label, $class] = match (true) {
        !$paid => ['Not charged', 'badge-slate'],
        $back > 0 && $kept > 0 => $done ? ['Partly refunded', 'badge-green'] : ['Refund pending', 'badge-amber'],
        $back > 0 => $done ? ['Refunded', 'badge-green'] : ['Refund pending', 'badge-amber'],
        default => ['Charged', 'badge-slate'],
    };
    return ['closed' => true, 'booked' => $booked, 'charged' => $kept, 'refund' => $back, 'label' => $label, 'class' => $class];
}

/** A password box with the show/hide button (same markup as the register page). */
function password_field(string $label, string $name, string $autocomplete, string $extra = 'required', string $hint = '', string $error = ''): string
{
    $id = 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name);
    $describedBy = trim(($hint !== '' ? $id . '-hint ' : '') . ($error !== '' ? $id . '-error' : ''));
    $eye = '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle>';
    $svg = fn (string $kind, string $inner, string $hidden) => '<svg data-password-icon="' . $kind . '" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"' . $hidden . '>' . $inner . '</svg>';
    return '<div><label class="label" for="' . e($id) . '">' . e($label) . '</label><div class="password-field"><input class="input" id="' . e($id) . '" name="' . e($name) . '" type="password" value="" ' . $extra
        . ' autocomplete="' . e($autocomplete) . '"' . ($error !== '' ? ' aria-invalid="true"' : '') . ($describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '') . '>'
        . '<button class="password-toggle" type="button" data-password-toggle aria-controls="' . e($id) . '" aria-pressed="false" aria-label="Show ' . e(strtolower($label)) . '" data-show-label="Show ' . e(strtolower($label)) . '" data-hide-label="Hide ' . e(strtolower($label)) . '" hidden>'
        . $svg('masked', $eye . '<path d="m3 3 18 18"></path>', '') . $svg('revealed', $eye, ' hidden') . '</button></div>'
        . ($hint !== '' ? '<p class="hint" id="' . e($id) . '-hint">' . e($hint) . '</p>' : '')
        . ($error !== '' ? '<p class="mt-1.5 text-sm font-medium text-red-800" id="' . e($id) . '-error">' . e($error) . '</p>' : '') . '</div>';
}

/**
 * The cancellation promise for one stay, in plain words and true for the time of asking.
 * Inside the window only the first night is kept, so a longer stay is "partly refundable"; only a one-night stay is truly non-refundable.
 * @param ?int $totalMinor what the whole stay costs (needed to tell the two apart); null means the stay is one night
 * @return array{free:bool,until:int,text:string,title:string,chip:string,ack:string,back:int} text is plain (not HTML); title, chip and ack are the wording for the non-free case
 */
function cancel_terms(string $checkIn, int $hours, int $firstNightMinor, ?int $now = null, ?int $totalMinor = null): array
{
    $w = cancel_window($checkIn, $hours, $now);
    $back = max(0, ($totalMinor ?? $firstNightMinor) - $firstNightMinor);
    $short = 'You arrive in less than ' . $hours . ' hours.';
    $text = match (true) {
        $w['free'] => 'Free cancellation until ' . manila_when($w['until']) . ' (Manila time). After that, the first night (' . peso($firstNightMinor) . ') is kept.',
        $back > 0 => $short . ' If you cancel, we keep the first night (' . peso($firstNightMinor) . ') and refund ' . peso($back) . '.',
        default => 'Non-refundable. ' . $short . ' If you cancel, we keep the full amount (' . peso($firstNightMinor) . ').',
    };
    return $w + [
        'text' => $text,
        'back' => $back,
        'title' => $back > 0 ? 'First night is non-refundable' : 'This booking cannot be refunded',
        'chip' => $back > 0 ? 'First night non-refundable' : 'Non-refundable',
        'ack' => $back > 0 ? 'Tick the box to show you understand the first night cannot be refunded.' : 'Tick the box to show you understand this booking cannot be refunded.',
    ];
}

/** A date in Manila, short: "10 Jan 2027". For things that are due on a day, not at a time. */
function manila_date(?string $utc): string
{
    if ($utc === null || $utc === '') {
        return '';
    }
    return (new DateTimeImmutable(str_contains($utc, 'T') ? $utc : $utc . ' UTC'))->setTimezone(new DateTimeZone('Asia/Manila'))->format('j M Y');
}
// ==== end guest bot ==========================================================================================


// ==== guest bot (phase 2) =====================================================================================
// Design helpers for the guest pages: peso display, room photos, short date ranges. The staff bot does not edit this block.

/** Display price for cards and headlines: "₱3,800" for whole pesos, "₱3,800.50" when there are centavos. php_money() stays for emails and staff pages. */
function peso(int $minor): string
{
    return ($minor < 0 ? '-' : '') . '₱' . number_format(abs($minor) / 100, $minor % 100 === 0 ? 0 : 2);
}

/** Money where cents matter (receipts, totals with VAT): always two decimals, "₱3,800.00". */
function peso_exact(int $minor): string
{
    return ($minor < 0 ? '-' : '') . '₱' . number_format(abs($minor) / 100, 2);
}

/** The price breakdown rows for the guest booking pages, in pesos with two decimals. Same maths as price_rows(). */
function price_rows_peso(int $totalMinor, int $nights, int $rooms = 1): string
{
    $p = price_parts($totalMinor, $nights, $rooms);
    $what = $nights . ($nights === 1 ? ' night' : ' nights') . ($rooms > 1 ? ' x ' . $rooms . ' rooms' : '');
    $row = fn (string $k, string $v, string $cls = '') => '<div class="flex justify-between gap-3 ' . $cls . '"><dt class="min-w-0 text-ink-600">' . $k . '</dt><dd class="shrink-0 whitespace-nowrap tabular-nums text-ink-950">' . $v . '</dd></div>';
    return ($p['rate'] !== null ? $row(e(peso($p['rate'])) . ' x ' . e($what), e(peso_exact($totalMinor))) : $row('Room, ' . e($what), e(peso_exact($totalMinor))))
        . $row('Price before VAT', e(peso_exact($p['net'])), 'text-sm')
        . $row('VAT (12%)', e(peso_exact($p['vat'])), 'text-sm')
        . '<div class="flex items-baseline justify-between gap-3 border-t border-ink-200 pt-3"><dt class="font-semibold text-ink-950">Total <span class="block text-xs font-normal text-ink-600">VAT included</span></dt><dd class="font-display text-2xl font-medium tabular-nums text-ink-950 sm:text-3xl">' . e(peso_exact($totalMinor)) . '</dd></div>';
}

/**
 * The photos for a room type: our own set when there is one, else the single image the room type came with.
 * @param array $t a room type (needs slug and image) @return list<array{src:string,small:string,alt:string}>
 */
function room_photos(array $t): array
{
    $g = Portal\Hotel::gallery((string) ($t['slug'] ?? ''));
    if ($g) {
        return $g;
    }
    $img = '/assets/img/' . basename((string) ($t['image'] ?? ''));
    return [['src' => $img, 'small' => $img, 'alt' => 'A ' . ($t['name'] ?? '') . ' room']];
}

/** @return array{src:string,small:string,alt:string} the lead photo of a room type, by slug (for a booking, which only knows the slug) */
function room_photo_by_slug(string $slug, string $name = ''): array
{
    return room_photos(['slug' => $slug, 'name' => $name, 'image' => ''])[0];
}

/** "20–23 Dec", "30 Dec – 2 Jan", or with the year when it is not this year. */
function stay_range(string $in, string $out): string
{
    $a = new DateTimeImmutable($in);
    $b = new DateTimeImmutable($out);
    $y = $a->format('Y') !== (new DateTimeImmutable(today()))->format('Y') || $b->format('Y') !== $a->format('Y') ? ' Y' : '';
    if ($a->format('Ym') === $b->format('Ym')) {
        return $a->format('j') . '–' . $b->format('j M' . $y);
    }
    return $a->format('j M') . ' – ' . $b->format('j M' . $y);
}

/** "Today", "Tomorrow", "In 9 days": how far off a check-in date is, for the trips list. */
function days_until(string $ymd): string
{
    $n = (int) (new DateTimeImmutable(today()))->diff(new DateTimeImmutable($ymd))->format('%r%a');
    return $n <= 0 ? 'Today' : ($n === 1 ? 'Tomorrow' : 'In ' . $n . ' days');
}

/** One line of room facts: "32 m² · King bed · Sleeps 3". */
function room_facts(array $t): string
{
    return implode(' · ', [(int) $t['sizeSqm'] . ' m²', (string) $t['bedType'], 'Sleeps ' . (int) $t['maxGuests']]);
}
// ==== end guest bot (phase 2) =================================================================================


// ==== staff bot (phase 1) =====================================================================================
// Helpers for the staff pages. The guest bot does not edit this block.
// Dates, one family everywhere: d() "Fri, 11 Dec 2026", dt() "11 Dec 2026, 7:09 PM", d_short() "11 Dec". Never 11/12 or 2026-12-11.

/** A date with no year, for chart axes and tight spots: "11 Dec". */
function d_short(string $ymd): string
{
    return (new DateTimeImmutable($ymd))->format('j M');
}

/** A date range, written the same way everywhere: "Fri 11 to Tue 15 Dec 2026", "Mon 30 Nov to Wed 2 Dec 2026", one day "Thu, 19 Nov 2026". */
function d_range(string $from, string $to): string
{
    if ($from >= $to) {
        return d($from);
    }
    $a = new DateTimeImmutable($from);
    $b = new DateTimeImmutable($to);
    if ($a->format('Y') !== $b->format('Y')) {
        return d($from) . ' to ' . d($to);
    }
    $start = $a->format('M') === $b->format('M') ? $a->format('D j') : $a->format('D j M');
    return $start . ' to ' . $b->format('D j M Y');
}
/** Name of an email job for the IT pages: "Refund email" instead of EMAIL_REFUND. */
function staff_job_label(string $type): string
{
    return ['EMAIL_CONFIRMATION' => 'Booking confirmation email', 'EMAIL_CANCELLATION' => 'Cancellation email', 'EMAIL_REFUND' => 'Refund email', 'EMAIL_PASSWORD_RESET' => 'Password reset email'][$type]
        ?? ucfirst(strtolower(str_replace('_', ' ', $type)));
}

/** A stored error code in words. Text that is already a sentence is kept as it is. */
function staff_error_label(?string $err): string
{
    $err = trim((string) $err);
    if ($err === '') {
        return 'no reason recorded';
    }
    return ['NOT_FOUND' => 'the booking it belongs to was not found', 'UPSTREAM_ERROR' => 'another service did not answer'][$err]
        ?? (preg_match('/^[A-Z0-9_]+$/', $err) ? strtolower(str_replace('_', ' ', $err)) : $err);
}
/** A Philippine mobile number written one way: "+63 929 914 3883". Anything else is shown as typed. */
function staff_phone(?string $p): string
{
    $digits = preg_replace('/\D/', '', (string) $p);
    if (preg_match('/^(?:63|0)(9\d{2})(\d{3})(\d{4})$/', $digits, $m)) {
        return '+63 ' . $m[1] . ' ' . $m[2] . ' ' . $m[3];
    }
    return (string) $p;
}
/** "1 booking" / "2 bookings". */
function plural(int $n, string $one, ?string $many = null): string
{
    return $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
}

/** Plain name for how money moved. Staff never see the raw code. */
function staff_method(?string $method, ?string $provider = null): string
{
    return match (strtoupper((string) $method)) {
        'CARD' => 'Card', 'CARD_TERMINAL' => 'Card terminal', 'GCASH' => 'GCash', 'MAYA', 'PAYMAYA' => 'Maya', 'CASH' => 'Cash', 'PARTNER' => 'Paid by travel partner',
        default => match (strtoupper((string) $provider)) { 'PAYMONGO' => 'Online payment', 'OTA' => 'Paid by travel partner', 'ONSITE' => 'At the front desk', '' => 'Payment', default => ucfirst(strtolower((string) $provider)) },
    };
}

function staff_id_doc(?string $type): string
{
    return match ($type) { 'PASSPORT' => 'passport', 'DRIVERS_LICENSE' => "driver's license", 'NATIONAL_ID' => 'national ID', 'OTHER' => 'another government ID', default => 'a photo ID' };
}

function staff_reason(string $r): string
{
    return ['CANCELLATION' => 'Booking cancelled', 'NO_SHOW' => 'No-show', 'GOODWILL' => 'Goodwill', 'OVERCHARGE' => 'Overcharge', 'DUPLICATE_PAYMENT' => 'Duplicate payment', 'SERVICE_ISSUE' => 'Service issue', 'MANUAL' => 'Other'][$r]
        ?? ucfirst(strtolower(str_replace('_', ' ', $r)));
}

/** Staff roles, one label each, used by the users page and the audit log. */
function staff_roles(): array
{
    return ['reception' => 'Reception', 'housekeeping' => 'Housekeeping', 'maintenance' => 'Maintenance', 'cashier' => 'Cashier / finance', 'manager' => 'Manager', 'it' => 'IT / privacy lead', 'steward' => 'Data steward'];
}

/** What an audit entry did, in plain words. Unknown codes are spelled out instead of shown raw. */
function audit_action_label(string $a): string
{
    $known = [
        'auth.login' => 'Signed in', 'auth.login_failed' => 'Failed sign-in', 'user.created' => 'Staff account created', 'user.role_changed' => 'Role changed', 'user.totp_reset' => 'Second factor reset',
        'user.reset_link_sent' => 'Password reset link sent', 'user.disabled' => 'Account disabled', 'user.enabled' => 'Account enabled', 'stay.check_in' => 'Guest checked in', 'stay.early_check_in' => 'Guest checked in early',
        'stay.check_out' => 'Guest checked out', 'room.status' => 'Room status changed', 'room.inspected' => 'Room inspected and released', 'maintenance.requested' => 'Room block asked for', 'maintenance.approved' => 'Room block approved',
        'maintenance.rejected' => 'Room block declined', 'maintenance.conflict' => 'Room block in conflict', 'maintenance.retried' => 'Room block retried', 'override.requested' => 'Early arrival asked for',
        'override.approved' => 'Early arrival approved', 'override.rejected' => 'Early arrival declined', 'reservation.hold' => 'Room held', 'reservation.cancel' => 'Booking cancelled', 'reservation.no_show' => 'Marked no-show',
        'reservation.guarantee_requested' => 'Pay-at-hotel asked for', 'reservation.guarantee_approved' => 'Pay-at-hotel approved', 'payment.onsite' => 'Payment taken at the desk', 'payment.reconciled' => 'Payment matched',
        'payment.reconciled_batch' => 'Payments matched in a batch', 'folio.charge' => 'Charge added to a bill', 'refund.approved' => 'Refund approved', 'refund.rejected' => 'Refund declined', 'export.requested' => 'Accounting export prepared',
        'export.approved' => 'Accounting export approved', 'export.rejected' => 'Accounting export rejected', 'export.downloaded' => 'Accounting export downloaded', 'ota.allotment_requested' => 'Partner rooms asked for',
        'ota.allotment_approved' => 'Partner rooms approved', 'ota.allotment_rejected' => 'Partner rooms declined', 'ota.allotment_returned' => 'Unused partner rooms returned', 'ota.import' => 'Partner bookings imported',
        'guest.create' => 'Guest record created', 'guest.merge' => 'Guest records merged', 'roomtype.update' => 'Room type or rate changed', 'privacy.requested' => 'Privacy request filed', 'privacy.review_started' => 'Privacy request in review',
        'privacy.completed' => 'Privacy request completed', 'privacy.rejected' => 'Privacy request declined', 'privacy.correct_guest' => 'Guest details corrected', 'privacy.anonymize_guest' => 'Guest details removed',
    ];
    return $known[$a] ?? ucfirst(str_replace(['.', '_'], ' ', $a));
}

/** One plain sentence for an audit entry's detail. */
function audit_detail_text(?array $d): string
{
    if (!$d) {
        return '';
    }
    $word = fn (string $s) => strtolower(str_replace('_', ' ', $s));
    $parts = [];
    if (isset($d['room'])) {
        $parts[] = 'Room ' . $d['room'];
    }
    if (isset($d['from'], $d['to']) && is_string($d['from']) && is_string($d['to'])) {
        $parts[] = ucfirst($word($d['from'])) . ' to ' . $word($d['to']);
    }
    foreach (['code' => 'Booking ', 'batch' => 'Batch '] as $k => $pre) {
        if (isset($d[$k]) && is_scalar($d[$k])) {
            $parts[] = $pre . $d[$k];
        }
    }
    if (isset($d['amountMinor']) && is_numeric($d['amountMinor'])) {
        $parts[] = php_money((int) $d['amountMinor']);
    }
    if (isset($d['role']) && is_string($d['role'])) {
        $parts[] = (isset($d['from']) ? '' : 'Role: ') . (staff_roles()[$d['role']] ?? $word($d['role']));
    }
    foreach (['reason' => 'Reason: ', 'note' => 'Note: ', 'override' => 'Reason: '] as $k => $pre) {
        if (isset($d[$k]) && is_string($d[$k]) && $d[$k] !== '') {
            $parts[] = $pre . $d[$k];
        }
    }
    foreach (['count' => 'payment', 'reservationsMoved' => 'booking', 'rows' => 'line'] as $k => $unit) {
        if (isset($d[$k]) && is_numeric($d[$k])) {
            $parts[] = plural((int) $d[$k], $unit) . ($k === 'reservationsMoved' ? ' moved' : '');
        }
    }
    return implode('. ', $parts);
}

/** Hidden field that sends the person back to the same filtered list after a row action. Only same-site paths are accepted by Ctx::backTo(). */
function back_field(): string
{
    return '<input type="hidden" name="back" value="' . e((string) ($_SERVER['REQUEST_URI'] ?? '')) . '">';
}
/** One name for each kind of privacy request, used in the queue and on the detail page. */
function privacy_types(): array
{
    return ['ACCESS' => 'Copy of data', 'CORRECTION' => 'Correction', 'DELETION' => 'Deletion'];
}

/** The status of a privacy request. The tab says "Declined", so the badge says it too. */
function privacy_badge(string $status): string
{
    [$cls] = badge_for($status);
    return '<span class="badge ' . $cls . '">' . e(['OPEN' => 'Open', 'IN_REVIEW' => 'In review', 'COMPLETED' => 'Completed', 'REJECTED' => 'Declined'][$status] ?? ucfirst(strtolower($status))) . '</span>';
}
/** What kind of thing an audit entry is about. */
function audit_target_label(string $type): string
{
    return ['reservation' => 'Booking', 'room' => 'Room', 'account' => 'Account', 'refund' => 'Refund', 'payment' => 'Payment', 'export' => 'Accounting export', 'guest' => 'Guest',
        'room_type' => 'Room type', 'ota_allotment' => 'Partner rooms', 'ota_import' => 'Partner import', 'maintenance_block' => 'Room block', 'privacy_request' => 'Privacy request'][$type]
        ?? ucfirst(str_replace('_', ' ', $type));
}

// ==== end staff bot ==========================================================================================
// ==== staff bot (phase 2) =====================================================================================
// Design helpers for the staff pages. The guest bot does not edit this block.

/**
 * Sidebar icons, one glyph per meaning and none reused anywhere else (so a glyph tells you the page). Used only in the staff menu.
 * An unknown name draws nothing, so a typo shows up as a missing icon instead of as a wrong one.
 */
function staff_icon(string $name, string $class = 'size-[1.125rem]'): string
{
    $paths = [
        'dashboard' => 'M4.5 4.5h6v6h-6zM13.5 4.5h6v6h-6zM4.5 13.5h6v6h-6zM13.5 13.5h6v6h-6z',
        'approvals' => 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'frontdesk' => 'M15.75 5.25a4.5 4.5 0 11-3.8 6.9L4.5 19.5v-3h-3v-3h3l5.4-5.4a4.5 4.5 0 015.85-2.85zM16.5 8.25h.01',
        'walkin' => 'M6.75 3v2.25M17.25 3v2.25M3 8.25h18M4.5 5.25h15a1.5 1.5 0 011.5 1.5v12a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 18.75v-12a1.5 1.5 0 011.5-1.5zM12 11.25v6M9 14.25h6',
        'guests' => 'M3 6.75h18v10.5H3zM8.25 12.75a1.75 1.75 0 100-3.5 1.75 1.75 0 000 3.5zM5.5 15.5a2.75 2.75 0 015.5 0M13.5 10.5h4.5M13.5 13.5h3',
        'housekeeping' => 'M3 18.75V6M3 13.5h18v5.25M21 13.5v-1.5a3 3 0 00-3-3h-7.5v4.5M6.75 11.25a1.5 1.5 0 100-3 1.5 1.5 0 000 3z',
        'maintenance' => 'M21.75 6.75a4.5 4.5 0 01-4.884 4.484c-1.076-.091-2.264.071-2.95.904l-7.152 8.684a2.548 2.548 0 11-3.586-3.586l8.684-7.152c.833-.686.995-1.874.904-2.95a4.5 4.5 0 016.336-4.486l-3.276 3.276a3.004 3.004 0 002.25 2.25l3.276-3.276c.256.565.398 1.192.398 1.852z',
        'payments' => 'M2.25 8.25h19.5M2.25 9h19.5M5.25 14.25h6M5.25 16.5h3M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z',
        'reports' => 'M3.75 20.25h16.5M6.75 16.5v-4.5M11.25 16.5V7.5M15.75 16.5v-6M20.25 16.5V4.5',
        'partners' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3c2.25 2.4 3.4 5.4 3.4 9s-1.15 6.6-3.4 9c-2.25-2.4-3.4-5.4-3.4-9S9.75 5.4 12 3z',
        'rates' => 'M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3zM6 6h.008v.008H6z',
        'duplicates' => 'M16.5 8.25V6a2.25 2.25 0 00-2.25-2.25H6A2.25 2.25 0 003.75 6v8.25A2.25 2.25 0 006 16.5h2.25m8.25-8.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-7.5A2.25 2.25 0 018.25 18v-1.5m8.25-8.25h-6a2.25 2.25 0 00-2.25 2.25v6',
        'users' => 'M15 19.5a6 6 0 00-12 0M9 11.25a3.75 3.75 0 100-7.5 3.75 3.75 0 000 7.5zM21 19.5a5.25 5.25 0 00-4.5-5.2M15.75 4.1a3.75 3.75 0 010 7.05',
        'privacy' => 'M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75M6.75 21.75h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z',
        'audit' => 'M8.25 6.75h12M8.25 12h12M8.25 17.25h12M3.75 6.75h.01M3.75 12h.01M3.75 17.25h.01',
        'health' => 'M2.25 12h4.5l2.25-6 4.5 12 2.25-6h6',
    ];
    if (!isset($paths[$name])) {
        return '';
    }
    return '<svg class="' . e($class) . '" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="' . e($paths[$name]) . '"/></svg>';
}

/** An empty list: one plain sentence and, when there is a next step, one link. */
function staff_empty(string $text, string $linkHref = '', string $linkText = ''): string
{
    return '<div class="empty"><p class="font-medium text-ink-900">' . e($text) . '</p>'
        . ($linkHref !== '' ? '<a class="btn btn-secondary" href="' . e($linkHref) . '">' . e($linkText) . '</a>' : '') . '</div>';
}

/** A time for a list: "today 8:36 AM", "9 Dec, 5:24 PM", or with the year when it is not this year. Shorter than dt() and as clear. */
function staff_when(?string $utc): string
{
    $full = dt($utc);
    [$day, $time] = array_pad(explode(', ', $full, 2), 2, '');
    $today = (new DateTimeImmutable(today()))->format('j M Y');
    if ($day === $today) {
        return 'today ' . $time;
    }
    return str_ends_with($day, substr($today, -4)) && $time !== '' ? substr($day, 0, -5) . ', ' . $time : $full;
}
// ==== end staff bot (phase 2) =================================================================================
