<?php
/**
 * StillePost – Login & Dashboard (aktive Freigaben, Verlauf, empfangene Inhalte, Statistik)
 *
 * Neue Shares werden auf create.php erstellt, Kunden-Drop-Links auf drop-create.php.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\Auth;
use StillePost\Csrf;
use StillePost\ShareStats;
use StillePost\ShareStore;
use StillePost\Http;
use StillePost\Session;
use StillePost\View;

Session::start();

$error = null;
$status = 200;
$username = '';
$remember = false;

if (Http::isPost() && Http::post('action') === 'login') {
    $username = substr(trim(Http::post('username')), 0, 64);
    $remember = Http::post('remember') === '1';

    if (!Csrf::check()) {
        $error = t('error.csrf');
        $status = 403;
    } else {
        $result = Auth::attempt($username, Http::post('password'), $remember);
        if ($result['ok']) {
            Http::redirect('./');
        }
        if ($result['locked'] > 0) {
            $error = t('login.error_locked', ['minutes' => (int) ceil($result['locked'] / 60)]);
            $status = 429;
        } else {
            $error = t('login.error_invalid');
            $status = 401;
        }
    }
}

$user = Auth::user();

if ($user === null) {
    View::render('login', [
        'title'    => t('login.title'),
        'error'    => $error,
        'username' => $username,
        'remember' => $remember,
    ], $status);
}

View::render('dashboard', [
    'title'         => t('dashboard.title'),
    'pageScript'    => 'dashboard.js',
    'sidebar'       => true,
    'footerNote'    => t('drop.footer_note'), // gilt auch für Drops ohne Passwort
    'user'          => $user,
    'shareStats'    => (new ShareStats())->get(),
    'retentionDays' => ShareStore::auditRetentionDays(),
    'jsConfig'      => [
        'retentionDays' => ShareStore::auditRetentionDays(),
    ],
]);
