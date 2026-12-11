<?php /** @var array $form expects checkIn, checkOut, adults, rooms. Set $compact = true to stack the fields (a narrow sidebar). Set $uid to change the id prefix. $room (a slug) is passed on to the results. */
$form = $form ?? ['checkIn' => plus_days(today(), 1), 'checkOut' => plus_days(today(), 3), 'adults' => 2, 'rooms' => 1];
$compact = $compact ?? false;
$uid = $uid ?? 's';
$room = $room ?? ''; ?>
<form action="/search" method="get" class="pill-bar<?= $compact ? ' is-stack' : '' ?>" data-date-pair>
  <?php if ($room !== '') { ?><input type="hidden" name="room" value="<?= e($room) ?>"><?php } ?>
  <div class="pill-seg<?= $compact ? '' : ' max-sm:col-span-1' ?>">
    <label class="label" for="<?= e($uid) ?>-in">Check-in</label>
    <input class="input" id="<?= e($uid) ?>-in" name="checkIn" type="date" required min="<?= e(today()) ?>" value="<?= e($form['checkIn']) ?>" data-checkin>
  </div>
  <div class="pill-seg<?= $compact ? '' : ' max-sm:col-span-1' ?>">
    <label class="label" for="<?= e($uid) ?>-out">Check-out</label>
    <input class="input" id="<?= e($uid) ?>-out" name="checkOut" type="date" required min="<?= e(plus_days(today(), 1)) ?>" value="<?= e($form['checkOut']) ?>" data-checkout>
  </div>
  <div class="pill-seg col-span-2 lg:col-span-1<?= $compact ? ' !col-span-1' : '' ?>" data-who="<?= e($uid) ?>-who">
    <label class="label has-[+.who-fallback]:hidden" for="<?= e($uid) ?>-who">Guests</label>
    <div class="who-fallback">
      <label class="label" for="<?= e($uid) ?>-adults" data-who-label="adults" data-note="Up to 8">Guests</label>
      <select class="input" id="<?= e($uid) ?>-adults" name="adults" data-stepper><?php for ($i = 1; $i <= 8; $i++) { echo '<option value="' . $i . '"' . ((int) $form['adults'] === $i ? ' selected' : '') . '>' . $i . ($i === 1 ? ' guest' : ' guests') . '</option>'; } ?></select>
      <label class="label mt-1" for="<?= e($uid) ?>-rooms" data-who-label="rooms" data-note="Up to 5">Rooms</label>
      <select class="input" id="<?= e($uid) ?>-rooms" name="rooms" data-stepper><?php for ($i = 1; $i <= 5; $i++) { echo '<option value="' . $i . '"' . ((int) $form['rooms'] === $i ? ' selected' : '') . '>' . $i . ($i === 1 ? ' room' : ' rooms') . '</option>'; } ?></select>
    </div>
  </div>
  <button class="pill-go<?= $compact ? ' !col-span-1' : '' ?>"><?= icon('search') ?> Search</button>
</form>
