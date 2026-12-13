<?php /** @var Portal\Web\Ctx $c @var array $groups @var int $active */
$why = ['email' => 'same email', 'phone' => 'same phone number', 'name' => 'same name'];
// The choices carry what tells identical records apart: bookings, the day it was added and a short id.
$label = fn (array $x) => $x['fullName'] . ' (' . $x['email'] . ') · ' . plural((int) $x['bookings'], 'booking') . ' · added ' . d_short(substr((string) $x['createdAt'], 0, 10)) . ' · #' . substr((string) $x['guestId'], 0, 4); ?>
<div class="container-page max-w-5xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Possible duplicate guests</h1>
  <p class="mt-1 text-ink-600"><?= e(count($groups)) ?> <?= count($groups) === 1 ? 'group' : 'groups' ?> among <?= e($active) ?> active guests. Choose the record to keep and the record to remove. The removed record's bookings move to the kept one. You see counts only, never payment or booking details.</p>
  <?php if ($groups) { ?>
    <div class="mt-6 space-y-6">
      <?php foreach ($groups as $gi => $g) { $byId = array_column($g['guests'], null, 'guestId'); ?>
        <section class="card card-pad" aria-labelledby="g<?= $gi ?>">
          <h2 id="g<?= $gi ?>" class="font-semibold">Group <?= $gi + 1 ?></h2>
          <?php $card = fn (array $x) => '<li class="rounded-lg border border-ink-200 p-3 text-sm"><p class="font-semibold">' . e($x['fullName']) . '</p><p class="break-all text-ink-700">' . e($x['email']) . '</p><p class="text-ink-700">' . e(staff_phone($x['phone'])) . '</p>'
              . '<p class="mt-1 text-xs text-ink-600">' . e(plural((int) $x['bookings'], 'booking')) . ' &middot; ' . ($x['hasAccount'] ? 'has a sign-in' : 'no sign-in') . ' &middot; added ' . e(d(substr((string) $x['createdAt'], 0, 10))) . '</p></li>';
          $shownN = 4; $recs = $g['guests']; ?>
          <ul class="mt-3 grid gap-3 sm:grid-cols-2"><?php foreach (array_slice($recs, 0, $shownN) as $x) { echo $card($x); } ?></ul>
          <?php if (count($recs) > $shownN) { ?><details class="mt-2"><summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-ink-800 underline decoration-ink-300 underline-offset-4">Show <?= e(count($recs) - $shownN) ?> more records</summary>
            <ul class="mt-2 grid gap-3 sm:grid-cols-2"><?php foreach (array_slice($recs, $shownN) as $x) { echo $card($x); } ?></ul></details><?php } ?>
          <h3 class="mt-4 text-sm font-semibold">What matches</h3>
          <?php $pairs = $g['pairs'] ?? []; $pl = fn (array $p) => '<li>' . e($byId[$p['a']]['fullName'] ?? '?') . ' and ' . e($byId[$p['b']]['fullName'] ?? '?') . ': ' . e(implode(', ', array_map(fn ($rs) => $why[$rs] ?? $rs, $p['reasons']))) . '</li>'; ?>
          <ul class="mt-1 space-y-1 text-sm text-ink-800"><?php foreach (array_slice($pairs, 0, 5) as $p) { echo $pl($p); } ?></ul>
          <?php if (count($pairs) > 5) { ?><details class="mt-1"><summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-ink-800 underline decoration-ink-300 underline-offset-4">Show <?= e(count($pairs) - 5) ?> more matches</summary>
            <ul class="mt-1 space-y-1 text-sm text-ink-800"><?php foreach (array_slice($pairs, 5) as $p) { echo $pl($p); } ?></ul></details><?php } ?>          <?php if (count($g['guests']) > 2) { ?><p class="mt-2 text-sm text-ink-600">This group has <?= count($g['guests']) ?> records. Not every pair matches, so only pairs that share something can be merged. Merge two at a time.</p><?php } ?>
          <?= form_open($c, '/staff/guests/merge', 'mt-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end') ?>
            <?= select_field('Keep this record', 'keepGuestId', ['' => 'Choose a record'] + array_column(array_map(fn ($x) => ['id' => $x['guestId'], 'l' => $label($x)], $g['guests']), 'l', 'id'), '', 'required') ?>
            <?= select_field('Remove this record (its bookings move to the kept one)', 'mergeGuestId', ['' => 'Choose a record'] + array_column(array_map(fn ($x) => ['id' => $x['guestId'], 'l' => $label($x)], $g['guests']), 'l', 'id'), '', 'required') ?>
            <button class="btn btn-primary">Review merge</button>
          </form>
        </section>
      <?php } ?>
    </div>
  <?php } else { ?><div class="card card-pad mt-6 text-center">No possible duplicates right now. New guests are checked each time you open this page.</div><?php } ?>
</div>
