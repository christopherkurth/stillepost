<?php
/**
 * StillePost – Logout (nur per POST mit CSRF-Token oder nachweislich von dieser Website)
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\Auth;
use StillePost\Csrf;
use StillePost\Http;
use StillePost\Session;

Session::start();

// Ist die Sitzung schon abgelaufen, passt der CSRF-Token der offenen Seite nicht mehr. Ohne die zweite
// Prüfung würde „Angemeldet bleiben“ den Benutzer nach dem Klick auf „Abmelden“ sofort wieder anmelden.
if (Http::isPost() && (Csrf::check() || Csrf::isSameOrigin())) {
    Auth::logout();
}

Http::redirect('./');
