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
        toBlob(callback) { callback({ type: 'image/jpeg' }); },
        focus() {},
        async play() { this.handlers.playing(); },
    });
    const csrf = createElement('input');
    csrf.name = 'csrf_token';
    csrf.value = 'token';
    const get = (id) => {
        if (!elements.has(id)) {
            const element = createElement('div');
            element.hidden = ['photo-preview', 'photo-actions'].includes(id);
            element.parentElement = { querySelector: () => csrf };
            elements.set(id, element);
        }
        return elements.get(id);
    };
    const windowHandlers = {};
    runInNewContext(source, {
        document: { getElementById: get, createElement },
        navigator: { mediaDevices },
        window: { addEventListener(name, callback) { windowHandlers[name] = callback; } },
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
            const response = responses.shift();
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
    return { get, upload, drawing, revoked, windowHandlers, requests };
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

test('PNG upload uses the shared editor without a camera or overlay and does not save automatically', async () => {
    const app = editor();
    await app.upload([137, 80, 78, 71, 13, 10, 26, 10]);
    assert.equal(app.get('captured-photo').width, 640);
    assert.equal(app.get('captured-photo').height, 320);
    assert.equal(app.get('photo-preview').hidden, false);
    assert.equal(app.get('camera').hidden, true);
    assert.equal(app.get('photo-actions').hidden, false);
    assert.equal(app.get('capture-actions').hidden, true);
    assert.equal(app.get('save-button').disabled, false);
    assert.equal(app.get('photo-upload').value, '');
    assert.deepEqual(app.drawing[0], ['fill', 0, 0, 640, 320]);
    assert.equal(app.drawing[1][0], 'draw');
    assert.deepEqual(app.revoked, ['blob:photo']);
    assert.equal(app.requests.length, 0);
});

test('saving prepends thumbnails without resetting the editor', async () => {
    const app = editor({ responses: [
        { status: 201, body: { id: 7, url: '/uploads/first.png' } },
        { status: 201, body: { id: 8, url: '/uploads/second.png' } },
    ] });
    await app.upload([255, 216, 255]);
    await app.get('save-button').handlers.click();
    await app.get('save-button').handlers.click();
    const items = app.get('saved-photos').children;
    assert.equal(items.length, 2);
    assert.equal(items[0].children[0].href, '/uploads/second.png');
    assert.equal(items[1].children[0].href, '/uploads/first.png');
    assert.equal(items[0].children[0].children[0].alt, 'Saved photo 8');
    assert.equal(app.get('photos-empty').hidden, true);
    assert.equal(app.get('photo-preview').hidden, false);
    assert.equal(app.get('camera-status').textContent, 'Photo saved.');
    assert.equal(app.requests[0].body.get('csrf_token'), 'token');
});

test('deletion keeps failed thumbnails and removes successful ones with an empty state', async () => {
    const app = editor({ responses: [
        { status: 201, body: { id: 7, url: '/uploads/photo.png' } },
        { status: 403, body: { error: 'Invalid request.' } },
        { status: 200, body: { id: 7 } },
    ] });
    await app.upload([255, 216, 255]);
    await app.get('save-button').handlers.click();
    const list = app.get('saved-photos');
    const form = list.children[0].children[1];
    const submit = () => list.handlers.submit({ preventDefault() {}, target: form });
    await submit();
    assert.equal(list.children.length, 1);
    assert.equal(app.get('photos-status').textContent, 'Invalid request.');
    assert.equal(form.querySelector('button').disabled, false);
    assert.equal(app.requests[1].url, '/edit/delete');
    assert.equal(app.requests[1].body.get('image_id'), '7');
    assert.equal(app.requests[1].body.get('csrf_token'), 'token');
    await submit();
    assert.equal(list.children.length, 0);
    assert.equal(app.get('photos-empty').hidden, false);
    assert.equal(app.get('photos-status').textContent, 'Photo deleted.');
    assert.equal(app.get('photo-preview').hidden, false);
});

test('upload stops an active camera and a late permission grant cannot replace the photo', { timeout: 1000 }, async () => {
    let stopped = 0;
    const stream = { getTracks: () => [{ stop() { stopped++; } }] };
    const active = editor({
        width: 200, height: 300,
        mediaDevices: { async getUserMedia() { return stream; } },
    });
    await Promise.resolve();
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
