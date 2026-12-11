<?php /** @var Portal\Web\Ctx $c @var string $next @var string $email @var ?string $error */ ?>
<div class="container-page pb-4 pt-8 sm:pt-12">
  <div class="mx-auto w-full max-w-md">
    <h1 class="page-title">Staff sign in</h1>
    <p class="mt-3 text-ink-600">For MA Hotel staff only. Booking a stay? <a class="link" href="/login">Guests sign in here</a>.</p>
    <?= form_open($c, '/staff/login', 'card card-pad mt-8 space-y-5') ?>
      <?php if ($error) { ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php } ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <?= field('Email', 'email', 'email', $email, 'required autocomplete="username" autofocus') ?>
      <?= field('Password', 'password', 'password', '', 'required autocomplete="current-password"') ?>
      <?= field('6-digit code', 'otp', 'text', '', 'required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"', 'From your authenticator app.') ?>
      <button class="btn btn-primary btn-lg w-full">Sign in</button>
      <p class="text-center text-sm"><a class="link" href="/forgot-password">Forgot your password?</a></p>
    </form>
  </div>
</div>
