<?php /** @var Portal\Web\Ctx $c @var array $refunds @var array $refundRes @var string $me @var array $names @var array $guarantees @var array $conflicts @var array $overrides @var array $allotments @var array $exports */
$total = count($refunds) + count($guarantees) + count($conflicts) + count($overrides) + count($allotments) + count($exports);
// One small pattern for every decision: the button asks "are you sure?" and names the person and the amount (data-confirm, no script framework).
$btn = fn (string $action, string $label, string $cls = 'btn-secondary', string $confirm = '', string $extra = '') => form_open($c, $action, 'inline', $confirm !== '' ? 'data-confirm="' . e($confirm) . '"' : '') . $extra . '<button class="btn btn-sm ' . $cls . '">' . e($label) . '</button></form>';
// A decline that needs a reason: the reason box sits under a "Decline..." line so a long list stays short.
$decline = fn (string $action, string $id, string $label = 'Decline', bool $required = true) => '<details class="w-full sm:w-auto"><summary class="btn btn-secondary btn-sm cursor-pointer">' . e($label) . '...</summary>'
    . form_open($c, $action, 'mt-2 flex items-end gap-2') . '<div><label class="label" for="n-' . e($id) . '">Reason' . ($required ? '' : ' (optional)') . '</label><input class="input" id="n-' . e($id) . '" name="note" ' . ($required ? 'required ' : '') . 'maxlength="200"></div><button class="btn btn-secondary btn-sm">' . e($label) . '</button></form></details>';
