/**
 * Clock Point: meldingen op de gekoppelde gsm.
 * Alleen in de app vanaf het startscherm.
 * default → knop aanzetten; granted → abonneren en weg; denied → herstelpad.
 */

const LEGACY_DECIDED_KEY = 'wp-push-decided';
const DECLINED_KEY = 'wp-push-declined';

let synced = false;
let subscribeError = false;
let subscribeAttempt = 0;

function pushRoot() {
    return document.querySelector('[data-wp-push]');
}

function helpPanel() {
    return document.querySelector('[data-wp-push-help]');
}

function standaloneDisplay() {
    return window.matchMedia('(display-mode: standalone)').matches
        || window.matchMedia('(display-mode: fullscreen)').matches
        || window.matchMedia('(display-mode: minimal-ui)').matches
        || window.navigator.standalone === true;
}

function syncStandaloneClass() {
    document.documentElement.classList.toggle('wp-pwa-standalone', standaloneDisplay());
}

function pushSupported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

function canAsk() {
    return pushSupported() && standaloneDisplay();
}

function clearLegacyDecided() {
    try {
        window.localStorage.removeItem(LEGACY_DECIDED_KEY);
    } catch {
        // Private mode.
    }
}

function readDeclined() {
    try {
        return window.localStorage.getItem(DECLINED_KEY) === '1';
    } catch {
        return false;
    }
}

function writeDeclined(on) {
    try {
        if (on) {
            window.localStorage.setItem(DECLINED_KEY, '1');
        } else {
            window.localStorage.removeItem(DECLINED_KEY);
        }
    } catch {
        // Private mode.
    }
    document.documentElement.classList.toggle('wp-push-declined', on);
}

function showElement(selector, on) {
    document.querySelectorAll(selector).forEach((element) => {
        element.hidden = !on;
    });
}

function setPushState(state) {
    const root = document.documentElement;
    root.classList.toggle('wp-push-offer', state === 'offer');
    root.classList.toggle('wp-push-asking', state === 'asking');
    root.classList.toggle('wp-push-blocked', state === 'blocked');
    root.classList.toggle('wp-push-ready', state === 'ready');
    if (state !== 'offer') {
        showElement('[data-wp-push-error]', false);
    }
}

function openBlockedHelp() {
    const panel = helpPanel();
    if (!panel) {
        return;
    }
    panel.hidden = false;
    panel.setAttribute('aria-hidden', 'false');
}

function closeBlockedHelp() {
    const panel = helpPanel();
    if (!panel) {
        return;
    }
    panel.hidden = true;
    panel.setAttribute('aria-hidden', 'true');
    showElement('[data-wp-push-still]', false);
}

function syncPushUi() {
    syncStandaloneClass();
    clearLegacyDecided();

    if (!canAsk()) {
        setPushState('idle');
        closeBlockedHelp();
        return;
    }

    const permission = Notification.permission;
    if (permission === 'granted') {
        closeBlockedHelp();
        // Fout of "Geen Pushmeldingen": de kaart blijft het aanbod, geen stille ready.
        setPushState((subscribeError || readDeclined()) ? 'offer' : 'ready');
        return;
    }
    if (permission === 'denied') {
        setPushState('blocked');
        return;
    }
    setPushState('offer');
}

function urlBase64ToUint8Array(value) {
    const padding = '='.repeat((4 - (value.length % 4)) % 4);
    const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(base64);
    const output = new Uint8Array(raw.length);
    for (let index = 0; index < raw.length; index += 1) {
        output[index] = raw.charCodeAt(index);
    }
    return output;
}

function encodePushKey(buffer) {
    if (!buffer) {
        return '';
    }
    const bytes = new Uint8Array(buffer);
    let binary = '';
    for (let index = 0; index < bytes.length; index += 1) {
        binary += String.fromCharCode(bytes[index]);
    }

    return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
}

function stillCurrent(attempt) {
    return attempt === subscribeAttempt && !readDeclined();
}

async function endpointHash(endpoint) {
    if (!window.crypto?.subtle || typeof TextEncoder === 'undefined') {
        return '';
    }
    const digest = await window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(endpoint));

    return Array.from(new Uint8Array(digest)).map((byte) => byte.toString(16).padStart(2, '0')).join('');
}

async function storeSubscription(root, subscription) {
    // Heeft de server dit abonnement al voor dit toestel, dan niets opnieuw versturen.
    const hash = await endpointHash(subscription.endpoint);
    if (hash !== '' && hash === (root.dataset.endpointHash || '')) {
        return;
    }
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const response = await fetch(root.dataset.url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
            endpoint: subscription.endpoint,
            public_key: encodePushKey(subscription.getKey('p256dh')),
            auth_token: encodePushKey(subscription.getKey('auth')),
            locale: (root.dataset.locale || 'nl').slice(0, 2).toLowerCase(),
        }),
    });
    if (!response.ok) {
        throw new Error('push');
    }
    if (hash !== '') {
        root.dataset.endpointHash = hash;
    }
}

