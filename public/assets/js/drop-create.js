/**
 * StillePost – Kunden-Drop-Link anlegen. Der Browser erzeugt für jeden Link ein eigenes
 * Schlüsselpaar. Mit Passwort verlässt der private Schlüssel den Browser nur verschlüsselt, das
 * Passwort selbst wird nie übertragen.
 */

import { ApiError, apiUrl, copyText, flashButton, nextPaint, postForm, setBusy, showMessage, t } from './core.js';
import { isSupported } from './crypto.js';
import { decryptPrivateJwk, encryptPrivateJwk, generateDropKeyPair } from './drop-crypto.js';

const $ = (id) => document.getElementById(id);

const form = $('drop-create-form');
const submitBtn = $('drop-create-submit');
const statusBox = $('drop-create-status');
const noteInput = $('drop-note');
const passwordInput = $('drop-password');
const passwordToggle = $('drop-password-toggle');
const passwordResult = $('drop-result-password');
const resultBox = $('drop-create-result');
const linkInput = $('drop-link');
const copyBtn = $('drop-link-copy');

function updateSalutation() {
    form.querySelectorAll('input[name="salutation"]').forEach((input) => {
        input.closest('label').classList.toggle('is-checked', input.checked);
    });
}

function showPassword(visible) {
    passwordInput.type = visible ? 'text' : 'password';
    passwordToggle.textContent = t(visible ? 'js.drop.password_hide' : 'js.drop.password_show');
}

/** Schlüsselfelder für drop_create; mit Passwort ohne den Klartext-Schlüssel. */
async function createKeyFields(password) {
    const { publicJwk, privateJwk } = await generateDropKeyPair();
    const publicField = { public_jwk: JSON.stringify(publicJwk) };
    if (!password) return { ...publicField, key_mode: 'plain', private_jwk: JSON.stringify(privateJwk) };

    const encrypted = await encryptPrivateJwk(privateJwk, password);
    // Vor dem Speichern prüfen: Mit einem unlesbaren Schlüssel wäre der Eingang verloren
    if ((await decryptPrivateJwk(encrypted, password)).d !== privateJwk.d) throw new Error('Key verification failed');
    return { ...publicField, key_mode: 'password', private_jwk_enc: JSON.stringify(encrypted) };
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (submitBtn.disabled) return;
    if (noteInput.value.trim() === '') {
        showMessage(statusBox, 'error', t('js.drop.note_required'));
        noteInput.focus();
        return;
    }
    showMessage(statusBox, null, null);
    const password = passwordInput.value;
    setBusy(submitBtn, true, password ? t('js.share.deriving') : undefined);
    try {
        await nextPaint();
        const fields = {
            note: noteInput.value,
            expiry: $('drop-expiry').value,
            domain: $('drop-domain')?.value ?? '',
            salutation: form.querySelector('input[name="salutation"]:checked')?.value ?? 'du',
            ...await createKeyFields(password),
        };
        const { drop } = await postForm(apiUrl('drop_create'), fields);
        linkInput.value = drop.url;
        passwordInput.value = '';
        showPassword(false);
        passwordResult.hidden = !password;
        form.hidden = true;
        resultBox.hidden = false;
        linkInput.focus();
        linkInput.select();
    } catch (error) {
        showMessage(statusBox, 'error', error instanceof ApiError ? error.message : t('error.generic'));
        if (!(error instanceof ApiError)) console.error(error);
    } finally {
        setBusy(submitBtn, false);
    }
});

form.querySelectorAll('input[name="salutation"]').forEach((input) => input.addEventListener('change', updateSalutation));
passwordToggle.addEventListener('click', () => {
    showPassword(passwordInput.type === 'password');
    passwordInput.focus();
});
copyBtn.addEventListener('click', async () => {
    if (await copyText(linkInput.value, linkInput)) flashButton(copyBtn, t('js.copied'));
});
$('drop-create-again').addEventListener('click', () => {
    form.reset();
    updateSalutation();
    linkInput.value = '';
    resultBox.hidden = true;
    form.hidden = false;
    noteInput.focus();
});

if (!isSupported()) {
    showMessage(statusBox, 'error', t('js.share.crypto_unavailable'));
    submitBtn.disabled = true;
}
