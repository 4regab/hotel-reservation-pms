<?php /** @var Portal\Web\Ctx $c @var ?array $staying total and rows (r = reservation, due = what they owe now or null) */
use Portal\Web\StaffFinance; ?>
<div class="container-page max-w-6xl pb-4 pt-8 sm:pt-10">
  <div class="staff-head">
    <div><h1 class="page-title">Guests staying</h1>
      <p class="page-sub">Everyone checked in now, soonest to leave first. Open a bill to add a charge such as the minibar or laundry. The front desk takes what is due at check-out.</p></div>
  </div>
  <?php if ($staying === null) { ?>
    <p class="alert alert-warn mt-6 text-sm">The list of guests could not be loaded right now. Try again in a moment.</p>
  <?php } elseif (!$staying['rows']) { ?>
    <div class="mt-6"><?= staff_empty('No guests are checked in right now.') ?></div>
  <?php } else { ?>
    <div class="table-wrap mt-6"><table class="table table-stack lg:table-fixed"><caption class="sr-only">Guests staying now</caption>
      <thead><tr><th scope="col">Guest</th><th scope="col" class="lg:w-44">Room type</th><th scope="col" class="lg:w-48">Leaves</th><th scope="col" class="lg:w-48">Balance</th><th scope="col" class="lg:w-36"><span class="sr-only">Open bill</span></th></tr></thead>
      <tbody><?php foreach ($staying['rows'] as $s) { $r = $s['r']; $badge = StaffFinance::dueBadge($s['due']); $href = '/staff/reservations/' . $r['reservationId'] . '#bill'; ?>
        <tr>
          <td class="cell-title"><?= e($r['guestName']) ?> <a class="code ml-1" href="<?= e($href) ?>"><?= e($r['code']) ?></a></td>
          <td data-label="Room type"><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?></td>
          <td data-label="Leaves" class="whitespace-nowrap<?= $r['checkOut'] < today() ? ' font-semibold text-amber-900' : '' ?>"><?= e(ucfirst(StaffFinance::leaves($r['checkOut']))) ?></td>
          <td data-label="Balance"><?= $badge ? '<span class="badge ' . e($badge[0]) . '">' . e($badge[1]) . '</span>' : '<span class="text-sm text-ink-600">Bill not ready</span>' ?></td>
          <td class="cell-action"><a class="btn btn-secondary btn-sm" href="<?= e($href) ?>">Open bill<span class="sr-only"> for <?= e($r['guestName']) ?></span></a></td>
        </tr>
      <?php } ?></tbody>
    </table></div>
    <p class="mt-3 text-sm text-ink-600"><?= e(plural($staying['total'], 'guest')) ?> staying. "Paid so far" means nothing is owed yet; a charge added before check-out still goes on the bill.</p>
  <?php } ?>
</div>
