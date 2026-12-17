/**
 * StillePost – Dashboard: gemeinsame Übersicht der aktiven Freigaben und Verlauf
 * (gelöscht / abgeholt / abgelaufen, nur Metadaten). Erstellen: create.js auf create.php.
 * Dazu empfangene Inhalte (Drop-Links); entschlüsselt werden sie in drop-decrypt.js.
 * Im Seitenkopf: Split-Button „Neuen Inhalt teilen“ mit Menü.
 */

import {
    ApiError, apiUrl, config, copyText, flashButton, formatBytes, formatDate, postForm, setBusy, showMessage, t,
} from './core.js';
import { closeDropPanel, openDrop } from './drop-decrypt.js';

const $ = (id) => document.getElementById(id);

// ---------------------------------------------------------------------
// Split-Button im Seitenkopf: Menü öffnen und schließen
// (Klick außerhalb, Escape, Tab; Pfeiltasten, Pos1 und Ende wechseln den Eintrag)
// ---------------------------------------------------------------------

function initSplitButton() {
    const split = $('create-split');
    const toggle = $('create-menu-toggle');
    const menu = $('create-menu');
    const items = [...menu.querySelectorAll('[role="menuitem"]')];

    const isOpen = () => !menu.hidden;

    function setOpen(open) {
        menu.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    }

    function openAt(index) {
        setOpen(true);
        items.at(index).focus();
    }

    toggle.addEventListener('click', () => {
        if (isOpen()) setOpen(false);
        else openAt(0);
    });
    toggle.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
        event.preventDefault();
        openAt(event.key === 'ArrowDown' ? 0 : -1);
    });
    menu.addEventListener('keydown', (event) => {
        const current = items.indexOf(document.activeElement);
        const target = {
            ArrowDown: (current + 1) % items.length,
            ArrowUp: current - 1, // -1 = letzter Eintrag
            Home: 0,
            End: -1,
        }[event.key];
        if (target === undefined) return;
        event.preventDefault();
        items.at(target).focus();
    });
    // Auch nach „Zurück“ im Browser (bfcache) soll das Menü geschlossen sein
    menu.addEventListener('click', () => setOpen(false));
    split.addEventListener('focusout', (event) => {
        if (event.relatedTarget && !split.contains(event.relatedTarget)) setOpen(false);
    });
    document.addEventListener('pointerdown', (event) => {
        if (isOpen() && !split.contains(event.target)) setOpen(false);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !isOpen()) return;
        setOpen(false);
        toggle.focus();
    });
}

initSplitButton();

// ---------------------------------------------------------------------
// Gemeinsame Übersicht aller aktiven Shares
// ---------------------------------------------------------------------

const sharesBody = $('shares-body');
const sharesWrap = $('shares-wrap');
const sharesEmpty = $('shares-empty');
const sharesStatus = $('shares-status');
const sharesCount = $('shares-count');
const refreshBtn = $('shares-refresh');

function el(tag, props = {}, ...children) {
    const node = document.createElement(tag);
    Object.assign(node, props);
    node.append(...children.filter((c) => c !== null && c !== undefined));
    return node;
}

function badge(text, variant) {
    return el('span', { className: `badge badge--${variant}`, textContent: text });
}

/** Dezentes Badge mit der Domain des Share-Links (ab 26.12.13; ältere Shares ohne Feld: keins). */
function domainBadge(share) {
    if (!share.domain) return null;
    const node = badge(share.domain, 'domain');
    node.title = t('js.share.domain_title', { domain: share.domain });
    return node;
}

function statusCell(share) {
    const count = Number(share.view_count) || 0;
    const td = el('td', { className: 'cell-status' });
    td.dataset.label = t('js.table.status');
    if (count === 0) {
        td.append(badge(t('js.share.status_unopened'), 'unopened'));
        td.title = t('js.share.not_viewed');
        return td;
    }
    const opened = badge(t('js.share.status_opened'), 'opened');
    td.append(opened, el('span', { className: 'cell-status__detail muted small', textContent: t('js.share.opened_count', { count }) }));
    if (share.last_viewed_at) td.title = t('js.share.last_viewed', { date: formatDate(share.last_viewed_at) });
    return td;
}

