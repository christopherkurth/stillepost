<?php
/**
 * StillePost – Etwas empfangen: Kunden-Drop-Link anlegen (nur eingeloggt)
 *
 * Erzeugt einen Einmal-Link (drop.php), über den ein Kunde ohne Login einen Text oder eine Datei
 * verschlüsselt hochlädt. Der Browser erzeugt dafür ein Schlüsselpaar (assets/js/drop-create.js) und
 * verschlüsselt den privaten Schlüssel auf Wunsch mit einem Passwort, das nur für diesen Link gilt.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\Auth;
use StillePost\Config;
use StillePost\DropStore;
use StillePost\Session;
use StillePost\Settings;
use StillePost\ShareStore;
use StillePost\View;

Session::start();
Auth::requirePage();

$expiryOptions = DropStore::expiryOptions();
$defaultExpiry = (string) Config::get('drop_default_expiry', '7d');
$domains = Settings::activeDomains() !== [] ? ShareStore::allowedDomains() : [];
sort($domains, SORT_STRING);

View::render('drop_create', [
    'title'         => t('dropnew.title'),
    'pageScript'    => 'drop-create.js',
    'sidebar'       => true,
    'footerNote'    => t('drop.footer_note'),
    'expiryOptions' => $expiryOptions,
    'defaultExpiry' => isset($expiryOptions[$defaultExpiry]) ? $defaultExpiry : (string) array_key_first($expiryOptions),
    'maxNoteLength' => Config::int('max_note_length'),
    'domains'       => $domains,
    'currentHost'   => Settings::currentHost(),
]);
