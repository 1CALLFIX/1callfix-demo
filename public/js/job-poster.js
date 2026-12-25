/*
 * Careers posters (owner 2026-12-25), drawn in the admin's browser because the server cannot join Telugu letters.
 * Admin → Careers page lists what is missing in <script type="application/json" data-job-posters>; each one is drawn on
 * a 1080 × 1350 canvas, uploaded and kept by App\Services\Careers\JobPoster. Text shrinks until everything fits; only
 * when the smallest readable size is still too long does a list lose its last lines (tasks first).
 * Plain script (not Vite): the admin screen loads it itself.
 */
(function () {
    if (window.JobPoster) { return; }
    var W = 1080, H = 1350, PAD = 60;
    var FONT = '"Noto Sans", "Noto Sans Telugu", "Nirmala UI", sans-serif';
    var FONT_CSS = 'https://fonts.bunny.net/css?family=noto-sans:600,800|noto-sans-telugu:600,800';

    function fonts() {
        if (!document.querySelector('link[data-poster-fonts]')) {
            var l = document.createElement('link');
            l.rel = 'stylesheet'; l.href = FONT_CSS; l.setAttribute('data-poster-fonts', '1');
            var ready = new Promise(function (r) { l.onload = r; l.onerror = r; setTimeout(r, 8000); });
            document.head.appendChild(l);
            fonts.ready = ready;
        }
        return fonts.ready.then(function () {
            return Promise.all(['600', '800'].map(function (w) {
                return Promise.all([document.fonts.load(w + ' 40px "Noto Sans"', 'Ab ₹1'), document.fonts.load(w + ' 40px "Noto Sans Telugu"', 'నెల్లూరు')]);
            })).catch(function () { /* the phone's or computer's own Telugu font is used */ });
        });
    }

    function image(src) {
        return new Promise(function (resolve) {
            var i = new Image();
            i.onload = function () { resolve(i); };
            i.onerror = function () { resolve(null); };
            // Same host as this page (www or bare), so the canvas may be saved.
            var u = new URL(src, location.href);
            i.src = u.pathname + u.search;
        });
    }

    function round(c, x, y, w, h, r) {
        c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r);
        c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath();
    }
    function font(c, weight, size) { c.font = weight + ' ' + size + 'px ' + FONT; }
    function wrap(c, text, max) {
        var lines = [], line = '';
        String(text).trim().split(/\s+/).forEach(function (word) {
            var t = line ? line + ' ' + word : word;
            if (line && c.measureText(t).width > max) { lines.push(line); line = word; } else { line = t; }
        });
        lines.push(line);
        return lines;
    }
    /** Biggest size at which the text takes at most maxLines lines. */
    function fit(c, text, max, sizes, maxLines) {
        for (var i = 0; i < sizes.length; i++) {
            font(c, 800, sizes[i]);
            var lines = wrap(c, text, max);
            if ((lines.length <= maxLines && lines.every(function (l) { return c.measureText(l).width <= max; })) || i === sizes.length - 1) {
                return { size: sizes[i], lines: lines.slice(0, maxLines) };
            }
        }
    }
    function tick(c, x, y, size, colour) {
        c.strokeStyle = colour; c.lineWidth = Math.max(4, size * 0.16); c.lineCap = 'round'; c.lineJoin = 'round';
        c.beginPath(); c.moveTo(x + 4, y + size * 0.57); c.lineTo(x + size * 0.32, y + size * 0.83); c.lineTo(x + size * 0.82, y + size * 0.25); c.stroke();
    }
    function pill(c, x, y, text, size, bg, fg) {
        font(c, 800, size);
        var w = c.measureText(text).width + size * 1.5, h = Math.round(size * 1.95);
        c.fillStyle = bg; round(c, x, y, w, h, h / 2); c.fill();
        c.fillStyle = fg; c.fillText(text, x + size * 0.75, y + h * 0.67);
        return x + w;
    }

    /** Rows of rounded labels (what the person gets), wrapped to the width. */
    function chipRows(c, lines, size) {
        font(c, 600, size);
        var rows = [], row = [], x = 0, max = W - 2 * PAD;
        lines.forEach(function (l) {
            var w = Math.min(max, c.measureText(l).width + size * 2.5);
            if (row.length && x + w > max) { rows.push(row); row = []; x = 0; }
            row.push({ text: l, w: w }); x += w + 14;
        });
        if (row.length) { rows.push(row); }
        return rows;
    }
    function lineH(size, te) { return Math.round(size * (te ? 1.42 : 1.34)); }

    function bodyHeight(c, sections, size, te) {
        var h = 0;
        sections.forEach(function (s, i) {
            h += (i ? Math.round(size * 0.55) : 0) + Math.round(size * 1.85);
            if (s.chips) { h += chipRows(c, s.lines, size).length * Math.round(size * 2.1); return; }
            font(c, 600, size);
            s.lines.forEach(function (l) { h += wrap(c, l, W - 2 * PAD - size * 1.45).length * lineH(size, te) + Math.round(size * 0.12); });
        });
        return h;
    }

    function draw(card) {
        return Promise.all([fonts(), image(card.photo), image(card.logo)]).then(function (got) {
            var photo = got[1], logo = got[2], te = card.lang === 'te';
            var cv = document.createElement('canvas'); cv.width = W; cv.height = H;
            var c = cv.getContext('2d');
            c.fillStyle = '#FFFFFF'; c.fillRect(0, 0, W, H);

            // The title sits on the lower part of the photo: one line when it can stay big, else two.
            var title = fit(c, card.title, W - 2 * PAD, [68, 62, 56, 51], 1);
            if (c.measureText(card.title).width > W - 2 * PAD) {
                title = fit(c, card.title, W - 2 * PAD, [54, 50, 46, 42, 38], 2);
                // "Customer Support Executive (Telugu & English)": break before the bracket, not inside it.
                var cut = card.title.lastIndexOf(' (');
                if (title.lines.length === 2 && cut > 0) {
                    var parts = [card.title.slice(0, cut), card.title.slice(cut + 1)];
                    if (parts.every(function (l) { return c.measureText(l).width <= W - 2 * PAD; })) { title.lines = parts; }
                }
            }
            var tlh = Math.round(title.size * (te ? 1.38 : 1.2));
            var titleH = title.lines.length * tlh + 66 + (card.pay ? 74 : 0) + 18;
            var footH = 156, size, clear, sections;

            // Text size: the biggest that fits. The photo gives up some height before any line is dropped, and the
            // list of tasks is shortened before the list of who can apply (the job's page has everything).
            sections = card.sections.map(function (s) { return { title: s.title, colour: s.colour, chips: !! s.chips, key: s.key, lines: s.lines.slice() }; });
            for (;;) {
                size = 0;
                for (var ph = 330; ph >= 270 && !size; ph -= 30) {
                    for (var s = 36; s >= 26; s--) {
                        if (bodyHeight(c, sections, s, te) <= H - footH - ph - titleH - 30) { size = s; clear = ph; break; }
                    }
                }
                if (size) { break; }
                var tasks = sections.filter(function (x) { return x.key === 'duties' && x.lines.length > 2; })[0];
                var drop = tasks || sections.reduce(function (a, b) { return b.lines.length > a.lines.length ? b : a; });
                if (drop.lines.length <= 1) { size = 26; clear = 270; break; }
                drop.lines.pop();
            }

            // Photo covering its box, then the team's colour rising from below behind the title.
            var heroH = clear + titleH;
            c.fillStyle = card.from; c.fillRect(0, 0, W, heroH);
            if (photo) {
                var k = Math.max(W / photo.width, heroH / photo.height), sw = W / k, sh = heroH / k;
                c.drawImage(photo, (photo.width - sw) / 2, (photo.height - sh) * 0.12, sw, sh, 0, 0, W, heroH);
            }
            var g = c.createLinearGradient(0, 0, 0, 140);
            g.addColorStop(0, 'rgba(2,12,40,.5)'); g.addColorStop(1, 'rgba(2,12,40,0)');
            c.fillStyle = g; c.fillRect(0, 0, W, 140);
            g = c.createLinearGradient(0, clear - 70, 0, clear + 20);
            g.addColorStop(0, card.from + '00'); g.addColorStop(1, card.from + 'F0');
            c.fillStyle = g; c.fillRect(0, clear - 70, W, 90);
            c.fillStyle = card.from + 'F0'; c.fillRect(0, clear + 20, W, titleH - 20);
            c.fillStyle = '#FBBF24'; c.fillRect(0, heroH - 8, W, 8);

            // Brand: round logo in the blue pill, "1" and "Fix" light blue, "Call" white.
            c.fillStyle = '#DCEDFF'; round(c, 32, 28, 316, 92, 46); c.fill();
            c.fillStyle = '#0D3FAD'; round(c, 36, 32, 308, 84, 42); c.fill();
            if (logo) { c.drawImage(logo, 42, 37, 74, 74); }
            c.font = 'bold 46px Arial, sans-serif';
            var bx = 130;
            [['1', '#13A4F3'], ['Call', '#FFFFFF'], ['Fix', '#13A4F3']].forEach(function (p) {
                c.fillStyle = p[1]; c.fillText(p[0], bx, 91); bx += c.measureText(p[0]).width;
            });
            font(c, 800, 36);
            var rw = c.measureText(card.hiring).width + 54;
            pill(c, W - 36 - rw, 39, card.hiring, 36, '#FBBF24', '#1F2937');

            // Title, place · type · people, pay.
            var y = clear;
            c.shadowColor = 'rgba(0,0,0,.45)'; c.shadowBlur = 10;
            c.fillStyle = '#FFFFFF'; font(c, 800, title.size);
            title.lines.forEach(function (l) { c.fillText(l, PAD, y + title.size * 0.95); y += tlh; });
            c.shadowBlur = 0;
            var meta = card.meta.concat(card.applyBy ? [card.applyBy] : []).join('   •   ');
            var m = fit(c, meta, W - 2 * PAD, [34, 31, 28, 25, 22], 1);
            font(c, 600, m.size); c.fillStyle = '#FDE68A'; c.fillText(meta, PAD, y + 40);
            y += 66;
            if (card.pay) {
                var p = fit(c, card.pay, W - 2 * PAD - 60, [36, 32, 28, 24], 1);
                pill(c, PAD, y - 2, p.lines[0], p.size, '#34D399', '#022C22');
            }

            // Who can apply, the work, what they get.
            var used = bodyHeight(c, sections, size, te), spare = Math.max(0, H - footH - heroH - 30 - used);
            var gap = Math.min(34, spare / (sections.length + 1));
            y = heroH + 15 + gap;
            sections.forEach(function (sec, i) {
                y += i ? Math.round(size * 0.55) + gap : 0;
                c.fillStyle = sec.colour; round(c, PAD, y + size * 0.2, 12, size * 1.3, 6); c.fill();
                font(c, 800, Math.round(size * 1.14)); c.fillText(sec.title, PAD + 28, y + size * 1.24);
                y += Math.round(size * 1.85);
                if (sec.chips) {
                    chipRows(c, sec.lines, size).forEach(function (row) {
                        var x = PAD;
                        row.forEach(function (chip) {
                            var h = size * 1.86;
                            c.fillStyle = '#D1FAE5'; round(c, x, y, chip.w, h, h / 2); c.fill();
                            tick(c, x + size * 0.6, y + h * 0.27, size * 0.9, sec.colour);
                            font(c, 600, size); c.fillStyle = '#064E3B';
                            c.fillText(chip.text, x + size * 1.75, y + h * 0.67, chip.w - size * 2.3);
                            x += chip.w + 14;
                        });
                        y += Math.round(size * 2.1);
                    });
                    return;
                }
                sec.lines.forEach(function (l) {
                    tick(c, PAD, y + size * 0.05, size, sec.colour);
                    font(c, 600, size); c.fillStyle = '#0F172A';
                    wrap(c, l, W - 2 * PAD - size * 1.45).forEach(function (t) { c.fillText(t, PAD + size * 1.45, y + size * 0.95); y += lineH(size, te); });
                    y += Math.round(size * 0.12);
                });
            });
            cv.dataset.over = String(Math.max(0, Math.round(y - (H - footH))));
            cv.dataset.size = String(size);

            // Foot: apply, phone, link.
            var fy = H - footH;
            c.fillStyle = '#0B2A6F'; c.fillRect(0, fy, W, footH);
            var right = pill(c, PAD, fy + 16, card.apply, 34, '#FBBF24', '#1F2937');
            if (card.phone) {
                var ph2 = fit(c, card.phone, W - PAD - right - 80, [44, 40, 36, 32, 28], 1);
                font(c, 800, ph2.size); c.fillStyle = '#FFFFFF';
                var tx = W - PAD - c.measureText(card.phone).width;
                c.fillText(card.phone, tx, fy + 64);
                c.save(); c.translate(tx - 52, fy + 30); c.scale(1.7, 1.7); c.fillStyle = '#34D399';
                c.fill(new Path2D('M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z'));
                c.restore();
            }
            var link = fit(c, card.link, W - 2 * PAD, [36, 33, 30, 27, 24], 1);
            font(c, 800, link.size); c.fillStyle = '#7DD3FC'; c.fillText(card.link, PAD, fy + 128);

            return cv;
        });
    }

    var busy = false, tried = {};
    /** Draw and send every missing poster on this screen, one after another. */
    function run() {
        var box = document.querySelector('[data-job-posters]');
        if (busy || !box) { return; }
        var todo = JSON.parse(box.textContent || '[]').filter(function (t) { return !tried[t.id + t.lang + t.hash]; });
        if (!todo.length) { return; }
        var root = box.closest('[wire\\:id]'), wire = root && window.Livewire && window.Livewire.find(root.getAttribute('wire:id'));
        if (!wire) { return; }
        busy = true;
        var t = todo[0];
        tried[t.id + t.lang + t.hash] = true;
        draw(t.card).then(function (cv) {
            return new Promise(function (resolve, reject) {
                cv.toBlob(function (blob) {
                    if (!blob) { return reject(new Error('no picture')); }
                    wire.$upload('posterFile', new File([blob], 'poster.jpg', { type: 'image/jpeg' }), function () {
                        Promise.resolve(wire.$call('savePoster', t.id, t.lang, t.hash)).then(resolve, reject);
                    }, reject);
                }, 'image/jpeg', 0.92);
            });
        }).catch(function (e) { console.warn('Job poster not made', t.id, t.lang, e); }).then(function () { busy = false; setTimeout(run, 100); });
    }

    window.JobPoster = { draw: draw, run: run };
    function watch() {
        run();
        if (window.Livewire && window.Livewire.hook && !watch.on) {
            watch.on = true;
            window.Livewire.hook('morphed', function () { setTimeout(run, 100); });
        }
    }
    if (window.Livewire && document.readyState === 'complete') { watch(); } else { document.addEventListener('livewire:initialized', watch); window.addEventListener('load', watch); }
    document.addEventListener('livewire:navigated', watch);
})();
