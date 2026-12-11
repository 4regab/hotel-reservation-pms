<?php /** @var Portal\Web\Ctx $c */ ?>
<div class="container-page max-w-3xl pb-4 pt-8 sm:pt-12">
  <h1 class="page-title">How MA Hotel uses your data</h1>
  <p class="mt-3 text-lg text-ink-700">This is the notice you agree to when you create an account. You can read it without signing in.</p>

  <section class="mt-8" aria-labelledby="p-who">
    <h2 id="p-who" class="text-xl font-semibold">Who is responsible</h2>
    <p class="mt-2 text-ink-700">MA Hotel, Metro Manila, Philippines, decides how your personal data is used. We follow the Philippine Data Privacy Act. The hotel's privacy lead answers every request.</p>
  </section>

  <section class="mt-8" aria-labelledby="p-what">
    <h2 id="p-what" class="text-xl font-semibold">What we collect, and why</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5 text-ink-700">
      <li>Your name, email address and mobile number, so we can host you, send your confirmation and reach you if your stay changes.</li>
      <li>Your booking details: dates, room, number of guests and any special requests.</li>
      <li>Your payment records, so we can issue receipts and refunds. Card numbers never reach us. You type them on the payment provider's page.</li>
    </ul>
  </section>

  <section class="mt-8" aria-labelledby="p-keep">
    <h2 id="p-keep" class="text-xl font-semibold">How long we keep it</h2>
    <p class="mt-2 text-ink-700">We keep your guest profile for 24 months after your last stay. Payment records are kept as long as finance rules require. When you ask us to delete your data, we remove your name and contacts. Payment records stay for finance, without your name.</p>
  </section>

  <section class="mt-8" aria-labelledby="p-share">
    <h2 id="p-share" class="text-xl font-semibold">Who else sees it</h2>
    <p class="mt-2 text-ink-700">Our payment provider sees what it needs to take your payment. Hotel staff see your booking details while they look after your stay. We send offers only if you tick the offers box, and you can turn that off in your profile.</p>
  </section>

  <section class="mt-8" aria-labelledby="p-rights">
    <h2 id="p-rights" class="text-xl font-semibold">Your choices</h2>
    <p class="mt-2 text-ink-700">You can ask for a copy of your data, ask us to correct it, or ask us to delete it. The privacy lead answers within 30 days. Sign in first, so we know the request is really from you.</p>
    <p class="mt-4"><a class="btn btn-primary" href="<?= $c->role() === 'guest' ? '/account/privacy' : '/login?next=/account/privacy' ?>">Make a privacy request</a></p>
  </section>
</div>
