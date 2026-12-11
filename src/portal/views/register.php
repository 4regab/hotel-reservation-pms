<?php /** @var Portal\Web\Ctx $c @var array $v @var ?string $error @var array $errors @var string $next @var ?array $context */
$err = fn (string $f): string => $errors[$f] ?? ''; ?>
<div class="container-page grid gap-8 pb-4 pt-8 sm:pt-12 lg:grid-cols-2">
  <div class="mx-auto w-full max-w-md self-center">
    <h1 class="page-title">Create your account</h1>
    <?php if (!empty($context)) { include __DIR__ . '/partials/booking_context.php'; } ?>
    <p class="mt-3 text-ink-600">Already registered? <a class="link" href="/login<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>">Sign in</a>.</p>
    <?= form_open($c, '/register', 'card card-pad mt-6 space-y-5') ?>
      <?php if ($error || $errors) { ?><p class="alert alert-error" role="alert"><?= e($error ?? 'Some details need another look. They are marked below.') ?></p><?php } ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <?= field('Full name', 'fullName', 'text', $v['fullName'], 'required maxlength="120" autocomplete="name"', '', $err('fullName')) ?>
      <?= field('Email', 'email', 'email', $v['email'], 'required maxlength="160" autocomplete="email"', '', $err('email')) ?>
      <?= field('Mobile number', 'phone', 'tel', $v['phone'], 'required maxlength="40" autocomplete="tel" inputmode="tel"', 'For example 0917 123 4567.', $err('phone')) ?>
      <div class="grid gap-5 sm:grid-cols-2">
        <?= password_field('Password', 'password', 'new-password', 'required minlength="10"', 'At least 10 characters.', $err('password')) ?>
        <?= password_field('Repeat password', 'password2', 'new-password', 'required minlength="10"', '', $err('password2')) ?>
      </div>
      <div>
        <div class="flex items-start gap-3">
          <input class="mt-0.5 size-5 shrink-0 rounded accent-clay-700" type="checkbox" id="f-terms" name="terms" value="1" required<?= $err('terms') !== '' ? ' aria-invalid="true" aria-describedby="f-terms-error"' : '' ?>>
          <label for="f-terms" class="text-sm text-ink-800">I have read <a class="link" href="/privacy" target="_blank" rel="noopener">how MA Hotel uses my data<span class="sr-only"> (opens in a new tab)</span></a> and agree to it for handling my bookings.</label>
        </div>
        <?php if ($err('terms') !== '') { ?><p class="mt-1.5 text-sm font-medium text-red-800" id="f-terms-error"><?= e($err('terms')) ?></p><?php } ?>
      </div>
      <?= checkbox_field('Send me occasional offers (optional, separate from booking emails).', 'marketing') ?>
      <button class="btn btn-primary btn-lg w-full">Create account</button>
    </form>
  </div>
  <?php include __DIR__ . '/partials/auth_photo.php'; ?>
</div>
