<?php /** @var Portal\Web\Ctx $c @var array $r @var array $cancel @var ?array $receipt */
use Portal\Hotel;

$ph = room_photo_by_slug((string) $r['roomTypeSlug'], (string) $r['roomTypeName']);
$id = e($r['reservationId']);
$upcoming = in_array($r['status'], ['CONFIRMED', 'CHECKED_IN'], true);
$inHouse = $r['status'] === 'CHECKED_IN';
$arrival = ($upcoming && !$inHouse) || $r['status'] === 'HELD';
$m = booking_money($r, $receipt); ?>
<div class="container-page max-w-3xl pb-4 pt-8 sm:pt-10">
  <nav aria-label="Breadcrumb" class="flex items-center text-sm text-ink-600"><a class="link inline-flex min-h-11 items-center" href="/account">My bookings</a> <span aria-hidden="true" class="mx-1.5">/</span> <?= e($r['roomTypeName']) ?></nav>

  <div class="photo mt-2 aspect-[3/2] sm:aspect-[2/1]"><img src="<?= e($ph['src']) ?>" alt="<?= e($ph['alt']) ?>" class="size-full object-cover" width="1600" height="1067" fetchpriority="high"></div>
  <div class="mt-5 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
      <h1 class="page-title"><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?></h1>
      <p class="mt-1 text-lg text-ink-700"><?= e(stay_range($r['checkIn'], $r['checkOut'])) ?> &middot; <?= e(nights_label(Portal\Fmt::nights($r['checkIn'], $r['checkOut']))) ?></p>
    </div>
    <?= badge($r['status']) ?>
  </div>
  <p class="mt-3 flex flex-wrap items-center gap-2 text-sm text-ink-600">Booking code <strong id="code" class="rounded-lg bg-ink-100 px-2.5 py-1 font-mono text-base tracking-wider text-ink-950"><?= e($r['code']) ?></strong><button type="button" class="btn btn-ghost btn-sm" data-copy="#code">Copy</button></p>

  <div class="no-print mt-6 flex flex-wrap items-center gap-3">
    <?php if ($r['status'] === 'HELD') { ?>
      <a class="btn btn-primary" href="/book/pay/<?= $id ?>">Pay now</a>
    <?php } elseif ($inHouse) { ?>
      <a class="btn btn-primary" href="<?= e(Hotel::telHref()) ?>">Call the front desk</a>
    <?php } elseif ($upcoming) { ?>
      <a class="btn btn-primary" href="<?= e(Hotel::directionsUrl()) ?>" target="_blank" rel="noopener">Get directions<span class="sr-only"> (opens Google Maps in a new tab)</span></a>
    <?php } else { ?>
      <a class="btn btn-primary" href="/search?room=<?= e($r['roomTypeSlug']) ?>">Book again</a>
    <?php } ?>
    <?php if (in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'], true)) { ?>
      <a class="btn btn-secondary btn-sm" href="/account/bookings/<?= $id ?>/confirmation"><?= icon('print', 'size-4') ?> Print</a>
      <a class="btn btn-secondary btn-sm" href="/account/bookings/<?= $id ?>/confirmation?download=1"><?= icon('download', 'size-4') ?> Download</a>
      <a class="btn btn-secondary btn-sm" href="/account/bookings/<?= $id ?>/receipt">Receipt</a>
      <?php if (!in_array($r['status'], ['CHECKED_IN', 'CHECKED_OUT'], true)) { ?><a class="btn btn-secondary btn-sm" href="/account/bookings/<?= $id ?>/calendar">Add to calendar</a><?php } ?>
    <?php } ?>
  </div>

  <?php if ($inHouse) { ?><p class="mt-4 text-ink-800">Check-out by <?= e(Hotel::CHECK_OUT) ?>, <?= e(d($r['checkOut'])) ?>.</p><?php } ?>

  <?php $showCode = false; $showHead = false; $idNote = true; include __DIR__ . '/partials/booking_summary.php'; ?>

  <?php if ($receipt && ($receipt['payments'] || $receipt['refunds'])) { ?>
    <section class="card card-pad mt-6" aria-labelledby="pay-h"><h2 id="pay-h" class="text-lg font-semibold">Payments</h2>
      <ul class="mt-3 divide-y divide-ink-100 text-sm">
        <?php foreach ($receipt['payments'] as $p) { ?><li class="flex justify-between gap-3 py-2"><span>Payment received <?= e(dt($p['createdAt'])) ?></span><span class="whitespace-nowrap font-medium">-<?= e(peso_exact((int) $p['amountMinor'])) ?></span></li><?php } ?>
        <?php foreach ($receipt['refunds'] as $p) { ?><li class="flex justify-between gap-3 py-2"><span><?= $p['status'] === 'COMPLETED' ? 'Refund paid back' . (!empty($p['completedAt']) ? ' ' . e(manila_date($p['completedAt'])) : '') : ($p['status'] === 'REQUESTED' ? 'Refund being processed' : 'Refund declined') ?></span><span class="whitespace-nowrap font-medium">+<?= e(peso_exact((int) $p['amountMinor'])) ?></span></li><?php } ?>
        <?php if ($m['closed'] && $m['refund'] > 0 && !$receipt['refunds']) { ?><li class="flex justify-between gap-3 py-2"><span>Refund being processed</span><span class="whitespace-nowrap font-medium">+<?= e(peso_exact($m['refund'])) ?></span></li><?php } ?>
      </ul>
    </section>
  <?php } ?>

  <?php if ($arrival) { ?><div class="mt-6"><?php $headingId = 'gt-h'; include __DIR__ . '/partials/getting_there.php'; ?></div><?php } ?>

  <?php if ($cancel['allowed']) { ?>
    <section class="card card-pad mt-6 border-red-300 bg-red-50/40" aria-labelledby="cancel-h">
      <h2 id="cancel-h" class="text-lg font-semibold text-red-900">Cancel this booking</h2>
      <?php if ($r['status'] === 'HELD') { ?>
        <p class="mt-2 text-sm text-ink-700">Nothing has been charged. Cancelling releases the room.</p>
      <?php } elseif ($cancel['free']) { ?>
        <p class="mt-2 text-sm text-ink-700">Free cancellation applies until <?= e(manila_when((int) strtotime($cancel['freeUntil'] . ' UTC'))) ?> (Manila time). <?= $cancel['refundMinor'] > 0 ? 'You will be refunded ' . e(peso($cancel['refundMinor'])) . ' to your original payment method.' : '' ?></p>
      <?php } else { ?>
        <p class="mt-2 text-sm text-red-900">Free cancellation ended. The first night (<?= e(peso($cancel['penaltyMinor'])) ?>) is kept. <?= $cancel['refundMinor'] > 0 ? 'You will be refunded ' . e(peso($cancel['refundMinor'])) . '.' : '' ?></p>
      <?php } ?>
      <?php
      $askBack = $cancel['refundMinor'] > 0 ? 'You will get back ' . peso($cancel['refundMinor']) . '.' : 'You will not get a refund.';
      $ask = $r['status'] === 'HELD' ? 'Release this room? Nothing has been charged.'
          : 'Cancel booking ' . $r['code'] . '? ' . ($cancel['free'] ? ($r['guarantee'] === 'PAID' ? $askBack : 'Nothing has been charged.') : 'We keep the first night (' . peso($cancel['penaltyMinor']) . '). ' . ($r['guarantee'] === 'PAID' ? $askBack : '')) . ' This cannot be undone.';
      ?>
      <?= form_open($c, '/account/bookings/' . $r['reservationId'] . '/cancel', 'mt-4', 'data-confirm="' . e($ask) . '"') ?>
        <button class="btn btn-danger">Cancel booking</button>
      </form>
    </section>
  <?php } ?>

  <p class="mt-8 text-center text-sm text-ink-600">Questions about your stay? Call the front desk on <a class="link" href="<?= e(Hotel::telHref()) ?>"><?= e(Hotel::PHONE) ?></a> or write to <a class="link" href="<?= e(Hotel::mailHref()) ?>"><?= e(Hotel::EMAIL) ?></a>.</p>
</div>
