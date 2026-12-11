<?php /** @var Portal\Web\Ctx $c @var string $next @var string $email @var ?string $error @var ?array $context */ ?>
<div class="container-page grid gap-8 pb-4 pt-8 sm:pt-12 lg:min-h-[40rem] lg:grid-cols-2">
  <div class="mx-auto w-full max-w-md self-center">
    <h1 class="page-title">Sign in</h1>
    <?php if (!empty($context)) { include __DIR__ . '/partials/booking_context.php'; ?>
      <p class="mt-6"><a class="btn btn-secondary btn-lg w-full" href="/register?next=<?= e(rawurlencode($next)) ?>">New here? Create an account</a></p>
    <?php } else { ?>
      <p class="mt-3 text-ink-600">New here? <a class="link" href="/register<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>">Create an account</a>.</p>
    <?php } ?>
    <?= form_open($c, '/login', 'card card-pad mt-6 space-y-5') ?>
      <?php if ($error) { ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php } ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <?= field('Email', 'email', 'email', $email, 'required autocomplete="username" autofocus') ?>
      <?= password_field('Password', 'password', 'current-password', 'required') ?>
      <button class="btn btn-primary btn-lg w-full">Sign in</button>
      <p class="text-center text-sm"><a class="link" href="/forgot-password">Forgot your password?</a></p>
    </form>
    <p class="mt-6 text-center text-sm text-ink-600">Hotel staff? <a class="link" href="/staff/login">Staff sign in</a></p>
  </div>
  <?php include __DIR__ . '/partials/auth_photo.php'; ?>
</div>
