<?php
declare(strict_types=1);

namespace Portal\Web;

use Lib\ApiException;
use Lib\Dates;
use Lib\Uuid;
use Portal\Accounts;

/** Public pages, sign-in, and the guest booking flow: search, details, hold, payment, confirmation. */
final class PublicSite
{
    // ---- marketing and search ----------------------------------------------------------------------------

    public static function home(Ctx $c): array
    {
        // The public landing page does not fit inside the staff layout, so signed-in staff go to their dashboard.
        if ($c->isStaff()) {
            return View::redirect('/staff');
        }
        return View::page($c, 'home', ['types' => self::publicTypes($c), 'mainClass' => ''], '');
    }

    public static function rooms(Ctx $c): array
    {
        return View::page($c, 'rooms', ['types' => self::publicTypes($c)], 'Rooms and suites', 200);
    }

    public static function room(Ctx $c, string $slug): array
    {
        foreach (self::publicTypes($c) as $t) {
            if ($t['slug'] === $slug) {
                return View::page($c, 'room', ['t' => $t], $t['name'] . ' room');
            }
        }
        return View::error($c, 404, 'Room not found', 'We could not find that room type.');
    }

    /** A room type the public may see: for sale, with a real size and a photo that exists. */
    public static function isPublicType(array $t): bool
    {
        $photo = \Portal\Hotel::gallery((string) $t['slug']) !== []
            || ((string) $t['image'] !== '' && is_file(dirname(__DIR__, 2) . '/public/assets/img/' . basename((string) $t['image'])));
        return !empty($t['active']) && (int) $t['sizeSqm'] > 0 && $photo;
    }

    /** @return list<array> public room types, cheapest first */
    public static function publicTypes(Ctx $c): array
    {
        $types = array_values(array_filter($c->svcAsPortal('booking', 'GET', '/internal/room-types')['roomTypes'], [self::class, 'isPublicType']));
        usort($types, fn ($a, $b) => $a['nightlyMinor'] <=> $b['nightlyMinor']);
        return $types;
    }

    private static function publicType(Ctx $c, string $roomTypeId): ?array
    {
        foreach (self::publicTypes($c) as $t) {
            if ($t['roomTypeId'] === $roomTypeId) {
                return $t;
            }
        }
        return null;
    }

    /** Search form and results with live prices. Dates default to the next weekend-free pair of nights. */
    public static function search(Ctx $c): array
    {
        $in = $c->q('checkIn');
        $out = $c->q('checkOut');
        $adults = max(1, min(8, (int) ($c->q('adults', '2'))));   // the guest picker offers 1 to 8, so the page never shows a number it cannot hold
        $rooms = max(1, min(5, (int) ($c->q('rooms', '1'))));
        $res = null;
        $error = null;
        $searched = $in !== '' || $out !== '';
        if ($searched) {
            if (!Dates::isDate($in) || !Dates::isDate($out) || $out <= $in) {
                $error = 'Choose a check-in date and a later check-out date.';
            } elseif ($in < today()) {
                $error = 'Check-in cannot be in the past.';
            } elseif (count(Dates::nights($in, $out)) > Dates::MAX_NIGHTS) {
                $error = 'Stays can be up to ' . Dates::MAX_NIGHTS . ' nights. For a longer stay, please ask the front desk.';
            } else {
                [$st, $data] = $c->svcRaw('booking', 'GET', '/internal/availability?' . http_build_query(['checkIn' => $in, 'checkOut' => $out, 'quantity' => $rooms, 'adults' => $adults]));
                if ($st === 200) {
                    $res = $data;
                    $res['options'] = array_values(array_filter($res['options'], [self::class, 'isPublicType']));
                    usort($res['options'], fn ($a, $b) => $a['nightlyMinor'] <=> $b['nightlyMinor']);
                } else {
                    $error = 'We could not check availability just now. Please try again.';
                }
            }
        }
        // Bad or missing dates never reach the date pickers: they get the default stay instead.
        $okIn = Dates::isDate($in) && $in >= today();
        $okOut = $okIn && Dates::isDate($out) && $out > $in;
        $form = ['checkIn' => $okIn ? $in : plus_days(today(), 1), 'checkOut' => $okOut ? $out : plus_days($okIn ? $in : today(), $okIn ? 1 : 3), 'adults' => $adults, 'rooms' => $rooms];
        return View::page($c, 'search', ['form' => $form, 'res' => $res, 'error' => $error, 'searched' => $searched, 'focus' => preg_match('/^[a-z0-9-]{1,40}$/', $c->q('room')) ? $c->q('room') : ''], 'Find a room', $error ? 422 : 200);
    }

