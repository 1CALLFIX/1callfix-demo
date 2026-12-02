/*
 | Photo zoom, one way in every module (owner 2026-12-01, Flipkart / Amazon pattern), only on photos where a closer look
 | helps. A photo marked data-zoom:
 |   - tap / click: opens full screen (pinch, double-tap or click to zoom, drag, swipe to the next photo);
 |   - mouse pointed at it: a big view beside it, a round magnifier, or a preview for a small thumbnail.
 | Photos inside one [data-zoom-gallery] open together.
 |
 | Light on purpose: this is only the doorbell (plain file, no build). The viewer is fetched the first time somebody
 | points at or touches a photo, and it shows the picture the page already has.
 */
if (!window.cfPhotoZoom) {
    window.cfPhotoZoom = true;

    let viewer = null;
    const file = new URL('./photo-zoom-viewer.js' + new URL(import.meta.url).search, import.meta.url).href;
    const load = () => (viewer ??= import(file).catch((e) => { viewer = null; throw e; }));
    const photo = (e) => (e.target instanceof Element ? e.target.closest('[data-zoom]') : null);
    const src = (n) => (n.tagName === 'IMG' ? n.currentSrc || n.src : n.href);
    // If the viewer cannot be fetched (no signal), the photo still opens on its own.
    const open = (n) => load().then((v) => v.open(n), () => window.open(src(n), '_blank', 'noopener'));

    document.addEventListener('pointerover', (e) => {
        const n = photo(e);
        if (!n || e.pointerType !== 'mouse' || e.buttons) return;
        load().then((v) => v.point(n, e)).catch(() => {});
    }, { passive: true });

    document.addEventListener('touchstart', (e) => { if (photo(e)) load().catch(() => {}); }, { passive: true });

    document.addEventListener('click', (e) => {
        const n = photo(e);
        if (!n || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        if (n.closest('a')) { e.preventDefault(); e.stopPropagation(); }
        open(n);
    }, true);

    document.addEventListener('keydown', (e) => {
        if ((e.key !== 'Enter' && e.key !== ' ') || e.repeat) return;
        const n = e.target instanceof Element && e.target.matches('img[data-zoom]') ? e.target : null;
        if (n) { e.preventDefault(); open(n); }
    });
}
