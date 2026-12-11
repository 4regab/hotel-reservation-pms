<?php
/** @var Portal\Web\Ctx $c @var string $title @var string $content @var array $flash @var string $description @var string $mainClass */
$role = $c->role();
$staff = $c->isStaff();
$links = [['/rooms', 'Rooms'], ['/search', 'Book a room']];
if ($role === 'guest') {
    $links = [['/rooms', 'Rooms'], ['/search', 'Book a room'], ['/account', 'My bookings']];
} elseif ($staff) {
    $links = []; // the staff menu is built from Portal\Web\StaffNav further down
}
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
// The landing page draws its header on top of the hero photo.
$onPhoto = $path === '/' && !$staff;
// My bookings is the list and a booking's own pages, not the profile or privacy pages under /account.
$isActive = fn (array $l): bool => $path === $l[0] || ($l[0] === '/account' && str_starts_with($path, '/account/bookings/'))
    || ($l[0] !== '/' && $l[0] !== '/staff' && $l[0] !== '/account' && str_starts_with($path, $l[0] . '/'));
$navLink = fn (array $l, string $cls = 'nav-link'): string => '<a href="' . e($l[0]) . '" class="' . $cls . '"' . ($isActive($l) ? ' aria-current="page"' : '') . '>' . e($l[1]) . '</a>';
$firstName = e(explode(' ', (string) ($c->account()['full_name'] ?? 'Account'))[0]);
$profile = $staff ? '/staff/account' : '/account/profile';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light">
<title><?= e($title !== '' ? $title . ' | MA Hotel' : 'MA Hotel | Boutique hotel in Metro Manila') ?></title>
<meta name="description" content="<?= e($description !== '' ? $description : 'MA Hotel is a boutique hotel in Metro Manila with quiet Standard rooms, Deluxe rooms and Suites, rain showers and a front desk open day and night. Free cancellation up to 48 hours before you arrive.') ?>">
<meta name="theme-color" content="#1f2b4d">
<meta property="og:title" content="MA Hotel">
<meta property="og:description" content="A boutique hotel in Metro Manila with quiet rooms, rain showers and a front desk open day and night.">
<meta property="og:type" content="website">
<link rel="icon" href="/assets/brand/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/assets/brand/favicon-32.png" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="/assets/brand/apple-touch-icon-180.png">
<link rel="preload" href="/assets/fonts/inter-latin-var.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/app.css">
<script src="/assets/app.js" defer></script>
</head>
<body class="flex min-h-screen flex-col<?= $staff ? ' staff' : '' ?>">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-full focus:bg-white focus:px-4 focus:py-2 focus:text-ink-950 focus:shadow-float">Skip to content</a>

