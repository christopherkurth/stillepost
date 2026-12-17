<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Dauerhafte Teilungs-Statistik in storage/stats.json.
 *
 * Gezählt wird beim Abschließen eines Uploads (upload_finalize). Die Datei ist unabhängig von
 * storage/shares/: Verbrennen, Löschen, Ablaufen und das Entfernen aus dem Verlauf ändern
 * die Zahlen nicht.
 *
 * Schreibzugriffe laufen unter einer exklusiven flock-Sperre (storage/temp/stats.lock):
 * lesen → ändern → atomar schreiben (temporäre Datei + rename). Leser sehen so nie eine halbe
 * Datei, und parallele Uploads gehen nicht verloren.
 *
 * Fehlt die Datei, wird sie einmalig aus allen noch vorhandenen meta.json in storage/shares/
 * aufgebaut (aktive Shares und Verlaufseinträge). Ältere, bereits endgültig entfernte Shares
 * lassen sich nicht mehr rekonstruieren; deshalb steht in seeded_from, wie viele Shares
 * übernommen wurden.
 *
 * Format:
 *   {
 *     "format": 1,
 *     "initialized_at": 1765700000,
 *     "seeded_from": 12,
 *     "updated_at": 1765700000,
 *     "totals": {"texts": 3, "files": 9, "bytes": 123456},
 *     "users": {"anna": {"display_name": "Anna", "texts": 1, "files": 2, "bytes": 1000,
 *                        "last_share_at": 1765700000}}
 *   }
 */
final class ShareStats
{
    private const FORMAT = 1;

    private readonly string $file;
    private readonly string $lockFile;
    private readonly string $sharesDir;

    public function __construct(?string $storage = null)
    {
        $storage = rtrim($storage ?? KS_STORAGE, '/');
        $this->file = $storage . '/stats.json';
        $this->lockFile = $storage . '/temp/stats.lock';
        $this->sharesDir = $storage . '/shares';
    }

    public function file(): string
    {
        return $this->file;
    }

    /**
     * Abgeschlossenen Share zählen. Wird direkt nach dem Veröffentlichen aufgerufen
     * (meta.json liegt dann bereits in storage/shares/<id>/).
     */
    public function record(array $meta): array
    {
        return $this->withLock(function () use ($meta): array {
            $data = $this->readValid();
            if ($data === null) {
                // Erster Lauf: Der Aufbau aus storage/shares/ enthält diesen Share bereits
                [$data, $ids] = $this->seed();
                if (isset($ids[(string) ($meta['id'] ?? '')])) {
                    $this->write($data);
                    return $data;
                }
            }
            $data = self::add($data, $meta);
            $data['updated_at'] = time();
            $this->write($data);
            return $data;
        });
    }

    /**
     * Fehler beim Zählen dürfen einen Upload nie scheitern lassen.
     */
    public function recordSafely(array $meta): void
    {
        try {
            $this->record($meta);
        } catch (\Throwable $e) {
            error_log('StillePost: stats update failed: ' . $e->getMessage());
        }
    }

    /**
     * Statistik lesen; legt sie bei Bedarf einmalig aus storage/shares/ an.
     *
     * @return array{format: int, initialized_at: int, seeded_from: int, updated_at: int,
     *               totals: array{texts: int, files: int, bytes: int},
     *               users: array<string, array{display_name: string, texts: int, files: int, bytes: int, last_share_at: ?int}>}
     */
    public function get(): array
    {
        $data = $this->readValid();
        if ($data !== null) {
            return $data;
        }
        return $this->withLock(function (): array {
            $data = $this->readValid(); // Ein paralleler Request könnte sie gerade angelegt haben
            if ($data === null) {
                [$data] = $this->seed();
                $this->write($data);
            }
            return $data;
        });
    }

    /**
     * Benutzer nach Anzahl Shares (dann Volumen) absteigend sortiert.
     *
     * @return list<array{username: string, display_name: string, texts: int, files: int, total: int, bytes: int, last_share_at: ?int}>
     */
    public static function usersSorted(array $data): array
    {
        $rows = [];
        foreach ((array) ($data['users'] ?? []) as $username => $u) {
            $texts = (int) ($u['texts'] ?? 0);
            $files = (int) ($u['files'] ?? 0);
            $rows[] = [
                'username'      => (string) $username,
                'display_name'  => (string) ($u['display_name'] ?? $username),
                'texts'         => $texts,
                'files'         => $files,
                'total'         => $texts + $files,
                'bytes'         => (int) ($u['bytes'] ?? 0),
                'last_share_at' => isset($u['last_share_at']) ? (int) $u['last_share_at'] : null,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['total'], $b['bytes']] <=> [$a['total'], $a['bytes']]);
        return $rows;
    }

    // ------------------------------------------------------------------

    /**
     * Startwerte aus allen vorhandenen meta.json bilden.
     *
     * @return array{0: array, 1: array<string, true>} Statistik und übernommene Share-IDs
     */
    private function seed(): array
    {
        $data = self::empty();
        $ids = [];
        foreach (glob($this->sharesDir . '/*/meta.json') ?: [] as $path) {
            $meta = JsonFile::read($path);
            $id = (string) ($meta['id'] ?? '');
            if ($meta === null || !ShareStore::isValidId($id) || $id !== basename(dirname($path)) || !isset($meta['created_at'])) {
                continue;
            }
            $data = self::add($data, $meta);
            $ids[$id] = true;
        }
        $data['seeded_from'] = count($ids);
        return [$data, $ids];
    }

    private static function empty(): array
    {
        $now = time();
        return [
            'format'         => self::FORMAT,
            'initialized_at' => $now,
            'seeded_from'    => 0,
            'updated_at'     => $now,
            'totals'         => ['texts' => 0, 'files' => 0, 'bytes' => 0],
            'users'          => [],
        ];
    }

    private static function add(array $data, array $meta): array
    {
        $kind = ($meta['type'] ?? '') === 'text' ? 'texts' : 'files';
        $bytes = max(0, (int) ($meta['size'] ?? 0));
        $username = (string) ($meta['created_by'] ?? '');
        if ($username === '') {
            $username = '?';
        }
        $at = (int) ($meta['created_at'] ?? time());

        $data['totals'][$kind] = (int) ($data['totals'][$kind] ?? 0) + 1;
        $data['totals']['bytes'] = (int) ($data['totals']['bytes'] ?? 0) + $bytes;

        $user = $data['users'][$username] ?? ['display_name' => $username, 'texts' => 0, 'files' => 0, 'bytes' => 0, 'last_share_at' => null];
        $user[$kind] = (int) ($user[$kind] ?? 0) + 1;
        $user['bytes'] = (int) ($user['bytes'] ?? 0) + $bytes;
        $user['last_share_at'] = max((int) ($user['last_share_at'] ?? 0), $at);
        if (!empty($meta['created_by_name'])) {
            $user['display_name'] = (string) $meta['created_by_name'];
        }
        $data['users'][$username] = $user;
        return $data;
    }

    private function readValid(): ?array
    {
        $data = JsonFile::read($this->file);
        if ($data === null || !is_array($data['totals'] ?? null) || !is_array($data['users'] ?? null)) {
            return null;
        }
        return $data;
    }

    private function write(array $data): void
    {
        JsonFile::write($this->file, $data); // temporäre Datei + rename = atomar
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withLock(callable $fn): mixed
    {
        Fs::ensureDir(dirname($this->lockFile));
        $handle = fopen($this->lockFile, 'c');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open stats lock.');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Cannot lock stats.');
            }
            return $fn();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
