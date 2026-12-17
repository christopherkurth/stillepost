<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Dateibasierte Ablage verschlüsselter Shares.
 *
 *   storage/temp/uploads/<id>/meta.json + chunk-000000.bin …   (Upload läuft)
 *   storage/shares/<id>/meta.json        + chunk-000000.bin …   (aktiver Share)
 *   storage/shares/<id>/meta.json                              (Verlauf, ohne Inhalt)
 *
 * Der Server sieht nur Chiffretext. Jeder Chunk ist IV (12 B) + Ciphertext + GCM-Tag (16 B).
 *
 * Lebenszyklus (meta.json → status):
 *   active  → burned   Empfänger hat entschlüsselt (Burn after reading)
 *           → deleted  im Dashboard gelöscht
 *           → expired  Ablaufzeit erreicht (beim Zugriff oder per Cronjob)
 * Beim Schließen werden Chunks und verschlüsseltes Manifest sofort gelöscht. Nur die
 * Metadaten bleiben bis audit_expires_at (closed_at + audit_retention_days) für den
 * Verlauf im Dashboard erhalten und werden danach vollständig entfernt.
 * Öffentlich ist ausschließlich status 'active' abrufbar.
 */
final class ShareStore
{
    /**
     * Neue IDs haben 22 Zeichen (16 Zufallsbytes). 4 bis 64 Zeichen und „~“ vergab nur 26.12.19; das Muster
     * lässt sie zu, damit Drop-Links, Eingänge und Verlaufseinträge von damals erreichbar bleiben.
     */
    public const ID_PATTERN = '/^[A-Za-z0-9_~-]{4,64}$/D';
    public const GCM_OVERHEAD = 28;
    public const STATUS_ACTIVE = 'active';
    public const STATUS_BURNED = 'burned';
    public const STATUS_DELETED = 'deleted';
    public const STATUS_EXPIRED = 'expired';
    private const CLOSED_STATUSES = [self::STATUS_BURNED, self::STATUS_DELETED, self::STATUS_EXPIRED];
    /** Felder, die beim Schließen aus meta.json entfernt werden (verschlüsselte bzw. nicht mehr nötige Daten). */
    private const CLOSED_DROP_FIELDS = ['manifest', 'kdf', 'burn_hash', self::STORED_KEY_FIELD];
    /**
     * Nur 26.12.19 speicherte hier den Schlüssel eines Shares. Zu solchen Shares gibt es keinen
     * gültigen Link mehr. get(), list() und cleanup() schließen sie und löschen dabei Schlüssel und Inhalt.
     */
    private const STORED_KEY_FIELD = 'share_key';
    public const MAX_MANIFEST = 65536;
    private const MIN_ITERATIONS = 100000;
    private const MAX_ITERATIONS = 10000000;

    private readonly string $sharesDir;
    private readonly string $uploadsDir;

    public function __construct()
    {
        $this->sharesDir = KS_STORAGE . '/shares';
        $this->uploadsDir = KS_STORAGE . '/temp/uploads';
    }

    public static function isValidId(string $id): bool
    {
        return (bool) preg_match(self::ID_PATTERN, $id);
    }

    /**
     * Effektive Klartext-Chunkgröße: config chunk_size, aber sicher unter PHPs
     * post_max_size (sonst käme der Request-Body leer an).
     */
    public static function chunkSize(): int
    {
        $size = max(65536, Config::int('chunk_size'));
        $post = self::iniBytes((string) ini_get('post_max_size'));
        if ($post > 0) {
            $size = min($size, $post - 65536);
        }
        return max(65536, intdiv($size, 65536) * 65536);
    }

    // ------------------------------------------------------------------
    // Upload
    // ------------------------------------------------------------------

