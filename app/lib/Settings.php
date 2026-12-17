<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Laufzeit-Einstellungen, die Administratoren in der Oberfläche ändern
 * (im Gegensatz zu config/config.php). Gespeichert in storage/settings.json.
 *
 * Globale Standardwerte: Design, Seitentitel / App-Name, mehrsprachige Tagline ({de, en})
 * und Matomo-Webanalyse. Dazu Domain-Profile (`domains`, indiziert nach Hostname), die für
 * Requests über diesen Hostnamen Design, App-Name, Tagline und – im Modus „Eigene Site-ID pro
 * Domain“ – die Matomo-Site-ID überschreiben (Multi-Domain-Betrieb, ab 26.12.13).
 *
 * Schalter ab 26.12.19: domains_enabled und matomo_enabled. Fehlen sie, gilt die Funktion als aktiv,
 * sobald sie bereits eingerichtet ist (Bestand), sonst als aus. Ausschalten löscht keine Daten.
 *
 * drop_master_enabled und drop_team_* (nur 26.12.14, globales Master-Passwort) werden ignoriert:
 * Jeder Drop enthält sein eigenes Schlüsselmaterial, siehe DropStore. Ebenso link_id_length und
 * link_id_groups (nur 26.12.19).
 *
 * github_owner, github_repo und github_token (optional, nur von Hand einzutragen) überschreiben die
 * Quelle des Self-Updaters, siehe Updater::source().
 *
 * design(), appName(), appTagline() und matomo() liefern die für den aktuellen Request
 * wirksamen Werte (Domain-Profil vor globalem Standard); global*() nur die globalen.
 */
final class Settings
{
    /** Verfügbare Design-Systeme (Reihenfolge = Anzeige auf der Systemseite). */
    public const DESIGNS = ['scandinavian', 'ember', 'classic'];

    /** Standard, solange keine Auswahl gespeichert ist (z. B. bei Neuinstallationen). */
    public const DEFAULT_DESIGN = 'scandinavian';

    /** Standard-App-Name, solange keiner gespeichert ist (oder der gespeicherte leer ist). */
    public const DEFAULT_APP_NAME = 'StillePost';

    /** Maximale Länge des App-Namens (Zeichen). */
    public const APP_NAME_MAX = 60;

    /** Maximale Länge der Tagline je Sprache (Zeichen). */
    public const APP_TAGLINE_MAX = 100;

    /** Sprachen der Tagline (wie im Sprachumschalter). */
    public const TAGLINE_LANGS = ['de', 'en'];

    /** Maximale Länge der Matomo-URL (Zeichen). */
    public const MATOMO_URL_MAX = 255;

    /** Größte erlaubte Matomo-Site-ID. */
    public const MATOMO_SITE_ID_MAX = 999999;

    /** Höchstzahl an Domain-Profilen. */
    public const DOMAINS_MAX = 50;

    /** Maximale Länge eines Hostnamens (RFC 1035). */
    public const HOST_MAX = 253;

    private static ?array $cache = null;
    private static ?string $host = null;
    private static bool $hostResolved = false;

    public static function path(): string
    {
        return KS_STORAGE . '/settings.json';
    }

    // ------------------------------------------------------------------
    // Hostname / Domain-Profile
    // ------------------------------------------------------------------

