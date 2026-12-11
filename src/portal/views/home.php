<?php /** @var Portal\Web\Ctx $c @var array $types */
use Portal\Hotel;

$form = ['checkIn' => plus_days(today(), 1), 'checkOut' => plus_days(today(), 3), 'adults' => 2, 'rooms' => 1];
$from = $types ? min(array_column($types, 'nightlyMinor')) : 0;
$faq = [
    ['Can I cancel if my plans change?', 'Yes. Cancel free up to 48 hours before you arrive. Closer to your stay, we keep the first night and refund the rest to the way you paid.'],
    ['Is breakfast included?', 'Yes with a Deluxe room (breakfast for two) and a Suite (breakfast for four). Standard rooms are room only.'],
    ['How can I pay?', 'By card, GCash or Maya, on our payment partner\'s secure page. Your card number never reaches us. We email your confirmation as soon as the payment goes through.'],
    ['Can I pay when I arrive instead?', 'Talk to the front desk. Our manager can approve paying at the hotel for your booking.'],
    ['What time can I check in and out?', 'Check-in is from ' . Hotel::CHECK_IN . ' and check-out is by ' . Hotel::CHECK_OUT . '. Arriving early? Tell the front desk and they will try to have your room ready, though we cannot promise it.'],
];
$lobby = Hotel::lobby()[0];
?>
<!-- 1. Hero: one photo of the city at night, a plain promise, and the search bar. -->
<section class="relative isolate overflow-hidden bg-ink-950 text-white" aria-labelledby="hero-h">
  <img src="/assets/img/hero-metro-manila-night.webp" alt="" class="absolute inset-0 -z-20 size-full object-cover object-[50%_80%]" width="1920" height="1440" fetchpriority="high">
  <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ink-950/90 via-ink-950/35 to-ink-950/55"></div>
<div class="absolute inset-0 -z-10 bg-gradient-to-r from-ink-950/60 via-ink-950/30 to-transparent"></div>
  <div class="container-page flex min-h-[38rem] flex-col justify-end gap-10 pb-8 pt-32 sm:min-h-[40rem] sm:pb-12 lg:min-h-[38rem]">
    <div class="max-w-3xl">
      <h1 id="hero-h" class="text-balance font-display text-5xl font-medium leading-[1.02] tracking-[-0.01em] text-white sm:text-6xl lg:text-7xl">Sleep well in Ortigas.</h1>
      <p class="text-pretty mt-5 max-w-xl text-lg text-white/90 sm:text-xl">Walk to the malls, come back to a rain shower and a quiet room. Someone is always at the front desk.</p>
      <p class="mt-4 text-sm font-medium text-white/85">45 rooms &middot; Front desk open all night<?= $from > 0 ? ' &middot; From ' . e(peso($from)) : '' ?></p>
    </div>
    <div id="find" class="max-w-4xl scroll-mt-6">
      <h2 class="sr-only">Find a room</h2>
      <?php $uid = 'h'; include __DIR__ . '/partials/search_form.php'; ?>
      <p class="mt-3 text-sm text-white/85">Free cancellation up to 48 hours before check-in. Prices include VAT.</p>
    </div>
  </div>
</section>

<!-- 2. The rooms: photo cards. A swipe row on a phone, three across on a desktop. -->
<section class="container-page mt-14 sm:mt-20" aria-labelledby="rooms-h">
  <div class="flex flex-wrap items-end justify-between gap-4">
    <h2 id="rooms-h" class="section-title">Pick your room</h2>
    <a href="/rooms" class="link">Compare all rooms</a>
  </div>
  <ul class="no-scrollbar scroll-snap-x -mx-4 mt-8 flex scroll-px-4 gap-4 overflow-x-auto px-4 pb-2 sm:-mx-6 sm:scroll-px-6 sm:px-6 lg:mx-0 lg:scroll-px-0 lg:grid lg:grid-cols-3 lg:gap-6 lg:overflow-visible lg:px-0">
    <?php foreach ($types as $t) { $ph = room_photos($t)[0]; ?>
      <li class="snap-start basis-[82%] shrink-0 sm:basis-[46%] lg:basis-auto">
        <a href="/rooms/<?= e($t['slug']) ?>" class="group block rounded-2xl">
          <span class="listing-photo"><img src="<?= e($ph['small']) ?>" alt="<?= e($ph['alt']) ?>" class="zoom-img" width="800" height="533" loading="lazy"></span>
          <span class="mt-3 flex items-baseline justify-between gap-3">
            <span class="font-display text-2xl font-medium tracking-tight text-ink-950 group-hover:underline"><?= e($t['name']) ?></span>
            <span class="whitespace-nowrap text-sm text-ink-700"><span class="font-semibold text-ink-950"><?= e(peso((int) $t['nightlyMinor'])) ?></span> a night</span>
          </span>
          <span class="mt-1 block text-sm text-ink-600"><?= e(room_facts($t)) ?></span>
          <span class="mt-1 block text-sm text-ink-700"><?= e($t['tagline']) ?></span>
        </a>
      </li>
    <?php } ?>
  </ul>
