const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { runInNewContext } = require('node:vm');

const source = readFileSync(join(__dirname, '..', 'public', 'js', 'editing.js'), 'utf8');

function editor({ width = 1600, height = 800, decodeError = false, mediaDevices, responses = [] } = {}) {
    const elements = new Map();
    const drawing = [];
    const revoked = [];
    const requests = [];
    const context = {
        fillRect(...args) { drawing.push(['fill', ...args]); },
        drawImage(...args) { drawing.push(['draw', ...args]); },
    };
    const createElement = (tagName) => ({
        tagName,
        children: [],
        handlers: {},
        files: [],
        value: '',
        disabled: false,
        hidden: false,
        style: {},
        dataset: { overlayFraction: '0.45' },
        addEventListener(name, callback) { this.handlers[name] = callback; },
        querySelector(selector) {
            return this.children.find((child) => child.tagName === selector) || null;
        },
        append(...children) {
            children.forEach((child) => {
                child.parentElement = this;
                this.children.push(child);
            });
        },
        prepend(child) { child.parentElement = this; this.children.unshift(child); },
        closest(selector) {
            return this.tagName === selector ? this : this.parentElement.closest(selector);
        },
        remove() {
            this.parentElement.children = this.parentElement.children.filter((child) => child !== this);
        },
        setAttribute(name, value) { this[name] = value; },
        cloneNode() {
            return Object.assign(createElement(this.tagName), { name: this.name, value: this.value });
        },
        getContext() { return context; },
        getBoundingClientRect() { return { width: 400, height: 200 }; },
        setPointerCapture() {},
        toBlob(callback) { callback({ type: 'image/jpeg' }); },
        focus() {},
        async play() { this.handlers.playing(); },
    });
    const csrf = createElement('input');
    csrf.name = 'csrf_token';
    csrf.value = 'token';
    let selectedOverlay = null;
    const get = (id) => {
        if (!elements.has(id)) {
            const element = createElement('div');
            element.hidden = ['photo-preview', 'photo-actions'].includes(id);
            element.parentElement = { querySelector: () => csrf };
            if (id === 'overlay-options') {
                element.querySelector = () => selectedOverlay;
            }
            elements.set(id, element);
        }
        return elements.get(id);
    };
    const windowHandlers = {};
    const navigation = { reloads: 0 };
    runInNewContext(source, {
        document: { getElementById: get, createElement },
        navigator: { mediaDevices },
        window: {
            addEventListener(name, callback) { windowHandlers[name] = callback; },
            location: { reload() { navigation.reloads++; } },
        },
        console: { error() {} },
        URL: {
            createObjectURL() { return 'blob:photo'; },
            revokeObjectURL(url) { revoked.push(url); },
        },
        Image: class {
            naturalWidth = width;
            naturalHeight = height;
            set src(value) {
                if (decodeError) {
                    this.onerror();
                } else {
                    this.onload();
                }
            }
        },
        Uint8Array,
        FormData: class {
            constructor(form) {
                this.entries = new Map((form?.children || [])
                    .filter((child) => child.name)
                    .map((child) => [child.name, child.value]));
            }
            append(name, value) { this.entries.set(name, value); }
            get(name) { return this.entries.get(name); }
        },
        async fetch(url, options) {
            requests.push({ url, body: options.body });
            const response = await responses.shift();
            if (!response) {
                throw new Error('Unexpected request in test.');
            }
            return {
                ok: response.status >= 200 && response.status < 300,
                status: response.status,
                headers: { get: () => 'application/json' },
                async json() { return response.body; },
            };
        },
    });
    const upload = async (bytes, size = bytes.length) => {
        get('photo-upload').files = [{
            size,
            slice() { return { async arrayBuffer() { return Uint8Array.from(bytes).buffer; } }; },
        }];
        await get('photo-upload').handlers.change();
    };
    const selectOverlay = (id = 'test-overlay') => {
        selectedOverlay = {
            value: id,
            closest: () => ({ querySelector: () => ({ src: `/images/overlays/${id}.png` }) }),
        };
        Object.assign(get('overlay-preview'), {
            complete: true, naturalWidth: 40, naturalHeight: 20,
        });
        get('overlay-options').handlers.change();
    };
    const existingPhoto = (id) => {
        const item = createElement('li');
        const form = createElement('form');
        form.action = '/edit/delete';
        const imageId = createElement('input');
        imageId.name = 'image_id';
        imageId.value = String(id);
        form.append(csrf.cloneNode(), imageId, createElement('button'));
        item.append(form);
        get('saved-photos').append(item);
        get('photos-empty').hidden = true;
        return form;
    };
    return { get, upload, selectOverlay, existingPhoto, drawing, revoked, windowHandlers, requests, navigation };
}

