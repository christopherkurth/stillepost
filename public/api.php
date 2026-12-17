<?php
/**
 * StillePost – JSON-API
 *
 * Alle Requests: Session-Cookie + X-CSRF-Token-Header.
 *
 * Eingeloggt:
 *   POST ?action=upload_init       Upload anlegen (Metadaten)
 *   POST ?action=upload_chunk      &id=…&index=…  (Body: verschlüsselter Chunk, application/octet-stream)
 *   POST ?action=upload_finalize   id, manifest
 *   POST ?action=upload_abort      id
 *   POST ?action=shares_list       → shares (aktiv), history (Verlauf der letzten audit_retention_days Tage)
 *   POST ?action=share_delete      id   Inhalt sofort löschen, Eintrag wandert in den Verlauf
 *   POST ?action=history_remove    id   Verlaufseintrag vorzeitig endgültig entfernen
 * Öffentlich (Empfänger):
 *   GET  ?action=share_chunk       &id=…&index=…
 *        Der Abruf von index=0 zählt als Öffnung (view_count/last_viewed_at in meta.json).
 *        view.js lädt Chunk 0 erst nach erfolgreicher Manifest-Entschlüsselung, daher
 *        zählen weder Link-Previews (laden nur view.php) noch falsche Passwörter.
 *   POST ?action=share_burn        id, token
 *   Geschlossene Shares (status ≠ active) liefern hier immer 404.
 *
 * Kunden-Drop-Links, eingeloggt:
 *   POST ?action=drop_create          note, expiry, domain, salutation, public_jwk, key_mode:
 *                                       plain (+ private_jwk) oder password (+ private_jwk_enc, nie das Passwort)
 *   POST ?action=drops_list           → drops (wartend, eingegangen), history
 *   POST ?action=drop_open            id   Manifest und Schlüsselmaterial zum Entschlüsseln im Browser
 *   GET  ?action=drop_download        &id=…&index=…  (index=0 zählt als Abruf)
 *   POST ?action=drop_delete          id
 *   POST ?action=drop_history_remove  id
 * Kunden-Drop-Links, öffentlich (Kunde; Upload-Token aus drop_init im Header
 * X-Upload-Token, nie in der URL – die landet im Access-Log):
 *   POST ?action=drop_init            id, type, size
 *   POST ?action=drop_chunk           &id=…&index=…  (Body: verschlüsselter Chunk)
 *   POST ?action=drop_finalize        id, upload, manifest, wrapped_key, ephemeral_jwk
 *   POST ?action=drop_abort           id, upload
 *   Benutzte und abgelaufene Links antworten mit 410.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use StillePost\Auth;
use StillePost\Config;
use StillePost\Csrf;
use StillePost\DropStore;
use StillePost\Http;
use StillePost\I18n;
use StillePost\RateLimit;
use StillePost\Session;
use StillePost\ShareException;
use StillePost\ShareStore;

header('X-Robots-Tag: noindex, nofollow');

$action = Http::query('action');
// shares_list und drops_list fragt das Dashboard jede Minute ab – das ist keine Aktivität
Session::start(touch: !in_array($action, ['shares_list', 'drops_list'], true));

$publicDropActions = ['drop_init', 'drop_chunk', 'drop_finalize', 'drop_abort'];
$publicActions = ['share_chunk', 'share_burn', ...$publicDropActions];
$getActions = ['share_chunk', 'drop_download'];

if (in_array($action, $getActions, true) !== (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET')) {
    Http::jsonError(t('error.bad_request'), 405);
}

Csrf::requireValid();
$user = in_array($action, $publicActions, true) ? null : Auth::requireApi();

// Session freigeben: lange Up-/Downloads sollen andere Requests nicht blockieren
session_write_close();

/** Verschlüsselten Chunk ausliefern. */
$sendChunk = static function (string $file): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    Http::noCache();
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="chunk.bin"');
    readfile($file);
    exit;
};

