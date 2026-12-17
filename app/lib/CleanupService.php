<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Bereinigung – gemeinsam genutzt vom Cronjob (cron/cleanup.php) und vom manuellen
 * Admin-Trigger (public/system.php, action=cleanup).
 *
 * Nach jedem Lauf wird storage/cron-status.json atomar geschrieben (Heartbeat):
 *   last_run_at      Unix-Timestamp des letzten Laufs (egal ob CLI oder manuell)
 *   duration_ms      Laufzeit in Millisekunden
 *   trigger          'cli' | 'manual'
 *   stats            Zahlen des letzten Laufs
 *   last_cli_run_at  letzter Lauf über die Kommandozeile (Cronjob) – bleibt bei manuellen
 *                    Läufen erhalten, damit ein Test-Klick keinen fehlenden Cronjob verdeckt
 *   last_cli_stats / last_cli_duration_ms  Ergebnis dieses CLI-Laufs
 *   php_version      PHP-Version des letzten Laufs
 *   last_cli_php_version / last_cli_php_binary  PHP-Version und -Binary des letzten
 *                    Cronjob-Laufs (die CLI kann eine andere Version nutzen als der Webserver)
 */
final class CleanupService
{
    public const TRIGGER_CLI = 'cli';
    public const TRIGGER_MANUAL = 'manual';

    public const STATE_NEVER = 'never';
    public const STATE_OK = 'ok';
    public const STATE_OVERDUE = 'overdue';

    /** Ab dieser Zeit ohne Cronjob-Lauf gilt der Cronjob als überfällig. */
    public const OVERDUE_AFTER = 2 * 3600;

    private readonly string $storage;

    public function __construct(?string $storage = null)
    {
        $this->storage = rtrim($storage ?? KS_STORAGE, '/');
    }

    public function statusFile(): string
    {
        return $this->storage . '/cron-status.json';
    }

    /**
     * Bereinigung ausführen und Status schreiben.
     * Gibt null zurück, wenn bereits ein anderer Lauf aktiv ist.
     *
     * @return array<string, mixed>|null der geschriebene Status
     */
    public function run(string $trigger = self::TRIGGER_CLI): ?array
    {
        Fs::ensureDir($this->storage . '/temp');
        $lock = fopen($this->storage . '/temp/cleanup.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock !== false) {
                fclose($lock);
            }
            return null;
        }

        try {
            $started = microtime(true);
            $stats = $this->cleanup();
            $duration = (int) round((microtime(true) - $started) * 1000);
            return $this->writeStatus($trigger, time(), $duration, $stats);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Eigentliche Bereinigung (ohne Sperre und Status).
     *
     * @return array{expired_shares: int, purged_audit: int, aborted_uploads: int, rate_limits: int,
     *               orphaned_payload: int, update_temp: int, sessions: int, remember_tokens: int,
     *               expired_drops: int, purged_drops: int, drop_uploads: int}
     */
    public function cleanup(): array
    {
        $now = time();
        $shares = (new ShareStore())->cleanup();
        $drops = (new DropStore())->cleanup();

        // Update-Arbeitsverzeichnisse älter als 1 Tag
        $updates = 0;
        foreach (glob($this->storage . '/temp/update-*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (filemtime($dir) < $now - 86400) {
                Fs::rrmdir($dir);
                $updates++;
            }
        }

        // Abgelaufene Rate-Limit-Einträge
        $rateLimits = 0;
        foreach (glob($this->storage . '/temp/ratelimit/*.json') ?: [] as $file) {
            $data = JsonFile::read($file);
            if ($data === null || (int) ($data['expires'] ?? 0) < $now) {
                @unlink($file);
                $rateLimits++;
            }
        }

        // Sessions älter als das Leerlauf-Timeout
        $sessions = 0;
        $idle = max(300, Config::int('session_idle_timeout'));
        foreach (glob($this->storage . '/sessions/sess_*') ?: [] as $file) {
            if (filemtime($file) < $now - $idle) {
                @unlink($file);
                $sessions++;
            }
        }

        // „Angemeldet bleiben“: abgelaufene Tokens, entfernte Benutzer, geänderte Passwörter
        try {
            Auth::users();
            $fingerprintOf = Auth::currentFingerprint(...);
        } catch (\Throwable) {
            $fingerprintOf = null; // config/users.php fehlt oder ist fehlerhaft: nur Ablauf prüfen
        }
        $rememberTokens = RememberMe::cleanup($fingerprintOf);

        return [
            'expired_shares'   => $shares['expired'],
            'purged_audit'     => $shares['purged'],
            'aborted_uploads'  => $shares['uploads'],
            'rate_limits'      => $rateLimits,
            'orphaned_payload' => $shares['payload'] + $drops['payload'],
            'update_temp'      => $updates,
            'sessions'         => $sessions,
            'remember_tokens'  => $rememberTokens,
            'expired_drops'    => $drops['expired'],
            'purged_drops'     => $drops['purged'],
            'drop_uploads'     => $drops['uploads'],
        ];
    }

    /** @return array<string, mixed>|null */
    public function status(): ?array
    {
        $data = JsonFile::read($this->statusFile());
        if ($data === null || !isset($data['last_run_at'])) {
            return null;
        }
        return $data;
    }

    /**
     * Zustand des Cronjobs – maßgeblich ist der letzte Lauf über die Kommandozeile.
     *
     * @param array<string, mixed>|null $status
     */
    public static function state(?array $status, ?int $now = null): string
    {
        $lastCli = (int) ($status['last_cli_run_at'] ?? 0);
        if ($lastCli <= 0) {
            return self::STATE_NEVER;
        }
        return ($now ?? time()) - $lastCli > self::OVERDUE_AFTER ? self::STATE_OVERDUE : self::STATE_OK;
    }

    /** Befehl für den Cronjob (z. B. in my.cyon → Cronjobs). */
    public static function cliCommand(): string
    {
        return 'php ' . KS_ROOT . '/cron/cleanup.php';
    }

    /**
     * @param array<string, int> $stats
     * @return array<string, mixed>
     */
    public function writeStatus(string $trigger, int $at, int $durationMs, array $stats): array
    {
        $trigger = $trigger === self::TRIGGER_MANUAL ? self::TRIGGER_MANUAL : self::TRIGGER_CLI;
        $previous = JsonFile::read($this->statusFile()) ?? [];

        $status = [
            'last_run_at' => $at,
            'duration_ms' => $durationMs,
            'trigger'     => $trigger,
            'php_version' => PHP_VERSION,
            'stats'       => $stats,
        ];
        if ($trigger === self::TRIGGER_CLI) {
            $status += [
                'last_cli_run_at'      => $at,
                'last_cli_duration_ms' => $durationMs,
                'last_cli_stats'       => $stats,
                'last_cli_php_version' => PHP_VERSION,
                'last_cli_php_binary'  => PHP_BINARY,
            ];
        } else {
            foreach (['last_cli_run_at', 'last_cli_duration_ms', 'last_cli_stats', 'last_cli_php_version', 'last_cli_php_binary'] as $key) {
                if (isset($previous[$key])) {
                    $status[$key] = $previous[$key];
                }
            }
        }

        JsonFile::write($this->statusFile(), $status); // temporäre Datei + rename = atomar
        return $status;
    }
}
