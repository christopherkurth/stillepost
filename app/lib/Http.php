<?php

declare(strict_types=1);

namespace StillePost;

/** HTTP-Hilfen: HTTPS-Erkennung, Basis-Pfad, Header, Antworten. */
final class Http
{
    /**
     * HTTPS erkennen – auch hinter einem Reverse-Proxy / Load-Balancer
     * (X-Forwarded-Proto, X-Forwarded-SSL), wie bei vielen Shared Hostern üblich.
     */
    public static function isHttps(): bool
    {
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }
        if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }
        $proto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        if ($proto === 'https') {
            return true;
        }
        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on';
    }

    /** Host inkl. Port aus dem Request (validiert). */
    public static function host(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || !preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$|^\[[0-9A-Fa-f:.]+\](:\d{1,5})?$/D', $host)) {
            $host = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
        }
        return $host;
    }

    /**
     * Hostname des Requests für die Auswahl des Domain-Profils: HTTP_HOST ohne Port, klein
     * geschrieben, nur gültige Hostname-Zeichen (Schutz vor Host-Header-Injection).
     * null bei fehlendem oder ungültigem Header (dann gelten die globalen Einstellungen).
     */
    public static function requestHostname(): ?string
    {
        $host = $_SERVER['HTTP_HOST'] ?? null;
        if (!is_string($host) || strlen($host) > 260 || !preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/D', $host)) {
            return null;
        }
        return Settings::normalizeHost($host);
    }

    public static function isLocalhost(): bool
    {
        $host = strtolower(preg_replace('/:\d+$/', '', self::host()) ?? '');
        return in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
    }

    public static function enforceHttps(): void
    {
        if (!Config::get('force_https', true) || self::isHttps() || self::isLocalhost()) {
            return;
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: https://' . self::host() . ($uri !== '' && $uri[0] === '/' ? $uri : '/'), true, 301);
        exit;
    }

    /**
     * Verzeichnis der App, wie der Browser es sieht (z. B. "/" oder "/share/").
     *
     * Bewusst aus der Request-URL statt aus SCRIPT_NAME abgeleitet: Bei einer
     * Installation im Unterverzeichnis leitet die Root-.htaccess intern nach
     * public/ um – SCRIPT_NAME enthält dann "/public/", die Browser-URL nicht.
     */
    public static function basePath(): string
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }

        $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
        $pos = strrpos($path, '/' . $script);

        if ($pos !== false) {
            $dir = substr($path, 0, $pos + 1);
        } elseif (str_ends_with($path, '/')) {
            $dir = $path;
        } else {
            $dir = rtrim(dirname($path), '/') . '/';
        }

        if ($dir === '' || $dir[0] !== '/' || !preg_match('#^[A-Za-z0-9._~!$&\'()*+,;=:@%/\-]*$#D', $dir) || str_contains($dir, '/../')) {
            $dir = '/';
        }
        return $base = $dir;
    }

    /**
     * Sicherheits-Header senden. Mit $analyticsOrigin (z. B. "https://stats.example.com") wird
     * dieser Origin ausschließlich in img-src erlaubt – nur für Seiten, die das Matomo-Zählpixel
     * tatsächlich ausgeben (öffentliche Seiten für nicht angemeldete Besucher, gesteuert von
     * View::render()). Fremder Code darf nie laufen: Diese Seiten verarbeiten Schlüssel,
     * Passwörter und Klartext.
     * Ein erneuter Aufruf ersetzt die zuvor gesendete CSP (header() ersetzt standardmäßig).
     */
    public static function sendSecurityHeaders(?string $analyticsOrigin = null): void
    {
        $nonce = View::nonce();
        $pixel = '';
        if ($analyticsOrigin !== null && preg_match('#^https://[A-Za-z0-9.\-\[\]:]+$#D', $analyticsOrigin)) {
            $pixel = ' ' . $analyticsOrigin;
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; "
            . "style-src 'self'; img-src 'self' data: blob:{$pixel}; connect-src 'self'; font-src 'self'; "
            . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    public static function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    public static function wantsJson(): bool
    {
        return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    public static function clientIp(): string
    {
        // Bewusst nur REMOTE_ADDR: X-Forwarded-For ist vom Client fälschbar.
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /**
     * IP als Schlüssel für Rate-Limits. IPv6 auf das /64-Netz gekürzt, weil ein einzelner
     * Anschluss dort beliebig viele Adressen hat; IPv4 (auch ::ffff:a.b.c.d) bleibt vollständig.
     */
    public static function rateLimitIp(): string
    {
        $ip = self::clientIp();
        $bytes = @inet_pton($ip);
        if ($bytes === false || strlen($bytes) !== 16) {
            return $ip;
        }
        if (str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($bytes, 12));
        }
        return inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /** Query-Parameter als String; fehlend oder als Array gesendet (?id[]=1) → ''. */
    public static function query(string $name): string
    {
        return self::stringParam($_GET, $name);
    }

    /** POST-Feld als String; fehlend oder als Array gesendet → ''. */
    public static function post(string $name): string
    {
        return self::stringParam($_POST, $name);
    }

    /** @return array<string, string> Alle POST-Felder mit String-Wert; Arrays gelten als nicht gesendet. */
    public static function postFields(): array
    {
        return array_filter($_POST, is_string(...));
    }

    private static function stringParam(array $source, string $name): string
    {
        return is_string($source[$name] ?? null) ? $source[$name] : '';
    }

    /** Antworten nie zwischenspeichern – weder im Browser noch in Proxys oder LSCache (LiteSpeed). */
    public static function noCache(): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, private, max-age=0');
        header('Pragma: no-cache');
        header('X-LiteSpeed-Cache-Control: no-cache');
    }

    /** 429 mit Retry-After als JSON oder Fehlerseite. */
    public static function tooManyRequests(int $seconds): never
    {
        header('Retry-After: ' . max(1, $seconds));
        $message = I18n::t('error.rate_limited', ['minutes' => max(1, (int) ceil($seconds / 60))]);
        if (self::wantsJson()) {
            self::jsonError($message, 429);
        }
        View::render('error', ['title' => I18n::t('error.title'), 'message' => $message], 429);
    }

    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        self::noCache();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    public static function jsonError(string $message, int $status): never
    {
        self::json(['ok' => false, 'error' => $message], $status);
    }

    /** Weiterleitung auf einen relativen Pfad innerhalb der App (PRG-Muster). */
    public static function redirect(string $relative = './', int $status = 303): never
    {
        if (preg_match('#^[a-z][a-z0-9+.\-]*:|^//#i', $relative)) {
            $relative = './';
        }
        self::noCache();
        header('Location: ' . $relative, true, $status);
        exit;
    }
}