function shareRow(share) {
    const isFile = share.type === 'file';
    // Bei Text-Shares steht der Typ schon im Badge – kein zusätzliches fettes „Text“
    const inner = el('div', { className: 'cell-content' },
        el('span', { className: `type-pill type-pill--${share.type}`, textContent: isFile ? t('js.share.type_file') : t('js.share.type_text') }),
        isFile ? el('span', { className: 'cell-content__name', textContent: share.filename, title: share.filename }) : null,
        el('span', { className: 'muted small', textContent: formatBytes(share.size) }),
    );
    const badges = el('span', { className: 'badges' });
    if (share.burn) badges.append(badge(t('js.share.badge_burn'), 'burn'));
    if (share.has_password) badges.append(badge(t('js.share.badge_password'), 'password'));
    if (share.salutation === 'sie') badges.append(badge(t('js.share.badge_sie'), 'salutation'));
    const domain = domainBadge(share);
    if (domain) badges.append(domain);
    if (badges.childElementCount) inner.append(badges);
    const content = el('td', { className: 'cell-main' }, inner);

    const deleteBtn = el('button', { type: 'button', className: 'btn btn--danger-outline btn--sm', textContent: t('js.share.delete') });
    deleteBtn.addEventListener('click', () => deleteShare(share, deleteBtn));

    const cell = (label, text, className = '') => {
        const td = el('td', { className, textContent: text });
        td.dataset.label = label;
        return td;
    };
    content.dataset.label = t('js.table.content');

    return el('tr', {},
        content,
        statusCell(share),
        cell(t('js.table.note'), share.note || '–', share.note ? 'cell-note' : 'cell-note muted'),
        cell(t('js.table.creator'), share.created_by),
        cell(t('js.table.created'), formatDate(share.created_at), 'nowrap'),
        cell(t('js.table.expires'), formatDate(share.expires_at), 'nowrap'),
        el('td', { className: 'cell-actions' }, deleteBtn),
    );
}

// ---------------------------------------------------------------------
// Verlauf: geschlossene Shares der letzten audit_retention_days Tage
// (Inhalt ist bereits gelöscht – kein Link, nur Status und Öffnungszähler)
// ---------------------------------------------------------------------

const historyBody = $('history-body');
const historyWrap = $('history-wrap');
const historyEmpty = $('history-empty');
const historyStatus = $('history-status');
const historyCount = $('history-count');

const CLOSED_LABELS = {
    burned: 'js.share.closed_burned',
    deleted: 'js.share.closed_deleted',
    expired: 'js.share.closed_expired',
};

function shareName(share) {
    return share.type === 'file' ? share.filename : t('js.share.type_text');
}

function contentCell(share) {
    const isFile = share.type === 'file';
    const inner = el('div', { className: 'cell-content' },
        el('span', { className: `type-pill type-pill--${share.type}`, textContent: isFile ? t('js.share.type_file') : t('js.share.type_text') }),
        isFile ? el('span', { className: 'cell-content__name', textContent: share.filename, title: share.filename }) : null,
        el('span', { className: 'muted small', textContent: formatBytes(share.size) }),
    );
    const domain = domainBadge(share);
    if (domain) inner.append(el('span', { className: 'badges' }, domain));
    const td = el('td', { className: 'cell-main' }, inner);
    td.dataset.label = t('js.table.content');
    return td;
}

function historyStatusCell(share) {
    const td = el('td', { className: 'cell-status' });
    td.dataset.label = t('js.table.status');
    td.append(badge(t(CLOSED_LABELS[share.status] ?? 'js.share.closed_deleted'), share.status));

    const count = Number(share.view_count) || 0;
    const detail = count > 0 ? t('js.share.opened_count', { count }) : t('js.share.status_unopened');
    td.append(el('span', { className: 'cell-status__detail small', textContent: detail }));

    const tips = [];
    if (share.closed_by) tips.push(t('js.share.closed_by', { name: share.closed_by }));
    tips.push(count > 0 && share.last_viewed_at
        ? t('js.share.last_viewed', { date: formatDate(share.last_viewed_at) })
        : t('js.share.not_viewed'));
    td.title = tips.join('\n');
    return td;
}

function historyRow(share) {
    const removeBtn = el('button', { type: 'button', className: 'btn btn--ghost btn--sm', textContent: t('js.share.history_remove') });
    removeBtn.title = t('js.share.purge_at', { date: formatDate(share.audit_expires_at) });
    removeBtn.addEventListener('click', () => removeFromHistory(share, removeBtn));

    const cell = (label, text, className = '') => {
        const td = el('td', { className, textContent: text });
        td.dataset.label = label;
        return td;
    };

    return el('tr', {},
        contentCell(share),
        historyStatusCell(share),
        cell(t('js.table.note'), share.note || '–', 'cell-note'),
        cell(t('js.table.creator'), share.created_by),
        cell(t('js.table.created'), formatDate(share.created_at), 'nowrap'),
        cell(t('js.table.closed'), formatDate(share.closed_at), 'nowrap'),
        el('td', { className: 'cell-actions' }, removeBtn),
    );
}

