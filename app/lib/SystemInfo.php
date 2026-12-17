<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Systemangaben für die Admin-Seite „System“: PHP-Versionen (Webserver und Cronjob-CLI),
 * wichtige Extensions und Speicherplatz.
 */
final class SystemInfo
{
    /** Unter dieser Grenze freien Speichers wird gewarnt (oder 10 % des Volumens). */
    public const LOW_DISK_BYTES = 1024 ** 3;

    /** Extensions, ohne die Teile der App nicht funktionieren. */
    private const EXTENSIONS = [
        'openssl'  => true,  // TLS für den Updater (über curl), random_bytes-Fallback
        'curl'     => true,  // Updater: GitHub-API und Download
        'zip'      => true,  // Updater: Paket und Backup
        'mbstring' => false, // Notizen/Dateinamen sauber kürzen (sonst Fallback)
        'sodium'   => false, // nicht benötigt, nur zur Information
    ];

    /**
     * @return array{version: string, sapi: string, extensions: list<array{name: string, loaded: bool, required: bool, version: ?string}>, ok: bool}
     */
    public static function webPhp(): array
    {
        $extensions = [];
        $ok = true;
        foreach (self::EXTENSIONS as $name => $required) {
            $loaded = extension_loaded($name);
            $extensions[] = [
                'name'     => $name,
                'loaded'   => $loaded,
                'required' => $required,
                'version'  => $loaded ? self::extensionVersion($name) : null,
            ];
            if ($required && !$loaded) {
                $ok = false;
            }
        }
        return ['version' => PHP_VERSION, 'sapi' => PHP_SAPI, 'extensions' => $extensions, 'ok' => $ok];
    }

    /**
     * PHP-Version des letzten Cronjob-Laufs aus storage/cron-status.json.
     *
     * @param array<string, mixed>|null $cron
     * @return array{version: ?string, binary: ?string, at: ?int, same_minor: ?bool}
     */
    public static function cliPhp(?array $cron): array
    {
        $version = isset($cron['last_cli_php_version']) ? (string) $cron['last_cli_php_version'] : null;
        $at = isset($cron['last_cli_run_at']) ? (int) $cron['last_cli_run_at'] : null;
        return [
            'version'    => $version,
            'binary'     => isset($cron['last_cli_php_binary']) ? (string) $cron['last_cli_php_binary'] : null,
            'at'         => $at,
            'same_minor' => $version !== null ? self::minor($version) === self::minor(PHP_VERSION) : null,
        ];
    }

    /**
     * @return array{free: ?int, total: ?int, used_percent: ?float, storage: int, backups: int, low: bool}
     */
    public static function disk(): array
    {
        $free = @disk_free_space(KS_STORAGE);
        $total = @disk_total_space(KS_STORAGE);
        $free = is_float($free) || is_int($free) ? (int) $free : null;
        $total = is_float($total) || is_int($total) ? (int) $total : null;

        $low = false;
        if ($free !== null) {
            $threshold = self::LOW_DISK_BYTES;
            if ($total !== null && $total > 0) {
                $threshold = min($threshold, (int) ($total * 0.1));
            }
            // Mindestens eine Datei maximaler Größe muss noch Platz haben
            $low = $free < max($threshold, Config::int('max_file_size'));
        }

        return [
            'free'         => $free,
            'total'        => $total,
            'used_percent' => $free !== null && $total ? round(100 - $free / $total * 100, 1) : null,
            'storage'      => self::dirSize(KS_STORAGE),
            'backups'      => self::dirSize(KS_ROOT . '/backups'),
            'low'          => $low,
        ];
    }

    private static function extensionVersion(string $name): ?string
    {
        if ($name === 'openssl' && defined('OPENSSL_VERSION_TEXT')) {
            return OPENSSL_VERSION_TEXT;
        }
        if ($name === 'curl' && function_exists('curl_version')) {
            $v = curl_version();
            return trim(($v['version'] ?? '') . ' ' . ($v['ssl_version'] ?? ''));
        }
        if ($name === 'sodium' && defined('SODIUM_LIBRARY_VERSION')) {
            return 'libsodium ' . SODIUM_LIBRARY_VERSION;
        }
        $version = phpversion($name);
        return is_string($version) && $version !== '' ? $version : null;
    }

    private static function minor(string $version): string
    {
        return implode('.', array_slice(explode('.', $version), 0, 2));
    }

    private static function dirSize(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $size = 0;
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $item) {
                /** @var \SplFileInfo $item */
                if ($item->isFile() && !$item->isLink()) {
                    $size += (int) $item->getSize();
                }
            }
        } catch (\Throwable) {
            // Datei während des Zählens gelöscht o. Ä. – Näherungswert genügt
        }
        return $size;
    }
}
