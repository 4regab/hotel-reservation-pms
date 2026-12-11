<?php
declare(strict_types=1);

namespace Portal\Web;

use Closure;
use Lib\ApiException;
use Lib\Db;
use Lib\Rbac;
use Lib\Router;
use Lib\Uuid;

/** IT and privacy lead pages (users, audit log, health, privacy requests) and the data steward's duplicate merge. */
final class StaffAdmin
{
    public static function register(Router $router, Closure $web): void
    {
        $g = fn (string $path, callable $h) => $router->add('GET', $path, $web($h));
        $p = fn (string $path, callable $h) => $router->add('POST', $path, $web($h));
        $g('/staff/admin/users', self::users(...));
        $g('/staff/admin/users/credentials', self::credentials(...));
        $p('/staff/admin/users', self::userCreate(...));
        $p('/staff/admin/users/{id}/role', self::userRole(...));
        $p('/staff/admin/users/{id}/active', self::userActive(...));
        $p('/staff/admin/users/{id}/totp', self::userTotp(...));
        $p('/staff/admin/users/{id}/reset-link', self::userResetLink(...));
        $g('/staff/admin/audit', self::audit(...));
        $g('/staff/admin/health', self::health(...));
        $g('/staff/admin/privacy', self::privacyQueue(...));
        $g('/staff/admin/privacy/{id}', self::privacyDetail(...));
        $p('/staff/admin/privacy/{id}/{verb}', self::privacyAct(...));
        $g('/staff/guests/duplicates', self::duplicates(...));
        $p('/staff/guests/merge', self::merge(...));
    }

    // ---- users -------------------------------------------------------------------------------------------------

    public static function users(Ctx $c): array
    {
        $c->require('it');
        // Staff by default. Guests are a separate view so a staff change is never one row away from a guest account.
        $role = $c->q('role') ?: 'staff';
        $q = $c->q('q');
        $list = $c->accounts->listAccounts(in_array($role, ['staff', 'all'], true) ? '' : $role, $q);
        if ($role === 'staff') {
            $list = array_values(array_filter($list, fn ($a) => $a['role'] !== 'guest'));
        }
        return View::page($c, 'staff/users', ['accounts' => $list, 'role' => $role, 'q' => $q, 'me' => $c->user()['accountId']], 'Users and roles');
    }

    public static function userCreate(Ctx $c): array
    {
        $u = $c->require('it');
        try {
            $c->checkCsrf();
            $made = $c->accounts->createStaff($u, ['email' => $c->post('email'), 'fullName' => $c->post('fullName'), 'role' => $c->post('role'), 'phone' => $c->post('phone')], $c->req->ip());
            // The secrets are shown once, on their own page, so a refresh cannot create the account again.
            $c->stash('credentials', ['made' => $made, 'email' => strtolower($c->post('email')), 'intro' => 'Account created.', 'title' => 'New staff account']);
            return View::redirect('/staff/admin/users/credentials');
        } catch (ApiException $e) {
            $c->flash('error', Ctx::friendly($e));
            return View::redirect('/staff/admin/users');
        }
    }

    /** One-time passwords and second-factor secrets: shown once, then gone. */
    public static function credentials(Ctx $c): array
    {
        $c->require('it');
        $s = $c->takeStash('credentials');
        if ($s === null) {
            $c->flash('error', 'Those details are shown only once and are no longer available. Reset the second factor to get new ones.');
            return View::redirect('/staff/admin/users');
        }
        return View::page($c, 'staff/credentials', ['made' => $s['made'], 'email' => $s['email'], 'intro' => $s['intro']], (string) $s['title']);
    }

    /** A second step for actions that cannot be taken back: say exactly what will happen, then ask again. */
    private static function confirm(Ctx $c, string $title, string $lead, string $action, array $fields, string $label, string $cancel, array $table = [], bool $danger = false): array
    {
        return View::page($c, 'staff/confirm', ['heading' => $title, 'lead' => $lead, 'action' => $action, 'fields' => $fields, 'label' => $label, 'cancel' => $cancel, 'table' => $table, 'danger' => $danger], $title);
    }

