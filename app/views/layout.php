<?php
/**
 * Basis-Layout.
 *
 * Alle Seiten nutzen dieselbe App-Shell: feste Sidebar links (Desktop >= 960px, 250px)
 * bzw. obere Leiste mit Menü-Button und Sidebar als Drawer (Mobile).
 *   App-Modus (eingeloggt, $sidebar = true): Navigation Dashboard · Etwas teilen · Etwas empfangen · System
 *     (Admin; Unterseiten nur aufgeklappt, solange man sich in System befindet),
 *     unten Umschalter, Benutzer mit „Abmelden“ und Version.
 *   Besucher-Modus (Login, Empfängerseite, Fehlerseite): nur Marke, ruhiger Hinweis und unten
 *     Umschalter + Version – ohne interne Links, Benutzername oder Abmelden, auch wenn der
 *     Absender selbst eingeloggt seinen Link öffnet.
 * Das wirksame Design (Settings::design(): Domain-Profil des aufgerufenen Hostnamens, sonst
 * globaler Standard) steht als data-design auf <html>.
 * Der App-Name (Settings::appName()) erscheint im <title> und in der Sidebar-Marke,
 * darunter die Tagline in der aktiven Sprache (Settings::appTagline(), sonst Standard app.tagline).
 * Matomo nur als Zählpixel und nur, wenn $matomoPixel gesetzt ist (öffentliche Seiten, nicht
 * angemeldet; siehe View::render()). Es läuft kein fremdes Script: Diese Seiten
 * verarbeiten Schlüssel, Passwörter und Klartext.
 * Die Import-Map muss vor dem ersten Modul-Script stehen (Cache-Busting, siehe import_map()).
 *
 * @var string      $content
 * @var string|null $title
 * @var string|string[]|null $pageScript  Skript(e) aus assets/js/
 * @var string|null $sidebarNote Besucher-Hinweis, falls sidebar.e2e nicht zutrifft (Drop-Links ohne Passwort)
 * @var string|null $footerNote  Footer-Hinweis, falls footer.e2e nicht zutrifft
 * @var array|null  $user
 * @var string      $csrf
 * @var array       $jsConfig
 * @var bool        $sidebar  App-Modus (Dashboard, Etwas teilen, Etwas empfangen, System); sonst Besucher-Modus
 * @var string|null $systemPage  aktive Unterseite von system.php
 * @var string|null $matomoPixel  von View::render() gesetzt: URL des Zählpixels oder null (kein Tracking)
 */

use StillePost\Http;
use StillePost\I18n;
use StillePost\Settings;
use StillePost\Version;
use StillePost\View;

$appName = Settings::appName(); // Domain-Profil bzw. global (storage/settings.json), Standard „StillePost“
$appTagline = Settings::appTagline();
if ($appTagline === '') {
    $appTagline = t('app.tagline');
}
$lang = I18n::htmlLang();
$langChoice = I18n::switcherLang();
$nonce = View::nonce();
$current = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$design = Settings::design();
// Browser-UI-Farbe (Light/Dark) und vorzuladende Schriften je Design
$designMeta = [
    'classic'      => ['light' => '#F5F6F8', 'dark' => '#0F1115', 'fonts' => []],
    'ember'        => ['light' => '#FAFAF9', 'dark' => '#141210', 'fonts' => ['source-sans-3-400-latin.woff2', 'playfair-display-700-latin.woff2']],
    'scandinavian' => ['light' => '#FFFFFF', 'dark' => '#0A0A0A', 'fonts' => ['inter-variable-latin.woff2']],
][$design];
$brandLogo = '<svg class="brand__logo" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
    . '<rect x="4" y="10" width="16" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15.5" r="1.6"/></svg>';
