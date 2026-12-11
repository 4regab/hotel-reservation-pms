<?php /** @var array $t */
use Portal\Hotel;

$ph = room_photos($t);
$hours = (int) $t['freeCancelHours']; ?>
<div class="container-page pb-4 pt-6 sm:pt-10">
  <nav aria-label="Breadcrumb" class="flex items-center text-sm text-ink-600"><a class="link inline-flex min-h-11 items-center" href="/rooms">Rooms</a> <span aria-hidden="true" class="mx-1">/</span> <?= e($t['name']) ?></nav>
  <h1 class="page-title mt-2"><?= e($t['name']) ?></h1>
  <p class="mt-2 text-lg text-ink-600"><?= e($t['tagline']) ?>. <?= e(room_facts($t)) ?>.</p>

  <div class="gal mt-6" data-gallery>
    <div class="gal-track" tabindex="0" role="region" aria-label="Photos of the <?= e($t['name']) ?> room. Use the left and right arrow keys to move between photos.">
      <?php foreach ($ph as $i => $p) { ?>
        <figure class="gal-slide"><img src="<?= e($p['src']) ?>" srcset="<?= e($p['small']) ?> 800w, <?= e($p['src']) ?> 1600w" sizes="(min-width: 1024px) 640px, 100vw" alt="<?= e($p['alt']) ?>" width="1600" height="1067"<?= $i === 0 ? ' fetchpriority="high"' : ' loading="lazy"' ?>></figure>
      <?php } ?>
    </div>
    <?php if (count($ph) > 1) { ?>
      <p class="gal-count" aria-hidden="true">1 / <?= count($ph) ?></p>
      <button type="button" class="gal-btn prev" aria-label="Previous photo"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></button>
      <button type="button" class="gal-btn next" aria-label="Next photo"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg></button>
    <?php } ?>
  </div>

  <div class="mt-8 grid gap-8 lg:mt-12 lg:grid-cols-3 lg:gap-14">
    <div class="lg:col-span-2">
      <p class="text-pretty text-lg text-ink-700"><?= e($t['description']) ?></p>

      <h2 class="mt-12 text-2xl font-medium">What this room offers</h2>
      <ul class="mt-4 grid gap-x-8 sm:grid-cols-2"><?php foreach ($t['amenities'] as $a) { ?><li class="border-b border-ink-200/70 py-3 text-ink-800"><?= e($a) ?></li><?php } ?></ul>

      <h2 class="mt-12 text-2xl font-medium">Good to know</h2>
      <dl class="mt-4 divide-y divide-ink-200/70 rounded-2xl bg-white ring-1 ring-ink-200/70">
        <div class="grid gap-1 px-4 py-3 sm:grid-cols-3 sm:px-5"><dt class="font-medium text-ink-950">Check-in</dt><dd class="sm:col-span-2">From <?= e(Hotel::CHECK_IN) ?>. Bring a valid photo ID.</dd></div>
        <div class="grid gap-1 px-4 py-3 sm:grid-cols-3 sm:px-5"><dt class="font-medium text-ink-950">Check-out</dt><dd class="sm:col-span-2">By <?= e(Hotel::CHECK_OUT) ?>.</dd></div>
        <div class="grid gap-1 px-4 py-3 sm:grid-cols-3 sm:px-5"><dt class="font-medium text-ink-950">Cancelling</dt><dd class="sm:col-span-2">Free up to <?= e($hours) ?> hours before check-in. After that, we keep the first night and refund the rest.</dd></div>
        <div class="grid gap-1 px-4 py-3 sm:grid-cols-3 sm:px-5"><dt class="font-medium text-ink-950">Paying</dt><dd class="sm:col-span-2">Card, GCash or Maya. VAT is included in the price.</dd></div>
        <div class="grid gap-1 px-4 py-3 sm:grid-cols-3 sm:px-5"><dt class="font-medium text-ink-950">Where</dt><dd class="sm:col-span-2"><?= e(Hotel::address()) ?>. <a class="link" href="<?= e(Hotel::directionsUrl()) ?>" target="_blank" rel="noopener">Get directions<span class="sr-only"> (opens Google Maps in a new tab)</span></a></dd></div>
      </dl>
    </div>

    <aside id="reserve" class="scroll-mt-6 lg:sticky lg:top-6 lg:self-start" aria-labelledby="book-h">
      <div class="card p-5 shadow-float sm:p-6">
        <p class="flex items-baseline gap-2"><span class="font-display text-3xl font-medium text-ink-950"><?= e(peso((int) $t['nightlyMinor'])) ?></span> <span class="text-ink-600">a night</span></p>
        <h2 id="book-h" class="mt-1 text-sm font-medium text-ink-700">Pick your dates to see the total</h2>
        <div class="mt-4"><?php $compact = true; $uid = 'r'; $room = $t['slug']; include __DIR__ . '/partials/search_form.php'; ?></div>
        <p class="mt-3 text-center text-sm text-ink-600">You won't be charged yet. VAT is included.</p>
      </div>
    </aside>
  </div>
</div>
<div class="mbar">
  <p class="min-w-0 leading-tight"><span class="block text-xs text-ink-600">From</span><span class="text-lg font-semibold text-ink-950"><?= e(peso((int) $t['nightlyMinor'])) ?></span> <span class="text-sm text-ink-600">a night</span></p>
  <a class="btn btn-primary" href="#reserve">Check dates</a>
</div>