    public static function userRole(Ctx $c, string $id): array
    {
        $u = $c->require('it');
        $roles = staff_roles();
        $to = $c->post('role');
        $back = $c->backTo('/staff/admin/users');
        if (!$c->postFlag('confirmed') && isset($roles[$to])) {
            try {
                $c->checkCsrf();
            } catch (ApiException $e) {
                $c->flash('error', Ctx::friendly($e));
                return View::redirect($back);
            }
            $name = $c->post('name') !== '' ? $c->post('name') : 'this person';
            return self::confirm($c, 'Change role?', 'Change ' . $name . ' from ' . ($roles[$c->post('from')] ?? ucfirst($c->post('from'))) . ' to ' . $roles[$to] . '? They are signed out everywhere and get the access of the new role.',
                '/staff/admin/users/' . $id . '/role', ['role' => $to, 'back' => $back, 'confirmed' => '1'], 'Change role', $back);
        }
        return $c->act(fn () => $c->accounts->setRole($u, $id, $to, $c->req->ip()), 'Role changed. The person was signed out everywhere.', $back);
    }

    public static function userActive(Ctx $c, string $id): array
    {
        $u = $c->require('it');
        return $c->act(fn () => $c->accounts->setActive($u, $id, $c->post('active') === '1', $c->req->ip()), $c->post('active') === '1' ? 'Account enabled.' : 'Account disabled and signed out.', $c->backTo('/staff/admin/users'));
    }

    public static function userTotp(Ctx $c, string $id): array
    {
        $u = $c->require('it');
        try {
            $c->checkCsrf();
            $t = $c->accounts->resetTotp($u, $id, $c->req->ip());
            $c->stash('credentials', ['made' => $t, 'email' => $c->post('email'), 'intro' => 'Second factor reset. The person must add this new secret to their authenticator app.', 'title' => 'New second factor']);
            return View::redirect('/staff/admin/users/credentials');
        } catch (ApiException $e) {
            $c->flash('error', Ctx::friendly($e));
            return View::redirect($c->backTo('/staff/admin/users'));
        }
    }

    public static function userResetLink(Ctx $c, string $id): array
    {
        $u = $c->require('it');
        return $c->act(fn () => $c->accounts->sendResetLink($u, $id, $c->req->ip()), 'Password reset link queued by email.', $c->backTo('/staff/admin/users'));
    }
    // ---- audit and health ---------------------------------------------------------------------------------------

    public static function audit(Ctx $c): array
    {
        $u = $c->require('it', 'manager');
        $f = ['action' => $c->q('action'), 'actor' => Uuid::isValid($c->q('actor')) ? $c->q('actor') : '', 'from' => $c->q('from'), 'to' => $c->q('to')];
        $feed = $c->oversight->auditFeed($u, array_filter($f, fn ($v) => $v !== ''));
        return View::page($c, 'staff/audit', ['feed' => $feed, 'f' => $f], 'Audit log');
    }

    public static function health(Ctx $c): array
    {
        $u = $c->require('it', 'manager');
        return View::page($c, 'staff/health', ['h' => $c->oversight->health($u), 'emails' => $c->oversight->recentEmails()], 'System health');
    }

    // ---- privacy requests -----------------------------------------------------------------------------------------

    public static function privacyQueue(Ctx $c): array
    {
        $c->require('it');
        $status = $c->q('status');
        return View::page($c, 'staff/privacy_queue', ['rows' => $c->privacy->queue($status), 'status' => $status], 'Privacy requests');
    }

    public static function privacyDetail(Ctx $c, string $id): array
    {
        $c->require('it');
        $req = $c->privacy->find($id);
        $req['correction'] = $req['type'] === 'CORRECTION' ? json_decode((string) $req['details'], true) : null;
        // What the account says now, next to what the person asked for, so a change they did not mention stands out.
        $now = $req['correction'] && $req['account_id'] ? (Db::call($c->pdo, 'usp_auth_getProfile', ['account_id' => $req['account_id']])->fetch() ?: null) : null;
        $by = $req['handled_by'] ? ($c->accounts->names([$req['handled_by']])[$req['handled_by']] ?? '') : '';
        return View::page($c, 'staff/privacy_detail', ['q' => $req, 'now' => $now, 'handledBy' => $by], 'Privacy request');
    }

    public static function privacyAct(Ctx $c, string $id, string $verb): array
    {
        $u = $c->require('it');
        if (!in_array($verb, ['review', 'complete', 'reject'], true)) {
            throw new ApiException(404, 'NOT_FOUND');
        }
        return $c->act(function () use ($c, $u, $id, $verb): void {
            match ($verb) {
                'review' => $c->privacy->startReview($u, $id, $c->req->ip()),
                'complete' => $c->privacy->complete($u, $id, $c->post('note'), $c->req->ip()),
                'reject' => $c->privacy->reject($u, $id, $c->post('note'), $c->req->ip()),
            };
        }, match ($verb) { 'review' => 'Request is now in review.', 'complete' => 'Request completed.', default => 'Request declined and the guest was told why.' }, '/staff/admin/privacy/' . $id);
    }

