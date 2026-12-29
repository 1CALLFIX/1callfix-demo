/**
 * Get a phone photo ready BEFORE it is sent.
 *
 * data-shrink (owner 2026-12-28: partners could not upload their documents; their phones take 12 MB photos): a
 * document photo goes from ~12 MB to well under 1.5 MB and stays easy to read, so it uploads in seconds.
 * data-crop (owner 2026-12-29): the crop screen opens first, then the same shrinking. Values: "document", "free", or a
 * fixed shape like "1:1" for pictures the app always shows in that shape.
 *
 * Runs before Livewire sees the file (capture phase). PDFs pass untouched, small JPG / PNG photos that are not cut too;
 * if a photo cannot be opened here the original is sent as it is.
 */
import { askCrop, drawTurned, turnedSize } from './photo-crop';

const MAX_SIDE = 2200;
const MAX_SIDE_SHAPED = 1600; // logos, covers, product photos: shown small, and logos may be 2 MB at most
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

async function render(file, img, cut, maxSide) {
    const changed = cut.turns !== 0 || cut.box !== null;
    const plain = file.type === 'image/jpeg' || file.type === 'image/png';
    if (!changed && plain && file.size <= LEAVE_ALONE) return file;

    const [W, H] = turnedSize(img, cut.turns);
    const box = cut.box || { x: 0, y: 0, w: W, h: H };
    const scale = Math.min(1, maxSide / Math.max(box.w, box.h));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(box.w * scale));
    canvas.height = Math.max(1, Math.round(box.h * scale));
    const ctx = canvas.getContext('2d');
    const paint = (white) => {
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        if (white) {
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
        }
        ctx.scale(scale, scale);
        ctx.translate(-box.x, -box.y);
        drawTurned(ctx, img, cut.turns);
    };
    const save = (type) => new Promise((resolve) => canvas.toBlob(resolve, type, QUALITY));
    const name = file.name.replace(/\.[^.]*$/, '');

    if (changed && file.type === 'image/png') { // a see-through logo stays see-through
        paint(false);
        const png = await save('image/png');
        if (png && png.size <= LEAVE_ALONE) return new File([png], `${name}.png`, { type: 'image/png' });
    }
    paint(true);
    const blob = await save('image/jpeg');
    if (!blob || (!changed && plain && blob.size >= file.size)) return file;
    return new File([blob], `${name}.jpg`, { type: 'image/jpeg' });
}

/** The files to send, or 'again' / 'cancel'. */
async function prepare(input, files) {
    const crop = input.getAttribute('data-crop');
    const maxSide = crop && crop.includes(':') ? MAX_SIDE_SHAPED : MAX_SIDE;
    const photos = files.filter((f) => f.type.startsWith('image/')).length;
    const out = [];
    let ask = crop !== null;
    let number = 0;
    for (const file of files) {
        if (!file.type.startsWith('image/')) { out.push(file); continue; }
        number++;
        let opened = null;
        try {
            opened = await loadImage(file);
            let cut = { turns: 0, box: null };
            if (ask) {
                cut = await askCrop(opened.img, { shape: crop, camera: input.hasAttribute('capture'), number, total: photos });
                if (cut.action === 'again' || cut.action === 'cancel') return cut.action;
                if (cut.action === 'all') ask = false;
            }
            out.push(await render(file, opened.img, cut, maxSide));
        } catch {
            out.push(file); // Send the original; the server says what is wrong with it, if anything.
        } finally {
            opened?.done();
        }
    }
    return out;
}

document.addEventListener('change', async (e) => {
    const input = e.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || ready.has(e)) return;
    const crop = input.hasAttribute('data-crop');
    if (!crop && !input.hasAttribute('data-shrink')) return;

    const files = Array.from(input.files || []);
    if (!files.some((f) => f.type.startsWith('image/'))) return;

    e.stopImmediatePropagation();
    const label = input.closest('label');
    label?.setAttribute('data-preparing', '');
    let result;
    try {
        result = await prepare(input, files);
    } finally {
        label?.removeAttribute('data-preparing');
    }
    if (!Array.isArray(result)) {
        input.value = '';
        if (result === 'again') input.click(); // straight back to the camera
        return;
    }
    if (result.some((f, i) => f !== files[i])) {
        const list = new DataTransfer();
        result.forEach((f) => list.items.add(f));
        input.files = list.files;
    }
    const again = new Event('change', { bubbles: true });
    ready.add(again);
    input.dispatchEvent(again);
}, true);