<?php if ($staff) {
    // The staff menu comes from one list (StaffNav). Icons are in staff_icon(): one glyph per page, nothing else uses them.
    $roleName = ['reception' => 'Reception', 'housekeeping' => 'Housekeeping', 'maintenance' => 'Maintenance', 'cashier' => 'Cashier', 'manager' => 'Manager', 'it' => 'IT and privacy', 'steward' => 'Data steward'][$role] ?? ucfirst($role);
    $navGroups = Portal\Web\StaffNav::forRole($role);
    $navCurrent = Portal\Web\StaffNav::current($role, $path);
    $navCount = array_sum(array_map(fn ($g) => count($g['links']), $navGroups));
    $sideLink = fn (array $l): string => '<a href="' . e($l[0]) . '" class="staff-nav-link"' . ($l[0] === $navCurrent ? ' aria-current="page"' : '') . '>' . staff_icon($l[2], 'size-[1.125rem] shrink-0') . e($l[1]) . '</a>';
    // Search for a booking: reception and the manager use the front desk list, the cashier uses the payments page.
    $search = in_array($role, ['reception', 'manager'], true) ? ['/staff/reception', 'q'] : ($role === 'cashier' ? ['/staff/finance', 'bq'] : null);
    $navHtml = function (string $id) use ($navGroups, $navCount, $sideLink): string {
        $h = '';
        foreach ($navGroups as $g) {
            $h .= '<div class="staff-nav-group">' . ($navCount >= 6 && count($navGroups) > 1 ? '<p class="staff-nav-label" id="' . $id . '-' . e(strtolower($g['group'])) . '">' . e($g['group']) . '</p>' : '') . '<div class="flex flex-col gap-0.5"' . ($navCount >= 6 && count($navGroups) > 1 ? ' role="group" aria-labelledby="' . $id . '-' . e(strtolower($g['group'])) . '"' : '') . '>';
            foreach ($g['links'] as $l) {
                $h .= $sideLink($l);
            }
            $h .= '</div></div>';
        }
        return $h;
    };
    $searchHtml = fn (string $id): string => $search === null ? '' : '<form method="get" action="' . e($search[0]) . '" role="search" class="staff-search"><label class="sr-only" for="' . $id . '">Find a booking</label>' . icon('search', 'size-4 shrink-0 text-ink-500')
        . '<input id="' . $id . '" name="' . e($search[1]) . '" type="search" placeholder="Find a booking" autocomplete="off" data-staff-search><kbd class="hidden xl:inline" aria-hidden="true">/</kbd></form>';
    $initial = e(preg_split('//u', html_entity_decode($firstName), 2, PREG_SPLIT_NO_EMPTY)[0] ?? '');
?>
<header class="no-print sticky top-0 z-30 border-b border-ink-200 bg-white xl:hidden">
  <div class="flex h-14 items-center gap-3 px-4 sm:px-6">
    <a href="/staff" class="flex min-h-11 shrink-0 items-center rounded-lg" aria-label="MA Hotel staff dashboard">
      <img src="/assets/brand/ma-hotel-mark-light.svg" alt="" class="size-8" width="32" height="32">
    </a>
    <p class="min-w-0 flex-1 truncate text-sm font-semibold text-ink-950"><?= e(Portal\Web\StaffNav::labelFor($role, $path) ?: $roleName) ?></p>
    <details class="staff-sheet-host" data-menu="page">
      <summary class="btn btn-secondary" aria-label="Menu"><span class="icon-open"><?= icon('menu', 'size-5') ?></span><span class="icon-close"><?= icon('x', 'size-5') ?></span><span>Menu</span></summary>
      <div class="staff-sheet">
        <?= $searchHtml('staff-search-m') ?>
        <nav aria-label="Staff sections" class="mt-3 flex flex-col gap-4">
          <?= $navHtml('m') ?>
        </nav>
        <div class="mt-5 flex items-center gap-3 border-t border-ink-100 pt-4">
          <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-ink-900 text-sm font-semibold text-white" aria-hidden="true"><?= $initial ?></span>
          <a href="<?= e($profile) ?>" class="min-w-0 flex-1 rounded-lg py-1"><span class="block truncate text-sm font-medium text-ink-950"><?= $firstName ?></span><span class="block text-xs text-ink-600"><?= e($roleName) ?> &middot; your profile</span></a>
          <?= form_open($c, '/logout') ?><button class="btn btn-secondary">Sign out</button></form>
        </div>
      </div>
    </details>
  </div>
</header>
<div class="flex flex-1">
  <aside class="no-print fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-ink-200 bg-white xl:flex">
    <a href="/staff" class="flex h-16 shrink-0 items-center gap-3 border-b border-ink-100 px-5">
      <img src="/assets/brand/ma-hotel-logo-light.svg" alt="MA Hotel" class="h-7 w-auto" width="109" height="28">
      <span class="text-xs font-medium text-ink-600">Staff</span>
    </a>
    <div class="px-3 pt-3"><?= $searchHtml('staff-search') ?></div>
    <nav aria-label="Staff sections" class="flex flex-1 flex-col gap-4 overflow-y-auto p-3">
      <?= $navHtml('d') ?>
    </nav>
    <div class="flex items-center gap-3 border-t border-ink-100 p-4">
      <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-ink-900 text-sm font-semibold text-white" aria-hidden="true"><?= $initial ?></span>
      <a href="<?= e($profile) ?>" class="min-w-0 flex-1 rounded-lg"><span class="block truncate text-sm font-medium text-ink-950"><?= $firstName ?></span><span class="block text-xs text-ink-600"><?= e($roleName) ?></span></a>
      <?= form_open($c, '/logout') ?><button class="btn btn-ghost px-2.5" aria-label="Sign out" title="Sign out"><?= icon('logout', 'size-[1.125rem]') ?></button></form>
    </div>
  </aside>
  <div class="flex min-w-0 flex-1 flex-col xl:pl-64">
<?php } else { ?>
<?php
// Guest header. Signed-in people get a round initial that opens their menu (bookings, profile, privacy, sign out).
$initial = e(mb_strtoupper(mb_substr((string) ($c->account()['full_name'] ?? 'A'), 0, 1)));
$menuLinks = $role === 'guest'
    ? [['/account', 'My bookings'], ['/account/profile', 'Profile'], ['/account/privacy', 'Privacy']]
    : [['/staff', 'Staff dashboard'], [$profile, 'My profile']];
?>
<header class="no-print <?= $onPhoto ? 'on-photo absolute inset-x-0 top-0 z-30 text-white' : 'relative z-30' ?>">
  <div class="container-page flex items-center justify-between gap-3 py-4 <?= $onPhoto ? 'sm:py-5' : '' ?>">
    <a href="/" class="flex min-h-11 shrink-0 items-center rounded-lg">
      <img src="/assets/brand/<?= $onPhoto ? 'ma-hotel-logo-dark.svg' : 'ma-hotel-logo-light.svg' ?>" alt="MA Hotel" class="h-9 w-auto" width="140" height="36">
    </a>
    <nav aria-label="Main" class="hidden items-center gap-1 lg:flex">
      <?php foreach ($links as $l) { echo $navLink($l); } ?>
    </nav>
    <div class="hidden items-center gap-2 lg:flex">
      <?php if ($c->user() === null) { ?>
        <a href="/login" class="nav-link"<?= $path === '/login' ? ' aria-current="page"' : '' ?>>Sign in</a>
        <a href="/register" class="btn btn-sm <?= $onPhoto ? 'btn-light' : 'btn-dark' ?>">Create account</a>
      <?php } else { ?>
        <details class="relative" data-menu="account">
          <summary class="avatar<?= $onPhoto ? ' !bg-white !text-ink-950 hover:!bg-ink-50' : '' ?>" aria-label="Account menu for <?= $firstName ?>"><?= $initial ?></summary>
          <div class="menu-pop">
            <p class="truncate px-3 pb-1 pt-2 text-sm font-semibold text-ink-950"><?= e((string) ($c->account()['full_name'] ?? '')) ?></p>
            <p class="truncate px-3 pb-2 text-xs text-ink-600"><?= e((string) ($c->account()['email'] ?? '')) ?></p>
            <div class="border-t border-ink-100 pt-1">
              <?php foreach ($menuLinks as $l) { ?><a href="<?= e($l[0]) ?>"<?= $path === $l[0] ? ' aria-current="page"' : '' ?>><?= e($l[1]) ?></a><?php } ?>
              <?= form_open($c, '/logout') ?><button>Sign out</button></form>
            </div>
          </div>
        </details>
      <?php } ?>
    </div>
    <details class="relative lg:hidden" data-menu="page">
      <summary class="flex size-11 cursor-pointer list-none items-center justify-center rounded-full <?= $onPhoto ? 'bg-white/15 text-white hover:bg-white/25' : 'bg-white text-ink-900 ring-1 ring-ink-200 hover:bg-ink-50' ?>" aria-label="Menu"><span class="icon-open"><?= icon('menu', 'size-6') ?></span><span class="icon-close"><?= icon('x', 'size-6') ?></span></summary>
      <div class="menu-panel absolute right-0 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-3xl bg-white p-2 text-ink-900 shadow-float ring-1 ring-black/5">
        <nav aria-label="Mobile" class="flex flex-col gap-1">
          <?php foreach ($links as $l) { echo $navLink($l, 'nav-link block rounded-2xl px-4 py-3 text-base'); } ?>
          <div class="my-1 h-px bg-ink-100"></div>
          <?php if ($c->user() === null) { ?>
            <a href="/login" class="nav-link block rounded-2xl px-4 py-3 text-base">Sign in</a>
            <a href="/register" class="btn btn-dark m-1">Create account</a>
          <?php } else { ?>
            <?php foreach ($menuLinks as $l) { if ($l[0] !== '/account') { echo $navLink($l, 'nav-link block rounded-2xl px-4 py-3 text-base'); } } ?>
            <?= form_open($c, '/logout', 'm-1') ?><button class="btn btn-secondary w-full">Sign out</button></form>
          <?php } ?>
        </nav>
      </div>
    </details>
  </div>
</header>
<?php } ?>

