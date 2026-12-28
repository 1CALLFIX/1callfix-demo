/**
 * Make a big phone photo small BEFORE it is sent (owner 2026-12-28: partners could not upload their documents; their
 * phones take 12 MB photos). A document photo goes from ~12 MB to well under 1.5 MB and stays easy to read, so it
 * uploads in seconds on mobile data.
 *
 * Any <input type="file" data-shrink> gets it. Runs before Livewire sees the file (capture phase). PDFs and small
 * JPG / PNG photos pass untouched; if a photo cannot be made smaller the original is sent as it is.
 */
const MAX_SIDE = 2200;
const QUALITY = 0.85;
const LEAVE_ALONE = 1.5 * 1024 * 1024;

const ready = new WeakSet();

function loadImage(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => resolve({ img, done: () => URL.revokeObjectURL(url) });
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('unreadable')); };
        img.src = url;
    });
}

async function shrink(file) {
    const { img, done } = await loadImage(file);
    try {
        const scale = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALITY));
        if (!blob) return file;
        const plain = file.type === 'image/jpeg' || file.type === 'image/png';
        if (plain && blob.size >= file.size) return file;
        return new File([blob], file.name.replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' });
    } finally {
        done();
    }
}

document.addEventListener('change', async (e) => {
    const input = e.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.hasAttribute('data-shrink') || ready.has(e)) return;

    const file = input.files && input.files[0];
    if (!file || input.multiple || !file.type.startsWith('image/')) return;
    const plain = file.type === 'image/jpeg' || file.type === 'image/png';
    if (plain && file.size <= LEAVE_ALONE) return;

    e.stopImmediatePropagation();
    const label = input.closest('label');
    label?.setAttribute('data-preparing', '');
    try {
        const small = await shrink(file);
        if (small !== file) {
            const list = new DataTransfer();
            list.items.add(small);
            input.files = list.files;
        }
    } catch {
        // Send the original; the server says what is wrong with it, if anything.
    } finally {
        label?.removeAttribute('data-preparing');
    }
    const again = new Event('change', { bubbles: true });
    ready.add(again);
    input.dispatchEvent(again);
}, true);