// ---------------------------------------------------------------------
// Empfangene Inhalte (Drop-Links)
// ---------------------------------------------------------------------

const dropsBody = $('drops-body');
const dropsWrap = $('drops-wrap');
const dropsEmpty = $('drops-empty');
const dropsStatus = $('drops-status');
const dropsCount = $('drops-count');

function labelled(label, text, className = '') {
    const td = el('td', { className, textContent: text });
    td.dataset.label = label;
    return td;
}

/** Inhalt-Spalte: Badge „Drop-Link“, nach Eingang Typ und Größe (Dateiname erst nach dem Entschlüsseln). */
function dropContentCell(drop) {
    const inner = el('div', { className: 'cell-content' });
    if (drop.type) {
        inner.append(
            el('span', { className: `type-pill type-pill--${drop.type}`, textContent: t(drop.type === 'file' ? 'js.share.type_file' : 'js.share.type_text') }),
            el('span', { className: 'muted small', textContent: formatBytes(drop.size) }),
        );
    }
    const badges = el('span', { className: 'badges' }, badge(t('js.drop.badge'), 'salutation'));
    if (drop.key_mode === 'password') badges.append(badge(t('js.share.badge_password'), 'password'));
    const domain = domainBadge(drop);
    if (domain) badges.append(domain);
    inner.append(badges);
    const td = el('td', { className: 'cell-main' }, inner);
    td.dataset.label = t('js.table.content');
    return td;
}

function dropStatusCell(drop) {
    const td = el('td', { className: 'cell-status' });
    td.dataset.label = t('js.table.status');
    if (drop.status === 'pending') {
        td.append(badge(t('js.drop.status_pending'), 'unopened'));
        return td;
    }
    td.append(
        badge(t('js.drop.status_received'), 'ok'),
        el('span', { className: 'cell-status__detail muted small', textContent: formatDate(drop.received_at) }),
    );
    td.title = drop.last_opened_at
        ? t('js.drop.last_opened', { count: drop.open_count, date: formatDate(drop.last_opened_at) })
        : t('js.drop.not_opened');
    return td;
}

function dropRow(drop) {
    const actions = el('div', { className: 'row row--end' });
    if (drop.status === 'pending') {
        const copyBtn = el('button', { type: 'button', className: 'btn btn--ghost btn--sm', textContent: t('js.drop.copy_link') });
        copyBtn.title = drop.url;
        copyBtn.addEventListener('click', async () => {
            if (await copyText(drop.url)) flashButton(copyBtn, t('js.copied'));
            else window.prompt(t('js.drop.copy_link'), drop.url);
        });
        actions.append(copyBtn);
    } else {
        const openBtn = el('button', { type: 'button', className: 'btn btn--primary btn--sm', textContent: t('js.drop.decrypt') });
        openBtn.addEventListener('click', () => openDrop(drop, openBtn, loadShares));
        actions.append(openBtn);
    }
    const deleteBtn = el('button', { type: 'button', className: 'btn btn--danger-outline btn--sm', textContent: t('js.share.delete') });
    deleteBtn.addEventListener('click', () => deleteDrop(drop, deleteBtn));
    actions.append(deleteBtn);

    return el('tr', {},
        dropContentCell(drop),
        dropStatusCell(drop),
        labelled(t('js.table.note'), drop.note, 'cell-note'),
        labelled(t('js.table.creator'), drop.created_by),
        labelled(t('js.table.created'), formatDate(drop.created_at), 'nowrap'),
        labelled(t('js.table.expires'), formatDate(drop.expires_at), 'nowrap'),
        el('td', { className: 'cell-actions' }, actions),
    );
}

async function deleteDrop(drop, button) {
    const key = drop.status === 'pending' ? 'js.drop.delete_pending_confirm' : 'js.drop.delete_received_confirm';
    if (!window.confirm(t(key, { name: drop.note }))) return;
    setBusy(button, true);
    try {
        await postForm(apiUrl('drop_delete'), { id: drop.id });
    } catch (error) {
        if (!(error instanceof ApiError && error.status === 404)) {
            showMessage(dropsStatus, 'error', error.message);
            setBusy(button, false);
            return;
        }
    }
    closeDropPanel(drop.id);
    await loadShares();
}