    /** @return array{id: string, chunk_size: int, chunk_count: int} */
    public function createUpload(array $user, array $in): array
    {
        $type = (string) ($in['type'] ?? '');
        if (!in_array($type, ['text', 'file'], true)) {
            throw ShareException::make('error.bad_request');
        }

        $size = filter_var($in['size'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($size === false) {
            throw ShareException::make('error.bad_request');
        }
        if ($type === 'text') {
            $max = Config::int('max_text_size');
            if ($size < 1 || $size > $max) {
                throw ShareException::make('share.err.text_too_large', 413, ['max' => format_bytes($max)]);
            }
        } else {
            $max = Config::int('max_file_size');
            if ($size > $max) {
                throw ShareException::make('share.err.file_too_large', 413, ['max' => format_bytes($max)]);
            }
        }

        $chunkSize = self::chunkSize();
        $chunkCount = max(1, (int) ceil($size / $chunkSize));
        if ((int) ($in['chunk_count'] ?? -1) !== $chunkCount) {
            throw ShareException::make('error.bad_request');
        }

        $expiryKey = (string) ($in['expiry'] ?? '');
        $options = (array) Config::get('expiry_options', []);
        if (!isset($options[$expiryKey]) || (int) $options[$expiryKey] <= 0) {
            throw ShareException::make('error.bad_request');
        }

        $hasPassword = ($in['has_password'] ?? '') === '1';
        $kdf = null;
        if ($hasPassword) {
            $salt = self::b64urlDecode((string) ($in['salt'] ?? ''));
            $iterations = (int) ($in['iterations'] ?? 0);
            if ($salt === null || strlen($salt) !== 16 || $iterations < self::MIN_ITERATIONS || $iterations > self::MAX_ITERATIONS) {
                throw ShareException::make('error.bad_request');
            }
            $kdf = ['name' => 'PBKDF2-SHA256', 'salt' => (string) $in['salt'], 'iterations' => $iterations];
        }

        $burnHash = strtolower((string) ($in['burn_hash'] ?? ''));
        if (!preg_match('/^[0-9a-f]{64}$/D', $burnHash)) {
            throw ShareException::make('error.bad_request');
        }

        $salutation = (string) ($in['salutation'] ?? 'du');
        if (!I18n::isValidSalutation($salutation)) {
            throw ShareException::make('error.bad_request');
        }

        $domain = self::parseDomain($in['domain'] ?? null);

        $id = $this->newId();
        $meta = [
            'format'          => 1,
            'id'              => $id,
            'type'            => $type,
            'filename'        => $type === 'file' ? self::sanitizeFilename((string) ($in['filename'] ?? '')) : null,
            'size'            => $size,
            'chunk_size'      => $chunkSize,
            'chunk_count'     => $chunkCount,
            'expiry'          => $expiryKey,
            'expiry_seconds'  => (int) $options[$expiryKey],
            'burn'            => ($in['burn'] ?? '') === '1',
            'note'            => self::sanitizeNote((string) ($in['note'] ?? '')),
            'has_password'    => $hasPassword,
            'kdf'             => $kdf,
            'burn_hash'       => $burnHash,
            'salutation'      => $salutation,
            'domain'          => $domain,
            'created_by'      => $user['username'],
            'created_by_name' => $user['display_name'],
            'upload_started'  => time(),
            'view_count'      => 0,
            'last_viewed_at'  => null,
        ];

        Fs::ensureDir($this->uploadsDir . '/' . $id, 0700);
        JsonFile::write($this->uploadsDir . '/' . $id . '/meta.json', $meta);

        return ['id' => $id, 'chunk_size' => $chunkSize, 'chunk_count' => $chunkCount];
    }

    /**
     * Domains, die beim Erstellen für den Share-Link gewählt werden dürfen: alle Domain-Profile
     * plus der aktuelle Hostname (falls nicht konfiguriert). Reihenfolge: aktueller Host zuerst.
     *
     * @return list<string>
     */
    public static function allowedDomains(): array
    {
        $domains = array_keys(Settings::activeDomains());
        $current = Settings::currentHost();
        if ($current !== null) {
            $domains = array_values(array_unique([$current, ...$domains]));
        }
        return $domains;
    }

    /**
     * Gewählte Domain für einen Link (Multi-Domain-Betrieb) prüfen: nur konfigurierte Domains oder
     * der aktuelle Hostname, null = keine Auswahl. Rein informativ (Dashboard-Badge) – Links
     * funktionieren über jede Domain, die auf die Instanz zeigt.
     */
    public static function parseDomain(mixed $value): ?string
    {
        $raw = is_string($value) ? trim($value) : '';
        if ($raw === '') {
            return null;
        }
        $domain = Settings::normalizeHost($raw);
        if ($domain === null || !in_array($domain, self::allowedDomains(), true)) {
            throw ShareException::make('error.bad_request');
        }
        return $domain;
    }

    /** @param resource $input Roher Request-Body (php://input) */
    public function storeChunk(array $user, string $id, int $index, $input): void
    {
        $meta = $this->loadUpload($user, $id);
        if ($index < 0 || $index >= $meta['chunk_count']) {
            throw ShareException::make('error.bad_request');
        }
        $expected = self::expectedChunkLength($meta, $index);
        $dir = $this->uploadsDir . '/' . $id;
        $tmp = $dir . '/.chunk-' . bin2hex(random_bytes(6)) . '.tmp';

        $out = fopen($tmp, 'wb');
        if ($out === false) {
            throw new \RuntimeException('Cannot write chunk.');
        }
        $copied = stream_copy_to_stream($input, $out, $expected + 1);
        fclose($out);

        if ($copied !== $expected) {
            @unlink($tmp);
            throw ShareException::make('share.err.chunk_size', 400);
        }
        if (!@rename($tmp, $this->chunkPath($dir, $index))) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot store chunk.');
        }
    }

    public function finalizeUpload(array $user, string $id, string $manifest): array
    {
        $meta = $this->loadUpload($user, $id);
        $dir = $this->uploadsDir . '/' . $id;

        for ($i = 0; $i < $meta['chunk_count']; $i++) {
            $path = $this->chunkPath($dir, $i);
            clearstatcache(true, $path);
            if (!is_file($path) || filesize($path) !== self::expectedChunkLength($meta, $i)) {
                throw ShareException::make('share.err.incomplete', 409);
            }
        }

        $raw = self::b64urlDecode($manifest);
        if ($raw === null || strlen($raw) < self::GCM_OVERHEAD || strlen($raw) > self::MAX_MANIFEST) {
            throw ShareException::make('error.bad_request');
        }

        $now = time();
        $meta['manifest'] = $manifest;
        $meta['status'] = self::STATUS_ACTIVE;
        $meta['created_at'] = $now;
        $meta['expires_at'] = $now + (int) $meta['expiry_seconds'];
        unset($meta['upload_started']);
        JsonFile::write($dir . '/meta.json', $meta);

        Fs::ensureDir($this->sharesDir, 0700);
        if (!@rename($dir, $this->sharesDir . '/' . $id)) {
            throw new \RuntimeException('Cannot publish share.');
        }
        // Dauerhafte Statistik (überlebt Burn, Löschen und das Entfernen aus dem Verlauf)
        (new ShareStats())->recordSafely($meta);
        return self::dashboardView($meta);
    }

    public function abortUpload(array $user, string $id): void
    {
        $this->loadUpload($user, $id);
        Fs::rrmdir($this->uploadsDir . '/' . $id);
    }

    // ------------------------------------------------------------------
    // Shares
    // ------------------------------------------------------------------

    /** Status eines Shares; meta.json aus v0.1.0/v0.2.0 ohne Feld gilt als aktiv. */
    public static function status(array $meta): string
    {
        $status = $meta['status'] ?? self::STATUS_ACTIVE;
        return in_array($status, self::CLOSED_STATUSES, true) ? $status : self::STATUS_ACTIVE;
    }

    /**
     * Aktiven Share laden. Geschlossene Shares (Verlauf) gelten öffentlich als nicht vorhanden;
     * ein abgelaufener aktiver Share wird dabei in den Status 'expired' überführt.
     */
    public function get(string $id): ?array
    {
        $meta = $this->read($id);
        if ($meta === null || self::status($meta) !== self::STATUS_ACTIVE) {
            return null;
        }
        if (self::isPastExpiry($meta)) {
            $this->close($id, self::STATUS_EXPIRED);
            return null;
        }
        if (isset($meta[self::STORED_KEY_FIELD])) {
            $this->close($id, self::STATUS_DELETED);
            return null;
        }
        return $meta;
    }

    /**
     * Dashboard-Daten: aktive Shares (neueste zuerst) und Verlauf der letzten
     * audit_retention_days Tage (zuletzt beendete zuerst). Abgelaufene aktive Shares
     * werden dabei geschlossen, Verlaufseinträge nach Fristende entfernt.
     *
     * @return array{active: list<array>, history: list<array>}
     */
    public function list(): array
    {
        $active = [];
        $history = [];
        foreach (glob($this->sharesDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);
            $meta = $this->get($id) ?? $this->read($id);
            if ($meta === null) {
                continue;
            }
            if (self::status($meta) === self::STATUS_ACTIVE) {
                $active[] = self::dashboardView($meta);
            } elseif (self::isPastAudit($meta)) {
                $this->purge($id);
            } else {
                $history[] = self::dashboardView($meta);
            }
        }
        usort($active, static fn (array $a, array $b): int => $b['created_at'] <=> $a['created_at']);
        usort($history, static fn (array $a, array $b): int => $b['closed_at'] <=> $a['closed_at']);
        return ['active' => $active, 'history' => $history];
    }

    /** Manuelles Löschen im Dashboard: Inhalt sofort weg, Eintrag wandert in den Verlauf. */
    public function delete(string $id, ?array $user = null): bool
    {
        $meta = $this->read($id);
        if ($meta === null || self::status($meta) !== self::STATUS_ACTIVE) {
            return false;
        }
        // Inzwischen abgelaufen, aber noch nicht vom Cronjob erfasst: ehrlich als „abgelaufen“ führen
        $status = self::isPastExpiry($meta) ? self::STATUS_EXPIRED : self::STATUS_DELETED;
        return $this->close($id, $status, $user);
    }

    /**
     * Share schließen: Chunks und verschlüsseltes Manifest endgültig löschen, Status und
     * Zeitpunkte in meta.json festhalten. Bei audit_retention_days = 0 wird alles entfernt.
     * Gibt false zurück, wenn der Share nicht (mehr) aktiv ist – z. B. weil ein paralleler
     * Request ihn bereits geschlossen hat.
     */
    public function close(string $id, string $status, ?array $user = null): bool
    {
        if (!in_array($status, self::CLOSED_STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid status: ' . $status);
        }
        $lock = $this->lockShare($id);
        if ($lock === null) {
            return false;
        }
        $dir = $this->sharesDir . '/' . $id;
        try {
            // Unter der Sperre neu lesen: Zählen, Burn und Löschen laufen nie gleichzeitig
            $meta = $this->read($id);
            if ($meta === null || self::status($meta) !== self::STATUS_ACTIVE) {
                return false;
            }
            $retentionDays = self::auditRetentionDays();
            if ($retentionDays === 0) {
                Fs::rrmdir($dir);
                return true;
            }

            $now = time();
            foreach (self::CLOSED_DROP_FIELDS as $field) {
                unset($meta[$field]);
            }
            $meta['status'] = $status;
            // Abgelaufen zählt ab der Ablaufzeit, nicht ab dem (späteren) Cronjob-Lauf
            $meta['closed_at'] = $status === self::STATUS_EXPIRED
                ? min($now, (int) ($meta['expires_at'] ?? $now))
                : $now;
            $meta['audit_expires_at'] = $meta['closed_at'] + $retentionDays * 86400;
            $meta['closed_by'] = $status === self::STATUS_DELETED && $user !== null
                ? (string) ($user['display_name'] ?? $user['username'] ?? '')
                : null;
            $meta['view_count'] = max(0, (int) ($meta['view_count'] ?? 0));
            $meta['last_viewed_at'] = isset($meta['last_viewed_at']) ? (int) $meta['last_viewed_at'] : null;

            // Erst den Status schreiben (Share ist ab sofort öffentlich weg), dann die Nutzdaten löschen
            JsonFile::write($dir . '/meta.json', $meta);
            $this->removePayload($dir);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return true;
    }

    /** Verlaufseintrag vorzeitig endgültig entfernen („Aus Verlauf entfernen“). Nur für geschlossene Shares. */
    public function removeFromHistory(string $id): bool
    {
        $meta = $this->read($id);
        if ($meta === null || self::status($meta) === self::STATUS_ACTIVE) {
            return false;
        }
        $this->purge($id);
        return true;
    }

    /** Share-Verzeichnis vollständig löschen (unter derselben Sperre wie recordView/close). */
    private function purge(string $id): void
    {
        if (!self::isValidId($id)) {
            return;
        }
        $lock = $this->lockShare($id);
        try {
            Fs::rrmdir($this->sharesDir . '/' . $id);
        } finally {
            if ($lock !== null) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /** Alle Nutzdaten (Chunks, temporäre Dateien) eines Share-Verzeichnisses löschen; meta.json und Lock bleiben. */
    private function removePayload(string $dir): int
    {
        $removed = 0;
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..' || $name === 'meta.json' || $name === '.view.lock') {
                continue;
            }
            $path = $dir . '/' . $name;
            if (is_dir($path) && !is_link($path)) {
                Fs::rrmdir($path);
                $removed++;
            } elseif (@unlink($path)) {
                $removed++;
            }
        }
        return $removed;
    }

    private function read(string $id): ?array
    {
        if (!self::isValidId($id)) {
            return null;
        }
        $path = $this->sharesDir . '/' . $id . '/meta.json';
        $meta = is_file($path) ? JsonFile::read($path) : null;
        return ($meta !== null && ($meta['id'] ?? null) === $id) ? $meta : null;
    }

    private static function isPastExpiry(array $meta): bool
    {
        return (int) ($meta['expires_at'] ?? 0) <= time();
    }

    /**
     * Ist die Aufbewahrungsfrist eines Verlaufseintrags vorbei? Eine nachträglich verkürzte
     * audit_retention_days greift auch für bestehende Einträge (Datensparsamkeit);
     * eine Verlängerung verlängert bereits gesetzte Fristen nicht.
     */
    private static function isPastAudit(array $meta): bool
    {
        $expiresAt = (int) ($meta['audit_expires_at'] ?? 0);
        if (isset($meta['closed_at'])) {
            $expiresAt = min($expiresAt, (int) $meta['closed_at'] + self::auditRetentionDays() * 86400);
        }
        return $expiresAt <= time();
    }

    public static function auditRetentionDays(): int
    {
        return max(0, Config::int('audit_retention_days'));
    }

    /**
     * Erfolgreiches Öffnen durch einen Empfänger zählen (view_count + last_viewed_at).
     *
     * Wird von api.php beim Abruf von Chunk 0 aufgerufen: Den lädt der Empfänger erst,
     * nachdem das Manifest mit Schlüssel (und ggf. Passwort) entschlüsselt wurde.
     * Link-Previews, die nur view.php laden, zählen daher nicht.
     *
     * Fehler werden verschluckt – der Download darf am Zähler nie scheitern.
     */
    public function recordView(string $id): void
    {
        if (!self::isValidId($id)) {
            return;
        }
        $lock = $this->lockShare($id);
        if ($lock === null) {
            return;
        }
        try {
            // Unter der Sperre neu lesen: Der Share könnte inzwischen geschlossen sein.
            // Kein JsonFile::update(): Das würde Verzeichnis und Datei neu anlegen.
            $path = $this->sharesDir . '/' . $id . '/meta.json';
            $meta = $this->read($id);
            if ($meta === null || self::status($meta) !== self::STATUS_ACTIVE || self::isPastExpiry($meta)) {
                return;
            }
            $meta['view_count'] = max(0, (int) ($meta['view_count'] ?? 0)) + 1;
            $meta['last_viewed_at'] = time();
            // Atomar (tmp + rename): parallele Leser sehen nie eine halbe Datei
            JsonFile::write($path, $meta);
        } catch (\Throwable $e) {
            error_log('StillePost: recordView failed: ' . $e->getMessage());
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Exklusive Sperre pro Share über eine eigene Lock-Datei (meta.json wird per rename
     * ersetzt und eignet sich daher nicht als Sperrobjekt). Legt das Share-Verzeichnis
     * nie an: Existiert es nicht, gibt es null zurück.
     *
     * @return resource|null
     */
    private function lockShare(string $id)
    {
        $dir = $this->sharesDir . '/' . $id;
        if (!is_dir($dir)) {
            return null;
        }
        $handle = @fopen($dir . '/.view.lock', 'c');
        if ($handle === false) {
            return null;
        }
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            return null;
        }
        return $handle;
    }

    public function chunkFile(array $meta, int $index): ?string
    {
        if ($index < 0 || $index >= (int) $meta['chunk_count']) {
            return null;
        }
        $path = $this->chunkPath($this->sharesDir . '/' . $meta['id'], $index);
        return is_file($path) ? $path : null;
    }

    /**
     * Burn after reading: Löschen nur mit Nachweis der erfolgreichen Entschlüsselung.
     * Das Token steckt ausschließlich im verschlüsselten Manifest.
     */
    public function burn(string $id, #[\SensitiveParameter] string $token): void
    {
        $meta = $this->get($id);
        if ($meta === null) {
            throw ShareException::make('share.err.not_found', 404);
        }
        if (empty($meta['burn'])) {
            throw ShareException::make('error.bad_request');
        }
        $raw = self::b64urlDecode($token);
        if ($raw === null || strlen($raw) !== 32 || !hash_equals((string) $meta['burn_hash'], hash('sha256', $raw))) {
            throw ShareException::make('error.forbidden', 403);
        }
        $this->close($id, self::STATUS_BURNED);
    }

    /** Felder für den Empfänger – ohne Notiz, Ersteller und Klartext-Dateinamen. */
    public static function publicView(array $meta): array
    {
        return [
            'id'           => $meta['id'],
            'type'         => $meta['type'],
            'size'         => (int) $meta['size'],
            'chunk_size'   => (int) $meta['chunk_size'],
            'chunk_count'  => (int) $meta['chunk_count'],
            'has_password' => (bool) $meta['has_password'],
            'kdf'          => $meta['kdf'],
            'manifest'     => $meta['manifest'],
            'burn'         => (bool) $meta['burn'],
            'expires_at'   => (int) $meta['expires_at'],
        ];
    }

    /** Felder für das gemeinsame Dashboard. */
    public static function dashboardView(array $meta): array
    {
        $status = self::status($meta);
        $closed = $status !== self::STATUS_ACTIVE;
        return [
            'id'           => $meta['id'],
            'type'         => $meta['type'],
            'filename'     => $meta['filename'],
            'size'         => (int) $meta['size'],
            'note'         => (string) $meta['note'],
            'created_by'   => (string) ($meta['created_by_name'] ?? $meta['created_by']),
            'created_at'   => (int) $meta['created_at'],
            'expires_at'   => (int) $meta['expires_at'],
            'burn'         => (bool) $meta['burn'],
            'has_password' => (bool) $meta['has_password'],
            // Abwärtskompatibel: Shares aus v0.1.0 haben diese Felder noch nicht
            'view_count'     => max(0, (int) ($meta['view_count'] ?? 0)),
            'last_viewed_at' => isset($meta['last_viewed_at']) ? (int) $meta['last_viewed_at'] : null,
            // Ab v0.3.0; ältere Shares gelten als aktiv bzw. per Du
            'salutation'       => I18n::isValidSalutation($meta['salutation'] ?? null) ? $meta['salutation'] : 'du',
            // Ab 26.12.13: gewählte Domain des Share-Links; ältere Shares ohne Feld → null (kein Badge)
            'domain'           => Settings::normalizeHost($meta['domain'] ?? null),
            'status'           => $status,
            'closed_at'        => $closed ? (int) ($meta['closed_at'] ?? 0) : null,
            'closed_by'        => $closed && !empty($meta['closed_by']) ? (string) $meta['closed_by'] : null,
            'audit_expires_at' => $closed ? (int) ($meta['audit_expires_at'] ?? 0) : null,
        ];
    }

    // ------------------------------------------------------------------
    // Cleanup
    // ------------------------------------------------------------------

    /**
     * Cronjob: abgelaufene aktive Shares schließen ('expired'), Verlaufseinträge nach
     * Fristende entfernen, liegengebliebene Nutzdaten geschlossener Shares löschen.
     *
     * @return array{expired: int, purged: int, payload: int, uploads: int}
     */
    public function cleanup(): array
    {
        $expired = 0;
        $purged = 0;
        $payload = 0;
        foreach (glob($this->sharesDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);
            $meta = $this->read($id);
            if ($meta === null) {
                // Defekt (z. B. abgebrochenes Schreiben) – nach einer Karenzzeit entfernen
                if (!self::isValidId($id) || filemtime($dir) < time() - 3600) {
                    Fs::rrmdir($dir);
                    $purged++;
                }
                continue;
            }
            if (self::status($meta) === self::STATUS_ACTIVE) {
                if (self::isPastExpiry($meta) && $this->close($id, self::STATUS_EXPIRED)) {
                    $expired++;
                    if (self::auditRetentionDays() === 0) {
                        $purged++;
                    }
                } elseif (isset($meta[self::STORED_KEY_FIELD])) {
                    $this->close($id, self::STATUS_DELETED);
                }
                continue;
            }
            if (self::isPastAudit($meta)) {
                $this->purge($id);
                $purged++;
            } else {
                // Falls beim Schließen ein Chunk nicht gelöscht werden konnte
                $payload += $this->removePayload($dir);
            }
        }

        $uploads = 0;
        $ttl = max(3600, Config::int('temp_upload_ttl'));
        foreach (glob($this->uploadsDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $meta = JsonFile::read($dir . '/meta.json');
            $started = (int) ($meta['upload_started'] ?? filemtime($dir));
            if ($started < time() - $ttl) {
                Fs::rrmdir($dir);
                $uploads++;
            }
        }
        return ['expired' => $expired, 'purged' => $purged, 'payload' => $payload, 'uploads' => $uploads];
    }

    // ------------------------------------------------------------------
    // Hilfen
    // ------------------------------------------------------------------

    private function loadUpload(array $user, string $id): array
    {
        if (!self::isValidId($id)) {
            throw ShareException::make('share.err.upload_missing', 404);
        }
        $meta = JsonFile::read($this->uploadsDir . '/' . $id . '/meta.json');
        if ($meta === null || ($meta['created_by'] ?? null) !== $user['username']) {
            throw ShareException::make('share.err.upload_missing', 404);
        }
        return $meta;
    }

    public static function expectedChunkLength(array $meta, int $index): int
    {
        $count = (int) $meta['chunk_count'];
        $chunk = (int) $meta['chunk_size'];
        $plain = $index < $count - 1 ? $chunk : (int) $meta['size'] - ($count - 1) * $chunk;
        return $plain + self::GCM_OVERHEAD;
    }

    private function chunkPath(string $dir, int $index): string
    {
        return sprintf('%s/chunk-%06d.bin', $dir, $index);
    }

    private function newId(): string
    {
        do {
            $id = self::b64urlEncode(random_bytes(16));
        } while (is_dir($this->sharesDir . '/' . $id) || is_dir($this->uploadsDir . '/' . $id));
        return $id;
    }

    public static function b64urlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function b64urlDecode(#[\SensitiveParameter] string $value): ?string
    {
        if ($value === '' || !preg_match('/^[A-Za-z0-9_-]+$/D', $value)) {
            return null;
        }
        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        return $decoded === false ? null : $decoded;
    }

    private static function sanitizeFilename(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name) ?? '';
        $name = trim($name, " .\t");
        if (strlen($name) > 255) {
            $name = function_exists('mb_strcut') ? mb_strcut($name, 0, 255, 'UTF-8') : substr($name, 0, 255);
        }
        return $name !== '' && preg_match('//u', $name) ? $name : 'file';
    }

    public static function sanitizeNote(string $note): string
    {
        $note = trim(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]+/u', '', $note) ?? '');
        if (!preg_match('//u', $note)) {
            return '';
        }
        $max = max(0, Config::int('max_note_length'));
        $length = function_exists('mb_strlen') ? mb_strlen($note, 'UTF-8') : strlen($note);
        if ($length > $max) {
            throw ShareException::make('share.err.note_too_long', 400, ['max' => $max]);
        }
        return $note;
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '0' || $value === '-1') {
            return 0;
        }
        $number = (int) $value;
        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