async function subscribeWithKey(registration, applicationServerKey) {
    try {
        return await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey,
        });
    } catch (error) {
        if (error?.name !== 'InvalidStateError') {
            throw error;
        }
        const existing = await registration.pushManager.getSubscription();
        if (existing) {
            await existing.unsubscribe();
        }

        return registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey,
        });
    }
}

async function subscribe(root, attempt) {
    const registration = await navigator.serviceWorker.ready;
    if (!stillCurrent(attempt)) {
        return;
    }
    const applicationServerKey = urlBase64ToUint8Array(root.dataset.publicKey || '');
    let subscription = await registration.pushManager.getSubscription();
    if (!subscription || !subscription.getKey('p256dh') || !subscription.getKey('auth')) {
        if (subscription) {
            await subscription.unsubscribe();
        }
        subscription = await subscribeWithKey(registration, applicationServerKey);
    }
    if (!stillCurrent(attempt)) {
        return;
    }
    await storeSubscription(root, subscription);
    if (!stillCurrent(attempt)) {
        return;
    }
    subscribeError = false;
    writeDeclined(false);
    setPushState('ready');
    closeBlockedHelp();
}

function subscribeFailed(error, attempt) {
    if (!stillCurrent(attempt)) {
        return;
    }
    // Geen automatische herhaling: die maakte "Geen Pushmeldingen" weer ongedaan.
    subscribeError = true;
    console.error('WinProx: abonneren op meldingen mislukt', error);
    closeBlockedHelp();
    setPushState('offer');
    showElement('[data-wp-push-error]', true);
}

function startSubscribe(root) {
    synced = true;
    const attempt = subscribeAttempt;
    subscribe(root, attempt).catch((error) => subscribeFailed(error, attempt));
}

function beginSubscribe(root) {
    subscribeAttempt += 1;
    subscribeError = false;
    writeDeclined(false);
    showElement('[data-wp-push-error]', false);
    setPushState('ready');
    startSubscribe(root);
}

/** "Opnieuw controleren": lees de toestemming opnieuw en geef altijd zichtbare feedback. */
function retryPermission() {
    const root = pushRoot();
    if (!root || !canAsk()) {
        closeBlockedHelp();
        syncPushUi();
        return;
    }
    const permission = Notification.permission;
    if (permission === 'granted') {
        closeBlockedHelp();
        beginSubscribe(root);
        return;
    }
    if (permission === 'default') {
        closeBlockedHelp();
        writeDeclined(false);
        setPushState('offer');
        return;
    }
    setPushState('blocked');
    openBlockedHelp();
    showElement('[data-wp-push-still]', true);
}

function refreshPush() {
    syncPushUi();
    const root = pushRoot();
    if (synced || subscribeError || readDeclined() || !root || !canAsk() || Notification.permission !== 'granted') {
        return;
    }
    startSubscribe(root);
}

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) {
        return;
    }

    if (target.closest('[data-wp-push-help-close]')) {
        closeBlockedHelp();
        return;
    }

    if (target.closest('[data-wp-push-retry]')) {
        retryPermission();
        return;
    }

    if (target.closest('[data-wp-push-decline]')) {
        subscribeAttempt += 1;
        subscribeError = false;
        writeDeclined(true);
        closeBlockedHelp();
        showElement('[data-wp-push-error]', false);
        setPushState('offer');
        return;
    }

    if (target.closest('[data-wp-push-blocked]')) {
        openBlockedHelp();
        return;
    }

    const button = target.closest('[data-wp-push-enable]');
    const root = button?.closest('[data-wp-push]') || pushRoot();
    if (!button || !root || !canAsk()) {
        return;
    }
    if (Notification.permission === 'denied') {
        setPushState('blocked');
        openBlockedHelp();
        return;
    }
    if (Notification.permission === 'granted') {
        beginSubscribe(root);
        return;
    }

    setPushState('asking');
    Notification.requestPermission().then((permission) => {
        if (permission === 'granted') {
            beginSubscribe(root);
            return;
        }
        if (permission === 'denied') {
            setPushState('blocked');
            openBlockedHelp();
            return;
        }
        setPushState('offer');
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && helpPanel() && !helpPanel().hidden) {
        closeBlockedHelp();
    }
});

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') {
        synced = false;
        refreshPush();
    }
});
window.addEventListener('focus', () => {
    synced = false;
    refreshPush();
});

clearLegacyDecided();
writeDeclined(readDeclined());
syncStandaloneClass();
['standalone', 'fullscreen', 'minimal-ui'].forEach((mode) => {
    window.matchMedia(`(display-mode: ${mode})`).addEventListener('change', refreshPush);
});
document.addEventListener('wp-homescreen-installed', refreshPush);
document.addEventListener('DOMContentLoaded', refreshPush);
document.addEventListener('livewire:navigated', refreshPush);
document.addEventListener('livewire:init', () => {
    if (window.Livewire?.hook) {
        window.Livewire.hook('morphed', () => refreshPush());
    }
});
