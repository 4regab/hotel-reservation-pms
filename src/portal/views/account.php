<?php /** @var Portal\Web\Ctx $c @var array $upcoming @var array $past @var string $name @var int $from the lowest nightly price, for the empty page */
$past = array_values($past);
$closed = array_values(array_filter($past, fn ($r) => in_array($r['status'], ['CANCELLED', 'NO_SHOW', 'EXPIRED'], true)));
$stays = array_values(array_filter($past, fn ($r) => !in_array($r['status'], ['CANCELLED', 'NO_SHOW', 'EXPIRED'], true)));
$amount = function (array $r): string {
    $m = booking_money($r);
    if (!$m['closed']) { return peso_exact((int) $r['amountMinor']); }
    return $m['charged'] > 0 ? peso_exact($m['charged']) . ' charged' : 'No charge';
};
$trip = function (array $r) use ($amount): void {
    $ph = room_photo_by_slug((string) $r['roomTypeSlug'], (string) $r['roomTypeName']);
    $held = $r['status'] === 'HELD';
    $mins = $held ? max(1, (int) ceil((strtotime((string) $r['holdExpiresAt']) - time()) / 60)) : 0;
    $when = $r['status'] === 'CHECKED_IN' ? 'Staying now' : ($held ? '' : days_until($r['checkIn']));
    $href = $held ? '/book/pay/' . $r['reservationId'] : '/account/bookings/' . $r['reservationId']; ?>
  <li class="card relative grid gap-4 p-3 sm:grid-cols-[15rem_1fr] sm:p-4">
    <a href="<?= e($href) ?>" class="listing-photo aspect-[3/2]" tabindex="-1" aria-hidden="true">
      <img src="<?= e($ph['small']) ?>" alt="" width="800" height="533" loading="lazy">
      <?php if ($when !== '') { ?><span class="absolute left-3 top-3 rounded-full bg-white px-3 py-1 text-xs font-semibold text-ink-950 shadow-soft"><?= e($when) ?></span><?php } ?>
    </a>
    <div class="flex min-w-0 flex-col py-1 sm:py-2">
      <div class="flex flex-wrap items-center gap-2"><h3 class="font-display text-2xl font-medium tracking-tight"><a class="hover:underline after:absolute after:inset-0 after:rounded-[inherit] focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-clay-500" href="<?= e($href) ?>"><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?><span class="sr-only">, booking <?= e($r['code']) ?></span></a></h3><?= badge($r['status']) ?></div>
      <p class="mt-1 text-ink-700"><?= e(stay_range($r['checkIn'], $r['checkOut'])) ?> &middot; <?= e(nights_label(Portal\Fmt::nights($r['checkIn'], $r['checkOut']))) ?></p>
      <p class="mt-1 text-sm text-ink-600"><span class="font-mono"><?= e($r['code']) ?></span> &middot; <?= e($amount($r)) ?></p>
      <?php if ($held) { ?><p class="mt-2 text-sm font-semibold text-amber-900">Pay within <?= e($mins) ?> <?= $mins === 1 ? 'minute' : 'minutes' ?> to keep this room</p><?php } ?>
      <div class="mt-auto pt-4"><span class="btn <?= $held ? 'btn-primary' : 'btn-secondary' ?> btn-sm" aria-hidden="true"><?= $held ? 'Finish booking' : 'View booking' ?></span></div>
    </div>
  </li>
<?php };
$row = function (array $r) use ($amount): void {
    $ph = room_photo_by_slug((string) $r['roomTypeSlug'], (string) $r['roomTypeName']); ?>
  <li class="flex items-center gap-4 py-3">
    <a href="/account/bookings/<?= e($r['reservationId']) ?>" class="listing-photo size-20 shrink-0 !aspect-square rounded-xl" tabindex="-1" aria-hidden="true"><img src="<?= e($ph['small']) ?>" alt="" width="160" height="160" loading="lazy"></a>
    <div class="min-w-0 flex-1">
      <p class="font-medium text-ink-950"><a class="hover:underline" href="/account/bookings/<?= e($r['reservationId']) ?>"><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?></a></p>
      <p class="text-sm text-ink-600"><?= e(stay_range($r['checkIn'], $r['checkOut'])) ?> &middot; <span class="font-mono"><?= e($r['code']) ?></span></p>
      <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-sm text-ink-700"><?= badge($r['status']) ?> <span><?= e($amount($r)) ?></span></p>
    </div>
    <a class="btn btn-ghost btn-sm shrink-0" href="/search?room=<?= e($r['roomTypeSlug']) ?>">Book again<span class="sr-only"> <?= e($r['roomTypeName']) ?></span></a>
  </li>
<?php }; ?>
<div class="container-page max-w-4xl pb-4 pt-8 sm:pt-10">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="page-title">Hi, <?= e(explode(' ', $name)[0]) ?></h1><p class="mt-1 text-lg text-ink-600">Your trips</p></div>
    <?php if ($upcoming) { ?><a class="btn btn-primary" href="/search">Book a room</a><?php } ?>
  </div>

  <?php if ($upcoming) { ?>
    <h2 class="mt-10 text-2xl font-medium">Coming up</h2>
    <ul class="mt-4 space-y-4"><?php foreach ($upcoming as $r) { $trip($r); } ?></ul>
  <?php } elseif (!$past) { ?>
    <div class="relative isolate mt-10 overflow-hidden rounded-[2rem] bg-ink-950 px-6 py-14 text-white sm:px-10 sm:py-20">
      <img src="<?= e(Portal\Hotel::lobby()[0]['src']) ?>" alt="" class="absolute inset-0 -z-20 size-full object-cover" width="1600" height="1067">
      <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ink-950/90 via-ink-950/60 to-ink-950/40"></div>
      <h2 class="font-display text-4xl font-medium tracking-tight text-white">No trips booked yet</h2>
      <p class="mt-3 max-w-md text-lg text-white/90">Your bookings and receipts will live here.<?= $from > 0 ? ' Rooms start at ' . e(peso($from)) . ' a night.' : '' ?></p>
      <a class="btn btn-primary btn-lg mt-8" href="/search">Find a room</a>
    </div>
  <?php } else { ?>
    <div class="empty mt-10"><p class="font-medium text-ink-950">Nothing coming up.</p><a class="btn btn-primary" href="/search">Book a room</a></div>
  <?php } ?>

  <?php if ($stays) { ?>
    <h2 class="mt-12 text-2xl font-medium">Past stays</h2>
    <ul class="mt-2 divide-y divide-ink-200/70"><?php foreach ($stays as $r) { $row($r); } ?></ul>
  <?php } ?>
  <?php if ($closed) { ?>
    <h2 class="mt-12 text-2xl font-medium">Cancelled and expired</h2>
    <ul class="mt-2 divide-y divide-ink-200/70"><?php foreach ($closed as $r) { $row($r); } ?></ul>
  <?php } ?>
</div>
