<?php /** @var array $r @var string $inlineCss set only in the downloaded file, which has no script */
$offline = !empty($inlineCss);
$ct = cancel_terms($r['checkIn'], (int) $r['freeCancelHours'], min((int) $r['amountMinor'], (int) $r['nightlyMinor'] * (int) $r['quantity']), null, (int) $r['amountMinor']); ?>
<header class="flex items-center justify-between border-b border-ink-300 pb-4">
  <div class="flex items-center gap-3"><span class="block h-10 [&>svg]:h-full [&>svg]:w-auto"><?= file_get_contents(dirname(__DIR__) . '/public/assets/brand/ma-hotel-logo-light.svg') /* inline so the downloaded file keeps its logo */ ?></span><div class="hidden border-l border-ink-200 pl-3 sm:block"><p class="sr-only">MA Hotel</p><p class="text-sm text-ink-600"><?= e(Portal\Hotel::address()) ?></p></div></div>
  <?php if (!$offline) { ?><button class="btn btn-secondary no-print" type="button" data-print><?= icon('print', 'size-5') ?> Print</button><?php } else { ?><p class="no-print text-sm text-ink-600">To print: Ctrl+P, or Share and then Print.</p><?php } ?>
</header>
<h1 class="page-title mt-8 text-3xl sm:text-4xl">Booking confirmation</h1>
<p class="mt-1 text-ink-700">Show this page or your booking code at the front desk. Please bring a valid photo ID.</p>
<?php $showCode = true; include __DIR__ . '/partials/booking_summary.php'; ?>
<section class="mt-6 grid gap-4 text-sm sm:grid-cols-2">
  <div><h2 class="font-semibold">Arrival</h2><p class="mt-1 text-ink-700">Check-in is from <?= e(Portal\Hotel::CHECK_IN) ?>. Early check-in is subject to room availability. The front desk is open all day and night: <?= e(Portal\Hotel::PHONE) ?>, <?= e(Portal\Hotel::EMAIL) ?>.</p></div>
  <div><h2 class="font-semibold">Changes and cancellation</h2><p class="mt-1 text-ink-700">Sign in to your MA Hotel account to cancel. <?= e($ct['text']) ?></p></div>
</section>
<p class="mt-8 border-t border-ink-200 pt-3 text-xs text-ink-600">Issued <?= e(dt(gmdate('Y-m-d H:i:s'))) ?> Manila time.</p>
