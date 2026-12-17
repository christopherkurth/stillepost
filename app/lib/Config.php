<?php

declare(strict_types=1);

namespace StillePost;

/** Lädt config/config.php und ergänzt fehlende Werte mit Standardwerten. */
final class Config
{
    private const DEFAULTS = [
        'timezone'             => 'Europe/Zurich',
        'debug'                => false,
        'force_https'          => true,
        'max_file_size'        => 500 * 1024 * 1024,
        'max_text_size'        => 1024 * 1024,
        'chunk_size'           => 5 * 1024 * 1024,
        'expiry_options'       => ['1h' => 3600, '24h' => 86400, '7d' => 604800, '30d' => 2592000],
        'default_expiry'       => '24h',
        'pbkdf2_iterations'    => 600000,
        'max_note_length'      => 500,
        'temp_upload_ttl'      => 86400,
        'audit_retention_days' => 14,
        'drop_expiry_options'  => ['24h' => 86400, '7d' => 604800, '14d' => 1209600],
        'drop_default_expiry'  => '7d',
        'drop_retention_days'  => 14,
        'login_max_attempts'   => 5,
        'login_lockout'        => 900,
        'session_idle_timeout' => 28800,
        'session_max_lifetime' => 43200,
        'rate_limit_window'    => 600,
        'rate_limit_sessions'  => 120,
        'rate_limit_actions'   => 120,
        'rate_limit_chunks'    => 3000,
        'github'               => [
            'owner'    => '',
            'repo'     => '',
            'token'    => '',
            'api_base' => 'https://api.github.com',
        ],
    ];

    /** @var array<string, mixed> */
    private static array $data = [];

    public static function load(): void
    {
        $file = KS_ROOT . '/config/config.php';
        if (!is_file($file)) {
            throw new SetupException(I18n::t('setup.missing', [
                'file'    => 'config/config.php',
                'example' => 'config/config.example.php',
            ]));
        }

        $config = require $file;
        if (!is_array($config)) {
            throw new SetupException(I18n::t('setup.invalid', ['file' => 'config/config.php']));
        }

        $data = array_replace(self::DEFAULTS, $config);
        $data['github'] = array_replace(self::DEFAULTS['github'], is_array($config['github'] ?? null) ? $config['github'] : []);
        self::$data = $data;
    }

    /** Wert per Punkt-Notation lesen, z. B. Config::get('github.token'). */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$data;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function int(string $key): int
    {
        return (int) self::get($key, self::DEFAULTS[$key] ?? 0);
    }
}
