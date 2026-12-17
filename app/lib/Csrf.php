<?php

declare(strict_types=1);

namespace StillePost;

/** CSRF-Schutz: Token pro Session + Origin-Prüfung. */
final class Csrf
{
    public const FIELD = 'csrf_token';
    public const HEADER = 'HTTP_X_CSRF_TOKEN';

    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new \LogicException('CSRF token requires an active session.');
        }
        if (!is_string($_SESSION['csrf_token'] ?? null) || strlen($_SESSION['csrf_token']) !== 64) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /** Prüft Token (Formularfeld oder X-CSRF-Token-Header) und Herkunft des Requests. */
    public static function check(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        if (!self::originAllowed()) {
            return false;
        }
        $expected = $_SESSION['csrf_token'] ?? null;
        $given = $_POST[self::FIELD] ?? $_SERVER[self::HEADER] ?? null;
        return is_string($expected) && is_string($given) && $expected !== '' && hash_equals($expected, $given);
    }

    /** Für JSON-Endpunkte: bei ungültigem Token sofort 403. */
    public static function requireValid(): void
    {
        if (!self::check()) {
            Http::jsonError(I18n::t('error.csrf'), 403);
        }
    }

    /**
     * Stammt der Request laut Browser sicher von dieser Website? Nur für logout.php: Dort darf ein
     * abgelaufener Token das Abmelden nicht verhindern.
     */
    public static function isSameOrigin(): bool
    {
        return ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' && self::originAllowed();
    }

    /**
     * Zusätzliche Herkunftsprüfung (der Token bleibt immer Pflicht).
     *
     * Hinweis: Wegen "Referrer-Policy: no-referrer" senden Browser bei
     * Formular-POSTs "Origin: null". Dann entscheidet Sec-Fetch-Site.
     */
    private static function originAllowed(): bool
    {
        $site = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
        if ($site !== '' && !in_array($site, ['same-origin', 'none'], true)) {
            return false;
        }
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === '' || $origin === 'null') {
            return true;
        }
        $parts = parse_url($origin);
        if (!is_array($parts) || !isset($parts['host'])) {
            return false;
        }
        $originHost = strtolower($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        $host = strtolower(Http::host());
        // Standard-Ports können im Host-Header fehlen
        $hostNoPort = preg_replace('/:(80|443)$/', '', $host);
        $originNoPort = preg_replace('/:(80|443)$/', '', $originHost);
        return $originNoPort === $hostNoPort;
    }
}
