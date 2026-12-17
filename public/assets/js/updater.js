/**
 * StillePost – Self-Updater (Admin).
 */

import { copyText, flashButton, formatDate, postForm, setBusy, showMessage, t } from './core.js';

const checkBtn = document.getElementById('check-btn');
const installBtn = document.getElementById('install-btn');
const restoreBtn = document.getElementById('restore-btn');
const status = document.getElementById('update-status');
const result = document.getElementById('update-result');
const titleEl = document.getElementById('release-title');
const dateEl = document.getElementById('release-date');
const notesEl = document.getElementById('release-notes');
const linkEl = document.getElementById('release-link');
const cleanupBtn = document.getElementById('cleanup-btn');
const cronStatus = document.getElementById('cron-status');
const cleanupMessage = document.getElementById('cleanup-message');

let latest = null;
let running = false;

function lockAll(locked) {
    [checkBtn, installBtn, restoreBtn, cleanupBtn].forEach((btn) => {
        if (btn && btn.getAttribute('aria-busy') !== 'true') btn.disabled = locked;
    });
}

function reloadSoon() {
    setTimeout(() => location.reload(), 1500);
}

async function check() {
    if (running) return;
    running = true;
    lockAll(true);
    setBusy(checkBtn, true, t('js.updater.checking'));
    showMessage(status, null, null);
    result.hidden = true;

    try {
        const data = await postForm('system.php', { action: 'check' });
        latest = data;
        if (!data.update_available) {
            showMessage(status, 'success', t('js.updater.up_to_date', { version: data.current }));
            return;
        }

        showMessage(status, 'info', t('js.updater.available', { version: data.latest }));
        titleEl.textContent = data.name || data.tag;
        dateEl.textContent = data.published_at ? t('js.updater.published', { date: formatDate(data.published_at) }) : '';
        // Release Notes bewusst als reiner Text (kein HTML/Markdown-Rendering)
        notesEl.textContent = data.notes?.trim() || t('js.updater.no_notes');
        installBtn.textContent = t('js.updater.install', { version: data.latest });
        if (data.html_url) {
            linkEl.href = data.html_url;
            linkEl.hidden = false;
        } else {
            linkEl.hidden = true;
        }
        result.hidden = false;
    } catch (error) {
        showMessage(status, 'error', error.message);
    } finally {
        setBusy(checkBtn, false);
        lockAll(false);
        running = false;
    }
}

async function install() {
    if (running || !latest) return;
    if (!window.confirm(t('js.updater.install_confirm', { version: latest.latest }))) return;

    running = true;
    lockAll(true);
    setBusy(installBtn, true);
    showMessage(status, null, t('js.updater.installing'), { busy: true });

    try {
        const data = await postForm('system.php', { action: 'install' });
        showMessage(status, 'success', t('js.updater.installed_ok', { version: data.version }));
        result.hidden = true;
        reloadSoon();
    } catch (error) {
        showMessage(status, 'error', error.message);
        setBusy(installBtn, false);
        lockAll(false);
        running = false;
    }
}

async function restore() {
    if (running) return;
    const version = restoreBtn.dataset.version;
    if (!window.confirm(t('js.updater.restore_confirm', { version }))) return;

    running = true;
    lockAll(true);
    setBusy(restoreBtn, true);
    showMessage(status, null, t('js.updater.restoring'), { busy: true });

    try {
        const data = await postForm('system.php', { action: 'restore' });
        showMessage(status, 'success', t('js.updater.restored_ok', { version: data.version }));
        reloadSoon();
    } catch (error) {
        showMessage(status, 'error', error.message);
        setBusy(restoreBtn, false);
        lockAll(false);
        running = false;
    }
}

/** Bereinigung sofort ausführen; das Status-Fragment kommt fertig gerendert vom Server. */
async function runCleanup() {
    if (running) return;
    running = true;
    lockAll(true);
    setBusy(cleanupBtn, true, t('js.cron.running'));
    showMessage(cleanupMessage, null, null);

    try {
        const data = await postForm('system.php', { action: 'cleanup' });
        if (typeof data.html === 'string') cronStatus.innerHTML = data.html;
        showMessage(cleanupMessage, 'success', t('js.cron.done', { duration: data.status?.duration_ms ?? 0 }));
    } catch (error) {
        showMessage(cleanupMessage, 'error', error.message);
    } finally {
        setBusy(cleanupBtn, false);
        lockAll(false);
        running = false;
    }
}

// Cronjob-Befehl kopieren (Delegation, da #cron-status nach einem Lauf ersetzt wird)
cronStatus?.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-command]');
    if (!button) return;
    const input = cronStatus.querySelector('[data-cron-command]');
    if (input && await copyText(input.value, input)) flashButton(button, t('js.copied'));
});

checkBtn?.addEventListener('click', check);
cleanupBtn?.addEventListener('click', runCleanup);
installBtn?.addEventListener('click', install);
restoreBtn?.addEventListener('click', restore);
