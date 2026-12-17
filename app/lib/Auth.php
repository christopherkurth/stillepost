<?php

declare(strict_types=1);

namespace StillePost;

/** Login, Logout und Benutzer aus config/users.php. */
final class Auth
{
    /** Für konstante Laufzeit bei unbekannten Benutzernamen. */
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$RmJCeG92L3BFbkw3ZWJPQw$hV/D4I+yVW9P/QPCrNu328U/x9teeVjMwSZtgLCE1tg';

    /**
     * Ab so vielen Versuchen pro Konto (alle IPs zusammen, Faktor auf login_max_attempts) wird jeder
     * weitere verzögert, je Versuch um eine Sekunde mehr bis ACCOUNT_MAX_DELAY. Bewusst keine Sperre:
     * Sonst könnte jeder ein fremdes Konto aussperren.
     */
    private const ACCOUNT_FREE_FACTOR = 2;
    private const ACCOUNT_MAX_DELAY = 5;

    /** @var array<string, array>|null */
    private static ?array $users = null;

    /** @return array<string, array{display_name: string, password_hash: string, is_admin: bool}> */
    public static function users(): array
    {
        if (self::$users !== null) {
            return self::$users;
        }
        $file = KS_ROOT . '/config/users.php';
        if (!is_file($file)) {
            throw new SetupException(I18n::t('setup.missing', [
                'file'    => 'config/users.php',
                'example' => 'config/users.example.php',
            ]));
        }
        $raw = require $file;
        if (!is_array($raw)) {
            throw new SetupException(I18n::t('setup.invalid', ['file' => 'config/users.php']));
        }

        $users = [];
        foreach ($raw as $name => $u) {
            $name = self::normalize((string) $name);
            if ($name === '' || !is_array($u) || !is_string($u['password_hash'] ?? null)) {
                continue;
            }
            $users[$name] = [
                'display_name'  => (string) ($u['display_name'] ?? $name),
                'password_hash' => $u['password_hash'],
                'is_admin'      => (bool) ($u['is_admin'] ?? false),
            ];
        }
        return self::$users = $users;
    }

    /**
     * Anmelden. Der Versuch wird vor der Passwortprüfung gezählt (RateLimit::reserve()), damit
     * parallele Anfragen das Limit nicht umgehen; ein Erfolg gibt die Zählung zurück.
     *
     * @return array{ok: bool, locked: int} locked = verbleibende Sperrzeit in Sekunden
     */
    public static function attempt(string $username, #[\SensitiveParameter] string $password, bool $remember = false): array
    {
        $username = self::normalize($username);
        $ip = Http::rateLimitIp();
        $max = max(1, Config::int('login_max_attempts'));
        $window = max(60, Config::int('login_lockout'));

        $perUser = new RateLimit('login', $max, $window);
        $perIp = new RateLimit('login-ip', $max * 4, $window);
        $perAccount = new RateLimit('login-account', PHP_INT_MAX, $window);
        $userKey = $ip . '|' . $username;

        $locked = $perUser->reserve($userKey);
        if ($locked > 0) {
            return ['ok' => false, 'locked' => $locked];
        }
        $locked = $perIp->reserve($ip);
        if ($locked > 0) {
            $perUser->release($userKey);
            return ['ok' => false, 'locked' => $locked];
        }
        // Gilt auch für unbekannte Namen, sonst verriete die Verzögerung, welche Konten es gibt
        $perAccount->reserve($username);
        $delay = min(self::ACCOUNT_MAX_DELAY, $perAccount->count($username) - $max * self::ACCOUNT_FREE_FACTOR);
        if ($delay > 0) {
            sleep($delay);
        }

        $users = self::users();
        $user = $users[$username] ?? null;
        $valid = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH) && $user !== null;

        if (!$valid || $password === '') {
            $locked = max($perUser->lockedFor($userKey), $perIp->lockedFor($ip));
            return ['ok' => false, 'locked' => $locked];
        }

        $perUser->clear($userKey);
        $perIp->release($ip);
        $perAccount->clear($username);
        $previous = $_SESSION['remember_id'] ?? null;
        RememberMe::revoke(is_string($previous) ? $previous : null);
        $rememberId = null;
        if ($remember) {
            try {
                $rememberId = RememberMe::issue($username, self::fingerprint($user['password_hash']));
            } catch (\RuntimeException $e) {
                error_log('[StillePost] Remember-me: ' . $e->getMessage()); // Login gilt trotzdem
            }
        }
        self::signIn($username, $rememberId);
        return ['ok' => true, 'locked' => 0];
    }

