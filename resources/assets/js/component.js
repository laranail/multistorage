/* Wires the Blade component's markup to Uploader. Headless users need only uploader.js. */
import { Uploader } from './uploader.js';

export function mount(root) {
    if (root.dataset.mounted) return;
    root.dataset.mounted = '1';

    const settings = JSON.parse(root.dataset.laranailMultistorage);
    const input = root.querySelector('[data-input]');
    const list = root.querySelector('[data-list]');
    const status = root.querySelector('[data-status]');
    const values = root.querySelector('[data-values]');
    const uploader = new Uploader(settings.endpoint)
        .grant(settings.token).maxSize(settings.maxSize).scope(settings.scope);
    if (settings.mode === 'server') uploader.server();
    if (settings.mode === 'chunked') uploader.chunked();

    let count = 0;
    const pending = new Set();
    const emit = (name, detail) => root.dispatchEvent(new CustomEvent(`laranail-multistorage:${name}`, { detail, bubbles: true }));
    const element = (tag, text) => Object.assign(document.createElement(tag), { textContent: text });

    const add = (file) => {
        if (count >= settings.maxFiles) {
            status.textContent = `You can upload at most ${settings.maxFiles} file(s).`;
            return;
        }
        count++;

        const item = element('li', '');
        const label = element('span', file.name);
        const progress = Object.assign(document.createElement('progress'), { max: 100, value: 0 });
        progress.setAttribute('aria-label', file.name);
        const button = (text, action) => {
            const b = element('button', text);
            b.type = 'button';
            b.addEventListener('click', action);
            return b;
        };
        const upload = uploader.add(file);
        pending.add(upload);
        const run = (promise) => promise.catch((error) => {
            if (error.reason !== 'aborted') status.textContent = `${file.name}: ${error.message}`;
        });
        const toggle = button('Pause', () => (upload.state === 'uploading' ? upload.pause() : run(upload.resume())));
        let value = null;
        const remove = button('Remove', async () => {
            remove.disabled = true;
            await upload.cancel();
            pending.delete(upload);
            value?.remove();
            item.remove();
            count--;
            emit('removed', { file });
        });

        upload
            .on('progress', ({ percent }) => { progress.value = percent; })
            .on('verifying', () => { status.textContent = `Checking ${file.name}…`; })
            .on('state', (state) => {
                toggle.textContent = { paused: 'Resume', failed: 'Retry' }[state] ?? 'Pause';
                toggle.hidden = state === 'done' || state === 'cancelled' || (settings.mode === 'server' && state === 'uploading');
            })
            .on('done', (stored) => {
                pending.delete(upload);
                value = Object.assign(document.createElement('input'), { type: 'hidden', name: settings.name, value: stored.path });
                values.append(value);
                status.textContent = `${file.name} uploaded.`;
                emit('uploaded', { file, stored });
            })
            .on('error', (error) => emit('failed', { file, error }));

        item.append(label, progress, toggle, remove);
        list.append(item);
        run(upload.start());
    };

    root.closest('form')?.addEventListener('submit', (event) => {
        if (pending.size === 0) return;
        event.preventDefault();
        status.textContent = 'Wait for the uploads to finish, or remove them.';
    });

    input.addEventListener('change', () => { [...input.files].forEach(add); input.value = ''; });
    root.addEventListener('dragover', (event) => event.preventDefault());
    root.addEventListener('drop', (event) => {
        event.preventDefault();
        [...event.dataTransfer.files].forEach(add);
    });
}

document.querySelectorAll('[data-laranail-multistorage]').forEach(mount);
