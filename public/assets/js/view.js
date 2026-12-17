/**
 * StillePost – Empfängerseite: Entschlüsseln, Download, Burn-after-reading-Bestätigung.
 */

import {
    apiUrl, config, copyText, flashButton, formatBytes, getBinary,
    nextPaint, postForm, setBusy, showMessage, t, withRetry,
} from './core.js';
import * as kc from './crypto.js';

const $ = (id) => document.getElementById(id);

const share = config.share;
const statusBox = $('view-status');
const form = $('unlock-form');
const unlockBtn = $('unlock-btn');
const passwordInput = $('view-password');
const progressBox = $('download-progress');
const progressBar = $('download-bar');
const progressText = $('download-text');
const textResult = $('text-result');
const textOutput = $('text-output');
const copyBtn = $('copy-text');
const fileResult = $('file-result');
const saveAgainBtn = $('save-again');

let objectUrl = null;
let downloadName = 'download';

function safeMime(mime) {
    return typeof mime === 'string' && /^[\w.+-]+\/[\w.+-]+$/.test(mime) ? mime : 'application/octet-stream';
}

async function fetchChunk(key, index) {
    const data = await withRetry(() => getBinary(apiUrl('share_chunk', { id: share.id, index })));
    return kc.decrypt(key, data, kc.chunkAad(share.id, index, share.chunk_count));
}

function triggerDownload() {
    if (!objectUrl) return;
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = downloadName;
    link.rel = 'noopener';
    document.body.append(link);
    link.click();
    link.remove();
}

/**
 * Alle Chunks laden und entschlüsseln. Wirft, wenn die Gesamtgröße nicht stimmt: Danach folgt
 * evtl. der Burn, ein unvollständiger Inhalt wäre dann endgültig verloren.
 */
async function fetchContent(key, manifest) {
    const total = share.size;
    let done = 0;
    const chunks = [];

    const update = () => {
        const percent = total > 0 ? Math.floor((done / total) * 100) : 100;
        progressBar.value = percent;
        progressText.textContent = t('js.view.progress', { done: formatBytes(done), total: formatBytes(total), percent });
    };
    update();
    progressBox.hidden = share.type === 'text' && share.chunk_count === 1;

    for (let index = 0; index < share.chunk_count; index++) {
        const plain = await fetchChunk(key, index);
        chunks.push(plain);
        done += plain.length;
        update();
    }
    if (done !== total || (typeof manifest.size === 'number' && manifest.size !== total)) {
        throw new Error(t('js.view.size_mismatch'));
    }
    progressBox.hidden = true;
    return chunks;
}

async function showText(key, manifest) {
    // Erst zusammensetzen, dann dekodieren: Ein Zeichen kann über eine Chunk-Grenze reichen
    const bytes = new Uint8Array(await new Blob(await fetchContent(key, manifest)).arrayBuffer());
    textOutput.value = kc.decodeText(bytes);
    textResult.hidden = false;
}

async function downloadFile(key, manifest) {
    const chunks = await fetchContent(key, manifest);
    const blob = new Blob(chunks, { type: safeMime(manifest.mime) });
    // Einzelne Chunk-Puffer sofort freigeben (RAM auf Smartphones schonen)
    chunks.length = 0;

    objectUrl = URL.createObjectURL(blob);
    downloadName = (typeof manifest.filename === 'string' && manifest.filename.trim()) || 'download';

    $('file-name').textContent = downloadName;
    $('file-size').textContent = `(${formatBytes(blob.size)})`;
    fileResult.hidden = false;
    triggerDownload();
}

async function confirmBurn(manifest) {
    try {
        await postForm(apiUrl('share_burn'), { id: share.id, token: manifest.burn_token });
        showMessage(statusBox, 'info', t('js.view.burned'));
    } catch (error) {
        showMessage(statusBox, 'warning', t('js.view.burn_failed', { error: error.message }));
    }
}

async function unlock(event) {
    event.preventDefault();
    const urlKey = kc.keyFromHash(window.location.hash);
    if (!urlKey) {
        showMessage(statusBox, 'error', t('js.view.missing_key'));
        return;
    }
    const password = passwordInput ? passwordInput.value : '';
    if (share.has_password && !password) {
        showMessage(statusBox, 'error', t('js.view.password_required'));
        passwordInput?.focus();
        return;
    }

    showMessage(statusBox, null, null);
    setBusy(unlockBtn, true, share.has_password ? t('js.view.deriving') : t('js.view.decrypting'));
    if (passwordInput) passwordInput.disabled = true;
    // Spinner sicher zeichnen lassen, bevor PBKDF2 (600 000 Iterationen) startet
    await nextPaint();

    // 1. Schlüssel ableiten und Manifest entschlüsseln (prüft Schlüssel + Passwort)
    let key;
    let manifest;
    try {
        const salt = share.kdf ? kc.fromBase64Url(share.kdf.salt) : null;
        key = await kc.deriveKey(urlKey, password, salt, share.kdf?.iterations ?? 0);
        const raw = await kc.decrypt(key, kc.fromBase64Url(share.manifest), kc.manifestAad(share.id));
        manifest = JSON.parse(kc.decodeText(raw));
    } catch {
        setBusy(unlockBtn, false);
        if (passwordInput) {
            passwordInput.disabled = false;
            passwordInput.select();
        }
        showMessage(statusBox, 'error', share.has_password ? t('js.view.wrong_password') : t('js.view.invalid_key'));
        return;
    }

    // 2. Inhalt laden und entschlüsseln
    try {
        setBusy(unlockBtn, true, t('js.view.decrypting'));
        if (share.type === 'text') {
            await showText(key, manifest);
        } else {
            await downloadFile(key, manifest);
        }
        form.hidden = true;
    } catch (error) {
        progressBox.hidden = true;
        setBusy(unlockBtn, false);
        if (passwordInput) passwordInput.disabled = false;
        showMessage(statusBox, 'error', t('js.view.failed', { error: error.message }));
        return;
    }

    // 3. Erst nach vollständig erfolgreicher Entschlüsselung: Burn bestätigen
    if (share.burn) {
        await confirmBurn(manifest);
    }
}

function init() {
    if (!share) return;
    if (!kc.isSupported()) {
        showMessage(statusBox, 'error', t('js.share.crypto_unavailable'));
        return;
    }
    if (!kc.keyFromHash(window.location.hash)) {
        showMessage(statusBox, 'error', t('js.view.missing_key'));
        return;
    }
    form.hidden = false;
    form.addEventListener('submit', unlock);
    copyBtn.addEventListener('click', async () => {
        if (await copyText(textOutput.value, textOutput)) flashButton(copyBtn, t('js.copied'));
    });
    saveAgainBtn.addEventListener('click', triggerDownload);
    window.addEventListener('pagehide', () => {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
    });
    (passwordInput ?? unlockBtn).focus();
}

init();
