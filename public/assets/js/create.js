/**
 * StillePost – Etwas teilen: Text oder Datei im Browser verschlüsseln (AES-GCM),
 * in Chunks hochladen und den Link einmalig anzeigen. Nur auf create.php geladen.
 */

import {
    ApiError, apiUrl, config, copyText, flashButton, formatBytes,
    nextPaint, postBinary, postForm, setBusy, showMessage, t, withRetry,
} from './core.js';
import * as kc from './crypto.js';

const $ = (id) => document.getElementById(id);

const form = $('share-form');
const submitBtn = $('share-submit');
const statusBox = $('share-status');
const textInput = $('share-text');
const fileInput = $('share-file');
const dropzone = $('dropzone');
const dropzoneText = $('dropzone-text');
const passwordInput = $('share-password');
const noteInput = $('share-note');
const expirySelect = $('share-expiry');
const burnInput = $('share-burn');
const domainSelect = $('share-domain'); // nur bei hinterlegten Domain-Profilen
const progressBox = $('upload-progress');
const progressBar = $('upload-bar');
const progressText = $('upload-text');
const cancelBtn = $('upload-cancel');
const resultBox = $('share-result');
const linkInput = $('share-link');
const copyBtn = $('copy-link');
const newShareBtn = $('new-share');
const passwordHint = $('result-password-hint');

let selectedFile = null;
let controller = null;
let uploading = false;
// Hat der Benutzer „Burn after reading“ selbst umgeschaltet, bleibt seine Wahl beim Tabwechsel erhalten
let burnTouched = false;

// ---------------------------------------------------------------------
// Formular
// ---------------------------------------------------------------------

function currentType() {
    return form.querySelector('input[name="type"]:checked')?.value ?? 'text';
}

function currentSalutation() {
    return form.querySelector('input[name="salutation"]:checked')?.value ?? 'du';
}

function updatePanels() {
    const type = currentType();
    form.querySelectorAll('[data-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.panel !== type;
    });
    form.querySelectorAll('input[name="type"], input[name="salutation"]').forEach((input) => {
        input.closest('label')?.classList.toggle('is-checked', input.checked);
    });
}

/** Standard: Burn bei Text an, bei Datei aus – solange der Benutzer nicht selbst gewählt hat. */
function applyBurnDefault() {
    if (!burnTouched) burnInput.checked = currentType() === 'text';
}

function setFile(file) {
    selectedFile = file ?? null;
    dropzone.classList.toggle('has-file', Boolean(selectedFile));
    dropzoneText.textContent = selectedFile
        ? `${selectedFile.name} (${formatBytes(selectedFile.size)})`
        : t('js.share.file_drop');
    if (selectedFile && selectedFile.size > config.maxFileSize) {
        showMessage(statusBox, 'error', t('js.share.file_too_large', { max: formatBytes(config.maxFileSize) }));
    } else {
        showMessage(statusBox, null, null);
    }
}

function lockForm(locked) {
    form.querySelectorAll('input, textarea, select').forEach((el) => { el.disabled = locked; });
    dropzone.classList.toggle('is-disabled', locked);
}

function updateProgress(done, total) {
    const percent = total > 0 ? Math.floor((done / total) * 100) : 100;
    progressBar.value = percent;
    progressText.textContent = t('js.share.progress', {
        done: formatBytes(done),
        total: formatBytes(total),
        percent,
    });
}

function resetForm() {
    form.reset();
    setFile(null);
    linkInput.value = '';
    resultBox.hidden = true;
    form.hidden = false;
    burnTouched = false;
    updatePanels();
    applyBurnDefault();
    showMessage(statusBox, null, null);
}

/**
 * Share-Link bauen. Mit einer anderen als der aktuellen Domain: https://<domain> + Basis-Pfad
 * der App (gleicher Document Root auf allen Domains), sonst wie bisher relativ zur Seite.
 */
function shareLink(id, urlKey, domain) {
    const base = domain && domain !== window.location.hostname
        ? new URL(config.basePath || '/', `https://${domain}`)
        : new URL('.', window.location.href);
    const url = new URL(`view.php?id=${encodeURIComponent(id)}`, base);
    return `${url.href}#key=${kc.toBase64Url(urlKey)}`;
}

function validate(type, text) {
    if (type === 'text') {
        if (text.trim() === '') return t('js.share.error_no_text');
        if (kc.encodeText(text).length > config.maxTextSize) {
            return t('js.share.text_too_large', { max: formatBytes(config.maxTextSize) });
        }
    } else {
        if (!selectedFile) return t('js.share.error_no_file');
        if (selectedFile.size > config.maxFileSize) {
            return t('js.share.file_too_large', { max: formatBytes(config.maxFileSize) });
        }
    }
    return null;
}

