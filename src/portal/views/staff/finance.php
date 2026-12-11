<?php /** @var Portal\Web\Ctx $c @var string $tab @var string $from @var string $to @var string $me @var string $error */
$mgr = $c->role() === 'manager';
$tabs = ['payments' => 'Payments', 'refunds' => 'Refunds', 'exports' => 'Accounting exports'];
// A manager decides refunds, so for them a request is "to decide", not "waiting for a manager".
$refundWord = ['REQUESTED' => $mgr ? 'To decide' : 'Waiting for a manager', 'COMPLETED' => 'Sent', 'REJECTED' => 'Declined'];
$refundCls = ['REQUESTED' => 'badge-amber', 'COMPLETED' => 'badge-green', 'REJECTED' => 'badge-slate'];
// The same two decisions as on the Approvals page, on this page too. Both come back here afterwards (back_field), so the filter stays.
// The decline reason sits in a small panel that opens over the rows below, so the row does not grow.
$approveBtn = fn (array $r, string $who) => form_open($c, '/staff/approvals/refunds/' . $r['refundId'] . '/approve', 'inline', 'data-confirm="' . e('Send ' . php_money($r['amountMinor']) . ' back' . $who . '?') . '"') . back_field()
    . '<button class="btn btn-primary btn-sm">Approve<span class="sr-only"> refund of ' . e(php_money($r['amountMinor'])) . $who . '</span></button></form>';
$declineBtn = fn (array $r) => '<details class="more text-left" data-menu="more"><summary class="btn btn-secondary btn-sm cursor-pointer">Decline&hellip;</summary><div class="more-pop w-72 max-w-[calc(100vw-3rem)] gap-2 p-3">'
    . form_open($c, '/staff/approvals/refunds/' . $r['refundId'] . '/reject', 'grid gap-2') . back_field()
    . '<label class="label" for="n-' . e($r['refundId']) . '">Reason</label><input class="input" id="n-' . e($r['refundId']) . '" name="note" required maxlength="200"><button class="btn btn-secondary btn-sm">Decline refund</button></form></div></details>'; ?>
