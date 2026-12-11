<?php
declare(strict_types=1);

namespace Portal\Web;

use Lib\ApiException;
use Lib\Dates;
use Portal\Accounts;

/** Guest account pages: bookings, cancellation, receipts, confirmation print/download, profile and privacy requests. */
final class GuestSite
{
    public static function account(Ctx $c): array
    {
        $c->require('guest');
        $all = $c->svc('booking', 'GET', '/internal/reservations?limit=100')['reservations'];
        $today = today();
        $upcoming = array_values(array_filter($all, fn ($r) => in_array($r['status'], ['HELD', 'CONFIRMED', 'CHECKED_IN'], true) && $r['checkOut'] >= $today && !($r['status'] === 'HELD' && strtotime($r['holdExpiresAt']) <= time())));
        usort($upcoming, fn ($a, $b) => strcmp($a['checkIn'], $b['checkIn']));
        $past = array_values(array_filter($all, fn ($r) => !in_array($r, $upcoming, true)));
        usort($past, fn ($a, $b) => strcmp($b['checkIn'], $a['checkIn']));   // newest stay first
        try {
            $types = PublicSite::publicTypes($c);
        } catch (\Throwable) {
            $types = [];   // the empty page still works without a price
        }
        return View::page($c, 'account', ['upcoming' => $upcoming, 'past' => $past, 'name' => (string) ($c->account()['full_name'] ?? ''), 'from' => $types ? (int) min(array_column($types, 'nightlyMinor')) : 0], 'My bookings');
    }

    public static function booking(Ctx $c, string $id): array
    {
        $c->require('guest');
        $r = $c->svc('booking', 'GET', '/internal/reservations/' . $id);
        $cancel = self::cancelPreview($r);
        $receipt = in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT', 'CANCELLED', 'NO_SHOW'], true) ? $c->svcAsPortal('billing', 'GET', '/internal/receipts/' . $r['reservationId']) : null;
        return View::page($c, 'booking_detail', ['r' => $r, 'cancel' => $cancel, 'receipt' => $receipt], 'Booking ' . $r['code']);
    }

    /** What cancelling now would cost, using the terms saved with the booking. */
    public static function cancelPreview(array $r): array
    {
        $free = Dates::arrivalAt($r['checkIn']) - time() >= (int) $r['freeCancelHours'] * 3600;
        $penalty = $free || $r['status'] !== 'CONFIRMED' ? 0 : min((int) $r['amountMinor'], (int) $r['nightlyMinor'] * (int) $r['quantity']);
        $paid = $r['guarantee'] === 'PAID';
        return ['allowed' => in_array($r['status'], ['HELD', 'CONFIRMED'], true), 'free' => $free, 'penaltyMinor' => $penalty, 'refundMinor' => $paid ? max(0, (int) $r['amountMinor'] - $penalty) : 0,
            'freeUntil' => gmdate('Y-m-d H:i:s', Dates::arrivalAt($r['checkIn']) - (int) $r['freeCancelHours'] * 3600)];
    }

    public static function cancel(Ctx $c, string $id): array
    {
        $c->require('guest');
        return $c->act(function () use ($c, $id): void {
            $before = $c->svc('booking', 'GET', '/internal/reservations/' . $id);
            $res = $c->svc('booking', 'POST', '/internal/reservations/' . $id . '/cancel', []);
            $c->flash('info', self::cancelMessage($before, (int) ($res['penaltyMinor'] ?? 0)));
        }, '', '/account/bookings/' . $id);
    }

    /** What happened to the money, in plain words, using the penalty Booking actually applied. */
    private static function cancelMessage(array $r, int $penalty): string
    {
        if ($r['status'] === 'HELD') {
            return 'Hold released. Nothing was charged.';
        }
        if ($r['guarantee'] !== 'PAID') {
            return $penalty > 0 ? 'Booking cancelled. The first night (' . peso($penalty) . ') is due under our cancellation terms.' : 'Booking cancelled. Nothing was charged.';
        }
        $refund = max(0, (int) $r['amountMinor'] - $penalty);
        if ($refund === 0) {
            return 'Booking cancelled. The first night (' . peso($penalty) . ') is kept, so there is no refund.';
        }
        return 'Booking cancelled. We are refunding ' . peso($refund) . ' to your original payment method. Banks usually take 5 to 10 business days.'
            . ($penalty > 0 ? ' The first night (' . peso($penalty) . ') is kept.' : '');
    }

