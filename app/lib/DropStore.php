<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Kunden-Drop-Links (Reverse Sharing): Externe laden über einen Einmal-Link genau einen
 * verschlüsselten Text oder eine Datei (max. 100 MB) für das Team hoch.
 *
 *   storage/drops/<id>/meta.json                       Status, Metadaten, Schlüsselmaterial
 *   storage/drops/<id>/.lock                           Sperrobjekt (flock)
 *   storage/drops/<id>/upload-<hash>/chunk-000000.bin  laufender Upload des Kunden
 *   storage/drops/<id>/payload/chunk-000000.bin        eingegangener Inhalt
 *
 * Lebenszyklus (meta.json → status):
 *   pending  → received  Kunde hat hochgeladen (genau einmal, unter exklusiver Sperre)
 *   pending  → expired   Link wurde bis expires_at nicht benutzt
 *   received → expired   drop_retention_days nach Eingang
 *   beide    → deleted   im Dashboard gelöscht
 * Beim Schließen werden Inhalt, Manifest und sämtliches Schlüsselmaterial sofort gelöscht; die
 * Metadaten bleiben wie bei Shares audit_retention_days Tage für den Verlauf erhalten.
 *
 * Verschlüsselung (Browser, assets/js/drop-crypto.js): AES-256-GCM für Chunks und Manifest, der
 * AES-Schlüssel ist per ECDH P-256 für den public_jwk des Drops verpackt. key_mode:
 *   plain     private_jwk liegt in meta.json – der Server könnte entschlüsseln
 *   password  nur private_jwk_enc: im Browser mit dem Passwort dieses Drop-Links verschlüsselt
 *             (PBKDF2 + AES-256-GCM). Der Server erhält weder Passwort noch Klartext-Schlüssel.
 * Drops aus 26.12.14 heißen dort 'simple' bzw. 'master' (Kopie des Team-Schlüssels, erkennbar an
 * key_id; es gilt das damalige Master-Passwort). keyMode() bildet beide auf die neuen Modi ab.
 *
 * Öffentlich sichtbar ist nur publicView(). Schlüsselmaterial liefert ausschließlich open().
 */
final class DropStore
{
    /** Höchstgröße des Klartexts in Bytes (100 MB) – bewusst nicht konfigurierbar. */
    public const MAX_SIZE = 104857600;

    public const STATUS_PENDING = 'pending';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_DELETED = 'deleted';
    public const STATUS_EXPIRED = 'expired';

    public const MODE_PLAIN = 'plain';
    public const MODE_PASSWORD = 'password';
    private const LEGACY_MODE_PLAIN = 'simple'; // 26.12.14

    /** Ein vor expires_at begonnener Upload darf so lange (Sekunden) noch fertig werden. */
    private const UPLOAD_GRACE = 3600;
    private const MIN_ITERATIONS = 600000;
    private const MAX_ITERATIONS = 10000000;

    /** Felder, die beim Schließen aus meta.json entfernt werden. */
    private const CLOSED_DROP_FIELDS = [
        'public_jwk', 'private_jwk', 'private_jwk_enc', 'key_id',
        'manifest', 'wrapped_key', 'ephemeral_jwk', 'upload',
    ];

    private readonly string $dir;

    public function __construct()
    {
        $this->dir = KS_STORAGE . '/drops';
    }

    /** Größter erlaubter Text in Bytes (Klartext). */
    public static function maxTextSize(): int
    {
        return min(self::MAX_SIZE, Config::int('max_text_size'));
    }

    public static function retentionDays(): int
    {
        return max(1, Config::int('drop_retention_days'));
    }

    /** @return array<string, int> Wählbare Gültigkeitsdauern */
    public static function expiryOptions(): array
    {
        return array_filter(
            array_map('intval', (array) Config::get('drop_expiry_options', [])),
            static fn (int $seconds): bool => $seconds > 0
        );
    }

