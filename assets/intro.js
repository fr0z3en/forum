(() => {
    'use strict';
    if (window.top !== window.self || window.__onyxLeaving) return;
    let redo = false;
    try { redo = sessionStorage.getItem('onyx-intro-redo') === '1'; sessionStorage.removeItem('onyx-intro-redo'); } catch (error) {}
    const kind = (performance.getEntriesByType('navigation')[0] || {}).type;
    let inside = false;
    try { inside = !!document.referrer && new URL(document.referrer).origin === location.origin; } catch (error) { inside = false; }
    if (!(redo || kind === 'reload' || (kind === 'navigate' && !inside))) return;

    const html = document.documentElement, script = document.currentScript;
    const BG = '#0a090e', VIOLET = '139,82,246';
    const CE = 1100, LAUNCH = 1900, AIM = 460, DRAG = 420, LEAVE = 420, FADE = 380, FRAME_WAIT = 380, N = 60, FLY = 640;
    const clamp01 = v => Math.min(1, Math.max(0, v)), mix = (a, b, v) => a + (b - a) * v;
    const easeOut = v => 1 - (1 - v) ** 3, easeIO = v => v < .5 ? 4 * v * v * v : 1 - (-2 * v + 2) ** 3 / 2;
    const dpr = Math.min(window.devicePixelRatio || 1, 2), W = window.innerWidth, H = window.innerHeight, cx = W / 2, cy = H / 2;
    let cover, top, cg, g, over = false, raf = 0;

    function layer(z) {
        const c = document.createElement('canvas');
        c.className = 'intro-canvas'; c.width = Math.round(W * dpr); c.height = Math.round(H * dpr);
        c.style.cssText = 'position:fixed;left:0;top:0;width:100%;height:100%;pointer-events:none;z-index:' + z;
        html.appendChild(c);
        const ctx = c.getContext('2d'); ctx.scale(dpr, dpr);
        return [c, ctx];
    }
    function finish() {
        if (over) return;
        over = true; cancelAnimationFrame(raf);
        if (cover) cover.remove();
        if (top) top.remove();
        html.style.overflow = '';
    }
    try {
        [cover, cg] = layer(2147483000); [top, g] = layer(2147483001);
        cover.style.pointerEvents = 'auto';
        cg.fillStyle = BG; cg.fillRect(0, 0, W, H);
        html.style.overflow = 'hidden';
        cover.addEventListener('pointerdown', finish);
        window.addEventListener('resize', finish, { once: true });
        setTimeout(finish, 20000);
        run();
    } catch (error) { finish(); }

    function run() {
        const logo = new Image();
        logo.src = new URL('logo.svg', script ? script.src : location.href).href;
        const starW = Math.max(52, Math.min(76, Math.min(W, H) * .085));
        const fromFar = Math.hypot(W, H) * .62, orbitR = Math.max(Math.min(W, H) * .09, starW * 1.4);
        let seed = 7;
        const rnd = () => { seed = (seed * 16807) % 2147483647; return seed / 2147483647; };
        const cursors = Array.from({ length: N }, (_, i) => {
            const a = rnd() * Math.PI * 2;
            return { from: { x: cx + Math.cos(a) * fromFar, y: cy + Math.sin(a) * fromFar }, angle: i / N * Math.PI * 2, ring: .85 + rnd() * .4, lag: rnd() * 260, delay: 40 + rnd() * 120,
                hx: .15 + rnd() * .7, hy: .2 + rnd() * .6, turn: (rnd() - .5) * .6, lead: false, start: Infinity, target: null, size: .8 + rnd() * .25 };
        });
        const radiusAt = F => F < CE ? mix(fromFar, orbitR, easeOut(F / CE)) : orbitR * (1 - .15 * Math.sin(clamp01((F - CE) / (LAUNCH - CE)) * Math.PI));
        const orbit = (c, t) => {
            const F = Math.max(0, t - c.lag * (t < CE ? 1 : 0));
            const ang = c.angle + F / 1000 * 2.4 + easeIO(clamp01((F - CE) / (LAUNCH - CE))) * 3.2, rad = radiusAt(F) * c.ring;
            const M = { x: cx - 5 * c.size + Math.cos(ang) * rad, y: cy - 9 * c.size + Math.sin(ang) * rad };
            if (t < CE + c.lag) { const R = easeOut(clamp01(F / CE)), q = R * .3 + .7 * R * R; return { x: mix(c.from.x, M.x, q), y: mix(c.from.y, M.y, q) }; }
            return M;
        };
        const where = (c, t) => {
            const M = orbit(c, t);
            if (t < c.start || !c.target) return M;
            const u = t - c.start;
            if (u < AIM) {
                const R = easeIO(u / AIM), bend = Math.sin(R * Math.PI) * 60, dx = c.target.x - M.x, dy = c.target.y - M.y, len = Math.hypot(dx, dy) || 1;
                return { x: mix(M.x, c.target.x, R) - dy / len * bend, y: mix(M.y, c.target.y, R) + dx / len * bend };
            }
            if (u < AIM + DRAG) { const R = easeIO((u - AIM) / DRAG); return { x: mix(c.target.x, c.dragEnd.x, R), y: mix(c.target.y, c.dragEnd.y, R) }; }
            const A = easeIO(clamp01((u - AIM - DRAG) / LEAVE));
            return { x: c.dragEnd.x + c.out.x * A, y: c.dragEnd.y + c.out.y * A };
        };
        const arrow = (x, y, k) => {
            g.beginPath(); g.moveTo(x, y); g.lineTo(x, y + 17 * k); g.lineTo(x + 4.2 * k, y + 13.2 * k); g.lineTo(x + 7 * k, y + 19.4 * k);
            g.lineTo(x + 9.6 * k, y + 18.2 * k); g.lineTo(x + 6.9 * k, y + 12.2 * k); g.lineTo(x + 12.2 * k, y + 12.2 * k); g.closePath();
        };
        const path = (ctx, x, y, w, h, r) => { ctx.beginPath(); if (r > 0 && ctx.roundRect) ctx.roundRect(x, y, w, h, Math.min(r, w / 2, h / 2)); else ctx.rect(x, y, w, h); };

        function blocks() {
            const out = [], SKIP = new Set(['SCRIPT', 'STYLE', 'CANVAS', 'LINK', 'META', 'NOSCRIPT']), FRAME = new Set(['HEADER', 'FOOTER']);
            const TAGS = new Set(['H1', 'H2', 'H3', 'H4', 'P', 'BUTTON', 'INPUT', 'TEXTAREA', 'SELECT', 'IMG', 'svg', 'LABEL', 'LI', 'PRE', 'TABLE']);
            const solid = c => c && c !== 'transparent' && !/rgba\(.*,\s*0\)$/.test(c);
            const add = (el, r, cs, frame) => out.push({ frame, x: r.left, y: r.top, w: r.width, h: r.height, radius: parseFloat(cs.borderTopLeftRadius) || 0, fx: 0, fy: 0 });
            const walk = parent => {
                for (const el of parent.children) {
                    if (out.length >= 80) return;
                    if (SKIP.has(el.tagName) || el.classList.contains('intro-canvas') || el.hidden) continue;
                    const r = el.getBoundingClientRect();
                    if (r.width < 2 || r.height < 2 || r.bottom <= 0 || r.top >= H || r.right <= 0 || r.left >= W) {
                        if (!r.width && !r.height && getComputedStyle(el).display === 'contents') walk(el);
                        continue;
                    }
                    const cs = getComputedStyle(el);
                    if (cs.visibility === 'hidden' || cs.opacity === '0') continue;
                    if (FRAME.has(el.tagName) || el.classList.contains('top')) { add(el, r, cs, true); continue; }
                    if (solid(cs.backgroundColor) || (parseFloat(cs.borderTopWidth) > 0 && solid(cs.borderTopColor)) || TAGS.has(el.tagName)) {
                        if (r.width * r.height > W * H * .45 && el.children.length) walk(el);
                        else if (r.width >= 24 && r.height >= 12) add(el, r, cs, false);
                        continue;
                    }
                    walk(el);
                }
            };
            walk(document.body);
            out.sort((a, b) => b.frame - a.frame || Math.round(a.y / 40) - Math.round(b.y / 40) || a.x - b.x);
            return out.slice(0, 22);
        }

        let P = null;
        function build() {
            const frames = blocks(), cols = Math.min(5, Math.max(2, Math.round(W / 380))), rows = Math.min(4, Math.max(2, Math.round(H / 320))), tiles = [];
            for (let j = 0; j < rows; j++) for (let i = 0; i < cols; i++) {
                const x = i * W / cols - 1, y = j * H / rows - 1, w = W / cols + 2, h = H / rows + 2;
                tiles.push({ x, y, w, h, radius: 0, tile: true, fx: x + w / 2 < cx ? 1 : 0, fy: y + h / 2 < cy ? 1 : 0, d: Math.hypot(x + w / 2 - cx, y + h / 2 - cy) });
            }
            tiles.sort((a, b) => a.d - b.d);
            const tileGap = Math.min(70, 600 / tiles.length), frameGap = Math.min(150, 1500 / Math.max(1, frames.length));
            tiles.forEach((tile, i) => { tile.start = LAUNCH + i * tileGap; });
            frames.forEach((f, i) => { f.start = LAUNCH + FRAME_WAIT + i * frameGap; });
            const all = [...tiles, ...frames], pool = frames.length ? frames : tiles;
            cursors.forEach((c, L) => {
                const O = L * 23 % N; c.lead = O < all.length;
                const A = c.lead ? all[O] : pool[O % pool.length];
                c.start = A.start + (c.lead ? 0 : c.delay);
                c.target = c.lead ? { x: A.x + A.fx * A.w, y: A.y + A.fy * A.h } : { x: A.x + A.w * c.hx, y: A.y + A.h * c.hy };
                c.dragEnd = c.lead ? { x: A.x + (1 - A.fx) * A.w, y: A.y + (1 - A.fy) * A.h } : c.target;
                if (c.lead) c.size = 1.15;
                const ang = Math.atan2(c.dragEnd.y - cy, c.dragEnd.x - cx) + c.turn;
                c.out = { x: Math.cos(ang) * fromFar * 1.2, y: Math.sin(ang) * fromFar * 1.2 };
            });
            const slot = document.querySelector('.top .logo img'), box = slot ? slot.getBoundingClientRect() : null;
            const goal = box && box.width > 0 ? { x: box.left + box.width * 60 / 553, y: box.top + box.height / 2, size: box.width * 104 / 553 } : { x: 40, y: 30, size: 22 };
            const inside = f => goal.x >= f.x && goal.x <= f.x + f.w && goal.y >= f.y && goal.y <= f.y + f.h;
            const home = frames.find(inside) || tiles.find(inside);
            P = { frames, tiles, goal, landed: home ? home.start + AIM + DRAG : Infinity,
                total: LAUNCH + Math.max((tiles.length - 1) * tileGap, FRAME_WAIT + (frames.length - 1) * frameGap) + AIM + DRAG + LEAVE + FADE };
        }
        const opened = (r, t) => {
            const p = easeIO(clamp01((t - r.start - AIM) / DRAG)), w = r.w * p, h = r.h * p;
            return { p, x: r.fx ? r.x + r.w - w : r.x, y: r.fy ? r.y + r.h - h : r.y, w, h };
        };

        const started = performance.now();
        const pageReady = () => document.readyState === 'complete' || performance.now() - started > 4500;
        let t0 = 0, prev = 0, held = 0;
        function frame(now) {
            if (over) return;
            try { draw(now); } catch (error) { finish(); }
        }
        function draw(now) {
            if (!t0) { t0 = now; prev = now; }
            let t = now - t0 - held;
            if (!P && t >= LAUNCH - 120) { if (pageReady()) build(); else { held += now - prev; t = Math.min(t - (now - prev), LAUNCH - 120); } }
            prev = now;
            if (P && t >= P.total) return finish();
            const fade = P ? 1 - clamp01((t - (P.total - FADE)) / FADE) : 1;
            cover.style.opacity = top.style.opacity = fade;

            cg.globalCompositeOperation = 'source-over'; cg.clearRect(0, 0, W, H); cg.fillStyle = BG; cg.fillRect(0, 0, W, H);
            if (P) {
                const cut = (o, radius) => { cg.globalCompositeOperation = 'destination-out'; path(cg, o.x, o.y, o.w, o.h, radius); cg.fill(); cg.globalCompositeOperation = 'source-over'; };
                for (const tile of P.tiles) { const o = opened(tile, t); if (o.p > 0) cut(o, 0); }
                for (const f of P.frames) {
                    const o = opened(f, t);
                    if (o.p >= 1) continue;
                    cg.fillStyle = BG; path(cg, f.x, f.y, f.w, f.h, f.radius); cg.fill();
                    if (o.p > 0) cut(o, f.radius);
                }
            }

            g.clearRect(0, 0, W, H);
            const glow = clamp01(t / CE) * (1 - clamp01((t - LAUNCH) / 500));
            if (glow > 0) {
                const R = Math.min(W, H) * .28, gr = g.createRadialGradient(cx, cy, 0, cx, cy, R);
                gr.addColorStop(0, `rgba(${VIOLET},.26)`); gr.addColorStop(1, `rgba(${VIOLET},0)`);
                g.globalAlpha = glow; g.fillStyle = gr; g.fillRect(cx - R, cy - R, R * 2, R * 2); g.globalAlpha = 1;
            }
            const k = easeOut(clamp01((t - 450) / (CE - 450))), fly = easeIO(clamp01((t - LAUNCH) / FLY));
            const seen = k * (P ? 1 - clamp01((t - P.landed) / 160) : 1 - clamp01((t - LAUNCH) / 300));
            if (seen > 0 && logo.complete && logo.naturalWidth) {
                const goal = P ? P.goal : { x: cx, y: cy, size: starW };
                const breathe = 1 + .05 * Math.sin(clamp01((t - CE) / (LAUNCH - CE)) * Math.PI * 2) * (1 - fly);
                const size = mix(starW * (.6 + .4 * k) * breathe, goal.size, fly), s = size / 104;
                const x = mix(cx, goal.x, fly), y = mix(cy, goal.y, fly) - Math.sin(fly * Math.PI) * 40;
                g.save(); g.globalAlpha = seen; g.translate(x, y); g.rotate(fly * Math.PI * 2);
                g.drawImage(logo, 0, 0, 120, 128, -60 * s, -64 * s, 120 * s, 128 * s);
                g.restore(); g.globalAlpha = 1;
            }
            if (P) {
                g.setLineDash([6, 4]); g.lineWidth = 1.5; g.lineDashOffset = -t / 30;
                for (const list of [P.tiles, P.frames]) for (const r of list) {
                    const Q = t - r.start - AIM;
                    if (Q <= 0 || Q >= DRAG + 260) continue;
                    const o = opened(r, t);
                    g.globalAlpha = clamp01(Q / 80) * (1 - clamp01((Q - DRAG) / 260)) * (r.tile ? .55 : 1);
                    g.strokeStyle = `rgba(${VIOLET},.95)`; g.fillStyle = `rgba(${VIOLET},.10)`;
                    g.beginPath(); g.rect(o.x + .5, o.y + .5, o.w, o.h); g.fill(); g.stroke();
                }
                g.setLineDash([]); g.strokeStyle = `rgb(${VIOLET})`; g.lineWidth = 1.5;
                for (const c of cursors) {
                    if (c.lead || !c.target) continue;
                    const R = (t - c.start - AIM) / 380;
                    if (R <= 0 || R >= 1) continue;
                    g.globalAlpha = .7 * (1 - R); g.beginPath(); g.arc(c.target.x, c.target.y, 4 + easeOut(R) * 18, 0, Math.PI * 2); g.stroke();
                }
            }
            g.globalAlpha = 1;
            for (const c of cursors) {
                const Q = 1 - (c.target ? clamp01((t - c.start - AIM - DRAG - LEAVE * .5) / (LEAVE * .5)) : clamp01((t - LAUNCH) / 600));
                if (Q <= 0) continue;
                for (let a = 3; a >= 1; a--) { const q = where(c, t - a * 22); g.globalAlpha = .16 * Q * (1 - a / 4); arrow(q.x, q.y, c.size * 1.1); g.fillStyle = `rgb(${VIOLET})`; g.fill(); }
                const p = where(c, t);
                g.globalAlpha = Q; arrow(p.x, p.y, c.size * 1.1);
                g.fillStyle = c.lead ? '#f6f0ff' : 'rgba(226,214,255,.88)'; g.fill();
                g.lineWidth = 1.2; g.strokeStyle = 'rgba(14,8,28,.9)'; g.stroke();
            }
            g.globalAlpha = 1;
            raf = requestAnimationFrame(frame);
        }
        raf = requestAnimationFrame(frame);
    }
})();
