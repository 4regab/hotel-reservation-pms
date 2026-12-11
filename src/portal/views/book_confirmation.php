<?php /** @var Portal\Web\Ctx $c @var array $r @var bool $waiting */
use Portal\Hotel;

$ok = in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'], true);
$ph = room_photo_by_slug((string) $r['roomTypeSlug'], (string) $r['roomTypeName']);
$id = e($r['reservationId']); ?>
<div class="container-page max-w-5xl pb-4 pt-8 sm:pt-12">
  <?php if (!$ok) { $step = 4; $lastLabel = 'Confirming'; $stepDone = false; include __DIR__ . '/partials/steps.php'; } ?>

  <?php if ($ok) { ?>
    <header class="relative isolate overflow-hidden rounded-[2rem] bg-ink-950 px-6 py-12 text-white sm:px-10 sm:py-16" role="status">
      <img src="<?= e($ph['src']) ?>" alt="" class="absolute inset-0 -z-20 size-full object-cover" width="1600" height="1067">
      <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ink-950/90 via-ink-950/55 to-ink-950/30"></div>
      <h1 class="text-balance font-display text-4xl font-medium tracking-tight text-white sm:text-5xl">You're going to MA Hotel!</h1>
      <p class="mt-3 text-lg text-white/90"><?= e(stay_range($r['checkIn'], $r['checkOut'])) ?> &middot; <?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?></p>
      <p class="mt-6 flex flex-wrap items-center gap-3 text-white/90">Your booking code <strong id="code" class="rounded-lg bg-white/15 px-3 py-1 font-mono text-lg tracking-wider text-white"><?= e($r['code']) ?></strong>
        <button type="button" class="btn btn-outline-light btn-sm" data-copy="#code">Copy</button></p>
      <p class="mt-3 text-sm text-white/80">We sent the details to your email.</p>
    </header>

    <ul class="mt-6 grid gap-4 md:grid-cols-3">
      <li class="card card-pad flex flex-col"><h2 class="text-lg font-semibold">Add to your calendar</h2><p class="mt-2 flex-1 text-sm text-ink-600">Check-in <?= e(d($r['checkIn'])) ?> from <?= e(Hotel::CHECK_IN) ?>.</p><a class="btn btn-secondary btn-sm mt-4 self-start" href="/account/bookings/<?= $id ?>/calendar">Download calendar file</a></li>
      <li class="card card-pad flex flex-col"><h2 class="text-lg font-semibold">Getting there</h2><address class="mt-2 flex-1 text-sm not-italic text-ink-600"><?= e(Hotel::address()) ?></address><a class="btn btn-secondary btn-sm mt-4 self-start" href="<?= e(Hotel::directionsUrl()) ?>" target="_blank" rel="noopener">Get directions<span class="sr-only"> (opens Google Maps in a new tab)</span></a></li>
      <li class="card card-pad flex flex-col"><h2 class="text-lg font-semibold">Before you arrive</h2><p class="mt-2 flex-1 text-sm text-ink-600">Bring a valid photo ID. Arriving late or early? Tell the front desk and they will plan for you.</p><a class="btn btn-secondary btn-sm mt-4 self-start" href="<?= e(Hotel::telHref()) ?>">Call <?= e(Hotel::PHONE) ?></a></li>
    </ul>

    <?php $showCode = false; $showHead = true; include __DIR__ . '/partials/booking_summary.php'; ?>
    <div class="no-print mt-6 flex flex-wrap gap-3">
      <a class="btn btn-secondary" href="/account/bookings/<?= $id ?>/confirmation"><?= icon('print', 'size-5') ?> Print confirmation</a>
      <a class="btn btn-secondary" href="/account/bookings/<?= $id ?>/confirmation?download=1"><?= icon('download', 'size-5') ?> Download</a>
      <a class="btn btn-ghost" href="/account">My bookings</a>
    </div>
  <?php } elseif ($waiting) { ?>
    <div class="card card-pad flex flex-col items-start gap-4 sm:flex-row" data-status-poll="/book/status/<?= $id ?>" data-status-target="CONFIRMED">
      <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-dusk-100 text-dusk-800"><?= icon('clock', 'size-6') ?></span>
      <div>
        <h1 class="font-display text-3xl font-medium tracking-tight">Confirming your payment</h1>
        <p class="mt-2 text-ink-700" role="status" aria-live="polite" data-status-text>We are waiting for the payment provider to confirm. This usually takes a few seconds. Please keep this page open.</p>
        <p class="mt-4"><noscript>Reload this page in a few seconds to check again.</noscript></p>
      </div>
    </div>
  <?php } else { ?>
    <div class="alert alert-warn p-5" role="status"><h1 class="text-base font-semibold">This booking is <?= e(strtolower(badge_for($r['status'])[1])) ?>.</h1></div>
    <?php include __DIR__ . '/partials/booking_summary.php'; ?>
    <p class="mt-6"><a class="btn btn-primary" href="/account">My bookings</a></p>
  <?php } ?>
</div>
