/**
 * The crop screen (owner 2026-12-29: "a big photo is being captured", vendors must cut it before it is sent).
 *
 * Opens over the page straight after a photo is taken or chosen. The box starts around the whole photo, so one tap on
 * the green button is enough when nothing has to be cut.
 */
const SMALLEST = 0.08; // of the photo's shorter side

function make(tag, cls, text) {
    const el = document.createElement(tag);
    if (cls) el.className = cls;
    if (text) el.textContent = text;
    if (tag === 'button') el.type = 'button';
    return el;
}

/** The photo's size after `turns` quarter turns. */
export function turnedSize(img, turns) {
    return turns % 2 ? [img.naturalHeight, img.naturalWidth] : [img.naturalWidth, img.naturalHeight];
}

/** Draw the photo turned, so that its turned top-left corner is at 0,0 in the context's current units. */
export function drawTurned(ctx, img, turns) {
    const [w, h] = turnedSize(img, turns);
    if (turns === 1) ctx.translate(w, 0);
    if (turns === 2) ctx.translate(w, h);
    if (turns === 3) ctx.translate(0, h);
    ctx.rotate((turns * Math.PI) / 2);
    ctx.drawImage(img, 0, 0);
}

/**
 * @param {HTMLImageElement} img
 * @param {{shape: string, camera: boolean, number: number, total: number}} o shape: "free", "document" or "W:H"
 * @returns {Promise<{action: 'use'|'whole'|'all'|'again'|'cancel', turns: number, box: {x,y,w,h}|null}>} box in turned photo pixels;
 *          null = the whole photo
 */
export function askCrop(img, o) {
    const m = /^(\d+):(\d+)$/.exec(o.shape);
    const ratio = m ? m[1] / m[2] : null;
    let turns = 0;
    let box;
    let W;
    let H;

    const dialog = make('dialog', 'pc-dialog');
    dialog.setAttribute('aria-label', 'Cut the photo');
    const head = make('div', 'pc-head');
    head.append(
        make('div', 'pc-title', o.total > 1 ? `✂️ Cut photo ${o.number} of ${o.total}` : '✂️ Cut the photo'),
        make('div', 'pc-hint', o.shape === 'document' ? 'Drag the green dots to the corners of the document.' : 'Drag the green dots. Keep only what is needed.'),
    );
    const area = make('div', 'pc-area');
    const stage = make('div', 'pc-stage');
    const canvas = make('canvas');
    const shade = make('div', 'pc-shade');
    const hole = make('i');
    shade.append(hole);
    const frame = make('div', 'pc-box');
    for (const c of ['nw', 'ne', 'sw', 'se']) {
        const dot = make('div', 'pc-corner');
        dot.dataset.c = c;
        frame.append(dot);
    }
    stage.append(canvas, shade, frame);
    area.append(stage);
    const bar = make('div', 'pc-bar');
    const use = make('button', 'pc-use', '✓ Use this photo');
    const back = make('button', '', o.camera ? '📷 Take again' : '✕ Cancel');
    const turn = make('button', '', '↻ Turn');
    const whole = make('button', '', o.total > 1 ? 'Keep all whole' : 'Keep whole');
    bar.append(use, back, turn, whole);
    dialog.append(head, area, bar);

    function place() {
        for (const el of [hole, frame]) {
            el.style.left = `${(box.x / W) * 100}%`;
            el.style.top = `${(box.y / H) * 100}%`;
            el.style.width = `${(box.w / W) * 100}%`;
            el.style.height = `${(box.h / H) * 100}%`;
        }
    }

    function fit() {
        const s = Math.min(area.clientWidth / W, area.clientHeight / H);
        const w = Math.max(1, W * s);
        const h = Math.max(1, H * s);
        stage.style.width = `${w}px`;
        stage.style.height = `${h}px`;
        stage.style.left = `${(area.clientWidth - w) / 2}px`;
        stage.style.top = `${(area.clientHeight - h) / 2}px`;
        const sharp = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(w * sharp);
        canvas.height = Math.round(h * sharp);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.scale(canvas.width / W, canvas.height / H);
        drawTurned(ctx, img, turns);
    }

    function start() {
        [W, H] = turnedSize(img, turns);
        const w = ratio ? Math.min(W, H * ratio) : W;
        const h = ratio ? w / ratio : H;
        box = { x: (W - w) / 2, y: (H - h) / 2, w, h };
        fit();
        place();
    }

    const clamp = (v, low, high) => Math.min(Math.max(v, low), high);
    let drag = null;

    frame.addEventListener('pointerdown', (e) => {
        if (drag) return;
        e.preventDefault();
        drag = { id: e.pointerId, corner: e.target.dataset.c || null, x: e.clientX, y: e.clientY, from: { ...box }, scale: W / stage.getBoundingClientRect().width };
        frame.setPointerCapture(e.pointerId);
    });
    frame.addEventListener('pointermove', (e) => {
        if (!drag || e.pointerId !== drag.id) return;
        const dx = (e.clientX - drag.x) * drag.scale;
        const dy = (e.clientY - drag.y) * drag.scale;
        const f = drag.from;
        if (!drag.corner) {
            box.x = clamp(f.x + dx, 0, W - f.w);
            box.y = clamp(f.y + dy, 0, H - f.h);
            place();
            return;
        }
        const left = drag.corner.endsWith('w');
        const top = drag.corner.startsWith('n');
        const roomW = left ? f.x + f.w : W - f.x;
        const roomH = top ? f.y + f.h : H - f.y;
        const least = Math.min(W, H) * SMALLEST;
        let w = clamp(f.w + (left ? -dx : dx), Math.min(least, roomW), roomW);
        let h = clamp(f.h + (top ? -dy : dy), Math.min(least, roomH), roomH);
        if (ratio) {
            w = Math.min(Math.max(w, h * ratio), roomW, roomH * ratio);
            h = w / ratio;
        }
        box = { x: left ? f.x + f.w - w : f.x, y: top ? f.y + f.h - h : f.y, w, h };
        place();
    });
    const drop = (e) => { if (drag && e.pointerId === drag.id) drag = null; };
    frame.addEventListener('pointerup', drop);
    frame.addEventListener('pointercancel', drop);

    return new Promise((resolve) => {
        const finish = (action) => {
            window.removeEventListener('resize', fit);
            dialog.close();
            dialog.remove();
            const full = box.w >= W - 1 && box.h >= H - 1;
            resolve({ action, turns, box: action === 'use' && !full ? box : null });
        };
        use.addEventListener('click', () => finish('use'));
        whole.addEventListener('click', () => finish(o.total > 1 ? 'all' : 'whole'));
        back.addEventListener('click', () => finish(o.camera ? 'again' : 'cancel'));
        turn.addEventListener('click', () => { turns = (turns + 1) % 4; start(); });
        dialog.addEventListener('cancel', (e) => { e.preventDefault(); finish('cancel'); });
        window.addEventListener('resize', fit);
        document.body.append(dialog);
        dialog.showModal();
        start();
        use.focus();
    });
}
