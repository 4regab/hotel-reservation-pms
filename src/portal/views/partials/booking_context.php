<?php /** @var array $context the room chosen in the middle of a booking: t, checkIn, checkOut, rooms, total, nights */ ?>
<div class="card mt-6 overflow-hidden p-2 sm:flex sm:items-stretch sm:gap-2">
  <div class="photo shrink-0 sm:w-40"><img src="<?= e(room_photos($context['t'])[0]['small']) ?>" alt="" class="aspect-[3/2] w-full object-cover sm:aspect-auto sm:h-full" width="800" height="533"></div>
  <div class="min-w-0 p-4">
    <p class="font-display text-xl font-medium text-ink-950"><?= e($context['t']['name']) ?><?= $context['rooms'] > 1 ? ' x ' . e($context['rooms']) : '' ?></p>
    <p class="mt-1 text-sm text-ink-700"><?= e(stay_range($context['checkIn'], $context['checkOut'])) ?> &middot; <?= e(nights_label($context['nights'])) ?></p>
    <?php if ($context['total'] > 0) { ?><p class="mt-1 text-sm font-semibold text-ink-950"><?= e(peso_exact((int) $context['total'])) ?> <span class="font-normal text-ink-600">VAT included</span></p><?php } ?>
    <p class="mt-2 text-sm text-ink-600">Sign in or create an account to hold this room. We keep your choice while you do.</p>
  </div>
</div>