<?php

declare(strict_types=1);

namespace StillePost;

/** Isolierte, gehärtete PHP-Session für StillePost. */
final class Session
{
    public const NAME = 'STILLEPOST_SESS';

    /**
     * @param bool $touch false = Anfrage zählt nicht als Aktivität (automatische Abfragen des
     *                    Dashboards), damit ein offener Tab den Leerlauf-Logout nicht verhindert
     */
    public static function start(bool $touch = true): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (!isset($_COOKIE[self::NAME]) && self::isCrossSiteNavigation()) {
            self::reloadSameSite();
        }

        $idle = max(300, Config::int('session_idle_timeout'));
        $dir = KS_STORAGE . '/sessions';
        Fs::ensureDir($dir, 0700);

        // Jede neue Session legt eine Datei an – pro IP begrenzen. Unbekannte IDs zählen als neu.
        $id = $_COOKIE[self::NAME] ?? null;
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9,-]{22,256}$/D', $id) || !is_file($dir . '/sess_' . $id)) {
            unset($_COOKIE[self::NAME]);
            RateLimit::enforceIp('session', Config::int('rate_limit_sessions'));
        }

        ini_set('session.save_path', $dir);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) $idle);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');

        session_name(self::NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => Http::basePath(),
            'secure'   => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();

        $now = time();
        $last = (int) ($_SESSION['last_activity'] ?? $now);
        if ($now - $last > $idle) {
            $_SESSION = [];
            session_regenerate_id(true);
            $touch = true;
        }
        if ($touch || !isset($_SESSION['last_activity'])) {
            $_SESSION['last_activity'] = $now;
        }
    }

    /** Neue Session-ID nach Login/Logout (Schutz vor Session-Fixation). */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION = [];
        }
    }

    /**
     * SameSite=Strict: Bei einem Klick auf einen Link aus einer anderen Website
     * (z. B. Webmail) sendet der Browser das Session-Cookie nicht mit. Ohne diese
     * Prüfung würde dann eine neue Session das bestehende Login überschreiben.
     */
    private static function isCrossSiteNavigation(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
            && ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site'
            && ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate';
    }

    /** Seite einmalig same-site neu laden (location.reload() erhält auch das #key-Fragment). */
    private static function reloadSameSite(): never
    {
        Http::noCache();
        header('Content-Type: text/html; charset=utf-8');
        $nonce = View::nonce();
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
            . '<meta name="color-scheme" content="light dark"><title>…</title>'
            . '<script nonce="' . e($nonce) . '">location.reload();</script>'
            . '<noscript><meta http-equiv="refresh" content="0"></noscript>'
            . '</head><body></body></html>';
        exit;
    }
}
