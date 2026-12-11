<?php
declare(strict_types=1);

namespace Portal;

use Lib\ApiException;
use Lib\Audit;
use Lib\Db;
use Lib\Rbac;
use Lib\Request;

/** Sessions, login with a second factor for staff, and CSRF checks for browser writes. */
final class Auth
{
    public const COOKIE = 'HLSESSID';
    // A valid-looking hash checked when the email is unknown, so timing does not reveal which emails exist.
    private const DUMMY_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakmVr1B8nT0Ur9GtJGu';

    public function __construct(private \PDO $pdo, private RateLimit $limit)
    {
    }

    /** Open the session. Without $create it only opens when the browser already sent the cookie. */
    public function start(bool $create = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || (!$create && !isset($_COOKIE[self::COOKIE]))) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name(self::COOKIE);
        // Secure needs HTTPS: set COOKIE_SECURE=1 behind TLS. ponytail: the local demo runs on plain http.
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => getenv('COOKIE_SECURE') === '1', 'path' => '/']);
        session_set_save_handler(new SessionStore($this->pdo), true);
        session_start();
    }

    /** @return ?array{accountId:string,role:string} */
    public function user(): ?array
    {
        $this->start();
        return $_SESSION['user'] ?? null;
    }

    public function csrf(): string
    {
        return (string) ($_SESSION['csrf'] ?? '');
    }

    public function requireCsrf(Request $r): void
    {
        $given = (string) $r->header('X-CSRF-Token');
        if ($this->csrf() === '' || !hash_equals($this->csrf(), $given)) {
            throw new ApiException(403, 'CSRF_FAILED', 'Missing or wrong CSRF token');
        }
    }

    public function account(string $accountId): ?array
    {
        return Db::call($this->pdo, 'usp_auth_getAccount', ['account_id' => $accountId])->fetch() ?: null;
    }

    /** Per-address limit on sign-in attempts (20 a minute). */
    public function throttle(string $ip): void
    {
        $this->limit->hit('login:' . $ip, 20, 60);
    }

    private const MAX_FAILS = 5;
    private const LOCK_MINUTES = 15;

    public function login(Request $r): array
    {
        $this->limit->hit('login:' . $r->ip(), 20, 60);
        $b = $r->json();
        return $this->attempt(strtolower(trim((string) ($b['email'] ?? ''))), (string) ($b['password'] ?? ''), (string) ($b['otp'] ?? ''), $r->ip());
    }

    /**
     * Shared by the JSON API and the sign-in pages. Same message for every failure, so nothing reveals which emails exist.
     * $audience: 'any' (API, register), 'guest' (customer page) or 'staff' (staff page). A page only accepts its own kind of account.
     */
    public function attempt(string $email, string $password, string $otp, string $ip, string $audience = 'any'): array
    {
        $a = Db::call($this->pdo, 'usp_auth_getLogin', ['email' => $email])->fetch();
        $passwordOk = password_verify($password, $a['password_hash'] ?? self::DUMMY_HASH);
        if ($a !== false && (int) $a['locked'] === 1) {
            throw new ApiException(429, 'ACCOUNT_LOCKED', 'Too many failed attempts. Try again in ' . self::LOCK_MINUTES . ' minutes or reset your password.');
        }
        $fail = function (string $why) use ($a, $ip): never {
            if ($a !== false) {
                // The lock counting (including the "+ 2" that keeps the lock on the 5th failure) lives in usp_auth_recordFailure.
                Db::call($this->pdo, 'usp_auth_recordFailure', ['account_id' => $a['account_id'], 'max_fails' => self::MAX_FAILS, 'lock_minutes' => self::LOCK_MINUTES]);
                if (Rbac::isStaff($a['role'])) {
                    Audit::record($this->pdo, ['accountId' => $a['account_id'], 'role' => $a['role']], 'auth.login_failed', 'account', $a['account_id'], ['why' => $why], $ip);
                }
            }
            throw new ApiException(401, 'INVALID_CREDENTIALS', 'Wrong email, password or code');
        };
        if ($a === false || !$passwordOk || !(int) $a['active']) {
            $fail('password');
        }
        // The password was right, so this is not a failed attempt: no failure is recorded and no session is created.
        if ($audience === 'guest' && Rbac::isStaff($a['role'])) {
            throw new ApiException(401, 'STAFF_ACCOUNT', 'This is a staff account. Please use the staff sign-in page.');
        }
        if ($audience === 'staff' && !Rbac::isStaff($a['role'])) {
            throw new ApiException(401, 'INVALID_CREDENTIALS', 'Wrong email, password or code');
        }
        if (Rbac::isStaff($a['role'])) {
            if ($otp === '') {
                // The password was right. The sign-in page asks only for the code next, so keep a short-lived marker in the session.
                $this->start(true);
                $_SESSION[self::PENDING] = ['email' => $email, 'until' => time() + self::PENDING_SECONDS];
                throw new ApiException(401, 'OTP_REQUIRED', 'Staff sign-in needs the 6-digit code from the authenticator app');
            }
            if (!Totp::verify((string) $a['totp_secret'], $otp, time())) {
                $fail('otp');
            }
        }
        return $this->finish($a, $ip);
    }

    private const PENDING = 'pendingLogin';
    private const PENDING_SECONDS = 150;

    /** True while a staff member has given the right password and has not yet given the code (2.5 minutes at most). */
    public function hasPending(): bool
    {
        $this->start();
        $p = $_SESSION[self::PENDING] ?? null;
        if (is_array($p) && (int) $p['until'] < time()) {
            unset($_SESSION[self::PENDING]);
            $p = null;
        }
        return is_array($p);
    }

    public function clearPending(): void
    {
        $this->start();
        unset($_SESSION[self::PENDING]);
    }

    /**
     * Step two of staff sign-in: the 6-digit code only. The marker proves the password was right a moment ago; it is removed on
     * success, on expiry and on a locked account. Wrong codes count like wrong passwords (5 lock the account for 15 minutes),
     * so the marker cannot be used to guess codes without limit.
     */
    public function attemptPending(string $otp, string $ip): array
    {
        if (!$this->hasPending()) {
            throw new ApiException(401, 'LOGIN_EXPIRED', 'That sign-in timed out. Enter your email and password again.');
        }
        $a = Db::call($this->pdo, 'usp_auth_getLogin', ['email' => (string) $_SESSION[self::PENDING]['email']])->fetch();
        if ($a === false || !(int) $a['active'] || !Rbac::isStaff($a['role'])) {
            $this->clearPending();
            throw new ApiException(401, 'LOGIN_EXPIRED', 'That sign-in timed out. Enter your email and password again.');
        }
        if ((int) $a['locked'] === 1) {
            $this->clearPending();
            throw new ApiException(429, 'ACCOUNT_LOCKED', 'Too many failed attempts. Try again in ' . self::LOCK_MINUTES . ' minutes or reset your password.');
        }
        if (!Totp::verify((string) $a['totp_secret'], $otp, time())) {
            Db::call($this->pdo, 'usp_auth_recordFailure', ['account_id' => $a['account_id'], 'max_fails' => self::MAX_FAILS, 'lock_minutes' => self::LOCK_MINUTES]);
            Audit::record($this->pdo, ['accountId' => $a['account_id'], 'role' => $a['role']], 'auth.login_failed', 'account', $a['account_id'], ['why' => 'otp'], $ip);
            throw new ApiException(401, 'INVALID_CODE', 'That code did not work. Check the 6 digits in your authenticator app and try again.');
        }
        return $this->finish($a, $ip);
    }

    /** The shared end of a good sign-in: clear the failure count, start a fresh session, record staff sign-ins. */
    private function finish(array $a, string $ip): array
    {
        Db::call($this->pdo, 'usp_auth_recordSuccess', ['account_id' => $a['account_id']]);
        $this->start(true);
        unset($_SESSION[self::PENDING]);
        session_regenerate_id(true);
        $_SESSION['user'] = ['accountId' => $a['account_id'], 'role' => $a['role']];
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        if (Rbac::isStaff($a['role'])) {
            Audit::record($this->pdo, $_SESSION['user'], 'auth.login', 'account', $a['account_id'], [], $ip);
        }
        return [200, ['accountId' => $a['account_id'], 'role' => $a['role'], 'csrfToken' => $_SESSION['csrf']]];
    }

    public function logout(): array
    {
        $this->start();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        return [200, ['loggedOut' => true]];
    }
}
