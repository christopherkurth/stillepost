<?php

declare(strict_types=1);

namespace StillePost;

/** Dateisystem-Hilfen. */
final class Fs
{
    public static function ensureDir(string $dir, int $mode = 0755): void
    {
        if (!is_dir($dir) && !@mkdir($dir, $mode, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create directory: ' . $dir);
        }
    }

    /** Verzeichnis rekursiv löschen (folgt keinen Symlinks). */
    public static function rrmdir(string $dir): void
    {
        if (is_link($dir) || is_file($dir)) {
            @unlink($dir);
            return;
        }
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    /** Datei atomar schreiben (temporäre Datei + rename); die Rechte einer bestehenden Datei bleiben erhalten. */
    public static function writeAtomic(string $path, string $contents): void
    {
        self::ensureDir(dirname($path));
        $tmp = dirname($path) . '/.ks-tmp-' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $contents) !== strlen($contents)) {
            @unlink($tmp); // z. B. Speicherplatz voll
            throw new \RuntimeException('Cannot write file: ' . $path);
        }
        $mode = @fileperms($path);
        if ($mode !== false) {
            @chmod($tmp, $mode & 0777);
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot replace file: ' . $path);
        }
    }

    /** Datei atomar kopieren. */
    public static function copyAtomic(string $source, string $target): void
    {
        self::ensureDir(dirname($target));
        if (is_dir($target) && !is_link($target)) {
            self::rrmdir($target);
        }
        $tmp = dirname($target) . '/.ks-tmp-' . bin2hex(random_bytes(6));
        if (!@copy($source, $tmp)) {
            throw new \RuntimeException('Cannot copy file to: ' . $target);
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot replace file: ' . $target);
        }
    }
}
