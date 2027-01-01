/*
 * laranail/multistorage for Uppy 6: Uppy's interface, this package's uploader. Nothing is imported
 * from Uppy, so use your own build of it.
 *
 *   import { Uploader } from './uploader.js';
 *   import { useMultistorage } from './uppy.js';
 *
 *   const uppy = new Uppy().use(Dashboard, { inline: true, target: '#files' });
 *   useMultistorage(uppy, new Uploader('/laranail/multistorage').grant(token));
 *
 * Direct, chunked, server and queued uploads work as they do without Uppy. The stored file is in
 * `response.body` of `upload-success`. Do not also add another Uppy uploader plugin.
 */

/** @returns a function that detaches the adapter */
export function useMultistorage(uppy, uploader, { parallel = 3 } = {}) {
    const entries = new Map();
    const waiting = [];
    let free = Math.max(1, parallel);

    const take = () => (free > 0 ? (free--, Promise.resolve()) : new Promise((resolve) => waiting.push(resolve)));
    const give = () => { const next = waiting.shift(); if (next) next(); else free++; };
    const release = (entry) => { if (entry.held) { entry.held = false; give(); } };
    const current = (id) => uppy.getFile(id);

    const entry = (file) => {
        let found = entries.get(file.id);
        if (found) return found;

        const name = file.meta?.name ?? file.name;
        const data = new File([file.data], name, { type: file.type, lastModified: file.data.lastModified ?? 0 });
        found = { upload: uploader.add(data), held: false, removed: false, wake: null, running: null };
        entries.set(file.id, found);
        found.upload
            .on('progress', ({ loaded, total }) => {
                const now = current(file.id);
                if (now) uppy.emit('upload-progress', now, { uploadStarted: now.progress.uploadStarted, bytesUploaded: loaded, bytesTotal: total });
            })
            // A paused file gives its place to the next one.
            .on('state', (state) => { if (state === 'paused') release(found); });

        return found;
    };

    const send = async (id) => {
        const file = current(id);
        if (!file) return;
        if (file.isRemote) {
            uppy.emit('upload-error', file, new Error('Files from remote providers cannot be uploaded here.'));
            return;
        }

        const mine = entry(file);

        // Wait for a place, without holding one while paused.
        for (;;) {
            await take();
            if (mine.removed) return give();
            if (!current(id)?.isPaused) break;
            give();
            await new Promise((resolve) => { mine.wake = resolve; });
            if (mine.removed) return;
        }
        mine.held = true;

        try {
            const stored = await mine.upload.start();
            if (current(id)) uppy.emit('upload-success', current(id), { status: 200, body: stored, uploadURL: undefined });
        } catch (error) {
            if (error.reason !== 'aborted' && current(id)) uppy.emit('upload-error', current(id), error);
        } finally {
            release(mine);
        }
    };

    const upload = async (ids) => {
        uppy.emit('upload-start', uppy.getFilesByIds(ids));
        await Promise.all(ids.map((id) => {
            // Uppy can ask again while a paused upload is still running.
            const known = entries.get(id);
            if (known?.running) return known.running;
            const running = send(id).finally(() => { const done = entries.get(id); if (done) done.running = null; });
            const made = entries.get(id);
            if (made) made.running = running;

            return running;
        }));
    };

    const pause = (mine, paused) => {
        if (paused) return mine.upload.pause();
        mine.wake?.();
        if (mine.upload.state === 'paused') mine.upload.resume().catch(() => {}); // send() reports it
    };
    const handlers = {
        'upload-pause': (file, paused) => { const mine = entries.get(file?.id ?? file); if (mine) pause(mine, paused); },
        'pause-all': () => entries.forEach((mine) => pause(mine, true)),
        'resume-all': () => entries.forEach((mine) => pause(mine, false)),
        // Also what cancelAll() ends in.
        'file-removed': (file) => {
            const mine = entries.get(file.id);
            if (!mine) return;
            entries.delete(file.id);
            mine.removed = true;
            mine.wake?.();
            mine.upload.cancel();
        },
    };

    uppy.addUploader(upload);
    for (const [event, handler] of Object.entries(handlers)) uppy.on(event, handler);
    uppy.setState({ capabilities: { ...uppy.getState().capabilities, resumableUploads: uploader.mode !== 'server' } });

    return () => {
        uppy.removeUploader(upload);
        for (const [event, handler] of Object.entries(handlers)) uppy.off(event, handler);
    };
}