    /** GET /availability/sold-out: the next 60 nights with no free room, as JSON, so the date picker can cross them out. Nothing private in it. */
    public static function soldOut(Ctx $c): array
    {
        try {
            $d = $c->svcAsPortal('booking', 'GET', '/internal/availability/sold-out?' . http_build_query(['from' => today(), 'days' => 60]));
        } catch (\Throwable) {
            $d = ['nights' => []];   // the calendar works without it
        }
        return [200, json_encode(['nights' => array_values($d['nights'] ?? [])]), ['Content-Type' => 'application/json', 'Cache-Control' => 'private, max-age=60']];
    }
    // ---- booking flow -------------------------------------------------------------------------------------

    /**
     * POST /book: a room was chosen on the results page. It only turns the choice into a plain address and sends the browser
     * there (post, redirect, get). That way "Back" and reload on the details page never ask to send a form again, and a guest
     * who must sign in first comes back to the same page.
     */
    public static function bookStart(Ctx $c): array
    {
        $c->checkCsrf();
        return View::redirect('/book/details?' . http_build_query([
            'quote' => $c->post('quoteId'), 'type' => $c->post('roomTypeId'), 'checkIn' => $c->post('checkIn'), 'checkOut' => $c->post('checkOut'),
            'adults' => $c->post('adults', '1'), 'rooms' => $c->post('rooms', '1'), 'total' => $c->post('totalMinor'),
        ]));
    }

    /** Old links and bookmarks to the form addresses go to the search page. */
    public static function bookBack(Ctx $c): array
    {
        return View::redirect('/search');
    }

    /** GET /book/details: "Your details". Needs a guest account; anyone else is sent to sign in first (and back here). */
    public static function bookDetails(Ctx $c): array
    {
        $u = $c->user();
        if ($u !== null && $u['role'] !== 'guest') {
            $c->flash('error', 'Staff book guests from the Walk-in page.');
            return View::redirect('/staff');
        }
        $c->require('guest');
        $in = $c->q('checkIn');
        $out = $c->q('checkOut');
        $rooms = (int) $c->q('rooms', '1');
        $stay = ['checkIn' => $in, 'checkOut' => $out, 'adults' => (string) max(1, (int) $c->q('adults', '1')), 'rooms' => (string) $rooms];
        $info = self::publicType($c, $c->q('type'));
        if ($info === null || $c->q('quote') === '' || !Dates::isDate($in) || !Dates::isDate($out) || $out <= $in || $in < today() || $rooms < 1 || $rooms > 5) {
            $c->flash('error', 'Please pick a room again.');
            return View::redirect('/search');
        }
        // Back from the payment page lands here again. If this guest already holds this exact stay, go on to pay instead of holding it twice.
        $held = self::heldFor($c, $info, $in, $out, $rooms);
        if ($held !== null) {
            return View::redirect('/book/pay/' . $held);
        }
        // A form that had a mistake comes back here (post, redirect, get) with what was typed, so Back and reload never ask to send it again.
        $kept = $c->takeStash('bookForm');
        if ($kept !== null && ($kept['quote'] ?? '') === $c->q('quote')) {
            return self::detailsPage($c, $info, $stay, $c->q('quote'), (int) $c->q('total'), (array) $kept['values'], (array) $kept['errors'], $kept['formError'], 200, (string) $kept['idem'], (bool) $kept['ack']);
        }
        return self::detailsPage($c, $info, $stay, $c->q('quote'), (int) $c->q('total'), [], [], null, 200);
    }

