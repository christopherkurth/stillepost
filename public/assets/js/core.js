/**
 * StillePost – gemeinsame Frontend-Hilfen (ES-Modul).
 */

function readJson(id) {
    const el = document.getElementById(id);
    if (!el) return {};
    try {
        return JSON.parse(el.textContent || '{}');
    } catch {
        return {};
    }
}

/** Serverseitig eingebettete Konfiguration (csrf, basePath, lang, version, …). */
export const config = readJson('ks-config');

const strings = readJson('ks-i18n');

/** Übersetzung mit Platzhaltern: t('key', { name: 'x' }). */
export function t(key, params = {}) {
    let text = strings[key] ?? key;
    for (const [name, value] of Object.entries(params)) {
        text = text.replaceAll(`{${name}}`, String(value));
    }
    return text;
}

export class ApiError extends Error {
    constructor(message, status = 0, data = null) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.data = data;
    }
}

/** JSON-Antwort auswerten und bei Fehlern ApiError werfen. */
async function parseResponse(response) {
    let data = null;
    try {
        data = await response.json();
    } catch {
        throw new ApiError(t('error.generic'), response.status);
    }
    if (!response.ok || data?.ok === false) {
        throw new ApiError(data?.error || t('error.generic'), response.status, data);
    }
    return data;
}

function headers(extra = {}) {
    return { 'Accept': 'application/json', 'X-CSRF-Token': config.csrf || '', ...extra };
}

async function send(url, init) {
    try {
        return await fetch(url, { credentials: 'same-origin', ...init });
    } catch (error) {
        if (init.signal?.aborted) throw error;
        throw new ApiError(t('error.network'));
    }
}

/** URL für api.php, z. B. apiUrl('share_chunk', { id, index }). */
export function apiUrl(action, params = {}) {
    return `api.php?${new URLSearchParams({ action, ...params })}`;
}

/** POST (application/x-www-form-urlencoded) mit CSRF-Header. */
export async function postForm(url, fields = {}, { signal, extraHeaders } = {}) {
    const response = await send(url, {
        method: 'POST',
        headers: headers(extraHeaders),
        body: new URLSearchParams(fields),
        signal,
    });
    return parseResponse(response);
}

/** POST mit binärem Body (verschlüsselter Chunk). */
export async function postBinary(url, bytes, { signal, extraHeaders } = {}) {
    const response = await send(url, {
        method: 'POST',
        headers: headers({ 'Content-Type': 'application/octet-stream', ...extraHeaders }),
        body: bytes,
        signal,
    });
    return parseResponse(response);
}

/** GET mit binärer Antwort (verschlüsselter Chunk). */
export async function getBinary(url, { signal } = {}) {
    const response = await send(url, { method: 'GET', headers: headers(), cache: 'no-store', signal });
    if (!response.ok) {
        await parseResponse(response);
    }
    return new Uint8Array(await response.arrayBuffer());
}

/** Wiederholt bei Netzwerk- und Serverfehlern (5xx), nicht bei 4xx oder Abbruch. */
export async function withRetry(fn, { retries = 3, signal } = {}) {
    for (let attempt = 0; ; attempt++) {
        try {
            return await fn();
        } catch (error) {
            const retryable = !signal?.aborted && (!(error instanceof ApiError) || error.status === 0 || error.status >= 500);
            if (!retryable || attempt >= retries) throw error;
            await new Promise((resolve) => setTimeout(resolve, 800 * 2 ** attempt));
        }
    }
}

/** Text in die Zwischenablage kopieren (mit Fallback). */
export async function copyText(text, fallbackInput = null) {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        if (fallbackInput) {
            fallbackInput.select();
            return document.execCommand('copy');
        }
        return false;
    }
}

/** Kurzes "Kopiert"-Feedback auf einem Button. */
export function flashButton(button, label, ms = 1800) {
    const original = button.textContent;
    button.textContent = label;
    setTimeout(() => { button.textContent = original; }, ms);
}

/** Wartet, bis der Browser einen Frame gezeichnet hat (Ladezustand sicher sichtbar). */
export function nextPaint() {
    return new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
}

/** Button in Ladezustand versetzen (Spinner + Text) bzw. zurücksetzen. */
export function setBusy(button, busy, label = null) {
    if (!button) return;
    if (busy) {
        if (button.dataset.idleLabel === undefined) {
            button.dataset.idleLabel = button.textContent.trim();
        }
        const spinner = document.createElement('span');
        spinner.className = 'spinner';
        spinner.setAttribute('aria-hidden', 'true');
        const text = document.createElement('span');
        text.textContent = label ?? button.dataset.idleLabel;
        button.replaceChildren(spinner, text);
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
    } else {
        button.textContent = label ?? button.dataset.idleLabel ?? button.textContent;
        delete button.dataset.idleLabel;
        button.disabled = false;
        button.removeAttribute('aria-busy');
    }
}

/** Meldung in einem Container anzeigen (type: info | success | warning | error). */
export function showMessage(container, type, message, { busy = false } = {}) {
    if (!container) return;
    if (!message) {
        container.replaceChildren();
        return;
    }
    const box = document.createElement('div');
    if (busy) {
        box.className = 'status-line';
        const spinner = document.createElement('span');
        spinner.className = 'spinner';
        spinner.setAttribute('aria-hidden', 'true');
        const text = document.createElement('span');
        text.textContent = message;
        box.append(spinner, text);
    } else {
        box.className = `alert alert--${type}`;
        box.textContent = message;
    }
    container.replaceChildren(box);
}

export function formatBytes(bytes) {
    const units = ['B', 'KB', 'MB', 'GB'];
    let value = Number(bytes) || 0;
    let i = 0;
    while (value >= 1024 && i < units.length - 1) {
        value /= 1024;
        i++;
    }
    const number = i === 0 ? String(value) : value.toLocaleString(config.lang, { maximumFractionDigits: 1, minimumFractionDigits: 1 });
    return `${number} ${units[i]}`;
}

export function formatDate(value) {
    const date = value instanceof Date ? value : new Date(typeof value === 'number' ? value * 1000 : value);
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleString(config.lang, { dateStyle: 'medium', timeStyle: 'short' });
}
