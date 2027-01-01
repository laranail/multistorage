import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Uploader } from '../../resources/assets/js/uploader.js';
import { Downloader } from '../../resources/assets/js/downloader.js';

const json = (data, status = 200) => new Response(status === 204 ? null : JSON.stringify(data), { status });

function server({ have = [], failures = {} } = {}) {
    const log = [];
    const puts = [];
    const fetch = async (url, init) => {
        const path = url.replace('/api/', '');
        const body = JSON.parse(init.body);
        log.push(path);
        if (path === 'uploads/direct') return json({ upload: 'u', partSize: 4, parts: 3, concurrency: 2 }, 201);
        if (path === 'uploads/direct/parts') return json({ parts: have });
        if (path === 'uploads/direct/sign') return json({ urls: Object.fromEntries(body.parts.map((n) => [n, `s3:${n}`])) });
        if (path === 'uploads/direct/complete') return json({ path: 'uploads/x.txt' });
        return json({}, 204);
    };
    const transport = async ({ url, body }) => {
        const part = Number(url.slice(3));
        puts.push([part, await body.text()]);
        const status = failures[part]?.shift() ?? 200;
        return { status, text: '' };
    };
    const store = new Map();
    const storage = { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, v), removeItem: (k) => store.delete(k) };

    return { log, puts, store, uploader: new Uploader('/api').grant('g').fetcher(fetch).transport(transport).storage(storage).delay(async () => {}) };
}

const file = () => Object.assign(new Blob(['0123456789'], { type: 'text/plain' }), { name: 'x.txt', lastModified: 1 });

test('uploads every part and reports full progress', async () => {
    const s = server();
    let percent = 0;
    const stored = await s.uploader.add(file()).on('progress', (p) => { percent = p.percent; }).start();

    assert.equal(stored.path, 'uploads/x.txt');
    assert.deepEqual(s.puts.sort(), [[1, '0123'], [2, '4567'], [3, '89']]);
    assert.equal(percent, 100);
    assert.equal(s.store.size, 0);
});

test('retries server errors and expired signatures', async () => {
    const s = server({ failures: { 2: [500, 403] } });
    await s.uploader.add(file()).start();

    assert.equal(s.puts.filter(([n]) => n === 2).length, 3);
});

test('gives up after the retry limit and keeps the ticket for resume', async () => {
    const s = server({ failures: { 1: [500, 500, 500] } });
    const upload = s.uploader.retries(2).add(file());

    await assert.rejects(upload.start(), /Part 1 failed/);
    assert.equal(upload.state, 'failed');
    assert.equal(s.store.size, 1);
});

test('resumes, sending only the missing parts', async () => {
    const s = server({ have: [{ number: 1, size: 4 }, { number: 2, size: 1 }] });
    s.store.set('laranail-multistorage:/api::x.txt:10:1', JSON.stringify({ upload: 'u', partSize: 4, parts: 3 }));
    await s.uploader.add(file()).start();

    assert.deepEqual(s.puts.map(([n]) => n).sort(), [2, 3]);
    assert.ok(!s.log.includes('uploads/direct'));
});

test('cancel aborts on the server and cannot be restarted', async () => {
    const s = server();
    const upload = s.uploader.transport(({ signal }) => new Promise((_, reject) => {
        signal.addEventListener('abort', () => reject(Object.assign(new Error('x'), { reason: 'aborted' })));
    })).add(file());
    const running = upload.start();
    await new Promise((resolve) => setTimeout(resolve, 10));
    await upload.cancel();

    await assert.rejects(running);
    assert.equal(s.log.at(-1), 'uploads/direct/abort');
    await assert.rejects(upload.start(), /cancelled/);
});

test('signs parts in batches', async () => {
    const s = server();
    await s.uploader.add(file()).start();

    assert.equal(s.log.filter((p) => p === 'uploads/direct/sign').length, 1);
});

test('refuses on the client before any request', async () => {
    const s = server();

    await assert.rejects(s.uploader.accept(['image/*']).add(file()).start(), /not allowed/);
    assert.equal(s.log.length, 0);
});

const chunked = (text, status, headers, breakAfter = false) => new Response(new ReadableStream({
    pull(controller) {
        if (this.sent) return breakAfter ? controller.error(new TypeError('reset')) : controller.close();
        this.sent = true;
        controller.enqueue(new TextEncoder().encode(text));
    },
}), { status, headers });

test('a download resumes from the last byte', async () => {
    const ranges = [];
    const responses = [
        chunked('01234', 200, { 'content-length': '10', etag: '"a"' }, true),
        chunked('56789', 206, { 'content-range': 'bytes 5-9/10' }),
    ];
    const blob = await new Downloader('/d').delay(async () => {})
        .fetcher(async (url, init) => { ranges.push(init.headers.Range); return responses.shift(); })
        .expectSha256('84d89877f0d4041efb6bf91a16f0248f2fd573e6af05c19f96bedb9f882f7882')
        .blob();

    assert.equal(await blob.text(), '0123456789');
    assert.deepEqual(ranges, [undefined, 'bytes=5-']);
});

test('a download with the wrong checksum or a refusal fails', async () => {
    const answer = async () => chunked('abc', 200, { 'content-length': '3' });

    await assert.rejects(new Downloader('/d').fetcher(answer).expectSha256('0'.repeat(64)).blob(), /checksum/);
    await assert.rejects(new Downloader('/d').fetcher(async () => new Response('', { status: 403 })).blob(), /403/);
});

