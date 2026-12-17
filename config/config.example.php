<?php
/**
 * StillePost – Konfiguration
 *
 * Kopieren nach config/config.php und anpassen:
 *   cp config/config.example.php config/config.php
 *
 * config/config.php ist in .gitignore eingetragen und wird vom
 * Self-Updater niemals überschrieben.
 */

declare(strict_types=1);

return [
    // Zeitzone für Anzeige und Ablaufzeiten
    'timezone' => 'Europe/Zurich',

    // Detaillierte Fehlermeldungen anzeigen (nur für lokale Entwicklung!)
    'debug' => false,

    // HTTPS zusätzlich in PHP erzwingen (falls .htaccess nicht greift).
    // Erkennt auch HTTPS hinter einem Proxy (X-Forwarded-Proto).
    'force_https' => true,

    // ---------------------------------------------------------------
    // Shares
    // ---------------------------------------------------------------

    // Maximale Dateigröße in Bytes (Standard: 500 MB)
    'max_file_size' => 500 * 1024 * 1024,

    // Maximale Textlänge in Bytes (Standard: 1 MB)
    'max_text_size' => 1024 * 1024,

    // Größe eines Klartext-Chunks in Bytes (Standard: 5 MB).
    // Jeder verschlüsselte Chunk ist 28 Bytes größer (IV + Auth-Tag).
    // Muss kleiner sein als PHPs post_max_size auf dem Server!
    'chunk_size' => 5 * 1024 * 1024,

    // Wählbare Ablaufzeiten in Sekunden (Label-Schlüssel => Sekunden)
    'expiry_options' => [
        '1h'  => 3600,
        '24h' => 86400,
        '7d'  => 604800,
        '30d' => 2592000,
    ],

    // Vorausgewählte Ablaufzeit (Schlüssel aus expiry_options)
    'default_expiry' => '24h',

    // PBKDF2-Iterationen für passwortgeschützte Shares (SHA-256)
    'pbkdf2_iterations' => 600000,

    // Maximale Länge der internen Notiz (Zeichen)
    'max_note_length' => 500,

    // Unvollständige Uploads werden nach dieser Zeit (Sekunden) gelöscht
    'temp_upload_ttl' => 86400,

    // Verlauf: So viele Tage bleiben die Metadaten (meta.json) gelöschter, abgeholter und
    // abgelaufener Shares im Dashboard sichtbar. Der verschlüsselte Inhalt wird immer
    // sofort gelöscht. 0 = kein Verlauf, alles wird sofort entfernt.
    'audit_retention_days' => 14,

    // ---------------------------------------------------------------
    // Kunden-Drop-Links (Kunden laden einmalig hoch, max. 100 MB)
    // ---------------------------------------------------------------

    // Wählbare Gültigkeit eines unbenutzten Drop-Links (Label-Schlüssel => Sekunden)
    'drop_expiry_options' => [
        '24h' => 86400,
        '7d'  => 604800,
        '14d' => 1209600,
    ],

    // Vorausgewählte Gültigkeit (Schlüssel aus drop_expiry_options)
    'drop_default_expiry' => '7d',

    // So viele Tage bleibt ein eingegangener Drop verschlüsselt gespeichert, wenn ihn niemand
    // vorher löscht (mindestens 1). Entschlüsseln löscht nichts.
    'drop_retention_days' => 14,

    // ---------------------------------------------------------------
    // Login & Session
    // ---------------------------------------------------------------

    // Fehlversuche, bevor ein Login gesperrt wird
    'login_max_attempts' => 5,

    // Sperrdauer in Sekunden
    'login_lockout' => 900,

    // Automatischer Logout nach Inaktivität (Sekunden)
    'session_idle_timeout' => 8 * 3600,

    // Maximale Sitzungsdauer ab dem Login (Sekunden), auch bei laufender Nutzung
    'session_max_lifetime' => 12 * 3600,

    // ---------------------------------------------------------------
    // Rate-Limits pro IP-Adresse (IPv6: pro /64-Netz), 0 = aus
    // ---------------------------------------------------------------

    // Zeitfenster und Sperrdauer in Sekunden
    'rate_limit_window' => 600,

    // Neue Sitzungen (Aufrufe ohne Session-Cookie)
    'rate_limit_sessions' => 120,

    // Öffentliche Aktionen: Burn-Bestätigung, Kunden-Upload beginnen/abschließen/abbrechen
    'rate_limit_actions' => 120,

    // Chunks von Empfängern und Kunden. Gilt mindestens für fünf Dateien mit max_file_size.
    'rate_limit_chunks' => 3000,

    // ---------------------------------------------------------------
    // Self-Updater (GitHub Releases)
    // ---------------------------------------------------------------
    'github' => [
        // Leer = Standard-Repository christopherkurth/stillepost (kein Token nötig).
        // Nur für einen eigenen Fork ausfüllen. Alternativ github_owner, github_repo und
        // github_token in storage/settings.json; diese Werte haben Vorrang.
        'owner' => '',
        'repo'  => '',

        // Nur für private Repositories: Fine-grained Personal Access Token
        // (Repository access: nur dieses Repo, Permission "Contents: Read-only")
        'token' => '',

        // Nur für Tests ändern (z. B. lokaler Mock-Server)
        'api_base' => 'https://api.github.com',
    ],
];
