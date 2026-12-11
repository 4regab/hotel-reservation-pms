<?php /** @var Portal\Web\Ctx $c @var array $rows @var string $tab @var string $q @var array $counts @var array $stays @var string $today */
$tabs = ['arrivals' => 'Arrivals', 'inhouse' => 'In house', 'departures' => 'Departures', 'upcoming' => 'Upcoming']; ?>
<div class="container-page pb-4 pt-8 sm:pt-10">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="page-title">Front desk</h1><p class="page-sub"><?= e(d($today)) ?></p></div>
    <a class="btn btn-primary" href="/staff/walk-in">New walk-in booking</a>
  </div>

  <form method="get" action="/staff/reception" class="mt-6 flex flex-wrap items-end gap-3" role="search">
    <div class="min-w-0 flex-1 sm:max-w-md"><label class="label" for="q">Find a booking</label><input class="input" id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Code, guest name or email"></div>
    <button class="btn btn-secondary">Search</button><?php if ($q !== '') { ?><a class="btn btn-ghost" href="/staff/reception">Clear</a><?php } ?>
  </form>

  <?php if ($q === '') { ?>
    <nav aria-label="Front desk lists" class="tabs mt-6">
      <?php foreach ($tabs as $k => $label) { ?>
        <a href="/staff/reception?tab=<?= e($k) ?>" class="tab" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= e($label) ?><?php if (isset($counts[$k])) { ?> <span class="badge"><?= e($counts[$k]) ?></span><?php } ?></a>
      <?php } ?>
    </nav>
    <?php if ($tab === 'arrivals' && $late > 0) { ?><p class="mt-3 text-sm text-amber-900"><?= e(plural($late, 'guest')) ?> should have arrived before today and <?= $late === 1 ? 'is' : 'are' ?> marked Late.</p><?php } ?>
    <?php if ($tab === 'departures' && $overdue > 0) { ?><p class="mt-3 text-sm text-amber-900"><?= e(plural($overdue, 'guest')) ?> should have left before today and <?= $overdue === 1 ? 'is' : 'are' ?> marked Overdue.</p><?php } ?>
    <?php if ($tab === 'upcoming') { ?>
      <form method="get" action="/staff/reception" class="mt-4 flex flex-wrap items-end gap-3" data-date-pair data-inclusive><input type="hidden" name="tab" value="upcoming">
        <?= field('Arrivals from', 'from', 'date', $from, 'required min="' . e(plus_days($today, 1)) . '" data-checkin') ?>
        <?= field('To', 'to', 'date', $until, 'required min="' . e(plus_days($today, 1)) . '" data-checkout') ?>
        <button class="btn btn-secondary">Show</button>
        <a class="btn btn-ghost" href="/staff/reception?tab=upcoming&amp;from=<?= e(plus_days($until, 1)) ?>&amp;to=<?= e(plus_days($until, 14)) ?>">Next 14 days</a>
      </form>
      <?php if ($capped) { ?><p class="mt-3 text-sm text-amber-900">Showing the first 200 arrivals of these days. Pick a shorter stretch to see the rest.</p><?php } ?>
    <?php } ?>
  <?php } else { ?><p class="mt-4 text-sm text-ink-600">Results for &ldquo;<?= e($q) ?>&rdquo; (<?= e(plural(count($rows), 'booking')) ?>)</p><?php } ?>

  <?php $showStatus = $q !== '' || $tab === 'upcoming';
  $empty = ['arrivals' => 'No arrivals left today.', 'inhouse' => 'Nobody is in house right now.', 'departures' => 'No departures left today.', 'upcoming' => 'No arrivals on these days.']; ?>
  <?php if ($rows) { ?>
    <div class="table-wrap mt-4">
      <table class="table table-stack">
        <caption class="sr-only">Reservations</caption>
        <thead><tr><th scope="col">Guest</th><th scope="col">Room</th><th scope="col">Stay</th><?php if ($showStatus) { ?><th scope="col">Status</th><?php } ?><th scope="col"><?= $tab === 'departures' && $q === '' ? 'Balance' : 'Payment' ?></th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r) { $isLate = $r['status'] === 'CONFIRMED' && $r['checkIn'] < $today; $over = $r['status'] === 'CHECKED_IN' && $r['checkOut'] < $today; $owed = $due[$r['reservationId']] ?? 0;
              $go = match ($r['status']) { 'CONFIRMED' => 'Check in', 'CHECKED_IN' => 'Check out', default => 'Open' }; ?>
            <tr>
              <td class="cell-title min-w-48 max-w-xs"><?= e($r['guestName']) ?> <a class="code ml-1 font-normal md:ml-0 md:block lg:ml-0" href="/staff/reservations/<?= e($r['reservationId']) ?>"><?= e($r['code']) ?></a><?php if ($r['specialRequests']) { ?><p class="text-xs font-normal text-ink-600">Request: <?= e(mb_strimwidth($r['specialRequests'], 0, 60, '...')) ?></p><?php } ?></td>
              <td data-label="Room"><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?><?php if (isset($stays[$r['reservationId']])) { ?><p class="text-xs font-semibold text-ink-950">Room <?= e($stays[$r['reservationId']]) ?></p><?php } ?></td>
              <td data-label="Stay" class="whitespace-nowrap tabular-nums"><?= e(d_short($r['checkIn'])) ?> &rarr; <?= e(d($r['checkOut'])) ?><?php if ($isLate) { ?> <span class="badge badge-amber">Late</span><?php } ?><?php if ($over) { ?> <span class="badge badge-amber">Overdue</span><?php } ?></td>
              <?php if ($showStatus) { ?><td data-label="Status"><?= badge($r['status']) ?></td><?php } ?>
              <td data-label="<?= $tab === 'departures' && $q === '' ? 'Balance' : 'Payment' ?>"><?php if ($tab === 'departures' && $q === '' && isset($due[$r['reservationId']])) { ?><?= $owed > 0 ? '<span class="badge badge-red">' . e(php_money($owed)) . ' due</span>' : '<span class="badge badge-green">Nothing due</span>' ?><?php } else { ?><?= badge($r['guarantee']) ?><?php } ?></td>
              <td class="cell-action"><a class="btn btn-secondary btn-sm" href="/staff/reservations/<?= e($r['reservationId']) ?>"><?= e($go) ?><span class="sr-only"> <?= e($r['code']) ?></span></a></td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  <?php } else { ?>
    <div class="mt-4"><?= staff_empty($q !== '' ? 'No bookings match that search.' : $empty[$tab], $q !== '' ? '/staff/reception' : '', 'Clear the search') ?></div>
  <?php } ?>
</div>