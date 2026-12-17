/**
 * StillePost – Dashboard: eingegangenen Kunden-Drop im Browser entschlüsseln.
 *
 * Das Panel liegt außerhalb der Tabelle, damit deren automatische Aktualisierung weder das
 * Ergebnis noch eine laufende Passworteingabe verwirft. Das Passwort eines Drop-Links wird weder
 * übertragen noch gespeichert.
 */

import {
    ApiError, apiUrl, copyText, flashButton, formatBytes, getBinary, nextPaint, postForm, setBusy, showMessage, t, withRetry,
} from './core.js';
import * as kc from './crypto.js';
import { decryptPrivateJwk, unwrapDropKey } from './drop-crypto.js';

const $ = (id) => document.getElementById(id);

const panel = $('drop-panel');
const title = $('drop-panel-title');
const statusBox = $('drop-panel-status');
const unlockForm = $('drop-unlock');
const passwordInput = $('drop-unlock-password');
const legacyHint = $('drop-unlock-legacy');
const unlockBtn = $('drop-unlock-btn');
const progressBox = $('drop-progress');
const progressBar = $('drop-progress-bar');
const progressText = $('drop-progress-text');
const textResult = $('drop-text-result');
const textOutput = $('drop-text-output');
const fileResult = $('drop-file-result');

let current = null; // { id, drop, onOpened } – wechselt beim Öffnen/Schließen, beendet laufende Vorgänge
let objectUrl = null;
let downloadName = 'download';

function reset() {
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = null;
    textOutput.value = '';
    unlockForm.reset();
    [unlockForm, progressBox, textResult, fileResult].forEach((node) => { node.hidden = true; });
    showMessage(statusBox, null, null);
}

export function closeDropPanel(id = null) {
    if (!current || (id !== null && current.id !== id)) return;
    current = null;
    reset();
    panel.hidden = true;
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

function askPassword(message = null) {
    unlockForm.hidden = false;
    showMessage(statusBox, 'error', message);
    passwordInput.focus();
    passwordInput.select();
}

/** Inhalt mit dem privaten Schlüssel entschlüsseln und anzeigen bzw. speichern. */
async function decryptContent(job, privateJwk) {
    const { drop } = job;
    const rawKey = await unwrapDropKey(drop.wrapped_key, drop.ephemeral_jwk, privateJwk, drop.id);
    const key = await kc.deriveKey(rawKey);
    rawKey.fill(0);
    const manifest = JSON.parse(kc.decodeText(
        await kc.decrypt(key, kc.fromBase64Url(drop.manifest), kc.manifestAad(drop.id)),
    ));
    // Typ und Größe nennt auch der Server im Klartext – maßgeblich ist das Manifest
    if (manifest.type !== drop.type || manifest.size !== drop.size) throw new Error(t('js.drop.tampered'));

    const chunks = [];
    let done = 0;
    progressBox.hidden = false;
    for (let index = 0; index < drop.chunk_count; index++) {
        const data = await withRetry(() => getBinary(apiUrl('drop_download', { id: drop.id, index })));
        const plain = await kc.decrypt(key, data, kc.chunkAad(drop.id, index, drop.chunk_count));
        if (current !== job) return;
        chunks.push(plain);
        done += plain.length;
        const percent = drop.size > 0 ? Math.floor((done / drop.size) * 100) : 100;
        progressBar.value = percent;
        progressText.textContent = t('js.view.progress', { done: formatBytes(done), total: formatBytes(drop.size), percent });
    }
    if (done !== drop.size) throw new Error(t('js.view.size_mismatch'));
    progressBox.hidden = true;
    showMessage(statusBox, null, null);

    if (drop.type === 'text') {
        // Blob statt Verketten: Ein Text kann bei kleiner Chunk-Größe mehrere Chunks haben
        const bytes = new Uint8Array(await new Blob(chunks).arrayBuffer());
        if (current !== job) return;
        textOutput.value = kc.decodeText(bytes);
        textResult.hidden = false;
    } else {
        const mime = typeof manifest.mime === 'string' && /^[\w.+-]+\/[\w.+-]+$/.test(manifest.mime)
            ? manifest.mime : 'application/octet-stream';
        objectUrl = URL.createObjectURL(new Blob(chunks, { type: mime }));
        downloadName = (typeof manifest.filename === 'string' && manifest.filename.trim()) || 'download';
        $('drop-file-name').textContent = downloadName;
        $('drop-file-size').textContent = `(${formatBytes(drop.size)})`;
        fileResult.hidden = false;
        triggerDownload();
    }
    job.onOpened();
}

async function run(job, privateJwk) {
    try {
        await decryptContent(job, privateJwk);
    } catch (error) {
        if (current !== job) return;
        progressBox.hidden = true;
        showMessage(statusBox, 'error', error instanceof ApiError || error.constructor === Error
            ? t('js.view.failed', { error: error.message })
            : t('js.drop.decrypt_failed'));
    }
}

/** Privaten Schlüssel mit dem Passwort des Drop-Links entschlüsseln; null bei falschem Passwort. */
async function unlockPrivateKey(job, password) {
    showMessage(statusBox, null, t('js.share.deriving'), { busy: true });
    await nextPaint();
    try {
        return await decryptPrivateJwk(job.drop.private_jwk_enc, password);
    } catch {
        return null;
    }
}

/** Panel für einen Eingang öffnen und entschlüsseln (fragt bei Bedarf das Passwort des Drop-Links ab). */
export async function openDrop(item, button, onOpened) {
    const job = { id: item.id, drop: null, onOpened };
    reset();
    current = job;
    title.textContent = item.note;
    panel.hidden = false;
    panel.scrollIntoView({ block: 'nearest' });
    setBusy(button, true);
    try {
        showMessage(statusBox, null, t('js.view.decrypting'), { busy: true });
        job.drop = (await postForm(apiUrl('drop_open'), { id: item.id })).drop;
        if (current !== job) return;

        if (job.drop.key_mode !== 'password') {
            await run(job, job.drop.private_jwk);
            return;
        }
        legacyHint.hidden = !job.drop.legacy_master;
        askPassword();
    } catch (error) {
        if (current === job) showMessage(statusBox, 'error', error.message);
    } finally {
        setBusy(button, false);
    }
}

unlockForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const job = current;
    if (!job?.drop || unlockBtn.disabled) return;
    const password = passwordInput.value;
    if (!password) {
        askPassword(t('js.view.password_required'));
        return;
    }
    setBusy(unlockBtn, true);
    const privateJwk = await unlockPrivateKey(job, password);
    setBusy(unlockBtn, false);
    if (current !== job) return;
    if (!privateJwk) {
        askPassword(t('js.drop.wrong_password'));
        return;
    }
    unlockForm.reset();
    unlockForm.hidden = true;
    await run(job, privateJwk);
});

$('drop-panel-close').addEventListener('click', () => closeDropPanel());
$('drop-save-again').addEventListener('click', triggerDownload);
$('drop-text-copy').addEventListener('click', async () => {
    if (await copyText(textOutput.value, textOutput)) flashButton($('drop-text-copy'), t('js.copied'));
});
window.addEventListener('pagehide', () => {
    if (objectUrl) URL.revokeObjectURL(objectUrl);
});
