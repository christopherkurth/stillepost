/**
 * StillePost – Client-seitige Verschlüsselung (Web Crypto API).
 *
 * - URL-Key: 32 Zufallsbytes, nur im Link-Fragment (#key=…)
 * - Ohne Passwort: AES-GCM-256-Key = URL-Key
 * - Mit Passwort:  AES-GCM-256-Key = PBKDF2-SHA256(URL-Key ‖ Passwort, Salt, Iterationen)
 * - Jeder Chunk:   eigener zufälliger 12-Byte-IV, Format IV ‖ Ciphertext ‖ Tag (16 B)
 * - AAD bindet jeden Chunk an Share-ID, Position und Anzahl (Schutz vor Vertauschen/Abschneiden)
 *
 * Bewusst ohne DOM-Abhängigkeiten (auch in Node testbar).
 */

const encoder = new TextEncoder();
const decoder = new TextDecoder('utf-8', { fatal: true });

export const KEY_LENGTH = 32;
export const SALT_LENGTH = 16;
export const IV_LENGTH = 12;
export const TAG_LENGTH = 16;
export const OVERHEAD = IV_LENGTH + TAG_LENGTH;

export function isSupported() {
    return Boolean(globalThis.crypto?.subtle && globalThis.crypto?.getRandomValues && globalThis.isSecureContext !== false);
}

export function randomBytes(length) {
    const bytes = new Uint8Array(length);
    crypto.getRandomValues(bytes);
    return bytes;
}

export function toBase64Url(bytes) {
    let binary = '';
    for (let i = 0; i < bytes.length; i += 0x8000) {
        binary += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
    }
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

export function fromBase64Url(value) {
    if (typeof value !== 'string' || !/^[A-Za-z0-9_-]*$/.test(value)) {
        throw new Error('Invalid base64url');
    }
    let base64 = value.replace(/-/g, '+').replace(/_/g, '/');
    while (base64.length % 4) base64 += '=';
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return bytes;
}

export const encodeText = (text) => encoder.encode(text);
export const decodeText = (bytes) => decoder.decode(bytes);

/** AES-GCM-Schlüssel aus URL-Key (und optional Passwort) ableiten. */
export async function deriveKey(urlKey, password = '', salt = null, iterations = 0) {
    if (!(urlKey instanceof Uint8Array) || urlKey.length !== KEY_LENGTH) {
        throw new Error('Invalid key');
    }
    if (!password) {
        return crypto.subtle.importKey('raw', urlKey, { name: 'AES-GCM' }, false, ['encrypt', 'decrypt']);
    }
    const passwordBytes = encoder.encode(password);
    const material = new Uint8Array(urlKey.length + passwordBytes.length);
    material.set(urlKey);
    material.set(passwordBytes, urlKey.length);

    const baseKey = await crypto.subtle.importKey('raw', material, 'PBKDF2', false, ['deriveKey']);
    material.fill(0);
    return crypto.subtle.deriveKey(
        { name: 'PBKDF2', hash: 'SHA-256', salt, iterations },
        baseKey,
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt'],
    );
}

export function chunkAad(shareId, index, count) {
    return encoder.encode(`ks1|chunk|${shareId}|${index}|${count}`);
}

export function manifestAad(shareId) {
    return encoder.encode(`ks1|manifest|${shareId}`);
}

/** Verschlüsseln: Ergebnis ist IV ‖ Ciphertext ‖ Tag. */
export async function encrypt(key, data, aad) {
    const iv = randomBytes(IV_LENGTH);
    const cipher = new Uint8Array(await crypto.subtle.encrypt(
        { name: 'AES-GCM', iv, additionalData: aad, tagLength: TAG_LENGTH * 8 },
        key,
        data,
    ));
    const out = new Uint8Array(IV_LENGTH + cipher.length);
    out.set(iv);
    out.set(cipher, IV_LENGTH);
    return out;
}

/** Entschlüsseln; wirft bei falschem Schlüssel oder manipulierten Daten. */
export async function decrypt(key, data, aad) {
    const bytes = data instanceof Uint8Array ? data : new Uint8Array(data);
    if (bytes.length < OVERHEAD) {
        throw new Error('Ciphertext too short');
    }
    return new Uint8Array(await crypto.subtle.decrypt(
        { name: 'AES-GCM', iv: bytes.subarray(0, IV_LENGTH), additionalData: aad, tagLength: TAG_LENGTH * 8 },
        key,
        bytes.subarray(IV_LENGTH),
    ));
}

export async function sha256Hex(bytes) {
    const hash = new Uint8Array(await crypto.subtle.digest('SHA-256', bytes));
    return Array.from(hash, (b) => b.toString(16).padStart(2, '0')).join('');
}

/** Link-Fragment "#key=…" auslesen (null, wenn ungültig). */
export function keyFromHash(hash) {
    const value = new URLSearchParams(String(hash || '').replace(/^#/, '')).get('key');
    if (!value) return null;
    try {
        const key = fromBase64Url(value);
        return key.length === KEY_LENGTH ? key : null;
    } catch {
        return null;
    }
}
