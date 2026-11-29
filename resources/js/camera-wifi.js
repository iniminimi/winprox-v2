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
        if (buffer.includes('PHOTO_END') || buffer.includes('SNAP_FAIL') || buffer.includes('LOOK_FAIL')) {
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
    const body = buffer.slice(begin, end).split('\n').slice(1)
        .filter((line) => /^[A-Za-z0-9+/=]+$/.test(line))
        .join('');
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

function showPhotoElement(img, bytes) {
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

function showPhoto(root, bytes, selector = '[data-wp-camera-preview]') {
    showPhotoElement(root.querySelector(selector), bytes);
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

async function readScan(reader, timeoutMs) {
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
        if (buffer.includes('SCAN_END') || buffer.includes('SCAN_FAIL')) {
            return buffer;
        }
    }

    return buffer;
}

function networksFromLog(buffer) {
    const names = [];
    buffer.split('\n').forEach((line) => {
        const trimmed = line.trim();
        if (!trimmed.startsWith('SSID ')) {
            return;
        }
        const name = trimmed.slice(5).trim();
        if (name !== '' && name.length <= 32 && !names.includes(name)) {
            names.push(name);
        }
    });

    return names;
}

function showNetworks(root, names) {
    const list = root.querySelector('[data-wp-camera-networks]');
    const input = root.querySelector('[data-wp-camera-ssid]');
    if (!list) {
        return;
    }
    list.replaceChildren();
    names.forEach((name) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn--surface btn--sm';
        button.textContent = name;
        button.addEventListener('click', () => {
            if (input) {
                input.value = name;
            }
            const host = root.closest('[wire\\:id]');
            if (host && window.Livewire) {
                window.Livewire.find(host.getAttribute('wire:id'))?.set('wifiSsid', name);
            }
        });
        list.appendChild(button);
    });
}

async function scanNetworks(root) {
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

    setStatus(root, root.dataset.msgScan ?? '');
    const writer = port.writable.getWriter();
    const reader = port.readable.getReader();
    try {
        await new Promise((resolve) => {
            setTimeout(resolve, 1500);
        });
        await writer.write(new TextEncoder().encode('SCAN\n'));
        const buffer = await readScan(reader, 12000);
        const names = buffer.includes('SCAN_END') ? networksFromLog(buffer) : [];
        showNetworks(root, names);
        if (!buffer.includes('SCAN_END')) {
            setStatus(root, root.dataset.msgScanFail ?? '');
            return;
        }
        setStatus(root, names.length === 0 ? (root.dataset.msgScanEmpty ?? '') : '');
    } finally {
        writer.releaseLock();
        reader.releaseLock();
        await port.close();
    }
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-wp-camera-scan]');
    if (!button || button.disabled) {
        return;
    }
    const root = button.closest('[data-wp-camera-wifi]');
    if (!root) {
        return;
    }
    button.disabled = true;
    scanNetworks(root).finally(() => {
        button.disabled = false;
    });
});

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

function setTestStatus(root, message) {
    const status = root.querySelector('[data-wp-camera-test-status]');
    if (!status) {
        return;
    }
    status.textContent = message;
    if (message === '') {
        status.hidden = true;
        return;
    }
    status.hidden = false;
    status.removeAttribute('hidden');
}

function pickEspressif(root, status) {
    if (!navigator.serial) {
        status(root, root.dataset.msgUnsupported ?? '');
        return null;
    }
    status(root, root.dataset.msgChoose ?? '');
    try {
        return navigator.serial.requestPort({ filters: [{ usbVendorId: 0x303a }] });
    } catch {
        return null;
    }
}

async function openEspressif(root, status, requested) {
    if (!requested) {
        return null;
    }
    try {
        const port = await requested;
        await port.open({ baudRate: 115200 });
        return port;
    } catch {
        status(root, root.dataset.msgChoose ?? '');
        return null;
    }
}

async function readLook(reader, timeoutMs) {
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
        if (buffer.includes('LOOK_END') || buffer.includes('LOOK_FAIL')) {
            return buffer;
        }
        if (buffer.length > 500000) {
            return buffer;
        }
    }

    return buffer;
}

function lookSlice(buffer) {
    const begin = buffer.lastIndexOf('LOOK_BEGIN');
    const end = buffer.lastIndexOf('LOOK_END');
    if (begin < 0 || end < begin) {
        return '';
    }

    return buffer.slice(begin, end);
}

function lockTestButtons(root, locked) {
    root.querySelectorAll('[data-wp-camera-arm], [data-wp-camera-look], [data-wp-camera-test-snap]').forEach((button) => {
        button.disabled = locked;
    });
}

function hideBurst(root) {
    root.querySelectorAll('[data-wp-camera-burst-photo]').forEach((img) => {
        img.hidden = true;
    });
}

