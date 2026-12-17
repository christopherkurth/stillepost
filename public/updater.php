<?php
/**
 * StillePost – Kompatibilität: Die Seite „Updates“ heißt seit 26.12.6 „System“
 * (public/system.php).
 *
 * GET:  301-Weiterleitung auf system.php (Lesezeichen)
 * POST: direkt an system.php übergeben – noch offene Seiten älterer Versionen
 *       (updater.js postet an updater.php) funktionieren so weiter.
 */

declare(strict_types=1);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require __DIR__ . '/system.php';
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

header('Location: system.php', true, 301);
exit;
