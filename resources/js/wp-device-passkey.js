/**
 * Aanmelden in het beheer met Windows Hello / Touch ID / Face ID op het toestel zelf.
 * - wpPasskeyLogin: knop "Aanmelden met passkey" + stille vraag bij het openen van de
 *   pagina (conditional mediation, voorstel in het e-mailveld). Staat onder wire:ignore,
 *   zodat een Livewire-hertekening de open vraag niet afbreekt.
 * - wpPasskeyRegister: dit toestel toevoegen (na aanmelden met wachtwoord of Microsoft).
 * WinProx bewaart geen biometrie: alleen de publieke sleutel.
 */
import { credentialToJson, postJson, preparePublicKey, webauthnSupported } from './wp-webauthn';

const RENEW_MS = 4 * 60 * 1000;

function registerComponents() {
    if (!window.Alpine || window.Alpine.__wpDevicePasskey) {
        return;
    }
    window.Alpine.__wpDevicePasskey = true;

    window.Alpine.data('wpPasskeyLogin', (config = {}) => ({
        urls: config.urls ?? {},
        i18n: config.i18n ?? {},
        busy: false,
        error: '',
        controller: null,
        renewTimer: null,

        async init() {
            if (!webauthnSupported() || typeof window.PublicKeyCredential.isConditionalMediationAvailable !== 'function') {
                return;
            }
            try {
                if (await window.PublicKeyCredential.isConditionalMediationAvailable()) {
                    this.startConditional();
                }
            } catch (e) {
                // Geen voorstel in het e-mailveld: de knop blijft de zekere weg.
            }
        },

        destroy() {
            this.stopConditional();
        },

        remember() {
            try {
                return Boolean(this.$wire?.remember);
            } catch (e) {
                return false;
            }
        },

        stopConditional() {
            clearTimeout(this.renewTimer);
            this.renewTimer = null;
            if (this.controller) {
                this.controller.abort();
                this.controller = null;
            }
        },

        async options() {
            const res = await postJson(this.urls.options);
            return res.ok && res.data?.challenge ? res.data : null;
        },

        async startConditional() {
            this.stopConditional();
            const controller = new AbortController();
            this.controller = controller;
            const options = await this.options();
            if (!options || controller.signal.aborted) {
                return;
            }
            delete options.timeout;
            this.renewTimer = setTimeout(() => {
                if (!this.busy) {
                    this.startConditional();
                }
            }, RENEW_MS);
            try {
                const cred = await navigator.credentials.get({
                    publicKey: preparePublicKey(options),
                    mediation: 'conditional',
                    signal: controller.signal,
                });
                if (controller.signal.aborted || !cred) {
                    return;
                }
                clearTimeout(this.renewTimer);
                this.busy = true;
                const done = await this.finish(cred);
                this.busy = false;
                if (!done) {
                    this.startConditional();
                }
            } catch (e) {
                // Afgebroken of weggeklikt: de knop blijft beschikbaar.
            }
        },

        async useButton() {
            if (this.busy) {
                return;
            }
            this.error = '';
            if (!webauthnSupported()) {
                this.error = this.i18n.unsupported ?? '';
                return;
            }
            this.stopConditional();
            this.busy = true;
            try {
                const options = await this.options();
                if (!options) {
                    this.error = this.i18n.failed ?? '';
                    return;
                }
                const cred = await navigator.credentials.get({ publicKey: preparePublicKey(options) });
                await this.finish(cred);
            } catch (e) {
                this.error = e?.name === 'NotAllowedError' ? (this.i18n.cancelled ?? '') : (this.i18n.failed ?? '');
            } finally {
                this.busy = false;
            }
        },

        async finish(cred) {
            const res = await postJson(this.urls.login, {
                credential: JSON.stringify(credentialToJson(cred, false)),
                remember: this.remember(),
            });
            if (res.ok && res.data?.ok && res.data.redirect) {
                window.location.href = res.data.redirect;
                return true;
            }
            this.error = res.data?.message ?? this.i18n.failed ?? '';
            return false;
        },
    }));

    window.Alpine.data('wpPasskeyRegister', (config = {}) => ({
        urls: config.urls ?? {},
        i18n: config.i18n ?? {},
        busy: false,
        error: '',
        done: false,

        async register() {
            if (this.busy) {
                return;
            }
            this.error = '';
            if (!webauthnSupported() || typeof navigator.credentials.create !== 'function') {
                this.error = this.i18n.unsupported ?? '';
                return;
            }
            this.busy = true;
            try {
                const options = await postJson(this.urls.options);
                if (!options.ok || !options.data?.challenge) {
                    this.error = options.data?.message ?? this.i18n.failed ?? '';
                    return;
                }
                const cred = await navigator.credentials.create({ publicKey: preparePublicKey(options.data) });
                const saved = await postJson(this.urls.register, {
                    credential: JSON.stringify(credentialToJson(cred, true)),
                });
                if (!saved.ok || !saved.data?.ok) {
                    this.error = saved.data?.message ?? this.i18n.failed ?? '';
                    return;
                }
                this.done = true;
                window.Livewire?.dispatch('wp-passkey-registered');
            } catch (e) {
                if (e?.name === 'InvalidStateError') {
                    // Dit toestel heeft al een passkey van deze persoon: onthoud dat weer.
                    const known = this.urls.known ? await postJson(this.urls.known) : null;
                    if (known?.ok && known.data?.ok) {
                        this.done = true;
                        window.Livewire?.dispatch('wp-passkey-registered');
                    } else {
                        this.error = this.i18n.exists ?? this.i18n.failed ?? '';
                    }
                } else {
                    this.error = e?.name === 'NotAllowedError' ? (this.i18n.cancelled ?? '') : (this.i18n.failed ?? '');
                }
            } finally {
                this.busy = false;
            }
        },
    }));
}

document.addEventListener('alpine:init', registerComponents);
if (window.Alpine) {
    registerComponents();
}
