<?php /** @var Portal\Web\Ctx $c @var array $cards @var array|null $frontDesk @var array|null $housekeeping @var string $role @var string $name */
$roleLabel = ['reception' => 'Reception', 'housekeeping' => 'Housekeeping', 'maintenance' => 'Maintenance', 'cashier' => 'Cashier and finance', 'manager' => 'Hotel manager', 'it' => 'IT and privacy lead', 'steward' => 'Data steward'][$role] ?? ucfirst($role); ?>
<div class="container-page pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Good day, <?= e(explode(' ', $name)[0]) ?></h1>
  <p class="mt-1 text-sm text-ink-600"><?= e($roleLabel) ?> &middot; <?= e(d(today())) ?>, Manila time</p>
  <ul class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ($cards as [$label, $value, $href, $cta]) { ?>
      <li class="card card-pad flex flex-col">
        <p class="kpi-label"><?= e($label) ?></p>
        <p class="kpi-value text-3xl"><?= e($value) ?></p>
        <a class="link mt-4 inline-flex min-h-11 items-center self-start text-sm xl:min-h-0" href="<?= e($href) ?>"><?= e($cta) ?><span class="sr-only"> for <?= e($label) ?></span></a>
      </li>
    <?php } ?>
  </ul>
  <?php if (!$cards) { ?><p class="card card-pad mt-6">There is nothing on your dashboard yet. Use the menu above.</p><?php } ?>

  <?php if ($frontDesk) {
      $stays = $frontDesk['stays'];
      $sections = [
          ['id' => 'dash-arrivals', 'title' => 'Arrivals today', 'noun' => 'Arrivals', 'rows' => $frontDesk['arrivals'], 'href' => '/staff/reception?tab=arrivals', 'empty' => 'There are no arrivals today'],
          ['id' => 'dash-departures', 'title' => 'Departures today', 'noun' => 'Departures', 'rows' => $frontDesk['departures'], 'href' => '/staff/reception?tab=departures', 'empty' => 'There are no departures today'],
      ];
      foreach ($sections as $s) { ?>
    <section class="mt-8" aria-labelledby="<?= e($s['id']) ?>">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <h2 id="<?= e($s['id']) ?>" class="text-xl font-semibold"><?= e($s['title']) ?></h2>
        <a class="link inline-flex min-h-11 items-center text-sm" href="<?= e($s['href']) ?>">View all<span class="sr-only"> <?= e(strtolower($s['title'])) ?></span></a>
      </div>
      <?php if ($s['rows'] === null) { ?>
        <p class="alert alert-warn mt-3 text-sm"><?= e($s['noun']) ?> could not be loaded right now.</p>
      <?php } elseif (!$s['rows']) { ?>
        <div class="empty mt-3"><?= e($s['empty']) ?></div>
      <?php } else { ?>
        <div class="table-wrap mt-3">
          <table class="table">
            <caption class="sr-only"><?= e($s['title']) ?></caption>
            <thead><tr><th scope="col">Code</th><th scope="col">Guest</th><th scope="col">Room</th><th scope="col">Stay</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
            <tbody>
              <?php foreach ($s['rows'] as $r) { ?>
                <tr>
                  <td class="whitespace-nowrap font-mono font-semibold"><a class="link" href="/staff/reservations/<?= e($r['reservationId']) ?>"><?= e($r['code']) ?></a></td>
                  <td class="min-w-48 max-w-xs"><?= e($r['guestName']) ?><?php if ($r['specialRequests']) { ?><p class="text-xs text-ink-600">Request: <?= e(mb_strimwidth($r['specialRequests'], 0, 60, '...')) ?></p><?php } ?></td>
                  <td><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?><?php if (isset($stays[$r['reservationId']])) { ?><p class="text-xs font-semibold text-ink-950">Room <?= e($stays[$r['reservationId']]) ?></p><?php } ?></td>
                  <td class="whitespace-nowrap tabular-nums"><?= e(d($r['checkIn'])) ?> &rarr; <?= e(d($r['checkOut'])) ?></td>
                  <td><?= badge($r['status']) ?></td>
                  <td><a class="btn btn-secondary btn-sm" href="/staff/reservations/<?= e($r['reservationId']) ?>">Open<span class="sr-only"> <?= e($r['code']) ?></span></a></td>
                </tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      <?php } ?>
    </section>
  <?php } } ?>

  <?php if ($housekeeping) {
      $sections = [
          ['id' => 'dash-clean', 'title' => 'To clean', 'rows' => $housekeeping['OPEN'], 'empty' => 'There are no rooms to be cleaned', 'error' => 'Rooms to clean could not be loaded right now.'],
          ['id' => 'dash-cleaning', 'title' => 'Being cleaned', 'rows' => $housekeeping['IN_PROGRESS'], 'empty' => 'There are no rooms being cleaned', 'error' => 'Rooms being cleaned could not be loaded right now.'],
          ['id' => 'dash-inspect', 'title' => 'Waiting for inspection', 'rows' => $housekeeping['CLEANED'], 'empty' => 'There are no rooms for inspection', 'error' => 'Rooms waiting for inspection could not be loaded right now.'],
      ];
      foreach ($sections as $s) { ?>
    <section class="mt-8" aria-labelledby="<?= e($s['id']) ?>">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <h2 id="<?= e($s['id']) ?>" class="text-xl font-semibold"><?= e($s['title']) ?></h2>
        <a class="link inline-flex min-h-11 items-center text-sm" href="/staff/housekeeping">Open the task board<span class="sr-only"> for <?= e(strtolower($s['title'])) ?></span></a>
      </div>
      <?php if ($s['rows'] === null) { ?>
        <p class="alert alert-warn mt-3 text-sm"><?= e($s['error']) ?></p>
      <?php } elseif (!$s['rows']) { ?>
        <div class="empty mt-3"><?= e($s['empty']) ?></div>
      <?php } else { ?>
        <div class="table-wrap mt-3">
          <table class="table table-fixed">
            <caption class="sr-only"><?= e($s['title']) ?></caption>
            <thead><tr><th scope="col" class="w-1/5 pl-6">Room</th><th scope="col" class="w-1/5">Floor</th><th scope="col" class="w-1/5">Since</th><th scope="col" class="w-1/5">Status</th><th scope="col" class="w-1/5"><span class="sr-only">Open</span></th></tr></thead>
            <tbody>
              <?php foreach ($s['rows'] as $t) { ?>
                <tr>
                  <td class="whitespace-nowrap pl-6 font-semibold"><a class="link" href="/staff/housekeeping">Room <?= e($t['roomNumber']) ?></a></td>
                  <td class="whitespace-nowrap tabular-nums"><?= e($t['floor']) ?></td>
                  <td class="whitespace-nowrap tabular-nums"><?= e(dt($t['createdAt'])) ?></td>
                  <td><?= badge($t['status']) ?></td>
                  <td><a class="btn btn-secondary btn-sm" href="/staff/housekeeping">Open<span class="sr-only"> room <?= e($t['roomNumber']) ?></span></a></td>
                </tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      <?php } ?>
    </section>
  <?php } } ?>
</div>
