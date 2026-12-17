/**
 * StillePost – öffentliche Upload-Seite (Kunden-Drop-Link): Text oder Datei im Browser
 * verschlüsseln und genau einmal hochladen. Danach gibt es nur eine Bestätigung – keinen Link
 * und keinen Schlüssel.
 */

import {
    ApiError, apiUrl, config, formatBytes, nextPaint, postBinary, postForm, setBusy, showMessage, t, withRetry,
} from './core.js';
import * as kc from './crypto.js';
import { wrapDropKey } from './drop-crypto.js';

const $ = (id) => document.getElementById(id);

const form = $('drop-form');
const submitBtn = $('drop-submit');
const statusBox = $('drop-status');
const textInput = $('drop-text');
const fileInput = $('drop-file');
const dropzone = $('dropzone');
const dropzoneText = $('dropzone-text');
const progressBox = $('upload-progress');
const progressBar = $('upload-bar');
const progressText = $('upload-text');
const doneBox = $('drop-done');

const { drop } = config;
let selectedFile = null;
let controller = null;

const currentType = () => form.querySelector('input[name="type"]:checked')?.value ?? 'text';

function updatePanels() {
    form.querySelectorAll('[data-panel]').forEach((panel) => { panel.hidden = panel.dataset.panel !== currentType(); });
    form.querySelectorAll('input[name="type"]').forEach((input) => {
        input.closest('label').classList.toggle('is-checked', input.checked);
    });
}

function setFile(file) {
    selectedFile = file ?? null;
    dropzone.classList.toggle('has-file', Boolean(selectedFile));
    dropzoneText.textContent = selectedFile
        ? `${selectedFile.name} (${formatBytes(selectedFile.size)})`
        : t('js.share.file_drop');
    showMessage(statusBox, 'error', selectedFile && selectedFile.size > config.maxFileSize
        ? t('js.share.file_too_large', { max: formatBytes(config.maxFileSize) })
        : null);
}

function lockForm(locked) {
    form.querySelectorAll('input, textarea').forEach((el) => { el.disabled = locked; });
    dropzone.classList.toggle('is-disabled', locked);
}

function updateProgress(done, total) {
    const percent = total > 0 ? Math.floor((done / total) * 100) : 100;
    progressBar.value = percent;
    progressText.textContent = t('js.share.progress', { done: formatBytes(done), total: formatBytes(total), percent });
}

function validate(type, textBytes) {
    if (type === 'text') {
        if (textInput.value.trim() === '') return t('js.share.error_no_text');
        if (textBytes.length > config.maxTextSize) return t('js.share.text_too_large', { max: formatBytes(config.maxTextSize) });
    } else {
        if (!selectedFile) return t('js.share.error_no_file');
        if (selectedFile.size > config.maxFileSize) return t('js.share.file_too_large', { max: formatBytes(config.maxFileSize) });
    }
    return null;
}

/** Upload-Token nur im Header: URLs landen im Access-Log des Servers. */
const uploadHeader = (upload) => ({ 'X-Upload-Token': upload });

function showDone() {
    form.reset();
    textInput.value = '';
    selectedFile = null;
    form.hidden = true;
    $('drop-intro').hidden = true;
    doneBox.hidden = false;
    doneBox.focus();
}

