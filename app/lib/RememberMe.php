<?php

declare(strict_types=1);

namespace StillePost;

/**
 * „Angemeldet bleiben“: eigenes Cookie, das nach dem Ende der Session automatisch neu anmeldet.
 *
 * Cookie: "<id>.<secret>" (128 Bit Kennung, 256 Bit Geheimnis). storage/remember/<id>.json enthält nur
 * den SHA-256-Hash des Geheimnisses; wer die Datei liest, kann sich damit nicht anmelden.
 *
 * Rotation: Jede automatische Anmeldung ersetzt das Geheimnis, die 30 Tage ab dem Login bleiben. Das
 * neue Geheimnis wird aus dem bisherigen und einem zufälligen Salt abgeleitet. So erhalten parallele
 * Anfragen mit dem alten Cookie (mehrere Tabs beim Browser-Start) innerhalb von GRACE dasselbe neue
 * Cookie, egal welche Antwort zuletzt eintrifft. Danach gilt ein altes Geheimnis als gestohlen: Der
 * Eintrag wird gelöscht und damit enden auch alle Sitzungen, die daran hängen (Auth::user()).
 */
final class RememberMe
{
    public const COOKIE = 'STILLEPOST_REMEMBER';
    public const DAYS = 30;

    /** So lange (Sekunden) gilt das vorherige Geheimnis nach einer Rotation noch. */
    private const GRACE = 60;

    /** Neuen Eintrag anlegen und Cookie setzen. Gibt die Kennung zurück. */
    public static function issue(string $username, string $fingerprint): string
    {
        Fs::ensureDir(self::dir(), 0700);
        $id = bin2hex(random_bytes(16));
        $secret = bin2hex(random_bytes(32));
        $now = time();
        $expires = $now + self::DAYS * 86400;
        JsonFile::write(self::path($id), [
            'user'        => $username,
            'password_fp' => $fingerprint,
            'hash'        => self::hash($secret),
            'created_at'  => $now,
            'expires_at'  => $expires,
        ]);
        self::setCookie($id . '.' . $secret, $expires);
        return $id;
    }

    /**
     * Cookie prüfen und rotieren. Ungültige Cookies werden gelöscht.
     *
     * @param callable(string): ?string $fingerprintOf aktueller Passwort-Fingerprint eines Benutzers,
     *                                                 null = Benutzer gibt es nicht mehr
     * @return array{id: string, user: string}|null
     */
    public static function redeem(callable $fingerprintOf): ?array
    {
        [$id, $secret] = self::parseCookie();
        if ($id === null) {
            self::clearCookie();
            return null;
        }

        $next = null;
        $record = null;
        if (self::exists($id)) { // ohne diese Prüfung legte update() für beliebige Kennungen Dateien an
            $record = JsonFile::update(self::path($id), static function (?array $data) use ($secret, $fingerprintOf, &$next): ?array {
                $now = time();
                $fingerprint = $data !== null ? $fingerprintOf((string) ($data['user'] ?? '')) : null;
                if ($fingerprint === null
                    || (int) ($data['expires_at'] ?? 0) <= $now
                    || !hash_equals($fingerprint, (string) ($data['password_fp'] ?? ''))
                ) {
                    return null; // löscht den Eintrag
                }
                $hash = self::hash($secret);
                if (hash_equals((string) ($data['hash'] ?? ''), $hash)) {
                    $data['salt'] = bin2hex(random_bytes(32));
                    $next = self::derive($secret, $data['salt']);
                    $data['previous_hash'] = $hash;
                    $data['rotated_at'] = $now;
                    $data['hash'] = self::hash($next);
                    return $data;
                }
                if (hash_equals((string) ($data['previous_hash'] ?? ''), $hash)
                    && $now - (int) ($data['rotated_at'] ?? 0) <= self::GRACE
                ) {
                    $next = self::derive($secret, (string) $data['salt']);
                    return $data;
                }
                error_log('[StillePost] Remember-me token reused or invalid, revoked.');
                return null;
            });
        }

        if ($record === null || $next === null) {
            self::clearCookie();
            return null;
        }
        self::setCookie($id . '.' . $next, (int) $record['expires_at']);
        return ['id' => $id, 'user' => (string) $record['user']];
    }

    /** Gibt es den Eintrag noch (nicht abgemeldet, abgelaufen oder gesperrt)? */
    public static function exists(string $id): bool
    {
        $data = self::isValidId($id) ? JsonFile::read(self::path($id)) : null;
        return $data !== null && (int) ($data['expires_at'] ?? 0) > time();
    }

    public static function hasCookie(): bool
    {
        return isset($_COOKIE[self::COOKIE]);
    }

    /** Einträge der Session und des Cookies auf dem Server löschen, das Cookie auch im Browser. */
    public static function revoke(?string $sessionId = null): void
    {
        foreach (array_unique(array_filter([$sessionId, self::parseCookie()[0]])) as $id) {
            if (self::exists($id)) {
                // Unter der Sperre, damit eine gleichzeitige Rotation die Datei nicht wiederherstellt
                JsonFile::update(self::path($id), static fn (?array $data): ?array => null);
            }
        }
        self::clearCookie();
    }

    /**
     * Für den Cronjob: abgelaufene Einträge sowie solche entfernter Benutzer oder geänderter Passwörter.
     *
     * @param (callable(string): ?string)|null $fingerprintOf null = Benutzer nicht prüfbar, nur Ablauf prüfen
     */
    public static function cleanup(?callable $fingerprintOf): int
    {
        $removed = 0;
        foreach (glob(self::dir() . '/*.json') ?: [] as $file) {
            $data = JsonFile::read($file);
            if ($data === null) {
                $mtime = @filemtime($file); // leer: evtl. gerade gesperrt, nur Altes entfernen
                $stale = $mtime !== false && $mtime < time() - 3600;
            } else {
                $stale = (int) ($data['expires_at'] ?? 0) <= time();
                if (!$stale && $fingerprintOf !== null) {
                    $fingerprint = $fingerprintOf((string) ($data['user'] ?? ''));
                    $stale = $fingerprint === null || !hash_equals($fingerprint, (string) ($data['password_fp'] ?? ''));
                }
            }
            if ($stale && @unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    private static function hash(#[\SensitiveParameter] string $secret): string
    {
        return hash('sha256', $secret);
    }

    private static function derive(#[\SensitiveParameter] string $secret, string $salt): string
    {
        return hash_hmac('sha256', $salt, $secret);
    }

    /** @return array{0: ?string, 1: string} */
    private static function parseCookie(): array
    {
        $raw = $_COOKIE[self::COOKIE] ?? null;
        return is_string($raw) && preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D', $raw, $m)
            ? [$m[1], $m[2]]
            : [null, ''];
    }

    private static function clearCookie(): void
    {
        if (self::hasCookie()) {
            self::setCookie('', 1);
            unset($_COOKIE[self::COOKIE]);
        }
    }

    private static function setCookie(#[\SensitiveParameter] string $value, int $expires): void
    {
        setcookie(self::COOKIE, $value, [
            'expires'  => $expires,
            'path'     => Http::basePath(),
            'secure'   => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        $_COOKIE[self::COOKIE] = $value;
    }

    private static function isValidId(string $id): bool
    {
        return preg_match('/^[a-f0-9]{32}$/D', $id) === 1;
    }

    private static function dir(): string
    {
        return KS_STORAGE . '/remember';
    }

    private static function path(string $id): string
    {
        return self::dir() . '/' . $id . '.json';
    }
}
