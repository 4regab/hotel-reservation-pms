<?php /** @var string $heading @var string $message @var int $status @var ?array $types room types to suggest (only the "page not found" page sends them) */ ?>
<div class="container-page max-w-xl pb-4 pt-16 text-center sm:pt-24">
  <p class="font-display text-7xl font-medium tracking-tight text-clay-700 sm:text-8xl"><?= e($status) ?></p>
  <h1 class="page-title mt-4"><?= e($heading) ?></h1>
  <p class="mt-4 text-ink-600"><?= e($c->isStaff() && (int) $status === 404 ? 'That page does not exist in the staff area.' : $message) ?></p>
  <?php if ($c->isStaff()) { ?>
    <?php if ((int) $status === 403) { ?><p class="mt-2 text-sm text-ink-600">Ask a manager or IT to change your access if you need this page.</p><?php } ?>
    <p class="mt-8 flex flex-wrap justify-center gap-3"><a class="btn btn-primary" href="/staff">Back to your dashboard</a></p>
  <?php } else { ?>
  <p class="mt-8 flex flex-wrap justify-center gap-3"><a class="btn btn-primary" href="/">Back to home</a><a class="btn btn-secondary" href="/search">Find a room</a></p>
  <?php } ?>
</div>
<?php if (!empty($types) && !$c->isStaff()) { ?>
  <div class="container-page pb-4 pt-12">
    <h2 class="text-xl font-medium">Looking for a room?</h2>
    <div class="mt-4"><?php $uid = 'e'; include __DIR__ . '/partials/search_form.php'; ?></div>
    <h2 class="mt-10 text-xl font-medium">Rooms at MA Hotel</h2>
    <ul class="mt-4 grid gap-4 sm:grid-cols-3">
      <?php foreach ($types as $t) { ?>
        <li class="card overflow-hidden p-2">
          <div class="photo"><img src="<?= e(room_photos($t)[0]['small']) ?>" alt="" class="aspect-[3/2] w-full object-cover" width="800" height="533" loading="lazy"></div>
          <div class="p-3">
            <p class="font-display text-xl font-medium"><a class="hover:underline" href="/rooms/<?= e($t['slug']) ?>"><?= e($t['name']) ?></a></p>
            <p class="mt-1 text-sm text-ink-600"><?= e(peso((int) $t['nightlyMinor'])) ?> a night</p>
          </div>
        </li>
      <?php } ?>
    </ul>
  </div>
<?php } ?>