async function submit(event) {
    event.preventDefault();
    if (controller) return;

    const type = currentType();
    const textBytes = type === 'text' ? kc.encodeText(textInput.value) : null;
    const file = type === 'file' ? selectedFile : null;
    const problem = validate(type, textBytes);
    if (problem) {
        showMessage(statusBox, 'error', problem);
        return;
    }

    controller = new AbortController();
    const { signal } = controller;
    let upload = null;
    showMessage(statusBox, null, null);

    try {
        setBusy(submitBtn, true, t('js.share.encrypting'));
        lockForm(true);
        await nextPaint();

        // 1. Zufälliger AES-256-Schlüssel, verpackt für den Public Key des Drops
        const rawKey = kc.randomBytes(kc.KEY_LENGTH);
        const key = await kc.deriveKey(rawKey);
        const { ephemeralJwk, wrappedKey } = await wrapDropKey(rawKey, drop.public_jwk, drop.id);
        rawKey.fill(0);

        const size = textBytes ? textBytes.length : file.size;
        const init = await postForm(apiUrl('drop_init'), { id: drop.id, type, size }, { signal });
        upload = init.upload;

        // 2. Chunks einzeln verschlüsseln und hochladen
        setBusy(submitBtn, true, t('js.share.uploading'));
        progressBox.hidden = false;
        updateProgress(0, size);
        for (let index = 0; index < init.chunk_count; index++) {
            const start = index * init.chunk_size;
            const end = Math.min(size, start + init.chunk_size);
            const plain = textBytes
                ? textBytes.subarray(start, end)
                : new Uint8Array(await file.slice(start, end).arrayBuffer());
            const encrypted = await kc.encrypt(key, plain, kc.chunkAad(drop.id, index, init.chunk_count));
            await withRetry(
                () => postBinary(apiUrl('drop_chunk', { id: drop.id, index }), encrypted, { signal, extraHeaders: uploadHeader(upload) }),
                { signal },
            );
            updateProgress(end, size);
        }

        // 3. Dateiname und MIME-Typ gehen nur verschlüsselt mit
        setBusy(submitBtn, true, t('js.share.finalizing'));
        const manifest = { v: 1, type, filename: file ? file.name : null, mime: file ? (file.type || null) : null, size };
        const encryptedManifest = await kc.encrypt(key, kc.encodeText(JSON.stringify(manifest)), kc.manifestAad(drop.id));
        await postForm(apiUrl('drop_finalize'), {
            id: drop.id,
            manifest: kc.toBase64Url(encryptedManifest),
            wrapped_key: wrappedKey,
            ephemeral_jwk: JSON.stringify(ephemeralJwk),
        }, { signal, extraHeaders: uploadHeader(upload) });
        upload = null;
        showDone();
    } catch (error) {
        const closed = error instanceof ApiError && (error.status === 410 || error.status === 404);
        if (upload && !closed) {
            postForm(apiUrl('drop_abort'), { id: drop.id }, { extraHeaders: uploadHeader(upload) }).catch(() => {});
        }
        if (signal.aborted) {
            showMessage(statusBox, 'info', t('js.share.cancelled'));
        } else {
            showMessage(statusBox, 'error', error instanceof ApiError ? error.message : t('js.drop.failed'));
            if (!(error instanceof ApiError)) console.error(error);
        }
    } finally {
        controller = null;
        progressBox.hidden = true;
        setBusy(submitBtn, false);
        lockForm(false);
    }
}

form.querySelectorAll('input[name="type"]').forEach((input) => input.addEventListener('change', () => {
    updatePanels();
    showMessage(statusBox, null, null);
}));
fileInput.addEventListener('change', () => setFile(fileInput.files?.[0]));
['dragenter', 'dragover'].forEach((name) => dropzone.addEventListener(name, (event) => {
    event.preventDefault();
    if (!controller) dropzone.classList.add('is-dragover');
}));
['dragleave', 'drop'].forEach((name) => dropzone.addEventListener(name, (event) => {
    event.preventDefault();
    dropzone.classList.remove('is-dragover');
}));
dropzone.addEventListener('drop', (event) => {
    const file = event.dataTransfer?.files?.[0];
    if (file && !controller) setFile(file);
});
form.addEventListener('submit', submit);
$('upload-cancel').addEventListener('click', () => controller?.abort());
window.addEventListener('beforeunload', (event) => {
    if (controller) event.preventDefault();
});

if (!kc.isSupported()) {
    showMessage(statusBox, 'error', t('js.share.crypto_unavailable'));
    submitBtn.disabled = true;
}
updatePanels();