test('invalid, oversized and undecodable uploads leave the current photo untouched', async () => {
    const app = editor();
    app.get('photo-preview').hidden = false;
    for (const [bytes, size, message] of [
        [[60, 115, 118, 103], 4, /valid JPEG or PNG/],
        [[255, 216, 255], 2 * 1024 * 1024 + 1, /2 MB/],
        [[], 0, /2 MB/],
    ]) {
        await app.upload(bytes, size);
        assert.match(app.get('camera-status').textContent, message);
        assert.equal(app.get('photo-preview').hidden, false);
        assert.equal(app.get('photo-upload').disabled, false);
        assert.equal(app.drawing.length, 0);
    }
    const broken = editor({ decodeError: true });
    await broken.upload([255, 216, 255]);
    assert.match(broken.get('camera-status').textContent, /could not be decoded/);
    assert.equal(broken.get('photo-preview').hidden, true);
    assert.deepEqual(broken.revoked, ['blob:photo']);
});

test('PNG upload previews without a camera but saving requires a loaded overlay', async () => {
    const app = editor();
    await app.upload([137, 80, 78, 71, 13, 10, 26, 10]);
    assert.equal(app.get('captured-photo').width, 640);
    assert.equal(app.get('captured-photo').height, 320);
    assert.equal(app.get('photo-preview').hidden, false);
    assert.equal(app.get('camera').hidden, true);
    assert.equal(app.get('photo-actions').hidden, false);
    assert.equal(app.get('capture-actions').hidden, true);
    assert.equal(app.get('save-button').disabled, true);
    await app.get('save-button').handlers.click();
    assert.match(app.get('camera-status').textContent, /Select an overlay before saving/);
    assert.equal(app.requests.length, 0);
    app.selectOverlay();
    assert.equal(app.get('save-button').disabled, false);
    assert.equal(app.get('photo-upload').value, '');
    assert.deepEqual(app.drawing[0], ['fill', 0, 0, 640, 320]);
    assert.equal(app.drawing[1][0], 'draw');
    assert.deepEqual(app.revoked, ['blob:photo']);
    assert.equal(app.requests.length, 0);
});

test('successful saving reloads once and prevents duplicate saves before navigation', async () => {
    const app = editor({ responses: [
        { status: 201, body: { id: 7, url: '/uploads/first.png' } },
    ] });
    await app.upload([255, 216, 255]);
    app.selectOverlay();
    await app.get('save-button').handlers.click();
    assert.equal(app.navigation.reloads, 1);
    assert.equal(app.get('save-button').disabled, true);
    await app.get('save-button').handlers.click();
    assert.equal(app.navigation.reloads, 1);
    assert.equal(app.requests.length, 1);
    assert.equal(app.requests[0].body.get('csrf_token'), 'token');
});

test('a failed save keeps the photo for retry and only reloads after success', async () => {
    const app = editor({ responses: [
        { status: 422, body: { error: 'Choose a valid overlay.' } },
        { status: 201, body: { id: 7, url: '/uploads/photo.png' } },
    ] });
    await app.upload([255, 216, 255]);
    app.selectOverlay();
    await app.get('save-button').handlers.click();
    assert.equal(app.navigation.reloads, 0);
    assert.equal(app.get('photo-preview').hidden, false);
    assert.equal(app.get('save-button').disabled, false);
    assert.equal(app.get('camera-status').textContent, 'Choose a valid overlay.');
    await app.get('save-button').handlers.click();
    assert.equal(app.navigation.reloads, 1);
});

test('deletion keeps failed thumbnails and removes successful ones with an empty state', async () => {
    const app = editor({ responses: [
        { status: 403, body: { error: 'Invalid request.' } },
        { status: 200, body: { id: 7 } },
    ] });
    await app.upload([255, 216, 255]);
    app.selectOverlay();
    const list = app.get('saved-photos');
    const form = app.existingPhoto(7);
    const submit = () => list.handlers.submit({ preventDefault() {}, target: form });
    await submit();
    assert.equal(list.children.length, 1);
    assert.equal(app.get('photos-status').textContent, 'Invalid request.');
    assert.equal(form.querySelector('button').disabled, false);
    assert.equal(app.requests[0].url, '/edit/delete');
    assert.equal(app.requests[0].body.get('image_id'), '7');
    assert.equal(app.requests[0].body.get('csrf_token'), 'token');
    await submit();
    assert.equal(list.children.length, 0);
    assert.equal(app.get('photos-empty').hidden, false);
    assert.equal(app.get('photos-status').textContent, 'Photo deleted.');
    assert.equal(app.get('photo-preview').hidden, false);
    assert.equal(app.navigation.reloads, 0);
});

test('upload stops an active camera and a late permission grant cannot replace the photo', { timeout: 1000 }, async () => {
    let stopped = 0;
    const stream = { getTracks: () => [{ stop() { stopped++; } }] };
    const active = editor({
        width: 200, height: 300,
        mediaDevices: { async getUserMedia() { return stream; } },
    });
    await new Promise((resolve) => setImmediate(resolve));
    await active.upload([255, 216, 255]);
    assert.equal(stopped, 1);
    assert.equal(active.get('camera').srcObject, null);
    assert.equal(active.get('captured-photo').width, 200);
    assert.equal(active.get('captured-photo').height, 300);
    assert.equal(active.get('capture-button').disabled, true);

    let grant;
    const pending = editor({
        mediaDevices: { getUserMedia: () => new Promise((resolve) => { grant = resolve; }) },
    });
    await pending.upload([255, 216, 255]);
    await new Promise((resolve) => {
        grant({
            getTracks: () => [{
                stop() {
                    stopped++;
                    resolve();
                },
            }],
        });
    });
    assert.equal(stopped, 2);
    assert.equal(pending.get('camera').srcObject, undefined);
    assert.equal(pending.get('photo-preview').hidden, false);
});

