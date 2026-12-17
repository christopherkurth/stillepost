<?php
/**
 * StillePost – Etwas teilen (nur eingeloggt)
 *
 * Text oder Datei im Browser verschlüsseln und hochladen (Logik in assets/js/create.js).
 * Die Übersicht der aktiven Shares liegt auf dem Dashboard (index.php).
 * Sind Domain-Profile hinterlegt, wählt man die Domain, mit der der Link gebaut wird.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\Auth;
use StillePost\Config;
use StillePost\Session;
use StillePost\Settings;
use StillePost\ShareStore;
use StillePost\View;

Session::start();
Auth::requirePage();

$expiryOptions = (array) Config::get('expiry_options', []);
$defaultExpiry = (string) Config::get('default_expiry', '24h');

// Multi-Domain-Betrieb: Auswahl der Domain für den Share-Link, sobald aktive Domain-Profile existieren.
// Vorausgewählt ist der Hostname, über den die Seite gerade aufgerufen wird.
$currentHost = Settings::currentHost();
$shareDomains = Settings::activeDomains() !== [] ? ShareStore::allowedDomains() : [];
sort($shareDomains, SORT_STRING);

View::render('create', [
    'title'         => t('create.title'),
    'pageScript'    => 'create.js',
    'sidebar'       => true,
    'expiryOptions' => $expiryOptions,
    'defaultExpiry' => isset($expiryOptions[$defaultExpiry]) ? $defaultExpiry : (string) array_key_first($expiryOptions),
    'maxFileSize'   => Config::int('max_file_size'),
    'maxNoteLength' => Config::int('max_note_length'),
    'shareDomains'  => $shareDomains,
    'currentHost'   => $currentHost,
    'jsConfig'      => [
        'currentHost'      => $currentHost,
        'chunkSize'        => ShareStore::chunkSize(),
        'maxFileSize'      => Config::int('max_file_size'),
        'maxTextSize'      => Config::int('max_text_size'),
        'pbkdf2Iterations' => Config::int('pbkdf2_iterations'),
    ],
]);
