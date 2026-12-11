<?php /** @var Portal\Web\Ctx $c @var array $blocks @var array $rooms @var string $requestId @var string $today */
// What a block means today, in words staff use. The service says APPROVED for a block that has not started or is over.
$word = function (array $b) use ($today): array {
    return match (true) {
        in_array($b['status'], ['PENDING', 'CONFLICT'], true) => ['badge-amber', 'Waiting for the manager'],
        $b['status'] === 'REJECTED' => ['badge-slate', 'Declined'],
        $b['endDate'] <= $today => ['badge-slate', 'Finished'],
        $b['startDate'] > $today => ['badge-blue', 'Coming up'],
        default => ['badge-green', 'Active now'],
    };
};
$groups = ['Waiting for the manager' => [], 'Blocked now' => [], 'Coming up' => [], 'Past' => []];
foreach ($blocks as $b) {
    $g = in_array($b['status'], ['PENDING', 'CONFLICT'], true) ? 'Waiting for the manager' : ($b['status'] === 'REJECTED' || $b['endDate'] <= $today ? 'Past' : ($b['startDate'] > $today ? 'Coming up' : 'Blocked now'));
    $groups[$g][] = $b;
}
usort($groups['Past'], fn ($a, $b) => strcmp($b['endDate'], $a['endDate'])); ?>
<?php $isList = $c->role() === 'reception'; ?>
<div class="container-page max-w-5xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title"><?= $isList ? 'Blocked rooms' : 'Maintenance' ?></h1>
  <?php if ($isList) { ?>
    <p class="page-sub max-w-2xl">Rooms that are not for sale now or soon. This is a list to read. Housekeeping, maintenance and the manager change it.</p>
  <?php } else { ?>
    <p class="page-sub max-w-2xl">A blocked room is not sold for the dates you choose. A block never moves a guest who already has the room: those cases go to the manager.</p>
  <?php } ?>
  <?php if ($rooms) { ?>
    <?= form_open($c, '/staff/maintenance', 'card card-pad mt-6 grid gap-4 sm:grid-cols-2', 'data-date-pair') ?>
      <h2 class="text-base font-semibold sm:col-span-2">Report a problem or block a room</h2>
      <input type="hidden" name="requestId" value="<?= e($requestId) ?>">
      <input type="hidden" name="back" value="/staff/maintenance">
      <div class="sm:col-span-2"><label class="label" for="m-room">Room</label><select class="input" id="m-room" name="roomId" required><option value="">Choose a room</option>
        <?php foreach ($rooms as $r) { ?><option value="<?= e($r['roomId']) ?>"><?= e($r['roomNumber']) ?> (floor <?= e($r['floor']) ?>, <?= e(strtolower(str_replace('_', ' ', $r['readiness']))) ?>)</option><?php } ?></select></div>
      <?= field('From', 'startDate', 'date', $today, 'required min="' . e($today) . '" data-checkin') ?>
      <?= field('Until (the room is back on this date)', 'endDate', 'date', plus_days($today, 1), 'required min="' . e(plus_days($today, 1)) . '" data-checkout') ?>
      <div class="sm:col-span-2"><?= textarea_field('What is wrong?', 'reason', '', 'required maxlength="200"', 'For example: bathroom tap leaks, air conditioning not cooling.') ?></div>
      <div class="sm:col-span-2"><button class="btn btn-primary">Block room</button></div>
    </form>
  <?php } ?>
  <?php if (!$blocks) { ?><div class="mt-6"><?= staff_empty($isList ? 'No rooms are blocked right now.' : 'No rooms are blocked. Use the form above when a room needs repair.') ?></div><?php } ?>
  <?php foreach ($groups as $title => $rows) { if (!$rows) { continue; } ?>
    <div class="section-head"><h2><?= e($title) ?> <span class="badge badge-slate ml-1"><?= count($rows) ?></span></h2></div>
    <?php // Fixed column widths, the same in every group, so the columns line up from one table to the next. Reason takes the rest. ?>
    <div class="table-wrap"><table class="table table-stack lg:table-fixed"><caption class="sr-only"><?= e($title) ?></caption>
      <thead><tr><th scope="col" class="lg:w-28">Room</th><th scope="col" class="lg:w-60">Dates</th><th scope="col">Reason</th><th scope="col" class="lg:w-52">Status</th><th scope="col" class="lg:w-48">Reported</th></tr></thead>
      <tbody><?php foreach ($rows as $b) { [$cls, $txt] = $word($b); ?>
        <tr>
          <td class="cell-title font-semibold">Room <?= e($b['roomNumber']) ?></td>
          <td data-label="Dates" class="whitespace-nowrap"><?= e(d_range($b['startDate'], $b['endDate'])) ?></td>
          <td data-label="Reason"><?= e($b['reason']) ?><?php if ($b['decisionNote']) { ?><p class="text-xs text-ink-600">Manager: <?= e($b['decisionNote']) ?></p><?php } ?></td>
          <td data-label="Status"><span class="badge <?= e($cls) ?>"><?= e($txt) ?></span></td>
          <td data-label="Reported" class="whitespace-nowrap text-ink-600"><?= e(dt($b['createdAt'])) ?></td>
        </tr><?php } ?></tbody>
    </table></div>
  <?php } ?>
</div>