    /** The id of this guest's live hold for exactly this stay, if there is one. */
    private static function heldFor(Ctx $c, array $info, string $in, string $out, int $rooms): ?string
    {
        foreach ($c->svc('booking', 'GET', '/internal/reservations?status=HELD&limit=20')['reservations'] as $h) {
            if ($h['roomTypeId'] === $info['roomTypeId'] && $h['checkIn'] === $in && $h['checkOut'] === $out && $h['quantity'] === $rooms && strtotime((string) $h['holdExpiresAt']) > time()) {
                return (string) $h['reservationId'];
            }
        }
        return null;
    }

    /** The cancellation terms for a stay not yet booked. Only the price shown is used, so it is for display; the saved quote sets the real price. */
    private static function termsFor(array $info, array $stay, int $total): array
    {
        $total = $total > 0 ? $total : (int) $info['nightlyMinor'] * (int) $stay['rooms'] * \Portal\Fmt::nights($stay['checkIn'], $stay['checkOut']);
        return cancel_terms($stay['checkIn'], (int) $info['freeCancelHours'], min($total, (int) $info['nightlyMinor'] * (int) $stay['rooms']), null, $total);
    }

    /** Keep the form's answers for one page view and show the details page again at its own address. */
    private static function bounceToDetails(Ctx $c, array $stay, string $quote, string $typeId, int $total, array $kept): array
    {
        $c->stash('bookForm', $kept + ['quote' => $quote]);
        return View::redirect('/book/details?' . http_build_query([
            'quote' => $quote, 'type' => $typeId, 'checkIn' => $stay['checkIn'], 'checkOut' => $stay['checkOut'], 'adults' => $stay['adults'], 'rooms' => $stay['rooms'], 'total' => $total,
        ]));
    }

    /** @param array<string,string> $values what the guest typed @param array<string,string> $errors field => message */
    private static function detailsPage(Ctx $c, array $info, array $stay, string $quote, int $total, array $values, array $errors, ?string $formError, int $status, ?string $idem = null, bool $ack = false): array
    {
        $nights = \Portal\Fmt::nights($stay['checkIn'], $stay['checkOut']);
        if ($total <= 0) {
            $total = (int) $info['nightlyMinor'] * (int) $stay['rooms'] * $nights;   // display only; the saved quote sets the real price
        }
        return View::page($c, 'book_details', [
            't' => $info, 'stay' => $stay, 'quote' => $quote, 'nights' => $nights, 'total' => $total, 'idem' => $idem ?? Uuid::v4(), 'ack' => $ack,
            'back' => '/search?' . http_build_query($stay), 'account' => $c->account(), 'values' => $values, 'errors' => $errors, 'formError' => $formError,
            'terms' => self::termsFor($info, $stay, $total),
        ], 'Your details', $status);
    }

