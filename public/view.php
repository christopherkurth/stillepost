<?php
/**
 * StillePost – Empfängerseite
 *
 * view.php?id=<id>#key=<schlüssel>
 * Der Schlüssel steht im URL-Fragment und wird vom Browser nie an den Server gesendet.
 *
 * Matomo (falls konfiguriert) entscheidet View::render() zentral: nur für nicht angemeldete
 * Besucher, auch auf „Share nicht gefunden“. Eingeloggte Absender werden nie gezählt.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\Http;
use StillePost\I18n;
use StillePost\Session;
use StillePost\ShareStore;
use StillePost\View;

header('X-Robots-Tag: noindex, nofollow');
Session::start();

$id = Http::query('id');
$share = ShareStore::isValidId($id) ? (new ShareStore())->get($id) : null;

// Vom Absender gewählte Anrede, falls der Empfänger keine eigene Sprache gewählt hat
// (Shares vor v0.3.0 haben kein Feld → per Du)
I18n::applySalutation($share['salutation'] ?? 'du');

if ($share === null) {
    View::render('view_missing', ['title' => t('view.not_found_title')], 404);
}

View::render('view', [
    'title'      => t('view.title'),
    'pageScript' => 'view.js',
    'share'      => $share,
    'jsConfig'   => ['share' => ShareStore::publicView($share)],
]);
