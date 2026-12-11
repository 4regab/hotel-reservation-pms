<?php /** @var Portal\Web\Ctx $c @var array $accounts @var string $role @var string $q @var string $me */
$roles = ['reception' => 'Reception', 'housekeeping' => 'Housekeeping', 'maintenance' => 'Maintenance', 'cashier' => 'Cashier / finance', 'manager' => 'Manager', 'it' => 'IT / privacy lead', 'steward' => 'Data steward']; ?>
<div class="container-page max-w-6xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">Users</h1>
  <p class="page-sub max-w-2xl">Every change here is written to the audit log. Role changes and disabling sign the person out everywhere.</p>

  <details class="card mt-6 px-4 py-1 sm:px-5 [&[open]]:py-4" <?= $accounts ? '' : 'open' ?>>
    <summary class="flex min-h-11 cursor-pointer items-center text-sm font-semibold">Create a staff account</summary>
    <?= form_open($c, '/staff/admin/users', 'mt-4 grid gap-4 sm:grid-cols-2') ?>
      <?= field('Full name', 'fullName', 'text', '', 'required maxlength="120"') ?>
      <?= field('Work email', 'email', 'email', '', 'required maxlength="160"') ?>
      <?= field('Phone (optional)', 'phone', 'tel', '', 'maxlength="40"') ?>
      <?= select_field('Role', 'role', $roles, 'reception') ?>
      <p class="hint sm:col-span-2">The next page shows a one-time password and the second-factor secret. Hand them over in person and never by email.</p>
      <div class="sm:col-span-2"><button class="btn btn-primary">Create account</button></div>
    </form>
  </details>

  <form method="get" action="/staff/admin/users" class="mt-6 flex flex-wrap items-end gap-3" role="search">
    <div><label class="label" for="flt-role">Show</label><select class="input" id="flt-role" name="role"><option value="staff"<?= $role === 'staff' ? ' selected' : '' ?>>All staff</option><?php foreach ($roles as $k => $l) { ?><option value="<?= e($k) ?>"<?= $role === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php } ?><option value="guest"<?= $role === 'guest' ? ' selected' : '' ?>>Guests</option><option value="all"<?= $role === 'all' ? ' selected' : '' ?>>Everyone</option></select></div>
    <div class="w-full sm:w-auto sm:min-w-64 sm:flex-1 sm:max-w-xs"><label class="label" for="f-q">Name or email</label><input class="input" id="f-q" name="q" value="<?= e($q) ?>"></div>
    <button class="btn btn-secondary">Filter</button>
  </form>

  <div class="table-wrap mt-4"><table class="table table-stack"><caption class="sr-only">Accounts</caption>
    <thead><tr><th scope="col">Person</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Last sign-in</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
      <?php foreach ($accounts as $a) { $self = $a['account_id'] === $me; $staff = $a['role'] !== 'guest'; $nm = e($a['full_name']); ?>
        <tr>
          <td class="cell-title"><?= $nm ?><?= $self ? ' <span class="font-normal text-ink-600">(you)</span>' : '' ?><p class="break-all text-xs font-normal text-ink-600"><?= e($a['email']) ?></p></td>
          <td data-label="Role"><?= e($roles[$a['role']] ?? 'Guest') ?></td>
          <td data-label="Status"><?= (int) $a['active'] ? '<span class="badge badge-green">Active</span>' : '<span class="badge badge-red">Disabled</span>' ?><?php if ($a['locked_until'] && strtotime($a['locked_until'] . ' UTC') > time()) { ?> <span class="badge badge-amber">Locked</span><?php } ?></td>
          <td data-label="Last sign-in" class="whitespace-nowrap"><?= e($a['last_login_at'] ? dt($a['last_login_at']) : 'never') ?></td>
          <td class="cell-action">
            <?php if (!$self) { ?>
            <?php // A menu that opens over the rows below, like the housekeeping More menu, instead of making its own row taller. Escape or a click outside closes it. ?>
            <details class="more text-left" data-menu="more"><summary class="btn btn-secondary btn-sm cursor-pointer">Actions<span class="sr-only"> for <?= $nm ?></span></summary>
              <div class="more-pop w-72 max-w-[calc(100vw-3rem)] gap-2 p-3 text-left">
                <?php if ($staff) { ?>
                  <?= form_open($c, '/staff/admin/users/' . $a['account_id'] . '/role', 'grid gap-1') . back_field() ?><input type="hidden" name="name" value="<?= $nm ?>"><input type="hidden" name="from" value="<?= e($a['role']) ?>"><label class="label" for="r-<?= e($a['account_id']) ?>">Role</label>
                    <div class="flex gap-2"><select class="input" id="r-<?= e($a['account_id']) ?>" name="role"><?php foreach ($roles as $k => $l) { ?><option value="<?= e($k) ?>"<?= $a['role'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php } ?></select><button class="btn btn-secondary">Change</button></div></form>
                <?php } ?>
                <?= form_open($c, '/staff/admin/users/' . $a['account_id'] . '/reset-link', '', 'data-confirm="Send a password reset link to ' . e($a['email']) . '?"') . back_field() ?><button class="btn btn-ghost w-full justify-start">Send password reset link</button></form>
                <?php if ($staff) { echo form_open($c, '/staff/admin/users/' . $a['account_id'] . '/totp', '', 'data-confirm="Make a new second-factor secret for ' . $nm . '? The old one stops working."') . '<input type="hidden" name="email" value="' . e($a['email']) . '"><button class="btn btn-ghost w-full justify-start">Reset second factor</button></form>'; } ?>
                <?= form_open($c, '/staff/admin/users/' . $a['account_id'] . '/active', '', (int) $a['active'] ? 'data-confirm="Disable ' . $nm . '? They are signed out at once."' : '') . back_field() ?><input type="hidden" name="active" value="<?= (int) $a['active'] ? '0' : '1' ?>"><button class="btn w-full justify-start <?= (int) $a['active'] ? 'btn-danger-quiet' : 'btn-secondary' ?>"><?= (int) $a['active'] ? 'Disable account' : 'Enable account' ?></button></form>
              </div></details>
            <?php } ?>
          </td>
        </tr>
      <?php } ?>
    </tbody>
  </table></div>
  <?php if (!$accounts) { ?><div class="mt-4"><?= staff_empty('No accounts match.') ?></div><?php } ?>
</div>