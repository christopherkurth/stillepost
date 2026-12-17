<?php
/**
 * StillePost – Systemseite (nur Administratoren)
 *
 * Unterseiten (?page=…, Navigation in der Sidebar):
 *   general    System & Updates: Updates · System, Cronjob & Sicherheit · Backup (Standard)
 *   design     globales Design
 *   branding   Seitentitel und Tagline der aktuellen Domain · zusätzliche Domains
 *   analytics  Webanalyse (Matomo) mit Site-IDs je Domain
 *
 * GET:  Seite (?page=branding&edit_domain=<host> füllt das Domain-Formular zum Bearbeiten vor)
 * Formulare leiten nach dem Speichern auf ihre Unterseite zurück (CSRF-Feld, Post/Redirect/Get):
 * POST: action=design         – globales Design speichern
 * POST: action=branding       – Seitentitel und Tagline (DE/EN) speichern: scope=domain für das Profil der
 *                               aufgerufenen Domain, scope=global für den Standard aller übrigen Domains
 * POST: action=matomo         – Webanalyse ein- oder ausschalten, URL, Site-IDs und Site-ID-Modus speichern
 * POST: action=domains_switch – zusätzliche Domains ein- oder ausschalten
 * POST: action=domain_save    – Domain-Profil anlegen / bearbeiten
 * POST: action=domain_delete  – Domain-Profil löschen
 * POST: action=check | install | restore | cleanup  (JSON, CSRF via X-CSRF-Token)
 *
 * public/updater.php bleibt aus Kompatibilitätsgründen bestehen (Lesezeichen, noch offene
 * Seiten älterer Versionen): GET leitet hierher weiter, POST wird direkt verarbeitet.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\Auth;
use StillePost\CleanupService;
use StillePost\CryptoAudit;
use StillePost\Csrf;
use StillePost\Http;
use StillePost\I18n;
use StillePost\Session;
use StillePost\Settings;
use StillePost\SystemInfo;
use StillePost\UpdateException;
use StillePost\Updater;
use StillePost\Version;
use StillePost\View;

Session::start();

$updater = new Updater();

$page = Http::query('page');
if (!in_array($page, ['general', 'design', 'branding', 'analytics'], true)) {
    $page = 'general';
}

// Formulare (kein JSON): action => [Hinweis, Unterseite]
$formActions = [
    'design'         => ['design', 'design'],
    'branding'       => ['branding', 'branding'],
    'domains_switch' => ['domains', 'branding'],
    'domain_save'    => ['domains', 'branding'],
    'domain_delete'  => ['domains', 'branding'],
    'matomo'         => ['matomo', 'analytics'],
];
$notices = ['design' => null, 'branding' => null, 'matomo' => null, 'domains' => null];
$brandingScope = Settings::domainProfile() !== null ? 'domain' : 'global'; // Formular, zu dem der Hinweis gehört
$brandingInput = null; // Eingaben nach Validierungsfehler erneut anzeigen
$matomoInput = null;
$domainInput = null;   // Domain-Formular (Bearbeiten oder nach Fehler)
$status = 200;
$postString = static fn (string $key): string => trim(Http::post($key));
$formAction = Http::isPost() ? Http::post('action') : '';
$isFormPost = isset($formActions[$formAction]);

// Seitentitel und Taglines aus dem Formular lesen und prüfen: [Name, Taglines, Fehler]
$readBranding = static function (): array {
    $name = Settings::normalizeAppName(Http::post('app_name'));
    $errors = Settings::isValidAppName($name) ? [] : [t('appname.error_invalid', ['max' => Settings::APP_NAME_MAX])];
    $taglines = [];
    foreach (Settings::TAGLINE_LANGS as $lang) {
        $taglines[$lang] = Settings::normalizeAppTagline(Http::post('app_tagline_' . $lang));
        if (!Settings::isValidAppTagline($taglines[$lang])) {
            $errors[] = t('appname.tagline_error_invalid_' . $lang, ['max' => Settings::APP_TAGLINE_MAX]);
        }
    }
    return [$name, $taglines, $errors];
};

if ($isFormPost) {
    Auth::requirePage(admin: true);
    [$noticeKey, $page] = $formActions[$formAction];
    if (!Csrf::check()) {
        $notices[$noticeKey] = ['type' => 'error', 'message' => t('error.csrf')];
        $status = 403;
    } elseif ($formAction === 'design') {
        $design = Http::post('design');
        if (!Settings::isValidDesign($design)) {
            $notices['design'] = ['type' => 'error', 'message' => t('design.error_invalid')];
            $status = 400;
        } else {
            Settings::setDesign($design);
            Http::redirect('system.php?page=design&design=saved');
        }
    } elseif ($formAction === 'branding') {
        $brandingScope = Http::post('scope') === 'domain' ? 'domain' : 'global';
        $profile = Settings::domainProfile();
        [$name, $taglines, $errors] = $readBranding();
        if ($brandingScope === 'domain' && $profile === null) { // inzwischen gelöscht oder ausgeschaltet
            $errors = [t('domains.error_not_found')];
            $brandingScope = 'global';
        } elseif ($errors !== []) {
            $brandingInput = ['app_name' => $name, 'app_tagline' => $taglines];
        }
        if ($errors !== []) {
            $notices['branding'] = ['type' => 'error', 'message' => implode("\n", $errors)];
            $status = 400;
        } else {
            if ($brandingScope === 'domain') {
                Settings::saveDomain(['app_name' => $name, 'app_tagline' => $taglines] + $profile, $profile['host']);
            } else {
                Settings::setBranding($name, $taglines);
            }
            Http::redirect('system.php?page=branding&branding=' . $brandingScope
                . ($brandingScope === 'global' && $profile !== null ? '#default-branding-card' : ''));
        }
    } elseif ($formAction === 'matomo' && Http::post('matomo_enabled') !== '1') {
        Settings::disableMatomo();
        Http::redirect('system.php?page=analytics&matomo=saved');
    } elseif ($formAction === 'matomo') {
        $rawUrl = $postString('matomo_url');
        $rawId = $postString('matomo_site_id');
        // Modus und Site-IDs je Domain zeigt das Formular nur mit zusätzlichen Domains, sonst bleiben sie unverändert
        $mode = Settings::domainsEnabled() ? Http::post('matomo_mode') : '';
        $perDomain = match ($mode) { 'domain' => true, 'shared' => false, default => null };
        $posted = $_POST['matomo_site_ids'] ?? null;
        $rawIds = $mode !== '' && is_array($posted)
            ? array_map(trim(...), array_filter(array_intersect_key($posted, Settings::domains()), is_string(...)))
            : [];
        $errors = [];
        if (Settings::normalizeMatomoUrl($rawUrl) === null) {
            $errors[] = t('matomo.error_url');
        }
        if (Settings::normalizeMatomoSiteId($rawId) === null) {
            $errors[] = t('matomo.error_site_id', ['max' => Settings::MATOMO_SITE_ID_MAX]);
        }
        foreach ($rawIds as $host => $id) {
            if (Settings::normalizeMatomoSiteId($id) === null) {
                $errors[] = t('matomo.error_site_id_host', ['host' => $host, 'max' => Settings::MATOMO_SITE_ID_MAX]);
            }
        }
        if ($errors !== []) {
            $notices['matomo'] = ['type' => 'error', 'message' => implode("\n", $errors)];
            $matomoInput = ['url' => $rawUrl, 'site_id' => $rawId, 'per_domain' => $perDomain, 'site_ids' => $rawIds];
            $status = 400;
        } else {
            Settings::setMatomo($rawUrl, $rawId, $perDomain, $rawIds);
            Http::redirect('system.php?page=analytics&matomo=saved');
        }
    } elseif ($formAction === 'domains_switch') {
        Settings::setDomainsEnabled(Http::post('domains_enabled') === '1');
        Http::redirect('system.php?page=branding&domains=switched#domains-card');
    } elseif (!Settings::domainsEnabled()) { // z. B. noch offene Seite von vor dem Ausschalten
        $notices['domains'] = ['type' => 'error', 'message' => t('domains.error_disabled')];
        $status = 409;
    } elseif ($formAction === 'domain_save') {
        $domains = Settings::domains();
        $originalHost = Settings::normalizeHost($postString('original_host'));
        $rawHost = $postString('host');
        $host = Settings::normalizeHost($rawHost);
        $designIn = $postString('design');
        [$name, $taglines, $brandingErrors] = $readBranding();

        $errors = [];
        if ($originalHost !== null && !isset($domains[$originalHost])) {
            $errors[] = t('domains.error_not_found');
            $originalHost = null;
        }
        if ($host === null) {
            $errors[] = t('domains.error_host');
        } elseif ($host !== $originalHost && isset($domains[$host])) {
            $errors[] = t('domains.error_duplicate', ['host' => $host]);
        } elseif ($originalHost === null && count($domains) >= Settings::DOMAINS_MAX) {
            $errors[] = t('domains.error_limit', ['max' => Settings::DOMAINS_MAX]);
        }
        if ($designIn !== '' && !Settings::isValidDesign($designIn)) {
            $errors[] = t('design.error_invalid');
        }
        array_push($errors, ...$brandingErrors);

        if ($errors === []) {
            try {
                Settings::saveDomain([
                    'host'        => $host,
                    'design'      => $designIn,
                    'app_name'    => $name,
                    'app_tagline' => $taglines,
                ], $originalHost);
                Http::redirect('system.php?page=branding&domains=saved&host=' . rawurlencode($host) . '#domains-card');
            } catch (\LengthException) {
                $errors[] = t('domains.error_limit', ['max' => Settings::DOMAINS_MAX]);
            }
        }
        $notices['domains'] = ['type' => 'error', 'message' => implode("\n", $errors)];
        $domainInput = [
            'original_host' => $originalHost,
            'host'          => $rawHost,
            'design'        => $designIn,
            'app_name'      => $name,
            'app_tagline'   => $taglines,
        ];
        $status = 400;
    } else { // domain_delete
        $host = Settings::normalizeHost($postString('host'));
        if ($host !== null && Settings::deleteDomain($host)) {
            Http::redirect('system.php?page=branding&domains=deleted&host=' . rawurlencode($host) . '#domains-card');
        }
        $notices['domains'] = ['type' => 'error', 'message' => t('domains.error_not_found')];
        $status = 404;
    }
} elseif (!Http::isPost()) {
    if (Http::query('design') === 'saved') {
        $notices['design'] = ['type' => 'success', 'message' => t('design.saved', [
            'design' => t('design.' . Settings::globalDesign() . '.name'),
        ])];
    } elseif (in_array(Http::query('branding'), ['domain', 'global'], true)) {
        $brandingScope = Http::query('branding') === 'domain' && Settings::domainProfile() !== null ? 'domain' : 'global';
        $notices['branding'] = ['type' => 'success', 'message' => t('appname.saved', [
            'name' => $brandingScope === 'domain' ? Settings::appName() : Settings::globalAppName(),
        ])];
    } elseif (Http::query('matomo') === 'saved') {
        $notices['matomo'] = match (true) {
            !Settings::matomoEnabled()   => ['type' => 'success', 'message' => t('matomo.saved_off')],
            Settings::matomo() === null  => ['type' => 'warning', 'message' => t('matomo.saved_incomplete')],
            default                      => ['type' => 'success', 'message' => t('matomo.saved_on')],
        };
    } elseif (Http::query('domains') === 'switched') {
        $notices['domains'] = ['type' => 'success', 'message' => t(Settings::domainsEnabled() ? 'domains.enabled_on' : 'domains.enabled_off')];
    } elseif (in_array(Http::query('domains'), ['saved', 'deleted'], true)) {
        $notices['domains'] = ['type' => 'success', 'message' => t('domains.' . Http::query('domains'), [
            'host' => Settings::normalizeHost(Http::query('host')) ?? '',
        ])];
    }
    // Bearbeiten: Formular mit dem gespeicherten Profil vorbefüllen
    $editHost = Settings::normalizeHost(Http::query('edit_domain'));
    $editProfile = $editHost !== null ? (Settings::domains()[$editHost] ?? null) : null;
    if ($editProfile !== null) {
        $domainInput = ['original_host' => $editProfile['host']] + $editProfile;
    }
}

if (Http::isPost() && !$isFormPost) {
    Auth::requireApi(admin: true);
    Csrf::requireValid();

    // Session freigeben, damit lange Updates andere Requests nicht blockieren
    session_write_close();

    try {
        switch (Http::post('action')) {
            case 'check':
                Http::json(['ok' => true] + $updater->check());
            case 'install':
                Http::json(['ok' => true] + $updater->install());
            case 'restore':
                Http::json(['ok' => true] + $updater->restore());
            case 'cleanup':
                $cleanup = new CleanupService();
                $status = $cleanup->run(CleanupService::TRIGGER_MANUAL);
                if ($status === null) {
                    Http::jsonError(t('cron.err.running'), 409);
                }
                Http::json([
                    'ok'     => true,
                    'status' => $status,
                    'html'   => View::partial('cron_status', ['cron' => $status]),
                ]);
            default:
                Http::jsonError(t('error.bad_request'), 400);
        }
    } catch (UpdateException $e) {
        Http::jsonError($e->getMessage(), 502);
    }
}

Auth::requirePage(admin: true);

$vars = [];
switch ($page) {
    case 'general':
        $cron = (new CleanupService())->status();
        $vars = [
            'pageScript' => 'updater.js',
            'configured' => $updater->isConfigured(),
            'version'    => Version::current(),
            'backup'     => $updater->latestBackup(),
            'cron'       => $cron,
            'php'        => SystemInfo::webPhp(),
            'cliPhp'     => SystemInfo::cliPhp($cron),
            'disk'       => SystemInfo::disk(),
            'audit'      => (new CryptoAudit())->run(),
        ];
        break;

    case 'design':
        $vars = [
            'design'  => Settings::globalDesign(),
            'designs' => Settings::DESIGNS,
            'notice'  => $notices['design'],
        ];
        break;

    case 'branding':
        $profile = Settings::domainProfile();
        $globalBranding = ['app_name' => Settings::globalAppName(), 'app_tagline' => Settings::globalTaglines()];
        $vars = [
            'currentHost'     => Settings::currentHost() ?? Http::host(),
            'profile'         => $profile,
            'domainBranding'  => $brandingScope === 'domain' && $brandingInput !== null ? $brandingInput : $profile,
            'globalBranding'  => $brandingScope === 'global' && $brandingInput !== null ? $brandingInput : $globalBranding,
            // Platzhalter: was gilt, wenn ein Feld leer bleibt
            'globalDefaults'  => ['app_name' => Settings::DEFAULT_APP_NAME, 'app_tagline' => [
                'de' => I18n::stringFor('de', 'app.tagline'),
                'en' => I18n::stringFor('en', 'app.tagline'),
            ]],
            'domainDefaults'  => $globalBranding,
            'brandingNotice'  => $notices['branding'],
            'brandingScope'   => $brandingScope,
            'design'          => Settings::globalDesign(),
            'designs'         => Settings::DESIGNS,
            'domainsEnabled'  => Settings::domainsEnabled(),
            'domains'         => Settings::domains(),
            'domainForm'      => $domainInput,
            'domainsNotice'   => $notices['domains'],
        ];
        break;

    case 'analytics':
        // Bis 26.12.15 war http:// erlaubt: alte Adresse anzeigen und erklären, warum Matomo jetzt aus ist
        $rejectedMatomoUrl = Settings::rejectedMatomoUrl();
        if ($rejectedMatomoUrl !== null && $matomoInput === null && Settings::matomoEnabled()) {
            $notices['matomo'] = ['type' => 'error', 'message' => t('matomo.error_url')];
        }
        $vars = [
            'matomoEnabled'   => $matomoInput !== null || Settings::matomoEnabled(),
            'matomoUrl'       => $matomoInput['url'] ?? $rejectedMatomoUrl ?? Settings::matomoUrl(),
            'matomoSiteId'    => $matomoInput['site_id'] ?? (string) (Settings::matomoSiteId() ?? ''),
            'matomoPerDomain' => $matomoInput['per_domain'] ?? Settings::matomoPerDomain(),
            'siteIds'         => ($matomoInput['site_ids'] ?? [])
                + array_map(static fn (array $p): string => (string) $p['matomo_site_id'], Settings::domains()),
            'domainsEnabled'  => Settings::domainsEnabled(),
            'currentHost'     => Settings::currentHost() ?? Http::host(),
            'matomoActive'    => Settings::matomo() !== null,
            'notice'          => $notices['matomo'],
        ];
        break;
}

View::render('system', $vars + [
    'title'      => t('system.page.' . $page) . ($page === 'general' ? '' : ' · ' . t('system.title')),
    'pageScript' => 'system.js',
    'sidebar'    => true,
    'systemPage' => $page,
], $status);
