<?php /** @var Portal\Web\Ctx $c @var array $feed @var array $f */ ?>
<div class="container-page max-w-6xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Audit log</h1>
  <p class="page-sub max-w-2xl">Who did what, newest first, from all four systems. Entries cannot be edited or deleted. No contact or card details are recorded here.</p>
  <form method="get" action="/staff/admin/audit" class="card card-pad mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto] lg:items-end" role="search" data-date-pair data-inclusive>
    <?= field('Action starts with', 'action', 'text', $f['action'], 'placeholder="refund. or user. or stay."') ?>
    <?= field('From', 'from', 'date', $f['from'], 'data-checkin') ?><?= field('To', 'to', 'date', $f['to'], 'data-checkout') ?>
    <button class="btn btn-primary">Filter</button>
  </form>
  <?php if ($feed['unavailable']) { ?><p class="alert alert-warn mt-4" role="alert">Could not read the audit trail of: <?= e(implode(', ', $feed['unavailable'])) ?>. Entries from the others are shown.</p><?php } ?>
  <?php if ($feed['entries']) { ?>
    <div class="table-wrap mt-4"><table class="table table-stack"><caption class="sr-only">Audit entries</caption>
      <thead><tr><th scope="col">Action</th><th scope="col">When (Manila)</th><th scope="col">Who</th><th scope="col">About</th><th scope="col">Detail</th><th scope="col">System</th></tr></thead>
      <tbody><?php foreach ($feed['entries'] as $r) { $detail = audit_detail_text(is_array($r['detail']) ? $r['detail'] : null); ?>
        <tr><td class="cell-title font-medium" title="<?= e($r['action']) ?>"><?= e(audit_action_label((string) $r['action'])) ?></td>
          <td data-label="When" class="whitespace-nowrap"><?= e(dt(substr((string) $r['at'], 0, 19))) ?></td><td data-label="Who"><?= e($r['actorLabel']) ?></td>
          <td data-label="About" class="text-xs" title="<?= e($r['targetId']) ?>"><?= e(audit_target_label((string) $r['targetType'])) ?></td>
          <td<?= $detail !== '' ? ' data-label="Detail"' : '' ?> class="max-w-xs break-words text-xs"><?= e($detail) ?></td><td data-label="System"><span class="badge badge-slate"><?= e($r['source']) ?></span></td></tr>
      <?php } ?></tbody></table></div>
  <?php } else { ?><div class="mt-4"><?= staff_empty('No entries match these filters.') ?></div><?php } ?>
</div>