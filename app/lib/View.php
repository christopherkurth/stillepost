<?php

declare(strict_types=1);

namespace StillePost;

/** Rendert Templates aus app/views/ innerhalb des Layouts. */
final class View
{
    private static ?string $nonce = null;

    /** CSP-Nonce für Inline-Scripts dieses Requests. */
    public static function nonce(): string
    {
        return self::$nonce ??= rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    }

    /**
     * @param array<string, mixed> $vars
     */
    public static function render(string $template, array $vars = [], int $status = 200): never
    {
        http_response_code($status);
        Http::noCache();
        header('Content-Type: text/html; charset=utf-8');

        $sessionActive = session_status() === PHP_SESSION_ACTIVE;
        $vars += [
            'title'      => null,
            'pageScript' => null,
            'user'       => $sessionActive ? Auth::user() : null,
            'csrf'       => $sessionActive ? Csrf::token() : '',
            'jsConfig'   => [],
            'sidebar'    => false, // App-Shell mit Sidebar (nur eingeloggte Ansichten)
            'sidebarNote' => null, // Besucher-Hinweis in der Sidebar (Standard: sidebar.e2e)
            'systemPage'  => null, // aktive Unterseite von system.php (Markierung in der Sidebar)
            'footerNote'  => null, // Footer-Hinweis (Standard: footer.e2e)
        ];
        // Webanalyse: auf allen öffentlichen Seiten (Login, Empfängerseite, „nicht gefunden“,
        // Fehlerseite), aber nie für eingeloggte Benutzer. Die CSP erlaubt den Matomo-Origin nur dann.
        $matomo = self::analytics($vars['user'], $sessionActive);
        $vars['matomoPixel'] = null;
        if ($matomo !== null) {
            Http::sendSecurityHeaders($matomo['origin']);
            $vars['matomoPixel'] = self::pixelUrl($matomo, $vars['title']);
        }

        $content = self::capture($template, $vars);
        echo self::capture('layout', $vars + ['content' => $content]);
        exit;
    }

    /**
     * Aktive Matomo-Konfiguration für diesen Request oder null.
     *
     * Kein Tracking, wenn ein Benutzer eingeloggt ist – und vorsichtshalber auch dann nicht,
     * wenn die Session (z. B. bei einem frühen Fehler) noch nicht gestartet ist, der Browser
     * aber ein Session- oder „Angemeldet bleiben“-Cookie mitschickt: Dann lässt sich ein Login nicht ausschließen.
     *
     * Site-ID und Titel-Präfix hängen vom aufgerufenen Hostnamen ab (Settings::matomo()).
     *
     * @return array{url: string, site_id: int, origin: string, prefix_title: bool}|null
     */
    private static function analytics(?array $user, bool $sessionActive): ?array
    {
        if ($user !== null || (!$sessionActive && (isset($_COOKIE[Session::NAME]) || RememberMe::hasCookie()))) {
            return null;
        }
        try {
            return Settings::matomo();
        } catch (\Throwable) {
            return null; // Einstellungen nicht verfügbar: ohne Tracking weiter
        }
    }

    /**
     * Adresse des Matomo-Zählpixels. Sie entsteht vollständig auf dem Server und enthält nur
     * Site-ID, Seitentitel und Origin + Pfad der Seite: keine Share- oder Drop-ID, keinen Referrer.
     * Den Schlüssel nach # kennt der Server ohnehin nicht.
     */
    private static function pixelUrl(array $matomo, ?string $title): string
    {
        $host = Http::host();
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
        $name = $title !== null ? $title . ' · ' . Settings::appName() : Settings::appName();
        return $matomo['url'] . '/matomo.php?' . http_build_query([
            'idsite'      => $matomo['site_id'],
            'rec'         => 1,
            'apiv'        => 1,
            'action_name' => ($matomo['prefix_title'] ? (Settings::currentHost() ?? $host) . ' / ' : '') . $name,
            'url'         => (Http::isHttps() ? 'https://' : 'http://') . $host . Http::basePath()
                . ($script === 'index.php' ? '' : $script),
            'rand'        => bin2hex(random_bytes(8)),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Template ohne Layout rendern (z. B. für HTML-Fragmente in JSON-Antworten).
     *
     * @param array<string, mixed> $vars
     */
    public static function partial(string $template, array $vars = []): string
    {
        return self::capture($template, $vars);
    }

    private static function capture(string $template, array $vars): string
    {
        if (!preg_match('/^[a-z0-9_-]+$/D', $template)) {
            throw new \InvalidArgumentException('Invalid template name.');
        }
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require KS_APP . '/views/' . $template . '.php';
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }
}