async function armCamera(root, requested) {
    const port = await openEspressif(root, setTestStatus, requested);
    if (!port) {
        return;
    }

    hideBurst(root);
    const face = root.querySelector('[data-wp-camera-face]');
    if (face) {
        face.hidden = true;
        face.textContent = '';
    }

    const writer = port.writable.getWriter();
    const reader = port.readable.getReader();
    try {
        await new Promise((resolve) => {
            setTimeout(resolve, 1500);
        });
        if (!root.isConnected) {
            return;
        }
        await writer.write(new TextEncoder().encode('ARM\n'));

        const decoder = new TextDecoder();
        let pending = '';
        let photo = '';
        let inPhoto = false;
        let count = 0;
        let sawArm = false;
        const armDeadline = Date.now() + 8000;
        let watchDeadline = 0;

        while (root.isConnected) {
            const now = Date.now();
            if (!sawArm && now > armDeadline) {
                setTestStatus(root, root.dataset.msgArmFail ?? '');
                return;
            }
            if (sawArm && watchDeadline > 0 && now > watchDeadline) {
                return;
            }
            const result = await Promise.race([
                reader.read(),
                new Promise((resolve) => {
                    setTimeout(() => resolve({ timeout: true }), 500);
                }),
            ]);
            if (result.timeout) {
                continue;
            }
            if (result.done) {
                break;
            }
            if (!result.value) {
                continue;
            }
            pending += decoder.decode(result.value, { stream: true });
            let nl = pending.indexOf('\n');
            while (nl >= 0) {
                const line = pending.slice(0, nl).replace(/\r$/, '');
                pending = pending.slice(nl + 1);
                if (!sawArm) {
                    if (line === 'ARM_OK') {
                        sawArm = true;
                        watchDeadline = Date.now() + 300000;
                        setTestStatus(root, root.dataset.msgArmWatching ?? '');
                    }
                } else if (!inPhoto && line === 'FACE') {
                    setTestStatus(root, root.dataset.msgArmFace ?? '');
                } else if (!inPhoto && line.startsWith('PHOTO_BEGIN')) {
                    inPhoto = true;
                    photo = `${line}\n`;
                } else if (inPhoto) {
                    photo += `${line}\n`;
                    if (line === 'PHOTO_END') {
                        const bytes = jpegFromLog(photo);
                        if (bytes) {
                            const img = root.querySelectorAll('[data-wp-camera-burst-photo]')[count];
                            showPhotoElement(img, bytes);
                            count += 1;
                        }
                        inPhoto = false;
                        photo = '';
                        if (count >= 3) {
                            return;
                        }
                    }
                } else if (line === 'BURST_FAIL' && count === 0) {
                    setTestStatus(root, root.dataset.msgSnapFail ?? '');
                    return;
                } else if (line === 'BURST_END') {
                    return;
                }
                nl = pending.indexOf('\n');
            }
        }
        if (!sawArm) {
            setTestStatus(root, root.dataset.msgArmFail ?? '');
        }
    } catch {
        if (root.isConnected) {
            setTestStatus(root, root.dataset.msgArmFail ?? '');
        }
    } finally {
        writer.releaseLock();
        reader.releaseLock();
        await port.close();
    }
}

async function lookOnce(root, requested) {
    const port = await openEspressif(root, setTestStatus, requested);
    if (!port) {
        return;
    }

    setTestStatus(root, root.dataset.msgLooking ?? '');
    const face = root.querySelector('[data-wp-camera-face]');
    if (face) {
        face.hidden = true;
        face.textContent = '';
    }

    const writer = port.writable.getWriter();
    const reader = port.readable.getReader();
    try {
        await new Promise((resolve) => {
            setTimeout(resolve, 1500);
        });
        await writer.write(new TextEncoder().encode('LOOK\n'));
        const buffer = await readLook(reader, 25000);
        if (buffer.includes('LOOK_FAIL')) {
            setTestStatus(root, root.dataset.msgLookFail ?? '');
            return;
        }
        const slice = lookSlice(buffer);
        const seen = slice.match(/LOOK (\d+) ([0-9]+(?:\.[0-9]+)?)/);
        const bytes = jpegFromLog(slice);
        if (!seen || !bytes) {
            setTestStatus(root, root.dataset.msgLookFail ?? '');
            return;
        }
        const count = Number(seen[1]);
        const score = Number(seen[2]);
        const present = count > 0 && score >= 0.5;
        const template = present ? (root.dataset.msgFace ?? '') : (root.dataset.msgNoFace ?? '');
        if (face) {
            face.textContent = template.replace(':score', seen[2]);
            face.hidden = template === '';
        }
        showPhoto(root, bytes, '[data-wp-camera-look-preview]');
        setTestStatus(root, '');
    } finally {
        writer.releaseLock();
        reader.releaseLock();
        await port.close();
    }
}

async function takeTestPhoto(root, requested) {
    const port = await openEspressif(root, setTestStatus, requested);
    if (!port) {
        return;
    }

    setTestStatus(root, root.dataset.msgSnap ?? '');
    const writer = port.writable.getWriter();
    const reader = port.readable.getReader();
    try {
        await new Promise((resolve) => {
            setTimeout(resolve, 1500);
        });
        await writer.write(new TextEncoder().encode('SNAP\n'));
        const bytes = jpegFromLog(await readPhoto(reader, 25000));
        if (!bytes) {
            setTestStatus(root, root.dataset.msgSnapFail ?? '');
            return;
        }
        showPhoto(root, bytes, '[data-wp-camera-photo]');
        setTestStatus(root, '');
    } finally {
        writer.releaseLock();
        reader.releaseLock();
        await port.close();
    }
}

function clickTarget(event) {
    if (event.target instanceof Element) {
        return event.target;
    }
    return event.target?.parentElement ?? null;
}

function startSerialTest(event, selector, run) {
    const button = clickTarget(event)?.closest(selector) ?? null;
    if (!button || button.disabled) {
        return;
    }
    const root = button.closest('[data-wp-camera-test]');
    if (!root) {
        return;
    }
    const requested = pickEspressif(root, setTestStatus);
    if (!requested) {
        return;
    }
    lockTestButtons(root, true);
    run(root, requested).finally(() => {
        if (root.isConnected) {
            lockTestButtons(root, false);
        }
    });
}

document.addEventListener('click', (event) => {
    startSerialTest(event, '[data-wp-camera-arm]', armCamera);
});

document.addEventListener('click', (event) => {
    startSerialTest(event, '[data-wp-camera-look]', lookOnce);
});

document.addEventListener('click', (event) => {
    startSerialTest(event, '[data-wp-camera-test-snap]', takeTestPhoto);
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
