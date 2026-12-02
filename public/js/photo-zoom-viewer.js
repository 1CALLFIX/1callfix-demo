/* The photo viewer and the pointing magnifier. Fetched on demand by photo-zoom.js (see there). No dependencies. */

const MAX = 4;
const DOUBLE = 2.5;
const SETTLE = 350; // ms: the second click of a double-click that opened the photo does nothing
const clamp = (n, lo, hi) => Math.min(hi, Math.max(lo, n));
const src = (n) => (n.tagName === 'IMG' ? n.currentSrc || n.src : n.href);

// Own styles, so it looks the same in every app and in the admin, whichever stylesheet those use.
const css = document.createElement('style');
css.textContent = `
dialog.cfz{position:fixed;inset:0;width:100vw;height:100vh;height:100dvh;max-width:none;max-height:none;margin:0;padding:env(safe-area-inset-top) 0 env(safe-area-inset-bottom);border:0;background:#fff;color:#0f172a;overflow:hidden;font-family:inherit}
dialog.cfz[open]{display:flex;flex-direction:column}
dialog.cfz::backdrop{background:#fff}
.cfz button{font:inherit;cursor:pointer}
.cfz button:focus-visible{outline:3px solid #2563eb;outline-offset:2px}
.cfz-bar{display:flex;flex:none;align-items:center;justify-content:space-between;padding:12px}
.cfz-count{border-radius:99px;background:#eff6ff;color:#1d4ed8;padding:4px 14px;font-size:14px;font-weight:600}
.cfz .cfz-x{height:44px;border:0;border-radius:99px;background:#2563eb;color:#fff;padding:0 20px;font-size:14px;font-weight:700}
.cfz-stage{position:relative;flex:1;min-height:0;overflow:hidden;touch-action:none;user-select:none;-webkit-user-select:none;cursor:zoom-in}
.cfz-big{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;pointer-events:none;max-width:none}
.cfz-hint{position:absolute;left:0;right:0;bottom:12px;width:fit-content;max-width:90%;margin:0 auto;border-radius:99px;background:rgba(15,23,42,.75);color:#fff;padding:6px 16px;font-size:13px;font-weight:600;text-align:center;pointer-events:none}
.cfz .cfz-arrow{position:absolute;top:50%;display:none;width:48px;height:48px;margin-top:-24px;border:1px solid #e2e8f0;border-radius:99px;background:#fff;font-size:26px;line-height:1;box-shadow:0 2px 10px rgba(15,23,42,.15)}
@media(min-width:640px){.cfz .cfz-arrow{display:block}}
.cfz-strip{display:flex;flex:none;gap:8px;overflow-x:auto;padding:12px;touch-action:pan-x}
.cfz-strip::before,.cfz-strip::after{content:'';margin:auto}
.cfz-strip button{flex:none;width:56px;height:56px;padding:0;overflow:hidden;border:2px solid #e2e8f0;border-radius:12px;background:#fff}
.cfz-strip button[aria-current]{border-color:#2563eb}
.cfz-strip img{width:100%;height:100%;object-fit:cover}
.cfz-see{position:fixed;z-index:2147483000;pointer-events:none;background:#fff no-repeat;border:1px solid #e2e8f0;border-radius:16px;box-shadow:0 16px 48px rgba(15,23,42,.3)}
.cfz-loupe{border:4px solid #fff;border-radius:50%;box-shadow:0 0 0 3px #2563eb,0 12px 32px rgba(15,23,42,.35)}
.cfz-lens{position:fixed;left:0;top:0;z-index:2147483000;pointer-events:none;border:1px solid #2563eb;background:rgba(37,99,235,.18)}`;
document.head.append(css);

function el(tag, className, attrs = {}, text = '') {
    const node = document.createElement(tag);
    node.className = className;
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    if (text) node.textContent = text;
    return node;
}

