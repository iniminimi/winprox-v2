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
        const component = window.Livewire.find(host.getAttribute('wire:id'));
        await component.set('wifiSsid', ssid);
        await component.set('wifiPassword', password);
        await component.call('saveWifi');
    }
    setStatus(root, root.dataset.msgSent ?? '');
}

async function readPhoto(reader, timeoutMs) {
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
        if (buffer.includes('PHOTO_END') || buffer.includes('SNAP_FAIL')) {
            return buffer;
        }
        if (buffer.length > 500000) {
            return buffer;
        }
    }

    return buffer;
}

function jpegFromLog(buffer) {
    const begin = buffer.indexOf('PHOTO_BEGIN');
    const end = buffer.indexOf('PHOTO_END');
    if (begin < 0 || end < 0) {
        return null;
    }
    const body = buffer.slice(begin, end).split('\n').slice(1).join('');
    if (body.length < 16) {
        return null;
    }
    let binary;
    try {
        binary = atob(body);
    } catch {
        return null;
    }
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i += 1) {
        bytes[i] = binary.charCodeAt(i);
    }
    if (bytes.length < 2 || bytes[0] !== 0xff || bytes[1] !== 0xd8) {
        return null;
    }

    return bytes;
}

function showPhoto(root, bytes) {
    const img = root.querySelector('[data-wp-camera-preview]');
    if (!img) {
        return;
    }
    if (img.dataset.objectUrl) {
        URL.revokeObjectURL(img.dataset.objectUrl);
    }
    const url = URL.createObjectURL(new Blob([bytes], { type: 'image/jpeg' }));
    img.dataset.objectUrl = url;
    img.src = url;
    img.hidden = false;
}

async function takePhoto(root) {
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

    setStatus(root, root.dataset.msgSnap ?? '');
    const writer = port.writable.getWriter();
    const reader = port.readable.getReader();
    try {
        await new Promise((resolve) => {
            setTimeout(resolve, 1500);
        });
        await writer.write(new TextEncoder().encode('SNAP\n'));
        const bytes = jpegFromLog(await readPhoto(reader, 25000));
        if (!bytes) {
            setStatus(root, root.dataset.msgSnapFail ?? '');
            return;
        }
        showPhoto(root, bytes);
        setStatus(root, '');
    } finally {
        writer.releaseLock();
        reader.releaseLock();
        await port.close();
    }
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

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-wp-camera-snap]');
    if (!button || button.disabled) {
        return;
    }
    const root = button.closest('[data-wp-camera-wifi]');
    if (!root) {
        return;
    }
    button.disabled = true;
    takePhoto(root).finally(() => {
        button.disabled = false;
    });
});
