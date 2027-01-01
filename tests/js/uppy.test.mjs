import assert from 'node:assert/strict';
import test from 'node:test';
import { Uploader } from '../../resources/assets/js/uploader.js';
import { useMultistorage } from '../../resources/assets/js/uppy.js';

/* A stand-in for the part of @uppy/core 6 the adapter uses, following its source. */
class FakeUppy {
    files = new Map(); uploaders = new Set(); listeners = {}; seen = [];
    state = { capabilities: { resumableUploads: false } };
    addUploader(fn) { this.uploaders.add(fn); }
    removeUploader(fn) { return this.uploaders.delete(fn); }
    on(event, fn) { (this.listeners[event] ??= new Set()).add(fn); }
    off(event, fn) { this.listeners[event]?.delete(fn); }
    emit(event, ...args) { this.seen.push([event, ...args]); for (const fn of this.listeners[event] ?? []) fn(...args); }
    getState() { return this.state; }
    setState(patch) { Object.assign(this.state, patch); }
    getFile(id) { return this.files.get(id); }
    getFilesByIds(ids) { return ids.map((id) => this.files.get(id)); }
    addFile(id, size = 5, extra = {}) { this.files.set(id, { id, name: `${id}.txt`, type: 'text/plain', data: new Blob(['x'.repeat(size)]), meta: {}, progress: {}, ...extra }); }
    pauseResume(id) { const file = this.files.get(id); file.isPaused = !file.isPaused; this.emit('upload-pause', file, file.isPaused); }
    removeFile(id) { const file = this.files.get(id); this.files.delete(id); this.emit('file-removed', file); }
    upload(ids = [...this.files.keys()]) { return Promise.all([...this.uploaders].map((fn) => fn(ids, 'upload'))); }
    of(event) { return this.seen.filter(([name]) => name === event); }
}

const tick = () => new Promise((resolve) => setTimeout(resolve, 5));

/* A server-mode uploader whose requests are finished by hand. */
function setup(options) {
    const uppy = new FakeUppy();
    const open = [];
    const transport = ({ body, signal, onProgress }) => new Promise((resolve, reject) => {
        const name = body.get('file').name;
        const request = { name, done: (status = 201) => { onProgress(body.get('file').size); resolve({ status, text: status === 201 ? `{"path":"uploads/${name}"}` : '{"reason":"type","message":"Nope."}' }); } };
        signal.addEventListener('abort', () => { open.splice(open.indexOf(request), 1); reject(Object.assign(new Error('Stopped.'), { reason: 'aborted' })); });
        open.push(request);
    });
    const uploader = new Uploader('/api').grant('g').server().transport(transport).storage(null);
    const detach = useMultistorage(uppy, uploader, options);
    const finish = async (name, status) => { const i = open.findIndex((r) => r.name === name); open.splice(i, 1)[0].done(status); await tick(); };

    return { uppy, open, finish, detach, uploader };
}

test('reports progress, success with the stored file, and refusals to Uppy', async () => {
    const { uppy, finish } = setup();
    uppy.addFile('a');
    uppy.addFile('b', 5, { meta: { name: 'renamed.txt' } });
    const running = uppy.upload();
    await tick();
    await finish('a.txt');
    await finish('renamed.txt', 422);
    await running;

    assert.equal(uppy.of('upload-start')[0][1].length, 2);
    assert.deepEqual(uppy.of('upload-success').map(([, file, response]) => [file.id, response.body.path]), [['a', 'uploads/a.txt']]);
    assert.deepEqual(uppy.of('upload-error').map(([, file, error]) => [file.id, error.message]), [['b', 'Nope.']]);
    assert.ok(uppy.of('upload-progress').some(([, , progress]) => progress.bytesUploaded === 5 && progress.bytesTotal === 5));
});

test('a paused file gives up its place, and finishes after resume', async () => {
    const { uppy, open, finish } = setup({ parallel: 1 });
    uppy.addFile('a');
    uppy.addFile('b');
    let ended = false;
    const running = uppy.upload().then(() => { ended = true; });
    await tick();
    assert.deepEqual(open.map((r) => r.name), ['a.txt']);

    uppy.pauseResume('a');
    await tick();
    assert.deepEqual(open.map((r) => r.name), ['b.txt']);
    await finish('b.txt');
    assert.equal(ended, false);

    uppy.pauseResume('a');
    await tick();
    await finish('a.txt');
    await running;
    assert.equal(uppy.of('upload-success').length, 2);
    assert.equal(uppy.of('upload-error').length, 0);
});

test('a file paused while it waits starts only after resume, and a removed file is cancelled', async () => {
    const { uppy, open, finish } = setup({ parallel: 1 });
    uppy.addFile('a');
    uppy.addFile('b');
    uppy.addFile('c');
    const running = uppy.upload();
    await tick();
    uppy.pauseResume('b');
    uppy.removeFile('a');
    await tick();
    assert.deepEqual(open.map((r) => r.name), ['c.txt']);

    await finish('c.txt');
    uppy.pauseResume('b');
    await tick();
    await finish('b.txt');
    await running;

    assert.deepEqual(uppy.of('upload-success').map(([, file]) => file.id), ['c', 'b']);
    assert.equal(uppy.of('upload-error').length, 0);
});

test('retry uploads the failed file again, remote files are refused, and detach removes everything', async () => {
    const { uppy, finish, detach } = setup();
    uppy.addFile('a');
    uppy.addFile('remote', 5, { isRemote: true });
    let running = uppy.upload();
    await tick();
    await finish('a.txt', 422);
    await running;
    running = uppy.upload(['a']);
    await tick();
    await finish('a.txt');
    await running;

    assert.equal(uppy.of('upload-success').length, 1);
    assert.deepEqual(uppy.of('upload-error').map(([, file]) => file.id), ['remote', 'a']);
    assert.equal(uppy.getState().capabilities.resumableUploads, false);

    detach();
    assert.equal(uppy.uploaders.size, 0);
    assert.equal(uppy.listeners['file-removed'].size, 0);
});