    /** POST /book/hold: create the 10-minute hold, then go to the payment page. A mistake in the form shows the form again with what was typed. */
    public static function bookHold(Ctx $c): array
    {
        $c->checkCsrf();
        $u = $c->require('guest');
        $name = $c->post('fullName');
        $phone = $c->post('phone');
        $adults = (int) $c->post('adults', '1');
        $stay = ['checkIn' => $c->post('checkIn'), 'checkOut' => $c->post('checkOut'), 'adults' => (string) $adults, 'rooms' => $c->post('rooms', '1')];
        $back = '/search?' . http_build_query($stay);
        $quote = $c->post('quoteId');
        $info = self::publicType($c, $c->post('roomTypeId'));
        $rooms = (int) $stay['rooms'];
        if ($info === null || $quote === '' || !Dates::isDate($stay['checkIn']) || !Dates::isDate($stay['checkOut']) || $stay['checkOut'] <= $stay['checkIn'] || $rooms < 1 || $rooms > 5) {
            $c->flash('error', 'Please pick a room again.');
            return View::redirect($back);
        }
        // An old copy of this form (second tab, double click) must not make a second hold: go to the hold we already have.
        $held = self::heldFor($c, $info, $stay['checkIn'], $stay['checkOut'], $rooms);
        if ($held !== null) {
            return View::redirect('/book/pay/' . $held);
        }
        $total = (int) $c->post('totalMinor');
        $idem = Uuid::isValid($c->post('idem')) ? $c->post('idem') : '';
        $values = ['fullName' => $name, 'phone' => $phone, 'adults' => (string) $adults, 'specialRequests' => $c->post('specialRequests')];
        $max = (int) $info['maxGuests'] * $rooms;
        $errors = [];
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['fullName'] = 'Enter your full name.';
        }
        if (!Accounts::phoneOk($phone) || strlen($phone) > 40) {
            $errors['phone'] = 'Enter a mobile number like 0917 123 4567.';
        }
        if ($adults < 1 || $adults > $max) {
            $errors['adults'] = 'Choose from 1 to ' . $max . ' guests.';
        }
        $terms = self::termsFor($info, $stay, $total);
        if (!$terms['free'] && !$c->postFlag('ackNonRefundable')) {
            $errors['ackNonRefundable'] = $terms['ack'];
        }
        $again = fn (array $errs, ?string $formError) => self::bounceToDetails($c, $stay, $quote, (string) $info['roomTypeId'], $total,
            ['idem' => $idem !== '' ? $idem : Uuid::v4(), 'values' => $values, 'errors' => $errs, 'formError' => $formError, 'ack' => $c->postFlag('ackNonRefundable')]);
        if ($errors) {
            return $again($errors, null);
        }
        if ($idem === '') {
            $c->flash('error', 'This form is out of date. Please pick the room again.');
            return View::redirect($back);
        }
        try {
            $c->accounts->updateProfile($u['accountId'], $name, $phone, (bool) ($c->account()['marketing_consent'] ?? 0), $c->req->ip());
            $a = $c->account();
            $body = [
                'quoteId' => $quote, 'roomTypeId' => $info['roomTypeId'], 'checkIn' => $stay['checkIn'], 'checkOut' => $stay['checkOut'], 'quantity' => $rooms,
                'adults' => $adults, 'specialRequests' => $values['specialRequests'] ?: null,
                'guest' => ['fullName' => $name, 'email' => $a['email'], 'phone' => $phone],
            ];
            $r = $c->svc('booking', 'POST', '/internal/reservations', $body, 'web-' . $idem);
            return View::redirect('/book/pay/' . $r['reservationId']);
        } catch (ApiException $e) {
            if ($e->status === 401) {
                throw $e;
            }
            if ($e->errorCode === 'IDEMPOTENCY_KEY_REUSED' && ($held = self::heldFor($c, $info, $stay['checkIn'], $stay['checkOut'], $rooms)) !== null) {
                return View::redirect('/book/pay/' . $held);   // this very form was already sent: the room is held
            }
            if ($e->status === 409 || in_array($e->errorCode, ['INVALID_QUOTE', 'QUOTE_MISMATCH', 'UNKNOWN_ROOM_TYPE', 'INVENTORY_CONFLICT', 'INSUFFICIENT_STOCK'], true)) {
                $c->flash('error', in_array($e->errorCode, ['INVENTORY_CONFLICT', 'INSUFFICIENT_STOCK'], true) || $e->status === 409
                    ? 'Sorry, that room was just taken for those dates. Here is what is still free.'
                    : 'That price expired. Here are fresh prices for the same dates.');
                return View::redirect($back);
            }
            return $again([], Ctx::friendly($e));
        }
    }
    public static function pay(Ctx $c, string $id): array
    {
        $c->require('guest');
        $r = $c->svc('booking', 'GET', '/internal/reservations/' . $id);
        if (in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'], true)) {
            return View::redirect('/book/confirmation/' . $id);
        }
        $left = max(0, strtotime((string) $r['holdExpiresAt']) - time());
        $live = $r['status'] === 'HELD' && $left > 0;
        return View::page($c, 'book_pay', ['r' => $r, 'secondsLeft' => $left], $live ? 'Pay to confirm' : 'Your hold ended');
    }

    /** POST /book/pay/{id}: start the hosted checkout for the saved price and send the guest there. */
    public static function startPayment(Ctx $c, string $id): array
    {
        try {
            $c->checkCsrf();
            $co = $c->svc('billing', 'POST', '/internal/reservations/' . $id . '/checkout', [], 'web-pay-' . $id . '-' . $c->post('idem', Uuid::v4()));
            $url = (string) $co['checkoutUrl'];
            if (str_starts_with($url, \Portal\Fmt::baseUrl() . '/')) {
                $url = substr($url, strlen(\Portal\Fmt::baseUrl())) . '?reservation=' . $id;   // demo checkout lives on this site
            } elseif (!str_starts_with($url, 'https://')) {
                throw new ApiException(503, 'PAYMENT_PROVIDER_UNAVAILABLE', 'The payment page could not be opened.');
            }
            return [303, '', ['Location' => $url, 'Cache-Control' => 'no-store']];
        } catch (ApiException $e) {
            if ($e->status === 401) {
                throw $e;
            }
            $c->flash('error', Ctx::friendly($e));
            return View::redirect('/book/pay/' . $id);
        }
    }

    public static function confirmation(Ctx $c, string $id): array
    {
        $c->require('guest');
        $r = $c->svc('booking', 'GET', '/internal/reservations/' . $id);
        $waiting = $r['status'] === 'HELD' && $c->q('returned') !== '';
        return View::page($c, 'book_confirmation', ['r' => $r, 'waiting' => $waiting || ($r['status'] === 'HELD' && $r['guarantee'] !== 'NONE')], $r['status'] === 'CONFIRMED' ? 'Booking confirmed' : 'Your booking');
    }

    /** GET /book/status/{id}: tiny JSON for the confirmation page poller. */
    public static function status(Ctx $c, string $id): array
    {
        $c->require('guest');
        $r = $c->svc('booking', 'GET', '/internal/reservations/' . $id);
        return [200, json_encode(['status' => $r['status']]), ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']];
    }

    /**
     * The test checkout that stands in for PayMongo's hosted page (mock mode only). It accepts only PayMongo's
     * published test cards and test e-wallet answers. Card details are passed to Billing for this one request and
     * are never stored, logged or shown again.
     */
    public static function mockCheckout(Ctx $c, string $sessionId): array
    {
        [$s, $r] = self::mockSessionFor($c, $sessionId);
        if ($s === null) {
            return self::sessionEnded($c);
        }
        if ($c->q('cancel') === '1') {
            $c->flash('info', 'You cancelled the payment. Your room is still held until the timer runs out.');
            return View::redirect('/book/pay/' . $r['reservationId']);
        }
        $method = in_array($c->q('method'), ['card', 'gcash', 'paymaya'], true) ? $c->q('method') : 'card';
        return self::mockPage($c, $s, $r, $method, 'form');
    }

    public static function mockPay(Ctx $c, string $sessionId): array
    {
        $c->checkCsrf();
        [$s, $r] = self::mockSessionFor($c, $sessionId);
        if ($s === null) {
            return self::sessionEnded($c);
        }
        $rid = (string) $r['reservationId'];
        $method = $c->post('method');
        $body = $method === 'card'
            ? ['method' => 'card', 'cardNumber' => $c->post('cardNumber'), 'cardExpiry' => $c->post('cardExpiry'), 'cardCvc' => $c->post('cardCvc'), 'cardName' => $c->post('cardName'),
               'threeDsToken' => $c->post('threeDsToken'), 'decision' => $c->post('decision')]
            : ['method' => $method, 'phone' => $c->post('phone'), 'decision' => $c->post('decision')];
        [$status, $d] = $c->svcRaw('billing', 'POST', '/internal/mock/paymongo/sessions/' . rawurlencode($sessionId) . '/attempts', $body);
        $body = null;   // drop the card details as soon as Billing has answered
        if ($status === 422 && isset($d['error']['fields'])) {
            return self::mockPage($c, $s, $r, in_array($method, ['card', 'gcash', 'paymaya'], true) ? $method : 'card', 'form', (array) $d['error']['fields'],
                ['cardName' => $c->post('cardName'), 'phone' => $c->post('phone')], 422);
        }
        if ($status === 200 && ($d['outcome'] ?? '') === '3ds') {
            return self::mockPage($c, $s, $r, 'card', '3ds', [], ['threeDsToken' => (string) $d['threeDsToken'], 'last4' => (string) $d['last4'], 'brand' => (string) $d['brand']]);
        }
        if ($status === 200 && ($d['outcome'] ?? '') === 'paid') {
            return View::redirect('/book/confirmation/' . $rid . '?returned=1');
        }
        $c->flash('error', $status === 200 ? $d['message'] . ' Your room is still held until the timer runs out.' : (string) ($d['error']['message'] ?? 'The test payment did not go through. Please try again.'));
        return View::redirect('/book/pay/' . $rid);
    }

    /**
     * The payment session is closed (paid, expired or replaced). A guest who comes back to it, for example with the Back button after
     * paying, goes on to their booking instead of a dead end. The booking is looked up as the guest, so other people's bookings stay hidden.
     */
    private static function sessionEnded(Ctx $c): array
    {
        $rid = $c->q('reservation');
        if (Uuid::isValid($rid)) {
            [$st, $r] = $c->svcRaw('booking', 'GET', '/internal/reservations/' . $rid);
            if ($st === 200) {
                return View::redirect(in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'], true) ? '/book/confirmation/' . $rid : '/book/pay/' . $rid);
            }
        }
        return View::error($c, 404, 'Payment session ended', 'This test payment session is no longer open. Go to My bookings to see where your booking stands.');
    }

    /** @return array{0:?array,1:?array} the pending session and the guest's own reservation, or nulls */
    private static function mockSessionFor(Ctx $c, string $sessionId): array
    {
        if ((getenv('PAYMONGO_MODE') ?: 'mock') !== 'mock') {
            throw new ApiException(404, 'NOT_FOUND');
        }
        $c->require('guest');
        [$status, $s] = $c->svcRaw('billing', 'GET', '/internal/mock/paymongo/sessions/' . rawurlencode($sessionId));
        if ($status !== 200) {
            return [null, null];
        }
        // Booking answers 404 when the reservation is not this guest's, so nobody can pay or see someone else's booking here.
        return [$s, $c->svc('booking', 'GET', '/internal/reservations/' . $s['reservationId'])];
    }

    private static function mockPage(Ctx $c, array $s, array $r, string $method, string $step, array $errors = [], array $keep = [], int $status = 200): array
    {
        return View::page($c, 'mock_checkout', ['s' => $s, 'r' => $r, 'method' => $method, 'step' => $step, 'errors' => $errors, 'keep' => $keep,
            'secondsLeft' => max(0, strtotime((string) $r['holdExpiresAt']) - time()), 'cards' => \Lib\TestCards::LIST], 'Test checkout', $status, 'layout_checkout');
    }

    // ---- sign in, register, reset ------------------------------------------------------------------------

    public static function login(Ctx $c): array
    {
        if ($c->user() !== null) {
            return View::redirect(self::home4($c->role()));
        }
        $next = $c->q('next');
        return View::page($c, 'login', ['next' => $next, 'email' => '', 'error' => null, 'context' => self::bookingContext($c, $next)], 'Sign in');
    }

    public static function loginPost(Ctx $c): array
    {
        $c->checkCsrf();
        $email = strtolower($c->post('email'));
        $next = $c->post('next');
        try {
            $c->auth->throttle($c->req->ip());
            // Guests only: a staff account is turned away here and uses /staff/login. Any posted code is ignored.
            [, $d] = $c->auth->attempt($email, (string) ($_POST['password'] ?? ''), '', $c->req->ip(), 'guest');
            $safe = self::safeNext($next);
            return View::redirect($safe ?? self::home4($d['role']));
        } catch (ApiException $e) {
            $status = $e->errorCode === 'RATE_LIMITED' || $e->errorCode === 'ACCOUNT_LOCKED' ? 429 : 401;
            // Guests never see the word "code": it only matters to staff.
            $msg = $e->errorCode === 'INVALID_CREDENTIALS' ? "That email and password don't match. Try again or reset your password." : $e->getMessage();
            return View::page($c, 'login', ['next' => $next, 'email' => $email, 'error' => $msg, 'context' => self::bookingContext($c, $next)], 'Sign in', $status);
        }
    }

    public static function staffLogin(Ctx $c): array
    {
        if ($c->user() !== null) {
            return View::redirect(self::home4($c->role()));
        }
        $c->auth->clearPending();   // opening the staff sign-in page again starts over
        return View::page($c, 'staff/login', ['next' => $c->q('next'), 'email' => '', 'error' => null, 'otpNeeded' => false], 'Staff sign in');
    }

    public static function staffLoginPost(Ctx $c): array
    {
        $c->checkCsrf();
        $email = strtolower($c->post('email'));
        $next = $c->post('next');
        $codeStep = $c->post('step') === 'code';   // step two: only the 6-digit code, the password was accepted a moment ago
        try {
            $c->auth->throttle($c->req->ip());
            $codeStep
                ? $c->auth->attemptPending($c->post('otp'), $c->req->ip())
                : $c->auth->attempt($email, (string) ($_POST['password'] ?? ''), $c->post('otp'), $c->req->ip(), 'staff');
            return View::redirect(self::safeNext($next) ?? '/staff');
        } catch (ApiException $e) {
            $status = $e->errorCode === 'RATE_LIMITED' || $e->errorCode === 'ACCOUNT_LOCKED' ? 429 : 401;
            $otpNeeded = $e->errorCode === 'OTP_REQUIRED' || ($codeStep && $c->auth->hasPending());
            // Asking for the code is the next step, not an error.
            $msg = $e->errorCode === 'OTP_REQUIRED' ? null : $e->getMessage();
            return View::page($c, 'staff/login', ['next' => $next, 'email' => $email, 'error' => $msg, 'otpNeeded' => $otpNeeded], 'Staff sign in', $e->errorCode === 'OTP_REQUIRED' ? 200 : $status);
        }
    }

    public static function logout(Ctx $c): array
    {
        $c->checkCsrf();
        $c->auth->logout();
        return View::redirect('/');
    }

    public static function register(Ctx $c): array
    {
        if ($c->user() !== null) {
            return View::redirect(self::home4($c->role()));
        }
        $next = $c->q('next');
        return View::page($c, 'register', ['v' => ['fullName' => '', 'email' => '', 'phone' => ''], 'error' => null, 'errors' => [], 'next' => $next, 'context' => self::bookingContext($c, $next)], 'Create your account');
    }

    public static function registerPost(Ctx $c): array
    {
        $c->checkCsrf();
        $next = $c->post('next');
        $v = ['fullName' => $c->post('fullName'), 'email' => strtolower($c->post('email')), 'phone' => $c->post('phone')];
        $page = fn (array $errors, ?string $banner, int $status) => View::page($c, 'register', ['v' => $v, 'error' => $banner, 'errors' => $errors, 'next' => $next, 'context' => self::bookingContext($c, $next)], 'Create your account', $status);
        $pw = (string) ($_POST['password'] ?? '');
        $errors = [];
        if ($v['fullName'] === '' || mb_strlen($v['fullName']) > 120) {
            $errors['fullName'] = 'Enter your full name.';
        }
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || strlen($v['email']) > 160) {
            $errors['email'] = 'Enter a valid email address, like name@example.com.';
        }
        if (!Accounts::phoneOk($v['phone']) || strlen($v['phone']) > 40) {
            $errors['phone'] = 'Enter a mobile number like 0917 123 4567.';
        }
        try {
            Accounts::checkPassword($pw, $v['email']);
        } catch (ApiException $e) {
            $errors['password'] = $e->getMessage();
        }
        if ($pw !== (string) ($_POST['password2'] ?? '')) {
            $errors['password2'] = 'The two passwords do not match.';
        }
        if (!$c->postFlag('terms')) {
            $errors['terms'] = 'Please read the privacy notice and tick the box to continue.';
        }
        if ($errors) {
            return $page($errors, null, 422);
        }
        try {
            $c->accounts->register($v + ['password' => $pw, 'marketingConsent' => $c->postFlag('marketing')], $c->req->ip());
            $c->auth->attempt($v['email'], $pw, '', $c->req->ip());
            $c->flash('ok', 'Welcome to MA Hotel. Your account is ready.');
            return View::redirect(self::safeNext($next) ?? '/account');
        } catch (ApiException $e) {
            if ($e->errorCode === 'EMAIL_TAKEN') {
                return $page(['email' => 'An account with this email already exists. Sign in or reset your password.'], null, 409);
            }
            return $page([], Ctx::friendly($e), 422);
        }
    }

    /** If sign-in or sign-up was asked for in the middle of a booking, the room the guest chose, so the page can say why they are here. */
    private static function bookingContext(Ctx $c, string $next): ?array
    {
        if (!str_starts_with($next, '/book/details?')) {
            return null;
        }
        parse_str((string) substr($next, strlen('/book/details?')), $q);
        $in = (string) ($q['checkIn'] ?? '');
        $out = (string) ($q['checkOut'] ?? '');
        if (!Dates::isDate($in) || !Dates::isDate($out) || $out <= $in) {
            return null;
        }
        $t = self::publicType($c, (string) ($q['type'] ?? ''));
        return $t === null ? null : ['t' => $t, 'checkIn' => $in, 'checkOut' => $out, 'rooms' => max(1, (int) ($q['rooms'] ?? 1)), 'total' => (int) ($q['total'] ?? 0), 'nights' => \Portal\Fmt::nights($in, $out)];
    }
    public static function forgot(Ctx $c): array
    {
        return View::page($c, 'forgot', ['sent' => false, 'error' => null], 'Reset your password');
    }

    public static function forgotPost(Ctx $c): array
    {
        $c->checkCsrf();
        try {
            $c->accounts->requestReset($c->post('email'), $c->req->ip());
        } catch (ApiException $e) {
            return View::page($c, 'forgot', ['sent' => false, 'error' => Ctx::friendly($e)], 'Reset your password', 429);
        }
        return View::page($c, 'forgot', ['sent' => true, 'error' => null], 'Check your email');
    }

    public static function reset(Ctx $c): array
    {
        $token = $c->q('token');
        $ok = preg_match('/^[a-f0-9]{64}$/', $token) === 1 && $c->accounts->resetTokenValid($token);
        return View::page($c, 'reset', ['token' => $token, 'valid' => $ok, 'error' => null, 'done' => false], 'Choose a new password', $ok ? 200 : 410);
    }

    public static function resetPost(Ctx $c): array
    {
        $c->checkCsrf();
        $token = $c->post('token');
        try {
            if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) {
                throw new ApiException(422, 'INVALID_REQUEST', 'The two passwords do not match.');
            }
            $c->accounts->completeReset($token, (string) ($_POST['password'] ?? ''), $c->req->ip());
            return View::page($c, 'reset', ['token' => '', 'valid' => true, 'error' => null, 'done' => true], 'Password changed');
        } catch (ApiException $e) {
            return View::page($c, 'reset', ['token' => $token, 'valid' => $e->status !== 410, 'error' => Ctx::friendly($e), 'done' => false], 'Choose a new password', $e->status);
        }
    }

    // ---- notice and unknown addresses ----------------------------------------------------------------------

    /** The privacy notice, readable by anyone before they sign up. */
    public static function privacyNotice(Ctx $c): array
    {
        return View::page($c, 'privacy_notice', [], 'How MA Hotel uses your data');
    }

    /** Any other address on the site: a friendly page with a way forward. The JSON API paths keep their JSON answer. */
    public static function notFound(Ctx $c, string ...$parts): array
    {
        $path = $c->req->path;
        if (str_starts_with($path, '/v1/') || str_starts_with($path, '/internal/')) {
            return [404, ['error' => ['code' => 'NOT_FOUND', 'message' => 'NOT_FOUND']], []];
        }
        try {
            $types = self::publicTypes($c);
        } catch (\Throwable) {
            $types = [];   // the page still works without the room cards
        }
        return View::page($c, 'error', ['heading' => 'Page not found', 'message' => 'That page moved or never existed. Try a search, or pick a room below.', 'status' => 404, 'types' => $types], 'Page not found', 404);
    }

    // ---- helpers ------------------------------------------------------------------------------------------

    public static function home4(string $role): string
    {
        return $role === 'guest' ? '/account' : '/staff';
    }

    /** Only same-site paths; blocks open redirects. */
    public static function safeNext(string $next): ?string
    {
        return $next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//') && !str_contains($next, "\n") && !str_contains($next, '\\') ? $next : null;
    }
}
