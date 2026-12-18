<?php

declare(strict_types=1);

use StillePost\I18n;
use StillePost\Version;

/** HTML-Escaping für Ausgaben in Templates. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** Übersetzung (siehe app/lang/*.php). */
function t(string $key, array $params = []): string
{
    return I18n::t($key, $params);
}

/** Relativer Asset-Pfad mit Cache-Busting über die App-Version. */
function asset(string $path): string
{
    return 'assets/' . ltrim($path, '/') . '?v=' . rawurlencode(Version::current());
}

/**
 * Import-Map für alle eigenen ES-Module: Ein import von './core.js' lädt core.js?v=<version>.
 * Ohne sie kämen importierte Module nach einem Update bis zu 30 Tage lang aus dem Browser-Cache.
 *
 * @return array{imports: array<string, string>}
 */
function import_map(): array
{
    $imports = [];
    foreach (glob(KS_ROOT . '/public/assets/js/*.js') ?: [] as $file) {
        $path = 'js/' . basename($file);
        $imports['./assets/' . $path] = './' . asset($path);
    }
    return ['imports' => $imports];
}

/** JSON sicher in ein <script type="application/json"> einbetten. */
function json_script(mixed $data): string
{
    return (string) json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
}

/** Bytes lesbar formatieren (z. B. "4.2 MB"). */
function format_bytes(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $value = (float) $bytes;
    $i = 0;
    while ($value >= 1024 && $i < count($units) - 1) {
        $value /= 1024;
        $i++;
    }
    $formatted = $i === 0 ? (string) $bytes : number_format($value, 1, I18n::isGerman() ? ',' : '.', '');
    return $formatted . ' ' . $units[$i];
}

/** Zeitstempel in der aktuellen Sprache formatieren. */
function format_datetime(int $timestamp): string
{
    return date(I18n::isGerman() ? 'd.m.Y, H:i' : 'Y-m-d, H:i', $timestamp);
}

/** Relativer Zeitpunkt in der Vergangenheit, z. B. "vor 12 Minuten" / "12 minutes ago". */
function format_relative(int $timestamp, ?int $now = null): string
{
    $diff = max(0, ($now ?? time()) - $timestamp);
    if ($diff < 60) {
        return t('time.just_now');
    }
    foreach ([['day', 86400], ['hour', 3600], ['minute', 60]] as [$unit, $seconds]) {
        if ($diff >= $seconds) {
            $n = intdiv($diff, $seconds);
            return t('time.ago_' . $unit . ($n === 1 ? '' : 's'), ['n' => $n]);
        }
    }
    return t('time.just_now');
}

/**
 * Info-Tooltip: runder Icon-Button mit Popover für längere Erklärtexte.
 * Öffnen bei Hover, Tastaturfokus und Klick/Tap; Schließen per Escape oder Klick außerhalb
 * (Logik und Positionierung in assets/js/updater.js, Gestaltung in app.css und den Designs).
 *
 * @param string $text   Erklärtext (reiner Text, wird escaped)
 * @param string $topic  Bezeichnung, zu der der Text gehört: Teil des Button-Namens für Screenreader
 */
function info_tip(string $text, string $topic): string
{
    static $n = 0;
    $id = 'info-tip-' . ++$n;
    return '<button type="button" class="info-tip" aria-expanded="false" aria-controls="' . $id . '" aria-describedby="' . $id . '"'
        . ' aria-label="' . e(t('system.info_tip', ['title' => $topic])) . '">'
        . '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false">'
        . '<circle cx="8" cy="8" r="6.75" fill="none" stroke="currentColor" stroke-width="1.5"/>'
        . '<path d="M8 7.25v4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>'
        . '<circle cx="8" cy="4.9" r="1" fill="currentColor"/></svg></button>'
        . '<span class="info-tip__bubble" id="' . $id . '" role="tooltip" hidden>' . e($text) . '</span>';
}