    // ---- data steward ---------------------------------------------------------------------------------------------

    public static function duplicates(Ctx $c): array
    {
        $c->require('steward');
        $d = $c->svc('booking', 'GET', '/internal/guests/duplicates');
        return View::page($c, 'staff/duplicates', ['groups' => $d['groups'], 'active' => $d['activeGuests']], 'Possible duplicate guests');
    }

    /**
     * Find the two records in the duplicate groups and say what they share. Two records that share neither an email, a phone number
     * nor a name are never merged here, even when a chain of other records puts them in one group.
     * @return array{0:array,1:array,2:list<string>} kept record, removed record, what they share
     */
    private static function pairOf(Ctx $c, string $keep, string $drop): array
    {
        foreach ($c->svc('booking', 'GET', '/internal/guests/duplicates')['groups'] as $g) {
            $byId = array_column($g['guests'], null, 'guestId');
            if (!isset($byId[$keep], $byId[$drop])) {
                continue;
            }
            foreach ($g['pairs'] ?? [] as $p) {
                if (($p['a'] === $keep && $p['b'] === $drop) || ($p['a'] === $drop && $p['b'] === $keep)) {
                    return [$byId[$keep], $byId[$drop], $p['reasons']];
                }
            }
            throw new ApiException(422, 'INVALID_REQUEST', 'These two records share no email, phone number or name. They only sit in the same group because of a third record, so they cannot be merged.');
        }
        throw new ApiException(409, 'GONE', 'These records are no longer listed as possible duplicates. Reload the page.');
    }

    public static function merge(Ctx $c): array
    {
        $c->require('steward');
        $keep = $c->post('keepGuestId');
        $drop = $c->post('mergeGuestId');
        try {
            $c->checkCsrf();
            if (!Uuid::isValid($keep) || !Uuid::isValid($drop) || $keep === $drop) {
                throw new ApiException(422, 'INVALID_REQUEST', 'Choose two different records: one to keep and one to remove.');
            }
            [$a, $b, $shared] = self::pairOf($c, $keep, $drop);
            if (!$c->postFlag('confirmed')) {
                // Side by side, with what matches marked, before anything permanent happens.
                $row = fn (string $label, string $x, string $y) => [$label, $x, $y, mb_strtolower(trim($x)) === mb_strtolower(trim($y))];
                $table = [
                    $row('Name', $a['fullName'], $b['fullName']), $row('Email', $a['email'], $b['email']), $row('Phone', $a['phone'], $b['phone']),
                    $row('Bookings', (string) $a['bookings'], (string) $b['bookings']), $row('Sign-in', $a['hasAccount'] ? 'Has a sign-in' : 'No sign-in', $b['hasAccount'] ? 'Has a sign-in' : 'No sign-in'),
                ];
                $names = array_map(fn ($r) => ['email' => 'the same email', 'phone' => 'the same phone number', 'name' => 'the same name'][$r] ?? $r, $shared);
                $why = count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' and ' . end($names) : ($names[0] ?? 'nothing');
                $weak = !array_intersect($shared, ['email', 'phone']);
                return self::confirm($c, 'Merge these two guests?', 'They share ' . $why . '.' . ($weak ? ' Only the name matches. Two different people can have the same name, so check the email and phone before you go on.' : '')
                    . ' All bookings of the removed record move to the kept record. A merge cannot be undone.', '/staff/guests/merge', ['keepGuestId' => $keep, 'mergeGuestId' => $drop, 'confirmed' => '1'], 'Merge guests', '/staff/guests/duplicates', ['head' => ['Kept', 'Removed'], 'rows' => $table], true);
            }
            $r = $c->svc('booking', 'POST', '/internal/guests/merge', ['keepGuestId' => $keep, 'mergeGuestId' => $drop, 'note' => $c->post('note')]);
            $c->flash('ok', 'Merged. ' . plural((int) $r['reservationsMoved'], 'booking') . ' moved to the kept record.');
        } catch (ApiException $e) {
            if ($e->status === 401) {
                throw $e;
            }
            $c->flash('error', Ctx::friendly($e));
        }
        return View::redirect('/staff/guests/duplicates');
    }
}