<?php if ($flash) { ?>
<div id="flash" class="<?= $staff ? 'px-4 pt-4 sm:px-6 lg:px-8' : 'container-page mt-2' ?> space-y-2" role="status" aria-live="polite">
  <?php foreach ($flash as [$type, $msg]) { ?>
    <p class="alert <?= $type === 'error' ? 'alert-error' : ($type === 'info' ? 'alert-info' : ($type === 'warn' ? 'alert-warn' : 'alert-ok')) ?>"><?= e($msg) ?></p>
  <?php } ?>
</div>
<?php } ?>

<main id="main" class="flex-1 <?= e($mainClass) ?>" tabindex="-1">
<?= $content ?>
</main>

<?php if ($staff) { ?>
  </div>
</div>
<?php } else { ?>
<footer class="no-print mx-2 mb-2 mt-16 rounded-[2rem] bg-ink-950 text-ink-300 sm:mx-3 sm:mb-3 sm:mt-24">
  <div class="container-page grid gap-10 py-12 text-sm sm:grid-cols-2 sm:py-16 lg:grid-cols-12">
    <div class="sm:col-span-2 lg:col-span-4">
      <img src="/assets/brand/ma-hotel-logo-dark.svg" alt="MA Hotel" class="h-10 w-auto" width="155" height="40">
      <p class="mt-5 max-w-sm text-pretty text-base text-ink-300">A 45-room hotel in Ortigas Center, Metro Manila. Twenty Standard rooms, fifteen Deluxe rooms and ten Suites.</p>
    </div>
    <div class="lg:col-span-3">
      <p class="font-semibold text-white">Find us</p>
      <address class="mt-3 space-y-0.5 not-italic">
        <?php foreach (Portal\Hotel::addressLines() as $line) { ?><p><?= e($line) ?></p><?php } ?>
      </address>
      <ul class="mt-2">
        <li><a class="inline-flex min-h-11 items-center hover:text-white hover:underline" href="<?= e(Portal\Hotel::telHref()) ?>"><?= e(Portal\Hotel::PHONE) ?></a></li>
        <li><a class="inline-flex min-h-11 items-center hover:text-white hover:underline" href="<?= e(Portal\Hotel::mailHref()) ?>"><?= e(Portal\Hotel::EMAIL) ?></a></li>
        <li><a class="inline-flex min-h-11 items-center font-medium text-white underline decoration-clay-500 decoration-2 underline-offset-4" href="<?= e(Portal\Hotel::directionsUrl()) ?>" target="_blank" rel="noopener">Get directions<span class="sr-only"> (opens Google Maps in a new tab)</span></a></li>
      </ul>
    </div>
    <div class="lg:col-span-3">
      <p class="font-semibold text-white">Your stay</p>
      <ul class="mt-3 space-y-2">
        <li>Check-in from <?= e(Portal\Hotel::CHECK_IN) ?></li>
        <li>Check-out by <?= e(Portal\Hotel::CHECK_OUT) ?></li>
        <li>Free cancellation until 48 hours before arrival</li>
        <li>Front desk open all night</li>
      </ul>
    </div>
    <div class="lg:col-span-2">
      <p class="font-semibold text-white">Explore</p>
      <ul class="mt-2">
        <li><a class="inline-flex min-h-11 items-center hover:text-white hover:underline" href="/rooms">Rooms and suites</a></li>
        <li><a class="inline-flex min-h-11 items-center hover:text-white hover:underline" href="/search">Book a room</a></li>
        <li><a class="inline-flex min-h-11 items-center hover:text-white hover:underline" href="/privacy">How we use your data</a></li>
        <li><a class="inline-flex min-h-11 items-center hover:text-white hover:underline" href="/staff/login">Staff sign in</a></li>
      </ul>
    </div>
  </div>
  <div class="container-page flex flex-wrap justify-between gap-2 border-t border-white/10 py-6 text-xs text-ink-400">
    <p>MA Hotel, <?= e(Portal\Hotel::address()) ?></p>
    <p>We accept card, GCash and Maya.</p>
  </div>
</footer>
<?php } ?>
</body>
</html>
