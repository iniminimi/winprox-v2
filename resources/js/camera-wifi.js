function bytesToBase64(text) {
    const bytes = new TextEncoder().encode(text);
    let binary = '';
    bytes.forEach((byte) => {
        binary += String.fromCharCode(byte);
    });

    return btoa(binary);
}

function setStatus(root, message) {
    const status = root.querySelector('[data-wp-camera-wifi-status]');
    if (!status) {
        return;
    }
    status.hidden = message === '';
    status.textContent = message;
}

async function readUntil(reader, needle, timeoutMs) {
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
        if (result.timeout) {
            break;
        }
        if (result.done) {
            break;
        }
        if (!result.value) {
            continue;
        }
        buffer += decoder.decode(result.value, { stream: true });
        if (buffer.includes(needle)) {
            return needle;
        }
        if (buffer.includes('WSET_FAIL')) {
            return 'WSET_FAIL';
        }
        if (buffer.length > 8000) {
            buffer = buffer.slice(-2000);
        }
    }

    return '';
}

async function sendWifi(root) {
    const ssid = root.querySelector('[data-wp-camera-ssid]')?.value.trim() ?? '';
    const password = root.querySelector('[data-wp-camera-pass]')?.value ?? '';
    if (ssid === '' || password.length < 8) {
        setStatus(root, root.dataset.msgNeed ?? '');
        return;
    }
    if (!navigator.serial) {
        setStatus(root, root.dataset.msgUnsupported ?? '');
        return;
    }

    let port;
    try {
        port = await navigator.serial.requestPort({ filters: [{ usbVendorId: 0x303a }] });
        await port.open({ baudRate: 115200 });
    } catch {
        setStatus(root, root.dataset.msgChoose ?? '');
        return;
    }

    const writer = port.writable.getWriter();
    const reader = port.readable.getReader();
    try {
        await new Promise((resolve) => {
            setTimeout(resolve, 1500);
        });
        const line = `WSET ${bytesToBase64(ssid)} ${bytesToBase64(password)}\n`;
        await writer.write(new TextEncoder().encode(line));
        const answer = await readUntil(reader, 'WSET_OK', 8000);
        if (answer !== 'WSET_OK') {
            setStatus(root, answer === 'WSET_FAIL' ? (root.dataset.msgRefused ?? '') : (root.dataset.msgSilent ?? ''));
            return;
        }
    } finally {
        writer.releaseLock();
        reader.releaseLock();
        await port.close();
    }

    const host = root.closest('[wire\\:id]');
    if (host && window.Livewire) {
        await window.Livewire.find(host.getAttribute('wire:id')).call('saveWifi');
    }
    setStatus(root, root.dataset.msgSent ?? '');
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-wp-camera-wifi-send]');
    if (!button || button.disabled) {
        return;
    }
    const root = button.closest('[data-wp-camera-wifi]');
    if (!root) {
        return;
    }
    button.disabled = true;
    sendWifi(root).finally(() => {
        button.disabled = false;
    });
});
