<?php

declare(strict_types=1);

namespace StillePost;

/** Dateibasiertes Rate-Limiting (Login-Versuche, öffentliche Endpunkte, neue Sessions). */
final class RateLimit
{
    public function __construct(
        private readonly string $bucket,
        private readonly int $maxAttempts,
        private readonly int $window,
    ) {
    }

    public static function dir(): string
    {
        return KS_STORAGE . '/temp/ratelimit';
    }

    /** Verbleibende Sperrzeit in Sekunden (0 = nicht gesperrt). */
    public function lockedFor(string $key): int
    {
        $data = JsonFile::read($this->path($key));
        $until = (int) ($data['locked_until'] ?? 0);
        return max(0, $until - time());
    }

    /**
     * Versuch reservieren, bevor er ausgeführt wird: Prüfen und Zählen laufen unter derselben
     * Sperre, parallele Anfragen kommen deshalb nie über das Limit. Der letzte erlaubte Versuch
     * setzt bereits die Sperre für alle weiteren.
     *
     * @return int 0 = erlaubt, sonst verbleibende Sperrzeit in Sekunden (dann wird nicht gezählt)
     */
    public function reserve(string $key): int
    {
        $now = time();
        $wait = 0;
        JsonFile::update($this->path($key), function (?array $data) use ($now, &$wait): array {
            $wait = max(0, (int) ($data['locked_until'] ?? 0) - $now);
            if ($wait > 0) {
                return $data;
            }
            if ($data === null || ($data['first'] ?? 0) + $this->window < $now) {
                $data = ['count' => 0, 'first' => $now, 'locked_until' => 0];
            }
            $data['count'] = (int) $data['count'] + 1;
            if ($data['count'] >= $this->maxAttempts) {
                $data['locked_until'] = $now + $this->window;
            }
            $data['expires'] = max((int) $data['locked_until'], (int) $data['first'] + $this->window);
            return $data;
        });
        return $wait;
    }

    /** Reservierung zurückgeben (z. B. nach erfolgreichem Login); hebt eine dadurch gesetzte Sperre auf. */
    public function release(string $key): void
    {
        JsonFile::update($this->path($key), function (?array $data): ?array {
            $count = (int) ($data['count'] ?? 0) - 1;
            if ($data === null || $count <= 0) {
                return null;
            }
            $data['count'] = $count;
            if ($count < $this->maxAttempts) {
                $data['locked_until'] = 0;
            }
            return $data;
        });
    }

    /** Versuche im laufenden Zeitfenster. */
    public function count(string $key): int
    {
        $data = JsonFile::read($this->path($key));
        return $data !== null && ($data['first'] ?? 0) + $this->window >= time() ? (int) ($data['count'] ?? 0) : 0;
    }

    /**
     * Anfrage der aktuellen IP zählen und bei Überschreitung mit 429 beenden.
     * $max = 0 schaltet das Limit ab.
     */
    public static function enforceIp(string $bucket, int $max): void
    {
        if ($max <= 0) {
            return;
        }
        $limit = new self($bucket, $max, max(60, Config::int('rate_limit_window')));
        $wait = $limit->reserve(Http::rateLimitIp());
        if ($wait > 0) {
            Http::tooManyRequests($wait);
        }
    }

    public function clear(string $key): void
    {
        @unlink($this->path($key));
    }

    private function path(string $key): string
    {
        return self::dir() . '/' . $this->bucket . '-' . hash('sha256', $key) . '.json';
    }
}
