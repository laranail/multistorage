/*
 * laranail/multistorage downloader. No dependencies, no DOM needed (save() uses one).
 *
 *   await new Downloader(url).onProgress(({ loaded, total }) => {}).expectSha256(hash).save('report.pdf');
 *
 * A dropped connection continues from the last byte, as long as the file has not changed.
 */

export class DownloadError extends Error {
    constructor(message, reason = 'network', status = 0) {
        super(message);
        this.name = 'DownloadError';
        this.reason = reason;
        this.status = status;
    }
}

export class Downloader {
    #o = {
        headers: {}, retries: 5, credentials: 'same-origin', progress: () => {}, sha256: null,
        fetch: (...args) => globalThis.fetch(...args),
        delay: (ms) => new Promise((resolve) => setTimeout(resolve, ms)),
    };

    #controller = new AbortController();

    constructor(url) { this.url = url; }

    #set(key, value) { this.#o[key] = value; return this; }

    headers(headers) { return this.#set('headers', headers); }
    retries(times) { return this.#set('retries', times); }
    credentials(mode) { return this.#set('credentials', mode); }
    onProgress(listener) { return this.#set('progress', listener); }
    expectSha256(hash) { return this.#set('sha256', hash?.toLowerCase() ?? null); }
    fetcher(fetch) { return this.#set('fetch', fetch); }
    delay(delay) { return this.#set('delay', delay); }
    cancel() { this.#controller.abort(); }

    async blob() {
        const chunks = [];
        let type = 'application/octet-stream';
        await this.#read({
            start: (response) => { chunks.length = 0; type = response.headers.get('content-type') ?? type; },
            write: (chunk) => { chunks.push(chunk); },
        });
        const blob = new Blob(chunks, { type });
        await this.#verify(blob);

        return blob;
    }

    /**
     * Stream to a WritableStream (File System Access API), without holding the file in memory.
     * A checksum needs the whole file, so use blob() when you expect one.
     */
    async toWritable(writable) {
        if (this.#o.sha256) throw new DownloadError('Use blob() to verify a checksum.', 'checksum');
        const writer = writable.getWriter();
        let written = 0;

        try {
            await this.#read({
                start: () => {
                    if (written > 0) throw new DownloadError('The file changed during the download.', 'changed');
                },
                write: async (chunk) => { await writer.write(chunk); written += chunk.length; },
            });
            await writer.close();
        } catch (error) {
            await writer.abort(error).catch(() => {});
            throw error;
        }
    }

    async save(filename = '') {
        const url = URL.createObjectURL(await this.blob());
        const link = Object.assign(document.createElement('a'), { href: url, download: filename });
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    async #read(sink) {
        let loaded = 0;
        let total = null;
        let etag = null;

        for (let tried = 0; ; ) {
            try {
                const resume = loaded > 0 && etag ? { Range: `bytes=${loaded}-`, 'If-Range': etag } : {};
                const response = await this.#o.fetch(this.url, {
                    headers: { ...this.#o.headers, ...resume },
                    credentials: this.#o.credentials, signal: this.#controller.signal,
                });

                if (response.status !== 200 && response.status !== 206) {
                    throw new DownloadError(`Download failed (${response.status}).`, 'http', response.status);
                }

                if (response.status === 206) {
                    const range = /^bytes (\d+)-\d+\/(\d+)$/.exec(response.headers.get('content-range') ?? '');
                    if (!range || Number(range[1]) !== loaded) throw new DownloadError('The server sent the wrong range.', 'range');
                    total = Number(range[2]);
                } else {
                    // A full answer: first attempt, or the file changed and starts again.
                    sink.start(response);
                    loaded = 0;
                    // A compressed answer is decoded by fetch, so its length and offsets mean nothing here.
                    const encoded = (response.headers.get('content-encoding') ?? 'identity') !== 'identity';
                    etag = encoded ? null : response.headers.get('etag');
                    total = !encoded && response.headers.has('content-length') ? Number(response.headers.get('content-length')) : null;
                }

                for await (const chunk of response.body) {
                    await sink.write(chunk);
                    loaded += chunk.length;
                    tried = 0;
                    this.#o.progress({ loaded, total });
                }

                if (total !== null && loaded < total) throw new DownloadError('The connection closed early.');
                if (total !== null && loaded > total) throw new DownloadError('More data than announced.', 'size');

                return;
            } catch (error) {
                if (this.#controller.signal.aborted) throw new DownloadError('Stopped.', 'aborted');
                const status = error.status ?? 0;
                const transient = !(error instanceof DownloadError) || error.reason === 'network' || status === 429 || status >= 500;
                if (!transient || ++tried > this.#o.retries) {
                    throw error instanceof DownloadError ? error : new DownloadError(error.message);
                }
                await this.#o.delay(Math.min(30000, 500 * 2 ** tried));
            }
        }
    }

    async #verify(blob) {
        if (!this.#o.sha256) return;
        const digest = await crypto.subtle.digest('SHA-256', await blob.arrayBuffer());
        const hex = [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('');
        if (hex !== this.#o.sha256) throw new DownloadError('The checksum does not match.', 'checksum');
    }
}
