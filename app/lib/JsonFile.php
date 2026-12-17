<?php

declare(strict_types=1);

namespace StillePost;

/** JSON-Dateien lesen/schreiben – atomar und mit Dateisperre. */
final class JsonFile
{
    private const FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    public static function read(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        try {
            $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        return is_array($data) ? $data : null;
    }

    public static function write(string $path, array $data): void
    {
        Fs::writeAtomic($path, json_encode($data, self::FLAGS) . "\n");
    }

    /**
     * Lesen-Ändern-Schreiben unter exklusiver Sperre. Geschrieben wird atomar (temporäre Datei +
     * rename), damit parallele Leser nie eine leere oder halbe Datei sehen.
     * Gibt $fn null zurück, wird die Datei gelöscht.
     *
     * @param callable(?array): ?array $fn
     */
    public static function update(string $path, callable $fn): ?array
    {
        Fs::ensureDir(dirname($path));
        $handle = self::lock($path);
        try {
            $raw = stream_get_contents($handle);
            $current = null;
            if (is_string($raw) && $raw !== '') {
                try {
                    $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
                    $current = is_array($decoded) ? $decoded : null;
                } catch (\JsonException) {
                    $current = null;
                }
            }

            $new = $fn($current);

            if ($new === null) {
                @unlink($path);
            } else {
                self::write($path, $new);
            }
            return $new;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Datei öffnen und exklusiv sperren. rename() ersetzt die Datei: Wer auf die Sperre gewartet hat,
     * hält danach evtl. die alte, nicht mehr verlinkte Datei. Dann mit der aktuellen neu beginnen.
     *
     * @return resource
     */
    private static function lock(string $path)
    {
        while (true) {
            $handle = fopen($path, 'c+');
            if ($handle === false) {
                throw new \RuntimeException('Cannot open file: ' . $path);
            }
            if (!flock($handle, LOCK_EX)) {
                fclose($handle);
                throw new \RuntimeException('Cannot lock file: ' . $path);
            }
            clearstatcache(true, $path);
            $current = @stat($path);
            $locked = fstat($handle);
            if ($current !== false && $locked !== false
                && $current['ino'] === $locked['ino'] && $current['dev'] === $locked['dev']
            ) {
                return $handle;
            }
            fclose($handle);
        }
    }
}
