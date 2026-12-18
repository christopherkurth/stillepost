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

/* ---------- Info-Tooltips ----------
 * Markup aus info_tip() (app/helpers.php): <button class="info-tip" aria-controls> + <span role="tooltip">.
 * Hover (nur Maus) und Tastaturfokus öffnen vorübergehend, Klick/Tap öffnet dauerhaft bzw. schließt.
 * Escape und Klick außerhalb schließen. Immer nur ein Tooltip offen.
 */
const TIP_MARGIN = 8;   // Mindestabstand zum Viewport-Rand
const TIP_GAP = 6;      // Abstand zwischen Icon und Popover
let openTip = null;     // { button, bubble, pinned }
let tipCloseTimer = 0;

function bubbleOf(button) {
    return document.getElementById(button.getAttribute('aria-controls'));
}

function placeTip({ button, bubble }) {
    const vw = document.documentElement.clientWidth;
    const vh = document.documentElement.clientHeight;
    const anchor = button.getBoundingClientRect();
    const box = bubble.getBoundingClientRect();

    let left = anchor.left + anchor.width / 2 - box.width / 2;
    left = Math.max(TIP_MARGIN, Math.min(left, vw - box.width - TIP_MARGIN));

    const below = anchor.bottom + TIP_GAP;
    const above = anchor.top - TIP_GAP - box.height;
    const fitsBelow = below + box.height <= vh - TIP_MARGIN;
    const flip = !fitsBelow && above >= TIP_MARGIN;
    const top = flip ? above : Math.max(TIP_MARGIN, below);

    bubble.style.left = `${Math.round(left)}px`;
    bubble.style.top = `${Math.round(top)}px`;
    bubble.style.setProperty('--tip-shift', flip ? '-2px' : '2px');
}

function showTip(button, pinned) {
    clearTimeout(tipCloseTimer);
    if (openTip && openTip.button !== button) hideTip();
    const bubble = bubbleOf(button);
    if (!bubble) return;
    if (openTip) {
        openTip.pinned = openTip.pinned || pinned;
        return;
    }
    openTip = { button, bubble, pinned };
    bubble.hidden = false;
    placeTip(openTip);
    bubble.setAttribute('data-ready', '');
    button.setAttribute('aria-expanded', 'true');
}

function hideTip() {
    clearTimeout(tipCloseTimer);
    if (!openTip) return;
    const { button, bubble } = openTip;
    bubble.hidden = true;
    bubble.removeAttribute('data-ready');
    button.setAttribute('aria-expanded', 'false');
    openTip = null;
}

/** Vorübergehend geöffnete Tooltips mit kurzer Verzögerung schließen (Weg von Icon zu Popover). */
function hideTipSoon() {
    if (!openTip || openTip.pinned) return;
    clearTimeout(tipCloseTimer);
    tipCloseTimer = setTimeout(hideTip, 150);
}

function insideOpenTip(target) {
    return openTip && (openTip.button.contains(target) || openTip.bubble.contains(target));
}

document.querySelectorAll('.info-tip').forEach((button) => {
    const bubble = bubbleOf(button);
    button.addEventListener('click', () => {
        if (openTip?.button === button && openTip.pinned) hideTip();
        else showTip(button, true);
    });
    button.addEventListener('focus', () => {
        // Nur bei Tastaturfokus; ein Tap/Mausklick wird über "click" behandelt
        if (button.matches(':focus-visible')) showTip(button, false);
    });
    button.addEventListener('blur', (event) => {
        if (openTip?.button === button && !openTip.pinned && !bubble?.contains(event.relatedTarget)) hideTip();
    });
    button.addEventListener('pointerenter', (event) => {
        if (event.pointerType === 'mouse') showTip(button, false);
    });
    button.addEventListener('pointerleave', (event) => {
        if (event.pointerType === 'mouse') hideTipSoon();
    });
    // Popover selbst ist "hoverbar" (WCAG 1.4.13): Zeiger darauf hält es offen
    bubble?.addEventListener('pointerenter', () => clearTimeout(tipCloseTimer));
    bubble?.addEventListener('pointerleave', (event) => {
        if (event.pointerType === 'mouse') hideTipSoon();
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && openTip) hideTip();
});
// Fokus wandert (z. B. per Tab) auf ein anderes Element: auch einen angehefteten Tooltip schließen
document.addEventListener('focusin', (event) => {
    if (openTip && !insideOpenTip(event.target)) hideTip();
});
document.addEventListener('pointerdown', (event) => {
    if (openTip && !insideOpenTip(event.target)) hideTip();
});

let tipFrame = 0;
function replaceTipSoon() {
    if (!openTip || tipFrame) return;
    tipFrame = requestAnimationFrame(() => {
        tipFrame = 0;
        if (openTip) placeTip(openTip);
    });
}
window.addEventListener('resize', replaceTipSoon);
window.addEventListener('scroll', replaceTipSoon, { capture: true, passive: true });
