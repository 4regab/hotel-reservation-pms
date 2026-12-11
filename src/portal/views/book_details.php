<?php /** @var Portal\Web\Ctx $c @var array $t @var array $stay @var string $quote @var int $nights @var int $total @var string $idem @var string $back @var ?array $account @var array $values @var array $errors @var ?string $formError @var array $terms */
$maxGuests = (int) $t['maxGuests'] * (int) $stay['rooms'];
$v = $values + ['fullName' => (string) ($account['full_name'] ?? ''), 'phone' => (string) ($account['phone'] ?? ''), 'adults' => (string) min((int) $stay['adults'], $maxGuests), 'specialRequests' => ''];
$err = fn (string $f): string => $errors[$f] ?? '';
$aria = fn (string $f): string => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="f-' . e($f) . '-error"' : '';
$ph = room_photos($t)[0];
$rooms = (int) $stay['rooms']; ?>
<div class="container-page max-w-6xl pb-4 pt-8 sm:pt-12">
  <?php $step = 2; include __DIR__ . '/partials/steps.php'; ?>
  <h1 class="page-title">Your details</h1>

  <!-- A short summary above the form on phones and tablets, so the price is on screen before anyone commits. -->
  <div class="card mt-6 flex items-center gap-4 p-3 lg:hidden">
    <span class="listing-photo size-16 shrink-0 !aspect-square rounded-xl"><img src="<?= e($ph['small']) ?>" alt="" width="128" height="128"></span>
    <div class="min-w-0 text-sm">
      <p class="truncate font-semibold text-ink-950"><?= e($t['name']) ?><?= $rooms > 1 ? ' x ' . e($rooms) : '' ?></p>
      <p class="truncate text-ink-600"><?= e(stay_range($stay['checkIn'], $stay['checkOut'])) ?> &middot; <?= e(nights_label($nights)) ?></p>
      <p class="font-semibold text-ink-950"><?= e(peso_exact($total)) ?> <span class="font-normal text-ink-600">VAT included</span></p>
    </div>
  </div>

  <div class="mt-6 grid gap-6 lg:mt-8 lg:grid-cols-12 lg:gap-8">
    <div class="lg:col-span-7">
      <?= form_open($c, '/book/hold', 'card card-pad space-y-5', 'id="details-form"') ?>
        <?php if ($errors || $formError) { ?><p class="alert alert-error" role="alert"><?= e($formError ?? 'Some details need another look. They are marked below.') ?></p><?php } ?>
        <input type="hidden" name="quoteId" value="<?= e($quote) ?>"><input type="hidden" name="roomTypeId" value="<?= e($t['roomTypeId']) ?>"><input type="hidden" name="totalMinor" value="<?= e($total) ?>">
        <input type="hidden" name="checkIn" value="<?= e($stay['checkIn']) ?>"><input type="hidden" name="checkOut" value="<?= e($stay['checkOut']) ?>"><input type="hidden" name="rooms" value="<?= e($stay['rooms']) ?>"><input type="hidden" name="idem" value="<?= e($idem) ?>">
        <?= field('Full name', 'fullName', 'text', $v['fullName'], 'required maxlength="120" autocomplete="name"', '', $err('fullName')) ?>
        <div class="grid gap-5 sm:grid-cols-2">
          <?= field('Mobile number', 'phone', 'tel', $v['phone'], 'required maxlength="40" autocomplete="tel" inputmode="tel"', 'For example 0917 123 4567. We only call if something about your stay changes.', $err('phone')) ?>
          <div>
            <label class="label" for="f-adults">Guests</label>
            <input class="input" id="f-adults" name="adults" type="number" min="1" max="<?= e($maxGuests) ?>" value="<?= e($v['adults']) ?>" required<?= $aria('adults') ?>>
            <p class="hint">Up to <?= e($maxGuests) ?> for this booking.</p>
            <?php if ($err('adults') !== '') { ?><p class="mt-1.5 text-sm font-medium text-red-800" id="f-adults-error"><?= e($err('adults')) ?></p><?php } ?>
          </div>
        </div>
        <p class="rounded-xl bg-ink-50 px-4 py-3 text-sm text-ink-700">Confirmation goes to <strong class="break-words text-ink-950 [overflow-wrap:anywhere]"><?= e($account['email'] ?? '') ?></strong>.</p>
        <?= textarea_field('Special requests (optional)', 'specialRequests', $v['specialRequests'], 'maxlength="300"', 'We pass requests to the front desk. We cannot always promise them.') ?>
        <?php if (!$terms['free']) { ?>
          <div class="alert alert-warn space-y-3" role="group" aria-labelledby="nr-h">
            <p id="nr-h" class="text-base font-semibold">This booking cannot be refunded</p>
            <p><?= e($terms['text']) ?></p>
            <?= checkbox_field('I understand and want to continue.', 'ackNonRefundable', !empty($_POST['ackNonRefundable']), 'required' . ($err('ackNonRefundable') !== '' ? ' aria-invalid="true" aria-describedby="f-ackNonRefundable-error"' : '')) ?>
            <?php if ($err('ackNonRefundable') !== '') { ?><p class="text-sm font-medium text-red-800" id="f-ackNonRefundable-error"><?= e($err('ackNonRefundable')) ?></p><?php } ?>
          </div>
        <?php } else { ?>
          <p class="text-sm text-ink-700 lg:hidden"><?= e($terms['text']) ?></p>
        <?php } ?>
        <div class="alert alert-info flex gap-3"><?= icon('clock', 'size-5 shrink-0') ?><p><strong>Next:</strong> we hold this room for <strong>10 minutes</strong> while you pay. If the time runs out the room goes back on sale.</p></div>
        <div class="flex flex-wrap gap-3 pt-1"><button class="btn btn-primary btn-lg max-lg:hidden">Hold room and continue</button><a class="btn btn-secondary btn-lg" href="<?= e($back) ?>">Back to results</a></div>
      </form>
    </div>
    <aside class="hidden lg:col-span-5 lg:block" aria-labelledby="sum-h">
      <div class="card p-3 lg:sticky lg:top-6">
        <div class="listing-photo"><img src="<?= e($ph['small']) ?>" alt="<?= e($ph['alt']) ?>" width="800" height="533"></div>
        <div class="p-3 sm:p-4">
          <h2 id="sum-h" class="font-display text-2xl font-medium"><?= e($t['name']) ?><?= $rooms > 1 ? ' x ' . e($rooms) : '' ?></h2>
          <p class="mt-1 text-sm text-ink-600"><?= e(room_facts($t)) ?></p>
          <dl class="mt-4 space-y-3 text-sm">
            <div class="flex justify-between gap-2"><dt class="text-ink-600">Check-in</dt><dd class="font-medium text-ink-950"><?= e(d($stay['checkIn'])) ?></dd></div>
            <div class="flex justify-between gap-2"><dt class="text-ink-600">Check-out</dt><dd class="font-medium text-ink-950"><?= e(d($stay['checkOut'])) ?></dd></div>
          </dl>
          <dl class="mt-4 space-y-2 border-t border-ink-100 pt-4 text-sm"><?= price_rows_peso($total, $nights, $rooms) ?></dl>
          <p class="mt-3 text-xs <?= $terms['free'] ? 'text-ink-600' : 'font-semibold text-red-800' ?>"><?= e($terms['text']) ?></p>
        </div>
      </div>
    </aside>
  </div>
</div>
<div class="mbar">
  <p class="min-w-0 leading-tight"><span class="block text-lg font-semibold text-ink-950"><?= e(peso_exact($total)) ?></span><span class="block text-xs text-ink-600">total, VAT included</span></p>
  <button class="btn btn-primary" form="details-form">Hold room</button>
</div>
