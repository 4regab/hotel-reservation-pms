<?php /** @var Portal\Web\Ctx $c @var array $strip @var array $lists @var ?array $primary @var string $role @var string $name */
$roleLabel = ['reception' => 'Reception', 'housekeeping' => 'Housekeeping', 'maintenance' => 'Maintenance', 'cashier' => 'Cashier and finance', 'manager' => 'Hotel manager', 'it' => 'IT and privacy lead', 'steward' => 'Data steward'][$role] ?? ucfirst($role);
$cols = [1 => 'grid-cols-1', 2 => 'grid-cols-2', 3 => 'grid-cols-3', 4 => 'grid-cols-4', 5 => 'grid-cols-5'][max(1, min(5, count($strip)))]; ?>
<div class="container-page pb-4 pt-6 sm:pt-8">
  <div class="staff-head">
    <div><h1 class="page-title">Good day, <?= e(explode(' ', $name)[0]) ?></h1>
      <p class="page-sub"><?= e($roleLabel) ?> &middot; <?= e(d(today())) ?>, Manila time</p></div>
    <?php if ($primary) { ?><a class="btn btn-primary" href="<?= e($primary[1]) ?>"><?= e($primary[0]) ?></a><?php } ?>
  </div>

  <?php if ($strip) { ?>
    <ul class="kpi-strip mt-5 <?= $cols ?>" aria-label="Today in numbers">
      <?php foreach ($strip as [$label, $value, $href, $note, $warn]) { ?>
        <li class="min-w-0"><a class="kpi-cell" href="<?= e($href) ?>"><p class="kpi-label"><?= e($label) ?></p><p class="kpi-value"><?= e($value) ?></p><p class="kpi-note<?= $warn ? ' is-warn' : '' ?>"><?= $note !== '' ? e($note) : '&nbsp;' ?></p></a></li>
      <?php } ?>
    </ul>
  <?php } else { ?><div class="mt-6"><?= staff_empty('There is nothing on your dashboard yet. Use the menu.') ?></div><?php } ?>

  <?php if ($lists) { ?>
    <div class="mt-6 grid items-start gap-4 lg:grid-cols-2">
      <?php foreach ($lists as $i => $l) { ?>
        <section class="list-card" aria-labelledby="dl-<?= $i ?>">
          <div class="list-head"><h2 id="dl-<?= $i ?>"><?= e($l['title']) ?><?php if ($l['count'] !== null) { ?> <span class="badge badge-slate ml-1"><?= e($l['count']) ?></span><?php } ?></h2><a href="<?= e($l['href']) ?>"><?= e($l['linkText']) ?><span class="sr-only"> for <?= e(strtolower($l['title'])) ?></span></a></div>
          <?php if ($l['failed']) { ?>
            <p class="list-empty">This list could not be loaded right now. Try again in a moment.</p>
          <?php } elseif (!$l['rows']) { ?>
            <p class="list-empty"><?= e($l['empty']) ?></p>
          <?php } else { ?>
            <ul>
              <?php foreach ($l['rows'] as $r) { ?>
                <li class="list-row">
                  <a class="list-main" href="<?= e($r['href']) ?>"><p class="list-title"><?= e($r['title']) ?></p><p class="list-sub"><?= e($r['sub']) ?></p></a>
                  <?php if ($r['badge'] || $r['end'] !== '' || $r['action']) { ?>
                    <div class="list-end">
                      <?php if ($r['badge']) { ?><span class="badge <?= e($r['badge'][0]) ?>"><?= e($r['badge'][1]) ?></span><?php } ?>
                      <?php if ($r['end'] !== '') { ?><span class="text-sm font-semibold tabular-nums text-ink-950"><?= e($r['end']) ?></span><?php } ?>
                      <?php if ($r['action']) { ?><a class="btn btn-secondary btn-sm" href="<?= e($r['action'][1]) ?>"><?= e($r['action'][0]) ?><span class="sr-only">: <?= e($r['title']) ?></span></a><?php } ?>
                    </div>
                  <?php } ?>
                </li>
              <?php } ?>
            </ul>
            <?php if ($l['more'] > 0) { ?><p class="list-foot">Showing <?= e(count($l['rows'])) ?> of <?= e(count($l['rows']) + $l['more']) ?>. <a class="underline decoration-ink-300 underline-offset-4" href="<?= e($l['href']) ?>">See the rest</a></p><?php } ?>
          <?php } ?>
        </section>
      <?php } ?>
    </div>
  <?php } ?>
</div>