function words() {
    try { return JSON.parse(document.querySelector('meta[name="cf-zoom"]').content) || {}; } catch (e) { return {}; }
}

/* ── Full screen ─────────────────────────────────────────────────────────────────────────────────────────── */

let close = null; // set while the viewer is open

// The phone's Back button closes the photo instead of leaving the page: components/photo-zoom.blade.php listens (inline
// in the <head>, so it runs before Livewire's own history handlers) and calls window.cfZoomClose.
document.addEventListener('livewire:navigating', () => { close?.(); hide(); });

export function open(from) {
    if (close || !from.isConnected) return;
    hide();
    if (from.tagName === 'IMG' && from.complete && !from.naturalWidth) return; // a broken picture has nothing to zoom

    const gallery = from.closest('[data-zoom-gallery]');
    const nodes = gallery ? [...gallery.querySelectorAll('[data-zoom]')] : [from];
    const photos = nodes.map((n) => ({ src: src(n), alt: n.alt || n.textContent.trim() || '' }));
    const w = words();
    const before = document.activeElement;
    const born = performance.now();
    const settling = () => performance.now() - born < SETTLE;
    let at = Math.max(0, nodes.indexOf(from));

    const root = el('dialog', 'cfz', { 'aria-label': photos[at].alt || 'Photo', 'data-photo-zoom': '' });
    const bar = el('div', 'cfz-bar');
    const count = el('span', 'cfz-count', { 'aria-live': 'polite' });
    const x = el('button', 'cfz-x', { type: 'button' }, `${w.close || 'Close'} ✕`);
    const stage = el('div', 'cfz-stage');
    const big = el('img', 'cfz-big', { draggable: 'false', alt: '' });
    const how = (matchMedia('(hover: hover) and (pointer: fine)').matches && w.hint_mouse) || w.hint || '';
    const hint = el('p', 'cfz-hint', {}, how);
    bar.append(count, x);
    stage.append(big);
    if (how) stage.append(hint);
    root.append(bar, stage);

    let strip = null;
    if (photos.length > 1) {
        for (const [step, sign, side, label] of [[-1, '‹', 'left', w.previous], [1, '›', 'right', w.next]]) {
            const b = el('button', 'cfz-arrow', { type: 'button', 'aria-label': label || sign }, sign);
            b.style[side] = '12px';
            b.onclick = () => show(at + step);
            b.onpointerdown = (e) => e.stopPropagation();
            stage.append(b);
        }
        strip = el('div', 'cfz-strip');
        photos.forEach((p, k) => {
            const b = el('button', '', { type: 'button', 'aria-label': `${k + 1} / ${photos.length}` });
            b.append(el('img', '', { loading: 'lazy', alt: '', src: p.src }));
            b.onclick = () => show(k);
            strip.append(b);
        });
        root.append(strip);
    }

    let s = 1, tx = 0, ty = 0; // zoom and position of the photo now shown

    function draw(smooth = false) {
        if (s > 1) { // a zoomed photo can be dragged only as far as its own edges
            const { clientWidth: W, clientHeight: H } = stage;
            const fit = big.naturalWidth ? Math.min(W / big.naturalWidth, H / big.naturalHeight) : 1;
            const mx = Math.max(0, ((big.naturalWidth || W) * fit * s - W) / 2);
            const my = Math.max(0, ((big.naturalHeight || H) * fit * s - H) / 2);
            tx = clamp(tx, -mx, mx);
            ty = clamp(ty, -my, my);
        }
        big.style.transition = smooth && !matchMedia('(prefers-reduced-motion: reduce)').matches ? 'transform .2s' : 'none';
        big.style.transform = `translate(${tx}px, ${ty}px) scale(${s})`;
        stage.style.cursor = s > 1 ? 'grab' : 'zoom-in';
    }

    /** Zoom to `to`, keeping the point under the finger / pointer where it is. */
    function zoom(to, x0, y0, smooth) {
        const r = stage.getBoundingClientRect();
        const cx = x0 - r.left - r.width / 2, cy = y0 - r.top - r.height / 2;
        const next = clamp(to, 1, MAX);
        tx = cx - (cx - tx) * (next / s);
        ty = cy - (cy - ty) * (next / s);
        s = next;
        if (s === 1) { tx = 0; ty = 0; }
        hint.remove();
        draw(smooth);
    }

    function show(k) {
        at = (k + photos.length) % photos.length;
        s = 1; tx = 0; ty = 0;
        big.src = photos[at].src;
        big.alt = photos[at].alt;
        count.textContent = `${at + 1} / ${photos.length}`;
        count.style.visibility = photos.length > 1 ? '' : 'hidden';
        if (strip) {
            [...strip.children].forEach((b, n) => b.toggleAttribute('aria-current', n === at));
            strip.children[at].scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }
        draw();
    }

    /* Fingers and mouse, one code path. */
    const held = new Map();
    let start = null, pinch = null, moved = false, lastTap = null;
    const middle = () => {
        const [a, b] = [...held.values()];
        return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, d: Math.hypot(a.x - b.x, a.y - b.y) || 1 };
    };

    stage.addEventListener('pointerdown', (e) => {
        if (e.button > 0 || held.size > 1) return;
        try { stage.setPointerCapture(e.pointerId); } catch (err) { /* the finger is already up */ }
        held.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (held.size === 1) {
            start = { x: e.clientX, y: e.clientY, tx, ty };
            moved = false;
        } else {
            if (s === 1) { tx = 0; ty = 0; }
            pinch = { ...middle(), s };
            moved = true;
        }
    });

    stage.addEventListener('pointermove', (e) => {
        if (!held.has(e.pointerId)) return;
        held.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pinch && held.size === 2) {
            const m = middle();
            tx += m.x - pinch.x;
            ty += m.y - pinch.y;
            pinch.x = m.x;
            pinch.y = m.y;
            zoom(pinch.s * (m.d / pinch.d), m.x, m.y);
        } else if (start) {
            const dx = e.clientX - start.x, dy = e.clientY - start.y;
            if (Math.hypot(dx, dy) > 8) moved = true;
            if (!moved) return;
            tx = s > 1 ? start.tx + dx : (photos.length > 1 ? dx : 0);
            ty = s > 1 ? start.ty + dy : 0;
            draw();
        }
    });

    const up = (e) => {
        if (!held.delete(e.pointerId)) return;
        if (held.size) { // one finger left after a pinch: it carries on dragging; at normal size it does nothing
            const [p] = held.values();
            start = s > 1 ? { ...p, tx, ty } : null;
            pinch = null;
            return;
        }
        const swipe = start && s === 1 ? e.clientX - start.x : 0;
        pinch = null;
        if (moved) {
            lastTap = null;
            if (s > 1) return;
            if (e.type === 'pointerup' && photos.length > 1 && Math.abs(swipe) > 50) {
                show(at + (swipe < 0 ? 1 : -1));
            } else {
                tx = 0; ty = 0;
                draw(true);
            }
            return;
        }
        if (e.type !== 'pointerup' || settling()) return;
        // A mouse click zooms at once; a finger needs a double tap, so a stray touch does nothing.
        const twice = lastTap && e.timeStamp - lastTap.t < 320 && Math.hypot(e.clientX - lastTap.x, e.clientY - lastTap.y) < 40;
        if (e.pointerType === 'mouse' || twice) {
            zoom(s > 1 ? 1 : DOUBLE, e.clientX, e.clientY, true);
            lastTap = null;
        } else {
            lastTap = { t: e.timeStamp, x: e.clientX, y: e.clientY };
        }
    };
    stage.addEventListener('pointerup', up);
    stage.addEventListener('pointercancel', up);
    stage.addEventListener('wheel', (e) => {
        e.preventDefault();
        zoom(s * Math.exp(-clamp(e.deltaY, -100, 100) * 0.003), e.clientX, e.clientY);
    }, { passive: false });

    /* Every way out (button, Escape, the phone's Back) is one step back in history, taken once. */
    let leaving = false;
    const leave = () => {
        if (leaving || settling()) return;
        leaving = true;
        history.back(); // → popstate closes it
        setTimeout(() => { if (root.isConnected) close?.(); }, 800); // never left stuck on screen
    };
    x.onclick = leave;
    root.addEventListener('cancel', (e) => { e.preventDefault(); leave(); });
    root.addEventListener('close', () => { if (root.isConnected) leave(); }); // the browser may force it shut

    const keys = (e) => {
        if (e.key === 'Escape') { e.preventDefault(); leave(); }
        else if (e.key === 'ArrowLeft' && photos.length > 1) show(at - 1);
        else if (e.key === 'ArrowRight' && photos.length > 1) show(at + 1);
        else return;
        e.stopImmediatePropagation(); // a pop-up underneath must not close with it
    };
    const redraw = () => draw();
    window.addEventListener('keydown', keys, true);
    window.addEventListener('resize', redraw);

    const page = document.documentElement;
    const overflow = page.style.overflow;
    page.style.overflow = 'hidden';

    window.cfZoomClose = close = () => {
        close = null;
        window.cfZoomClose = null;
        window.removeEventListener('keydown', keys, true);
        window.removeEventListener('resize', redraw);
        page.style.overflow = overflow;
        root.remove();
        if (before?.isConnected) before.focus?.({ preventScroll: true });
    };

    big.onload = () => draw();
    document.body.append(root);
    root.showModal();
    history.pushState({ cfZoom: 1 }, '');
    show(at);
    setTimeout(() => hint.remove(), 4000);
}

