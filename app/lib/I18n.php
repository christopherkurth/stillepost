<?php

declare(strict_types=1);

namespace StillePost;

/**
 * Mehrsprachigkeit über app/lang/*.php.
 *
 *   de         Deutsch, per Du (Standard)
 *   de_formal  Deutsch, per Sie (überschreibt nur die Texte mit Anrede aus de.php)
 *   en         Englisch
 *
 * Im Header-Umschalter gibt es nur DE (immer per Du) und EN; die Wahl steht im
 * Cookie ks_lang. Ohne Cookie entscheidet die Browser-Sprache. de_formal ist nicht
 * wählbar, sondern wird nur auf der Empfängerseite geladen, wenn der Absender
 * „Per Sie“ gewählt hat (siehe applySalutation()).
 */
final class I18n
{
    /** Wählbare Sprachen im Header-Umschalter (gültige Werte für das Cookie ks_lang). */
    public const LANGS = ['de', 'en'];
    public const COOKIE = 'ks_lang';
    public const SALUTATIONS = ['du', 'sie'];
    private const FALLBACK = 'de';

    private static string $lang = self::FALLBACK;
    private static bool $fromCookie = false;
    /** @var array<string, string> */
    private static array $strings = [];

    public static function init(): void
    {
        $cookie = $_COOKIE[self::COOKIE] ?? null;
        // Altes Cookie aus Versionen vor 26.12.7 („DE (Sie)“) zählt als Wahl für DE
        if ($cookie === 'de_formal') {
            $cookie = 'de';
        }
        if (is_string($cookie) && in_array($cookie, self::LANGS, true)) {
            self::$fromCookie = true;
            self::load($cookie);
            return;
        }
        self::$fromCookie = false;
        self::load(self::detectBrowser());
    }

    /** Sprachcode der Auswahl: de | de_formal | en. */
    public static function lang(): string
    {
        return self::$lang;
    }

    /** Aktiver Eintrag im Header-Umschalter: de (auch bei geladenem de_formal) | en. */
    public static function switcherLang(): string
    {
        return self::isGerman() ? 'de' : 'en';
    }

    /** BCP-47-Code für <html lang> und Intl (de | en). */
    public static function htmlLang(): string
    {
        return self::isGerman() ? 'de' : 'en';
    }

    public static function isGerman(): bool
    {
        return str_starts_with(self::$lang, 'de');
    }

    /** Hat der Besucher selbst eine Sprache gewählt (Cookie ks_lang)? */
    public static function hasChoice(): bool
    {
        return self::$fromCookie;
    }

    public static function isValidSalutation(mixed $value): bool
    {
        return is_string($value) && in_array($value, self::SALUTATIONS, true);
    }

    /**
     * Vom Absender gewählte Anrede ('du' | 'sie') für die Empfängerseite anwenden.
     * Greift nur, wenn der Empfänger keine eigene Sprache gewählt hat und Deutsch
     * angezeigt wird. Englischsprachige Browser bleiben bei Englisch.
     */
    public static function applySalutation(mixed $salutation): void
    {
        if (self::$fromCookie || !self::isGerman()) {
            return;
        }
        $lang = $salutation === 'sie' ? 'de_formal' : 'de';
        if ($lang !== self::$lang) {
            self::load($lang);
        }
    }

    public static function t(string $key, array $params = []): string
    {
        $text = self::$strings[$key] ?? $key;
        foreach ($params as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }
        return $text;
    }

    /**
     * Text in einer bestimmten Sprache (de | en), unabhängig von der aktiven Sprache –
     * z. B. für die übersetzten Standard-Taglines auf der Systemseite.
     */
    public static function stringFor(string $lang, string $key): string
    {
        if (!in_array($lang, self::LANGS, true)) {
            return $key;
        }
        $strings = require KS_APP . '/lang/' . self::FALLBACK . '.php';
        if ($lang !== self::FALLBACK) {
            $strings = array_replace($strings, require KS_APP . '/lang/' . $lang . '.php');
        }
        return (string) ($strings[$key] ?? $key);
    }

    /** Strings mit Präfix (z. B. "js.") für das Frontend. */
    public static function forJs(): array
    {
        $out = [];
        foreach (self::$strings as $key => $value) {
            if (str_starts_with($key, 'js.') || str_starts_with($key, 'error.')) {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    private static function load(string $lang): void
    {
        self::$lang = $lang;
        // Basis ist immer de.php: Fehlende Übersetzungen fallen auf Deutsch (per Du) zurück,
        // de_formal.php enthält nur die Texte, die sich in der Anrede unterscheiden.
        $strings = require KS_APP . '/lang/' . self::FALLBACK . '.php';
        if ($lang !== self::FALLBACK) {
            $file = KS_APP . '/lang/' . $lang . '.php';
            $strings = array_replace($strings, is_file($file) ? require $file : []);
        }
        self::$strings = $strings;
    }

    private static function detectBrowser(): string
    {
        foreach (explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
            $code = strtolower(substr(trim($part), 0, 2));
            if ($code === 'de' || $code === 'en') {
                return $code;
            }
        }
        return self::FALLBACK;
    }
}