$store = new ShareStore();
$drops = new DropStore();
$id = isset($_GET['id']) ? Http::query('id') : Http::post('id');
$uploadToken = (string) ($_SERVER['HTTP_X_UPLOAD_TOKEN'] ?? '');
$index = filter_var(Http::query('index'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

// Lastbegrenzung pro IP. Das Chunk-Limit richtet sich nach der größten erlaubten Datei, damit ein
// regulärer Download auch bei kleiner chunk_size nie daran scheitert.
if (in_array($action, ['share_chunk', 'drop_chunk'], true)) {
    $perFile = (int) ceil(max(Config::int('max_file_size'), DropStore::MAX_SIZE) / ShareStore::chunkSize());
    $limit = Config::int('rate_limit_chunks');
    RateLimit::enforceIp('chunk', $limit > 0 ? max($limit, 5 * $perFile) : 0);
} elseif ($user === null) {
    RateLimit::enforceIp('action', Config::int('rate_limit_actions'));
}

// Empfänger ohne eigene Sprachwahl: Fehlermeldungen in der vom Absender gewählten Anrede
if ($user === null) {
    $publicMeta = in_array($action, $publicDropActions, true) ? $drops->get($id) : $store->get($id);
    I18n::applySalutation($publicMeta['salutation'] ?? 'du');
}

try {
    switch ($action) {
        case 'upload_init':
            Http::json(['ok' => true] + $store->createUpload($user, Http::postFields()));

        case 'upload_chunk':
            if ($index === false) {
                Http::jsonError(t('error.bad_request'), 400);
            }
            $input = fopen('php://input', 'rb');
            $store->storeChunk($user, $id, $index, $input);
            fclose($input);
            Http::json(['ok' => true]);

        case 'upload_finalize':
            Http::json(['ok' => true, 'share' => $store->finalizeUpload($user, $id, Http::post('manifest'))]);

        case 'upload_abort':
            $store->abortUpload($user, $id);
            Http::json(['ok' => true]);

        case 'shares_list':
            $lists = $store->list();
            Http::json([
                'ok'             => true,
                'shares'         => $lists['active'],
                'history'        => $lists['history'],
                'retention_days' => ShareStore::auditRetentionDays(),
                'now'            => time(),
            ]);

        case 'share_delete':
            if (!$store->delete($id, $user)) {
                throw ShareException::make('share.err.not_found', 404);
            }
            Http::json(['ok' => true]);

        case 'history_remove':
            if (!$store->removeFromHistory($id)) {
                throw ShareException::make('share.err.not_found', 404);
            }
            Http::json(['ok' => true]);

        case 'share_chunk':
            $meta = $publicMeta;
            $file = ($meta !== null && $index !== false) ? $store->chunkFile($meta, $index) : null;
            if ($file === null) {
                throw ShareException::make('share.err.not_found', 404);
            }
            if ($index === 0) {
                $store->recordView($id);
            }
            $sendChunk($file);

        case 'share_burn':
            $store->burn($id, Http::post('token'));
            Http::json(['ok' => true]);

        // Kunden-Drop-Links: Team
        case 'drop_create':
            Http::json(['ok' => true, 'drop' => $drops->create($user, Http::postFields())]);

        case 'drops_list':
            Http::json(['ok' => true] + $drops->list());

        case 'drop_open':
            Http::json(['ok' => true, 'drop' => $drops->open($id)]);

        case 'drop_download':
            $file = $index !== false ? $drops->chunkFile($id, $index) : null;
            if ($file === null) {
                throw ShareException::make('drop.err.not_found', 404);
            }
            if ($index === 0) {
                $drops->recordOpen($id);
            }
            $sendChunk($file);

        case 'drop_delete':
            if (!$drops->delete($id, $user)) {
                throw ShareException::make('drop.err.not_found', 404);
            }
            Http::json(['ok' => true]);

        case 'drop_history_remove':
            if (!$drops->removeFromHistory($id)) {
                throw ShareException::make('drop.err.not_found', 404);
            }
            Http::json(['ok' => true]);

        // Kunden-Drop-Links: Kunde. Antworten enthalten nie einen Link oder Schlüssel.
        case 'drop_init':
            Http::json(['ok' => true] + $drops->initUpload($id, Http::postFields()));

        case 'drop_chunk':
            if ($index === false) {
                Http::jsonError(t('error.bad_request'), 400);
            }
            $input = fopen('php://input', 'rb');
            $drops->storeChunk($id, $uploadToken, $index, $input);
            fclose($input);
            Http::json(['ok' => true]);

        case 'drop_finalize':
            $drops->finalize($id, $uploadToken, Http::postFields());
            Http::json(['ok' => true]);

        case 'drop_abort':
            $drops->abortUpload($id, $uploadToken);
            Http::json(['ok' => true]);

        default:
            Http::jsonError(t('error.bad_request'), 400);
    }
} catch (ShareException $e) {
    Http::jsonError($e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 400);
}
