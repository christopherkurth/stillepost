<?php
/**
 * StillePost – Benutzer
 *
 * Kopieren nach config/users.php und anpassen:
 *   cp config/users.example.php config/users.php
 *
 * Passwort-Hash erzeugen (Argon2id):
 *   php bin/hash-password.php
 *
 * Schlüssel = Login-Name (Kleinbuchstaben, Ziffern, Punkt, Bindestrich, Unterstrich).
 * is_admin = true erlaubt das Prüfen und Installieren von Updates.
 *
 * config/users.php ist in .gitignore eingetragen und wird vom
 * Self-Updater niemals überschrieben.
 */

declare(strict_types=1);

return [
    'username' => [
        'display_name'  => 'Username',
        'password_hash' => 'HIER_HASH_EINFUEGEN',
        'is_admin'      => true,
    ],
    'zweiter.user' => [
        'display_name'  => 'Zweiter Benutzer',
        'password_hash' => 'HIER_HASH_EINFUEGEN',
        'is_admin'      => false,
    ],
];