    /**
     * Hostname bereinigen und prüfen: Kleinschreibung, ohne Protokoll, Pfad, Query, Port und
     * abschließenden Punkt. Erlaubt nur Labels aus a–z, 0–9 und Bindestrich (nicht am Rand),
     * getrennt durch Punkte, insgesamt höchstens 253 Zeichen. null = leer oder ungültig.
     */
    public static function normalizeHost(mixed $host): ?string
    {
        if (!is_string($host)) {
            return null;
        }
        $host = strtolower(trim($host));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.\-]*://#', '', $host);
        $host = preg_split('#[/?\#]#', $host, 2)[0];
        $host = rtrim((string) preg_replace('/:\d{1,5}$/', '', $host), '.');
        if ($host === '' || strlen($host) > self::HOST_MAX
            || !preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/D', $host)
        ) {
            return null;
        }
        return $host;
    }

    /** Hostname des aktuellen Requests (validiert) oder null (CLI, fehlender/ungültiger Host-Header). */
    public static function currentHost(): ?string
    {
        if (!self::$hostResolved) {
            self::$host = PHP_SAPI === 'cli' ? null : Http::requestHostname();
            self::$hostResolved = true;
        }
        return self::$host;
    }

    /** Hostnamen für diesen Prozess festlegen (Skripte, Tests). null = kein Domain-Profil. */
    public static function useHost(?string $host): void
    {
        self::$host = $host === null ? null : self::normalizeHost($host);
        self::$hostResolved = true;
    }

    /**
     * Alle gültigen Domain-Profile, nach Hostname sortiert.
     *
     * @return array<string, array{host: string, design: string, app_name: string,
     *     app_tagline: array{de: string, en: string}, matomo_site_id: int|null}>
     */
    public static function domains(): array
    {
        $raw = self::all()['domains'] ?? [];
        $out = [];
        if (is_array($raw)) {
            foreach ($raw as $key => $profile) {
                $profile = self::normalizeProfile($profile, is_string($key) ? $key : '');
                if ($profile !== null) {
                    $out[$profile['host']] = $profile;
                }
            }
        }
        ksort($out, SORT_STRING);
        return $out;
    }

    /** Schalter „Zusätzliche Domains“. */
    public static function domainsEnabled(): bool
    {
        $enabled = self::all()['domains_enabled'] ?? null;
        return is_bool($enabled) ? $enabled : !empty(self::all()['domains']);
    }

    public static function setDomainsEnabled(bool $enabled): void
    {
        self::store(['domains_enabled' => $enabled]);
    }

    /** Domain-Profile, sofern eingeschaltet, sonst []. */
    public static function activeDomains(): array
    {
        return self::domainsEnabled() ? self::domains() : [];
    }

    /** Wirksames Profil des aktuellen Hostnamens oder null. */
    public static function domainProfile(): ?array
    {
        $host = self::currentHost();
        return $host !== null ? (self::activeDomains()[$host] ?? null) : null;
    }

    /**
     * Domain-Profil speichern (bereits validiert, siehe system.php). Mit $originalHost wird ein
     * bestehendes Profil ersetzt – auch bei geändertem Hostnamen. Dessen Matomo-Site-ID bleibt
     * erhalten, sie wird nur über setMatomo() geändert.
     *
     * @param array{host: string, design: string, app_name: string, app_tagline: array} $profile
     */
    public static function saveDomain(array $profile, ?string $originalHost = null): void
    {
        $profile = self::normalizeProfile($profile, '');
        if ($profile === null) {
            throw new \InvalidArgumentException('Invalid domain profile');
        }
        self::$cache = JsonFile::update(self::path(), static function (?array $current) use ($profile, $originalHost): array {
            $current ??= [];
            $domains = is_array($current['domains'] ?? null) ? $current['domains'] : [];
            if ($originalHost !== null) {
                $profile['matomo_site_id'] = self::normalizeProfile($domains[$originalHost] ?? null, $originalHost)['matomo_site_id'] ?? null;
                unset($domains[$originalHost]);
            }
            if (!isset($domains[$profile['host']]) && count($domains) >= self::DOMAINS_MAX) {
                throw new \LengthException('Too many domain profiles');
            }
            $domains[$profile['host']] = $profile;
            ksort($domains, SORT_STRING);
            $current['domains'] = $domains;
            $current['updated_at'] = time();
            return $current;
        });
    }

    /** Domain-Profil löschen. false, wenn es nicht existiert. */
    public static function deleteDomain(string $host): bool
    {
        $host = self::normalizeHost($host);
        if ($host === null || !isset(self::domains()[$host])) {
            return false;
        }
        self::$cache = JsonFile::update(self::path(), static function (?array $current) use ($host): array {
            $current ??= [];
            $domains = is_array($current['domains'] ?? null) ? $current['domains'] : [];
            unset($domains[$host]);
            // Das letzte Profil zu löschen schaltet die Funktion nicht ab
            $current['domains_enabled'] ??= true;
            if ($domains === []) {
                unset($current['domains']);
            } else {
                $current['domains'] = $domains;
            }
            $current['updated_at'] = time();
            return $current;
        });
        return true;
    }

    private static function normalizeProfile(mixed $profile, string $key): ?array
    {
        if (!is_array($profile)) {
            return null;
        }
        $host = self::normalizeHost($profile['host'] ?? $key);
        if ($host === null) {
            return null;
        }
        $design = $profile['design'] ?? '';
        $name = self::normalizeAppName($profile['app_name'] ?? '');
        $siteId = self::normalizeMatomoSiteId($profile['matomo_site_id'] ?? '');
        return [
            'host'           => $host,
            'design'         => self::isValidDesign($design) ? $design : '',
            'app_name'       => self::isValidAppName($name) ? $name : '',
            'app_tagline'    => self::normalizeTaglines($profile['app_tagline'] ?? []),
            'matomo_site_id' => is_int($siteId) ? $siteId : null,
        ];
    }

    // ------------------------------------------------------------------
    // Design
    // ------------------------------------------------------------------

    public static function isValidDesign(mixed $design): bool
    {
        return is_string($design) && in_array($design, self::DESIGNS, true);
    }

    /** Wirksames Design: Domain-Profil, sonst globaler Standard. */
    public static function design(): string
    {
        $design = self::domainProfile()['design'] ?? '';
        return $design !== '' ? $design : self::globalDesign();
    }

    /** Globales Design – bei fehlender oder ungültiger Datei der Standard. */
    public static function globalDesign(): string
    {
        $design = self::all()['design'] ?? null;
        return self::isValidDesign($design) ? $design : self::DEFAULT_DESIGN;
    }

    public static function setDesign(string $design): void
    {
        if (!self::isValidDesign($design)) {
            throw new \InvalidArgumentException('Unknown design: ' . $design);
        }
        self::$cache = JsonFile::update(self::path(), static function (?array $current) use ($design): array {
            $current ??= [];
            $current['design'] = $design;
            $current['updated_at'] = time();
            return $current;
        });
    }

    // ------------------------------------------------------------------
    // App-Name und Tagline
    // ------------------------------------------------------------------

    /** Bereinigt einen eingegebenen App-Namen: Steuerzeichen raus, Leerraum zusammenfassen, trimmen. */
    public static function normalizeAppName(mixed $name): string
    {
        if (!is_string($name)) {
            return '';
        }
        $name = (string) preg_replace('/[\p{C}]+/u', ' ', $name);
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    public static function isValidAppName(string $name): bool
    {
        // Zeichen statt Bytes zählen, ohne mbstring vorauszusetzen (false = ungültiges UTF-8)
        $length = preg_match_all('/./us', $name);
        return $length !== false && $length <= self::APP_NAME_MAX;
    }

    /** Wirksamer App-Name: Domain-Profil, sonst globaler Name. */
    public static function appName(): string
    {
        $name = self::domainProfile()['app_name'] ?? '';
        return $name !== '' ? $name : self::globalAppName();
    }

    /** Globaler App-Name, sonst Standard („StillePost“). */
    public static function globalAppName(): string
    {
        $name = self::normalizeAppName(self::all()['app_name'] ?? '');
        return $name !== '' && self::isValidAppName($name) ? $name : self::DEFAULT_APP_NAME;
    }

    /** Tagline-Eingabe bereinigen (wie den App-Namen). */
    public static function normalizeAppTagline(mixed $tagline): string
    {
        return self::normalizeAppName($tagline);
    }

    public static function isValidAppTagline(string $tagline): bool
    {
        $length = preg_match_all('/./us', $tagline);
        return $length !== false && $length <= self::APP_TAGLINE_MAX;
    }

    /**
     * Gespeicherte Tagline in die Form {de, en} bringen. Ein einzelner String (Format bis
     * 26.12.12) gilt abwärtskompatibel für beide Sprachen; ungültige Werte werden ''.
     *
     * @return array{de: string, en: string}
     */
    public static function normalizeTaglines(mixed $value): array
    {
        $out = array_fill_keys(self::TAGLINE_LANGS, '');
        foreach (self::TAGLINE_LANGS as $lang) {
            $tagline = self::normalizeAppTagline(is_array($value) ? ($value[$lang] ?? '') : $value);
            $out[$lang] = self::isValidAppTagline($tagline) ? $tagline : '';
        }
        return $out;
    }

    /** Sprache der Tagline für die aktive Oberfläche: de (auch de_formal) | en. */
    public static function taglineLang(): string
    {
        return I18n::isGerman() ? 'de' : 'en';
    }

    /**
     * Wirksame Tagline in der aktiven Sprache: Domain-Profil, sonst global, sonst ''
     * (dann gilt der übersetzte Standard app.tagline aus den Sprachdateien).
     */
    public static function appTagline(): string
    {
        $lang = self::taglineLang();
        $tagline = self::domainProfile()['app_tagline'][$lang] ?? '';
        return $tagline !== '' ? $tagline : self::globalTaglines()[$lang];
    }

    /** @return array{de: string, en: string} Globale Taglines ('' = übersetzter Standard). */
    public static function globalTaglines(): array
    {
        return self::normalizeTaglines(self::all()['app_tagline'] ?? '');
    }

    /**
     * Globalen App-Namen und Tagline je Sprache gemeinsam speichern. Leerer Name setzt auf den
     * Standard zurück, leere Taglines auf den übersetzten Standard-Untertitel.
     *
     * @param array<string, string> $taglines ['de' => …, 'en' => …]
     */
    public static function setBranding(string $name, array $taglines): void
    {
        $name = self::normalizeAppName($name);
        if (!self::isValidAppName($name)) {
            throw new \InvalidArgumentException('Invalid app name');
        }
        $clean = [];
        foreach (self::TAGLINE_LANGS as $lang) {
            $clean[$lang] = self::normalizeAppTagline($taglines[$lang] ?? '');
            if (!self::isValidAppTagline($clean[$lang])) {
                throw new \InvalidArgumentException('Invalid app tagline');
            }
        }
        self::$cache = JsonFile::update(self::path(), static function (?array $current) use ($name, $clean): array {
            $current ??= [];
            if ($name === '' || $name === self::DEFAULT_APP_NAME) {
                unset($current['app_name']);
            } else {
                $current['app_name'] = $name;
            }
            if (implode('', $clean) === '') {
                unset($current['app_tagline']);
            } else {
                $current['app_tagline'] = $clean;
            }
            $current['updated_at'] = time();
            return $current;
        });
    }

    // ------------------------------------------------------------------
    // Matomo
    // ------------------------------------------------------------------

    /** Schalter „Webanalyse (Matomo)“. */
    public static function matomoEnabled(): bool
    {
        $enabled = self::all()['matomo_enabled'] ?? null;
        if (is_bool($enabled)) {
            return $enabled;
        }
        if (($url = self::all()['matomo_url'] ?? '') === '' || !is_string($url)) {
            return false;
        }
        // Im Modus „Eigene Site-ID pro Domain“ genügt eine Site-ID in einem Domain-Profil
        return self::matomoSiteId() !== null
            || (self::matomoPerDomain() && array_filter(array_column(self::domains(), 'matomo_site_id')) !== []);
    }

    /** Ausschalten; URL und Site-ID bleiben gespeichert. Einschalten: setMatomo(). */
    public static function disableMatomo(): void
    {
        self::store(['matomo_enabled' => false]);
    }

    /**
     * Matomo-URL bereinigen und prüfen: nur https, mit Host, ohne Zugangsdaten, Query oder
     * Fragment; abschließende Slashes werden entfernt. '' = leer, null = ungültig.
     */
    public static function normalizeMatomoUrl(mixed $url): ?string
    {
        if (!is_string($url)) {
            return null;
        }
        $url = rtrim(trim($url), '/');
        if ($url === '') {
            return '';
        }
        if (strlen($url) > self::MATOMO_URL_MAX
            || !preg_match('#^https://[A-Za-z0-9.\-\[\]:]+(/[A-Za-z0-9._~\-/%]*)?$#D', $url)
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['host'] ?? '') === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
        ) {
            return null;
        }
        return $url;
    }

    /** Site-ID prüfen: positive Ganzzahl. '' = leer, null = ungültig. */
    public static function normalizeMatomoSiteId(mixed $id): int|string|null
    {
        if (is_int($id)) {
            return $id >= 1 && $id <= self::MATOMO_SITE_ID_MAX ? $id : null;
        }
        if ($id === null) {
            return '';
        }
        if (!is_string($id)) {
            return null;
        }
        $id = trim($id);
        if ($id === '') {
            return '';
        }
        if (!preg_match('/^[1-9][0-9]{0,5}$/D', $id)) {
            return null;
        }
        return (int) $id;
    }

    /** Gespeicherte Matomo-URL ('' wenn nicht gesetzt oder ungültig). */
    public static function matomoUrl(): string
    {
        return self::normalizeMatomoUrl(self::all()['matomo_url'] ?? '') ?? '';
    }

    /** Gespeicherte, aber nicht mehr gültige Matomo-URL (http:// war bis 26.12.15 erlaubt), sonst null. */
    public static function rejectedMatomoUrl(): ?string
    {
        $url = self::all()['matomo_url'] ?? '';
        return is_string($url) && self::normalizeMatomoUrl($url) === null ? $url : null;
    }

    /** Globale Matomo-Site-ID (null wenn nicht gesetzt). */
    public static function matomoSiteId(): ?int
    {
        $id = self::normalizeMatomoSiteId(self::all()['matomo_site_id'] ?? '');
        return is_int($id) ? $id : null;
    }

    /**
     * Gewählter Modus „Eigene Site-ID pro Domain“ (Standard: aus = gemeinsame Site-ID).
     * Wirksam nur, solange zusätzliche Domains eingeschaltet sind, siehe matomo().
     */
    public static function matomoPerDomain(): bool
    {
        return (self::all()['matomo_per_domain_id'] ?? false) === true;
    }

    /**
     * Wirksame Matomo-Konfiguration für diesen Request – nur wenn eingeschaltet und URL und eine
     * Site-ID vorhanden sind, sonst null.
     *
     * Gemeinsamer Modus: globale Site-ID, prefix_title = true (Domain vor dem Seitentitel).
     * Modus pro Domain: Site-ID aus dem Domain-Profil, Fallback auf die globale.
     *
     * @return array{url: string, site_id: int, origin: string, prefix_title: bool}|null
     */
    public static function matomo(): ?array
    {
        $url = self::matomoUrl();
        if ($url === '' || !self::matomoEnabled()) {
            return null;
        }
        $perDomain = self::matomoPerDomain() && self::domainsEnabled();
        $siteId = $perDomain ? (self::domainProfile()['matomo_site_id'] ?? null) : null;
        $siteId ??= self::matomoSiteId();
        if ($siteId === null) {
            return null;
        }
        $parts = parse_url($url);
        $origin = strtolower((string) $parts['scheme']) . '://' . strtolower((string) $parts['host'])
            . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        return ['url' => $url, 'site_id' => $siteId, 'origin' => $origin, 'prefix_title' => !$perDomain];
    }

    /**
     * Matomo einschalten und die Felder speichern; leere Werte entfernen den jeweiligen Eintrag.
     *
     * @param bool|null             $perDomain null = Modus unverändert lassen
     * @param array<string, string> $siteIds   Site-ID je Domain-Profil; nicht genannte Profile bleiben unverändert
     */
    public static function setMatomo(string $url, string $siteId, ?bool $perDomain = null, array $siteIds = []): void
    {
        $url = self::normalizeMatomoUrl($url);
        $siteId = self::normalizeMatomoSiteId($siteId);
        if ($url === null || $siteId === null) {
            throw new \InvalidArgumentException('Invalid Matomo settings');
        }
        $siteIds = array_map(self::normalizeMatomoSiteId(...), $siteIds);
        if (in_array(null, $siteIds, true)) {
            throw new \InvalidArgumentException('Invalid Matomo site ID');
        }
        self::$cache = JsonFile::update(self::path(), static function (?array $current) use ($url, $siteId, $perDomain, $siteIds): array {
            $current ??= [];
            $current['matomo_enabled'] = true;
            if ($url === '') {
                unset($current['matomo_url']);
            } else {
                $current['matomo_url'] = $url;
            }
            if ($siteId === '') {
                unset($current['matomo_site_id']);
            } else {
                $current['matomo_site_id'] = $siteId;
            }
            if ($perDomain === true) {
                $current['matomo_per_domain_id'] = true;
            } elseif ($perDomain === false) {
                unset($current['matomo_per_domain_id']);
            }
            foreach ($siteIds as $host => $id) {
                if (is_array($current['domains'][$host] ?? null)) {
                    $current['domains'][$host]['matomo_site_id'] = $id === '' ? null : $id;
                }
            }
            $current['updated_at'] = time();
            return $current;
        });
    }

    /**
     * Optionale Update-Quelle für Forks, ungeprüft ('' = nicht gesetzt). Auswertung: Updater::source().
     *
     * @return array{owner: string, repo: string, token: string}
     */
    public static function github(): array
    {
        $out = [];
        foreach (['owner', 'repo', 'token'] as $key) {
            $value = self::all()['github_' . $key] ?? '';
            $out[$key] = is_string($value) ? trim($value) : '';
        }
        return $out;
    }

    /** @param array<string, mixed> $values einzelne Einträge setzen, alle übrigen bleiben */
    private static function store(array $values): void
    {
        self::$cache = JsonFile::update(
            self::path(),
            static fn (?array $current): array => array_replace($current ?? [], $values, ['updated_at' => time()])
        );
    }

    /** @return array<string, mixed> */
    private static function all(): array
    {
        if (self::$cache === null) {
            try {
                self::$cache = JsonFile::read(self::path()) ?? [];
            } catch (\Throwable) {
                // Nicht lesbar (z. B. Rechte): mit Standardwerten weiterarbeiten
                self::$cache = [];
            }
        }
        return self::$cache;
    }
}
