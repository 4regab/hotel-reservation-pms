<?php /* The photo panel beside the sign-in, register and password forms (large screens only). */ ?>
<div class="relative isolate hidden overflow-hidden rounded-[2rem] bg-ink-950 lg:block" aria-hidden="true">
  <img src="<?= e(Portal\Hotel::lobby()[0]['src']) ?>" alt="" class="absolute inset-0 -z-20 size-full object-cover" width="1600" height="1067">
  <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ink-950/90 via-ink-950/30 to-transparent"></div>
  <div class="flex h-full flex-col justify-end p-10 text-white">
    <img src="/assets/brand/ma-hotel-mark-dark.svg" alt="" class="size-12" width="48" height="48">
    <p class="mt-6 max-w-sm font-display text-3xl font-medium leading-tight tracking-tight">The front desk is open all night.</p>
    <p class="mt-3 max-w-sm text-white/75">88 Emerald Avenue, Ortigas Center. Your bookings and receipts are kept here.</p>
  </div>
</div>
