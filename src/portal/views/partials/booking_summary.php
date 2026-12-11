<?php /** @var array $r reservation view from Booking @var ?array $receipt Billing receipt, when the page has it @var ?bool $showCode set false when the page already shows the booking code */
$m = booking_money($r, $receipt ?? null);
$live = in_array($r['status'], ['HELD', 'CONFIRMED'], true);
$showCode = $showCode ?? true;
$showHead = $showHead ?? true; ?>
<section class="card card-pad mt-6" aria-labelledby="sum-h">
  <?php if ($showHead) { ?>
  <div class="flex flex-wrap items-start justify-between gap-2">
    <h2 id="sum-h" class="font-display text-2xl font-medium"><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?></h2>
    <?= badge($r['status']) ?>
  </div>
  <?php } else { ?><h2 id="sum-h" class="sr-only">Booking details</h2><?php } ?>
  <dl class="<?= $showHead ? 'mt-5' : '' ?> grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
    <?php if ($showCode) { ?><div><dt class="text-ink-600">Booking code</dt><dd class="font-mono text-base font-semibold text-ink-950"><?= e($r['code']) ?></dd></div><?php } ?>
    <div><dt class="text-ink-600">Guest</dt><dd class="font-medium text-ink-950"><?= e($r['guestName']) ?></dd></div>
    <div><dt class="text-ink-600">Check-in</dt><dd class="font-medium text-ink-950"><?= e(d($r['checkIn'])) ?> from <?= e(Portal\Hotel::CHECK_IN) ?></dd></div>
    <div><dt class="text-ink-600">Check-out</dt><dd class="font-medium text-ink-950"><?= e(d($r['checkOut'])) ?> by <?= e(Portal\Hotel::CHECK_OUT) ?></dd></div>
    <div><dt class="text-ink-600">Nights</dt><dd class="font-medium text-ink-950"><?= e(Portal\Fmt::nights($r['checkIn'], $r['checkOut'])) ?></dd></div>
    <div><dt class="text-ink-600">Guests</dt><dd class="font-medium text-ink-950"><?= e($r['adults']) ?></dd></div>
    <?php if (!$m['closed']) { ?>
      <div><dt class="text-ink-600">Total</dt><dd class="font-display text-xl font-medium text-ink-950"><?= e(peso_exact((int) $r['amountMinor'])) ?></dd><dd class="text-xs text-ink-600">includes <?= e(peso_exact(price_parts((int) $r['amountMinor'], 1)['vat'])) ?> VAT (12%)</dd></div>
      <div><dt class="text-ink-600">Payment</dt><dd class="font-medium"><?= badge($r['guarantee']) ?></dd></div>
    <?php } else { ?>
      <div><dt class="text-ink-600">Booked for</dt><dd class="font-display text-xl font-medium text-ink-600 line-through"><?= e(peso_exact($m['booked'])) ?></dd></div>
      <div><dt class="text-ink-600">Payment</dt><dd class="font-medium"><span class="badge <?= e($m['class']) ?>"><?= e($m['label']) ?></span></dd></div>
      <div>
        <dt class="text-ink-600"><?= $m['charged'] > 0 ? ($r['status'] === 'NO_SHOW' ? 'Charged (no-show, first night)' : 'Charged (first night)') : 'Charged' ?></dt>
        <dd class="font-display text-xl font-medium text-ink-950"><?= e(peso_exact($m['charged'])) ?></dd>
        <?php if ($m['charged'] > 0) { ?><dd class="text-xs text-ink-600">includes <?= e(peso_exact(price_parts($m['charged'], 1)['vat'])) ?> VAT (12%)</dd><?php } ?>
      </div>
      <?php if ($m['refund'] > 0) { ?>
        <div><dt class="text-ink-600"><?= $m['label'] === 'Refund pending' ? 'To be refunded' : 'Refunded' ?></dt><dd class="font-display text-xl font-medium text-ink-950"><?= e(peso_exact($m['refund'])) ?></dd><?php if ($m['label'] === 'Refund pending') { ?><dd class="text-xs text-ink-600">Sent to your original payment method. Banks take 5 to 10 business days.</dd><?php } ?></div>
      <?php } ?>
    <?php } ?>
    <?php if (!empty($r['specialRequests'])) { ?><div class="sm:col-span-2"><dt class="text-ink-600">Special requests</dt><dd class="text-ink-900"><?= e($r['specialRequests']) ?></dd></div><?php } ?>
  </dl>
  <?php if ($r['status'] === 'CONFIRMED') { $ct = cancel_terms($r['checkIn'], (int) $r['freeCancelHours'], min((int) $r['amountMinor'], (int) $r['nightlyMinor'] * (int) $r['quantity']), null, (int) $r['amountMinor']); ?>
    <p class="mt-5 border-t border-ink-100 pt-4 text-xs <?= $ct['free'] ? 'text-ink-600' : 'font-medium text-red-800' ?>"><?= e($ct['text']) ?><?= !empty($idNote) ? ' Please bring a valid photo ID.' : '' ?></p>
  <?php } elseif ($r['status'] === 'HELD') { ?>
    <p class="mt-5 border-t border-ink-100 pt-4 text-xs text-ink-600">Your room is held while you pay. Please bring a valid photo ID when you arrive.</p>
  <?php } ?>
</section>
