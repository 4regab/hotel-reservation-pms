<?php /** @var Portal\Web\Ctx $c @var array $form @var ?array $res @var ?string $error @var bool $searched @var string $focus a room slug to point out */
$room = $focus; ?>
<div class="container-page pb-4 pt-8 sm:pt-12">
  <h1 class="page-title"><?= $res ? 'Rooms for <span class="whitespace-nowrap">' . e(stay_range($res['checkIn'], $res['checkOut'])) . '</span>' : 'Find a room' ?></h1>
  <div id="find" class="mt-6 scroll-mt-6"><?php $uid = 's'; include __DIR__ . '/partials/search_form.php'; ?></div>

  <?php if ($error) { ?><p class="alert alert-error mt-6" role="alert"><?= e($error) ?></p><?php } ?>

  <?php if ($res) {
      $hours = (int) ($res['options'][0]['freeCancelHours'] ?? 48);
      $win = cancel_window($res['checkIn'], $hours);
      $near = !$win['free'];
      $nights = (int) $res['nights'];
      $rooms = (int) $res['quantity'];
      $buyable = array_values(array_filter($res['options'], fn ($o) => $o['fits'] && $o['quoteId'] !== null));
      $soldOut = array_values(array_filter($res['options'], fn ($o) => $o['fits'] && $o['quoteId'] === null));
      $tooSmall = array_values(array_filter($res['options'], fn ($o) => !$o['fits']));
      usort($buyable, fn ($a, $b) => $a['nightlyMinor'] <=> $b['nightlyMinor']);
      $summary = e($nights) . ($nights === 1 ? ' night' : ' nights') . ' &middot; ' . e($res['adults']) . ($res['adults'] === 1 ? ' guest' : ' guests') . ' &middot; ' . e($rooms) . ($rooms === 1 ? ' room' : ' rooms'); ?>
    <?php if ($near) { ?><p class="alert alert-warn mt-8" role="note"><?= $nights === 1
      ? '<strong>Non-refundable.</strong> You arrive in less than ' . e($hours) . ' hours, so if you cancel we keep the full amount.'
      : '<strong>First night is non-refundable.</strong> You arrive in less than ' . e($hours) . ' hours, so if you cancel we keep the first night and refund the rest.' ?></p><?php } ?>
    <p class="mt-8 text-ink-700" id="results"><?= $summary ?>. Prices include VAT.</p>

    <?php if (!$buyable) { ?>
      <div class="empty mt-4"><span class="empty-icon"><?= icon('calendar', 'size-6') ?></span><p class="font-medium text-ink-950">No rooms are free for these dates.</p><p class="text-sm">Try other dates, or fewer guests or rooms.</p><a class="btn btn-primary" href="#find">Change dates</a></div>
    <?php } ?>

    <div class="mt-4 space-y-6" aria-labelledby="results">
      <?php foreach ($buyable as $o) { $ph = room_photos($o); $pointed = $focus !== '' && $focus === $o['slug']; ?>
        <article class="card grid gap-4 p-3 sm:p-4 lg:grid-cols-12 lg:gap-6<?= $pointed ? ' ring-2 ring-clay-500' : '' ?>">
          <a href="/rooms/<?= e($o['slug']) ?>" class="listing-photo aspect-[3/2] lg:col-span-4" tabindex="-1" aria-hidden="true"><img src="<?= e($ph[0]['small']) ?>" alt="" width="800" height="533" loading="lazy"></a>
          <div class="min-w-0 lg:col-span-5 lg:py-2">
            <?php if ($pointed) { ?><p class="mb-1 text-sm font-semibold text-clay-800">You were looking at this room</p><?php } ?>
            <h2 class="font-display text-2xl font-medium tracking-tight"><a class="hover:underline" href="/rooms/<?= e($o['slug']) ?>"><?= e($o['name']) ?></a></h2>
            <p class="mt-1 text-sm text-ink-600"><?= e(room_facts($o)) ?></p>
            <p class="text-pretty mt-3 text-ink-700"><?= e($o['tagline']) ?></p>
            <p class="mt-3 text-sm text-ink-600"><?= e(implode(' · ', array_slice($o['amenities'], 0, 4))) ?></p>
            <?php if ($o['available'] <= 3) { ?><p class="mt-3 flex items-center gap-2 text-sm font-semibold text-amber-900"><span class="size-2 rounded-full bg-amber-500" aria-hidden="true"></span>Only <?= e($o['available']) ?> left</p><?php } ?>
          </div>
          <div class="flex flex-col justify-between gap-4 rounded-2xl bg-ink-50 p-4 sm:p-5 lg:col-span-3">
            <div>
              <p class="font-display text-3xl font-medium tracking-tight text-ink-950 tabular-nums"><?= e(peso((int) $o['totalMinor'])) ?> <span class="text-base font-normal text-ink-600">total</span></p>
              <p class="mt-1 text-sm text-ink-600"><?= e(peso((int) $o['nightlyMinor'])) ?> x <?= e($nights) ?> <?= $nights === 1 ? 'night' : 'nights' ?><?= $rooms > 1 ? ' x ' . e($rooms) . ' rooms' : '' ?>, VAT included</p>
              <?php if ($near) { $ot = cancel_terms($res['checkIn'], $hours, min((int) $o['totalMinor'], (int) $o['nightlyMinor'] * $rooms), null, (int) $o['totalMinor']); ?><p class="mt-2"><span class="badge badge-red"><?= e($ot['chip']) ?></span></p>
              <?php } else { ?><p class="mt-2 text-sm font-medium text-emerald-800">Free cancellation until <?= e(manila_when($win['until'])) ?></p><?php } ?>
            </div>
            <?= form_open($c, '/book') ?>
              <input type="hidden" name="quoteId" value="<?= e($o['quoteId']) ?>"><input type="hidden" name="roomTypeId" value="<?= e($o['roomTypeId']) ?>">
              <input type="hidden" name="checkIn" value="<?= e($res['checkIn']) ?>"><input type="hidden" name="checkOut" value="<?= e($res['checkOut']) ?>">
              <input type="hidden" name="adults" value="<?= e($res['adults']) ?>"><input type="hidden" name="rooms" value="<?= e($rooms) ?>"><input type="hidden" name="totalMinor" value="<?= e($o['totalMinor']) ?>">
              <button class="btn btn-primary w-full">Reserve<span class="sr-only"> <?= e($o['name']) ?></span></button>
            </form>
          </div>
        </article>
      <?php } ?>
    </div>

    <?php if ($soldOut || $tooSmall) { ?>
      <ul class="mt-6 space-y-2 text-sm text-ink-700">
        <?php foreach ($soldOut as $o) { ?><li class="rounded-2xl bg-ink-100 px-4 py-3"><strong class="text-ink-950"><?= e($o['name']) ?></strong> is sold out for these dates. <a class="link" href="#find">Try other dates</a>.</li><?php } ?>
        <?php foreach ($tooSmall as $o) { ?><li class="rounded-2xl bg-ink-100 px-4 py-3"><strong class="text-ink-950"><?= e($o['name']) ?></strong> sleeps <?= e($o['maxGuests']) ?>, so it is too small for <?= e($res['adults']) ?> guests in <?= e($rooms) ?> <?= $rooms === 1 ? 'room' : 'rooms' ?>. Add a room or pick a bigger type.</li><?php } ?>
      </ul>
    <?php } ?>
    <p class="mt-6 text-sm text-ink-600">Prices stay valid for 15 minutes. Nothing is reserved until you press the hold button on the next step.</p>
  <?php } elseif (!$searched) { ?>
    <div class="empty mt-8"><span class="empty-icon"><?= icon('calendar', 'size-6') ?></span><p>Pick your dates to see live prices for each room type.</p></div>
  <?php } ?>
</div>
<?php if ($res) { ?>
<div class="mbar">
  <p class="min-w-0 leading-tight"><span class="block truncate font-semibold text-ink-950"><?= e(stay_range($res['checkIn'], $res['checkOut'])) ?></span><span class="block truncate text-sm text-ink-600"><?= e($res['adults']) ?> <?= $res['adults'] === 1 ? 'guest' : 'guests' ?> &middot; <?= e($rooms) ?> <?= $rooms === 1 ? 'room' : 'rooms' ?></span></p>
  <a class="btn btn-secondary" href="#find">Change dates</a>
</div>
<?php } ?>
