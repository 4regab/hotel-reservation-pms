<?php /** @var Portal\Web\Ctx $c @var array $guests @var string $q */ ?>
<div class="container-page max-w-5xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Guests</h1>
  <form method="get" action="/staff/guests" class="mt-4 flex flex-wrap items-end gap-3" role="search">
    <div class="min-w-0 flex-1 sm:max-w-md"><label class="label" for="q">Search guests</label><input class="input" id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Name, email or phone"></div>
    <button class="btn btn-secondary">Search</button>
  </form>
  <?php if ($guests) { $canOpen = in_array($c->role(), ['reception', 'manager'], true); $stored = count($guests); ?>
    <div class="table-wrap mt-4"><table class="table table-stack table-stack-md"><caption class="sr-only">Guest records</caption>
      <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Phone</th><th scope="col">Account</th><th scope="col" class="num">Bookings</th><th scope="col">Last check-out</th></tr></thead>
      <tbody><?php foreach ($guests as $g) { ?><tr>
        <td class="cell-title"><?php if ($canOpen) { ?><a class="link" href="/staff/reception?q=<?= e(rawurlencode($g['email'])) ?>"><?= e($g['fullName']) ?><span class="sr-only">: see bookings</span></a><?php } else { ?><?= e($g['fullName']) ?><?php } ?></td>
        <td data-label="Email" class="break-all"><?= e($g['email']) ?></td><td data-label="Phone" class="whitespace-nowrap"><?= e(staff_phone($g['phone'])) ?></td>
        <td data-label="Account"><?= $g['hasAccount'] ? '<span class="badge badge-green">Has an account</span>' : '<span class="badge badge-slate">No account</span>' ?></td>
        <td data-label="Bookings" class="num"><?= e($g['bookings']) ?></td>
        <td data-label="Last check-out"><?= $g['lastStay'] ? e(d($g['lastStay'])) : '<span class="text-ink-600">No stays yet</span>' ?></td></tr><?php } ?></tbody>
    </table></div>
    <p class="mt-2 text-sm text-ink-600"><?= $stored >= 100 ? 'Showing the first 100 guests. Search by name, email or phone to find someone else.' : e(plural($stored, 'guest')) . '.' ?><?= $canOpen ? ' Select a name to see their bookings.' : '' ?></p>
  <?php } else { ?><div class="mt-4"><?= staff_empty($q !== '' ? 'No guests match that search.' : 'No guests yet.') ?></div><?php } ?>
  <?php if ($c->role() === 'steward') { ?><p class="mt-4"><a class="btn btn-primary" href="/staff/guests/duplicates">Review possible duplicates</a></p><?php } ?>
</div>