/* ── Pointing with a mouse ───────────────────────────────────────────────────────────────────────────────── */

let stop = null; // what is being pointed at now
function hide() { stop?.(); stop = null; }

/** Where the picture itself lies on the screen (object-fit leaves bands or cuts edges off). */
function place(n) {
    const r = n.getBoundingClientRect();
    const scales = [r.width / n.naturalWidth, r.height / n.naturalHeight];
    const fit = getComputedStyle(n).objectFit;
    const k = fit === 'contain' ? Math.min(...scales) : fit === 'cover' ? Math.max(...scales) : 0;
    const w = k ? n.naturalWidth * k : r.width, h = k ? n.naturalHeight * k : r.height;
    return { r, w, h, x: r.left + (r.width - w) / 2, y: r.top + (r.height - h) / 2 };
}

export function point(n, first) {
    if (close || n.tagName !== 'IMG' || stop?.photo === n) return;
    hide();
    let last = first, parts = [], move = null;
    const off = new AbortController();
    const wait = setTimeout(begin, 120); // passing over a photo is not pointing at it

    stop = () => { clearTimeout(wait); off.abort(); parts.forEach((p) => p.remove()); };
    stop.photo = n;

    document.addEventListener('pointermove', (e) => {
        if (e.target !== n || !n.isConnected) { hide(); return; }
        last = e;
        move?.(e);
    }, { passive: true, signal: off.signal });
    window.addEventListener('scroll', hide, { passive: true, capture: true, signal: off.signal });
    window.addEventListener('resize', hide, { signal: off.signal });
    window.addEventListener('blur', hide, { signal: off.signal });
    document.addEventListener('pointerdown', hide, { passive: true, capture: true, signal: off.signal });
    document.documentElement.addEventListener('pointerleave', hide, { signal: off.signal });

    function begin() {
        if (close || !n.isConnected || !n.naturalWidth || !n.matches(':hover')) { hide(); return; }
        const p = place(n);
        const room = document.documentElement.clientWidth - p.r.right - 32;
        const see = el('div', 'cfz-see', { 'aria-hidden': 'true', 'data-zoom-see': '' });
        see.style.backgroundImage = `url("${src(n).replace(/["\\\n]/g, encodeURIComponent)}")`;
        parts = [see];
        if (n.dataset.zoom === 'lens' && room >= 300) move = beside(n, p, room, see, parts);
        else if (Math.max(p.r.width, p.r.height) < 220) move = preview(n, p, see);
        else if (n.naturalWidth >= p.w * 1.2) move = loupe(p, see);
        else { parts = []; hide(); return; } // already shown at its full size: nothing more to see
        document.body.append(...parts);
        move(last);
    }
}

