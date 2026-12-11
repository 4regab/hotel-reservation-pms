<?php /** @var Portal\Web\Ctx $c @var array $v @var ?string $error @var string $next */ ?>
<div class="container-page grid gap-8 pb-4 pt-8 sm:pt-12 lg:grid-cols-2">
  <div class="mx-auto w-full max-w-md self-center">
    <h1 class="page-title">Create your account</h1>
    <p class="mt-3 text-ink-600">Already registered? <a class="link" href="/login<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>">Sign in</a>.</p>
    <?= form_open($c, '/register', 'card card-pad mt-8 space-y-5') ?>
      <?php if ($error) { ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php } ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <?= field('Full name', 'fullName', 'text', $v['fullName'], 'required maxlength="120" autocomplete="name"') ?>
      <?= field('Email', 'email', 'email', $v['email'], 'required maxlength="160" autocomplete="email"') ?>
      <?= field('Mobile number', 'phone', 'tel', $v['phone'], 'required maxlength="40" autocomplete="tel"') ?>
      <div class="grid gap-5 sm:grid-cols-2">
        <div>
          <label class="label" for="f-password">Password</label>
          <div class="password-field">
            <input class="input" id="f-password" name="password" type="password" value="" required minlength="10" autocomplete="new-password" aria-describedby="f-password-hint">
            <button class="password-toggle" type="button" data-password-toggle aria-controls="f-password" aria-pressed="false" aria-label="Show password" data-show-label="Show password" data-hide-label="Hide password" hidden>
              <svg data-password-icon="masked" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
                <path d="m3 3 18 18"></path>
              </svg>
              <svg data-password-icon="revealed" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" hidden>
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
            </button>
          </div>
          <p class="hint" id="f-password-hint">At least 10 characters.</p>
        </div>
        <div>
          <label class="label" for="f-password2">Repeat password</label>
          <div class="password-field">
            <input class="input" id="f-password2" name="password2" type="password" value="" required minlength="10" autocomplete="new-password">
            <button class="password-toggle" type="button" data-password-toggle aria-controls="f-password2" aria-pressed="false" aria-label="Show repeat password" data-show-label="Show repeat password" data-hide-label="Hide repeat password" hidden>
              <svg data-password-icon="masked" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
                <path d="m3 3 18 18"></path>
              </svg>
              <svg data-password-icon="revealed" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" hidden>
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
            </button>
          </div>
        </div>
      </div>
      <?= checkbox_field('I have read how MA Hotel uses my data and agree to it for handling my bookings.', 'terms', false, 'required') ?>
      <?= checkbox_field('Send me occasional offers (optional, separate from booking emails).', 'marketing') ?>
      <button class="btn btn-primary btn-lg w-full">Create account</button>
    </form>
  </div>
  <?php include __DIR__ . '/partials/auth_photo.php'; ?>
</div>
