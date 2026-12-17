<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Lokale Prüfung der eingesetzten kryptografischen Verfahren und ihrer Konfiguration.
 *
 * Geprüft wird, was diese Installation tatsächlich ausliefert bzw. verwendet:
 *  - cipher     Client-Verschlüsselung AES-256-GCM (Parameter in public/assets/js/crypto.js)
 *  - kdf        PBKDF2-HMAC-SHA256 für Passwort-Shares (pbkdf2_iterations ≥ 600 000, OWASP 2023)
 *  - passwords  Login-Passwort-Hashes in config/users.php (Argon2id oder Bcrypt mit Kosten ≥ 10)
 *  - transport  HTTPS für den aktuellen Request, force_https und HSTS
 *  - random     CSPRNG: random_bytes() auf dem Server, crypto.getRandomValues() im Browser
 *  - drop       Kunden-Drop-Links: ECDH P-256 + HKDF + AES-256-GCM, PBKDF2 für Link-Passwörter
 *
 * Jeder Punkt ist 'ok' oder 'warning'. Keine Prüfung verlässt den Server.
 */
final class CryptoAudit
{
    public const OK = 'ok';
    public const WARNING = 'warning';

    /** OWASP Password Storage Cheat Sheet (2023) für PBKDF2-HMAC-SHA256. */
    public const MIN_PBKDF2_ITERATIONS = 600000;
    public const MIN_BCRYPT_COST = 10;

    private readonly string $cryptoJs;
    private readonly string $dropJs;

    public function __construct(?string $cryptoJs = null, ?string $dropJs = null)
    {
        $this->cryptoJs = $cryptoJs ?? KS_ROOT . '/public/assets/js/crypto.js';
        $this->dropJs = $dropJs ?? KS_ROOT . '/public/assets/js/drop-crypto.js';
    }

    /**
     * @param array<string, array>|null $users  Benutzer (Standard: Auth::users())
     * @return array{status: string, warnings: int,
     *               checks: list<array{id: string, status: string, algorithm: string, detail: string, params: array<string, scalar>}>}
     */
    public function run(?array $users = null, ?bool $https = null): array
    {
        $js = is_file($this->cryptoJs) ? (string) @file_get_contents($this->cryptoJs) : '';
        $dropJs = is_file($this->dropJs) ? (string) @file_get_contents($this->dropJs) : '';

        $checks = [
            $this->checkCipher($js),
            $this->checkKdf($js, Config::int('pbkdf2_iterations')),
            $this->checkPasswords($users ?? Auth::users()),
            $this->checkTransport($https ?? Http::isHttps(), (bool) Config::get('force_https', true)),
            $this->checkRandom($js),
            $this->checkDrop($dropJs),
        ];

        $warnings = count(array_filter($checks, static fn (array $c): bool => $c['status'] !== self::OK));
        return ['status' => $warnings === 0 ? self::OK : self::WARNING, 'warnings' => $warnings, 'checks' => $checks];
    }

    public function checkCipher(string $js): array
    {
        $ok = $js !== ''
            && preg_match("/name:\s*'AES-GCM',\s*length:\s*256/", $js)
            && preg_match('/KEY_LENGTH\s*=\s*32\b/', $js)
            && preg_match('/IV_LENGTH\s*=\s*12\b/', $js)
            && preg_match('/TAG_LENGTH\s*=\s*16\b/', $js);
        return self::result('cipher', $ok ? self::OK : self::WARNING, 'AES-256-GCM', $ok ? 'crypto.cipher.ok' : 'crypto.cipher.warn');
    }

    public function checkKdf(string $js, int $iterations): array
    {
        $usesPbkdf2 = $js !== '' && preg_match("/name:\s*'PBKDF2',\s*hash:\s*'SHA-256'/", $js);
        if (!$usesPbkdf2) {
            return self::result('kdf', self::WARNING, 'PBKDF2-HMAC-SHA256', 'crypto.kdf.missing');
        }
        $sep = I18n::t('number.thousands');
        $params = ['iterations' => number_format($iterations, 0, '', $sep), 'min' => number_format(self::MIN_PBKDF2_ITERATIONS, 0, '', $sep)];
        return $iterations >= self::MIN_PBKDF2_ITERATIONS
            ? self::result('kdf', self::OK, 'PBKDF2-HMAC-SHA256', 'crypto.kdf.ok', $params)
            : self::result('kdf', self::WARNING, 'PBKDF2-HMAC-SHA256', 'crypto.kdf.low', $params);
    }