function dropHistoryRow(drop) {
    const status = el('td', { className: 'cell-status' },
        badge(t(CLOSED_LABELS[drop.status] ?? 'js.share.closed_deleted'), drop.status),
        el('span', { className: 'cell-status__detail small', textContent: t(drop.received_at ? 'js.drop.history_received' : 'js.drop.history_unused') }),
    );
    status.dataset.label = t('js.table.status');
    const tips = [];
    if (drop.closed_by) tips.push(t('js.share.closed_by', { name: drop.closed_by }));
    if (drop.received_at) tips.push(`${t('js.drop.status_received')}: ${formatDate(drop.received_at)}`);
    status.title = tips.join('\n');

    const removeBtn = el('button', { type: 'button', className: 'btn btn--ghost btn--sm', textContent: t('js.share.history_remove') });
    removeBtn.title = t('js.share.purge_at', { date: formatDate(drop.audit_expires_at) });
    removeBtn.addEventListener('click', () => removeFromHistory(drop, removeBtn));

    return el('tr', {},
        dropContentCell(drop),
        status,
        labelled(t('js.table.note'), drop.note, 'cell-note'),
        labelled(t('js.table.creator'), drop.created_by),
        labelled(t('js.table.created'), formatDate(drop.created_at), 'nowrap'),
        labelled(t('js.table.closed'), formatDate(drop.closed_at), 'nowrap'),
        el('td', { className: 'cell-actions' }, removeBtn),
    );
}

function renderDrops(drops) {
    dropsBody.replaceChildren(...drops.map(dropRow));
    dropsEmpty.hidden = drops.length > 0;
    dropsWrap.hidden = drops.length === 0;
    dropsCount.textContent = drops.length ? `(${drops.length})` : '';
    showMessage(dropsStatus, null, null);
}

function renderHistory(history) {
    if (!historyBody) return; // Verlauf deaktiviert (audit_retention_days = 0)
    historyBody.replaceChildren(...history.map((item) => (item.isDrop ? dropHistoryRow(item) : historyRow(item))));
    historyEmpty.hidden = history.length > 0;
    historyWrap.hidden = history.length === 0;
    historyCount.textContent = history.length ? `(${history.length})` : '';
    showMessage(historyStatus, null, null);
}

async function removeFromHistory(share, button) {
    const name = share.isDrop ? share.note : shareName(share);
    if (!window.confirm(t('js.share.history_remove_confirm', { name }))) return;
    setBusy(button, true);
    try {
        await postForm(apiUrl(share.isDrop ? 'drop_history_remove' : 'history_remove'), { id: share.id });
    } catch (error) {
        if (!(error instanceof ApiError && error.status === 404)) {
            showMessage(historyStatus, 'error', error.message);
            setBusy(button, false);
            return;
        }
    }
    await loadShares();
}

async function loadShares() {
    setBusy(refreshBtn, true);
    try {
        const [data, dropData] = await Promise.all([postForm(apiUrl('shares_list')), postForm(apiUrl('drops_list'))]);
        sharesBody.replaceChildren(...data.shares.map(shareRow));
        sharesEmpty.hidden = data.shares.length > 0;
        sharesWrap.hidden = data.shares.length === 0;
        sharesCount.textContent = data.shares.length ? `(${data.shares.length})` : '';
        showMessage(sharesStatus, null, null);
        renderDrops(dropData.drops);
        renderHistory([...data.history, ...dropData.history.map((drop) => ({ ...drop, isDrop: true }))]
            .sort((a, b) => b.closed_at - a.closed_at));
    } catch (error) {
        showMessage(sharesStatus, 'error', error.message);
    } finally {
        setBusy(refreshBtn, false);
    }
}

async function deleteShare(share, button) {
    const name = shareName(share);
    const days = Number(config.retentionDays) || 0;
    const question = days > 0
        ? t('js.share.delete_confirm', { name, days })
        : t('js.share.delete_confirm_final', { name });
    if (!window.confirm(question)) return;
    setBusy(button, true);
    try {
        await postForm(apiUrl('share_delete'), { id: share.id });
    } catch (error) {
        if (!(error instanceof ApiError && error.status === 404)) {
            showMessage(sharesStatus, 'error', error.message);
            setBusy(button, false);
            return;
        }
    }
    await loadShares();
}

refreshBtn.addEventListener('click', loadShares);
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') loadShares();
});
setInterval(() => {
    if (document.visibilityState === 'visible') loadShares();
}, 60000);

loadShares();
