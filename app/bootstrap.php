<?php
/**
 * StillePost – Bootstrap
 *
 * Wird von allen Einstiegspunkten (public/*.php, cron/*.php) eingebunden.
 */

declare(strict_types=1);

use StillePost\Config;
use StillePost\Http;
use StillePost\I18n;
use StillePost\SetupException;
use StillePost\Settings;
use StillePost\View;

define('KS_ROOT', dirname(__DIR__));
define('KS_APP', __DIR__);
define('KS_STORAGE', KS_ROOT . '/storage');

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('StillePost requires PHP 8.2 or newer.');
}

ini_set('default_charset', 'UTF-8');
ini_set('display_errors', '0');
// Stacktraces im Error-Log ohne Argumente: Passwörter und Tokens dürfen dort nie stehen
ini_set('zend.exception_ignore_args', '1');
error_reporting(E_ALL);

// Minimaler PSR-4-Autoloader: StillePost\Foo -> app/lib/Foo.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'StillePost\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = KS_APP . '/lib/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require KS_APP . '/helpers.php';

// Warnungen/Notices als Exceptions behandeln (respektiert den @-Operator). Deprecations nur ins
// Error-Log: Ein PHP-Wechsel beim Hoster darf die App nicht lahmlegen.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        error_log("[StillePost] Deprecated: {$message} in {$file}:{$line}");
        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    error_log('[StillePost] ' . $e);

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }

    $isSetup = $e instanceof SetupException;
    $message = $isSetup || Config::get('debug', false)
        ? $e->getMessage()
        : I18n::t('error.generic');

    if (!headers_sent()) {
        http_response_code($isSetup ? 503 : 500);
        Http::noCache();
    }

    if (Http::wantsJson()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $title = $isSetup ? I18n::t('setup.title') : I18n::t('error.title');

    // Bevorzugt im gemeinsamen Layout (Sidebar im Besucher-Modus). Scheitert das Rendern
    // (z. B. fehlerhafte Konfiguration), bleibt die schlichte Seite darunter als Rückfall.
    if (!headers_sent()) {
        try {
            View::render('error', ['title' => $title, 'message' => $message], $isSetup ? 503 : 500);
        } catch (Throwable $renderError) {
            error_log('[StillePost] Error page: ' . $renderError);
        }
    }

    // Design und Name des aufgerufenen Hostnamens (Domain-Profil), sonst global
    try {
        $design = Settings::design();
        $appName = Settings::appName();
    } catch (Throwable) {
        $design = Settings::DEFAULT_DESIGN;
        $appName = Settings::DEFAULT_APP_NAME;
    }
    echo '<!DOCTYPE html><html lang="' . e(I18n::htmlLang()) . '" data-design="' . e($design) . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="color-scheme" content="light dark">'
        . '<title>' . e($title . ' · ' . $appName) . '</title>'
        . '<link rel="stylesheet" href="assets/css/design-' . e($design) . '.css"></head>'
        . '<body><main class="container container--narrow"><div class="card">'
        . '<h1>' . e($title) . '</h1><p class="pre-line">' . e($message) . '</p>'
        . '</div></main></body></html>';
    exit;
});

// Domain-Profile (Multi-Domain-Betrieb): Settings löst den Hostnamen des Requests bei Bedarf
// selbst auf (Http::requestHostname()) – Design, App-Name, Tagline und Matomo-Site-ID gelten
// dann pro Domain. Share-Links sind an keine Domain gebunden.

// Sprache zuerst, damit auch Setup-Fehler übersetzt werden
I18n::init();

Config::load();
date_default_timezone_set((string) Config::get('timezone', 'Europe/Zurich'));

if (Config::get('debug', false) && PHP_SAPI !== 'cli') {
    ini_set('display_errors', '1');
}

if (PHP_SAPI !== 'cli') {
    Http::enforceHttps();
    Http::sendSecurityHeaders();
}
