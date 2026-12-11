<?php /** @var array $r @var array $rc */
$paid = array_sum(array_column($rc['payments'], 'amountMinor'));
$refunded = array_sum(array_map(fn ($x) => $x['status'] === 'COMPLETED' ? $x['amountMinor'] : 0, $rc['refunds']));
$pending = array_sum(array_map(fn ($x) => $x['status'] === 'REQUESTED' ? $x['amountMinor'] : 0, $rc['refunds']));
$declined = in_array('REJECTED', array_column($rc['refunds'], 'status'), true);
$extras = array_sum(array_map(fn ($x) => $x['description'] === 'Room charge' ? 0 : $x['amountMinor'], $rc['charges']));
$cancelled = in_array($r['status'], ['CANCELLED', 'NO_SHOW'], true);
$total = $cancelled ? (int) $r['penaltyMinor'] : (int) $r['amountMinor'] + $extras;
$net = $total - $paid + $refunded;   // above zero: the guest owes us. Below zero: we owe the guest.
$nights = Portal\Fmt::nights($r['checkIn'], $r['checkOut']);
$roomRow = match (true) {
    $r['status'] === 'NO_SHOW' => 'No-show charge (first night)',
    $cancelled => $total > 0 ? 'Cancellation charge (first night)' : 'Cancelled in time, no charge',
    default => 'Room charge (' . nights_label($nights) . ((int) $r['quantity'] > 1 ? ' x ' . (int) $r['quantity'] . ' rooms' : '') . ')',
}; ?>
<p class="no-print mb-4"><a class="link inline-flex min-h-11 items-center" href="/account/bookings/<?= e($r['reservationId']) ?>">&larr; Back to booking</a></p>
<header class="flex items-center justify-between border-b border-ink-300 pb-4">
  <div class="flex items-center gap-3"><span class="block h-10 [&>svg]:h-full [&>svg]:w-auto"><?= file_get_contents(dirname(__DIR__) . '/public/assets/brand/ma-hotel-logo-light.svg') /* inline so the downloaded file keeps its logo */ ?></span><div class="hidden border-l border-ink-200 pl-3 sm:block"><p class="sr-only">MA Hotel</p><p class="text-sm text-ink-600">Receipt</p><p class="text-xs text-ink-600"><?= e(Portal\Hotel::address()) ?> &middot; <?= e(Portal\Hotel::PHONE) ?></p></div></div>
  <button class="btn btn-secondary no-print" type="button" data-print><?= icon('print', 'size-5') ?> Print</button>
</header>
<h1 class="page-title mt-8 text-3xl sm:text-4xl">Receipt for booking <?= e($r['code']) ?></h1>
<p class="mt-1 text-sm text-ink-600">Receipt no. R-<?= e($r['code']) ?> &middot; Issued <?= e(manila_date(gmdate('Y-m-d H:i:s'))) ?></p>
<p class="mt-1 text-ink-700"><?= e($r['guestName']) ?> &middot; <?= e($r['roomTypeName']) ?><?= (int) $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?> &middot; <?= e(d($r['checkIn'])) ?> to <?= e(d($r['checkOut'])) ?></p>
<div class="table-wrap mt-6"><table class="table table-fit [&_td:last-child]:whitespace-nowrap">
  <thead><tr><th>Item</th><th class="text-right">Amount</th></tr></thead>
  <tbody>
    <tr><td><?= e($roomRow) ?></td><td class="text-right"><?= e(peso_exact($total - $extras)) ?></td></tr>
    <?php foreach ($rc['charges'] as $ch) { if ($ch['description'] === 'Room charge') { continue; } ?><tr><td><?= e($ch['description']) ?></td><td class="text-right"><?= e(peso_exact($ch['amountMinor'])) ?></td></tr><?php } ?>
    <?php foreach ($rc['payments'] as $p) { ?><tr><td>Payment <?= e(dt($p['createdAt'])) ?> <span class="text-ink-600">(<?= e(pay_method_label($p['method'], $p['provider'])) ?>)</span></td><td class="text-right">-<?= e(peso_exact($p['amountMinor'])) ?></td></tr><?php } ?>
    <?php foreach ($rc['refunds'] as $p) {
        if ($p['status'] === 'COMPLETED') { ?><tr><td>Refund <?= e(dt($p['completedAt'])) ?></td><td class="text-right">+<?= e(peso_exact($p['amountMinor'])) ?></td></tr>
        <?php } elseif ($p['status'] === 'REQUESTED') { ?><tr class="text-ink-600"><td>Refund pending (not yet paid back)</td><td class="text-right"><?= e(peso_exact($p['amountMinor'])) ?></td></tr><?php }
    } ?>
    <?php if ($net < 0) { ?>
      <tr class="font-semibold"><td>We owe you</td><td class="text-right"><?= e(peso_exact(-$net)) ?></td></tr>
    <?php } else { ?>
      <tr class="font-semibold"><td>Balance due</td><td class="text-right"><?= e(peso_exact($net)) ?></td></tr>
    <?php } ?>
  </tbody>
</table></div>
<?php if ($net < 0 && $pending === 0 && $declined) { ?><p class="mt-4 text-sm font-medium text-ink-900">A refund of this amount was declined. Please ask the front desk about it.</p>
<?php } elseif ($net < 0) { ?><p class="mt-4 text-sm font-medium text-ink-900">We are sending <?= e(peso_exact(-$net)) ?> back to your original payment method. Banks take 5 to 10 business days.</p><?php } ?>
<?php if ($total > 0) { ?><p class="mt-4 text-sm text-ink-700">Charges of <?= e(peso_exact($total)) ?> include <?= e(peso_exact(price_parts($total, 1)['vat'])) ?> VAT (12%).</p><?php } ?>
<p class="mt-1 text-xs text-ink-600">Amounts in Philippine pesos, taxes included. Card numbers are never stored by MA Hotel.</p>
