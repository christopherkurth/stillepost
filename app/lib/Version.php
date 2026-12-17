<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Versionen im Format X.Y.Z (drei Zahlen ohne führende Null). Zwei Schemata sind gültig:
 *
 *  - SemVer X.Y.Z, z. B. 1.0.0 oder 1.1.0 – öffentliche Releases
 *  - CalVer YY.MM.MICRO, z. B. 26.12.21 oder 27.1.0 (Monat ohne führende Null)
 *
 * CalVer ist formal eine Teilmenge von SemVer, deshalb genügt ein Muster. Optional ist ein
 * Pre-Release-Suffix (1.1.0-rc.1, älter als 1.1.0). Build-Metadaten (1.1.0+abc) sind erlaubt, werden
 * beim Vergleich aber ignoriert. Git-Tags tragen ein "v" (v1.0.0, v26.12.21).
 *
 * Verglichen wird rein numerisch per version_compare(): Jede CalVer-Version ist damit neuer als
 * 1.x. Eine CalVer-Installation erhält aus einem SemVer-Repository also keine Updates.
 */
final class Version
{
    public const PATTERN = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?(?:\+([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?$/D';

    /** Platzhalter, wenn version.json fehlt oder ungültig ist (älter als alles). */
    public const UNKNOWN = '0.0.0';

    private static ?string $current = null;

    public static function current(): string
    {
        if (self::$current === null) {
            $data = JsonFile::read(KS_ROOT . '/version.json');
            $version = is_string($data['version'] ?? null) ? $data['version'] : self::UNKNOWN;
            self::$current = self::isValid($version) ? $version : self::UNKNOWN;
        }
        return self::$current;
    }

    /** Gültige Version nach SemVer oder CalVer. */
    public static function isValid(string $version): bool
    {
        return (bool) preg_match(self::PATTERN, $version);
    }

    /** Release-Tag normalisieren: "v1.0.0" -> "1.0.0", "v26.12.3" -> "26.12.3"; ungültig -> null. */
    public static function normalize(string $tag): ?string
    {
        $version = preg_replace('/^[vV]/', '', trim($tag)) ?? '';
        return self::isValid($version) ? $version : null;
    }

    /**
     * true, wenn $candidate neuer ist als $installed. Build-Metadaten werden ignoriert.
     * Unbekannte Formate gelten nie als neuer (Kandidat) bzw. als ältestes (installiert).
     */
    public static function isNewer(string $candidate, string $installed): bool
    {
        if (!self::isValid($candidate)) {
            return false;
        }
        if (!self::isValid($installed)) {
            $installed = self::UNKNOWN;
        }
        return self::compare($candidate, $installed) > 0;
    }

    /** -1, 0 oder 1 – wie version_compare(), ohne Build-Metadaten. */
    public static function compare(string $a, string $b): int
    {
        $strip = static fn (string $v): string => explode('+', $v, 2)[0];
        return version_compare($strip($a), $strip($b));
    }

    public static function write(string $version): void
    {
        JsonFile::write(KS_ROOT . '/version.json', ['version' => $version]);
        self::$current = $version;
    }
}
