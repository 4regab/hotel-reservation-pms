<?php /** The hotel's address and ways to reach it. Facts come from Portal\Hotel (one place). Set $headingId to give the heading an id. */
use Portal\Hotel;

$headingId = $headingId ?? 'gt-h'; ?>
<section class="card card-pad" aria-labelledby="<?= e($headingId) ?>">
  <h2 id="<?= e($headingId) ?>" class="text-lg font-semibold">Getting there</h2>
  <address class="mt-3 not-italic text-ink-800"><span class="block font-medium text-ink-950">MA Hotel</span><?php foreach (Hotel::addressLines() as $line) { ?><span class="block"><?= e($line) ?></span><?php } ?></address>
  <p class="mt-3 text-sm text-ink-600">SM Megamall is 7 minutes on foot. Ninoy Aquino Airport (Terminal 3) is about 35 minutes by car.</p>
  <div class="mt-4 flex flex-wrap gap-3">
    <a class="btn btn-secondary btn-sm" href="<?= e(Hotel::directionsUrl()) ?>" target="_blank" rel="noopener">Get directions<span class="sr-only"> (opens Google Maps in a new tab)</span></a>
    <a class="btn btn-ghost btn-sm" href="<?= e(Hotel::telHref()) ?>">Call <?= e(Hotel::PHONE) ?></a>
  </div>
</section>
