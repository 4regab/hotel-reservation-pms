<?php /** @var Portal\Web\Ctx $c @var array $partners @var array $types @var array $allotments @var array $imports */ $mgr = $c->role() === 'manager'; ?>
<div class="container-page max-w-5xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Partners</h1>
  <p class="page-sub max-w-2xl">A manager sets rooms aside for each partner before the partner sells them. Importing a partner's booking file moves one reserved room to confirmed. A booking is never accepted without a reserved room.</p>

  <section class="mt-6" aria-labelledby="al-h"><div class="section-head"><h2 id="al-h">Allotments</h2></div>
    <?= form_open($c, '/staff/ota/allotments', 'card card-pad mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end', 'data-date-pair') ?>
      <?= select_field('Partner', 'partnerId', ['' => 'Choose a partner'] + array_column($partners, 'name', 'partnerId'), '', 'required') ?>
      <?= select_field('Room type', 'roomTypeId', ['' => 'Choose a room type'] + $types, '', 'required') ?>
      <?= field('From', 'startDate', 'date', plus_days(today(), 7), 'required min="' . e(today()) . '" data-checkin') ?>
      <?= field('Until', 'endDate', 'date', plus_days(today(), 14), 'required min="' . e(plus_days(today(), 1)) . '" data-checkout', 'The last night is the one before this date.') ?>
      <?= field('Rooms per night', 'quantity', 'number', '2', 'required min="1" max="45"') ?>
      <div class="sm:col-span-2 lg:col-span-5"><button class="btn btn-primary"><?= $mgr ? 'Set rooms aside' : 'Ask manager to set rooms aside' ?></button></div>
    </form>
    <?php if ($allotments) { ?><div class="table-wrap mt-4"><table class="table table-stack"><caption class="sr-only">Allotments</caption>
      <thead><tr><th scope="col">Partner</th><th scope="col">Room type</th><th scope="col">Dates</th><th scope="col">Rooms</th><th scope="col">Used</th><th scope="col">Status</th><?php if ($mgr) { ?><th scope="col"><span class="sr-only">Actions</span></th><?php } ?></tr></thead>
      <tbody><?php foreach ($allotments as $a) { $asked = (int) $a['quantity'] * Portal\Fmt::nights($a['startDate'], $a['endDate']); $live = in_array($a['status'], ['APPROVED', 'RETURNED'], true); ?>
        <tr><td class="cell-title"><?= e($a['partnerName']) ?></td><td data-label="Room type"><?= e($a['roomTypeName']) ?></td><td data-label="Dates" class="whitespace-nowrap"><?= e(d_short($a['startDate'])) ?> to <?= e(d($a['endDate'])) ?></td>
          <td data-label="Rooms"><?= e($a['quantity']) ?> per night<?php if ($live && (int) $a['reservedNights'] < $asked) { ?><p class="text-xs text-ink-600"><?= e($a['reservedNights']) ?> of <?= e($asked) ?> room-nights could be set aside</p><?php } ?></td>
          <td data-label="Used"><?= $live ? e($a['usedNights']) . ' of ' . e($a['reservedNights']) . ' room-nights' : '<span class="text-ink-600">Waiting for the manager</span>' ?></td><td data-label="Status"><?= badge($a['status']) ?></td>
          <?php if ($mgr) { ?><td class="cell-action"><?php if ($a['status'] === 'APPROVED') { echo form_open($c, '/staff/ota/allotments/' . $a['allotmentId'] . '/return', 'inline', 'data-confirm="Return the unused rooms to direct sales? The partner can no longer sell them."') . '<input type="hidden" name="back" value="/staff/ota"><button class="btn btn-secondary btn-sm">Return unused</button></form>'; } ?></td><?php } ?></tr>
      <?php } ?></tbody></table></div>
    <?php } else { ?><div class="mt-3"><?= staff_empty('No allotments yet. Use the form above to ask for rooms for a partner.') ?></div><?php } ?>
  </section>
  <section class="mt-6" aria-labelledby="imp-h"><div class="section-head"><h2 id="imp-h">Import bookings</h2></div>
    <form method="post" action="/staff/ota/import" enctype="multipart/form-data" class="card card-pad mt-3 grid gap-4 sm:grid-cols-2 sm:items-start">
      <?= csrf_field($c) ?>
      <?= select_field('Partner', 'partnerId', ['' => 'Choose a partner'] + array_column($partners, 'name', 'partnerId'), '', 'required') ?>
      <div><label class="label" for="csv">CSV file</label><input class="input pt-2" id="csv" name="csv" type="file" accept=".csv,text/csv" required><p class="hint">Up to 500 rows and 256 KB. <a class="link" href="/staff/ota/template.csv">Download the template</a>.</p></div>
      <div class="sm:col-span-2"><button class="btn btn-primary">Import</button></div>
    </form>
    <?php if ($imports) { $pn = array_column($partners, 'name', 'partnerId'); ?><div class="section-head"><h2>Recent imports</h2></div><div class="table-wrap"><table class="table table-stack"><caption class="sr-only">Recent imports</caption>
      <thead><tr><th scope="col">Partner</th><th scope="col">When</th><th scope="col">File</th><th scope="col" class="num">Imported</th><th scope="col" class="num">Rejected</th></tr></thead>
      <tbody><?php foreach ($imports as $i) { ?><tr><td class="cell-title"><?= e($pn[$i['partnerId']] ?? 'Partner') ?></td><td data-label="When" class="whitespace-nowrap"><?= e(dt($i['createdAt'])) ?></td><td data-label="File" class="break-all"><?= e($i['filename']) ?></td><td data-label="Imported" class="num"><?= e($i['rowsOk']) ?></td><td data-label="Rejected" class="num"><?= e($i['rowsRejected']) ?></td></tr><?php } ?></tbody></table></div><?php } ?>
  </section>
</div>
