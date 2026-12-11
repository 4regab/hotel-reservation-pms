<?php /** @var Portal\Web\Ctx $c @var array $r @var ?array $folio @var ?array $stay @var array $ready @var ?array $override @var array $cancel @var bool $noShowDue @var string $startedAt @var bool $syncing @var bool $paying @var ?array $receipt */
$role = $c->role(); $id = $r['reservationId']; $today = today();
$isFront = in_array($role, ['reception', 'manager'], true);
[$homeHref, $homeLabel] = $role === 'cashier' ? ['/staff/finance', 'Payments'] : ['/staff/reception', 'Front desk'];
$hasMoney = $receipt && ($receipt['payments'] || $receipt['refunds'] || $receipt['charges']);
// A refund's state in words staff use.
$refundWord = ['REQUESTED' => ['badge-amber', $role === 'manager' ? 'To decide on the Payments page' : 'Waiting for a manager'], 'COMPLETED' => ['badge-green', 'Sent'], 'REJECTED' => ['badge-slate', 'Declined']];
$leavingEarly = $r['status'] === 'CHECKED_IN' && $r['checkOut'] > $today;
$holdMin = $r['status'] === 'HELD' && $r['holdExpiresAt'] ? max(0, (int) ceil((strtotime($r['holdExpiresAt']) - time()) / 60)) : null; ?>
<?php $nights = Portal\Fmt::nights($r['checkIn'], $r['checkOut']);
$roomNos = $stay ? implode(', ', array_column($stay['rooms'], 'roomNumber')) : '';
$billOpening = $folio !== null && $receipt !== null && $receipt['charges'] === [];   // the folio exists before the room charge is posted
$balance = $folio && !$billOpening ? (int) $folio['balanceMinor'] : null; ?>
<div class="container-page max-w-5xl pb-4 pt-6 sm:pt-8">
  <nav aria-label="Breadcrumb" class="flex items-center gap-1 text-sm text-ink-600"><a class="inline-flex min-h-11 items-center underline decoration-ink-300 underline-offset-4 hover:text-ink-950" href="<?= e($homeHref) ?>"><?= e($homeLabel) ?></a> <span aria-hidden="true">/</span> <span class="font-mono"><?= e($r['code']) ?></span></nav>
  <header class="mt-1">
    <h1 class="page-title"><?= e($r['guestName']) ?></h1>
    <ul class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm text-ink-700">
      <li class="code"><?= e($r['code']) ?></li>
      <li><?= $paying ? '<span class="badge badge-green">Payment received</span>' : badge($r['status']) ?></li>
      <li><?= e($r['roomTypeName']) ?><?= $r['quantity'] > 1 ? ' x ' . e($r['quantity']) : '' ?><?= $roomNos !== '' ? ', <strong class="text-ink-950">room ' . e($roomNos) . '</strong>' : '' ?></li>
      <li class="tabular-nums"><?= e(d_range($r['checkIn'], $r['checkOut'])) ?> (<?= e(plural($nights, 'night')) ?>)</li>
      <?php if ($balance !== null) { ?><li><?= $balance > 0 ? '<span class="badge badge-red">' . e(php_money($balance)) . ' due</span>' : '<span class="badge badge-green">Paid in full</span>' ?></li><?php } ?>
    </ul>
  </header>
  <?php if ($syncing) { ?><p class="alert alert-info mt-3 text-sm" role="status" data-reload-after="3000"><?= $paying ? 'Payment received, confirming. This page refreshes by itself in a few seconds.' : 'Updating this booking. It will refresh by itself in a few seconds.' ?></p><?php } ?>

  <div class="mt-5 grid gap-5 lg:grid-cols-3">
    <div class="order-last space-y-5 lg:order-none lg:col-span-2">
      <section class="card card-pad" aria-labelledby="s-h">
        <h2 id="s-h" class="text-base font-semibold">Stay and guest</h2>
        <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
          <div><dt class="text-ink-600">Arrives</dt><dd class="font-medium"><?= e(d($r['checkIn'])) ?></dd></div>
          <div><dt class="text-ink-600">Leaves</dt><dd class="font-medium"><?= e(d($r['checkOut'])) ?></dd></div>
          <div><dt class="text-ink-600">Guests</dt><dd><?= e($r['adults']) ?></dd></div>
          <div><dt class="text-ink-600">Booked through</dt><dd><?= badge($r['source']) ?></dd></div>
          <?php if (isset($r['guestEmail'])) { ?><div><dt class="text-ink-600">Email</dt><dd class="break-all"><?= e($r['guestEmail']) ?></dd></div><div><dt class="text-ink-600">Phone</dt><dd><?= e(staff_phone($r['guestPhone'])) ?></dd></div><?php } ?>
          <?php if (!empty($r['specialRequests'])) { ?><div class="sm:col-span-2"><dt class="text-ink-600">Special requests</dt><dd><?= e($r['specialRequests']) ?></dd></div><?php } ?>
          <?php if ($stay) { ?><div><dt class="text-ink-600">Checked in</dt><dd><?= e(dt($stay['checkedInAt'])) ?>, showed <?= e(staff_id_doc($stay['identityDocType'])) ?></dd></div>
            <?php if ($stay['checkedOutAt']) { ?><div><dt class="text-ink-600">Checked out</dt><dd><?= e(dt($stay['checkedOutAt'])) ?></dd></div><?php } ?>
            <?php if ($stay['earlyOverride']) { ?><div class="sm:col-span-2"><dt class="text-ink-600">Early arrival approved</dt><dd><?= e($stay['earlyOverride']) ?></dd></div><?php } ?><?php } ?>
        </dl>
      </section>

      <section id="bill" class="card card-pad scroll-mt-20" aria-labelledby="m-h">
        <h2 id="m-h" class="text-base font-semibold">Money</h2>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
          <?php if ($folio && !$billOpening) { ?>
            <div><dt class="text-ink-600">Total</dt><dd class="font-semibold tabular-nums"><?= e(php_money($folio['totalMinor'])) ?></dd></div>
            <div><dt class="text-ink-600">Paid</dt><dd class="font-semibold tabular-nums"><?= e(php_money($folio['paidMinor'])) ?></dd></div>
            <div><dt class="text-ink-600">Refunded</dt><dd class="font-semibold tabular-nums"><?= e(php_money($folio['refundedMinor'])) ?></dd></div>
            <div><dt class="text-ink-600">Balance</dt><dd class="font-bold tabular-nums <?= $folio['balanceMinor'] > 0 ? 'text-red-800' : 'text-emerald-800' ?>"><?= e(php_money($folio['balanceMinor'])) ?></dd></div>
          <?php } else { ?>
            <div><dt class="text-ink-600">Booked total</dt><dd class="font-semibold tabular-nums"><?= e(php_money((int) $r['amountMinor'])) ?></dd><dd class="text-xs text-ink-600">includes 12% VAT</dd></div>
            <?php if ($billOpening) { ?><div><dt class="text-ink-600">Paid</dt><dd class="font-semibold tabular-nums"><?= e(php_money($folio['paidMinor'])) ?></dd></div><div class="col-span-2"><dd class="text-sm text-ink-600">The bill is being opened. Charges show here in a few seconds.</dd></div>
            <?php } else { ?><div><dt class="text-ink-600">Payment</dt><dd><?= $paying ? '<span class="badge badge-green">Received</span>' : badge($r['guarantee']) ?></dd></div><?php } ?>
          <?php } ?>
        </dl>
        <?php if ($hasMoney) { ?>
          <?php if ($receipt['payments']) { ?>
            <h3 class="mt-4 text-xs font-medium text-ink-600">Payments</h3>
            <ul class="mt-1 divide-y divide-ink-100 text-sm"><?php foreach ($receipt['payments'] as $p) { ?>
              <li class="flex flex-wrap items-baseline justify-between gap-x-3 py-2"><span><?= e(staff_method($p['method'], $p['provider'])) ?> <span class="text-ink-600">&middot; <?= e(dt($p['createdAt'])) ?></span></span><span class="font-medium tabular-nums"><?= e(php_money($p['amountMinor'])) ?></span></li>
            <?php } ?></ul>
          <?php } ?>
          <?php if ($receipt['charges']) { ?>
            <h3 class="mt-4 text-xs font-medium text-ink-600">Charges on the bill</h3>
            <ul class="mt-1 divide-y divide-ink-100 text-sm"><?php foreach ($receipt['charges'] as $ch) { ?>
              <li class="flex flex-wrap items-baseline justify-between gap-x-3 py-2"><span><?= e($ch['description']) ?> <span class="text-ink-600">&middot; <?= e(dt($ch['createdAt'])) ?></span></span><span class="font-medium tabular-nums"><?= e(php_money($ch['amountMinor'])) ?></span></li>
            <?php } ?></ul>
          <?php } ?>
          <?php if ($receipt['refunds']) { ?>
            <h3 class="mt-4 text-xs font-medium text-ink-600">Refunds</h3>
            <ul class="mt-1 divide-y divide-ink-100 text-sm"><?php foreach ($receipt['refunds'] as $rf) { [$rcls, $rtxt] = $refundWord[$rf['status']] ?? ['badge-slate', ucfirst(strtolower($rf['status']))]; ?>
              <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-2"><span><span class="badge <?= e($rcls) ?>"><?= e($rtxt) ?></span> <span class="text-ink-600"><?= e(staff_reason($rf['reason'])) ?><?= $rf['completedAt'] ? ' &middot; ' . e(dt($rf['completedAt'])) : '' ?></span></span><span class="font-medium tabular-nums"><?= e(php_money($rf['amountMinor'])) ?></span></li>
            <?php } ?></ul>
          <?php } ?>
        <?php } ?>
        <?php if ($folio && ($folio['folioOpen'] ?? false) && in_array($role, ['cashier', 'manager'], true)) { ?>
          <?= form_open($c, '/staff/reservations/' . $id . '/charge', 'mt-4 grid gap-3 border-t border-ink-100 pt-4 sm:grid-cols-[1fr_10rem_auto] sm:items-end') ?>
            <?= field('Add a charge', 'description', 'text', '', 'required maxlength="120" placeholder="Minibar, laundry, parking"') ?>
            <?= field('Amount (PHP)', 'amount', 'text', '', 'required inputmode="decimal" placeholder="850.00"') ?>
            <button class="btn btn-secondary">Add charge</button>
          </form>
        <?php } ?>
      </section>
    </div>
    <div class="space-y-5">
      <?php if ($r['status'] === 'HELD' && $isFront && !$syncing) { ?>
        <section class="card card-pad" aria-labelledby="h-h"><h2 id="h-h" class="text-lg font-semibold">Room on hold</h2>
          <p class="mt-1 text-sm text-ink-600">Ends <?= e(dt($r['holdExpiresAt'])) ?><?= $holdMin !== null ? ' (' . ($holdMin === 0 ? 'less than a minute left' : plural($holdMin, 'minute') . ' left') . ')' : '' ?>.</p>
          <?= form_open($c, '/staff/reservations/' . $id . '/onsite-payment', 'mt-3 space-y-3', 'data-confirm="Record a payment of ' . e(php_money($r['amountMinor'])) . ' for booking ' . e($r['code']) . '?"') ?>
            <?= select_field('Payment taken at the desk', 'method', ['CASH' => 'Cash', 'CARD_TERMINAL' => 'Card terminal', 'GCASH' => 'GCash'], 'CASH') ?>
            <button class="btn btn-primary w-full">Record <?= e(php_money($r['amountMinor'])) ?> payment</button>
          </form>
          <?php if ($r['guaranteeRequested']) { ?><p class="alert alert-info mt-3 text-sm">Pay-at-hotel is waiting for the manager. The hold was extended so there is time to decide.</p>
            <?php if ($role === 'manager') { echo form_open($c, '/staff/reservations/' . $id . '/approve-guarantee', 'mt-2', 'data-confirm="Approve pay at hotel for ' . e($r['guestName']) . ' (' . e($r['code']) . ', ' . e(php_money($r['amountMinor'])) . ')? The booking is confirmed without a payment."') . '<button class="btn btn-secondary w-full">Approve pay-at-hotel</button></form>'; } ?>
          <?php } else { echo form_open($c, '/staff/reservations/' . $id . '/request-guarantee', 'mt-3') . '<button class="btn btn-secondary w-full">Ask manager: pay at hotel</button></form>'; } ?>
        </section>
      <?php } ?>

      <?php if ($r['status'] === 'CONFIRMED' && $isFront) { ?>
        <section class="card card-pad" aria-labelledby="ci-h"><h2 id="ci-h" class="text-lg font-semibold">Check in</h2>
          <?php $early = $r['checkIn'] > $today; $approved = $override && $override['status'] === 'APPROVED'; ?>
          <?php if ($early && !$approved) { ?>
            <p class="alert alert-warn mt-2 text-sm">Arrival is <?= e(d($r['checkIn'])) ?>. Check-in before that date needs the manager.</p>
            <?php if ($override && $override['status'] === 'PENDING') { ?><p class="mt-2 text-sm">Request sent: <?= e($override['reason']) ?>. Waiting for the manager.</p>
            <?php } elseif ($override && $override['status'] === 'REJECTED') { ?><p class="mt-2 text-sm font-medium text-red-800">The manager declined early arrival.</p><?php } ?>
            <?php if (!$override || $override['status'] === 'REJECTED') { echo form_open($c, '/staff/reservations/' . $id . '/request-override', 'mt-3 space-y-3') . textarea_field('Why does the guest need to arrive early?', 'reason', '', 'required maxlength="200"') . '<button class="btn btn-secondary w-full">Ask manager</button></form>'; } ?>
          <?php } ?>
          <?php if (!$early || $approved || $role === 'manager') { ?>
            <?= form_open($c, '/staff/reservations/' . $id . '/check-in', 'mt-3 space-y-3') ?>
              <input type="hidden" name="queueStartedAt" value="<?= e($startedAt) ?>">
              <?= select_field('Photo ID shown', 'identityDocType', ['PASSPORT' => 'Passport', 'DRIVERS_LICENSE' => "Driver's license", 'NATIONAL_ID' => 'National ID', 'OTHER' => 'Other government ID'], 'NATIONAL_ID') ?>
              <p class="hint">Only the type of ID is saved. Never write down the number.</p>
              <?= checkbox_field('I checked the ID and it matches the guest', 'identityVerified', false, 'required') ?>
              <fieldset class="min-w-0"><legend class="label">Room<?= $r['quantity'] > 1 ? 's (pick ' . e($r['quantity']) . ')' : '' ?></legend>
                <?php if ($ready) { ?><div class="grid grid-cols-[repeat(auto-fill,minmax(7.5rem,1fr))] gap-2"><label class="flex h-full min-h-11 min-w-0 cursor-pointer items-center gap-2 rounded-lg border border-ink-300 px-2 py-1.5 text-sm has-[:checked]:border-ink-900 has-[:checked]:bg-ink-50 <?= $r['quantity'] > 1 ? 'hidden' : '' ?>"><input type="radio" name="roomIds[]" value="" checked class="shrink-0"> <span class="min-w-0 break-words"><strong>Any</strong><span class="block text-xs leading-snug text-ink-600">System picks</span></span></label>
                  <?php foreach ($ready as $i => $rm) { ?>
                  <label class="flex h-full min-h-11 min-w-0 cursor-pointer items-center gap-2 rounded-lg border border-ink-300 px-2 py-1.5 text-sm has-[:checked]:border-ink-900 has-[:checked]:bg-ink-50"><input type="<?= $r['quantity'] > 1 ? 'checkbox' : 'radio' ?>" name="roomIds[]" value="<?= e($rm['roomId']) ?>" class="shrink-0"> <span class="min-w-0 break-words"><strong><?= e($rm['roomNumber']) ?></strong><span class="block text-xs leading-snug text-ink-600"><?= e($rm['view']) ?></span></span></label>
                <?php } ?></div><?php if ($r['quantity'] > 1) { ?><p class="hint">Leave all unticked to let the system pick.</p><?php } ?>
                <?php } else { ?><p class="alert alert-warn text-sm">No ready room of this type right now. Ask housekeeping.</p><?php } ?></fieldset>
              <?php if ($early && !$approved && $role === 'manager') { echo textarea_field('Manager reason for early check-in', 'overrideReason', '', 'required maxlength="200"'); } ?>
              <button class="btn btn-primary w-full">Check in</button>
            </form>
          <?php } ?>
        </section>
      <?php } ?>

      <?php if ($r['status'] === 'CHECKED_IN' && $isFront && !$syncing) { $due = $folio && $folio['balanceMinor'] > 0 ? (int) $folio['balanceMinor'] : 0; ?>
        <section class="card card-pad" aria-labelledby="co-h"><h2 id="co-h" class="text-lg font-semibold">Check out</h2>
          <?php if ($leavingEarly) { ?><p class="alert alert-warn mt-2 text-sm">Leaving early. Booked until <strong><?= e(d($r['checkOut'])) ?></strong> (<?= e(plural(Portal\Fmt::nights($today, $r['checkOut']), 'night')) ?> more). The booked nights are still charged. If the hotel agreed to release them, ask the manager before you check the guest out.</p><?php } ?>
          <?php if ($due > 0) { ?><p class="alert alert-warn mt-2 text-sm">Balance due: <strong><?= e(php_money($due)) ?></strong>. Take it now to finish check-out.</p><?php } ?>
          <?= form_open($c, '/staff/reservations/' . $id . '/check-out', 'mt-3 space-y-3', $leavingEarly ? 'data-confirm="' . e($r['guestName']) . ' is booked until ' . e(d($r['checkOut'])) . '. Check out today anyway?"' : '') ?>
            <?php if ($due > 0) { echo select_field('Paid by', 'method', ['CASH' => 'Cash', 'CARD_TERMINAL' => 'Card terminal', 'GCASH' => 'GCash'], 'CASH') . checkbox_field('I collected ' . php_money($due) . ' from the guest', 'settleOnSite', false, 'required'); } ?>
            <button class="btn btn-primary w-full">Check out</button>
          </form>
        </section>
      <?php } ?>

      <?php if ($isFront && !$syncing && ($cancel['allowed'] || $noShowDue)) { ?>
        <details class="card card-pad"><summary class="cursor-pointer text-sm font-semibold text-ink-950"><?= $cancel['allowed'] && $noShowDue ? 'More actions: cancel or no-show' : ($cancel['allowed'] ? 'More actions: cancel the booking' : 'More actions: mark as no-show') ?></summary>
          <?php if ($cancel['allowed']) { ?>
            <p class="mt-2 text-sm text-ink-700"><?= $r['status'] === 'HELD' ? 'No charge for a hold.' : ($cancel['free'] ? 'Free cancellation still applies.' : 'Free cancellation ended. Penalty: ' . e(php_money($cancel['penaltyMinor'])) . '.') ?></p>
            <?= form_open($c, '/staff/reservations/' . $id . '/cancel', 'mt-3 space-y-3', 'data-confirm="Cancel booking ' . e($r['code']) . '?"') ?>
              <?php if ($role === 'manager' && !$cancel['free'] && $r['status'] === 'CONFIRMED') { echo checkbox_field('Waive the penalty (manager)', 'waive'); } ?>
              <button class="btn btn-danger-quiet w-full">Cancel booking</button>
            </form>
          <?php } ?>
          <?php if ($noShowDue) { ?>
            <?= form_open($c, '/staff/reservations/' . $id . '/no-show', 'mt-3 space-y-3', 'data-confirm="Record a no-show for ' . e($r['code']) . '? The first night is kept."') ?>
              <?php if ($role === 'manager') { echo checkbox_field('Waive the first-night charge (manager)', 'waive'); } ?>
              <button class="btn btn-secondary w-full">Mark as no-show</button>
            </form>
          <?php } ?>
        </details>
      <?php } ?>
    </div>
  </div>
</div>