/** Product page on a wide screen: a lens on the photo, the big view beside it. */
function beside(n, p, room, see, parts) {
    const W = Math.min(640, room), H = Math.min(p.r.height, innerHeight - 16, 640);
    const z = clamp((1.5 * n.naturalWidth) / p.w, 2, 3.5);
    const lw = Math.min(p.w, W / z), lh = Math.min(p.h, H / z);
    const lens = el('div', 'cfz-lens', { 'aria-hidden': 'true' });
    parts.push(lens);
    Object.assign(lens.style, { width: `${lw}px`, height: `${lh}px` });
    Object.assign(see.style, { left: `${p.r.right + 16}px`, top: `${clamp(p.r.top, 8, Math.max(8, innerHeight - H - 8))}px`, width: `${W}px`, height: `${H}px`, backgroundSize: `${p.w * z}px ${p.h * z}px` });

    return (e) => {
        const on = e.clientX >= p.x && e.clientX <= p.x + p.w && e.clientY >= p.y && e.clientY <= p.y + p.h;
        see.style.visibility = lens.style.visibility = on ? '' : 'hidden';
        const x = clamp(e.clientX - p.x - lw / 2, 0, p.w - lw), y = clamp(e.clientY - p.y - lh / 2, 0, p.h - lh);
        lens.style.transform = `translate(${p.x + x}px, ${p.y + y}px)`;
        see.style.backgroundPosition = `${W > p.w * z ? (W - p.w * z) / 2 : -x * z}px ${H > p.h * z ? (H - p.h * z) / 2 : -y * z}px`;
    };
}

