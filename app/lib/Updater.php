<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Self-Updater über GitHub Releases (Pull-Prinzip).
 *
 * Quelle ist standardmäßig christopherkurth/stillepost. Forks können sie überschreiben, siehe source().
 *
 * Ablauf von install():
 *  1. Neuestes Release abfragen und mit version.json vergleichen
 *  2. Release-ZIP herunterladen, sicher entpacken, Paket prüfen
 *  3. Backup-ZIP des aktuellen Codes erstellen – es bleibt genau 1 Backup
 *  4. Code synchronisieren (config/, storage/, backups/ bleiben unberührt)
 *  5. Bei Fehlern beim Kopieren automatisch das Backup zurückspielen
 *
 * Achtung .htaccess: Auch public/.htaccess und die .htaccess im Projekt-Root kommen aus dem Release und
 * ersetzen die Dateien auf dem Server. In Releases deshalb immer nur die betroffenen Zeilen ändern,
 * nie die ganze Datei neu schreiben, und den Diff zum letzten Tag prüfen (siehe README, „Neues Release“).
 */
final class Updater
{
    /** Standard-Repository für Updates (öffentlich, kein Token nötig). */
    public const DEFAULT_OWNER = 'christopherkurth';
    public const DEFAULT_REPO = 'stillepost';

    /** Verzeichnisse, die gespiegelt werden (inkl. Entfernen nicht mehr vorhandener Dateien). */
    public const MANAGED_DIRS = ['app', 'public', 'cron', 'bin'];

    /** Werden nie gelesen, überschrieben oder gelöscht. */
    public const PROTECTED = ['config', 'storage', 'backups', '.git'];

    /** Dateien/Ordner, die beim Spiegeln nie gelöscht werden (z. B. vom Hoster angelegt). */
    private const PRESERVE = ['.well-known', '.user.ini', 'php.ini', 'error_log'];

    /** Dateien, die ein gültiges Paket enthalten muss. */
    private const REQUIRED = ['version.json', 'app/bootstrap.php', 'public/index.php'];

    private const MAX_DOWNLOAD = 200 * 1024 * 1024;
    private const MAX_UNPACKED = 500 * 1024 * 1024;
    private const BACKUP_PATTERN = '/^backup-v(.+)-(\d{8}-\d{6})\.zip$/D';

