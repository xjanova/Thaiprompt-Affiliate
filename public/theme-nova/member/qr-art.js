/**
 * ตัววาด QR ของสตูดิโอ QR — ใช้ตัวเดียวทั้งตัวอย่างบนจอ ไฟล์ PNG ไฟล์ SVG ป้าย และแผ่นพิมพ์ A4
 *
 * รูปร่างทุกแบบเขียนเป็นเส้นทาง SVG หน่วยเป็น "ช่อง" ของ QR แล้วใช้ชุดเดียวกันทั้ง canvas (Path2D) และไฟล์ SVG
 * จึงมั่นใจได้ว่าไฟล์ที่ดาวน์โหลดหน้าตาเหมือนที่เห็น · ค่าการแต่ง (style/card) อธิบายที่ config/qr_studio.php
 *
 * ต้องโหลด theme-nova/vendor/qr-libs.js ก่อน
 */
(function (global) {
    'use strict';

    const EC_CAP = { L: 0.07, M: 0.15, Q: 0.25, H: 0.30 };
    const QUIET = 4;
    const FONT_UI = '"Anuphan", system-ui, sans-serif';
    const FONT_HEAD = '"Trirong", "Anuphan", serif';

    // ไอคอนกลาง QR (24×24) — ชุดเดียวกับตัวเลือกโลโก้
    const ICONS = {
        shop: 'M4 9.5 5.4 4h13.2L20 9.5a2.7 2.7 0 0 1-1.5 2.4V20h-13v-8.1A2.7 2.7 0 0 1 4 9.5Zm3.5 3V18h4v-4.6h3.4V18h1.6v-5.5a3 3 0 0 1-2.2-.9 3.1 3.1 0 0 1-4.6 0 3 3 0 0 1-2.2.9Z',
        food: 'M7 3v6.2a2 2 0 0 0 1.4 1.9V21h2V11.1a2 2 0 0 0 1.4-1.9V3h-1.4v5h-1V3H8.4v5h-1V3Zm9.8 0c-1.9.5-2.8 3-2.8 5.600 0 2.300.6 3.900 1.600 4.500V21h2V3Z',
        heart: 'M12 20.300 10.700 19C6 14.800 3 12.100 3 8.700 3 6 5.100 4 7.700 4c1.500 0 2.900.7 3.800 1.800l.5.600.5-.600C13.400 4.700 14.800 4 16.300 4 18.900 4 21 6 21 8.700c0 3.400-3 6.100-7.700 10.300Z',
        star: 'm12 2.800 2.800 5.900 6.400.9-4.600 4.500 1.100 6.400L12 17.400l-5.700 3.100 1.100-6.400L2.800 9.600l6.400-.9Z',
        phone: 'M6.600 2.800 9.700 3.500l1.600 4.200-2 1.900a14 14 0 0 0 5.100 5.100l1.900-2 4.200 1.600.7 3.100c.2 1-.6 2.300-1.700 2.300C10.700 19.700 4.300 13.300 4.300 4.500c0-1.100 1.300-1.900 2.300-1.700Z',
        line: 'M12 3.200c5.400 0 9.700 3.500 9.700 7.800 0 2.300-1.200 4.300-3.300 6-2.100 1.700-4.900 3.500-6 3.900-.5.200-.7 0-.6-.5l.2-1.700C6.600 18.600 2.300 15.300 2.300 11c0-4.300 4.300-7.800 9.700-7.800Z',
        wifi: 'M12 17.200a1.900 1.900 0 1 1 0 3.800 1.900 1.900 0 0 1 0-3.800Zm0-5c1.900 0 3.600.700 4.900 1.900l-1.600 1.800a4.900 4.900 0 0 0-6.600 0l-1.600-1.800A7.200 7.200 0 0 1 12 12.200Zm0-4.600c3.100 0 5.900 1.200 8 3.100l-1.600 1.800a9.600 9.600 0 0 0-12.800 0L4 10.700a11.900 11.900 0 0 1 8-3.100Zm0-4.600c4.300 0 8.200 1.600 11.100 4.300l-1.600 1.800a14.200 14.200 0 0 0-19 0L.9 7.300A16.500 16.500 0 0 1 12 3Z',
        pin: 'M12 2.500a7 7 0 0 1 7 7c0 4.900-5.200 10.600-7 12.200-1.800-1.600-7-7.300-7-12.200a7 7 0 0 1 7-7Zm0 4.400a2.700 2.700 0 1 0 0 5.400 2.700 2.700 0 0 0 0-5.400Z',
    };

    const n3 = (v) => String(Math.round(v * 1000) / 1000);

    /* ── สี ─────────────────────────────────────────────── */

    function rgb(hex) {
        const v = parseInt(String(hex).slice(1), 16);
        return [(v >> 16) & 255, (v >> 8) & 255, v & 255];
    }

    function luminance(hex) {
        const c = rgb(hex).map((v) => { const s = v / 255; return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4); });
        return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
    }

    function contrast(a, b) {
        const x = luminance(a), y = luminance(b);
        return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
    }

    // ตัวอักษรบนพื้นสีนี้ควรเป็นสีอะไร
    const inkOn = (hex) => (contrast(hex, '#ffffff') >= 3.4 ? '#ffffff' : '#141a2b');

    /* ── เมทริกซ์ ─────────────────────────────────────────── */

    function resolveEc(style, text) {
        if (style.ec && style.ec !== 'auto') return style.ec;
        if (style.logo === 'none') return 'M';
        return text.length > 260 ? 'Q' : 'H';
    }

    const matrixCache = new Map();

    function matrix(text, ec) {
        const key = ec + '|' + text;
        if (matrixCache.has(key)) return matrixCache.get(key);
        const qr = global.TPQrLibs.create(text, { errorCorrectionLevel: ec });
        const size = qr.modules.size;
        const m = { n: size, version: qr.version, dark: (r, c) => r >= 0 && c >= 0 && r < size && c < size && !! qr.modules.data[r * size + c] };
        if (matrixCache.size > 60) matrixCache.clear();
        matrixCache.set(key, m);

        return m;
    }

    /* ── เส้นทางรูปร่าง (หน่วย = ช่อง) ─────────────────────────── */

    const rect = (x, y, w, h) => 'M' + n3(x) + ' ' + n3(y) + 'h' + n3(w) + 'v' + n3(h) + 'h' + n3(-w) + 'Z';

    // สี่เหลี่ยมมุมมนแยกแต่ละมุม [บนซ้าย, บนขวา, ล่างขวา, ล่างซ้าย]
    function round(x, y, w, h, r) {
        const [a, b, c, d] = Array.isArray(r) ? r : [r, r, r, r];
        const arc = (rad, dx, dy) => (rad > 0 ? 'a' + n3(rad) + ' ' + n3(rad) + ' 0 0 1 ' + n3(dx) + ' ' + n3(dy) : '');
        return 'M' + n3(x + a) + ' ' + n3(y) + 'h' + n3(w - a - b) + arc(b, b, b) + 'v' + n3(h - b - c) + arc(c, -c, c)
            + 'h' + n3(-(w - c - d)) + arc(d, -d, -d) + 'v' + n3(-(h - d - a)) + arc(a, a, -a) + 'Z';
    }

    const circle = (cx, cy, r) => 'M' + n3(cx - r) + ' ' + n3(cy) + 'a' + n3(r) + ' ' + n3(r) + ' 0 1 0 ' + n3(2 * r) + ' 0a' + n3(r) + ' ' + n3(r) + ' 0 1 0 ' + n3(-2 * r) + ' 0Z';
    const diamond = (cx, cy, r) => 'M' + n3(cx) + ' ' + n3(cy - r) + 'L' + n3(cx + r) + ' ' + n3(cy) + 'L' + n3(cx) + ' ' + n3(cy + r) + 'L' + n3(cx - r) + ' ' + n3(cy) + 'Z';

    // มุมย่อแบบสถาปัตยกรรมไทย (ย่อมุมไม้สิบสอง)
    function notched(x, y, s, k) {
        const e = s - 2 * k;
        return 'M' + n3(x + k) + ' ' + n3(y) + 'h' + n3(e) + 'v' + n3(k) + 'h' + n3(k) + 'v' + n3(e) + 'h' + n3(-k) + 'v' + n3(k)
            + 'h' + n3(-e) + 'v' + n3(-k) + 'h' + n3(-k) + 'v' + n3(-e) + 'h' + n3(k) + 'Z';
    }

    const inFinder = (n, r, c) => (r < 7 && (c < 7 || c >= n - 7)) || (r >= n - 7 && c < 7);

    // พื้นที่กลาง QR ที่เว้นไว้ให้โลโก้ (จำนวนช่องเป็นคี่เสมอเพื่อให้อยู่กึ่งกลางพอดี)
    function logoBox(n, style) {
        if (style.logo === 'none') return null;
        let s = Math.max(5, Math.round((n * style.logoSize) / 100));
        if (s % 2 === 0) s += 1;
        const from = (n - s) / 2;

        return { from, to: from + s, size: s };
    }

    function inLogo(box, style, r, c) {
        if (! box || r < box.from || r >= box.to || c < box.from || c >= box.to) return false;
        if (style.plate !== 'circle') return true;
        const mid = (box.from + box.to) / 2, R = box.size / 2 + 0.25;

        return Math.hypot(r + 0.5 - mid, c + 0.5 - mid) <= R;
    }

    function modulePath(m, style, box) {
        const on = (r, c) => m.dark(r, c) && ! inFinder(m.n, r, c) && ! inLogo(box, style, r, c);
        const out = [];
        const body = style.body;

        if (body === 'square' || body === 'lines') {
            for (let r = 0; r < m.n; r++) {
                for (let c = 0; c < m.n; c++) {
                    if (! on(r, c)) continue;
                    let e = c;
                    while (on(r, e + 1)) e++;
                    out.push(body === 'square' ? rect(c, r, e - c + 1, 1) : round(c + 0.06, r + 0.1, e - c + 0.88, 0.8, 0.4));
                    c = e;
                }
            }
            return out.join('');
        }

        if (body === 'bars') {
            for (let c = 0; c < m.n; c++) {
                for (let r = 0; r < m.n; r++) {
                    if (! on(r, c)) continue;
                    let e = r;
                    while (on(e + 1, c)) e++;
                    out.push(round(c + 0.1, r + 0.06, 0.8, e - r + 0.88, 0.4));
                    r = e;
                }
            }
            return out.join('');
        }

        for (let r = 0; r < m.n; r++) {
            for (let c = 0; c < m.n; c++) {
                if (! on(r, c)) continue;
                if (body === 'dots') out.push(circle(c + 0.5, r + 0.5, 0.46));
                else if (body === 'soft') out.push(round(c + 0.05, r + 0.05, 0.9, 0.9, 0.28));
                else if (body === 'diamond') out.push(diamond(c + 0.5, r + 0.5, 0.64));
                else if (body === 'leaf') out.push(round(c + 0.03, r + 0.03, 0.94, 0.94, [0.46, 0, 0.46, 0]));
                else {
                    // liquid: มนเฉพาะมุมที่ไม่มีเพื่อนบ้าน จุดที่ติดกันจึงไหลเป็นเนื้อเดียว
                    const u = on(r - 1, c), d = on(r + 1, c), l = on(r, c - 1), t = on(r, c + 1);
                    out.push(round(c, r, 1, 1, [! u && ! l ? 0.5 : 0, ! u && ! t ? 0.5 : 0, ! d && ! t ? 0.5 : 0, ! d && ! l ? 0.5 : 0]));
                }
            }
        }

        return out.join('');
    }

    // มุมที่หันเข้าหากลางภาพของตาแต่ละดวง ใช้กับทรงใบไม้: [บนซ้าย, บนขวา, ล่างขวา, ล่างซ้าย]
    const LEAF = [[1, 1, 0, 1], [1, 1, 1, 0], [1, 0, 1, 1]];

    function eyePaths(m, style) {
        const eyes = [[0, 0], [m.n - 7, 0], [0, m.n - 7]];
        let frames = '', balls = '';
        eyes.forEach(([x, y], i) => {
            const f = style.frame, b = style.ball, k = LEAF[i];
            if (f === 'circle') frames += circle(x + 3.5, y + 3.5, 3.5) + circle(x + 3.5, y + 3.5, 2.5);
            else if (f === 'rounded') frames += round(x, y, 7, 7, 2.1) + round(x + 1, y + 1, 5, 5, 1.3);
            else if (f === 'leaf') frames += round(x, y, 7, 7, k.map((v) => v * 2.5)) + round(x + 1, y + 1, 5, 5, k.map((v) => v * 1.7));
            else if (f === 'thai') frames += notched(x, y, 7, 0.72) + notched(x + 1, y + 1, 5, 0.6);
            else frames += rect(x, y, 7, 7) + rect(x + 1, y + 1, 5, 5);

            if (b === 'circle') balls += circle(x + 3.5, y + 3.5, 1.55);
            else if (b === 'rounded') balls += round(x + 2, y + 2, 3, 3, 0.85);
            else if (b === 'leaf') balls += round(x + 2, y + 2, 3, 3, k.map((v) => v * 1.2));
            else if (b === 'diamond') balls += diamond(x + 3.5, y + 3.5, 1.72);
            else balls += rect(x + 2, y + 2, 3, 3);
        });

        return { frames, balls };
    }

    /* ── รูปภาพและฟอนต์ ─────────────────────────────────────── */

    const images = new Map();

    // โหลดรูปแบบที่ยังส่งออกไฟล์ได้ — รูปจากเว็บอื่นที่ไม่อนุญาตจะได้ null (ตัววาดข้ามไป ไม่ทำให้ดาวน์โหลดพัง)
    function loadImage(src) {
        if (! src) return Promise.resolve(null);
        if (! images.has(src)) {
            images.set(src, new Promise((resolve) => {
                const img = new Image();
                let same = true;
                try { same = src.startsWith('data:') || src.startsWith('blob:') || new URL(src, location.href).origin === location.origin; } catch (e) { /* ลิงก์เสีย → onerror */ }
                if (! same) img.crossOrigin = 'anonymous';
                img.onload = () => resolve(img.naturalWidth ? img : null);
                img.onerror = () => { images.delete(src); resolve(null); };
                img.src = src;
            }));
        }

        return images.get(src);
    }

    let fontsJob = null;

    function loadFonts() {
        if (! document.fonts || ! document.fonts.load) return Promise.resolve();
        fontsJob = fontsJob || Promise.race([
            Promise.allSettled(['700 40px "Trirong"', '600 40px "Anuphan"', '400 40px "Anuphan"'].map((f) => document.fonts.load(f, 'กั๊ญี่ปู่ Ag 90'))),
            new Promise((r) => setTimeout(r, 5000)),
        ]);

        return fontsJob;
    }

    /* ── วาด QR ─────────────────────────────────────────────── */

    function gradientPoints(style, s) {
        const a = ((style.angle || 0) - 90) * Math.PI / 180, h = s / 2;
        const len = h * (Math.abs(Math.cos(a)) + Math.abs(Math.sin(a)));

        return [h - Math.cos(a) * len, h - Math.sin(a) * len, h + Math.cos(a) * len, h + Math.sin(a) * len];
    }

    function paint(ctx, style, n) {
        if (style.fill === 'linear') {
            const g = ctx.createLinearGradient(...gradientPoints(style, n));
            g.addColorStop(0, style.c1); g.addColorStop(1, style.c2);
            return g;
        }
        if (style.fill === 'radial') {
            const g = ctx.createRadialGradient(n / 2, n / 2, 0, n / 2, n / 2, n * 0.7);
            g.addColorStop(0, style.c1); g.addColorStop(1, style.c2);
            return g;
        }

        return style.c1;
    }

    const iconColor = (style) => (style.logo === 'line' ? '#06c755' : style.c1);

    /**
     * วาด QR ลงกรอบสี่เหลี่ยมจัตุรัส (รวมขอบว่างรอบนอก quiet ช่อง)
     */
    function drawQr(ctx, x, y, size, text, style, logo, quiet) {
        const q = quiet === undefined ? QUIET : quiet;
        const m = matrix(text, resolveEc(style, text));
        const box = logoBox(m.n, style);
        // ช่องละจำนวนพิกเซลเต็ม ขอบจึงคม ไม่มีเส้นผมคั่นระหว่างช่อง
        let u = size / (m.n + q * 2);
        if (u >= 3) u = Math.floor(u);
        const off = (size - u * m.n) / 2;

        ctx.save();
        ctx.translate(x, y);
        if (! style.clear) { ctx.fillStyle = style.bg; ctx.fillRect(0, 0, size, size); }
        ctx.translate(Math.round(off), Math.round(off));
        ctx.scale(u, u);
        ctx.fillStyle = paint(ctx, style, m.n);
        ctx.fill(new Path2D(modulePath(m, style, box)));
        const eyes = eyePaths(m, style);
        if (style.eye) ctx.fillStyle = style.eye;
        ctx.fill(new Path2D(eyes.frames), 'evenodd');
        ctx.fillStyle = style.eyeball || style.eye || paint(ctx, style, m.n);
        ctx.fill(new Path2D(eyes.balls));

        if (box) drawLogo(ctx, box, style, logo);
        ctx.restore();
    }

    function drawLogo(ctx, box, style, logo) {
        const pad = 0.35, s = box.size - pad * 2, x = box.from + pad, y = box.from + pad, mid = box.from + box.size / 2;
        ctx.save();
        if (style.plate !== 'none') {
            ctx.fillStyle = style.clear ? '#ffffff' : style.bg;
            ctx.fill(new Path2D(style.plate === 'circle' ? circle(mid, mid, s / 2) : round(x, y, s, s, s * 0.2)));
        }
        const icon = ICONS[style.logo];
        if (icon) {
            const k = (s * 0.74) / 24;
            ctx.translate(mid - 12 * k, mid - 12 * k);
            ctx.scale(k, k);
            ctx.fillStyle = iconColor(style);
            ctx.fill(new Path2D(icon), 'evenodd');
        } else if (logo) {
            const inner = s * 0.9;
            ctx.clip(new Path2D(style.plate === 'circle' ? circle(mid, mid, inner / 2) : round(mid - inner / 2, mid - inner / 2, inner, inner, inner * 0.16)));
            cover(ctx, logo, mid - inner / 2, mid - inner / 2, inner, inner, style.logo === 'source');
        }
        ctx.restore();
    }

    // crop = ตัดให้เต็มกรอบ (รูปสินค้า) · ไม่ crop = เห็นครบทั้งรูป (โลโก้)
    function cover(ctx, img, x, y, w, h, crop) {
        const iw = img.naturalWidth || img.width, ih = img.naturalHeight || img.height;
        const k = crop ? Math.max(w / iw, h / ih) : Math.min(w / iw, h / ih);
        if (crop) {
            const sw = w / k, sh = h / k;
            ctx.drawImage(img, (iw - sw) / 2, (ih - sh) / 2, sw, sh, x, y, w, h);
        } else {
            ctx.drawImage(img, x + (w - iw * k) / 2, y + (h - ih * k) / 2, iw * k, ih * k);
        }
    }

    /* ── ไฟล์ SVG ───────────────────────────────────────────── */

    function svg(text, style, logo, px) {
        const m = matrix(text, resolveEc(style, text));
        const box = logoBox(m.n, style), eyes = eyePaths(m, style), full = m.n + QUIET * 2;
        let defs = '', fill = style.c1;
        if (style.fill !== 'solid') {
            fill = 'url(#g)';
            const stops = '<stop offset="0" stop-color="' + style.c1 + '"/><stop offset="1" stop-color="' + style.c2 + '"/>';
            const p = gradientPoints(style, m.n).map(n3);
            defs = style.fill === 'linear'
                ? '<linearGradient id="g" gradientUnits="userSpaceOnUse" x1="' + p[0] + '" y1="' + p[1] + '" x2="' + p[2] + '" y2="' + p[3] + '">' + stops + '</linearGradient>'
                : '<radialGradient id="g" gradientUnits="userSpaceOnUse" cx="' + n3(m.n / 2) + '" cy="' + n3(m.n / 2) + '" r="' + n3(m.n * 0.7) + '">' + stops + '</radialGradient>';
        }
        let logoSvg = '';
        if (box) {
            const s = box.size - 0.7, mid = box.from + box.size / 2, x = mid - s / 2;
            if (style.plate !== 'none') {
                logoSvg += '<path fill="' + (style.clear ? '#ffffff' : style.bg) + '" d="' + (style.plate === 'circle' ? circle(mid, mid, s / 2) : round(x, x, s, s, s * 0.2)) + '"/>';
            }
            const icon = ICONS[style.logo];
            if (icon) {
                const k = (s * 0.74) / 24;
                logoSvg += '<path fill="' + iconColor(style) + '" fill-rule="evenodd" transform="translate(' + n3(mid - 12 * k) + ' ' + n3(mid - 12 * k) + ') scale(' + k.toFixed(5) + ')" d="' + icon + '"/>';
            } else if (logo) {
                const inner = s * 0.9, at = mid - inner / 2, px2 = 400;
                const c = document.createElement('canvas');
                c.width = c.height = px2;
                cover(c.getContext('2d'), logo, 0, 0, px2, px2, style.logo === 'source');
                defs += '<clipPath id="l"><path d="' + (style.plate === 'circle' ? circle(mid, mid, inner / 2) : round(at, at, inner, inner, inner * 0.16)) + '"/></clipPath>';
                logoSvg += '<image clip-path="url(#l)" x="' + n3(at) + '" y="' + n3(at) + '" width="' + n3(inner) + '" height="' + n3(inner) + '" href="' + c.toDataURL('image/png') + '"/>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8"?>\n<svg xmlns="http://www.w3.org/2000/svg" width="' + px + '" height="' + px + '" viewBox="' + [-QUIET, -QUIET, full, full].join(' ') + '">'
            + (defs ? '<defs>' + defs + '</defs>' : '')
            + (style.clear ? '' : '<rect x="' + (-QUIET) + '" y="' + (-QUIET) + '" width="' + full + '" height="' + full + '" fill="' + style.bg + '"/>')
            + '<path fill="' + fill + '" d="' + modulePath(m, style, box) + '"/>'
            + '<path fill="' + (style.eye || fill) + '" fill-rule="evenodd" d="' + eyes.frames + '"/>'
            + '<path fill="' + (style.eyeball || style.eye || fill) + '" d="' + eyes.balls + '"/>'
            + logoSvg + '</svg>';
    }

    /* ── ตรวจว่าสแกนง่ายไหม ───────────────────────────────────── */

    /**
     * วาดจริงแล้วอ่านกลับทีละช่อง เทียบกับข้อมูลต้นฉบับ + ดูความต่างสี + ช่องที่โลโก้บัง
     *
     * @return {{level: 'good'|'warn'|'bad', tips: string[], cm: number, modules: number}} cm = ด้านที่เล็กสุดที่ควรพิมพ์
     */
    function health(text, style, logo) {
        const ec = resolveEc(style, text), m = matrix(text, ec), box = logoBox(m.n, style), px = 8;
        const tips = [];
        let level = 'good';
        const worse = (l, tip) => { tips.push(tip); if (l === 'bad' || level === 'good') level = l; };

        const bg = style.clear ? '#ffffff' : style.bg;
        const inks = [style.c1, style.fill === 'solid' ? null : style.c2, style.eye, style.eyeball].filter(Boolean);
        const low = Math.min(...inks.map((c) => contrast(c, bg)));
        if (inks.some((c) => luminance(c) > luminance(bg))) worse(low < 3 ? 'bad' : 'warn', 'โค้ดสว่างกว่าพื้นหลัง กล้องบางรุ่นอ่านไม่ออก สลับสีให้โค้ดเข้มกว่าพื้นจะดีกว่า');
        else if (low < 2.6) worse('bad', 'สีโค้ดกับพื้นหลังใกล้กันเกินไป เลือกสีโค้ดให้เข้มขึ้น');
        else if (low < 4) worse('warn', 'สีโค้ดอ่อนไปนิด ในที่แสงน้อยอาจสแกนช้า');

        const s = (m.n + 4) * px, c = document.createElement('canvas');
        c.width = c.height = s;
        const ctx = c.getContext('2d', { willReadFrequently: true });
        ctx.fillStyle = bg; ctx.fillRect(0, 0, s, s);
        drawQr(ctx, 0, 0, s, text, Object.assign({}, style, { clear: false, bg }), logo, 2);
        let wrong = 0, data = 0;
        try {
            const px4 = ctx.getImageData(0, 0, s, s).data, lumBg = lum(px4, s, 2, 2);
            const lumInk = inks.map((h) => { const v = rgb(h); return 0.299 * v[0] + 0.587 * v[1] + 0.114 * v[2]; });
            const mid = (lumBg + lumInk.reduce((a, b) => a + b, 0) / lumInk.length) / 2, darkInk = lumInk[0] < lumBg;
            for (let r = 0; r < m.n; r++) {
                for (let k = 0; k < m.n; k++) {
                    if (inFinder(m.n, r, k)) continue;
                    data++;
                    const v = lum(px4, s, (k + 2) * px + px / 2, (r + 2) * px + px / 2);
                    if ((darkInk ? v < mid : v > mid) !== m.dark(r, k)) wrong++;
                }
            }
        } catch (e) { wrong = 0; data = 1; }
        const used = wrong / data / EC_CAP[ec];
        if (used > 0.62) worse('bad', box ? 'โลโก้ใหญ่จนบังข้อมูลมากไป ลดขนาดโลโก้ลง' : 'รูปแบบนี้อ่านยาก ลองเปลี่ยนรูปทรงจุด');
        else if (used > 0.46) worse('warn', 'โลโก้ค่อนข้างใหญ่ ลดลงอีกนิดจะสแกนไวขึ้น');

        if (m.n > 77) worse('bad', 'ข้อมูลยาวมาก QR จะถี่จนกล้องอ่านยาก ตัดข้อความให้สั้นลงหรือใช้ลิงก์ติดตาม');
        else if (m.n > 57) worse('warn', 'ข้อมูลยาว QR จึงถี่ ควรพิมพ์ให้ใหญ่ขึ้นหรือใช้ลิงก์ติดตามให้สั้นลง');

        return { level, tips, modules: m.n, cm: Math.max(2, Math.ceil((m.n + 8) * 0.045 * 10) / 10) };
    }

    function lum(d, w, x, y) {
        const i = (Math.floor(y) * w + Math.floor(x)) * 4;
        return 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
    }

    /* ── ข้อความไทย ─────────────────────────────────────────── */

    let segmenter = null;

    function words(text) {
        if (global.Intl && Intl.Segmenter) {
            segmenter = segmenter || new Intl.Segmenter('th', { granularity: 'word' });
            return Array.from(segmenter.segment(text), (s) => s.segment);
        }

        return text.split(/(\s+)/);
    }

    function wrap(ctx, text, maxW) {
        const lines = [];
        let line = '';
        for (const w of words(text)) {
            if (line !== '' && ctx.measureText(line + w).width > maxW) { lines.push(line.trim()); line = w.trimStart(); } else line += w;
        }
        if (line.trim() !== '') lines.push(line.trim());

        return lines;
    }

    // ย่อตัวอักษรจนพอดีกล่อง เกินจำนวนบรรทัดที่ให้จริง ๆ ค่อยตัดด้วย …
    function fit(ctx, text, o) {
        let px = o.px, lines = [];
        for (; px >= o.min; px -= 2) {
            ctx.font = o.weight + ' ' + px + 'px ' + o.family;
            lines = wrap(ctx, text, o.w);
            if (lines.length <= o.lines && lines.every((l) => ctx.measureText(l).width <= o.w)) return { px, lines };
        }
        px = o.min;
        lines = lines.slice(0, o.lines);
        const last = lines.length - 1;
        if (last >= 0) {
            let t = lines[last];
            while (t.length > 1 && ctx.measureText(t + '…').width > o.w) t = Array.from(t).slice(0, -1).join('');
            lines[last] = t + '…';
        }

        return { px, lines };
    }

    // คืนค่าความสูงที่ใช้ · align = left/center
    function textBlock(ctx, text, x, y, o) {
        if (! text) return 0;
        const f = fit(ctx, text, o), lh = f.px * (o.lh || 1.36);
        ctx.font = o.weight + ' ' + f.px + 'px ' + o.family;
        ctx.textAlign = o.align || 'left';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = o.color;
        f.lines.forEach((l, i) => ctx.fillText(l, x, y + lh * (i + 0.5)));

        return lh * f.lines.length;
    }

    function measureBlock(ctx, text, o) {
        if (! text) return 0;
        const f = fit(ctx, text, o);
        return f.px * (o.lh || 1.36) * f.lines.length;
    }

    const box = (ctx, x, y, w, h, r) => { ctx.beginPath(); ctx.roundRect ? ctx.roundRect(x, y, w, h, r) : ctx.rect(x, y, w, h); };

    function shadow(ctx, blur, dy, alpha) {
        ctx.shadowColor = 'rgba(10, 16, 40, ' + alpha + ')'; ctx.shadowBlur = blur; ctx.shadowOffsetY = dy;
    }

    const noShadow = (ctx) => { ctx.shadowColor = 'transparent'; ctx.shadowBlur = 0; ctx.shadowOffsetY = 0; };

    /* ── แบบป้าย ────────────────────────────────────────────── */

    // ขนาดพื้นที่ออกแบบของแต่ละแบบ [กว้าง, สูง] · mm = ขนาดพิมพ์จริง
    const SIZES = {
        qr: { w: 1000, h: 1000 },
        frame: { pill: [1000, 1210], bubble: [1000, 1240], ticket: [1000, 1250], ribbon: [1000, 1220], phone: [1000, 1560] },
        poster: { w: 1024, h: 1536, mm: [99, 148.5] },
        tag: { w: 900, h: 540, mm: [90, 54] },
    };

    function sizeOf(card) {
        const s = SIZES[card.layout] || SIZES.qr;
        if (card.layout === 'frame') { const f = s[card.frame] || s.pill; return { w: f[0], h: f[1] }; }

        return s;
    }

    // แผ่น QR พื้นขาวมุมมน — ใช้ในทุกป้าย เพื่อให้ขอบว่างรอบ QR ครบแม้พื้นหลังลาย
    function qrPanel(ctx, o, x, y, s, r) {
        const style = Object.assign({}, o.style, { clear: false });
        ctx.save();
        shadow(ctx, s * 0.05, s * 0.02, 0.28);
        ctx.fillStyle = style.bg;
        box(ctx, x, y, s, s, r);
        ctx.fill();
        noShadow(ctx);
        ctx.clip();
        const pad = s * 0.03;
        drawQr(ctx, x + pad, y + pad, s - pad * 2, o.text, style, o.logo, 2.4);
        ctx.restore();
    }

    function drawFrame(ctx, o, W, H) {
        const c = o.card.color, ink = inkOn(c), kind = o.card.frame, cta = o.card.cta || 'สแกนเลย';
        const label = (x, y, w, px, color) => {
            const h = measureBlock(ctx, cta, { w, lines: 1, px, min: 34, weight: 700, family: FONT_HEAD });
            textBlock(ctx, cta, x + w / 2, y - h / 2 + px * 0.08, { w, lines: 1, px, min: 34, weight: 700, family: FONT_HEAD, align: 'center', color });
        };
        const style = Object.assign({}, o.style, { clear: false });

        if (kind === 'bubble') {
            ctx.fillStyle = c;
            box(ctx, 90, 20, 820, 170, 85); ctx.fill();
            ctx.beginPath(); ctx.moveTo(450, 185); ctx.lineTo(550, 185); ctx.lineTo(500, 240); ctx.closePath(); ctx.fill();
            label(130, 105, 740, 96, ink);
            ctx.lineWidth = 22; ctx.strokeStyle = c; ctx.fillStyle = style.bg;
            box(ctx, 31, 271, 938, 938, 90); ctx.fill(); ctx.stroke();
            drawQr(ctx, 80, 320, 840, o.text, style, o.logo, 2);
        } else if (kind === 'ticket') {
            ctx.fillStyle = c;
            ctx.beginPath();
            const r = 60, cut = 46, y = 985;
            ctx.moveTo(r, 0); ctx.arcTo(W, 0, W, r, r); ctx.lineTo(W, y - cut); ctx.arc(W, y, cut, -Math.PI / 2, Math.PI / 2, true);
            ctx.arcTo(W, H, W - r, H, r); ctx.arcTo(0, H, 0, H - r, r); ctx.lineTo(0, y + cut); ctx.arc(0, y, cut, Math.PI / 2, -Math.PI / 2, true); ctx.arcTo(0, 0, r, 0, r);
            ctx.closePath(); ctx.fill();
            ctx.fillStyle = style.bg; box(ctx, 60, 60, 880, 880, 36); ctx.fill();
            drawQr(ctx, 80, 80, 840, o.text, style, o.logo, 2);
            ctx.strokeStyle = ink; ctx.globalAlpha = 0.55; ctx.lineWidth = 6; ctx.setLineDash([24, 18]);
            ctx.beginPath(); ctx.moveTo(80, y); ctx.lineTo(W - 80, y); ctx.stroke(); ctx.setLineDash([]); ctx.globalAlpha = 1;
            label(80, 1118, 840, 116, ink);
        } else if (kind === 'ribbon') {
            ctx.lineWidth = 16; ctx.strokeStyle = c; ctx.fillStyle = style.bg;
            box(ctx, 78, 8, 844, 1060, 56); ctx.fill(); ctx.stroke();
            drawQr(ctx, 100, 34, 800, o.text, style, o.logo, 2);
            ctx.fillStyle = shade(c, -0.35);
            ctx.beginPath(); ctx.moveTo(0, 940); ctx.lineTo(110, 940); ctx.lineTo(110, 1120); ctx.lineTo(0, 1120); ctx.lineTo(52, 1030); ctx.closePath(); ctx.fill();
            ctx.beginPath(); ctx.moveTo(W, 940); ctx.lineTo(W - 110, 940); ctx.lineTo(W - 110, 1120); ctx.lineTo(W, 1120); ctx.lineTo(W - 52, 1030); ctx.closePath(); ctx.fill();
            ctx.fillStyle = c; ctx.fillRect(60, 880, 880, 190);
            label(90, 975, 820, 108, ink);
        } else if (kind === 'phone') {
            ctx.fillStyle = c; box(ctx, 90, 0, 820, H, 120); ctx.fill();
            ctx.fillStyle = style.bg; box(ctx, 122, 32, 756, H - 64, 92); ctx.fill();
            ctx.fillStyle = c; box(ctx, 400, 62, 200, 34, 17); ctx.fill();
            drawQr(ctx, 150, 250, 700, o.text, style, o.logo, 2);
            textBlock(ctx, o.card.headline || o.card.name || '', 500, 140, { w: 660, lines: 1, px: 58, min: 30, weight: 700, family: FONT_HEAD, align: 'center', color: inkOn(style.bg) === '#ffffff' ? '#ffffff' : c });
            box(ctx, 190, 1090, 620, 150, 75); ctx.fillStyle = c; ctx.fill();
            label(220, 1165, 560, 84, ink);
            textBlock(ctx, o.card.shop || '', 500, 1300, { w: 640, lines: 2, px: 44, min: 26, weight: 600, family: FONT_UI, align: 'center', color: inkOn(style.bg) === '#ffffff' ? '#e8ecf5' : '#4a5268' });
        } else {
            ctx.lineWidth = 22; ctx.strokeStyle = c; ctx.fillStyle = style.bg;
            box(ctx, 31, 31, 938, 938, 90); ctx.fill(); ctx.stroke();
            drawQr(ctx, 80, 80, 840, o.text, style, o.logo, 2);
            ctx.fillStyle = c; box(ctx, 120, 1010, 760, 180, 90); ctx.fill();
            label(170, 1100, 660, 106, ink);
        }
    }

    function shade(hex, by) {
        const to = by < 0 ? 0 : 255, k = Math.abs(by);
        return 'rgb(' + rgb(hex).map((v) => Math.round(v + (to - v) * k)).join(',') + ')';
    }

    // ป้ายตั้งโต๊ะ 2:3 บนภาพพื้นหลัง — เนื้อหาอยู่ในพื้นที่กลาง 80% ที่ภาพเว้นไว้
    function drawPoster(ctx, o, W, H) {
        const t = o.theme, card = o.card, cx = W / 2, w = 760;
        if (o.poster) cover(ctx, o.poster, 0, 0, W, H, true);
        else { ctx.fillStyle = t.dark ? t.qr : '#fbf7ee'; ctx.fillRect(0, 0, W, H); }
        const photo = card.image ? o.photo : null, cta = card.cta || 'สแกนเลย';
        const bare = ! photo && ! card.name && ! card.price; // ไม่มีชื่อและราคา ขยาย QR กับหัวข้อให้เต็มป้าย
        const T = {
            shop: { w, lines: 1, px: 36, min: 24, weight: 600, family: FONT_UI, align: 'center', color: t.accent },
            head: { w, lines: 2, px: photo ? 66 : (bare ? 98 : 78), min: 38, weight: 700, family: FONT_HEAD, align: 'center', color: t.ink, lh: 1.42 },
        };
        const qw = photo ? 350 : (bare ? 640 : 560), side = { w: w - qw - 32, align: 'left' };
        const hShop = measureBlock(ctx, card.shop, T.shop), hHead = measureBlock(ctx, card.headline, T.head), sep = hShop && hHead ? 12 : 0; // เว้นให้วรรณยุกต์ของหัวข้อไม่ชนชื่อร้าน

        if (photo) {
            const ph = 480, qs = qw, gap = 34;
            const total = hShop + sep + hHead + 20 + ph + gap + qs;
            let y = Math.max(170, (H - total) / 2 - 6);
            y += textBlock(ctx, card.shop, cx, y, T.shop) + sep;
            y += textBlock(ctx, card.headline, cx, y, T.head) + 20;
            ctx.save();
            shadow(ctx, 34, 14, 0.32); ctx.fillStyle = '#ffffff'; box(ctx, cx - w / 2, y, w, ph, 40); ctx.fill(); noShadow(ctx);
            box(ctx, cx - w / 2 + 12, y + 12, w - 24, ph - 24, 30); ctx.clip();
            cover(ctx, photo, cx - w / 2 + 12, y + 12, w - 24, ph - 24, true);
            ctx.restore();
            y += ph + gap;
            qrPanel(ctx, o, cx - w / 2, y, qs, 34);
            const x = cx - w / 2 + qs + 32, S = {
                name: Object.assign({ lines: 2, px: 44, min: 26, weight: 600, family: FONT_UI, color: t.ink, lh: 1.32 }, side),
                price: Object.assign({ lines: 1, px: 84, min: 40, weight: 700, family: FONT_HEAD, color: t.accent, lh: 1.24 }, side),
            };
            const block = measureBlock(ctx, card.name, S.name) + measureBlock(ctx, card.price, S.price) + 92;
            let yy = y + Math.max(0, (qs - block) / 2);
            yy += textBlock(ctx, card.name, x, yy, S.name);
            yy += textBlock(ctx, card.price, x, yy, S.price) + 14;
            ctaPill(ctx, t, cta, x, yy, side.w, 78, 'left');
        } else {
            const qs = qw;
            const N = { w, lines: 2, px: 50, min: 28, weight: 600, family: FONT_UI, align: 'center', color: t.ink, lh: 1.32 };
            const P = { w, lines: 1, px: 92, min: 44, weight: 700, family: FONT_HEAD, align: 'center', color: t.accent, lh: 1.24 };
            const total = hShop + sep + hHead + 26 + qs + 26 + measureBlock(ctx, card.name, N) + measureBlock(ctx, card.price, P) + (bare ? 124 : 104);
            let y = Math.max(170, (H - total) / 2 - 6);
            y += textBlock(ctx, card.shop, cx, y, T.shop) + sep;
            y += textBlock(ctx, card.headline, cx, y, T.head) + 26;
            qrPanel(ctx, o, cx - qs / 2, y, qs, 46);
            y += qs + 26;
            y += textBlock(ctx, card.name, cx, y, N);
            y += textBlock(ctx, card.price, cx, y, P) + 14;
            ctaPill(ctx, t, cta, cx, y, 560, bare ? 108 : 88, 'center');
        }
    }

    function ctaPill(ctx, t, text, x, y, maxW, h, align) {
        const f = fit(ctx, text, { w: maxW - 64, lines: 1, px: h * 0.48, min: 20, weight: 700, family: FONT_UI });
        ctx.font = '700 ' + f.px + 'px ' + FONT_UI;
        const w = Math.min(maxW, ctx.measureText(f.lines[0] || '').width + 64), left = align === 'center' ? x - w / 2 : x;
        ctx.save();
        shadow(ctx, 18, 8, 0.3);
        ctx.fillStyle = t.accent; box(ctx, left, y, w, h, h / 2); ctx.fill();
        noShadow(ctx);
        ctx.fillStyle = inkOn(t.accent); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillText(f.lines[0] || '', left + w / 2, y + h / 2 + 1);
        ctx.restore();
    }

    // ป้ายราคา 90×54 มม. — ไม่ใช้ภาพพื้นหลัง พิมพ์ 10 ใบต่อ A4 ได้โดยไม่เปลืองหมึก
    function drawTag(ctx, o, W, H) {
        const c = o.card.color, card = o.card, style = Object.assign({}, o.style, { clear: false, bg: '#ffffff' });
        ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, W, H);
        ctx.fillStyle = c; ctx.fillRect(0, 0, 18, H);
        ctx.fillRect(18, H - 74, W - 18, 74);
        drawQr(ctx, W - 420, 22, 400, o.text, style, o.logo, 2);
        const x = 54, w = W - 420 - x - 12;
        const S = { w, lines: 1, px: 28, min: 18, weight: 600, family: FONT_UI, color: '#6b7489' };
        const N = { w, lines: 3, px: 48, min: 26, weight: 700, family: FONT_UI, color: '#141a2b', lh: 1.3 };
        const P = { w, lines: 1, px: 104, min: 40, weight: 700, family: FONT_HEAD, color: c, lh: 1.2 };
        const total = measureBlock(ctx, card.shop, S) + measureBlock(ctx, card.name || card.headline, N) + measureBlock(ctx, card.price, P);
        let y = Math.max(18, (H - 74 - total) / 2);
        y += textBlock(ctx, card.shop, x, y, S);
        y += textBlock(ctx, card.name || card.headline, x, y, N);
        textBlock(ctx, card.price, x, y, P);
        textBlock(ctx, card.cta || 'สแกนดูรายละเอียด', x, H - 66, { w: W - x - 40, lines: 1, px: 38, min: 22, weight: 600, family: FONT_UI, color: inkOn(c), lh: 1.5 });
        ctx.strokeStyle = 'rgba(20, 26, 43, .18)'; ctx.lineWidth = 2; ctx.strokeRect(1, 1, W - 2, H - 2);
    }

    /* ── รวมเป็นภาพ ──────────────────────────────────────────── */

    const logoSource = (o) => ({ brand: o.assets && o.assets.brand, source: o.photoUrl, upload: o.style.logoData }[o.style.logo] || null);

    /**
     * เตรียมรูปและฟอนต์ที่ต้องใช้ แล้วคืนฟังก์ชันวาดที่เรียกซ้ำได้ทุกขนาด
     *
     * o = { text, style, card, photoUrl, assets: {posters, brand}, posters: {id: theme} }
     */
    async function prepare(o) {
        const layout = o.card.layout, theme = (o.posters || {})[o.card.poster] || Object.values(o.posters || {})[0] || { ink: '#141a2b', accent: '#d4a64a', qr: '#0d1b3d' };
        const [logo, photo, poster] = await Promise.all([
            loadImage(logoSource(o)),
            layout === 'poster' && o.card.image ? loadImage(o.photoUrl) : null,
            layout === 'poster' && o.assets ? loadImage(o.assets.posters + '/' + o.card.poster + '.webp') : null,
            layout === 'qr' ? null : loadFonts(),
        ]);
        const size = sizeOf(o.card), full = Object.assign({}, o, { logo, photo, poster, theme });

        return {
            size, logo,
            // รูปที่ตั้งใจใช้แต่โหลดไม่ได้ (เว็บอื่นไม่อนุญาต) → หน้าเว็บบอกผู้ใช้
            missing: (logoSource(o) && ! logo) || (layout === 'poster' && o.card.image && o.photoUrl && ! photo) ? 'image' : null,
            // quiet = ขอบว่างของ QR เปล่า (ไฟล์จริงไม่ส่ง = 4 ช่องตามมาตรฐาน · ตัวอย่างในกรอบทองใช้น้อยกว่าได้)
            draw(canvas, width, quiet) {
                const k = width / size.w;
                canvas.width = Math.round(width);
                canvas.height = Math.round(size.h * k);
                const ctx = canvas.getContext('2d');
                ctx.imageSmoothingQuality = 'high';
                if (layout === 'qr') { drawQr(ctx, 0, 0, canvas.width, o.text, o.style, logo, quiet); return canvas; }
                ctx.scale(k, k);
                if (layout === 'poster') drawPoster(ctx, full, size.w, size.h);
                else if (layout === 'tag') drawTag(ctx, full, size.w, size.h);
                else drawFrame(ctx, full, size.w, size.h);

                return canvas;
            },
        };
    }

    function toBlob(canvas, type, quality) {
        return new Promise((resolve, reject) => {
            try { canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('blob'))), type || 'image/png', quality); } catch (e) { reject(e); }
        });
    }

    /* ── บาร์โค้ด (สตูดิโอกับคลังใช้ตัวเดียวกัน) ──────────────── */

    function barOptions(format, bar, scale) {
        return {
            format, width: bar.width * scale, height: bar.height * scale, displayValue: bar.text,
            fontSize: 18 * scale, textMargin: 4 * scale, margin: 14 * scale, lineColor: bar.color, background: '#ffffff', font: 'Anuphan, monospace',
        };
    }

    // คืน false = รหัสผิดหลักของรูปแบบนั้น (ผืนภาพไม่ถูกแตะ)
    function drawBar(canvas, value, format, bar, scale) {
        const code = document.createElement('canvas');
        let valid = true;
        global.TPQrLibs.JsBarcode(code, value, Object.assign(barOptions(format, bar, scale), { valid: (ok) => { valid = ok; } }));
        if (! valid) return false;
        const label = String(bar.label || '').trim(), top = label ? 34 * scale : 0;
        canvas.width = code.width; canvas.height = code.height + top;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(code, 0, top);
        if (label) {
            let px = 20 * scale;
            ctx.fillStyle = bar.color; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            do { ctx.font = '600 ' + px + 'px Anuphan, sans-serif'; px -= scale; } while (px > 9 * scale && ctx.measureText(label).width > canvas.width - 20 * scale);
            ctx.fillText(label, canvas.width / 2, top / 2 + 6 * scale);
        }

        return true;
    }

    /* ── ค่าเริ่มต้นของการแต่ง (ใช้ร่วมกันทุกหน้า) ─────────────── */

    const STYLE = { body: 'liquid', frame: 'rounded', ball: 'circle', fill: 'solid', c1: '#0d1b3d', c2: '#0d1b3d', angle: 45, eye: null, eyeball: null, bg: '#ffffff', clear: false, logo: 'none', logoData: null, logoSize: 22, plate: 'circle', ec: 'auto' };
    const CARD = { layout: 'qr', frame: 'pill', poster: 'royal', cta: 'สแกนเลย', headline: '', name: '', price: '', shop: '', color: '#0d1b3d', image: true };
    const BAR = { color: '#141a2b', height: 80, width: 2, text: true, label: '' };

    global.QrArt = { STYLE, CARD, BAR, matrix, resolveEc, drawQr, svg, health, prepare, sizeOf, toBlob, contrast, inkOn, loadImage, barOptions, drawBar, ICONS };
})(window);
