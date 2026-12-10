/**
 * Popups (.wp-modal) versleepbaar aan hun titelbalk (.wp-modal-head).
 *
 * - Alleen op computer (fijne aanwijzer, breed scherm); op gsm en tablet vult een popup het scherm.
 * - Knoppen, links en velden in de titelbalk blijven gewoon klikbaar.
 * - De popup blijft binnen het venster.
 * - Livewire tekent een open popup opnieuw bij elke wijziging en haalt dan de inline stijl weg:
 *   de verschuiving staat per popup in een WeakMap en wordt na zo'n hertekening teruggezet.
 * - Een gesloten popup verdwijnt uit de pagina; de volgende opent weer in het midden.
 */

const DESKTOP = '(pointer: fine) and (min-width: 48rem)';
const INTERACTIVE = 'button, a, input, select, textarea, label, [contenteditable], [data-wp-no-drag]';
const MARGIN = 8;

/** @type {WeakMap<HTMLElement, {x: number, y: number}>} */
const offsets = new WeakMap();

function isDesktop() {
    return window.matchMedia(DESKTOP).matches;
}

/** Het kader van de popup: het directe kind van .wp-modal dat de titelbalk bevat. */
function cardFor(head) {
    const modal = head.closest('.wp-modal');
    if (!modal) {
        return null;
    }

    let card = head;
    while (card.parentElement && card.parentElement !== modal) {
        card = card.parentElement;
    }

    return card.parentElement === modal ? card : null;
}

function apply(card, offset) {
    const value = `${offset.x}px ${offset.y}px`;
    if (card.style.translate !== value) {
        card.style.translate = value;
    }
}

function clamp(value, min, max) {
    return Math.min(Math.max(value, min), Math.max(min, max));
}

document.addEventListener('pointerdown', (event) => {
    if (event.button !== 0 || !isDesktop()) {
        return;
    }

    const head = event.target instanceof Element ? event.target.closest('.wp-modal .wp-modal-head') : null;
    if (!head || event.target.closest(INTERACTIVE)) {
        return;
    }

    const card = cardFor(head);
    if (!card) {
        return;
    }

    const start = offsets.get(card) ?? { x: 0, y: 0 };
    const rect = card.getBoundingClientRect();
    // Grenzen in offset-ruimte: de hele kaart blijft binnen het venster (een te hoge kaart schuift niet verticaal).
    const maxLeft = Math.max(MARGIN, window.innerWidth - MARGIN - rect.width);
    const maxTop = Math.max(MARGIN, window.innerHeight - MARGIN - rect.height);
    const minX = start.x + (Math.min(MARGIN, rect.left) - rect.left);
    const maxX = start.x + (Math.max(maxLeft, rect.left) - rect.left);
    const minY = start.y + (Math.min(MARGIN, rect.top) - rect.top);
    const maxY = start.y + (Math.max(maxTop, rect.top) - rect.top);
    const originX = event.clientX;
    const originY = event.clientY;

    event.preventDefault();
    head.setPointerCapture?.(event.pointerId);
    document.documentElement.classList.add('wp-modal-dragging');

    const move = (moveEvent) => {
        const offset = {
            x: clamp(start.x + moveEvent.clientX - originX, minX, maxX),
            y: clamp(start.y + moveEvent.clientY - originY, minY, maxY),
        };
        offsets.set(card, offset);
        apply(card, offset);
    };

    const stop = () => {
        head.removeEventListener('pointermove', move);
        head.removeEventListener('pointerup', stop);
        head.removeEventListener('pointercancel', stop);
        document.documentElement.classList.remove('wp-modal-dragging');
    };

    head.addEventListener('pointermove', move);
    head.addEventListener('pointerup', stop);
    head.addEventListener('pointercancel', stop);
});

// Livewire-hertekening haalt de inline translate weg: zet de bewaarde verschuiving terug.
new MutationObserver((records) => {
    for (const record of records) {
        const card = record.target;
        const offset = card instanceof HTMLElement ? offsets.get(card) : undefined;
        if (offset) {
            apply(card, offset);
        }
    }
}).observe(document.documentElement, { subtree: true, attributes: true, attributeFilter: ['style'] });
