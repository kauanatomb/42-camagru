const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { runInNewContext } = require('node:vm');

const source = readFileSync(join(__dirname, '..', 'public', 'js', 'editing.js'), 'utf8');

function editor({ width = 1600, height = 800, decodeError = false, mediaDevices } = {}) {
    const elements = new Map();
    const drawing = [];
    const revoked = [];
    const context = {
        fillRect(...args) { drawing.push(['fill', ...args]); },
        drawImage(...args) { drawing.push(['draw', ...args]); },
    };
    const get = (id) => {
        if (!elements.has(id)) {
            const handlers = {};
            elements.set(id, {
                hidden: ['photo-preview', 'photo-actions'].includes(id),
                dataset: { overlayFraction: '0.45' },
                handlers,
                files: [],
                value: '',
                parentElement: { querySelector: () => ({ value: 'token' }) },
                addEventListener(name, callback) { handlers[name] = callback; },
                querySelector() { return null; },
                getContext() { return context; },
                focus() {},
                async play() { this.handlers.playing(); },
            });
        }
        return elements.get(id);
    };
    const windowHandlers = {};
    runInNewContext(source, {
        document: { getElementById: get },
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
    });
    const upload = async (bytes, size = bytes.length) => {
        get('photo-upload').files = [{
            size,
            slice() { return { async arrayBuffer() { return Uint8Array.from(bytes).buffer; } }; },
        }];
        await get('photo-upload').handlers.change();
    };
    return { get, upload, drawing, revoked, windowHandlers };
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
