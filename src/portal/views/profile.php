<?php /** @var Portal\Web\Ctx $c @var array $a @var array $errors */
$errors = $errors ?? [];
$pe = $errors['profile'] ?? [];
$we = $errors['password'] ?? []; ?>
<div class="container-page max-w-2xl pb-4 pt-8 sm:pt-10">
  <h1 class="page-title">My profile</h1>
  <?= form_open($c, '/account/profile', 'card card-pad mt-6 space-y-4') ?>
    <h2 class="text-lg font-semibold">Contact details</h2>
    <?php if ($pe) { ?><p class="alert alert-error" role="alert"><?= e($pe['form'] ?? 'Some details need another look. They are marked below.') ?></p><?php } ?>
    <?= field('Full name', 'fullName', 'text', $a['full_name'], 'required maxlength="120" autocomplete="name"', '', $pe['fullName'] ?? '') ?>
    <?= field('Mobile number', 'phone', 'tel', $a['phone'], 'required maxlength="40" autocomplete="tel" inputmode="tel"', 'For example 0917 123 4567.', $pe['phone'] ?? '') ?>
    <div><p class="label">Email</p><p class="text-ink-800"><?= e($a['email']) ?></p><p class="hint">To change your email, send a correction request from the <a class="link" href="/account/privacy">privacy page</a>.</p></div>
    <?php if ($c->role() === 'guest') { echo checkbox_field('Send me occasional offers (optional).', 'marketing', (bool) $a['marketing_consent']); } ?>
    <button class="btn btn-primary">Save profile</button>
  </form>
  <?= form_open($c, '/account/password', 'card card-pad mt-6 space-y-4') ?>
    <h2 class="text-lg font-semibold">Change password</h2>
    <?php if ($we) { ?><p class="alert alert-error" role="alert"><?= e($we['passwordForm'] ?? 'Your password was not changed. The problem is marked below.') ?></p><?php } ?>
    <?= password_field('Current password', 'current', 'current-password', 'required', '', $we['current'] ?? '') ?>
    <?= password_field('New password', 'new', 'new-password', 'required minlength="10"', 'At least 10 characters.', $we['new'] ?? '') ?>
    <?= password_field('Repeat new password', 'new2', 'new-password', 'required minlength="10"', '', $we['new2'] ?? '') ?>
    <button class="btn btn-secondary">Change password</button>
  </form>
</div>