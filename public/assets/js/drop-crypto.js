/**
 * StillePost – Kunden-Drop-Links: hybride Verschlüsselung (ECDH P-256 + AES-256-GCM).
 *
 * - Der Browser des Kunden erzeugt einen zufälligen AES-256-Schlüssel für Inhalt und Manifest
 *   (gleiches Chunk-Format wie bei Shares, siehe crypto.js) und verpackt ihn für den Public Key
 *   des Drops: ephemeres ECDH → HKDF-SHA256 (gebunden an Drop-ID und beide Public Keys) → AES-256-GCM.
 * - Jeder Drop-Link hat ein eigenes Schlüsselpaar. Ohne Passwort liegt der private Schlüssel auf
 *   dem Server; mit Passwort wird er im Browser mit einem per PBKDF2-HMAC-SHA256 abgeleiteten
 *   AES-256-GCM-Schlüssel verschlüsselt, der Server erhält nur das Ergebnis.
 *
 * Bewusst ohne DOM-Abhängigkeiten (auch in Node testbar).
 */

import {
    SALT_LENGTH, decodeText, decrypt, encodeText, encrypt, fromBase64Url, randomBytes, toBase64Url,
} from './crypto.js';

const DROP_CURVE = { name: 'ECDH', namedCurve: 'P-256' };
export const DROP_PBKDF2_ITERATIONS = 600000;

const publicPart = ({ kty, crv, x, y }) => ({ kty, crv, x, y });
const privatePart = ({ kty, crv, x, y, d }) => ({ kty, crv, x, y, d });

/** Neues Schlüsselpaar für einen Drop-Link: { publicJwk, privateJwk }. */
export async function generateDropKeyPair() {
    const pair = await crypto.subtle.generateKey(DROP_CURVE, true, ['deriveBits']);
    const jwk = await crypto.subtle.exportKey('jwk', pair.privateKey);
    return { publicJwk: publicPart(jwk), privateJwk: privatePart(jwk) };
}

const importDropPublic = (jwk) => crypto.subtle.importKey('jwk', publicPart(jwk), DROP_CURVE, false, []);
const importDropPrivate = (jwk) => crypto.subtle.importKey('jwk', privatePart(jwk), DROP_CURVE, false, ['deriveBits']);

/** Schlüssel zum Verpacken: HKDF über das ECDH-Geheimnis, Kontext = Drop-ID + beide Public Keys. */
async function dropWrapKey(privateKey, publicKey, dropId, ephemeralJwk, recipientJwk) {
    const secret = await crypto.subtle.deriveBits({ name: 'ECDH', public: publicKey }, privateKey, 256);
    const base = await crypto.subtle.importKey('raw', secret, 'HKDF', false, ['deriveKey']);
    const info = encodeText(
        `ks1|drop-wrap|${dropId}|${ephemeralJwk.x}.${ephemeralJwk.y}|${recipientJwk.x}.${recipientJwk.y}`,
    );
    return crypto.subtle.deriveKey(
        { name: 'HKDF', hash: 'SHA-256', salt: new Uint8Array(0), info },
        base,
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt'],
    );
}

const dropKeyAad = (dropId) => encodeText(`ks1|drop-key|${dropId}`);
// Bezeichnung aus 26.12.14 (Team-Schlüssel) – nicht ändern, sonst werden bestehende Drops unlesbar
const DROP_PRIVATE_AAD = encodeText('ks1|drop-team-private');

/** Inhalts-Schlüssel (32 Byte) für den Public Key des Drops verpacken. */
export async function wrapDropKey(rawKey, recipientJwk, dropId) {
    const ephemeral = await generateDropKeyPair();
    const wrapKey = await dropWrapKey(
        await importDropPrivate(ephemeral.privateJwk),
        await importDropPublic(recipientJwk),
        dropId, ephemeral.publicJwk, recipientJwk,
    );
    const wrapped = await encrypt(wrapKey, rawKey, dropKeyAad(dropId));
    return { ephemeralJwk: ephemeral.publicJwk, wrappedKey: toBase64Url(wrapped) };
}

/** Inhalts-Schlüssel mit dem privaten Schlüssel auspacken; wirft bei falschem Schlüssel. */
export async function unwrapDropKey(wrappedKey, ephemeralJwk, privateJwk, dropId) {
    const wrapKey = await dropWrapKey(
        await importDropPrivate(privateJwk),
        await importDropPublic(ephemeralJwk),
        dropId, ephemeralJwk, privateJwk,
    );
    return decrypt(wrapKey, fromBase64Url(wrappedKey), dropKeyAad(dropId));
}

async function passwordKey(password, salt, iterations) {
    const base = await crypto.subtle.importKey('raw', encodeText(password), 'PBKDF2', false, ['deriveKey']);
    return crypto.subtle.deriveKey(
        { name: 'PBKDF2', hash: 'SHA-256', salt, iterations },
        base,
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt'],
    );
}

/** Privaten Schlüssel mit dem Passwort des Drop-Links verschlüsseln (private_jwk_enc in meta.json). */
export async function encryptPrivateJwk(privateJwk, password) {
    const salt = randomBytes(SALT_LENGTH);
    const key = await passwordKey(password, salt, DROP_PBKDF2_ITERATIONS);
    const data = await encrypt(key, encodeText(JSON.stringify(privatePart(privateJwk))), DROP_PRIVATE_AAD);
    return {
        v: 1,
        kdf: { name: 'PBKDF2-SHA256', salt: toBase64Url(salt), iterations: DROP_PBKDF2_ITERATIONS },
        data: toBase64Url(data),
    };
}

/** Gegenstück zu encryptPrivateJwk(); wirft bei falschem Passwort. */
export async function decryptPrivateJwk(encrypted, password) {
    const key = await passwordKey(password, fromBase64Url(encrypted.kdf.salt), encrypted.kdf.iterations);
    return JSON.parse(decodeText(await decrypt(key, fromBase64Url(encrypted.data), DROP_PRIVATE_AAD)));
}
