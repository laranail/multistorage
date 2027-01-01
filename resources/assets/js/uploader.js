/*
 * laranail/multistorage uploader. No dependencies, no build step, no DOM needed.
 *
 *   const uploader = new Uploader('/laranail/multistorage').grant(token).concurrency(4);
 *   const upload = uploader.add(file).on('progress', ({ loaded, total }) => {});
 *   const stored = await upload.start();   // upload.pause(), upload.resume(), upload.cancel()
 *
 * direct() (the default) sends parts straight to the bucket and resumes after a reload.
 * chunked() sends small pieces through the application, for any disk, and resumes too.
 * addAll(files) runs a batch, a few files at a time.
 * server() posts the whole file to the application, for disks without multipart.
 */

export class UploadError extends Error {
    constructor(message, reason = 'network', status = 0) {
        super(message);
        this.name = 'UploadError';
        this.reason = reason;
        this.status = status;
    }
}

const RETRYABLE = (status) => status === 0 || status === 408 || status === 425 || status === 429 || status >= 500;

/** PUT or POST with upload progress; fetch cannot report it. */
export function xhrTransport({ method, url, body, headers = {}, signal, onProgress, credentials }) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        const abort = () => xhr.abort();
        const done = (fn, value) => { signal?.removeEventListener('abort', abort); fn(value); };

        xhr.open(method, url);
        xhr.withCredentials = credentials === 'include';
        for (const [name, value] of Object.entries(headers)) xhr.setRequestHeader(name, value);
        xhr.upload.onprogress = (event) => onProgress?.(event.loaded);
        xhr.onload = () => done(resolve, { status: xhr.status, text: xhr.responseText });
        xhr.onerror = () => done(resolve, { status: 0, text: '' });
        xhr.onabort = () => done(reject, new UploadError('Stopped.', 'aborted'));
        if (signal?.aborted) return reject(new UploadError('Stopped.', 'aborted'));
        signal?.addEventListener('abort', abort);
        xhr.send(body);
    });
}

/** Resume tickets held by uploads running now, so the same file added twice gets two uploads. */
const claimed = new Set();