test('capture needs an overlay, stops the camera without saving, and retake restarts it', async () => {
    let starts = 0;
    let stops = 0;
    const app = editor({ mediaDevices: {
        async getUserMedia() {
            starts++;
            return { getTracks: () => [{ stop() { stops++; } }] };
        },
    } });
    const camera = app.get('camera');
    camera.videoWidth = 1280;
    camera.videoHeight = 720;
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(app.get('capture-button').disabled, true);
    app.get('capture-button').handlers.click();
    assert.equal(app.get('photo-preview').hidden, true);

    app.selectOverlay();
    assert.equal(app.get('capture-button').disabled, false);
    app.get('capture-button').handlers.click();
    assert.equal(stops, 1);
    assert.equal(camera.hidden, true);
    assert.equal(app.get('captured-photo').width, 640);
    assert.equal(app.get('captured-photo').height, 360);
    assert.equal(app.get('overlay-preview').hidden, false);
    assert.equal(app.drawing.filter(([operation]) => operation === 'draw').length, 1);
    assert.equal(app.requests.length, 0);

    app.get('retake-button').handlers.click();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(starts, 2);
    assert.equal(camera.hidden, false);
    assert.equal(app.get('photo-preview').hidden, true);
    assert.equal(app.get('capture-button').disabled, false);
    app.windowHandlers.pagehide();
    assert.equal(stops, 2);
    assert.equal(app.get('capture-button').disabled, true);
});

test('permission denial keeps upload available and overlay loading failures prevent saving', async () => {
    const app = editor({ mediaDevices: {
        async getUserMedia() {
            throw Object.assign(new Error('Permission denied'), { name: 'NotAllowedError' });
        },
    } });
    await new Promise((resolve) => setImmediate(resolve));
    assert.match(app.get('camera-status').textContent, /permission was denied.*Upload a photo/);
    assert.equal(app.get('photo-upload').disabled, false);
    assert.equal(app.get('capture-button').disabled, true);
    await app.upload([255, 216, 255]);
    app.selectOverlay('first');
    app.get('overlay-preview').complete = false;
    app.get('overlay-options').handlers.change();
    app.get('overlay-preview').handlers.error();
    assert.equal(app.get('save-button').disabled, true);
    assert.match(app.get('camera-status').textContent, /Could not load the selected overlay/);
    app.selectOverlay('second');
    assert.equal(app.get('save-button').disabled, false);
    assert.equal(app.get('overlay-preview').src, '/images/overlays/second.png');
});

test('drag and keyboard placement stay inside the photo and are locked during saving', async () => {
    let finishSave;
    const response = new Promise((resolve) => { finishSave = resolve; });
    const app = editor({ width: 200, height: 100, responses: [response] });
    await app.upload([255, 216, 255]);
    app.selectOverlay();
    const overlay = app.get('overlay-preview');
    assert.equal(parseFloat(overlay.style.width), 45);
    overlay.handlers.pointerdown({ button: 0, pointerId: 1, clientX: 0, clientY: 0 });
    overlay.handlers.pointermove({ pointerId: 1, clientX: 1000, clientY: 1000 });
    assert.ok(Math.abs(parseFloat(overlay.style.left) - 55) < 1e-10);
    assert.ok(Math.abs(parseFloat(overlay.style.top) - 55) < 1e-10);
    overlay.handlers.keydown({ key: 'ArrowLeft', preventDefault() {} });
    assert.ok(Math.abs(parseFloat(overlay.style.left) - 53) < 1e-10);

    const before = { ...overlay.style };
    const saving = app.get('save-button').handlers.click();
    assert.equal(app.get('overlay-options').disabled, true);
    overlay.handlers.pointermove({ pointerId: 1, clientX: -1000, clientY: -1000 });
    overlay.handlers.keydown({ key: 'ArrowRight', preventDefault() {} });
    assert.deepEqual(overlay.style, before);
    finishSave({ status: 201, body: { id: 9, url: '/uploads/composed.png' } });
    await saving;
    const body = app.requests[0].body;
    assert.equal(body.get('overlay'), 'test-overlay');
    assert.ok(Math.abs(Number(body.get('overlay_x')) - 0.53) < 1e-10);
    assert.ok(Math.abs(Number(body.get('overlay_y')) - 0.55) < 1e-10);
    assert.equal(app.drawing.filter(([operation]) => operation === 'draw').length, 1);
    assert.equal(app.get('overlay-options').disabled, true);
    assert.equal(app.navigation.reloads, 1);
});
