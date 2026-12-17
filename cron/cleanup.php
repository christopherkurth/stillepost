<?php
/**
 * StillePost – Bereinigung (Cronjob)
 *
 * - Abgelaufene aktive Shares: Inhalt (Chunks, Manifest) sofort löschen, Status 'expired';
 *   die Metadaten bleiben audit_retention_days Tage (Standard 14) für den Verlauf erhalten.
 * - Verlaufseinträge, deren audit_expires_at überschritten ist, vollständig löschen.
 * - Kunden-Drop-Links: ungenutzte Links nach Ablauf und Eingänge nach drop_retention_days schließen,
 *   unvollständige Kunden-Uploads und alte Verlaufseinträge entfernen.
 * - Abgebrochene Uploads, alte Update-Temp-Ordner, abgelaufene Rate-Limit-Einträge
 *   und verwaiste Sessions entfernen, ebenso ungültige Tokens von „Angemeldet bleiben“.
 * - Nach jedem Lauf wird storage/cron-status.json geschrieben (Anzeige unter „Updates“).
 *
 * Die Logik steckt in StillePost\CleanupService und wird auch vom Button
 * „Cleanup jetzt ausführen“ im Admin-Bereich verwendet.
 *
 * Aufruf (z. B. stündlich):
 *   php /pfad/zu/stillepost/cron/cleanup.php
 *   php cron/cleanup.php --quiet     (nur Fehler ausgeben)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\CleanupService;

$quiet = in_array('--quiet', $argv, true);

$status = (new CleanupService())->run(CleanupService::TRIGGER_CLI);
if ($status === null) {
    fwrite(STDERR, "Cleanup läuft bereits." . PHP_EOL);
    exit(0);
}

if (!$quiet) {
    $s = $status['stats'];
    printf(
        "[%s] StillePost Cleanup: %d Shares abgelaufen (Inhalt gelöscht), %d Verlaufseinträge entfernt, %d Restdateien, %d abgebrochene Uploads, %d Update-Temp-Ordner, %d Rate-Limits, %d Sessions, %d Login-Tokens entfernt; Drop-Links: %d abgelaufen, %d Verlaufseinträge, %d abgebrochene Uploads (%d ms)\n",
        date('Y-m-d H:i:s', $status['last_run_at']),
        $s['expired_shares'],
        $s['purged_audit'],
        $s['orphaned_payload'],
        $s['aborted_uploads'],
        $s['update_temp'],
        $s['rate_limits'],
        $s['sessions'],
        $s['remember_tokens'],
        $s['expired_drops'],
        $s['purged_drops'],
        $s['drop_uploads'],
        $status['duration_ms']
    );
}