$left = fn (?string $iso) => $iso ? max(0, (int) ceil((strtotime($iso) - time()) / 60)) : null; ?>
<div class="container-page max-w-5xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Approvals</h1>
  <p class="page-sub"><?= $total === 0 ? 'Nothing is waiting for you.' : e($total) . ' ' . ($total === 1 ? 'item is' : 'items are') . ' waiting for your decision.' ?></p>
  <?php $jumps = ['a-g' => ['Pay at hotel', count($guarantees)], 'a-o' => ['Early arrivals', count($overrides)], 'a-m' => ['Room blocks', count($conflicts)], 'a-ref' => ['Refunds', count($refunds)], 'a-a' => ['Partner rooms', count($allotments)], 'a-e' => ['Exports', count($exports)]]; ?>
  <nav aria-label="Jump to a section" class="mt-4 flex flex-wrap gap-2"><?php foreach ($jumps as $anchor => [$jl, $jn]) { ?><a class="chip min-h-9 hover:bg-ink-100 <?= $jn > 0 ? 'font-semibold text-ink-950' : 'text-ink-600' ?>" href="#<?= e($anchor) ?>"><?= e($jl) ?> <span class="tabular-nums"><?= e($jn) ?></span></a><?php } ?></nav>
  <div class="flex flex-col">

  <section class="order-4 mt-8" id="a-ref" aria-labelledby="a-ref-h"><h2 id="a-ref-h" class="text-xl font-semibold">Refunds <span class="badge badge-slate"><?= count($refunds) ?></span></h2>
    <?php if ($refunds) { ?><ul class="mt-3 space-y-3"><?php foreach ($refunds as $r) { $res = $refundRes[$r['reservationId']] ?? null; $mine = $r['requestedBy'] === $me;
        $who = $r['requestedBy'] === 'system' ? 'the system' : ($names[$r['requestedBy']] ?? 'staff'); ?>
      <li class="card card-pad"><div class="flex flex-wrap items-start justify-between gap-3">
        <div><p class="text-lg font-semibold"><?= e(php_money($r['amountMinor'])) ?> <span class="text-sm font-normal text-ink-600">of <?= e(php_money($r['paymentMinor'])) ?> paid</span></p>
          <p class="text-sm text-ink-700">Reason: <?= e(staff_reason($r['reason'])) ?> &middot; asked <?= e(staff_when($r['createdAt'])) ?> by <?= e($who) ?></p>
          <?php if ($res) { ?><p class="text-sm"><a class="link" href="/staff/reservations/<?= e($res['reservationId']) ?>"><?= e($res['code']) ?></a> &middot; <?= e($res['guestName']) ?> &middot; <?= badge($res['status']) ?></p><?php } ?></div>
        <?php if ($mine) { ?><p class="text-sm text-amber-900">You asked for this refund, so someone else must decide it.</p><?php } else { ?>
        <div class="flex flex-wrap items-start gap-2"><?= $btn('/staff/approvals/refunds/' . $r['refundId'] . '/approve', 'Approve refund', 'btn-primary', 'Send ' . php_money($r['amountMinor']) . ' back' . ($res ? ' to ' . $res['guestName'] . ' (' . $res['code'] . ')' : '') . '?') ?>
          <?= $decline('/staff/approvals/refunds/' . $r['refundId'] . '/reject', (string) $r['refundId']) ?></div><?php } ?>
      </div></li><?php } ?></ul>
    <?php } else { ?><p class="mt-2 text-sm text-ink-600">No refunds waiting.</p><?php } ?></section>

  <section class="order-1 mt-8" id="a-g" aria-labelledby="a-g-h"><h2 id="a-g-h" class="text-xl font-semibold">Pay-at-hotel guarantees <span class="badge badge-slate"><?= count($guarantees) ?></span></h2>
    <?php if ($guarantees) { ?><ul class="mt-3 space-y-3"><?php foreach ($guarantees as $g) { $min = $left($g['holdExpiresAt']); ?>
      <li class="card card-pad flex flex-wrap items-center justify-between gap-3"><div><p class="font-semibold"><a class="link" href="/staff/reservations/<?= e($g['reservationId']) ?>"><?= e($g['code']) ?></a> &middot; <?= e($g['guestName']) ?></p><p class="text-sm text-ink-700"><?= e($g['roomTypeName']) ?> &middot; <?= e(d($g['checkIn'])) ?> to <?= e(d($g['checkOut'])) ?> &middot; <?= e(php_money($g['amountMinor'])) ?></p>
        <p class="text-sm <?= $min !== null && $min <= 5 ? 'font-medium text-red-800' : 'text-ink-700' ?>">Hold ends <?= e(dt($g['holdExpiresAt'])) ?><?= $min !== null ? ' (' . ($min === 0 ? 'less than a minute left' : plural($min, 'minute') . ' left') . ')' : '' ?></p></div>
        <div class="flex flex-wrap gap-2"><?= $btn('/staff/reservations/' . $g['reservationId'] . '/approve-guarantee', 'Approve pay-at-hotel', 'btn-primary', 'Approve pay at hotel for ' . $g['guestName'] . ' (' . $g['code'] . ', ' . php_money($g['amountMinor']) . ')? The booking is confirmed without a payment.', '<input type="hidden" name="back" value="/staff/approvals#a-g">') ?>
          <?= $btn('/staff/approvals/guarantees/' . $g['reservationId'] . '/decline', 'Decline', 'btn-secondary', 'Decline pay at hotel for ' . $g['guestName'] . '? The hold carries on until it ends.') ?></div></li><?php } ?></ul>
    <?php } else { ?><p class="mt-2 text-sm text-ink-600">None waiting.</p><?php } ?></section>

  <section class="order-3 mt-8" id="a-m" aria-labelledby="a-m-h"><h2 id="a-m-h" class="text-xl font-semibold">Maintenance conflicts <span class="badge badge-slate"><?= count($conflicts) ?></span></h2>
    <?php if ($conflicts) { ?><ul class="mt-3 space-y-3"><?php foreach ($conflicts as $b) { ?>
      <li class="card card-pad"><p class="font-semibold">Room <?= e($b['roomNumber']) ?> &middot; <?= e(d($b['startDate'])) ?> to <?= e(d($b['endDate'])) ?></p><p class="text-sm text-ink-700"><?= e($b['reason']) ?></p><p class="mt-1 text-sm text-amber-900">A guest is assigned to this room, or no spare room of this type is left. Move the guest or free a room, then retry. Or decline the block.</p>
        <div class="mt-3 flex flex-wrap items-start gap-2"><?= $btn('/staff/approvals/maintenance/' . $b['blockId'] . '/retry', 'Retry block', 'btn-primary', 'Block room ' . $b['roomNumber'] . ' from ' . d($b['startDate']) . ' to ' . d($b['endDate']) . '? It will not be sold for those dates.') ?>
          <?= $decline('/staff/approvals/maintenance/' . $b['blockId'] . '/reject', 'm' . $b['blockId'], 'Decline block', false) ?></div></li><?php } ?></ul>
    <?php } else { ?><p class="mt-2 text-sm text-ink-600">None waiting.</p><?php } ?></section>

  <section class="order-2 mt-8" id="a-o" aria-labelledby="a-o-h"><h2 id="a-o-h" class="text-xl font-semibold">Early arrivals <span class="badge badge-slate"><?= count($overrides) ?></span></h2>
    <?php if ($overrides) { ?><ul class="mt-3 space-y-3"><?php foreach ($overrides as $o) { $res = $refundRes[$o['reservationId']] ?? null; ?>
      <li class="card card-pad flex flex-wrap items-center justify-between gap-3"><div>
        <p class="font-semibold"><a class="link" href="/staff/reservations/<?= e($o['reservationId']) ?>"><?= e($res['code'] ?? 'Open booking') ?></a><?php if ($res) { ?> &middot; <?= e($res['guestName']) ?><?php } ?></p>
        <?php if ($res) { ?><p class="text-sm text-ink-700"><?= e($res['roomTypeName']) ?> &middot; arrives <?= e(d($res['checkIn'])) ?></p><?php } ?>
        <p class="text-sm text-ink-700">Reason: <?= e($o['reason']) ?> &middot; asked <?= e(staff_when($o['createdAt'])) ?> by <?= e($names[$o['requestedBy']] ?? 'reception') ?></p></div>
        <div class="flex gap-2"><?= $btn('/staff/approvals/overrides/' . $o['reservationId'] . '/approve', 'Approve', 'btn-primary', 'Let ' . ($res['guestName'] ?? 'this guest') . ' check in before ' . ($res ? d($res['checkIn']) : 'the arrival date') . '?') ?><?= $btn('/staff/approvals/overrides/' . $o['reservationId'] . '/reject', 'Decline', 'btn-secondary', 'Decline early arrival for ' . ($res['guestName'] ?? 'this guest') . '?') ?></div></li><?php } ?></ul>
    <?php } else { ?><p class="mt-2 text-sm text-ink-600">None waiting.</p><?php } ?></section>

  <section class="order-5 mt-8" id="a-a" aria-labelledby="a-a-h"><h2 id="a-a-h" class="text-xl font-semibold">Partner allotments <span class="badge badge-slate"><?= count($allotments) ?></span></h2>
    <?php if ($allotments) { ?><ul class="mt-3 space-y-3"><?php foreach ($allotments as $a) { $what = $a['quantity'] . ' x ' . $a['roomTypeName'] . ' for ' . $a['partnerName'] . ', ' . d($a['startDate']) . ' to ' . d($a['endDate']); ?>
      <li class="card card-pad flex flex-wrap items-center justify-between gap-3"><p><span class="font-semibold"><?= e($a['partnerName']) ?></span>: <?= e($a['quantity']) ?> x <?= e($a['roomTypeName']) ?>, <?= e(d($a['startDate'])) ?> to <?= e(d($a['endDate'])) ?></p>
        <div class="flex gap-2"><?= $btn('/staff/ota/allotments/' . $a['allotmentId'] . '/approve', 'Approve', 'btn-primary', 'Set aside ' . $what . '? These rooms leave direct sales.', '<input type="hidden" name="back" value="/staff/approvals#a-a">') ?><?= $btn('/staff/ota/allotments/' . $a['allotmentId'] . '/reject', 'Decline', 'btn-secondary', 'Decline ' . $what . '?', '<input type="hidden" name="back" value="/staff/approvals#a-a">') ?></div></li><?php } ?></ul>
    <?php } else { ?><p class="mt-2 text-sm text-ink-600">None waiting.</p><?php } ?></section>

  <section class="order-6 mt-8" id="a-e" aria-labelledby="a-e-h"><h2 id="a-e-h" class="text-xl font-semibold">Accounting exports <span class="badge badge-slate"><?= count($exports) ?></span></h2>
    <?php if ($exports) { ?><ul class="mt-3 space-y-3"><?php foreach ($exports as $x) { $mine = $x['requestedBy'] === $me; ?>
      <li class="card card-pad flex flex-wrap items-center justify-between gap-3"><p><span class="font-mono font-semibold"><?= e($x['batchRef']) ?></span> &middot; <?= e(d($x['periodFrom'])) ?> to <?= e(d($x['periodTo'])) ?> &middot; <?= e($x['rowCount']) ?> lines &middot; net <?= e(php_money($x['totalMinor'])) ?><br><span class="text-sm text-ink-700">Asked by <?= e($names[$x['requestedBy']] ?? 'finance') ?></span></p>
        <?php if ($mine) { ?><span class="text-sm text-amber-900">You requested this, so someone else must approve it.</span><?php } else { ?><div class="flex flex-wrap items-start gap-2"><?= $btn('/staff/approvals/exports/' . $x['exportId'] . '/approve', 'Approve', 'btn-primary', 'Approve export ' . $x['batchRef'] . ' (' . d($x['periodFrom']) . ' to ' . d($x['periodTo']) . ', ' . php_money($x['totalMinor']) . ')? Finance can then download it.') ?><?= $decline('/staff/approvals/exports/' . $x['exportId'] . '/reject', 'x' . $x['exportId'], 'Reject') ?></div><?php } ?></li><?php } ?></ul>
    <?php } else { ?><p class="mt-2 text-sm text-ink-600">None waiting.</p><?php } ?></section>
  </div>
</div>
