/**
 * ป้ายไวนิลหน้าร้าน (100×50 · 200×80 · 300×100 ซม.) — วาดบน canvas ในเบราว์เซอร์ แล้วทำ PDF ขนาดจริงหรือ JPG
 *
 * ผัง สี ข้อความ และภาพ ตรงกับต้นแบบ docs/promo/vinyl-partner-shop/build.py ทุกค่า (หน่วยเป็นมิลลิเมตร)
 * แก้ผังที่ไหน ให้แก้อีกที่ด้วย
 *
 * ต้องโหลด vendor/qr-libs.js · member/qr-art.js · member/card-export.js · member/business-card-print.js ก่อน
 */
(function (global) {
    'use strict';

    const MM_PER_INCH = 25.4;
    const PT = 72 / MM_PER_INCH;
    const STRIP_PX = 4e6;          // PDF วาดทีละแถบ ให้มือถือแรมน้อยทำป้าย 3 เมตรได้
    const SAFE_PX = 16e6;          // เพดาน canvas ผืนเดียวของ iPhone
    const FONT = '"Anuphan", sans-serif';

    const NAVY = '#0C1A33';
    const CREAM = '#FDF9EE';
    const GOLD = '#CFA349';
    const SUFFIX = ' เข้าร่วมกับ';
    const HEAD = ['สั่งออนไลน์ ', 'ส่งถึงบ้าน'];
    const CAPTION = ['สแกนสั่ง', 'ร้านนี้'];
    const FOOT = ['thaiprompt.online', 'LINE @471wvwud'];
    const RIDER_RATIO = 949 / 1511;

    // ป้าย 1 ม.: build.py ตั้ง head ไว้ 56 แต่ภาพต้นแบบออกมา 42 (ย่อก่อนฟอนต์โหลดเสร็จ) ใช้ค่าที่เห็นจริง ไม่ให้ชนมือไรเดอร์
    const SIZES = [
        { id: '100x50', label: '100 × 50 ซม.', hint: 'น้องพร้อม · โลโก้ · QR · ไรเดอร์', w: 1000, h: 500, dpi: 120, foot: 62, ph: 462, edge: 14, col: [296, 704], logo: 370, chip: 30, head: 42, qr: 100, row: true, cap: 39, kanok: 120 },
        { id: '200x80', label: '200 × 80 ซม.', hint: 'น้องพร้อม · โลโก้ · QR · ไรเดอร์', w: 2000, h: 800, dpi: 100, foot: 92, ph: 752, edge: 18, col: [488, 1512], logo: 700, chip: 48, head: 88, qr: 168, row: true, cap: 68, kanok: 190 },
        { id: '300x100', label: '300 × 100 ซม.', hint: 'น้องพร้อม · โลโก้ · QR ใหญ่ · ไรเดอร์', w: 3000, h: 1000, dpi: 72, foot: 112, ph: 942, edge: 30, col: [600, 1900], logo: 1180, chip: 82, head: 132, qr: 356, row: false, cap: 64, kanok: 250 },
    ];

    /* ── ของที่ต้องโหลดก่อนวาด ─────────────────────────────── */

    function loadImage(src) {
        return new Promise((ok, no) => {
            const img = new Image();
            img.onload = () => ok(img);
            img.onerror = () => no(new Error('โหลดภาพไม่สำเร็จ'));
            img.src = src;
        });
    }

    // โลโก้วาดจากเส้นเวกเตอร์ของไฟล์ SVG โดยตรง ขยายกี่เมตรก็คม (drawImage ของบางเบราว์เซอร์แตกเมื่อขยาย)
    async function loadLogo(src) {
        const res = await fetch(src);
        if (! res.ok) throw new Error('โหลดโลโก้ไม่สำเร็จ');
        const svg = new DOMParser().parseFromString(await res.text(), 'image/svg+xml');
        const box = svg.documentElement.getAttribute('viewBox').split(/\s+/).map(Number);
        const grads = {};
        svg.querySelectorAll('linearGradient').forEach((g) => {
            grads[g.getAttribute('id')] = {
                at: ['x1', 'y1', 'x2', 'y2'].map((a) => Number(g.getAttribute(a))),
                stops: Array.from(g.querySelectorAll('stop'), (s) => [Number(s.getAttribute('offset')), s.getAttribute('stop-color')]),
            };
        });
        const paths = Array.from(svg.querySelectorAll('path'), (p) => {
            const fill = p.getAttribute('fill');
            const ref = /^url\(#(.+)\)$/.exec(fill);

            return { d: new Path2D(p.getAttribute('d')), color: ref ? null : fill, grad: ref ? grads[ref[1]] : null };
        });

        return { w: box[2], h: box[3], paths };
    }

    function loadFonts(sample) {
        if (! document.fonts || ! document.fonts.load) return Promise.resolve();

        return Promise.race([
            Promise.allSettled([500, 600, 700].map((w) => document.fonts.load(w + ' 40px "Anuphan"', sample))),
            new Promise((r) => setTimeout(r, 6000)),
        ]);
    }

    async function loadAssets(urls, names) {
        const [nongprom, rider, kanok, logo] = await Promise.all([
            loadImage(urls.nongprom), loadImage(urls.rider), loadImage(urls.kanok), loadLogo(urls.logo),
            loadFonts(names + SUFFIX + HEAD.join('') + CAPTION.join('') + FOOT.join('')),
        ]);

        return { nongprom, rider, kanok, logo };
    }

    /* ── ตัวช่วยวาด (หน่วยมิลลิเมตร) ─────────────────────────── */

    function font(ctx, weight, size) {
        ctx.font = weight + ' ' + size + 'px ' + FONT;
    }

    function width(ctx, weight, size, text) {
        font(ctx, weight, size);

        return ctx.measureText(text).width;
    }

    // เส้นฐานของข้อความในบรรทัดสูง line เริ่มที่ top — คิดแบบเดียวกับ CSS ของต้นแบบ
    function baseline(ctx, top, line, size) {
        const m = ctx.measureText('Hg');
        const a = m.fontBoundingBoxAscent || size;
        const d = m.fontBoundingBoxDescent || size * 0.35;

        return top + (line - a - d) / 2 + a;
    }

    function write(ctx, text, x, top, line, weight, size, color) {
        font(ctx, weight, size);
        ctx.fillStyle = color;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'alphabetic';
        ctx.fillText(text, x, baseline(ctx, top, line, size));
    }

    function roundRect(ctx, x, y, w, h, r) {
        const k = Math.max(0, Math.min(r, w / 2, h / 2));
        ctx.beginPath();
        ctx.moveTo(x + k, y);
        ctx.arcTo(x + w, y, x + w, y + h, k);
        ctx.arcTo(x + w, y + h, x, y + h, k);
        ctx.arcTo(x, y + h, x, y, k);
        ctx.arcTo(x, y, x + w, y, k);
        ctx.closePath();
    }

    /* ── พื้นหลัง ──────────────────────────────────────────── */

    function background(ctx, s) {
        const base = ctx.createLinearGradient(0, 0, 0, s.h);
        base.addColorStop(0, NAVY);
        base.addColorStop(0.6, '#10223F');
        base.addColorStop(1, '#0A1530');
        ctx.fillStyle = base;
        ctx.fillRect(0, 0, s.w, s.h);

        ctx.save();
        ctx.translate(s.w * 0.5, s.h * 0.4);
        ctx.scale(s.w * 0.46, s.h * 0.8);
        const glow = ctx.createRadialGradient(0, 0, 0, 0, 0, 1);
        glow.addColorStop(0, '#2A4274');
        glow.addColorStop(1, 'rgba(42, 66, 116, 0)');
        ctx.fillStyle = glow;
        ctx.fillRect(-1.5, -1, 3, 2);
        ctx.restore();

        // ลายเปลวทองพาดจากซ้ายล่างขึ้นขวาบน
        const p = (x, y) => [x * s.w, y * s.h];
        const flame = (start, curves, color) => {
            ctx.beginPath();
            ctx.moveTo(...p(...start));
            curves.forEach((c) => ctx.bezierCurveTo(...p(c[0], c[1]), ...p(c[2], c[3]), ...p(c[4], c[5])));
            ctx.closePath();
            ctx.fillStyle = color;
            ctx.fill();
        };
        flame([0, 0.80], [
            [0.22, 0.66, 0.40, 0.93, 0.62, 0.66], [0.84, 0.39, 0.90, 0.20, 1, 0.22],
            [0.86, 0.36, 0.78, 0.74, 0.60, 0.82], [0.42, 0.90, 0.20, 0.80, 0, 0.80],
        ], 'rgba(207, 163, 73, .17)');
        flame([0, 0.93], [
            [0.24, 0.84, 0.48, 1.02, 0.70, 0.80], [0.92, 0.58, 0.92, 0.48, 1, 0.46],
            [0.90, 0.62, 0.82, 0.90, 0.66, 0.96], [0.50, 1.02, 0.22, 0.90, 0, 0.93],
        ], 'rgba(233, 200, 115, .13)');
    }

    function kanok(ctx, s, img) {
        const w = s.kanok;
        const h = w * img.naturalHeight / img.naturalWidth;
        ctx.save();
        ctx.globalAlpha = 0.92;
        ctx.drawImage(img, s.w - w, 0, w, h);
        ctx.translate(w, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(img, 0, 0, w, h);
        ctx.restore();
    }

    /* ── คนบนป้าย ───────────────────────────────────────────── */

    // วงแสงรีไล่จางจากกลางกรอบ (เท่ากับ radial-gradient closest-side ของต้นแบบ)
    function glow(ctx, x, y, w, h) {
        ctx.save();
        ctx.translate(x + w / 2, y + h / 2);
        ctx.scale(w / 2, h / 2);
        const g = ctx.createRadialGradient(0, 0, 0, 0, 0, 1);
        g.addColorStop(0, 'rgba(150, 176, 240, .42)');
        g.addColorStop(0.62, 'rgba(233, 201, 120, .13)');
        g.addColorStop(1, 'rgba(233, 201, 120, 0)');
        ctx.fillStyle = g;
        ctx.fillRect(-1, -1, 2, 2);
        ctx.restore();
    }

    // น้องพร้อมอยู่ซ้าย ยกขึ้นให้โคมพ้นแถบทอง (ปลายภาพยังซ่อนใต้แถบ) · ไรเดอร์อยู่ขวา
    function people(ctx, s, assets) {
        const lift = s.foot * 0.9;
        const nh = Math.round(s.h - lift - s.h * 0.025);
        const nw = nh * assets.nongprom.naturalWidth / assets.nongprom.naturalHeight;
        const top = s.h - Math.round(lift) - nh;
        // แสงนุ่มหลังน้องพร้อม: ผมและชุดสีเข้มจะได้ไม่กลืนกับพื้นกรมท่า
        glow(ctx, s.edge - nw * 0.3, top, nw * 1.6, nh);
        ctx.drawImage(assets.nongprom, s.edge, top, nw, nh);

        const rw = s.ph * assets.rider.naturalWidth / assets.rider.naturalHeight;
        ctx.drawImage(assets.rider, s.w - s.edge - rw, s.h - s.ph, rw, s.ph);
    }

    /* ── ของในคอลัมน์ — ทุกชิ้นบอกความสูง แล้ววาดตอนรู้ตำแหน่ง ───────── */

    // ป้าย "ชื่อร้าน เข้าร่วมกับ" — ชื่อยาวย่อตัวอักษรเอง
    function chipItem(ctx, s, name, max) {
        let f = s.chip;
        const full = (t, size) => width(ctx, 600, size, t) + 1.71 * size;
        while (f > 8 && full(name + SUFFIX, f) > max) f -= 1;
        let text = name + SUFFIX;
        if (full(text, f) > max) {
            const chars = Array.from(name);
            while (chars.length > 1 && full(chars.join('') + '…' + SUFFIX, f) > max) chars.pop();
            text = chars.join('').trimEnd() + '…' + SUFFIX;
        }
        const w = full(text, f);
        const h = 1.66 * f;
        const line = 0.055 * f;

        return {
            h,
            draw(cx, top) {
                const x = cx - w / 2;
                ctx.strokeStyle = GOLD;
                ctx.lineWidth = line;
                roundRect(ctx, x + line / 2, top + line / 2, w - line, h - line, h);
                ctx.stroke();
                write(ctx, text, x + line + 0.8 * f, top + line + 0.02 * f, 1.45 * f, 600, f, '#E9C873');
            },
        };
    }

    function logoItem(ctx, s, logo) {
        const w = s.logo;
        const inner = w * logo.h / logo.w;
        const margin = s.h * 0.006;

        return {
            h: inner + margin * 2,
            draw(cx, top) {
                ctx.save();
                ctx.translate(cx - w / 2, top + margin);
                ctx.scale(w / logo.w, w / logo.w);
                logo.paths.forEach((p) => {
                    if (p.grad) {
                        const g = ctx.createLinearGradient(...p.grad.at);
                        p.grad.stops.forEach((stop) => g.addColorStop(...stop));
                        ctx.fillStyle = g;
                    } else {
                        ctx.fillStyle = p.color;
                    }
                    ctx.fill(p.d, 'evenodd');
                });
                ctx.restore();
            },
        };
    }

    function headItem(ctx, s, max) {
        let f = s.head;
        while (f > 8 && width(ctx, 700, f, HEAD.join('')) > max) f -= 1;
        const total = width(ctx, 700, f, HEAD.join(''));
        const first = width(ctx, 700, f, HEAD[0]);
        const h = 1.38 * f;

        return {
            h,
            draw(cx, top) {
                const x = cx - total / 2;
                write(ctx, HEAD[0], x, top, h, 700, f, CREAM);
                write(ctx, HEAD[1], x + first, top, h, 700, f, '#F4CF73');
            },
        };
    }

    // กรอบ QR: ป้ายเล็ก/กลาง = ข้อความอยู่ข้าง QR · ป้าย 3 ม. = ข้อความอยู่ใต้ QR
    function qrItem(ctx, s, url, k, offset) {
        const q = s.qr;
        const b = s.cap;
        const lh = 1.3 * b;
        const pad = q * 0.075;
        const line = q * 0.022;
        const edge = pad + line;
        const tw = Math.max(...CAPTION.map((t) => width(ctx, 700, b, t)));
        const gap = q * (s.row ? 0.13 : 0.03);
        const w = 2 * edge + (s.row ? q + gap + tw + 0.25 * b : Math.max(q, tw));
        const h = 2 * edge + (s.row ? Math.max(q, 2 * lh) : q + gap + 2 * lh);

        return {
            h,
            draw(cx, top) {
                const x = cx - w / 2;
                const r = q * 0.11;
                ctx.fillStyle = GOLD;
                roundRect(ctx, x, top, w, h, r);
                ctx.fill();
                ctx.fillStyle = CREAM;
                roundRect(ctx, x + line, top + line, w - 2 * line, h - 2 * line, r - line);
                ctx.fill();

                const qx = s.row ? x + edge : cx - q / 2;
                const qy = s.row ? top + (h - q) / 2 : top + edge;
                const from = s.row ? top + (h - 2 * lh) / 2 : qy + q + gap;
                CAPTION.forEach((t, i) => {
                    const tx = s.row ? qx + q + gap : cx - width(ctx, 700, b, t) / 2;
                    write(ctx, t, tx, from + i * lh, lh, 700, b, NAVY);
                });
                drawQr(ctx, url, qx, qy, q, k, offset);
            },
        };
    }

    // QR วาดเป็นพิกเซลเต็มช่อง ขอบคมทุกขนาด
    function drawQr(ctx, url, x, y, size, k, offset) {
        const m = global.QrArt.matrix(url, 'Q');
        const left = x * k;
        const top = y * k;
        const cell = size * k / m.n;
        ctx.save();
        ctx.setTransform(1, 0, 0, 1, 0, -offset);
        ctx.fillStyle = NAVY;
        for (let r = 0; r < m.n; r++) {
            const y0 = Math.round(top + r * cell);
            const y1 = Math.round(top + (r + 1) * cell);
            for (let c = 0; c < m.n; c++) {
                if (! m.dark(r, c)) continue;
                let e = c;
                while (e + 1 < m.n && m.dark(r, e + 1)) e++;
                const x0 = Math.round(left + c * cell);
                ctx.fillRect(x0, y0, Math.round(left + (e + 1) * cell) - x0, y1 - y0);
                c = e;
            }
        }
        ctx.restore();
    }

    // เรียงของในคอลัมน์ให้อยู่กึ่งกลางความสูง คืน [ขอบบน, ขอบล่าง]
    function stack(items, cx, top, height, gap) {
        const total = items.reduce((sum, it) => sum + it.h, gap * (items.length - 1));
        let y = top + (height - total) / 2;
        const from = y;
        items.forEach((it) => { it.draw(cx, y); y += it.h + gap; });

        return [from, y - gap];
    }

    function columns(ctx, s, data, assets, k, offset) {
        const [x0, x1] = s.col;
        const max = x1 - x0;
        const gap = s.h * 0.012;
        const tall = s.h - s.foot;
        const text = [chipItem(ctx, s, data.name, max), logoItem(ctx, s, assets.logo), headItem(ctx, s, max)];
        const qr = qrItem(ctx, s, data.url, k, offset);

        if (s.row) {
            const pad = s.h * 0.03;    // ดันลง ให้ขอบบนเหลือที่ตอกตาไก่
            const [top, bottom] = stack(text.concat(qr), (x0 + x1) / 2, pad, tall - pad, gap);

            return { top, bottom };
        }
        const a = stack(text, (x0 + x1) / 2, 0, tall, gap);
        const right = s.w - s.edge - s.ph * RIDER_RATIO;
        const b = stack([qr], x1 + 20 + Math.round(right - x1 - 20) / 2, 0, tall, gap);

        return { top: Math.min(a[0], b[0]), bottom: Math.max(a[1], b[1]) };
    }

    function footer(ctx, s) {
        const y = s.h - s.foot;
        const border = s.foot * 0.06;
        const g = s.foot * 0.42;
        const gold = ctx.createLinearGradient(0, 0, s.w, 0);
        gold.addColorStop(0, '#B9862F');
        gold.addColorStop(0.3, '#F0CF7C');
        gold.addColorStop(0.7, '#E4B95C');
        gold.addColorStop(1, '#B9862F');
        ctx.fillStyle = gold;
        ctx.fillRect(0, y, s.w, s.foot);
        ctx.fillStyle = '#FFF1C4';
        ctx.fillRect(0, y, s.w, border);

        const size = g * 1.14;
        const dot = g * 0.28;
        const gap = g * 1.2;
        const wa = width(ctx, 700, size, FOOT[0]);
        const wb = width(ctx, 700, size, FOOT[1]);
        const x = (s.w - wa - wb - dot - gap * 2) / 2;
        const mid = y + border + (s.foot - border) / 2;
        write(ctx, FOOT[0], x, mid - size / 2, size, 700, size, NAVY);
        write(ctx, FOOT[1], x + wa + dot + gap * 2, mid - size / 2, size, 700, size, NAVY);
        ctx.beginPath();
        ctx.arc(x + wa + gap + dot / 2, mid, dot / 2, 0, Math.PI * 2);
        ctx.fillStyle = NAVY;
        ctx.fill();
    }

    /**
     * วาดป้ายทั้งใบ
     *
     * @param {number} k พิกเซลต่อมิลลิเมตร
     * @param {number} offset แถวพิกเซลแรกที่ผืนนี้แสดง (ใช้ตอนวาดทีละแถบ)
     * @return {{top: number, bottom: number}} ขอบบน-ล่างของข้อความและ QR หน่วยมิลลิเมตร
     */
    function draw(ctx, s, data, assets, k, offset) {
        ctx.setTransform(k, 0, 0, k, 0, -(offset || 0));
        ctx.imageSmoothingQuality = 'high';
        background(ctx, s);
        kanok(ctx, s, assets.kanok);
        people(ctx, s, assets);
        const bounds = columns(ctx, s, data, assets, k, offset || 0);
        footer(ctx, s);

        return bounds;
    }

    /* ── ไฟล์ ─────────────────────────────────────────────── */

    function geometry(s, dpi) {
        const W = Math.round(s.w / MM_PER_INCH * dpi);
        const k = W / s.w;

        return { W, H: Math.round(s.h * k), k };
    }

    function canvasOf(w, h) {
        const c = document.createElement('canvas');
        c.width = w;
        c.height = h;
        if (! c.getContext('2d', { alpha: false })) throw new Error('เครื่องนี้สร้างภาพขนาดนี้ไม่ได้');

        return c;
    }

    // เบราว์เซอร์มือถือบางรุ่นสร้างผืนใหญ่ได้แต่วาดไม่ติด ต้องลองจุดมุมจริง
    function canHold(w, h) {
        try {
            const c = canvasOf(w, h);
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(w - 1, h - 1, 1, 1);
            const ok = ctx.getImageData(w - 1, h - 1, 1, 1).data[0] === 255;
            c.width = c.height = 0;

            return ok;
        } catch (e) {
            return false;
        }
    }

    function jpegBytes(canvas) {
        return new Promise((ok, no) => {
            canvas.toBlob((b) => (b ? b.arrayBuffer().then((a) => ok(new Uint8Array(a)), no) : no(new Error('สร้างรูปไม่สำเร็จ'))), 'image/jpeg', 0.95);
        });
    }

    // เขียนความละเอียด (dpi) ลงหัวไฟล์ JPG ร้านพิมพ์เปิดแล้วเห็นขนาดจริง
    function setDpi(bytes, dpi) {
        if (bytes[2] === 0xFF && bytes[3] === 0xE0 && bytes[6] === 0x4A && bytes[7] === 0x46) {
            bytes[13] = 1;
            bytes[14] = bytes[16] = dpi >> 8;
            bytes[15] = bytes[17] = dpi & 255;
        }

        return bytes;
    }

    const breathe = () => new Promise((r) => setTimeout(r, 30));
    const num = (v) => String(Math.round(v * 1000) / 1000);

    async function pdf(s, data, assets) {
        const { W, H, k } = geometry(s, s.dpi);
        const strip = Math.floor(STRIP_PX / W);
        const images = [];
        const rows = [];
        for (let y = 0; y < H; y += strip) {
            // ซ้อนแถบถัดไป 2 พิกเซล ไม่ให้เห็นเส้นขาวตรงรอยต่อ
            const hs = Math.min(strip + 2, H - y);
            const c = canvasOf(W, hs);
            draw(c.getContext('2d'), s, data, assets, k, y);
            images.push({ w: W, h: hs, bytes: await jpegBytes(c) });
            rows.push([y, hs]);
            c.width = c.height = 0;
            await breathe();
        }
        const content = rows.map(([y, hs], i) => 'q ' + [s.w * PT, 0, 0, hs / H * s.h * PT, 0, (H - y - hs) / H * s.h * PT].map(num).join(' ') + ' cm /I' + i + ' Do Q\n').join('');

        return global.TpBusinessCardPrint.build(images, [{ w: s.w, h: s.h, image: 0, list: images.map((_, i) => i), content }]);
    }

    async function jpg(s, data, assets) {
        let dpi = s.dpi;
        let g = geometry(s, dpi);
        if (! canHold(g.W, g.H)) {
            dpi = Math.floor(s.dpi * Math.sqrt(SAFE_PX / (g.W * g.H)));
            g = geometry(s, dpi);
        }
        const c = canvasOf(g.W, g.H);
        draw(c.getContext('2d'), s, data, assets, g.k, 0);
        const bytes = setDpi(await jpegBytes(c), dpi);
        c.width = c.height = 0;

        return { blob: new Blob([bytes], { type: 'image/jpeg' }), dpi };
    }

    function fileName(name, s, ext) {
        const safe = Array.from(String(name).replace(/[\\/:*?"<>|\u0000-\u001f]+/g, ' ').trim().replace(/\s+/g, '-')).slice(0, 60).join('');

        return 'ป้ายไวนิล-' + (safe || 'ร้าน') + '-' + s.id + 'cm.' + ext;
    }

    /* ── หน้าเว็บ (Alpine) ─────────────────────────────────── */

    function banner() {
        const cfg = JSON.parse(document.getElementById('vinyl-config').textContent);
        let assets = null;

        return Object.assign(global.TpCardExport(), {
            shops: cfg.shops,
            sizes: SIZES,
            shop: cfg.pick || 0,
            size: SIZES[0].id,
            loading: true,
            failed: false,
            note: '',

            init() { this.$nextTick(() => this.start()); },

            async start() {
                this.loading = true;
                this.failed = false;
                try {
                    assets = await loadAssets(cfg.assets, this.shops.map((x) => x.name).join(''));
                    this.loading = false;
                    this.paint();
                } catch (e) {
                    this.loading = false;
                    this.failed = true;
                }
            },

            current() { return this.shops[this.shop]; },
            meta() { return this.sizes.find((x) => x.id === this.size); },

            paint() {
                const canvas = this.$refs.preview;
                if (! assets || ! canvas) return;
                const s = this.meta();
                const g = geometry(s, 1600 / s.w * MM_PER_INCH);
                canvas.width = g.W;
                canvas.height = g.H;
                draw(canvas.getContext('2d'), s, this.current(), assets, g.k, 0);
            },

            pickShop(i) { this.shop = i; this.note = ''; this.paint(); },
            pickSize(id) { this.size = id; this.note = ''; this.paint(); },

            download(kind) {
                const shop = this.current();
                const s = this.meta();
                if (! assets || ! shop.live) return;
                this.note = '';

                return this.make(kind, async () => {
                    if (kind === 'pdf') {
                        return { blob: await pdf(s, shop, assets), name: fileName(shop.name, s, 'pdf'), label: 'ไฟล์ PDF' };
                    }
                    const out = await jpg(s, shop, assets);
                    if (out.dpi < s.dpi) {
                        this.note = 'เครื่องนี้ทำ JPG ได้ละเอียด ' + out.dpi + ' dpi (ปกติ ' + s.dpi + ') ถ้าร้านพิมพ์รับ PDF ให้ใช้ PDF จะคมกว่า';
                    }

                    return { blob: out.blob, name: fileName(shop.name, s, 'jpg'), label: 'รูป JPG' };
                });
            },
        });
    }

    global.TpVinylBanner = { SIZES, loadAssets, draw, pdf, jpg, fileName, geometry };
    document.addEventListener('alpine:init', () => global.Alpine.data('vinylBanner', banner));
})(window);