/** A big photo: a round magnifier that follows the pointer. */
function loupe(p, see) {
    const D = clamp(p.r.height * 0.6, 140, 220), z = 2.2, half = D / 2 - 4; // 4 = the white ring
    see.classList.add('cfz-loupe');
    Object.assign(see.style, { left: '0', top: '0', width: `${D}px`, height: `${D}px`, boxSizing: 'border-box', backgroundSize: `${p.w * z}px ${p.h * z}px` });

    return (e) => {
        const x = e.clientX - p.x, y = e.clientY - p.y;
        see.style.visibility = x >= 0 && x <= p.w && y >= 0 && y <= p.h ? '' : 'hidden';
        see.style.transform = `translate(${e.clientX - D / 2}px, ${e.clientY - D / 2}px)`;
        see.style.backgroundPosition = `${half - x * z}px ${half - y * z}px`;
    };
}

/** A small thumbnail: the whole photo beside it. */
function preview(n, p, see) {
    const right = document.documentElement.clientWidth - p.r.right - 24, left = p.r.left - 24;
    const k = Math.min(420 / n.naturalWidth, 420 / n.naturalHeight, (innerHeight - 16) / n.naturalHeight, Math.max(right, left, 120) / n.naturalWidth, 2);
    const W = n.naturalWidth * k, H = n.naturalHeight * k;
    const x = right >= W || right >= left ? p.r.right + 12 : p.r.left - 12 - W;
    const y = clamp(p.r.top + p.r.height / 2 - H / 2, 8, Math.max(8, innerHeight - H - 8));
    Object.assign(see.style, { left: `${x}px`, top: `${y}px`, width: `${W}px`, height: `${H}px`, backgroundSize: 'cover' });

    return () => {};
}
