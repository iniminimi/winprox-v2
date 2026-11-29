function setPairStatus(root, message) {
    const status = root.querySelector('[data-wp-camera-pair-status]');
    if (!status) {
        return;
    }
    status.hidden = message === '';
    status.textContent = message;
}

async function readPairAnswer(reader, timeoutMs) {
    const decoder = new TextDecoder();
    let buffer = '';
    const deadline = Date.now() + timeoutMs;
    while (Date.now() < deadline) {
        const remaining = deadline - Date.now();
        const result = await Promise.race([
            reader.read(),
            new Promise((resolve) => {
                setTimeout(() => resolve({ done: false, value: null, timeout: true }), remaining);
            }),
        ]);
        if (result.timeout || result.done) {
            break;
        }
        if (!result.value) {
            continue;
        }
        buffer += decoder.decode(result.value, { stream: true });
        if (buffer.includes('PAIR_OK') || buffer.includes('PAIR_NOWIFI') || buffer.includes('PAIR_FAIL')) {
            return buffer;
        }
        if (buffer.length > 4000) {
            buffer = buffer.slice(-1000);
        }
    }

    return buffer;
}

async function sendPair(root) {
    const code = (root.dataset.code ?? '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
    if (code.length !== 8) {
        setPairStatus(root, root.dataset.msgRefused ?? '');
        return;
    }
    if (!navigator.serial) {
        setPairStatus(root, root.dataset.msgUnsupported ?? '');
        return;
    }

    let port;
    try {
        port = await navigator.serial.requestPort({ filters: [{ usbVendorId: 0x303a }] });
        await port.open({ baudRate: 115200 });
    } catch {
        setPairStatus(root, root.dataset.msgChoose ?? '');
        return;
    }

    const writer = port.writable.getWriter();
    const reader = port.readable.getReader();
    try {
        await new Promise((resolve) => {
            setTimeout(resolve, 1500);
        });
        await writer.write(new TextEncoder().encode(`PAIR ${code}\n`));
        const answer = await readPairAnswer(reader, 15000);
        if (answer.includes('PAIR_OK')) {
            setPairStatus(root, root.dataset.msgSent ?? '');
            return;
        }
        if (answer.includes('PAIR_NOWIFI')) {
            setPairStatus(root, root.dataset.msgNowifi ?? '');
            return;
        }
        setPairStatus(root, answer.includes('PAIR_FAIL') ? (root.dataset.msgRefused ?? '') : (root.dataset.msgSilent ?? ''));
    } finally {
        writer.releaseLock();
        reader.releaseLock();
        await port.close();
    }
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-wp-camera-pair-send]');
    if (!button || button.disabled) {
        return;
    }
    const root = button.closest('[data-wp-camera-pair]');
    if (!root) {
        return;
    }
    button.disabled = true;
    sendPair(root).finally(() => {
        button.disabled = false;
    });
});