    /** Printable page, or a self-contained HTML file when ?download=1. */
    public static function confirmationDoc(Ctx $c, string $id): array
    {
        $c->require('guest');
        $r = $c->svc('booking', 'GET', '/internal/reservations/' . $id);
        if (!in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'], true)) {
            $c->flash('error', 'Only confirmed bookings have a confirmation.');
            return View::redirect('/account/bookings/' . $id);
        }
        if ($c->q('download') === '1') {
            $css = (string) @file_get_contents(dirname(__DIR__, 2) . '/public/assets/app.css');
            $page = View::page($c, 'doc_confirmation', ['r' => $r, 'inlineCss' => $css, 'description' => ''], 'Confirmation ' . $r['code'], 200, 'layout_doc');
            return View::download($page[1], 'MA-Hotel-' . $r['code'] . '.html', 'text/html; charset=utf-8');
        }
        return View::page($c, 'doc_confirmation', ['r' => $r, 'inlineCss' => ''], 'Confirmation ' . $r['code'], 200, 'layout_doc');
    }

    /** A calendar file (.ics) for a confirmed stay: check-in at 2:00 PM, check-out at 12:00 noon, Manila time. Times are written in UTC so no time zone block is needed. */
    public static function calendar(Ctx $c, string $id): array
    {
        $c->require('guest');
        $r = $c->svc('booking', 'GET', '/internal/reservations/' . $id);
        if (!in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'], true)) {
            $c->flash('error', 'Only confirmed bookings can be added to a calendar.');
            return View::redirect('/account/bookings/' . $id);
        }
        $utc = fn (string $ymd, string $time): string => (new \DateTimeImmutable($ymd . ' ' . $time, new \DateTimeZone('Asia/Manila')))->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $esc = fn (string $s): string => str_replace(["\\", ';', ',', "\n"], ["\\\\", '\;', '\,', '\n'], $s);
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//MA Hotel//Booking//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:' . $r['reservationId'] . '@mahotel.example', 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . $utc($r['checkIn'], '14:00'), 'DTEND:' . $utc($r['checkOut'], '12:00'),
            'SUMMARY:' . $esc('Stay at MA Hotel (' . $r['roomTypeName'] . ')'),
            'LOCATION:' . $esc('MA Hotel, ' . \Portal\Hotel::address()),
            'DESCRIPTION:' . $esc('Booking code ' . $r['code'] . '. Check-in from ' . \Portal\Hotel::CHECK_IN . ', check-out by ' . \Portal\Hotel::CHECK_OUT . '. Bring a valid photo ID. Front desk: ' . \Portal\Hotel::PHONE . '.'),
            'END:VEVENT', 'END:VCALENDAR',
        ];
        return View::download(implode("\r\n", $lines) . "\r\n", 'MA-Hotel-' . $r['code'] . '.ics', 'text/calendar; charset=utf-8');
    }
    public static function receipt(Ctx $c, string $id): array
    {
        $c->require('guest');
        $r = $c->svc('booking', 'GET', '/internal/reservations/' . $id);   // 404 unless it is this guest's booking
        $rc = $c->svcAsPortal('billing', 'GET', '/internal/receipts/' . $r['reservationId']);
        return View::page($c, 'receipt', ['r' => $r, 'rc' => $rc, 'inlineCss' => ''], 'Receipt ' . $r['code'], 200, 'layout_doc');
    }

    public static function profile(Ctx $c): array
    {
        $c->require();
        $kept = $c->takeStash('profileForm');   // a form that had a mistake comes back here, so Back and reload never ask to send it again
        return $kept === null ? View::page($c, 'profile', ['a' => $c->account()], 'My profile') : self::profilePage($c, (array) $kept['errors'], (array) $kept['typed'], 200);
    }

    public static function profilePost(Ctx $c): array
    {
        $u = $c->require();
        $name = $c->post('fullName');
        $phone = $c->post('phone');
        $errors = [];
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['fullName'] = 'Enter your full name.';
        }
        if (!Accounts::phoneOk($phone) || strlen($phone) > 40) {
            $errors['phone'] = 'Enter a mobile number like 0917 123 4567.';
        }
        try {
            $c->checkCsrf();
            if (!$errors) {
                $c->accounts->updateProfile($u['accountId'], $name, $phone, $c->postFlag('marketing'), $c->req->ip());
                $c->flash('ok', 'Profile saved.');
                return View::redirect('/account/profile');
            }
        } catch (ApiException $e) {
            if ($e->status === 401) {
                throw $e;
            }
            $errors['form'] = Ctx::friendly($e);
        }
        $c->stash('profileForm', ['errors' => ['profile' => $errors], 'typed' => ['full_name' => $name, 'phone' => $phone, 'marketing_consent' => $c->postFlag('marketing') ? 1 : 0]]);
        return View::redirect('/account/profile');
    }

    public static function passwordPost(Ctx $c): array
    {
        $u = $c->require();
        $errors = [];
        try {
            $c->checkCsrf();
            if (($_POST['new'] ?? '') !== ($_POST['new2'] ?? '')) {
                $errors['new2'] = 'The two new passwords do not match.';
            }
            if (mb_strlen((string) ($_POST['new'] ?? '')) < Accounts::MIN_PASSWORD) {
                $errors['new'] = 'Use a password of at least ' . Accounts::MIN_PASSWORD . ' characters.';
            }
            if (!$errors) {
                $c->accounts->changePassword($u['accountId'], (string) ($_POST['current'] ?? ''), (string) ($_POST['new'] ?? ''), $c->req->ip());
                $c->flash('ok', 'Password changed.');
                return View::redirect('/account/profile');
            }
        } catch (ApiException $e) {
            if ($e->status === 401) {
                throw $e;
            }
            $errors[$e->errorCode === 'WRONG_PASSWORD' ? 'current' : ($e->errorCode === 'WEAK_PASSWORD' ? 'new' : 'passwordForm')] = Ctx::friendly($e);
        }
        $c->stash('profileForm', ['errors' => ['password' => $errors], 'typed' => []]);
        return View::redirect('/account/profile');
    }

    /** @param array<string,array<string,string>> $errors 'profile' and 'password' lists, each field => message @param array $typed what was typed in the contact form */
    private static function profilePage(Ctx $c, array $errors, array $typed, int $status): array
    {
        return View::page($c, 'profile', ['a' => $typed + (array) $c->account(), 'errors' => $errors], 'My profile', $status);
    }

    public static function privacy(Ctx $c): array
    {
        $c->require('guest');
        return View::page($c, 'privacy', ['requests' => $c->privacy->forAccount($c->user()['accountId']), 'a' => $c->account()], 'Your privacy');
    }

    public static function privacyPost(Ctx $c): array
    {
        $u = $c->require('guest');
        return $c->act(function () use ($c, $u): void {
            $type = $c->post('type');
            if ($type === 'DELETION') {
                // Deleting the account while a stay is still ahead would strand the booking. Say so, with the booking to deal with first.
                $today = today();
                foreach ($c->svc('booking', 'GET', '/internal/reservations?status=HELD,CONFIRMED,CHECKED_IN&limit=100')['reservations'] as $r) {
                    if ($r['checkOut'] >= $today && !($r['status'] === 'HELD' && strtotime((string) $r['holdExpiresAt']) <= time())) {
                        throw new ApiException(409, 'ACTIVE_BOOKING', 'You still have a booking (' . $r['code'] . ', ' . d($r['checkIn']) . '). Cancel it or finish your stay first, then ask again.');
                    }
                }
            }
            $c->privacy->file($u['accountId'], $type, $c->post('details'), $type === 'CORRECTION' ? ['fullName' => $c->post('fullName'), 'email' => $c->post('email'), 'phone' => $c->post('phone')] : null, $c->req->ip());
        }, 'Request received. The privacy lead will answer within 30 days.', '/account/privacy');
    }

    public static function privacyDownload(Ctx $c, string $id): array
    {
        $u = $c->require('guest');
        return View::download($c->privacy->result($id, $u['accountId']), 'my-ma-hotel-data.json', 'application/json');
    }
}