export class Uploader {
    #options = {
        mode: 'direct', token: null, concurrency: null, retries: 5, headers: () => ({}),
        credentials: 'same-origin', maxSize: null, accept: null, transport: xhrTransport,
        fetch: (...args) => globalThis.fetch(...args),
        storage: globalThis.localStorage ?? null,
        delay: (ms) => new Promise((resolve) => setTimeout(resolve, ms)),
        scope: '',
    };

    constructor(base) {
        this.base = String(base).replace(/\/+$/, '');
    }

    #set(key, value) { this.#options[key] = value; return this; }

    get mode() { return this.#options.mode; }
    grant(token) { return this.#set('token', token); }
    direct() { return this.#set('mode', 'direct'); }
    server() { return this.#set('mode', 'server'); }
    chunked() { return this.#set('mode', 'chunked'); }
    concurrency(parts) { return this.#set('concurrency', parts); }
    retries(times) { return this.#set('retries', times); }
    headers(headers) { return this.#set('headers', typeof headers === 'function' ? headers : () => headers); }
    credentials(mode) { return this.#set('credentials', mode); }
    maxSize(bytes) { return this.#set('maxSize', bytes); }
    accept(types) { return this.#set('accept', types); }
    transport(transport) { return this.#set('transport', transport); }
    fetcher(fetch) { return this.#set('fetch', fetch); }
    storage(storage) { return this.#set('storage', storage); }
    delay(delay) { return this.#set('delay', delay); }
    /** Keeps the resume tickets of different upload fields apart. */
    scope(scope) { return this.#set('scope', scope); }

    add(file) { return new Upload(this.base, { ...this.#options }, file); }
    addAll(files) { return new Batch([...files].map((file) => this.add(file))); }
}

/** Several uploads, a few at a time. One failure does not stop the others. */
class Batch {
    #listeners = [];
    #loaded = new Map();
    #gate = null;
    #open = null;
    #cancelled = false;
    #running = null;

    constructor(uploads) {
        this.uploads = uploads;
        const total = uploads.reduce((sum, upload) => sum + upload.file.size, 0);
        for (const upload of uploads) {
            upload.on('progress', ({ loaded }) => {
                this.#loaded.set(upload, loaded);
                const sum = [...this.#loaded.values()].reduce((a, b) => a + b, 0);
                const percent = total ? Math.floor((sum / total) * 100) : 0;
                for (const listener of this.#listeners) listener({ loaded: sum, total, percent });
            });
        }
    }

    on(event, listener) {
        if (event === 'progress') this.#listeners.push(listener);
        else for (const upload of this.uploads) upload.on(event, (detail) => listener(detail, upload));
        return this;
    }

    /** Resolves with { stored, failed: [{ file, error }] } once every upload has ended. */
    start({ parallel = 3 } = {}) {
        return (this.#running ??= this.#drive(parallel).finally(() => { this.#running = null; }));
    }

    async #drive(parallel) {
        const queue = [...this.uploads];
        const stored = [];
        const failed = [];
        const worker = async () => {
            for (let upload = queue.shift(); upload; upload = queue.shift()) {
                await this.#gate;
                if (this.#cancelled) return;
                try { stored.push(await upload.start()); } catch (error) { failed.push({ file: upload.file, error }); }
            }
        };
        await Promise.all(Array.from({ length: Math.max(1, Math.min(parallel, queue.length)) }, worker));

        return { stored, failed };
    }

    pause() {
        this.#gate ??= new Promise((resolve) => { this.#open = resolve; });
        for (const upload of this.uploads) upload.pause();
    }

    resume() {
        this.#open?.();
        this.#gate = this.#open = null;
        for (const upload of this.uploads) if (upload.state === 'paused') upload.resume().catch(() => {});
    }

    async cancel() {
        this.#cancelled = true;
        this.#open?.();
        await Promise.all(this.uploads.map((upload) => upload.cancel()));
    }
}

class Upload {
    #listeners = {};
    #controller = null;
    #running = null;
    #ticket = null;
    #loaded = new Map();
    #stopped = null;
    #paused = null;
    #wake = null;
    #claim = null;

    constructor(base, options, file) {
        this.base = base;
        this.options = options;
        this.file = file;
        this.state = 'ready';
        this.result = null;
    }

    on(event, listener) { (this.#listeners[event] ??= []).push(listener); return this; }

    #emit(event, detail) { for (const listener of this.#listeners[event] ?? []) listener(detail); }

    #state(state) { this.state = state; this.#emit('state', state); }

    /**
     * Resolves with the stored file, also across pause() and resume(); rejects on failure or cancel().
     * Calling it again while running returns the same promise.
     */
    start() {
        if (this.result) return Promise.resolve(this.result);
        if (this.state === 'cancelled') return Promise.reject(new UploadError('This upload was cancelled.', 'aborted'));

        return (this.#running ??= this.#drive().finally(() => { this.#running = null; }));
    }

    pause() {
        if (this.state !== 'uploading') return;
        this.#stopped = 'paused';
        this.#paused = new Promise((resolve) => { this.#wake = resolve; });
        this.#controller?.abort();
        this.#state('paused');
    }

    /** Continues a paused upload, or retries a failed one. Returns the same result as start(). */
    resume() {
        this.#wake?.();

        return this.start();
    }

    async cancel() {
        if (this.state === 'done' || this.state === 'cancelled') return;
        this.#stopped = 'cancelled';
        this.#controller?.abort();
        this.#state('cancelled');
        this.#wake?.();
        await this.#running?.catch(() => {});
        if (this.#ticket) {
            await this.#api(`uploads/${this.#flow}/abort`, { token: this.#ticket.upload }, { signal: undefined }).catch(() => {});
        }
        this.#forget();
        this.#release();
    }

    /** One run per start, and another after each pause. */
    async #drive() {
        for (;;) {
            try {
                return await this.#run();
            } catch (error) {
                if (!this.#paused) throw error;
                await this.#paused;
                this.#paused = this.#wake = null;
                if (this.state === 'cancelled') throw new UploadError('This upload was cancelled.', 'aborted');
            } finally {
                if (this.result) this.#paused = this.#wake = null;
            }
        }
    }

    async #run() {
        this.#check();
        this.#stopped = null;
        this.#reserve();
        this.#controller = new AbortController();
        this.#state('uploading');

        try {
            this.result = await ({ server: () => this.#server(), chunked: () => this.#chunked(), direct: () => this.#direct() })[this.options.mode]();
            this.#forget();
            this.#release();
            this.#state('done');
            this.#emit('done', this.result);

            return this.result;
        } catch (error) {
            if (!this.#stopped) {
                this.#controller.abort();
                // A refusal closes the ticket, so a retry starts over.
                if (['gone', 'expired', 'token', 'size', 'type', 'image', 'extension', 'malware', 'files'].includes(error.reason)) {
                    this.#forget();
                    this.#ticket = null;
                }
                this.#release();
                this.#state('failed');
                this.#emit('error', error);
            }
            throw error;
        }
    }

    /** Early feedback only; the server decides. */
    #check() {
        const { maxSize, accept, token } = this.options;
        const type = this.file.type || 'application/octet-stream';

        if (!token) throw new UploadError('No grant token was given.', 'token');
        if (this.file.size === 0) throw new UploadError('The file is empty.', 'size');
        if (maxSize && this.file.size > maxSize) throw new UploadError('The file is too large.', 'size');
        if (accept && !accept.some((a) => a === type || (a.endsWith('/*') && type.startsWith(a.slice(0, -1))))) {
            throw new UploadError('This file type is not allowed.', 'type');
        }
    }

    async #server() {
        const body = new FormData();
        body.append('token', this.options.token);
        body.append('file', this.file, this.file.name);

        return this.#retry(async () => {
            const response = await this.options.transport({
                method: 'POST', url: `${this.base}/uploads`, body, headers: this.#headers(),
                credentials: this.options.credentials, signal: this.#controller.signal,
                onProgress: (loaded) => this.#progress(1, Math.min(loaded, this.file.size)),
            });
            const data = parse(response.text);
            if (response.status < 200 || response.status >= 300) throw failure(response.status, data);
            this.#progress(1, this.file.size);

            return data;
        }, false);
    }

    async #direct() {
        const done = new Map();
        this.#ticket ??= this.#remembered();

        if (this.#ticket) {
            try {
                const { parts } = await this.#api('uploads/direct/parts', { token: this.#ticket.upload });
                for (const part of parts) done.set(part.number, part.size);
            } catch (error) {
                if (!['gone', 'expired', 'token'].includes(error.reason)) throw error;
                // "gone" can mean it finished and the answer was lost: ask before sending it all again.
                if (error.reason === 'gone') {
                    try {
                        return await this.#finish(this.#ticket.upload);
                    } catch (failed) {
                        if (failed.reason !== 'gone') throw failed;
                    }
                }
                this.#ticket = null;
                this.#forget();
            }
        }

        if (!this.#ticket) {
            this.#ticket = await this.#api('uploads/direct', {
                token: this.options.token, name: this.file.name, size: this.file.size,
                type: this.file.type || 'application/octet-stream',
            });
            this.#remember();
        }

        const { upload, partSize, parts } = this.#ticket;
        const size = (n) => (n < parts ? partSize : this.file.size - (parts - 1) * partSize);
        const queue = [];
        this.#loaded = new Map();

        for (let n = 1; n <= parts; n++) {
            if (done.get(n) === size(n)) this.#loaded.set(n, size(n));
            else queue.push(n);
        }
        this.#progress();

        const workers = this.options.concurrency ?? this.#ticket.concurrency ?? 4;
        const signed = new Map();
        let signing = null;

        // URLs are signed a few at a time: one request per part would run into the rate limit.
        const url = async (n) => {
            while (!signed.has(n)) {
                signing ??= this.#api('uploads/direct/sign', { token: upload, parts: [n, ...queue.slice(0, Math.min(workers * 3, 100) - 1)] })
                    .then(({ urls }) => { for (const [part, value] of Object.entries(urls)) signed.set(Number(part), value); })
                    .finally(() => { signing = null; });
                await signing;
            }

            return signed.get(n);
        };

        const { signal } = this.#controller;
        const worker = async () => {
            for (let n = queue.shift(); n !== undefined; n = queue.shift()) {
                // A transport that ignores the signal must still stop at pause or cancel.
                if (signal.aborted) throw new UploadError('Stopped.', 'aborted');
                await this.#part(url, signed, n, (n - 1) * partSize, size(n));
            }
        };
        await Promise.all(Array.from({ length: Math.min(workers, queue.length) }, worker));
        if (signal.aborted) throw new UploadError('Stopped.', 'aborted');

        return this.#finish(upload);
    }

    get #flow() { return this.options.mode === 'chunked' ? 'chunked' : 'direct'; }

    async #chunked() {
        let done = new Set();
        this.#ticket ??= this.#remembered();

        if (this.#ticket) {
            try {
                const status = await this.#api('uploads/chunked/status', { token: this.#ticket.upload });
                if (status.done) return await this.#finish(this.#ticket.upload);
                done = new Set(status.received);
            } catch (error) {
                if (!['gone', 'expired', 'token'].includes(error.reason)) throw error;
                this.#ticket = null;
                this.#forget();
            }
        }

        if (!this.#ticket) {
            this.#ticket = await this.#api('uploads/chunked', {
                token: this.options.token, name: this.file.name, size: this.file.size,
                type: this.file.type || 'application/octet-stream',
            });
            this.#remember();
        }

        const { upload, chunkSize, chunks } = this.#ticket;
        const size = (n) => (n < chunks ? chunkSize : this.file.size - (chunks - 1) * chunkSize);
        const queue = [];
        this.#loaded = new Map();

        for (let n = 1; n <= chunks; n++) {
            if (done.has(n)) this.#loaded.set(n, size(n));
            else queue.push(n);
        }
        this.#progress();

        const { signal } = this.#controller;
        const worker = async () => {
            for (let n = queue.shift(); n !== undefined; n = queue.shift()) {
                if (signal.aborted) throw new UploadError('Stopped.', 'aborted');
                await this.#chunk(upload, n, (n - 1) * chunkSize, size(n));
            }
        };
        const workers = this.options.concurrency ?? this.#ticket.concurrency ?? 4;
        await Promise.all(Array.from({ length: Math.min(workers, queue.length) }, worker));
        if (signal.aborted) throw new UploadError('Stopped.', 'aborted');

        return this.#finish(upload);
    }

    async #chunk(upload, number, offset, length) {
        await this.#retry(async () => {
            const body = new FormData();
            body.append('token', upload);
            body.append('number', String(number));
            body.append('chunk', this.file.slice(offset, offset + length), 'chunk');
            const response = await this.options.transport({
                method: 'POST', url: `${this.base}/uploads/chunked/chunk`, body, headers: this.#headers(),
                credentials: this.options.credentials, signal: this.#controller.signal,
                onProgress: (loaded) => this.#progress(number, Math.min(loaded, length)),
            });

            if (response.status < 200 || response.status >= 300) {
                this.#progress(number, 0);
                throw failure(response.status, parse(response.text));
            }
            this.#progress(number, length);
        });
    }

    /** A queued profile answers "verifying" until its job has finished. */
    async #finish(upload) {
        for (let asked = 0; ; asked++) {
            const answer = await this.#api(`uploads/${this.#flow}/complete`, { token: upload });
            if (answer.status !== 'verifying') return answer;
            if (asked === 0) this.#emit('verifying');
            // Back off from the server's interval to ten seconds; the token's lifetime ends the wait.
            await this.options.delay(Math.min(10000, (answer.retryAfter ?? 2) * 1000 * (1 + asked / 5)));
            if (this.#controller.signal.aborted) throw new UploadError('Stopped.', 'aborted');
        }
    }

    async #part(url, signed, number, offset, length) {
        await this.#retry(async () => {
            const response = await this.options.transport({
                method: 'PUT', url: await url(number), body: this.file.slice(offset, offset + length),
                signal: this.#controller.signal,
                onProgress: (loaded) => this.#progress(number, loaded),
            });

            if (response.status < 200 || response.status >= 300) {
                this.#progress(number, 0);
                signed.delete(number); // sign again: it may have expired
                // 403 from the bucket is usually an expired signature or a skewed clock.
                throw new UploadError(`Part ${number} failed (${response.status}).`, response.status === 403 ? 'signature' : 'network', response.status);
            }
            this.#progress(number, length);
        });
    }

    async #retry(attempt, repeatable = true) {
        for (let tried = 0; ; tried++) {
            try {
                return await attempt();
            } catch (error) {
                const again = repeatable && (error.reason === 'signature' || (error.reason !== 'aborted' && RETRYABLE(error.status)));
                if (!again || tried >= this.options.retries || this.#controller.signal.aborted) throw error;
                await this.#online();
                await this.options.delay(Math.min(30000, 500 * 2 ** tried) * (0.5 + Math.random() / 2));
                if (this.#controller.signal.aborted) throw new UploadError('Stopped.', 'aborted');
            }
        }
    }

    #online() {
        if (globalThis.navigator?.onLine !== false || !globalThis.addEventListener) return Promise.resolve();

        return new Promise((resolve) => {
            const done = () => resolve();
            globalThis.addEventListener('online', done, { once: true });
            this.#controller.signal.addEventListener('abort', done, { once: true });
        });
    }

    #headers() {
        const csrf = globalThis.document?.querySelector('meta[name="csrf-token"]')?.content;

        return {
            Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
            ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}), ...this.options.headers(),
        };
    }

    async #api(path, body, { signal = this.#controller?.signal } = {}) {
        const call = async () => {
            let response;
            try {
                response = await this.options.fetch(`${this.base}/${path}`, {
                    method: 'POST', signal, credentials: this.options.credentials,
                    headers: { ...this.#headers(), 'Content-Type': 'application/json' },
                    body: JSON.stringify(body),
                });
            } catch (error) {
                throw new UploadError(error.message, error.name === 'AbortError' ? 'aborted' : 'network');
            }
            const data = response.status === 204 ? {} : parse(await response.text());
            if (!response.ok) throw failure(response.status, data);

            return data;
        };

        return signal ? this.#retry(call) : call();
    }

    #progress(part, loaded) {
        if (part !== undefined) this.#loaded.set(part, loaded);
        const total = this.file.size;
        const sum = [...this.#loaded.values()].reduce((a, b) => a + b, 0);
        this.#emit('progress', { loaded: Math.min(sum, total), total, percent: Math.floor((Math.min(sum, total) / total) * 100) });
    }

    get #name() { return `laranail-multistorage:${this.base}:${this.options.scope}${this.options.mode === 'chunked' ? ':chunked' : ''}:${this.file.name}:${this.file.size}:${this.file.lastModified ?? 0}`; }

    get #key() { return this.#claim ?? this.#name; }

    #reserve() {
        if (this.#claim) return;
        let key = this.#name;
        for (let n = 2; claimed.has(key); n++) key = `${this.#name}#${n}`;
        claimed.add(key);
        this.#claim = key;
    }

    #release() { claimed.delete(this.#claim); this.#claim = null; }

    #remember() { try { this.options.storage?.setItem(this.#key, JSON.stringify(this.#ticket)); } catch { /* full or blocked */ } }

    #remembered() { try { return JSON.parse(this.options.storage?.getItem(this.#key) ?? 'null'); } catch { return null; } }

    #forget() { try { this.options.storage?.removeItem(this.#key); } catch { /* blocked */ } }
}

function parse(text) {
    try { return JSON.parse(text); } catch { return {}; }
}

function failure(status, data) {
    return new UploadError(data.message ?? `Request failed (${status}).`, data.reason ?? (status === 419 ? 'csrf' : 'network'), status);
}