<div class="container-page max-w-6xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Payments</h1>
  <nav aria-label="Payments sections" class="tabs mt-4"><?php foreach ($tabs as $k => $l) { ?><a class="tab" href="/staff/finance?tab=<?= e($k) ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= e($l) ?></a><?php } ?></nav>

<?php if ($tab === 'payments') { ?>
  <?php if ($error !== '') { ?><p class="alert alert-warn mt-4" role="alert"><?= e($error) ?></p><?php } ?>
  <form method="get" action="/staff/finance" class="mt-6 flex flex-wrap items-end gap-3" data-date-pair data-inclusive><input type="hidden" name="tab" value="payments">
    <?= field('From', 'from', 'date', $from, 'data-checkin') ?><?= field('To', 'to', 'date', $to, 'data-checkout') ?>
    <div><label class="label" for="show">Show</label><select class="input" id="show" name="show"><option value="">All payments</option><option value="open"<?= $show === 'open' ? ' selected' : '' ?>>Not matched yet</option></select></div>
    <button class="btn btn-secondary">Apply</button>
    <p class="hint w-full">Up to 400 days at a time.</p>
  </form>
  <form method="get" action="/staff/finance" class="mt-4 flex flex-wrap items-end gap-3" role="search"><input type="hidden" name="tab" value="payments">
    <div class="min-w-0 flex-1 sm:max-w-md"><label class="label" for="bq">Find a booking</label><input class="input" id="bq" name="bq" type="search" value="<?= e($bq) ?>" placeholder="Code, guest name or email"></div>
    <button class="btn btn-secondary">Search</button><?php if ($bq !== '') { ?><a class="btn btn-ghost" href="/staff/finance">Clear</a><?php } ?>
  </form>
  <?php if ($bq !== '') { ?>
    <?php if ($found) { ?><div class="table-wrap mt-3"><table class="table table-stack"><caption class="sr-only">Bookings found</caption>
      <thead><tr><th scope="col">Guest</th><th scope="col">Stay</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
      <tbody><?php foreach ($found as $f) { ?><tr><td class="cell-title"><?= e($f['guestName']) ?> <a class="code ml-1" href="/staff/reservations/<?= e($f['reservationId']) ?>"><?= e($f['code']) ?></a></td><td data-label="Stay" class="whitespace-nowrap"><?= e(d($f['checkIn'])) ?> &rarr; <?= e(d($f['checkOut'])) ?></td><td data-label="Status"><?= badge($f['status']) ?></td><td class="cell-action"><a class="btn btn-secondary btn-sm" href="/staff/reservations/<?= e($f['reservationId']) ?>">Open bill<span class="sr-only"> <?= e($f['code']) ?></span></a></td></tr><?php } ?></tbody></table></div>
    <?php } else { ?><div class="mt-3"><?= staff_empty('No booking matches "' . $bq . '".') ?></div><?php } ?>
  <?php } ?>
  <?php $days = []; for ($i = 1; $i <= 7; $i++) { $days[plus_days(today(), -$i)] = d(plus_days(today(), -$i)); } ?>
  <?= form_open($c, '/staff/finance/reconcile-batch', 'mt-4 flex flex-wrap items-end gap-3', 'data-confirm="Mark every unmatched payment up to the day you chose as matched with the bank or provider statement?"') . back_field() ?>
    <?= select_field('Match everything up to and including', 'date', $days, array_key_first($days)) ?><button class="btn btn-secondary">Mark all matched</button>
  </form>
  <?php if ($payments) { ?>
    <?php if ($capped) { ?><p class="mt-3 text-sm text-amber-900">Showing the newest 300 payments. Narrow the dates to see older ones.</p><?php } ?>
    <div class="table-wrap mt-4"><table class="table table-stack"><caption class="sr-only">Payments</caption>
      <thead><tr><th scope="col">Booking</th><th scope="col">Date (Manila)</th><th scope="col">How</th><th scope="col" class="num">Amount</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody><?php foreach ($payments as $p) { [$code, $name] = $codes[$p['reservationId']] ?? ['?', '']; $open = $p['status'] === 'CAPTURED' && !$p['reconciledAt']; ?>
        <tr><td class="cell-title"><a class="code" href="/staff/reservations/<?= e($p['reservationId']) ?>"><?= e($code) ?></a><span class="ml-1 text-sm font-normal text-ink-700 md:ml-0 md:block md:text-xs md:text-ink-600"><?= e($name) ?></span></td>
          <td data-label="Date" class="whitespace-nowrap"><?= e(d($p['day'])) ?></td>
          <td data-label="How"><?= e(staff_method($p['method'], $p['provider'])) ?><?php if (!str_starts_with((string) $p['providerPaymentId'], 'onsite-')) { ?><p class="max-w-48 truncate font-mono text-xs text-ink-600" title="<?= e($p['providerPaymentId']) ?>"><?= e($p['providerPaymentId']) ?></p><?php } ?></td>
          <td data-label="Amount" class="num whitespace-nowrap font-semibold"><?= e(php_money($p['amountMinor'])) ?></td>
          <td data-label="Status"><div class="flex flex-wrap gap-1"><?= badge($p['status']) ?><?php if ($p['refundStatus']) { ?><span class="badge badge-amber">Refund: <?= e($mgr && $p['refundStatus'] === 'REQUESTED' ? 'requested' : strtolower($refundWord[$p['refundStatus']] ?? $p['refundStatus'])) ?></span><?php } ?><?= $p['reconciledAt'] ? '<span class="badge badge-slate">Matched</span>' : ($open ? '<span class="badge badge-amber">Not matched</span>' : '') ?></div></td>
          <td class="cell-action">
            <?php if ($open) { echo form_open($c, '/staff/finance/reconcile/' . $p['paymentId'], 'inline') . back_field() . '<button class="btn btn-secondary btn-sm">Match<span class="sr-only"> payment ' . e($code) . '</span></button></form>'; } ?>
            <?php if ($p['status'] === 'CAPTURED' && !$p['refundStatus']) { ?><details><summary class="btn btn-ghost btn-sm cursor-pointer">Refund<span class="sr-only"> for <?= e($code) ?></span></summary>
              <?= form_open($c, '/staff/finance/refunds', 'mt-2 w-full space-y-2 rounded-lg border border-ink-200 bg-white p-3 sm:w-72', 'data-confirm="' . ($mgr ? 'Request a refund of {amount} for booking ' . e($code) . '? Another manager approves it.' : 'Ask a manager to approve a refund of {amount} for booking ' . e($code) . '?') . '"') . back_field() ?>
                <input type="hidden" name="paymentId" value="<?= e($p['paymentId']) ?>">
                <?= field('Amount (PHP)', 'amount', 'text', '', 'required inputmode="decimal" placeholder="Up to ' . e(number_format($p['amountMinor'] / 100, 2)) . '"') ?>
                <?= select_field('Reason', 'reason', ['' => 'Choose a reason', 'GOODWILL' => 'Goodwill', 'OVERCHARGE' => 'Overcharge', 'DUPLICATE_PAYMENT' => 'Duplicate payment', 'SERVICE_ISSUE' => 'Service issue'], '', 'required') ?>
                <button class="btn btn-primary btn-sm w-full"><?= $mgr ? 'Request refund' : 'Ask manager to approve' ?></button></form></details><?php } ?>
          </td></tr>
      <?php } ?></tbody></table></div>
    <?php $payPages = (int) ceil(max(1, $payTotal) / $per); $payLink = fn (int $pg) => '/staff/finance?' . http_build_query(array_filter(['tab' => 'payments', 'from' => $from, 'to' => $to, 'show' => $show, 'bq' => $bq, 'page' => $pg > 1 ? $pg : null], fn ($v) => $v !== null && $v !== '')); ?>
    <p class="mt-3 text-sm text-ink-600">Showing <?= e(($page - 1) * $per + 1) ?> to <?= e(($page - 1) * $per + count($payments)) ?> of <?= e($payTotal) ?>.
      <?php if ($page > 1) { ?><a class="link ml-2" href="<?= e($payLink($page - 1)) ?>">Newer</a><?php } ?><?php if ($page < $payPages) { ?><a class="link ml-2" href="<?= e($payLink($page + 1)) ?>">Older</a><?php } ?></p>
  <?php } else { ?><div class="mt-4"><?= staff_empty('No payments in this range.') ?></div><?php } ?>

<?php } elseif ($tab === 'refunds') {
    $chips = ['' => 'All', 'REQUESTED' => $refundWord['REQUESTED'], 'COMPLETED' => 'Sent', 'REJECTED' => 'Declined'];
    $pages = (int) ceil(max(1, $refundTotal) / $per);
    $link = fn (string $st, int $pg) => '/staff/finance?tab=refunds' . ($st !== '' ? '&status=' . $st : '') . ($pg > 1 ? '&page=' . $pg : ''); ?>
  <p class="mt-4 text-sm text-ink-600"><?= $mgr ? 'Approve or decline each request here or on the Approvals page. A refund you asked for yourself is decided by another manager.' : 'A refund request is approved by a manager who did not ask for it. Cashiers cannot approve their own requests.' ?></p>
  <nav aria-label="Filter refunds" class="tabs mt-4"><?php foreach ($chips as $k => $l) { ?><a class="tab" href="<?= e($link($k, 1)) ?>" <?= $status === $k ? 'aria-current="page"' : '' ?>><?= e($l) ?></a><?php } ?></nav>
  <?php if ($refunds) { ?><div class="table-wrap mt-4"><table class="table table-stack"><caption class="sr-only">Refunds</caption>
    <thead><tr><th scope="col">Booking</th><th scope="col">Asked</th><th scope="col" class="num">Amount</th><th scope="col">Reason</th><th scope="col">Asked by</th><th scope="col">Status</th><th scope="col">Note</th></tr></thead>
    <tbody><?php foreach ($refunds as $r) { [$code, $name] = $codes[$r['reservationId']] ?? ['?', '']; ?><tr>
      <td class="cell-title"><a class="code" href="/staff/reservations/<?= e($r['reservationId']) ?>"><?= e($code) ?></a><span class="ml-1 text-sm font-normal text-ink-700 md:ml-0 md:block md:text-xs md:text-ink-600"><?= e($name) ?></span></td>
      <td data-label="Asked" class="whitespace-nowrap"><?= e(dt($r['createdAt'])) ?></td>
      <td data-label="Amount" class="num whitespace-nowrap font-semibold"><?= e(php_money($r['amountMinor'])) ?><p class="text-xs font-normal text-ink-600">of <?= e(php_money($r['paymentMinor'])) ?></p></td><td data-label="Reason"><?= e(staff_reason($r['reason'])) ?></td>
      <td data-label="Asked by"><?= e($r['requestedBy'] === 'system' ? 'The system' : ($names[$r['requestedBy']] ?? 'Staff')) ?></td>
      <td data-label="Status"><?php if ($mgr && $r['status'] === 'REQUESTED') {
          // Billing refuses a refund approved by the person who asked for it, so a manager's own request waits for a second manager.
          if ($r['requestedBy'] === $me) { ?><span class="badge badge-amber">Another manager decides</span><p class="text-xs text-ink-600">You asked for this one.</p><?php }
          else { $who = $name !== '' ? ' to ' . $name . ' (' . $code . ')' : ''; ?><div class="flex flex-wrap items-center gap-2"><?= $approveBtn($r, $who) ?><?= $declineBtn($r) ?></div><?php }
        } else { ?><span class="badge <?= e($refundCls[$r['status']] ?? 'badge-slate') ?>"><?= e($refundWord[$r['status']] ?? $r['status']) ?></span><?php if ($r['completedAt']) { ?><p class="text-xs text-ink-600"><?= e(dt($r['completedAt'])) ?></p><?php } ?><?php } ?></td>
      <td<?= ($r['decisionNote'] ?? '') !== '' ? ' data-label="Note"' : '' ?>><?= e($r['decisionNote'] ?? '') ?></td></tr><?php } ?></tbody></table></div>
    <p class="mt-3 text-sm text-ink-600">Showing <?= e(($page - 1) * $per + 1) ?> to <?= e(($page - 1) * $per + count($refunds)) ?> of <?= e($refundTotal) ?><?= $refundTotal >= 200 ? ' (the newest 200)' : '' ?>.
      <?php if ($page > 1) { ?><a class="link ml-2" href="<?= e($link($status, $page - 1)) ?>">Newer</a><?php } ?><?php if ($page < $pages) { ?><a class="link ml-2" href="<?= e($link($status, $page + 1)) ?>">Older</a><?php } ?></p>
  <?php } else { ?><div class="mt-4"><?= staff_empty($status === '' ? 'No refunds yet.' : 'No refunds with this status.') ?></div><?php } ?>

<?php } else { ?>
  <p class="mt-4 text-sm text-ink-600">An export covers days that have ended (up to yesterday). A day can only be in one export. A manager who did not request it must approve it before it can be downloaded. Each line carries the payment or refund id and the booking code, so a re-sent file can be matched.</p>
  <?= form_open($c, '/staff/finance/exports', 'card card-pad mt-4 flex flex-wrap items-end gap-3', 'data-date-pair data-inclusive') ?>
    <?= field('From', 'from', 'date', plus_days(today(), -7), 'required max="' . e(plus_days(today(), -1)) . '" data-checkin') ?><?= field('To', 'to', 'date', plus_days(today(), -1), 'required max="' . e(plus_days(today(), -1)) . '" data-checkout') ?><button class="btn btn-primary">Prepare export</button>
  </form>
  <?php if ($exports) { ?><div class="table-wrap mt-4"><table class="table table-stack"><caption class="sr-only">Exports</caption>
    <thead><tr><th scope="col">Batch</th><th scope="col">Period</th><th scope="col" class="num">Lines</th><th scope="col" class="num">Net total</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Download</span></th></tr></thead>
    <tbody><?php foreach ($exports as $x) { ?><tr><td class="cell-title"><span class="code"><?= e($x['batchRef']) ?></span><p class="break-all font-mono text-xs font-normal text-ink-600">sha256 <?= e(substr($x['checksum'], 0, 12)) ?>...</p></td><td data-label="Period" class="whitespace-nowrap"><?= e(d_range($x['periodFrom'], $x['periodTo'])) ?></td><td data-label="Lines" class="num"><?= e($x['rowCount']) ?></td><td data-label="Net total" class="num whitespace-nowrap font-semibold"><?= e(php_money($x['totalMinor'])) ?></td><td data-label="Status"><?= badge($x['status']) ?></td>
      <td class="cell-action"><?php if ($x['status'] === 'APPROVED') { ?><a class="btn btn-primary btn-sm" href="/staff/finance/exports/<?= e($x['exportId']) ?>/download"><?= icon('download', 'size-4') ?> CSV<span class="sr-only"> <?= e($x['batchRef']) ?></span></a><?php } elseif ($x['status'] === 'REQUESTED') { echo $mgr && $x['requestedBy'] !== $me ? '<a class="btn btn-secondary btn-sm" href="/staff/approvals#a-e">Approve</a>' : '<span class="text-xs text-ink-600">Waiting for a manager</span>'; } ?></td></tr><?php } ?></tbody></table></div>  <?php } else { ?><div class="mt-4"><?= staff_empty('No exports yet. Prepare one above once a day has ended.') ?></div><?php } ?>
<?php } ?>
</div>
