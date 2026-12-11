<?php /** @var array $types */ ?>
<div class="container-page pb-4 pt-8 sm:pt-12">
  <h1 class="page-title">Rooms and suites</h1>
  <p class="page-lead">Every room has free Wi-Fi, air conditioning, a rain shower and an in-room safe. Prices are per room per night, VAT included.</p>
  <div class="mt-10 space-y-10 sm:mt-14 sm:space-y-14">
    <?php foreach ($types as $t) { $ph = room_photos($t); ?>
      <article class="group grid gap-5 md:grid-cols-12 md:gap-8">
        <a href="/rooms/<?= e($t['slug']) ?>" class="photo block aspect-[3/2] md:col-span-6" tabindex="-1" aria-hidden="true">
          <img src="<?= e($ph[0]['src']) ?>" srcset="<?= e($ph[0]['small']) ?> 800w, <?= e($ph[0]['src']) ?> 1600w" sizes="(min-width: 768px) 50vw, 100vw" alt="" class="zoom-img size-full object-cover" width="1600" height="1067" loading="lazy">
        </a>
        <div class="flex flex-col md:col-span-6 md:justify-center md:py-2">
          <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <h2 class="font-display text-3xl font-medium tracking-tight sm:text-4xl"><a class="hover:underline" href="/rooms/<?= e($t['slug']) ?>"><?= e($t['name']) ?></a></h2>
            <p class="whitespace-nowrap"><span class="text-2xl font-semibold text-ink-950"><?= e(peso((int) $t['nightlyMinor'])) ?></span> <span class="text-sm text-ink-600">a night</span></p>
          </div>
          <p class="mt-1 text-ink-600"><?= e(room_facts($t)) ?></p>
          <p class="text-pretty mt-4 text-ink-700"><?= e($t['description']) ?></p>
          <p class="mt-4 text-sm text-ink-600"><?= e(implode(' · ', array_slice($t['amenities'], 0, 6))) ?></p>
          <div class="mt-6 flex flex-wrap gap-3"><a class="btn btn-primary" href="/search?room=<?= e($t['slug']) ?>">Check dates<span class="sr-only"> for <?= e($t['name']) ?></span></a><a class="btn btn-secondary" href="/rooms/<?= e($t['slug']) ?>">See the room<span class="sr-only">: <?= e($t['name']) ?></span></a></div>
        </div>
      </article>
    <?php } ?>
  </div>
</div>
