<?php
/**
 * StillePost – öffentliche Upload-Seite für Kunden
 *
 * drop.php?id=<id> – ohne Schlüssel im Link. Der Browser verschlüsselt für den Public Key des Drops
 * (assets/js/drop.js). Jeder Link funktioniert genau einmal; benutzte und abgelaufene Links
 * antworten mit 410, unbekannte mit 404. Die interne Notiz wird nie ausgegeben.
 *
 * Matomo (falls konfiguriert) entscheidet View::render() zentral wie auf view.php: nur für nicht
 * angemeldete Besucher, cookielos und ohne ?id=.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\DropStore;
use StillePost\Http;
use StillePost\I18n;
use StillePost\Session;
use StillePost\Settings;
use StillePost\View;

header('X-Robots-Tag: noindex, nofollow');
Session::start();

$id = Http::query('id');
$drop = (new DropStore())->get($id);
I18n::applySalutation($drop['salutation'] ?? 'du');

// „Ende-zu-Ende“ und „Server kennt den Schlüssel nie“ stimmen nur, wenn der Drop-Link ein Passwort hat
$notes = $drop !== null && DropStore::keyMode($drop) === DropStore::MODE_PASSWORD ? [] : [
    'sidebarNote' => t('drop.sidebar_note'),
    'footerNote'  => t('drop.footer_note'),
];

if ($drop === null || !DropStore::acceptsUpload($drop)) {
    $reason = $drop === null ? 'missing' : (DropStore::wasUsed($drop) ? 'used' : 'expired');
    View::render('drop_closed', ['title' => t('drop.' . $reason . '_title'), 'reason' => $reason] + $notes, $drop === null ? 404 : 410);
}

View::render('drop', [
    'title'       => t('drop.title'),
    'pageScript'  => 'drop.js',
    'appName'     => Settings::appName(),
    'expiresAt'   => (int) $drop['expires_at'],
    'maxFileSize' => DropStore::MAX_SIZE,
    'jsConfig'    => [
        'drop'        => DropStore::publicView($drop),
        'maxFileSize' => DropStore::MAX_SIZE,
        'maxTextSize' => DropStore::maxTextSize(),
    ],
] + $notes);
