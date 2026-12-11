<?php /** @var Portal\Web\Ctx $c @var string $heading @var string $lead @var string $action @var array $fields @var string $label @var string $cancel @var array $table @var bool $danger */ ?>
<div class="container-page max-w-2xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title"><?= e($heading) ?></h1>
  <p class="mt-3 text-ink-800"><?= e($lead) ?></p>
  <?php if (!empty($table['rows'])) { ?>
    <div class="table-wrap mt-5"><table class="table"><caption class="sr-only">The two records side by side</caption>
      <thead><tr><th scope="col"><span class="sr-only">Detail</span></th><th scope="col"><?= e($table['head'][0]) ?></th><th scope="col"><?= e($table['head'][1]) ?></th></tr></thead>
      <tbody><?php foreach ($table['rows'] as [$k, $x, $y, $same]) { ?><tr><th scope="row" class="font-medium"><?= e($k) ?></th><td class="break-all"><?= e($x) ?></td><td class="break-all"><?= e($y) ?><?= $same ? ' <span class="badge badge-green">same</span>' : '' ?></td></tr><?php } ?></tbody></table></div>
  <?php } ?>
  <?= form_open($c, $action, 'mt-6 flex flex-wrap items-center gap-3') ?>
    <?php foreach ($fields as $k => $v) { ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php } ?>
    <button class="btn <?= $danger ? 'btn-danger' : 'btn-primary' ?>"><?= e($label) ?></button>
    <a class="btn btn-secondary" href="<?= e($cancel) ?>">Cancel</a>
  </form>
</div>