async function createShare(event) {
    event.preventDefault();
    if (uploading) return;

    const type = currentType();
    const text = textInput.value;
    const file = type === 'file' ? selectedFile : null;
    const password = passwordInput.value;
    const domain = domainSelect ? domainSelect.value : '';

    const problem = validate(type, text);
    if (problem) {
        showMessage(statusBox, 'error', problem);
        return;
    }

    uploading = true;
    controller = new AbortController();
    const { signal } = controller;
    let uploadId = null;
    showMessage(statusBox, null, null);

    try {
        // 1. Schlüssel – bei Passwort PBKDF2 (dauert auf langsamen Geräten spürbar)
        setBusy(submitBtn, true, password ? t('js.share.deriving') : t('js.share.encrypting'));
        lockForm(true);
        await nextPaint();

        const urlKey = kc.randomBytes(kc.KEY_LENGTH);
        const salt = password ? kc.randomBytes(kc.SALT_LENGTH) : null;
        const iterations = password ? config.pbkdf2Iterations : 0;
        const key = await kc.deriveKey(urlKey, password, salt, iterations);

        const burnToken = kc.randomBytes(32);
        const burnHash = await kc.sha256Hex(burnToken);

        const textBytes = type === 'text' ? kc.encodeText(text) : null;
        const size = textBytes ? textBytes.length : file.size;
        const chunkSize = config.chunkSize;
        const chunkCount = Math.max(1, Math.ceil(size / chunkSize));

        // 2. Upload anlegen
        const init = await postForm(apiUrl('upload_init'), {
            type,
            size,
            chunk_count: chunkCount,
            expiry: expirySelect.value,
            burn: burnInput.checked ? '1' : '0',
            salutation: currentSalutation(),
            domain,
            note: noteInput.value,
            filename: file ? file.name : '',
            has_password: password ? '1' : '0',
            salt: salt ? kc.toBase64Url(salt) : '',
            iterations: iterations || '',
            burn_hash: burnHash,
        }, { signal });
        uploadId = init.id;

        // 3. Chunks einzeln verschlüsseln und sequentiell hochladen
        setBusy(submitBtn, true, t('js.share.uploading'));
        progressBox.hidden = false;
        updateProgress(0, size);

        for (let index = 0; index < chunkCount; index++) {
            const start = index * chunkSize;
            const end = Math.min(size, start + chunkSize);
            const plain = textBytes
                ? textBytes.subarray(start, end)
                : new Uint8Array(await file.slice(start, end).arrayBuffer());
            const encrypted = await kc.encrypt(key, plain, kc.chunkAad(uploadId, index, chunkCount));
            await withRetry(
                () => postBinary(apiUrl('upload_chunk', { id: uploadId, index }), encrypted, { signal }),
                { signal },
            );
            updateProgress(end, size);
        }

        // 4. Verschlüsseltes Manifest (Name, Typ, Burn-Token) und Abschluss
        setBusy(submitBtn, true, t('js.share.finalizing'));
        const manifest = {
            v: 1,
            type,
            filename: file ? file.name : null,
            mime: file ? (file.type || null) : null,
            size,
            burn_token: kc.toBase64Url(burnToken),
        };
        const encryptedManifest = await kc.encrypt(key, kc.encodeText(JSON.stringify(manifest)), kc.manifestAad(uploadId));
        await postForm(apiUrl('upload_finalize'), { id: uploadId, manifest: kc.toBase64Url(encryptedManifest) }, { signal });

        // 5. Link anzeigen (nur jetzt – der Server kennt den Schlüssel nicht)
        linkInput.value = shareLink(uploadId, urlKey, domain);
        passwordHint.hidden = !password;
        form.hidden = true;
        resultBox.hidden = false;
        linkInput.focus();
        linkInput.select();
        uploadId = null;
    } catch (error) {
        if (uploadId) {
            postForm(apiUrl('upload_abort'), { id: uploadId }).catch(() => {});
        }
        if (signal.aborted) {
            showMessage(statusBox, 'info', t('js.share.cancelled'));
        } else {
            showMessage(statusBox, 'error', error instanceof ApiError ? error.message : t('js.share.failed'));
            if (!(error instanceof ApiError)) console.error(error);
        }
    } finally {
        uploading = false;
        controller = null;
        progressBox.hidden = true;
        setBusy(submitBtn, false);
        lockForm(false);
    }
}

form.querySelectorAll('input[name="type"]').forEach((input) => input.addEventListener('change', () => {
    updatePanels();
    applyBurnDefault();
    showMessage(statusBox, null, null);
}));

form.querySelectorAll('input[name="salutation"]').forEach((input) => input.addEventListener('change', updatePanels));

burnInput.addEventListener('change', () => { burnTouched = true; });

fileInput.addEventListener('change', () => setFile(fileInput.files?.[0]));

['dragenter', 'dragover'].forEach((name) => dropzone.addEventListener(name, (event) => {
    event.preventDefault();
    if (!uploading) dropzone.classList.add('is-dragover');
}));
['dragleave', 'drop'].forEach((name) => dropzone.addEventListener(name, (event) => {
    event.preventDefault();
    dropzone.classList.remove('is-dragover');
}));
dropzone.addEventListener('drop', (event) => {
    if (uploading) return;
    const file = event.dataTransfer?.files?.[0];
    if (file) setFile(file);
});

form.addEventListener('submit', createShare);
cancelBtn.addEventListener('click', () => controller?.abort());
newShareBtn.addEventListener('click', resetForm);
copyBtn.addEventListener('click', async () => {
    if (await copyText(linkInput.value, linkInput)) flashButton(copyBtn, t('js.copied'));
});

window.addEventListener('beforeunload', (event) => {
    if (uploading) event.preventDefault();
});

if (!kc.isSupported()) {
    $('crypto-unsupported').hidden = false;
    submitBtn.disabled = true;
}
updatePanels();
applyBurnDefault();