    private readonly string $root;
    private readonly string $backupDir;
    private readonly string $tempDir;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?? KS_ROOT, '/');
        $this->backupDir = $this->root . '/backups';
        $this->tempDir = $this->root . '/storage/temp';
    }

    /**
     * Wirksame Update-Quelle. Je Feld gilt der erste gesetzte Wert aus:
     *  1. storage/settings.json (github_owner, github_repo, github_token)
     *  2. config/config.php (github.owner, github.repo, github.token)
     *  3. Standard-Repository, ohne Token
     *
     * @return array{owner: string, repo: string, token: string}
     */
    public static function source(): array
    {
        $settings = Settings::github();
        // "OWNER" / "REPO" sind die Platzhalter aus früheren config.example.php und gelten als leer
        $pick = static function (string $key, string $placeholder, string $default) use ($settings): string {
            foreach ([$settings[$key], Config::get('github.' . $key, '')] as $value) {
                $value = is_string($value) ? trim($value) : '';
                if ($value !== '' && $value !== $placeholder) {
                    return $value;
                }
            }
            return $default;
        };
        return [
            'owner' => $pick('owner', 'OWNER', self::DEFAULT_OWNER),
            'repo'  => $pick('repo', 'REPO', self::DEFAULT_REPO),
            'token' => $pick('token', '', ''),
        ];
    }

    /** false nur bei einer ungültigen eigenen Angabe. Sie fällt bewusst nicht still auf den Standard zurück. */
    public function isConfigured(): bool
    {
        $source = self::source();
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9-]*$/D', $source['owner']) === 1
            && preg_match('/^(?!\.{1,2}$)[A-Za-z0-9._-]+$/D', $source['repo']) === 1;
    }

    /**
     * @return array{current: string, latest: string, tag: string, name: string, notes: string,
     *               published_at: ?string, html_url: ?string, update_available: bool}
     */
    public function check(): array
    {
        return $this->summarize($this->fetchLatestRelease());
    }

    /** @return array{version: string, previous: string, backup: string} */
    public function install(): array
    {
        $this->ensureRequirements();

        return $this->withLock(function (): array {
            $release = $this->fetchLatestRelease();
            $info = $this->summarize($release);
            if (!$info['update_available']) {
                throw new UpdateException(I18n::t('updater.err.no_update', ['version' => $info['current']]));
            }

            $previous = $info['current'];
            $work = $this->makeWorkDir();
            try {
                $zip = $work . '/release.zip';
                $this->downloadRelease($release, $zip);

                $staging = $work . '/staging';
                $this->extract($zip, $staging, true);
                @unlink($zip);
                $this->validatePackage($staging, $info['latest']);

                $backup = $this->createBackup($previous);
                $this->pruneBackups($backup);

                try {
                    $this->sync($staging);
                    Version::write($info['latest']);
                } catch (\Throwable $e) {
                    $this->rollback($backup, $work);
                    $error = str_replace($this->root . '/', '', $e->getMessage());
                    throw new UpdateException(I18n::t('updater.err.sync_restored', ['error' => $error]), 0, $e);
                }
            } finally {
                Fs::rrmdir($work);
            }

            $this->resetOpcache();
            return ['version' => $info['latest'], 'previous' => $previous, 'backup' => basename($backup)];
        });
    }

    /** Vorherige Version aus dem Backup wiederherstellen. */
    public function restore(): array
    {
        $this->ensureRequirements();

        return $this->withLock(function (): array {
            $backup = $this->latestBackup();
            if ($backup === null) {
                throw new UpdateException(I18n::t('updater.err.no_backup'));
            }
            $current = Version::current();
            $work = $this->makeWorkDir();
            try {
                $this->rollback($this->backupDir . '/' . $backup['file'], $work);
            } finally {
                Fs::rrmdir($work);
            }
            $this->resetOpcache();

            $data = JsonFile::read($this->root . '/version.json');
            return ['version' => (string) ($data['version'] ?? '?'), 'previous' => $current];
        });
    }

    /** @return array{file: string, version: string, created: int, size: int}|null */
    public function latestBackup(): ?array
    {
        $latest = null;
        foreach (glob($this->backupDir . '/backup-*.zip') ?: [] as $path) {
            if (!preg_match(self::BACKUP_PATTERN, basename($path), $m)) {
                continue;
            }
            $created = (int) filemtime($path);
            if ($latest === null || $created > $latest['created']) {
                $latest = ['file' => basename($path), 'version' => $m[1], 'created' => $created, 'size' => (int) filesize($path)];
            }
        }
        return $latest;
    }

    // ------------------------------------------------------------------
    // GitHub
    // ------------------------------------------------------------------

    private function fetchLatestRelease(): array
    {
        if (!$this->isConfigured()) {
            throw new UpdateException(I18n::t('updater.err.not_configured'));
        }
        if (!function_exists('curl_init')) {
            throw new UpdateException(I18n::t('updater.err.requirements', ['ext' => 'curl']));
        }

        $source = self::source();
        $url = rtrim((string) Config::get('github.api_base'), '/')
            . '/repos/' . rawurlencode($source['owner'])
            . '/' . rawurlencode($source['repo'])
            . '/releases/latest';

        [$status, $body] = $this->http($url, ['Accept: application/vnd.github+json']);

        if ($status === 401 || $status === 403) {
            throw new UpdateException(I18n::t('updater.err.auth', ['status' => $status]));
        }
        if ($status === 404) {
            throw new UpdateException(I18n::t('updater.err.not_found'));
        }
        if ($status !== 200) {
            throw new UpdateException(I18n::t('updater.err.http', ['status' => $status]));
        }

        try {
            $release = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $release = null;
        }
        if (!is_array($release)) {
            throw new UpdateException(I18n::t('updater.err.response'));
        }
        return $release;
    }

    /**
     * Release-Daten auswerten. Der Tag muss SemVer (v1.0.0) oder CalVer (v26.12.3) sein.
     */
    private function summarize(array $release): array
    {
        $tag = (string) ($release['tag_name'] ?? '');
        $latest = Version::normalize($tag);
        if ($latest === null) {
            throw new UpdateException(I18n::t('updater.err.invalid_tag', ['tag' => $tag]));
        }
        $current = Version::current();
        $htmlUrl = (string) ($release['html_url'] ?? '');

        return [
            'current'          => $current,
            'latest'           => $latest,
            'tag'              => $tag,
            'name'             => (string) ($release['name'] ?? $tag),
            'notes'            => (string) ($release['body'] ?? ''),
            'published_at'     => isset($release['published_at']) ? (string) $release['published_at'] : null,
            'html_url'         => str_starts_with($htmlUrl, 'https://') ? $htmlUrl : null,
            'update_available' => Version::isNewer($latest, $current),
        ];
    }

    private function downloadRelease(array $release, string $target): void
    {
        // Bevorzugt ein angehängtes .zip-Asset, sonst das automatische Quellcode-Archiv
        $url = null;
        $accept = 'application/vnd.github+json';
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            if (is_array($asset) && str_ends_with(strtolower((string) ($asset['name'] ?? '')), '.zip') && !empty($asset['url'])) {
                $url = (string) $asset['url'];
                $accept = 'application/octet-stream';
                break;
            }
        }
        $url ??= (string) ($release['zipball_url'] ?? '');
        if ($url === '') {
            throw new UpdateException(I18n::t('updater.err.no_zip'));
        }

        [$status] = $this->http($url, ['Accept: ' . $accept], $target);
        if ($status !== 200 || !is_file($target) || filesize($target) === 0) {
            throw new UpdateException(I18n::t('updater.err.download', ['status' => $status]));
        }
    }

    /**
     * HTTP-GET mit manueller Redirect-Behandlung: Der Token wird nur an den
     * API-Host gesendet, nie an Download-Server (codeload/objects).
     *
     * @return array{0: int, 1: string}
     */
    private function http(string $url, array $headers, ?string $sinkFile = null): array
    {
        $api = parse_url((string) Config::get('github.api_base'));
        $apiHost = strtolower((string) ($api['host'] ?? ''));
        $apiScheme = strtolower((string) ($api['scheme'] ?? 'https'));
        $token = self::source()['token'];

        for ($hop = 0; $hop < 6; $hop++) {
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            if ($host === '' || !($scheme === 'https' || ($scheme === 'http' && $apiScheme === 'http'))) {
                throw new UpdateException(I18n::t('updater.err.insecure_url'));
            }

            $requestHeaders = $headers;
            $requestHeaders[] = 'User-Agent: StillePost-Updater/' . Version::current();
            $requestHeaders[] = 'X-GitHub-Api-Version: 2022-11-28';
            if ($token !== '' && $host === $apiHost) {
                $requestHeaders[] = 'Authorization: Bearer ' . $token;
            }

            $location = null;
            $sink = null;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_HTTPHEADER     => $requestHeaders,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT        => 600,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_MAXFILESIZE_LARGE => self::MAX_DOWNLOAD,
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$location): int {
                    if (stripos($line, 'location:') === 0) {
                        $location = trim(substr($line, 9));
                    }
                    return strlen($line);
                },
            ]);
            if ($sinkFile !== null) {
                $sink = fopen($sinkFile, 'wb');
                if ($sink === false) {
                    throw new UpdateException(I18n::t('updater.err.write'));
                }
                curl_setopt($ch, CURLOPT_FILE, $sink);
            } else {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            }

            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            if ($sink !== null) {
                fclose($sink);
            }

            if ($body === false) {
                throw new UpdateException(I18n::t('updater.err.network', ['error' => $error]));
            }

            if (in_array($status, [301, 302, 303, 307, 308], true) && $location) {
                if (str_starts_with($location, '/')) {
                    $location = $scheme . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $location;
                }
                $url = $location;
                continue;
            }

            return [$status, is_string($body) ? $body : ''];
        }

        throw new UpdateException(I18n::t('updater.err.redirects'));
    }

    // ------------------------------------------------------------------
    // Paket & Backup
    // ------------------------------------------------------------------

    /** ZIP sicher entpacken (Schutz vor Zip-Slip, Symlinks und Zip-Bomben). */
    private function extract(string $zipFile, string $dest, bool $stripTopLevel): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new UpdateException(I18n::t('updater.err.zip_open'));
        }

        try {
            $names = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');
                if ($name === ''
                    || str_contains($name, "\0")
                    || str_contains($name, '\\')
                    || str_contains($name, ':')
                    || str_starts_with($name, '/')
                    || preg_match('#(^|/)\.\.(/|$)#', $name)
                ) {
                    throw new UpdateException(I18n::t('updater.err.zip_unsafe'));
                }
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr)
                    && $opsys === \ZipArchive::OPSYS_UNIX
                    && (($attr >> 16) & 0170000) === 0120000
                ) {
                    throw new UpdateException(I18n::t('updater.err.zip_unsafe'));
                }
                $total += (int) ($stat['size'] ?? 0);
                if ($total > self::MAX_UNPACKED) {
                    throw new UpdateException(I18n::t('updater.err.zip_too_large'));
                }
                $names[$i] = $name;
            }

            // GitHub-Zipballs enthalten einen Ordner "owner-repo-sha/" – diesen abstreifen
            $prefix = '';
            if ($stripTopLevel && $names !== []) {
                $first = explode('/', reset($names), 2)[0] . '/';
                $allShare = true;
                foreach ($names as $name) {
                    if (!str_starts_with($name, $first) && $name !== rtrim($first, '/')) {
                        $allShare = false;
                        break;
                    }
                }
                if ($allShare && !in_array(rtrim($first, '/'), self::REQUIRED, true)) {
                    $prefix = $first;
                }
            }

            Fs::ensureDir($dest);
            foreach ($names as $i => $name) {
                $rel = substr($name, strlen($prefix));
                if ($rel === '' || $rel === false) {
                    continue;
                }
                $target = $dest . '/' . $rel;
                if (str_ends_with($name, '/')) {
                    Fs::ensureDir($target);
                    continue;
                }
                Fs::ensureDir(dirname($target));
                $in = $zip->getStream($name);
                $out = fopen($target, 'wb');
                if ($in === false || $out === false) {
                    throw new UpdateException(I18n::t('updater.err.zip_open'));
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
            }
        } finally {
            $zip->close();
        }
    }

    private function validatePackage(string $staging, string $expectedVersion): void
    {
        foreach (self::REQUIRED as $file) {
            if (!is_file($staging . '/' . $file)) {
                throw new UpdateException(I18n::t('updater.err.package_invalid', ['file' => $file]));
            }
        }
        $data = JsonFile::read($staging . '/version.json');
        $version = (string) ($data['version'] ?? '');
        // Tag und version.json müssen identisch und gültig (SemVer oder CalVer) sein
        if ($version !== $expectedVersion || !Version::isValid($version)) {
            throw new UpdateException(I18n::t('updater.err.version_mismatch', [
                'package' => $version !== '' ? $version : '?',
                'tag'     => $expectedVersion,
            ]));
        }
    }

    /** ZIP des aktuellen Codes – ohne config/, storage/, backups/, .git. */
    private function createBackup(string $version): string
    {
        Fs::ensureDir($this->backupDir);
        $safe = preg_replace('/[^0-9A-Za-z.+\-]/', '_', $version);
        $file = $this->backupDir . '/backup-v' . $safe . '-' . date('Ymd-His') . '.zip';
        $tmp = $file . '.tmp';

        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new UpdateException(I18n::t('updater.err.backup'));
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $item): bool {
                    if ($item->isLink()) {
                        return false;
                    }
                    $rel = $this->relative($item->getPathname());
                    return !in_array(explode('/', $rel, 2)[0], self::PROTECTED, true);
                }
            ),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $rel = $this->relative($item->getPathname());
            $ok = $item->isDir() ? $zip->addEmptyDir($rel) : $zip->addFile($item->getPathname(), $rel);
            if (!$ok) {
                $zip->close();
                @unlink($tmp);
                throw new UpdateException(I18n::t('updater.err.backup'));
            }
        }

        if (!$zip->close() || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new UpdateException(I18n::t('updater.err.backup'));
        }
        return $file;
    }

    /** Aufbewahrungsregel: genau 1 Backup. */
    private function pruneBackups(string $keep): void
    {
        foreach (glob($this->backupDir . '/backup-*') ?: [] as $path) {
            if ($path !== $keep && is_file($path)) {
                @unlink($path);
            }
        }
    }

    /** Backup-ZIP entpacken und zurückspielen (inkl. Entfernen neuer Dateien). */
    private function rollback(string $backupFile, string $work): void
    {
        $dir = $work . '/rollback-' . bin2hex(random_bytes(4));
        $this->extract($backupFile, $dir, false);
        foreach (['version.json', 'app/bootstrap.php', 'public/index.php'] as $required) {
            if (!is_file($dir . '/' . $required)) {
                throw new UpdateException(I18n::t('updater.err.package_invalid', ['file' => $required]));
            }
        }
        $this->sync($dir);
    }

    // ------------------------------------------------------------------
    // Synchronisierung
    // ------------------------------------------------------------------

    /**
     * Code aus $source in das App-Verzeichnis übernehmen.
     *  - MANAGED_DIRS werden gespiegelt (neu/geändert kopieren, veraltete Dateien löschen)
     *  - neue Top-Level-Verzeichnisse werden angelegt (aber nie gelöscht)
     *  - Root-Dateien werden überschrieben
     *  - PROTECTED wird nie angefasst
     */
    private function sync(string $source): void
    {
        $entries = array_diff(scandir($source) ?: [], ['.', '..']);

        // 1. Kopieren
        foreach ($entries as $entry) {
            if (in_array($entry, self::PROTECTED, true)) {
                continue;
            }
            $src = $source . '/' . $entry;
            if (is_link($src)) {
                continue;
            }
            if (is_dir($src)) {
                $this->copyTree($src, $this->root . '/' . $entry);
            } else {
                Fs::copyAtomic($src, $this->root . '/' . $entry);
            }
        }

        // 2. Veraltete Dateien in verwalteten Verzeichnissen entfernen
        foreach (self::MANAGED_DIRS as $dir) {
            if (is_dir($source . '/' . $dir) && is_dir($this->root . '/' . $dir)) {
                $this->removeStale($source . '/' . $dir, $this->root . '/' . $dir);
            }
        }
    }

    private function copyTree(string $src, string $dst): void
    {
        if (is_file($dst) || is_link($dst)) {
            @unlink($dst);
        }
        Fs::ensureDir($dst);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isLink()) {
                continue;
            }
            $target = $dst . '/' . substr($item->getPathname(), strlen($src) + 1);
            if ($item->isDir()) {
                if (is_file($target) || is_link($target)) {
                    @unlink($target);
                }
                Fs::ensureDir($target);
            } elseif (!is_file($target) || filesize($target) !== $item->getSize()
                || hash_file('sha256', $target) !== hash_file('sha256', $item->getPathname())
            ) {
                Fs::copyAtomic($item->getPathname(), $target);
            }
        }
    }

    private function removeStale(string $src, string $dst): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dst, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $rel = substr($item->getPathname(), strlen($dst) + 1);
            if (array_intersect(explode('/', $rel), self::PRESERVE)) {
                continue;
            }
            $counterpart = $src . '/' . $rel;
            if ($item->isDir() && !$item->isLink()) {
                if (!is_dir($counterpart)) {
                    @rmdir($item->getPathname()); // nur wenn leer (geschützte Inhalte bleiben)
                }
            } elseif (!file_exists($counterpart)) {
                if (!@unlink($item->getPathname())) {
                    throw new \RuntimeException('Cannot remove obsolete file: ' . $rel);
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // Hilfen
    // ------------------------------------------------------------------

    private function ensureRequirements(): void
    {
        if (!function_exists('curl_init')) {
            throw new UpdateException(I18n::t('updater.err.requirements', ['ext' => 'curl']));
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new UpdateException(I18n::t('updater.err.requirements', ['ext' => 'zip']));
        }
        foreach ([$this->root, $this->root . '/app', $this->root . '/public'] as $dir) {
            if (!is_writable($dir)) {
                throw new UpdateException(I18n::t('updater.err.not_writable', ['dir' => $this->relative($dir) ?: '/']));
            }
        }
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withLock(callable $fn): mixed
    {
        Fs::ensureDir($this->tempDir);
        $handle = fopen($this->tempDir . '/update.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            throw new UpdateException(I18n::t('updater.err.locked'));
        }
        @set_time_limit(0);
        ignore_user_abort(true);
        try {
            return $fn();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function makeWorkDir(): string
    {
        $dir = $this->tempDir . '/update-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        Fs::ensureDir($dir, 0700);
        return $dir;
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace('\\', '/', substr($path, strlen($this->root))), '/');
    }

    private function resetOpcache(): void
    {
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        clearstatcache(true);
    }
}
