/**
 * WebAuthn-hulpjes: base64url <-> ArrayBuffer en het antwoord van de browser als JSON.
 */

export function b64ToBuf(value) {
    const b64 = String(value).replace(/-/g, '+').replace(/_/g, '/');
    const bin = atob(b64 + '='.repeat((4 - (b64.length % 4)) % 4));
    const buf = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) {
        buf[i] = bin.charCodeAt(i);
    }
    return buf.buffer;
}

export function bufToB64(buf) {
    const bytes = new Uint8Array(buf);
    let bin = '';
    for (let i = 0; i < bytes.length; i++) {
        bin += String.fromCharCode(bytes[i]);
    }
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

export function credentialToJson(cred, withAttestation) {
    const response = {
        clientDataJSON: bufToB64(cred.response.clientDataJSON),
    };
    if (withAttestation) {
        response.attestationObject = bufToB64(cred.response.attestationObject);
        if (typeof cred.response.getTransports === 'function') {
            response.transports = cred.response.getTransports();
        }
    } else {
        response.authenticatorData = bufToB64(cred.response.authenticatorData);
        response.signature = bufToB64(cred.response.signature);
        response.userHandle = cred.response.userHandle ? bufToB64(cred.response.userHandle) : null;
    }
    return {
        id: cred.id,
        rawId: bufToB64(cred.rawId),
        type: cred.type,
        response,
    };
}

export function preparePublicKey(options) {
    const publicKey = { ...options };
    if (publicKey.authenticatorSelection && typeof publicKey.authenticatorSelection === 'object') {
        const selection = { ...publicKey.authenticatorSelection };
        for (const key of Object.keys(selection)) {
            if (selection[key] == null || selection[key] === '') {
                delete selection[key];
            }
        }
        publicKey.authenticatorSelection = selection;
    }
    // Geef de passkey van dit toestel voorrang (Windows Hello, Touch ID) boven telefoon of USB-sleutel.
    publicKey.hints = ['client-device'];
    publicKey.challenge = b64ToBuf(publicKey.challenge);
    if (publicKey.user?.id) {
        publicKey.user = { ...publicKey.user, id: b64ToBuf(publicKey.user.id) };
    }
    for (const list of ['allowCredentials', 'excludeCredentials']) {
        if (Array.isArray(publicKey[list])) {
            publicKey[list] = publicKey[list].map((item) => ({ ...item, id: b64ToBuf(item.id) }));
        }
    }
    return publicKey;
}

export function webauthnSupported() {
    return typeof window.PublicKeyCredential !== 'undefined'
        && typeof navigator.credentials !== 'undefined'
        && typeof navigator.credentials.get === 'function';
}

/**
 * Het beheer heeft geen csrf-meta (Livewire draagt zijn eigen token); dan
 * gaat het versleutelde XSRF-TOKEN-cookie mee, dat Laravel ook aanvaardt.
 */
function csrfHeaders() {
    const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (meta) {
        return { 'X-CSRF-TOKEN': meta };
    }
    const cookie = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));

    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) } : {};
}

export async function postJson(url, body = {}) {
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...csrfHeaders(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    return { ok: res.ok, status: res.status, data };
}