    // ------------------------------------------------------------------
    // Prüfung des Schlüsselmaterials
    // ------------------------------------------------------------------

    /** Öffentlicher P-256-JWK, auf die nötigen Felder reduziert; null = ungültig. */
    public static function publicJwk(#[\SensitiveParameter] mixed $jwk): ?array
    {
        return self::jwk($jwk, ['x', 'y']);
    }

    /** Privater P-256-JWK, auf die nötigen Felder reduziert; null = ungültig. */
    public static function privateJwk(#[\SensitiveParameter] mixed $jwk): ?array
    {
        return self::jwk($jwk, ['x', 'y', 'd']);
    }

    /** Mit dem Passwort des Drop-Links verschlüsselter privater Schlüssel (siehe drop-crypto.js); null = ungültig. */
    public static function encryptedPrivateJwk(#[\SensitiveParameter] mixed $value): ?array
    {
        $value = self::decodeArray($value);
        $kdf = $value['kdf'] ?? null;
        if (!is_array($kdf) || ($value['v'] ?? null) !== 1 || ($kdf['name'] ?? null) !== 'PBKDF2-SHA256') {
            return null;
        }
        $iterations = $kdf['iterations'] ?? null;
        if (!is_int($iterations) || $iterations < self::MIN_ITERATIONS || $iterations > self::MAX_ITERATIONS
            || self::bytes($kdf['salt'] ?? null, 16, 16) === null || self::bytes($value['data'] ?? null, 100, 1024) === null
        ) {
            return null;
        }
        return [
            'v'    => 1,
            'kdf'  => ['name' => 'PBKDF2-SHA256', 'salt' => $kdf['salt'], 'iterations' => $iterations],
            'data' => $value['data'],
        ];
    }

    /** Modus eines Drops; ordnet auch die Bezeichnungen aus 26.12.14 zu. */
    public static function keyMode(array $meta): string
    {
        return in_array($meta['key_mode'] ?? null, [self::MODE_PLAIN, self::LEGACY_MODE_PLAIN], true)
            ? self::MODE_PLAIN
            : self::MODE_PASSWORD;
    }

    /**
     * Schlüsselmaterial eines neuen Drops. Widersprüchliche Angaben werden abgelehnt, statt still
     * einen anderen Schutz zu verwenden: Bei 'password' darf kein Klartext-Schlüssel ankommen.
     */
    private static function keysFromInput(string $mode, #[\SensitiveParameter] array $in): ?array
    {
        $public = self::publicJwk($in['public_jwk'] ?? null);
        if ($public === null) {
            return null;
        }
        if ($mode === self::MODE_PLAIN && !isset($in['private_jwk_enc'])) {
            $private = self::privateJwk($in['private_jwk'] ?? null);
            return $private !== null && $public === self::publicJwk($private)
                ? ['public_jwk' => $public, 'private_jwk' => $private]
                : null;
        }
        if ($mode === self::MODE_PASSWORD && !isset($in['private_jwk'])) {
            $private = self::encryptedPrivateJwk($in['private_jwk_enc'] ?? null);
            return $private !== null ? ['public_jwk' => $public, 'private_jwk_enc' => $private] : null;
        }
        return null;
    }

    private static function jwk(#[\SensitiveParameter] mixed $jwk, array $fields): ?array
    {
        $jwk = self::decodeArray($jwk);
        if (($jwk['kty'] ?? null) !== 'EC' || ($jwk['crv'] ?? null) !== 'P-256') {
            return null;
        }
        $out = ['kty' => 'EC', 'crv' => 'P-256'];
        foreach ($fields as $field) {
            if (self::bytes($jwk[$field] ?? null, 32, 32) === null) {
                return null;
            }
            $out[$field] = $jwk[$field];
        }
        return $out;
    }

    /** Array oder JSON-String (Formularfeld) als Array; sonst []. */
    private static function decodeArray(#[\SensitiveParameter] mixed $value): array
    {
        if (is_string($value) && strlen($value) <= 8192) {
            $value = json_decode($value, true, 8);
        }
        return is_array($value) ? $value : [];
    }

    private static function bytes(#[\SensitiveParameter] mixed $value, int $min, int $max): ?string
    {
        $raw = is_string($value) ? ShareStore::b64urlDecode($value) : null;
        return $raw !== null && strlen($raw) >= $min && strlen($raw) <= $max ? $raw : null;
    }

    // ------------------------------------------------------------------
    // Erstellen (eingeloggt)
    // ------------------------------------------------------------------

    public function create(array $user, #[\SensitiveParameter] array $in): array
    {
        $note = ShareStore::sanitizeNote(is_string($in['note'] ?? null) ? $in['note'] : '');
        if ($note === '') {
            throw ShareException::make('drop.err.note_required');
        }
        $expiryKey = is_string($in['expiry'] ?? null) ? $in['expiry'] : '';
        $seconds = self::expiryOptions()[$expiryKey] ?? null;
        $salutation = $in['salutation'] ?? 'du';
        if ($seconds === null || !I18n::isValidSalutation($salutation)) {
            throw ShareException::make('error.bad_request');
        }
        $domain = ShareStore::parseDomain($in['domain'] ?? null);

        $mode = is_string($in['key_mode'] ?? null) ? $in['key_mode'] : '';
        $keys = self::keysFromInput($mode, $in);
        if ($keys === null) {
            throw ShareException::make('error.bad_request');
        }

        do {
            $id = ShareStore::b64urlEncode(random_bytes(16));
        } while (is_dir($this->dir . '/' . $id));

        $now = time();
        $meta = [
            'format'          => 1,
            'id'              => $id,
            'status'          => self::STATUS_PENDING,
            'note'            => $note,
            'expiry'          => $expiryKey,
            'salutation'      => $salutation,
            'domain'          => $domain,
            'key_mode'        => $mode,
            'created_by'      => $user['username'],
            'created_by_name' => $user['display_name'],
            'created_at'      => $now,
            'expires_at'      => $now + $seconds,
            'open_count'      => 0,
            'last_opened_at'  => null,
        ] + $keys;

        Fs::ensureDir($this->dir . '/' . $id, 0700);
        $this->write($meta);
        return self::dashboardView($meta);
    }

    // ------------------------------------------------------------------
    // Lesen
    // ------------------------------------------------------------------

    /** Drop laden (auch geschlossene im Verlauf); abgelaufene werden dabei geschlossen. */
    public function get(string $id): ?array
    {
        $meta = $this->read($id);
        if ($meta !== null && self::isOpen($meta) && self::isPastExpiry($meta)) {
            $this->close($id, self::STATUS_EXPIRED);
            $meta = $this->read($id);
        }
        return $meta;
    }

    /** Darf der Kunde jetzt einen neuen Upload beginnen? */
    public static function acceptsUpload(array $meta): bool
    {
        return $meta['status'] === self::STATUS_PENDING && (int) $meta['expires_at'] > time();
    }

    /** Wurde über diesen Link bereits etwas hochgeladen (auch wenn es inzwischen gelöscht ist)? */
    public static function wasUsed(array $meta): bool
    {
        return isset($meta['received_at']);
    }

    /** @return array{drops: list<array>, history: list<array>} */
    public function list(): array
    {
        $open = [];
        $history = [];
        foreach (glob($this->dir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $meta = $this->get(basename($dir));
            if ($meta === null) {
                continue;
            }
            if (self::isOpen($meta)) {
                $open[] = self::dashboardView($meta);
            } elseif (self::isPastAudit($meta)) {
                $this->purge($meta['id']);
            } else {
                $history[] = self::dashboardView($meta);
            }
        }
        // Eingänge zuerst (neueste oben), danach wartende Links
        usort($open, static fn (array $a, array $b): int => [$b['received_at'] ?? 0, $b['created_at']] <=> [$a['received_at'] ?? 0, $a['created_at']]);
        usort($history, static fn (array $a, array $b): int => $b['closed_at'] <=> $a['closed_at']);
        return ['drops' => $open, 'history' => $history];
    }

    /** Was die öffentliche Upload-Seite braucht – ohne Notiz, Ersteller und privaten Schlüssel. */
    public static function publicView(array $meta): array
    {
        return [
            'id'         => $meta['id'],
            'public_jwk' => self::publicJwk($meta['public_jwk']),
        ];
    }

    /**
     * Kunden-Link https://<domain>/drop.php?id=<id> – bewusst ohne Schlüssel. Ohne gewählte Domain
     * (oder bei der aktuellen) gelten Protokoll, Host und Port dieses Requests.
     */
    private static function link(array $meta): string
    {
        $domain = Settings::normalizeHost($meta['domain'] ?? null);
        $origin = $domain === null || $domain === Settings::currentHost()
            ? (Http::isHttps() ? 'https://' : 'http://') . Http::host()
            : 'https://' . $domain;
        return $origin . Http::basePath() . 'drop.php?id=' . rawurlencode($meta['id']);
    }

    /** Felder für das Dashboard – ohne Schlüsselmaterial. */
    public static function dashboardView(array $meta): array
    {
        $closed = !self::isOpen($meta);
        return [
            'id'               => $meta['id'],
            'status'           => $meta['status'],
            'note'             => (string) $meta['note'],
            'domain'           => Settings::normalizeHost($meta['domain'] ?? null),
            'salutation'       => $meta['salutation'],
            'key_mode'         => self::keyMode($meta),
            'created_by'       => (string) ($meta['created_by_name'] ?? $meta['created_by']),
            'created_at'       => (int) $meta['created_at'],
            'expires_at'       => (int) $meta['expires_at'],
            'url'              => $meta['status'] === self::STATUS_PENDING ? self::link($meta) : null,
            'type'             => $meta['type'] ?? null,
            'size'             => isset($meta['size']) ? (int) $meta['size'] : null,
            'received_at'      => isset($meta['received_at']) ? (int) $meta['received_at'] : null,
            'open_count'       => (int) ($meta['open_count'] ?? 0),
            'last_opened_at'   => isset($meta['last_opened_at']) ? (int) $meta['last_opened_at'] : null,
            'closed_at'        => $closed ? (int) ($meta['closed_at'] ?? 0) : null,
            'closed_by'        => $closed && !empty($meta['closed_by']) ? (string) $meta['closed_by'] : null,
            'audit_expires_at' => $closed ? (int) ($meta['audit_expires_at'] ?? 0) : null,
        ];
    }

    // ------------------------------------------------------------------
    // Upload durch den Kunden (öffentlich)
    // ------------------------------------------------------------------

    /**
     * Upload beginnen. Ein früherer, unfertiger Versuch über denselben Link wird dabei ersetzt:
     * Neu laden und erneut versuchen funktioniert, und pro Link liegen nie mehrere Versuche herum.
     *
     * @return array{upload: string, chunk_size: int, chunk_count: int}
     */
    public function initUpload(string $id, array $in): array
    {
        $type = $in['type'] ?? '';
        $size = filter_var($in['size'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (!in_array($type, ['text', 'file'], true) || $size === false) {
            throw ShareException::make('error.bad_request');
        }
        if ($type === 'text') {
            $max = self::maxTextSize();
            if ($size < 1 || $size > $max) {
                throw ShareException::make('share.err.text_too_large', 413, ['max' => format_bytes($max)]);
            }
        } elseif ($size > self::MAX_SIZE) {
            throw ShareException::make('share.err.file_too_large', 413, ['max' => format_bytes(self::MAX_SIZE)]);
        }
        $chunkSize = ShareStore::chunkSize();
        $chunkCount = max(1, (int) ceil($size / $chunkSize));

        return $this->locked($id, function (array $meta) use ($type, $size, $chunkSize, $chunkCount): array {
            if (!self::acceptsUpload($meta)) {
                throw self::closedError($meta);
            }
            $this->removeUploads($meta['id']);
            $token = ShareStore::b64urlEncode(random_bytes(32));
            $meta['upload'] = [
                'token_hash'  => hash('sha256', $token),
                'type'        => $type,
                'size'        => $size,
                'chunk_size'  => $chunkSize,
                'chunk_count' => $chunkCount,
                'started_at'  => time(),
            ];
            Fs::ensureDir($this->uploadDir($meta), 0700);
            $this->write($meta);
            return ['upload' => $token, 'chunk_size' => $chunkSize, 'chunk_count' => $chunkCount];
        });
    }

    /** @param resource $input Roher Request-Body (php://input) */
    public function storeChunk(string $id, #[\SensitiveParameter] string $token, int $index, $input): void
    {
        $meta = $this->requireUpload($this->get($id), $token);
        $upload = $meta['upload'];
        if ($index < 0 || $index >= $upload['chunk_count']) {
            throw ShareException::make('error.bad_request');
        }
        $dir = $this->uploadDir($meta);
        $expected = ShareStore::expectedChunkLength($upload, $index);

        // Ohne Sperre empfangen (kann dauern), erst das Einhängen läuft unter der Sperre
        $tmp = $dir . '/.chunk-' . bin2hex(random_bytes(6)) . '.tmp';
        $out = @fopen($tmp, 'wb');
        if ($out === false) {
            $this->requireUpload($this->get($id), $token); // inzwischen ersetzt oder geschlossen?
            throw new \RuntimeException('Cannot write chunk.');
        }
        $copied = stream_copy_to_stream($input, $out, $expected + 1);
        fclose($out);
        if ($copied !== $expected) {
            @unlink($tmp);
            throw ShareException::make('share.err.chunk_size', 400);
        }
        try {
            $this->locked($id, function (array $meta) use ($token, $tmp, $dir, $index): void {
                $this->requireUpload($meta, $token);
                if (!@rename($tmp, self::chunkPath($dir, $index))) {
                    throw new \RuntimeException('Cannot store chunk.');
                }
            });
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e;
        }
    }

    /** Upload abschließen – gelingt pro Link genau einmal, danach gilt für alle Aufrufe 410. */
    public function finalize(string $id, #[\SensitiveParameter] string $token, array $in): void
    {
        $manifest = $in['manifest'] ?? null;
        $wrappedKey = $in['wrapped_key'] ?? null;
        $ephemeral = self::publicJwk($in['ephemeral_jwk'] ?? null);

        $this->locked($id, function (array $meta) use ($token, $manifest, $wrappedKey, $ephemeral): void {
            $upload = $this->requireUpload($meta, $token)['upload'];
            // 32 Byte AES-Schlüssel + IV + Tag
            $wrappedLength = 32 + ShareStore::GCM_OVERHEAD;
            if ($ephemeral === null
                || self::bytes($manifest, ShareStore::GCM_OVERHEAD, ShareStore::MAX_MANIFEST) === null
                || self::bytes($wrappedKey, $wrappedLength, $wrappedLength) === null
            ) {
                throw ShareException::make('error.bad_request');
            }
            $dir = $this->uploadDir($meta);
            for ($i = 0; $i < $upload['chunk_count']; $i++) {
                $path = self::chunkPath($dir, $i);
                clearstatcache(true, $path);
                if (!is_file($path) || filesize($path) !== ShareStore::expectedChunkLength($upload, $i)) {
                    throw ShareException::make('share.err.incomplete', 409);
                }
            }

            $payload = $this->payloadDir($meta['id']);
            Fs::rrmdir($payload);
            if (!@rename($dir, $payload)) {
                throw new \RuntimeException('Cannot store drop.');
            }
            $now = time();
            unset($meta['upload']);
            $meta = array_replace($meta, [
                'status'        => self::STATUS_RECEIVED,
                'type'          => $upload['type'],
                'size'          => $upload['size'],
                'chunk_size'    => $upload['chunk_size'],
                'chunk_count'   => $upload['chunk_count'],
                'received_at'   => $now,
                'expires_at'    => $now + self::retentionDays() * 86400,
                'manifest'      => $manifest,
                'wrapped_key'   => $wrappedKey,
                'ephemeral_jwk' => $ephemeral,
            ]);
            try {
                $this->write($meta);
            } catch (\Throwable $e) {
                @rename($payload, $dir); // Link bleibt benutzbar, der Kunde kann es erneut versuchen
                throw $e;
            }
        });
    }

    public function abortUpload(string $id, #[\SensitiveParameter] string $token): void
    {
        $this->locked($id, function (array $meta) use ($token): void {
            $this->requireUpload($meta, $token);
            $this->removeUploads($meta['id']);
            unset($meta['upload']);
            $this->write($meta);
        });
    }

    /** Prüft Status und Upload-Token. 404 unbekannt · 410 benutzt/abgelaufen · 409 durch neuen Versuch ersetzt. */
    private function requireUpload(?array $meta, #[\SensitiveParameter] string $token): array
    {
        if ($meta === null) {
            throw ShareException::make('drop.err.not_found', 404);
        }
        if ($meta['status'] !== self::STATUS_PENDING || self::isPastExpiry($meta)) {
            throw self::closedError($meta);
        }
        $hash = $meta['upload']['token_hash'] ?? null;
        if (!is_string($hash) || !hash_equals($hash, hash('sha256', $token))) {
            throw ShareException::make('drop.err.superseded', 409);
        }
        return $meta;
    }

    private static function closedError(array $meta): ShareException
    {
        return ShareException::make(self::wasUsed($meta) ? 'drop.err.used' : 'drop.err.expired', 410);
    }

    // ------------------------------------------------------------------
    // Abholen und Löschen (eingeloggt)
    // ------------------------------------------------------------------

    /** Alles, was der Browser zum Entschlüsseln braucht. Nur nach Auth::requireApi() aufrufen. */
    public function open(string $id): array
    {
        $meta = $this->received($id);
        return [
            'id'              => $meta['id'],
            'type'            => $meta['type'],
            'size'            => (int) $meta['size'],
            'chunk_count'     => (int) $meta['chunk_count'],
            'manifest'        => $meta['manifest'],
            'wrapped_key'     => $meta['wrapped_key'],
            'ephemeral_jwk'   => $meta['ephemeral_jwk'],
            'key_mode'        => self::keyMode($meta),
            'legacy_master'   => isset($meta['key_id']), // 26.12.14: Master-Passwort statt Link-Passwort
            'private_jwk'     => $meta['private_jwk'] ?? null,
            'private_jwk_enc' => $meta['private_jwk_enc'] ?? null,
        ];
    }

    public function chunkFile(string $id, int $index): ?string
    {
        $meta = $this->received($id);
        if ($index < 0 || $index >= (int) $meta['chunk_count']) {
            return null;
        }
        $path = self::chunkPath($this->payloadDir($id), $index);
        return is_file($path) ? $path : null;
    }

    /** Abruf zählen (Chunk 0 wird erst nach entschlüsseltem Manifest geladen). Darf den Download nie stören. */
    public function recordOpen(string $id): void
    {
        try {
            $this->locked($id, function (array $meta): void {
                if ($meta['status'] === self::STATUS_RECEIVED) {
                    $meta['open_count'] = (int) ($meta['open_count'] ?? 0) + 1;
                    $meta['last_opened_at'] = time();
                    $this->write($meta);
                }
            });
        } catch (\Throwable $e) {
            error_log('StillePost: recordOpen failed: ' . $e->getMessage());
        }
    }

    public function delete(string $id, array $user): bool
    {
        $meta = $this->get($id);
        return $meta !== null && self::isOpen($meta) && $this->close($id, self::STATUS_DELETED, $user);
    }

    public function removeFromHistory(string $id): bool
    {
        $meta = $this->get($id);
        if ($meta === null || self::isOpen($meta)) {
            return false;
        }
        $this->purge($id);
        return true;
    }

    private function received(string $id): array
    {
        $meta = $this->get($id);
        if ($meta === null || $meta['status'] !== self::STATUS_RECEIVED) {
            throw ShareException::make('drop.err.not_found', 404);
        }
        return $meta;
    }

    /**
     * Drop schließen: Inhalt und Schlüsselmaterial löschen, Metadaten für den Verlauf behalten
     * (bei audit_retention_days = 0 alles entfernen). false, wenn bereits geschlossen.
     */
    private function close(string $id, string $status, ?array $user = null): bool
    {
        try {
            return $this->locked($id, function (array $meta) use ($status, $user): bool {
                // Unter der Sperre neu prüfen: Der Upload könnte gerade eingegangen sein
                if (!self::isOpen($meta) || ($status === self::STATUS_EXPIRED && !self::isPastExpiry($meta))) {
                    return false;
                }
                $retentionDays = ShareStore::auditRetentionDays();
                if ($retentionDays === 0) {
                    Fs::rrmdir($this->dir . '/' . $meta['id']);
                    return true;
                }
                $now = time();
                foreach (self::CLOSED_DROP_FIELDS as $field) {
                    unset($meta[$field]);
                }
                $meta['status'] = $status;
                $meta['closed_at'] = $status === self::STATUS_EXPIRED ? min($now, (int) $meta['expires_at']) : $now;
                $meta['audit_expires_at'] = $meta['closed_at'] + $retentionDays * 86400;
                $meta['closed_by'] = $status === self::STATUS_DELETED && $user !== null
                    ? (string) ($user['display_name'] ?? $user['username'])
                    : null;
                $this->write($meta);
                $this->removePayload($meta['id']);
                return true;
            });
        } catch (ShareException) {
            return false; // parallel bereits entfernt
        }
    }

    private function purge(string $id): void
    {
        try {
            $this->locked($id, fn (array $meta) => Fs::rrmdir($this->dir . '/' . $meta['id']));
        } catch (ShareException) {
            // parallel bereits entfernt
        }
    }

    // ------------------------------------------------------------------
    // Cleanup (Cronjob)
    // ------------------------------------------------------------------

    /** @return array{expired: int, purged: int, payload: int, uploads: int} */
    public function cleanup(): array
    {
        $stats = ['expired' => 0, 'purged' => 0, 'payload' => 0, 'uploads' => 0];
        $ttl = max(self::UPLOAD_GRACE, Config::int('temp_upload_ttl'));
        foreach (glob($this->dir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);
            $meta = $this->read($id);
            if ($meta === null) {
                // Defekt (z. B. abgebrochenes Schreiben) – nach einer Karenzzeit entfernen
                if (filemtime($dir) < time() - 3600) {
                    Fs::rrmdir($dir);
                    $stats['purged']++;
                }
                continue;
            }
            if (self::isOpen($meta)) {
                if (self::isPastExpiry($meta)) {
                    $stats['expired'] += (int) $this->close($id, self::STATUS_EXPIRED);
                } elseif (isset($meta['upload']) && (int) $meta['upload']['started_at'] < time() - $ttl) {
                    $stats['uploads'] += (int) $this->dropStaleUpload($id, $ttl);
                }
            } elseif (self::isPastAudit($meta)) {
                $this->purge($id);
                $stats['purged']++;
            } else {
                $stats['payload'] += $this->removePayload($id); // falls beim Schließen etwas liegen blieb
            }
        }
        return $stats;
    }

    /** Unvollständigen Upload entfernen; der Link selbst bleibt bis zu seinem Ablauf gültig. */
    private function dropStaleUpload(string $id, int $ttl): bool
    {
        try {
            return $this->locked($id, function (array $meta) use ($ttl): bool {
                if ($meta['status'] !== self::STATUS_PENDING || (int) ($meta['upload']['started_at'] ?? PHP_INT_MAX) >= time() - $ttl) {
                    return false;
                }
                $this->removeUploads($meta['id']);
                unset($meta['upload']);
                $this->write($meta);
                return true;
            });
        } catch (ShareException) {
            return false;
        }
    }

    // ------------------------------------------------------------------
    // Hilfen
    // ------------------------------------------------------------------

    private static function isOpen(array $meta): bool
    {
        return in_array($meta['status'], [self::STATUS_PENDING, self::STATUS_RECEIVED], true);
    }

    private static function isPastExpiry(array $meta): bool
    {
        $expiresAt = (int) ($meta['expires_at'] ?? 0);
        if ($meta['status'] === self::STATUS_RECEIVED) {
            // Nachträglich verkürzte drop_retention_days gelten auch für bestehende Eingänge
            $expiresAt = min($expiresAt, (int) $meta['received_at'] + self::retentionDays() * 86400);
        } elseif (isset($meta['upload'])) {
            $expiresAt += self::UPLOAD_GRACE; // begonnener Upload darf noch fertig werden
        }
        return $expiresAt <= time();
    }

    private static function isPastAudit(array $meta): bool
    {
        $closedAt = (int) ($meta['closed_at'] ?? 0);
        return min((int) ($meta['audit_expires_at'] ?? 0), $closedAt + ShareStore::auditRetentionDays() * 86400) <= time();
    }

    private function read(string $id): ?array
    {
        if (!ShareStore::isValidId($id)) {
            return null;
        }
        $meta = JsonFile::read($this->dir . '/' . $id . '/meta.json');
        return $meta !== null && ($meta['id'] ?? null) === $id && is_string($meta['status'] ?? null) ? $meta : null;
    }

    private function write(array $meta): void
    {
        $path = $this->dir . '/' . $meta['id'] . '/meta.json';
        JsonFile::write($path, $meta); // temporäre Datei + rename = atomar; Verzeichnis ist 0700
        @chmod($path, 0600);
    }

    /**
     * $fn unter exklusiver Sperre mit frisch gelesenen Metadaten ausführen.
     * Wirft drop.err.not_found (404), wenn es den Drop nicht (mehr) gibt.
     *
     * @template T
     * @param callable(array): T $fn
     * @return T
     */
    private function locked(string $id, callable $fn): mixed
    {
        $handle = ShareStore::isValidId($id) && is_dir($this->dir . '/' . $id)
            ? @fopen($this->dir . '/' . $id . '/.lock', 'c')
            : false;
        if ($handle === false) {
            throw ShareException::make('drop.err.not_found', 404);
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Cannot lock drop.');
            }
            $meta = $this->read($id);
            if ($meta === null) {
                throw ShareException::make('drop.err.not_found', 404);
            }
            return $fn($meta);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function uploadDir(array $meta): string
    {
        return $this->dir . '/' . $meta['id'] . '/upload-' . substr($meta['upload']['token_hash'], 0, 16);
    }

    private function payloadDir(string $id): string
    {
        return $this->dir . '/' . $id . '/payload';
    }

    private function removeUploads(string $id): int
    {
        $dirs = glob($this->dir . '/' . $id . '/upload-*', GLOB_ONLYDIR) ?: [];
        array_map(Fs::rrmdir(...), $dirs);
        return count($dirs);
    }

    private function removePayload(string $id): int
    {
        $removed = $this->removeUploads($id);
        if (is_dir($this->payloadDir($id))) {
            Fs::rrmdir($this->payloadDir($id));
            $removed++;
        }
        return $removed;
    }

    private static function chunkPath(string $dir, int $index): string
    {
        return sprintf('%s/chunk-%06d.bin', $dir, $index);
    }
}