    /**
     * Angemeldeter Benutzer oder null. Die Sitzung endet, wenn der Benutzer entfernt oder sein
     * Passwort geändert wurde oder die maximale Dauer seit dem Login überschritten ist. Mit
     * „Angemeldet bleiben“ beginnt danach automatisch eine neue (RememberMe).
     *
     * @return array{username: string, display_name: string, is_admin: bool}|null
     */
    public static function user(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $name = $_SESSION['user'] ?? null;
        if (!is_string($name)) {
            return self::resume();
        }
        $current = self::currentFingerprint($name);
        $fingerprint = $_SESSION['password_fp'] ?? null; // fehlt in Sitzungen bis 26.12.15
        if ($current === null || !is_string($fingerprint) || !hash_equals($current, $fingerprint)) {
            self::logout();
            return null;
        }
        $rememberId = $_SESSION['remember_id'] ?? null;
        if ($rememberId !== null && !RememberMe::exists((string) $rememberId)) {
            // In einer parallelen Sitzung desselben Browsers abgemeldet, abgelaufen oder gesperrt
            Session::destroy();
            return self::resume();
        }
        if (time() - (int) ($_SESSION['login_at'] ?? 0) >= max(300, Config::int('session_max_lifetime'))) {
            $csrf = $_SESSION['csrf_token'] ?? null;
            Session::destroy();
            $user = self::resume();
            if ($user !== null && $user['username'] === $name && is_string($csrf)) {
                $_SESSION['csrf_token'] = $csrf; // offene Seiten desselben Benutzers funktionieren weiter
            }
            return $user;
        }
        return self::describe($name);
    }

    /** Neue Sitzung über das Cookie „Angemeldet bleiben“ beginnen. */
    private static function resume(): ?array
    {
        if (!RememberMe::hasCookie()) {
            return null;
        }
        try {
            $token = RememberMe::redeem(self::currentFingerprint(...));
        } catch (\RuntimeException $e) {
            error_log('[StillePost] Remember-me: ' . $e->getMessage()); // z. B. Speicherplatz voll
            return null;
        }
        if ($token === null) {
            return null;
        }
        self::signIn($token['user'], $token['id']);
        return self::describe($token['user']);
    }

    private static function signIn(string $username, ?string $rememberId): void
    {
        Session::regenerate();
        $_SESSION['user'] = $username;
        $_SESSION['login_at'] = time();
        $_SESSION['password_fp'] = self::currentFingerprint($username);
        $_SESSION['remember_id'] = $rememberId;
    }

    /** @return array{username: string, display_name: string, is_admin: bool} */
    private static function describe(string $username): array
    {
        $u = self::users()[$username];
        return ['username' => $username, 'display_name' => $u['display_name'], 'is_admin' => $u['is_admin']];
    }

    /** Für Seiten: nicht eingeloggt -> zurück zum Login. */
    public static function requirePage(bool $admin = false): array
    {
        $user = self::user();
        if ($user === null || ($admin && !$user['is_admin'])) {
            Http::redirect('./');
        }
        return $user;
    }

    /** Für JSON-Endpunkte: 401 bzw. 403. */
    public static function requireApi(bool $admin = false): array
    {
        $user = self::user();
        if ($user === null) {
            Http::jsonError(I18n::t('error.unauthorized'), 401);
        }
        if ($admin && !$user['is_admin']) {
            Http::jsonError(I18n::t('error.forbidden'), 403);
        }
        return $user;
    }

    /** Abmelden. Widerruft auch „Angemeldet bleiben“ in diesem Browser, andere Geräte bleiben angemeldet. */
    public static function logout(): void
    {
        $rememberId = $_SESSION['remember_id'] ?? null;
        RememberMe::revoke(is_string($rememberId) ? $rememberId : null);
        Session::destroy();
    }

    /** Fingerprint des aktuellen Passwort-Hashes oder null, wenn es den Benutzer nicht (mehr) gibt. */
    public static function currentFingerprint(string $username): ?string
    {
        $user = self::users()[$username] ?? null;
        return $user === null ? null : self::fingerprint($user['password_hash']);
    }

    /** Erkennt einen geänderten Passwort-Hash, ohne den Hash selbst in der Session abzulegen. */
    private static function fingerprint(#[\SensitiveParameter] string $passwordHash): string
    {
        return hash('sha256', 'ks-session|' . $passwordHash);
    }

    private static function normalize(string $username): string
    {
        $username = strtolower(trim($username));
        return preg_match('/^[a-z0-9._-]{1,64}$/D', $username) ? $username : '';
    }
}