</section>

<!-- 3. Where the hotel is: the address, a way to get there, and what is nearby. -->
<section class="container-page mt-20 sm:mt-28" aria-labelledby="where-h">
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-14">
    <figure class="photo aspect-[3/2] lg:col-span-6"><img src="/assets/img/pasig-river.webp" alt="The Pasig River with the city on its banks" class="size-full object-cover" width="1600" height="1066" loading="lazy" sizes="(min-width: 1024px) 50vw, 100vw"></figure>
    <div class="lg:col-span-6 lg:self-center">
      <h2 id="where-h" class="section-title">Where you'll stay</h2>
      <address class="mt-4 text-lg not-italic text-ink-800"><?php foreach (Hotel::addressLines() as $line) { ?><span class="block"><?= e($line) ?></span><?php } ?></address>
      <ul class="nearby mt-6">
        <?php foreach (Hotel::nearby() as [$place, $time, $how]) { ?><li><span><?= e($place) ?></span><span><?= e($time) ?> <?= e($how) ?></span></li><?php } ?>
      </ul>
      <p class="mt-2 text-xs text-ink-600">Times are rough, without heavy traffic.</p>
      <div class="mt-5 flex flex-wrap gap-3">
        <a class="btn btn-secondary" href="<?= e(Hotel::directionsUrl()) ?>" target="_blank" rel="noopener">Get directions<span class="sr-only"> (opens Google Maps in a new tab)</span></a>
        <a class="btn btn-ghost" href="<?= e(Hotel::telHref()) ?>">Call <?= e(Hotel::PHONE) ?></a>
      </div>
    </div>
  </div>
</section>

<!-- 4. What every room has, and the questions people ask. -->
<section class="container-page mt-20 sm:mt-28" aria-labelledby="inc-h">
  <h2 id="inc-h" class="section-title max-w-2xl">In every room</h2>
  <ul class="mt-6 grid gap-x-10 gap-y-3 text-lg text-ink-800 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach (['Free Wi-Fi', 'A hot rain shower', 'Air conditioning', 'An in-room safe', 'Breakfast with Deluxe rooms and Suites', 'Front desk open day and night'] as $x) { ?><li class="border-b border-ink-200/70 py-3"><?= e($x) ?></li><?php } ?>
  </ul>
</section>

<section class="container-page mt-20 sm:mt-28" aria-labelledby="faq-h">
  <h2 id="faq-h" class="section-title max-w-2xl">Before you book</h2>
  <div class="mt-8 grid gap-6 sm:mt-10 lg:grid-cols-12 lg:gap-10">
    <figure class="photo aspect-[16/9] w-full sm:aspect-[2/1] lg:sticky lg:top-8 lg:order-2 lg:col-span-5 lg:aspect-[4/5] lg:self-start"><img src="<?= e($lobby['src']) ?>" alt="<?= e($lobby['alt']) ?>" class="size-full object-cover" width="1600" height="1067" loading="lazy" sizes="(min-width: 1024px) 40vw, 100vw"></figure>
    <div class="min-w-0 space-y-3 lg:order-1 lg:col-span-7">
      <?php foreach ($faq as $k => [$q, $a]) { ?>
        <details class="group/faq card px-4 py-1 sm:px-6"<?= $k === 0 ? ' open' : '' ?>>
          <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 py-2 text-left text-base font-semibold text-ink-950 sm:gap-4 sm:text-lg [&::-webkit-details-marker]:hidden"><span class="min-w-0 text-pretty"><?= e($q) ?></span><span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-ink-100 text-ink-800 transition-transform duration-200 group-open/faq:rotate-45" aria-hidden="true"><?= icon('x', 'size-4 rotate-45') ?></span></summary>
          <p class="text-pretty max-w-prose pb-5 text-sm text-ink-600 sm:text-base"><?= e($a) ?></p>
        </details>
      <?php } ?>
    </div>
  </div>
</section>

<!-- 5. Closing call to action. -->
<section class="container-page mt-20 sm:mt-28" aria-labelledby="cta-h">
  <div class="relative isolate overflow-hidden rounded-[2rem] bg-ink-950 px-6 py-16 text-center text-white sm:px-12 sm:py-24">
    <img src="/assets/img/hero-manila-night.webp" alt="" class="absolute inset-0 -z-20 size-full object-cover" width="3008" height="784" loading="lazy">
    <div class="absolute inset-0 -z-10 bg-ink-950/70"></div>
    <h2 id="cta-h" class="text-balance mx-auto max-w-2xl font-display text-4xl font-medium tracking-tight text-white sm:text-5xl">Sleep well on your next trip to Manila.</h2>
    <p class="text-pretty mx-auto mt-4 max-w-xl text-lg text-white/90">Book direct for live prices, free cancellation up to 48 hours before you arrive, and your confirmation by email as soon as you pay.</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3"><a href="#find" class="btn btn-lg btn-primary">Find a room</a><?php if ($c->user() === null) { ?><a href="/register" class="btn btn-lg btn-outline-light">Create an account</a><?php } ?></div>
  </div>
</section>
