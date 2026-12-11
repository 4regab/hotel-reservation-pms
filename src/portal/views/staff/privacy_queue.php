<?php /** @var Portal\Web\Ctx $c @var array $rows @var string $status */
$typeLabel = privacy_types(); ?>
<div class="container-page max-w-5xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Privacy requests</h1>
  <nav aria-label="Filter" class="tabs mt-4"><?php foreach ([''  => 'Open', 'COMPLETED' => 'Completed', 'REJECTED' => 'Declined'] as $k => $l) { ?><a class="tab" href="/staff/admin/privacy<?= $k !== '' ? '?status=' . e($k) : '' ?>"<?= $status === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php } ?></nav>
  <?php if ($rows) { ?>
    <div class="table-wrap mt-4"><table class="table table-stack table-stack-md"><caption class="sr-only">Requests</caption>
      <thead><tr><th scope="col">Request</th><th scope="col">Status</th><th scope="col">Filed</th><th scope="col">Answer due</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
      <tbody><?php foreach ($rows as $r) { $late = $r['overdue'] && in_array($r['status'], ['OPEN', 'IN_REVIEW'], true); ?><tr>
        <td class="cell-title"><?= e($typeLabel[$r['type']] ?? $r['type']) ?>: <?= e($r['full_name']) ?><p class="break-all text-xs font-normal text-ink-600"><?= e($r['email']) ?></p></td>
        <td data-label="Status"><?= privacy_badge($r['status']) ?></td><td data-label="Filed" class="whitespace-nowrap"><?= e(dt($r['created_at'])) ?></td>
        <td data-label="Answer due" class="whitespace-nowrap <?= $late ? 'font-semibold text-red-800' : '' ?>"><?= e(dt($r['due_at'])) ?><?= $late ? ' (overdue)' : '' ?></td>
        <td class="cell-action"><a class="btn btn-secondary btn-sm" href="/staff/admin/privacy/<?= e($r['request_id']) ?>">Review<span class="sr-only"> request from <?= e($r['full_name']) ?></span></a></td></tr><?php } ?></tbody></table></div>
  <?php } else { ?><div class="mt-4"><?= staff_empty('No requests here.') ?></div><?php } ?>
</div>