test('start() stays pending across pause and resume', async () => {
    const s = server();
    const upload = s.uploader.concurrency(1).add(file());
    let paused = false;
    let settled = false;
    upload.on('progress', ({ loaded }) => { if (!paused && loaded >= 4) { paused = true; upload.pause(); } });
    const running = upload.start().finally(() => { settled = true; });
    await new Promise((resolve) => setTimeout(resolve, 20));

    assert.equal(upload.state, 'paused');
    assert.equal(settled, false);

    upload.resume();
    assert.equal((await running).path, 'uploads/x.txt');
    assert.equal(upload.state, 'done');
});

test('the same file added twice is two uploads', async () => {
    const s = server();
    const first = s.uploader.add(file());
    const second = s.uploader.add(file());
    await Promise.all([first.start(), second.start()]);

    assert.equal(s.log.filter((p) => p === 'uploads/direct').length, 2);
    assert.equal(s.store.size, 0);
});

test('asks for at most 100 part urls at once', async () => {
    const asked = [];
    const fetch = async (url, init) => {
        const path = url.replace('/api/', '');
        const body = JSON.parse(init.body);
        if (path === 'uploads/direct') return json({ upload: 'u', partSize: 1, parts: 150, concurrency: 4 }, 201);
        if (path === 'uploads/direct/sign') { asked.push(body.parts.length); return json({ urls: Object.fromEntries(body.parts.map((n) => [n, `s3:${n}`])) }); }
        return json({ path: 'x' });
    };
    const big = Object.assign(new Blob(['x'.repeat(150)]), { name: 'big.txt', lastModified: 1 });

    await new Uploader('/api').grant('g').concurrency(50).fetcher(fetch).transport(async () => ({ status: 200 })).storage(null).add(big).start();

    assert.ok(Math.max(...asked) <= 100, String(Math.max(...asked)));
});

test('waits while a queued upload is verified', async () => {
    let asks = 0;
    let verifying = 0;
    const fetch = async (url) => {
        const path = url.replace('/api/', '');
        if (path === 'uploads/direct') return json({ upload: 'u', partSize: 100, parts: 1, concurrency: 1 }, 201);
        if (path === 'uploads/direct/sign') return json({ urls: { 1: 's3:1' } });
        return ++asks < 3 ? json({ status: 'verifying', retryAfter: 2 }, 202) : json({ path: 'uploads/x.txt' });
    };
    const upload = new Uploader('/api').grant('g').fetcher(fetch).transport(async () => ({ status: 200 })).storage(null).delay(async () => {}).add(file());

    const stored = await upload.on('verifying', () => verifying++).start();

    assert.equal(stored.path, 'uploads/x.txt');
    assert.deepEqual([asks, verifying], [3, 1]);
});

test('sends the missing chunks through the application and resumes', async () => {
    const saved = new Map([['laranail-multistorage:/api::chunked:a.txt:250:0', JSON.stringify({ upload: 'u', chunkSize: 100, chunks: 3, concurrency: 2 })]]);
    const storage = { getItem: (k) => saved.get(k) ?? null, setItem: (k, v) => saved.set(k, v), removeItem: (k) => saved.delete(k) };
    const sent = [];
    const fetch = async (url) => (url.endsWith('status') ? json({ received: [2], done: false }) : json({ path: 'uploads/a.txt' }));
    const transport = async ({ body }) => { sent.push([body.get('number'), body.get('chunk').size]); return { status: 204, text: '' }; };
    const blob = new File(['x'.repeat(250)], 'a.txt', { type: 'text/plain', lastModified: 0 });

    const stored = await new Uploader('/api').grant('g').chunked().fetcher(fetch).transport(transport).storage(storage).add(blob).start();

    assert.equal(stored.path, 'uploads/a.txt');
    assert.deepEqual(sent.sort(), [['1', 100], ['3', 50]]);
    assert.equal(saved.size, 0);
});

test('runs a batch a few at a time and reports what failed', async () => {
    let active = 0;
    let most = 0;
    const transport = async ({ body }) => {
        most = Math.max(most, ++active);
        await new Promise((resolve) => setTimeout(resolve, 5));
        active--;
        return body.get('file').name === 'bad' ? { status: 422, text: '{"reason":"type"}' } : { status: 201, text: `{"path":"${body.get('file').name}"}` };
    };
    const files = ['a', 'b', 'bad', 'c', 'd'].map((name) => new File(['12345'], name));
    const progress = [];
    const batch = new Uploader('/api').grant('g').server().transport(transport).storage(null).addAll(files);

    const { stored, failed } = await batch.on('progress', ({ percent }) => progress.push(percent)).start({ parallel: 2 });

    assert.equal(stored.length, 4);
    assert.deepEqual(failed.map(({ file, error }) => [file.name, error.reason]), [['bad', 'type']]);
    assert.equal(most, 2);
});

test('a retry after a refusal starts a new upload instead of reusing the ticket', async () => {
    let created = 0;
    const fetch = async (url) => {
        if (url.endsWith('uploads/chunked')) return json({ upload: `u${++created}`, chunkSize: 100, chunks: 1, concurrency: 1 }, 201);
        return json({ reason: 'type', message: 'Nope.' }, 422);
    };
    const upload = new Uploader('/api').grant('g').chunked().fetcher(fetch).transport(async () => ({ status: 204, text: '' })).storage(null).add(file());

    await assert.rejects(upload.start(), /Nope/);
    await assert.rejects(upload.start(), /Nope/);

    assert.equal(created, 2);
});
