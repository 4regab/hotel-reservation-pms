<?php /** @var Portal\Web\Ctx $c @var array $r @var int $secondsLeft */
$live = $r['status'] === 'HELD' && $secondsLeft > 0;
$ended = in_array($r['status'], ['HELD', 'EXPIRED'], true);   // a hold whose time ran out may still read HELD until the clean-up job runs
$ct = cancel_terms($r['checkIn'], (int) $r['freeCancelHours'], min((int) $r['amountMinor'], (int) $r['nightlyMinor'] * (int) $r['quantity']), null, (int) $r['amountMinor']);
$again = '/search?' . http_build_query(['checkIn' => max($r['checkIn'], plus_days(today(), 1)), 'checkOut' => max($r['checkOut'], plus_days(today(), 2)), 'adults' => $r['adults'], 'rooms' => $r['quantity']]);
$ph = room_photo_by_slug((string) $r['roomTypeSlug'], (string) $r['roomTypeName']);
$nights = Portal\Fmt::nights($r['checkIn'], $r['checkOut']); ?>
<div class="container-page max-w-5xl pb-4 pt-8 sm:pt-12">
  <?php if ($live) { $step = 3; include __DIR__ . '/partials/steps.php'; } ?>
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="page-title"><?= $live ? 'Pay to confirm' : ($ended ? 'Your hold ended' : 'This booking is ' . e(strtolower(badge_for($r['status'])[1]))) ?></h1>
    <?php if ($live) { ?>
      <p class="hold-pill" data-countdown="<?= e($secondsLeft) ?>" data-expired-url="/book/pay/<?= e($r['reservationId']) ?>">
        <?= icon('clock', 'size-4') ?> <span>Room held for <span class="tabular-nums" data-countdown-text aria-hidden="true"><?= e(sprintf('%d:%02d', intdiv($secondsLeft, 60), $secondsLeft % 60)) ?></span></span>
        <span class="sr-only" data-countdown-live role="timer" aria-live="off">Your room is held for ten minutes.</span><span class="sr-only" data-countdown-note>When the time is up the room goes back on sale.</span>
      </p>
    <?php } ?>
  </div>

  <?php if ($live) { ?>
    <div class="mt-6 grid gap-6 lg:mt-8 lg:grid-cols-12 lg:gap-8">
      <section class="card min-w-0 p-3 lg:col-span-7" aria-labelledby="trip-h">
        <div class="listing-photo max-lg:hidden"><img src="<?= e($ph['src']) ?>" alt="<?= e($ph['alt']) ?>" width="1600" height="1067"></div>
        <div class="flex items-center gap-4 p-1 lg:hidden"><span class="listing-photo size-16 shrink-0 !aspect-square rounded-xl"><img src="<?= e($ph['small']) ?>" alt="" width="128" height="128"></span><h2 class="font-display text-2xl font-medium" id="trip-h-m"><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?></h2></div>
        <div class="p-3 sm:p-4">
          <div class="flex flex-wrap items-baseline justify-between gap-2 max-lg:hidden">
            <h2 id="trip-h" class="font-display text-3xl font-medium"><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?></h2>
          </div>
          <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:mt-5">
            <div class="rounded-xl bg-ink-50 p-3"><dt class="text-ink-600">Check-in</dt><dd class="mt-0.5 font-medium text-ink-950"><?= e(d($r['checkIn'])) ?><span class="block whitespace-nowrap text-ink-700">from <?= e(Portal\Hotel::CHECK_IN) ?></span></dd></div>
            <div class="rounded-xl bg-ink-50 p-3"><dt class="text-ink-600">Check-out</dt><dd class="mt-0.5 font-medium text-ink-950"><?= e(d($r['checkOut'])) ?><span class="block whitespace-nowrap text-ink-700">by <?= e(Portal\Hotel::CHECK_OUT) ?></span></dd></div>
            <div class="rounded-xl bg-ink-50 p-3"><dt class="text-ink-600">Guests</dt><dd class="mt-0.5 font-medium text-ink-950"><?= e($r['adults']) ?> <?= (int) $r['adults'] === 1 ? 'guest' : 'guests' ?>, <?= e(nights_label($nights)) ?></dd></div>
            <div class="rounded-xl bg-ink-50 p-3"><dt class="text-ink-600">Booking code</dt><dd class="mt-0.5 font-mono font-medium text-ink-950"><?= e($r['code']) ?></dd></div>
            <?php if (!empty($r['specialRequests'])) { ?><div class="rounded-xl bg-ink-50 p-3 sm:col-span-2"><dt class="text-ink-600">Your request</dt><dd class="mt-0.5 text-ink-950"><?= e($r['specialRequests']) ?></dd></div><?php } ?>
          </dl>
        </div>
      </section>

      <section class="min-w-0 lg:col-span-5" aria-labelledby="price-h">
        <div class="card card-pad lg:sticky lg:top-6">
          <h2 id="price-h" class="text-lg font-semibold">Price</h2>
          <dl class="mt-4 space-y-2 text-sm"><?= price_rows_peso((int) $r['amountMinor'], $nights, (int) $r['quantity']) ?></dl>
          <?= form_open($c, '/book/pay/' . $r['reservationId'], 'mt-6', 'id="pay-form"') ?>
            <input type="hidden" name="idem" value="<?= e(Lib\Uuid::v4()) ?>">
            <button class="btn btn-primary btn-lg w-full max-lg:hidden"><?= icon('shield', 'size-5') ?> Pay <?= e(peso_exact((int) $r['amountMinor'])) ?> securely</button>
          </form>
          <p class="mt-3 text-xs <?= $ct['free'] ? 'text-ink-600' : 'font-semibold text-red-800' ?>"><?= e($ct['text']) ?></p>
          <p class="mt-4 text-sm text-ink-600">You pay on the payment provider's page by card, GCash or Maya. Your booking is confirmed only when the provider tells us the payment went through, not when this page loads.</p>
          <?= form_open($c, '/account/bookings/' . $r['reservationId'] . '/cancel', 'mt-4 border-t border-ink-100 pt-3', 'data-confirm="Release this room? Nothing has been charged."') ?><button class="btn btn-ghost btn-sm">Cancel this hold</button></form>
        </div>
      </section>
    </div>
    <div class="mbar">
      <p class="min-w-0 leading-tight"><span class="block text-lg font-semibold text-ink-950"><?= e(peso_exact((int) $r['amountMinor'])) ?></span><span class="block text-xs text-ink-600">total, VAT included</span></p>
      <button class="btn btn-primary" form="pay-form"><?= icon('shield', 'size-5') ?> Pay securely</button>
    </div>
  <?php } elseif ($ended) { ?>
    <div class="alert alert-warn mt-8 p-5 sm:p-6" role="alert">
      <p class="text-base font-semibold">We held this room for 10 minutes. The time ran out.</p>
      <p class="mt-1">The <?= e($r['roomTypeName']) ?> is back on sale, but it may still be free for <?= e(d($r['checkIn'])) ?> to <?= e(d($r['checkOut'])) ?>. If you paid just now, we will confirm the booking or refund you automatically.</p>
      <p class="mt-4 flex flex-wrap gap-3"><a class="btn btn-primary" href="<?= e($again) ?>">Check these dates again</a> <a class="btn btn-secondary" href="/rooms">See other rooms</a></p>
    </div>
  <?php } else { ?>
    <div class="alert alert-warn mt-8 p-5 sm:p-6" role="alert">
      <p class="text-base font-semibold">There is nothing to pay here.</p>
      <p class="mt-1">This booking is <?= badge($r['status']) ?>. <?= in_array($r['status'], ['CANCELLED'], true) ? 'You can book the room again if you still need it.' : 'Open My bookings to see where it stands.' ?></p>
      <p class="mt-4 flex flex-wrap gap-3"><a class="btn btn-primary" href="<?= e($again) ?>">Search again</a> <a class="btn btn-secondary" href="/account">My bookings</a></p>
    </div>
  <?php } ?>
</div>
