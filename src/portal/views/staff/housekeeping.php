<?php /** @var Portal\Web\Ctx $c @var array $tasks @var array $floors @var array $byRoom @var array $types @var array $counts @var string $me @var array $blocks @var array $names @var bool $readOnly @var string $requestId @var string $today @var array $rooms @var string $report */
$cols = ['OPEN' => 'To clean', 'IN_PROGRESS' => 'Being cleaned', 'CLEANED' => 'Waiting for inspection'];
$by = ['OPEN' => [], 'IN_PROGRESS' => [], 'CLEANED' => []];
foreach ($tasks as $t) { $by[$t['status']][] = $t; }
$roomById = [];
foreach ($floors as $fl) { foreach ($fl as $rm) { $roomById[$rm['roomId']] = $rm; } }
$firstName = fn (?string $id) => $id !== null && isset($names[$id]) ? explode(' ', $names[$id])[0] : '';

// One status word per room. A cleaning task says more than the room's own flag, so the task wins and the two never disagree.
$state = function (array $room, ?array $task): string {
    if ($task) {
        return match ($task['status']) {
            'OPEN' => '<span class="badge badge-amber">To clean</span>',
            'IN_PROGRESS' => '<span class="badge badge-blue">Being cleaned</span>',
            'CLEANED' => '<span class="badge badge-blue">Waiting for inspection</span>',
            default => badge($room['readiness']),
        };
    }
    return badge($room['readiness']);
};
// What a cleaning task says about its room: when and by whom, not when the task was made.
$taskLine = function (array $t) use ($firstName): string {
    $who = $firstName($t['assignee'] ?? null);
    return match ($t['status']) {
        'OPEN' => 'Needs cleaning since ' . dt($t['createdAt']),
        'IN_PROGRESS' => 'Started' . ($who !== '' ? ' by ' . $who : ''),
        'CLEANED' => 'Cleaned ' . dt($t['cleanedAt'] ?? $t['createdAt']) . ($who !== '' ? ' by ' . $who : ''),
        default => '',
    };
};
// The repair that matters for a room: running now, coming up, or waiting for the manager.
$repair = function (array $room) use ($blocks, $today): string {
    $b = $blocks[$room['roomId']][0] ?? null;
    if ($b === null) { return ''; }
    $wait = in_array($b['status'], ['PENDING', 'CONFLICT'], true);
    $txt = $wait ? 'Repair asked, waiting for the manager' : ($b['startDate'] > $today ? 'Repair from ' . d_short($b['startDate']) . ' to ' . d_short($b['endDate']) : 'Blocked for repair until ' . d_short($b['endDate']));
    return '<p class="text-xs font-medium ' . ($wait ? 'text-amber-900' : 'text-ink-800') . '">' . e($txt) . '<span class="font-normal text-ink-600"> &middot; ' . e(mb_strimwidth($b['reason'], 0, 60, '...')) . '</span></p>';
};
$act = function (array $room, ?array $task, bool $withReport = true) use ($c, $me, $readOnly, $blocks, $today): string {
    if ($readOnly) { return ''; }
    $id = $room['roomId'];
    $btn = fn (string $action, string $label, string $extra = '', string $cls = 'btn-secondary') => form_open($c, $action, 'inline') . $extra . '<button class="btn ' . $cls . ' btn-sm">' . e($label) . '<span class="sr-only"> room ' . e($room['roomNumber']) . '</span></button></form>';
    $st = fn (string $to) => '<input type="hidden" name="status" value="' . $to . '"><input type="hidden" name="version" value="' . e($room['version']) . '">';
    $main = '';
    $more = '';
    if ($room['readiness'] === 'DIRTY') { $main .= $btn('/staff/housekeeping/rooms/' . $id . '/status', 'Start cleaning', $st('CLEANING'), 'btn-primary'); }
    if ($task && $task['status'] === 'IN_PROGRESS') { $main .= $btn('/staff/housekeeping/tasks/' . $task['taskId'] . '/clean', 'Mark clean', '', 'btn-primary'); }
    if ($task && $task['status'] === 'CLEANED') {
        $own = $task['assignee'] === $me;   // nobody inspects their own cleaning, managers included
        $main .= $own ? '<span class="text-xs text-ink-600">Another person must inspect</span>' : $btn('/staff/housekeeping/tasks/' . $task['taskId'] . '/inspect', 'Inspect and release', '', 'btn-primary');
    }
    $running = ($blocks[$room['roomId']][0] ?? null);
    $running = $running && $running['status'] === 'APPROVED' && $running['startDate'] <= $today ? $running : null;   // a repair that is running today
    if ($room['readiness'] === 'OUT_OF_SERVICE' && $running) { $main .= '<span class="text-xs text-ink-600">Blocked by maintenance until ' . e(d_short($running['endDate'])) . '</span>'; }
    elseif ($room['readiness'] === 'OUT_OF_SERVICE') { $main .= $btn('/staff/housekeeping/rooms/' . $id . '/status', 'Back in service', $st('DIRTY'), 'btn-secondary'); }
    if ($room['readiness'] === 'READY') { $more .= $btn('/staff/housekeeping/rooms/' . $id . '/status', 'Mark dirty', $st('DIRTY'), 'btn-soft-yellow w-full justify-start'); }

    if (in_array($room['readiness'], ['READY', 'DIRTY'], true)) {
        // Out of service needs a reason and a second look: the room cannot be sold or given to a guest until it is put back.
        $more .= '<details class="w-full"><summary class="btn btn-soft-red btn-sm w-full cursor-pointer justify-start">Out of service<span class="sr-only"> room ' . e($room['roomNumber']) . '</span></summary>'
            . form_open($c, '/staff/housekeeping/rooms/' . $id . '/status', 'mt-2 grid gap-2', 'data-confirm="Take room ' . e($room['roomNumber']) . ' out of service? It cannot be sold or given to a guest until it is put back."')
            . $st('OUT_OF_SERVICE') . '<div><label class="label" for="oos-' . e($id) . '">Why?</label><input class="input" id="oos-' . e($id) . '" name="reason" required maxlength="120"></div><button class="btn btn-secondary btn-sm">Confirm</button></form></details>';
    }
    // A repair can be reported from every room's row. The rest (mark dirty, out of service) sit under More, only where they apply.
    $reportLink = '<a class="btn btn-ghost btn-sm w-full justify-start" data-report-room="' . e($id) . '" href="/staff/housekeeping?report=' . e($id) . '#report">Report a problem<span class="sr-only"> in room ' . e($room['roomNumber']) . '</span></a>';
    if ($withReport) { $more .= $reportLink; }
    return $main . ($more !== '' ? '<details class="more" data-menu="more"><summary class="btn btn-ghost btn-sm cursor-pointer">More<span class="sr-only"> for room ' . e($room['roomNumber']) . '</span></summary><div class="more-pop">' . $more . '</div></details>' : '');
};
$notReady = ($counts['DIRTY'] ?? 0) + ($counts['CLEANING'] ?? 0);
$strip = ['READY' => 'Ready', 'OCCUPIED' => 'Occupied', 'DIRTY' => 'To clean', 'CLEANING' => 'Cleaning or inspection', 'OUT_OF_SERVICE' => 'Out of service']; ?>
<div class="container-page pb-4 pt-8 sm:pt-10">
  <div class="staff-head">
    <div><h1 class="page-title">Housekeeping</h1>
      <p class="page-sub"><?= $readOnly ? 'Which rooms are ready for arriving guests. Housekeeping changes this board.' : e($notReady . ($notReady === 1 ? ' room is' : ' rooms are') . ' not ready.') ?></p></div>
    <?php if (!$readOnly) { ?><a class="btn btn-secondary" data-report-room="" href="/staff/housekeeping?report=1#report">Report a problem</a><?php } ?>
  </div>
  <div class="kpi-strip mt-5 grid-cols-5" role="list" aria-label="Room counts">
    <?php foreach ($strip as $k => $label) { ?><div class="kpi-cell" role="listitem"><p class="kpi-label"><?= e($label) ?></p><p class="kpi-value"><?= e($counts[$k] ?? 0) ?></p></div><?php } ?>
  </div>

  <?php if (!$readOnly) { $pick = $report !== '' && isset($roomById[$report]) ? $report : ''; ?>
    <?php // A panel that opens from the "Report a problem" buttons and closes with Close, Cancel or Escape. Without JavaScript the buttons load ?report= and Close goes back to the plain page. ?>
    <section id="report" class="card card-pad mt-6 scroll-mt-20" aria-labelledby="report-h"<?= $report !== '' ? '' : ' hidden' ?>>
      <div class="flex items-start justify-between gap-3">
        <div><h2 id="report-h" class="text-base font-semibold text-ink-950">Report a problem</h2>
          <p class="page-sub">Say which room and when it should not be sold. If a guest is in the way, the manager decides.</p></div>
        <a class="btn btn-ghost btn-sm shrink-0" href="/staff/housekeeping" data-report-close>Close<span class="sr-only"> the problem report</span></a>
      </div>
      <?= form_open($c, '/staff/maintenance', 'mt-4 grid gap-4 sm:grid-cols-2', 'data-date-pair') ?>
        <input type="hidden" name="requestId" value="<?= e($requestId) ?>">
        <input type="hidden" name="back" value="/staff/housekeeping">
        <div class="sm:col-span-2"><label class="label" for="r-room">Room</label><select class="input" id="r-room" name="roomId" required><option value="">Choose a room</option>
          <?php foreach ($rooms as $rm) { ?><option value="<?= e($rm['roomId']) ?>"<?= $rm['roomId'] === $pick ? ' selected' : '' ?>>Room <?= e($rm['roomNumber']) ?> (floor <?= e($rm['floor']) ?>)<?= !empty($blocks[$rm['roomId']]) ? ' - repair already reported' : '' ?></option><?php } ?></select></div>
        <?= field('From', 'startDate', 'date', $today, 'required min="' . e($today) . '" data-checkin') ?>
        <?= field('Until (the room is back on this date)', 'endDate', 'date', plus_days($today, 1), 'required min="' . e(plus_days($today, 1)) . '" data-checkout') ?>
        <div class="sm:col-span-2"><?= textarea_field('What is wrong?', 'reason', '', 'required maxlength="200"', 'For example: bathroom tap leaks, air conditioning not cooling.') ?></div>
        <div class="flex flex-wrap gap-2 sm:col-span-2"><button class="btn btn-primary">Send report</button><a class="btn btn-ghost" href="/staff/housekeeping" data-report-close>Cancel</a></div>
      </form>
    </section>
  <?php } ?>

  <div class="section-head"><h2>Task board</h2></div>
  <div class="grid gap-4 lg:grid-cols-3">
    <?php foreach ($cols as $k => $label) { ?>
      <section class="list-card" aria-labelledby="col-<?= e($k) ?>">
        <div class="list-head"><h2 id="col-<?= e($k) ?>"><?= e($label) ?></h2><span class="badge badge-slate"><?= count($by[$k]) ?></span></div>
        <?php if ($by[$k]) { ?><ul><?php foreach ($by[$k] as $t) { $room = $roomById[$t['roomId']] ?? null; ?>
          <li class="border-b border-ink-100 p-3 last:border-b-0">
            <p class="flex items-baseline justify-between gap-2"><span class="text-sm font-semibold text-ink-950">Room <?= e($t['roomNumber']) ?></span><span class="text-xs text-ink-600">Floor <?= e($t['floor']) ?><?= $room ? ' &middot; ' . e($types[$room['roomTypeId']] ?? '') : '' ?></span></p>
            <p class="mt-0.5 text-xs text-ink-600"><?= e($taskLine($t)) ?></p>
            <?= $room ? $repair($room) : '' ?>
            <?php if (!$readOnly && $room) { ?><div class="mt-2.5 flex flex-wrap items-center gap-2"><?= $act($room, $t, false) ?></div><?php } ?>
          </li>
        <?php } ?></ul><?php } else { ?><p class="list-empty">Nothing here.</p><?php } ?>
      </section>
    <?php } ?>
  </div>

  <?php // Housekeeping and the manager see the rooms that need something first; the full list is one tap away. Reception has no actions, so it gets every room.
  $needs = fn (array $rm) => !in_array($rm['readiness'], ['READY', 'OCCUPIED'], true) || !empty($blocks[$rm['roomId']]);
  $showAll = $readOnly || $c->q('rooms') === 'all';
  $needCount = 0; foreach ($floors as $fr) { foreach ($fr as $rm) { if ($needs($rm)) { $needCount++; } } } ?>
  <div class="section-head"><h2>All rooms by floor</h2></div>
  <?php if (!$readOnly) { ?><nav aria-label="Which rooms to list" class="tabs mt-3"><a class="tab" href="/staff/housekeeping" <?= !$showAll ? 'aria-current="page"' : '' ?>>Needs action (<?= e($needCount) ?>)</a><a class="tab" href="/staff/housekeeping?rooms=all" <?= $showAll ? 'aria-current="page"' : '' ?>>All rooms</a></nav><?php if (!$showAll && $needCount === 0) { ?><div class="mt-3"><?= staff_empty('Every room is ready or occupied.') ?></div><?php } } ?>
  <?php foreach ($floors as $floor => $floorRooms) { $floorRooms = $showAll ? $floorRooms : array_values(array_filter($floorRooms, $needs)); if (!$floorRooms) { continue; } ?>
    <div class="table-wrap mt-3"><table class="table table-stack lg:table-fixed"><caption class="px-4 py-2 text-left text-xs font-medium text-ink-600">Floor <?= e($floor) ?></caption>
      <thead><tr><th scope="col" class="lg:w-20">Room</th><th scope="col" class="lg:w-48">Type</th><th scope="col" class="lg:w-40">Status</th><th scope="col">Repair</th><th scope="col" class="lg:w-[28rem]"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
        <?php foreach ($floorRooms as $rm) { $task = $byRoom[$rm['roomId']] ?? null; ?>
          <tr>
            <td class="cell-title"><span class="code"><?= e($rm['roomNumber']) ?></span></td>
            <td data-label="Type"><?= e($types[$rm['roomTypeId']] ?? '') ?> <span class="text-ink-600">&middot; <?= e($rm['view']) ?></span></td>
            <td data-label="Status"><?= $state($rm, $task) ?></td>
            <td data-label="Repair"><?= $repair($rm) ?></td>
            <td class="cell-action"><?= $act($rm, $task) ?></td>
          </tr>
        <?php } ?>
      </tbody>
    </table></div>
  <?php } ?></div>