    /** @param array<string, array> $users */
    public function checkPasswords(array $users): array
    {
        $counts = ['argon2id' => 0, 'bcrypt' => 0, 'weak' => 0];
        foreach ($users as $user) {
            $info = password_get_info((string) ($user['password_hash'] ?? ''));
            $algo = (string) ($info['algoName'] ?? 'unknown');
            if ($algo === 'argon2id') {
                $counts['argon2id']++;
            } elseif ($algo === 'bcrypt' && (int) ($info['options']['cost'] ?? 0) >= self::MIN_BCRYPT_COST) {
                $counts['bcrypt']++;
            } else {
                $counts['weak']++; // argon2i, Bcrypt mit zu niedrigen Kosten, unbekannt/kein Hash
            }
        }

        $algorithm = defined('PASSWORD_ARGON2ID') ? 'Argon2id / Bcrypt' : 'Bcrypt';
        $params = $counts + ['total' => count($users)];
        if ($users === []) {
            return self::result('passwords', self::WARNING, $algorithm, 'crypto.passwords.none', $params);
        }
        return $counts['weak'] === 0
            ? self::result('passwords', self::OK, $algorithm, 'crypto.passwords.ok', $params)
            : self::result('passwords', self::WARNING, $algorithm, 'crypto.passwords.weak', $params);
    }

    public function checkTransport(bool $https, bool $forceHttps): array
    {
        if ($https && $forceHttps) {
            return self::result('transport', self::OK, 'HTTPS (TLS) + HSTS', 'crypto.transport.ok');
        }
        if ($https) {
            return self::result('transport', self::WARNING, 'HTTPS (TLS)', 'crypto.transport.not_forced');
        }
        return self::result('transport', self::WARNING, 'HTTPS (TLS)', 'crypto.transport.off');
    }

    public function checkRandom(string $js): array
    {
        try {
            $sample = random_bytes(32);
            $server = strlen($sample) === 32;
        } catch (\Throwable) {
            $server = false;
        }
        $client = $js !== '' && str_contains($js, 'crypto.getRandomValues(') && !str_contains($js, 'Math.random');
        return self::result(
            'random',
            $server && $client ? self::OK : self::WARNING,
            'random_bytes() / crypto.getRandomValues()',
            $server && $client ? 'crypto.random.ok' : 'crypto.random.warn'
        );
    }

    /**
     * Kunden-Drop-Links. Der Schutz wird pro Link gewählt; ohne Passwort ist das kein Fehler,
     * aber auch kein Zero-Knowledge – das sagt der Detailtext ausdrücklich.
     */
    public function checkDrop(string $js): array
    {
        $ok = $js !== ''
            && preg_match("/name:\s*'ECDH',\s*namedCurve:\s*'P-256'/", $js)
            && preg_match("/name:\s*'HKDF',\s*hash:\s*'SHA-256'/", $js)
            && preg_match('/DROP_PBKDF2_ITERATIONS\s*=\s*(\d+)/', $js, $m)
            && (int) $m[1] >= self::MIN_PBKDF2_ITERATIONS;
        $algorithm = 'ECDH P-256 + HKDF-SHA256 + AES-256-GCM + PBKDF2';
        if (!$ok) {
            return self::result('drop', self::WARNING, $algorithm, 'crypto.drop.warn');
        }
        return self::result('drop', self::OK, $algorithm, 'crypto.drop.ok', [
            'iterations' => number_format((int) $m[1], 0, '', I18n::t('number.thousands')),
        ]);
    }

    /** @param array<string, scalar> $params */
    private static function result(string $id, string $status, string $algorithm, string $detail, array $params = []): array
    {
        return ['id' => $id, 'status' => $status, 'algorithm' => $algorithm, 'detail' => $detail, 'params' => $params];
    }
}