// App-Modus: eingeloggte Ansicht mit Navigation und Benutzer; sonst Besucher-Modus
$appMode = $sidebar && $user !== null;
$navItems = [];
if ($appMode) {
    $navItems[] = ['href' => './', 'file' => 'index.php', 'label' => t('nav.dashboard'),
        'icon' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>'];
    $navItems[] = ['href' => 'create.php', 'file' => 'create.php', 'label' => t('nav.new_share'),
        'icon' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>'];
    $navItems[] = ['href' => 'drop-create.php', 'file' => 'drop-create.php', 'label' => t('nav.new_drop'),
        'icon' => '<path d="M12 3v10M8 9l4 4 4-4"/><path d="M3 14v4a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-4"/>'];
    if ($user['is_admin']) {
        $navItems[] = ['href' => 'system.php', 'file' => 'system.php', 'label' => t('nav.system'),
            'icon' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
            'children' => [
                'general'   => 'system.php',
                'design'    => 'system.php?page=design',
                'branding'  => 'system.php?page=branding',
                'analytics' => 'system.php?page=analytics',
            ]];
    }
}
$themes = [
    'system' => ['label' => t('theme.system'), 'icon' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>'],
    'light'  => ['label' => t('theme.light'),  'icon' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>'],
    'dark'   => ['label' => t('theme.dark'),   'icon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>'],
];
$config = $jsConfig + [
    'csrf'       => $csrf,
    'basePath'   => Http::basePath(),
    'lang'       => $lang,       // BCP 47 für Intl (de | en)
    'langChoice' => $langChoice, // Auswahl im Umschalter (de | en)
    'version'    => Version::current(),
];
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" data-design="<?= e($design) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title !== null ? $title . ' · ' . $appName : $appName) ?></title>
    <script nonce="<?= e($nonce) ?>">
        (function () {
            try {
                var t = localStorage.getItem('ks-theme');
                if (t === 'light' || t === 'dark') document.documentElement.setAttribute('data-theme', t);
            } catch (e) {}
        })();
    </script>
    <meta name="theme-color" content="<?= e($designMeta['light']) ?>" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="<?= e($designMeta['dark']) ?>" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
    <?php /* Lokale Webfonts des aktiven Designs vorladen (gleiche URL wie im CSS, ohne ?v=, sonst doppelter Download) */ ?>
    <?php foreach ($designMeta['fonts'] as $font): ?>
    <link rel="preload" href="assets/fonts/<?= e($font) ?>" as="font" type="font/woff2" crossorigin>
    <?php endforeach; ?>
    <?php /* Nur das aktive Design laden; alle Selektoren sind unter [data-design="…"] gekapselt */ ?>
    <link rel="stylesheet" href="<?= e(asset('css/design-' . $design . '.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script type="application/json" id="ks-config"><?= json_script($config) ?></script>
    <script type="application/json" id="ks-i18n"><?= json_script(I18n::forJs()) ?></script>
    <script type="importmap" nonce="<?= e($nonce) ?>"><?= json_script(import_map()) ?></script>
    <script type="module" src="<?= e(asset('js/main.js')) ?>"></script>
<?php foreach ((array) $pageScript as $script): ?>
    <script type="module" src="<?= e(asset('js/' . $script)) ?>"></script>
<?php endforeach; ?>
</head>
<body>
<a class="skip-link" href="#main"><?= e(t('skip.content')) ?></a>
<?php
// Marke: im App-Modus Link zum Dashboard, im Besucher-Modus ohne Link (keine internen Links)
$brand = static function (bool $tagline) use ($appMode, $appName, $appTagline, $brandLogo): string {
    $text = '<span class="brand__text"><span class="brand__name">' . e($appName) . '</span>'
        . ($tagline ? '<span class="brand__tagline">' . e($appTagline) . '</span>' : '') . '</span>';
    return $appMode
        ? '<a class="brand" href="./">' . $brandLogo . $text . '</a>'
        : '<span class="brand">' . $brandLogo . $text . '</span>';
};
// Theme- und Sprachumschalter (Sidebar-Footer)
$switchers = static function () use ($themes, $langChoice): void { ?>
            <div class="segmented" role="group" aria-label="<?= e(t('theme.label')) ?>" data-theme-switcher>
                <?php foreach ($themes as $value => $theme): ?>
                    <button type="button" class="segmented__btn" data-theme-choice="<?= e($value) ?>"
                            aria-pressed="<?= $value === 'system' ? 'true' : 'false' ?>" title="<?= e($theme['label']) ?>">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $theme['icon'] ?></svg>
                        <span class="visually-hidden"><?= e($theme['label']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="segmented" role="group" aria-label="<?= e(t('lang.label')) ?>">
                <?php foreach (I18n::LANGS as $code): ?>
                    <button type="button" class="segmented__btn segmented__btn--text" data-lang="<?= e($code) ?>"
                            lang="<?= e($code) ?>"
                            title="<?= e(t('lang.' . $code . '_title')) ?>"
                            aria-pressed="<?= $code === $langChoice ? 'true' : 'false' ?>">
                        <?= e(t('lang.' . $code)) ?>
                    </button>
                <?php endforeach; ?>
            </div>
<?php }; ?>
<div class="app-shell<?= $appMode ? '' : ' app-shell--visitor' ?>">
    <div class="sidebar" id="sidebar" data-sidebar>
        <div class="sidebar__head">
            <?= $brand(true) ?>
            <button type="button" class="icon-btn sidebar__close" data-sidebar-close aria-controls="sidebar">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>
                <span class="visually-hidden"><?= e(t('nav.menu_close')) ?></span>
            </button>
        </div>

<?php if ($appMode): ?>
        <nav class="sidebar__nav" aria-label="<?= e(t('nav.main')) ?>">
            <ul class="sidebar__list">
                <?php foreach ($navItems as $item): ?>
                    <?php /* Unterseiten nur im aktiven Bereich ausgeben, sonst steht dort nur der Oberpunkt */ ?>
                    <?php $active = $current === $item['file']; $children = $active ? ($item['children'] ?? []) : []; ?>
                    <li>
                        <?php /* Mit Unterseiten trägt die aktive Unterseite aria-current, der Oberpunkt nur die Farbe */ ?>
                        <a class="sidebar__link<?= $children ? ' sidebar__link--parent' : '' ?>" href="<?= e($item['href']) ?>" <?= $active && !$children ? 'aria-current="page"' : '' ?>>
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $item['icon'] ?></svg>
                            <span><?= e($item['label']) ?></span>
                        </a>
                        <?php if ($children): ?>
                            <ul class="sidebar__list sidebar__sublist" aria-label="<?= e($item['label']) ?>">
                                <?php foreach ($children as $page => $href): ?>
                                    <li>
                                        <a class="sidebar__link sidebar__sublink" href="<?= e($href) ?>" <?= $systemPage === $page ? 'aria-current="page"' : '' ?>><?= e(t('system.page.' . $page)) ?></a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
<?php else: ?>
        <?php /* Besucher-Modus: ruhiger Bereich ohne interne Links */ ?>
        <div class="sidebar__calm">
            <p class="sidebar__note">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg>
                <span><?= e($sidebarNote ?? t('sidebar.e2e')) ?></span>
            </p>
        </div>
<?php endif; ?>

        <div class="sidebar__foot">
            <div class="sidebar__controls">
<?php $switchers(); ?>
            </div>
<?php if ($appMode): ?>
            <form method="post" action="logout.php" class="sidebar__user">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <span class="user-badge" title="<?= e(t('nav.signed_in_as', ['name' => $user['display_name']])) ?>">
                    <?= e($user['display_name']) ?>
                </span>
                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('nav.logout')) ?></button>
            </form>
<?php endif; ?>
            <p class="sidebar__version"><?= e(t('footer.version', ['version' => Version::current()])) ?></p>
        </div>
    </div>
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <div class="app-main" data-sidebar-inert>
        <header class="topbar">
            <?= $brand(false) ?>
            <button type="button" class="icon-btn" data-sidebar-open aria-controls="sidebar" aria-expanded="false">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                <span class="visually-hidden"><?= e(t('nav.menu_open')) ?></span>
            </button>
        </header>

        <main id="main" class="container">
<?= $content ?>
        </main>

        <footer class="site-footer">
            <div class="container site-footer__inner">
                <span><?= e($footerNote ?? t('footer.e2e')) ?></span>
                <?php /* Übersetzung escapen, erst danach den Link für {link} einsetzen */ ?>
                <span class="site-footer__credit"><?= str_replace('{link}',
                    '<a href="https://christopherkurth.com" target="_blank" rel="noopener noreferrer">Christopher Kurth</a>',
                    e(t('footer.made_with'))) ?></span>
            </div>
        </footer>
    </div>
</div>
<?php if ($matomoPixel !== null): ?>
<img src="<?= e($matomoPixel) ?>" alt="" width="1" height="1" referrerpolicy="no-referrer" hidden>
<?php endif; ?>
</body>
</html>
