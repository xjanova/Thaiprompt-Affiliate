/**
 * ตัววาดบัตรแนะนำตัวของสมาชิก (นามบัตรอิเล็กทรอนิกส์) — ใช้ตัวเดียวทั้งตัวอย่างบนจอ รูปดาวน์โหลด และไฟล์พิมพ์
 *
 * วาดในเบราว์เซอร์ด้วย canvas เพราะเบราว์เซอร์จัดสระ/วรรณยุกต์ไทยซ้อนได้ถูก (GD ฝั่งเซิร์ฟเวอร์จัดไม่ได้)
 * ค่าการจัดวางทั้งหมดมาจาก config/business_cards.php หน่วยเป็นมิลลิเมตร จุด (0,0) = มุมบนซ้ายของขอบตัด
 *
 * data ที่ส่งเข้ามามีเฉพาะช่องที่สมาชิกเปิดไว้ (เซิร์ฟเวอร์ตัดช่องที่ปิดออกแล้ว) ตัววาดไม่รู้จักค่าที่ปิด
 */
(function (global) {
    'use strict';

    const TRIM_W = 90;
    const TRIM_H = 54;
    const BLEED = 3;
    const SAMPLE = 'กั๊ญี่ปู่ Ag';

    // ไอคอนเส้น 24×24 ของช่องข้อมูลติดต่อ
    const ICONS = {
        phone: 'M6.6 3.5l2.6.6 1.4 3.6-1.8 1.6a13 13 0 0 0 5.9 5.9l1.6-1.8 3.6 1.4.6 2.6c.1.9-.6 1.8-1.6 1.8C10.6 19.2 4.8 13.4 4.8 5.1c0-1 .9-1.7 1.8-1.6z',
        line: 'M12 4c5 0 9 3.1 9 7s-4 7-9 7c-.8 0-1.5-.1-2.2-.2L5.5 20.5l.7-3.7C4.2 15.5 3 13.4 3 11c0-3.9 4-7 9-7z',
        email: 'M3.5 6h17v12.5h-17z M3.5 6.8l8.5 6.4 8.5-6.4',
        code: 'M3.5 5.5h17v13h-17z M8.5 9.3a1.9 1.9 0 1 0 .01 0 M5.8 15.7c.4-1.5 1.4-2.3 2.7-2.3s2.3.8 2.7 2.3 M14 10h4 M14 13.5h4',
        province: 'M12 21s6.5-6 6.5-11a6.5 6.5 0 1 0-13 0c0 5 6.5 11 6.5 11z M12 7.7a2.3 2.3 0 1 0 .01 0',
    };
    const CONTACT_ORDER = ['phone', 'line', 'email', 'code', 'province'];

    /* ── โหลดทรัพยากร ─────────────────────────────────────── */

    const imageCache = new Map();

    function loadImage(src) {
        if (! imageCache.has(src)) {
            const job = new Promise((resolve, reject) => {
                const img = new Image();
                img.onload = () => resolve(img);
                img.onerror = () => reject(new Error('โหลดรูปไม่สำเร็จ'));
                img.src = src;
            });
            // รูปที่โหลดพลาดต้องลองใหม่ได้ในรอบหน้า
            job.catch(() => imageCache.delete(src));
            imageCache.set(src, job);
        }

        return imageCache.get(src);
    }

    async function loadFonts(design) {
        if (! document.fonts || ! document.fonts.load) return;
        const f = design.fonts;
        const jobs = [
            document.fonts.load(f.headWeight + ' 32px "' + f.head + '"', SAMPLE),
            document.fonts.load('400 32px "' + f.body + '"', SAMPLE),
            document.fonts.load('600 32px "' + f.body + '"', SAMPLE),
        ];
        // เน็ตช้าหรือฟอนต์โหลดไม่ได้ → ใช้ฟอนต์สำรองของเครื่องแทน ไม่ให้หน้าค้าง
        await Promise.race([Promise.allSettled(jobs), new Promise((r) => setTimeout(r, 6000))]);
    }

    /* ── เครื่องมือวาด ─────────────────────────────────────── */

    function hexToRgb(hex) {
        const n = parseInt(hex.slice(1), 16);
        return [n >> 16, (n >> 8) & 255, n & 255];
    }

    function mix(hex, target, amount) {
        const a = hexToRgb(hex);
        const b = hexToRgb(target);
        return 'rgb(' + a.map((v, i) => Math.round(v + (b[i] - v) * amount)).join(',') + ')';
    }

    function goldStroke(ctx, accent, x, y, w, h) {
        const g = ctx.createLinearGradient(x, y, x + w, y + h);
        g.addColorStop(0, mix(accent, '#ffffff', 0.35));
        g.addColorStop(0.45, accent);
        g.addColorStop(0.75, mix(accent, '#000000', 0.22));
        g.addColorStop(1, mix(accent, '#ffffff', 0.25));
        return g;
    }

    function polygon(ctx, points, radius) {
        const n = points.length;
        const mid = (a, b) => [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
        const start = mid(points[n - 1], points[0]);
        ctx.moveTo(start[0], start[1]);
        for (let i = 0; i < n; i++) {
            const next = points[(i + 1) % n];
            const end = mid(points[i], next);
            ctx.arcTo(points[i][0], points[i][1], end[0], end[1], radius);
            ctx.lineTo(end[0], end[1]);
        }
        ctx.closePath();
    }

    /** เส้นขอบรูปสมาชิกตามทรงของแต่ละแบบ (หน่วยพิกเซลแล้ว) */
    function photoPath(ctx, shape, x, y, w, h) {
        ctx.beginPath();
        if (shape === 'circle') {
            ctx.arc(x + w / 2, y + h / 2, Math.min(w, h) / 2, 0, Math.PI * 2);
        } else if (shape === 'arch') {
            const r = w / 2;
            const c = w * 0.08;
            ctx.moveTo(x, y + r);
            ctx.arc(x + r, y + r, r, Math.PI, 0);
            ctx.lineTo(x + w, y + h - c);
            ctx.arcTo(x + w, y + h, x + w - c, y + h, c);
            ctx.lineTo(x + c, y + h);
            ctx.arcTo(x, y + h, x, y + h - c, c);
            ctx.closePath();
        } else if (shape === 'hex') {
            polygon(ctx, [[x + w / 2, y], [x + w, y + h * 0.25], [x + w, y + h * 0.75], [x + w / 2, y + h], [x, y + h * 0.75], [x, y + h * 0.25]], w * 0.07);
        } else if (shape === 'diamond') {
            polygon(ctx, [[x + w / 2, y], [x + w, y + h / 2], [x + w / 2, y + h], [x, y + h / 2]], w * 0.12);
        } else if (shape === 'chamfer') {
            const c = w * 0.2;
            polygon(ctx, [[x + c, y], [x + w, y], [x + w, y + h - c], [x + w - c, y + h], [x, y + h], [x, y + c]], w * 0.02);
        } else if (shape === 'panel') {
            const r = w * 0.32;
            ctx.moveTo(x, y);
            ctx.lineTo(x + w - r, y);
            ctx.arcTo(x + w, y, x + w, y + r, r);
            ctx.lineTo(x + w, y + h - r);
            ctx.arcTo(x + w, y + h, x + w - r, y + h, r);
            ctx.lineTo(x, y + h);
            ctx.closePath();
        } else {
            ctx.roundRect(x, y, w, h, w * 0.12);
        }
    }

    /** วาดรูปเต็มกรอบ crop.z = ซูม, crop.x/y = ตำแหน่งที่เลื่อนรูปในกรอบ (0–1) คืนส่วนที่เลื่อนได้และสเกล */
    function coverDraw(ctx, img, x, y, w, h, crop) {
        const s = Math.max(w / img.naturalWidth, h / img.naturalHeight) * crop.z;
        const dw = img.naturalWidth * s;
        const dh = img.naturalHeight * s;
        ctx.drawImage(img, x + (w - dw) * crop.x, y + (h - dh) * crop.y, dw, dh);

        return { ox: dw - w, oy: dh - h, scale: s };
    }

    /* ── ข้อความไทย ────────────────────────────────────────── */

    function fontOf(weight, size, family) {
        return weight + ' ' + size + 'px "' + family + '", "Sarabun", "Noto Sans Thai", "Leelawadee UI", Tahoma, sans-serif';
    }

    /** ตัดข้อความเป็นชิ้นที่ขึ้นบรรทัดใหม่ได้ — ช่องว่างก่อน คำยาวเกินบรรทัดค่อยตัดตามคำไทย */
    function pieces(text, fits) {
        const out = [];
        text.split(/(\s+)/).filter(Boolean).forEach((token) => {
            if (/^\s+$/.test(token) || fits(token)) {
                out.push(token);
                return;
            }
            let parts;
            if (global.Intl && Intl.Segmenter) {
                parts = [...new Intl.Segmenter('th', { granularity: 'word' }).segment(token)].map((s) => s.segment);
                if (parts.some((p) => ! fits(p))) {
                    parts = [...new Intl.Segmenter('th', { granularity: 'grapheme' }).segment(token)].map((s) => s.segment);
                }
            } else {
                parts = token.match(/[\s\S][\u0E31\u0E34-\u0E3A\u0E47-\u0E4E]*/g) || [token];
            }
            out.push(...parts);
        });
        return out;
    }

    function wrap(ctx, text, maxW) {
        const fits = (t) => ctx.measureText(t).width <= maxW;
        if (fits(text)) return [text];
        const lines = [];
        let line = '';
        pieces(text, fits).forEach((p) => {
            if (line !== '' && ! fits((line + p).trimEnd())) {
                lines.push(line.trimEnd());
                line = p.trimStart();
            } else {
                line += p;
            }
        });
        if (line.trim() !== '') lines.push(line.trimEnd());
        return lines;
    }

    /** ชื่อ: ย่อลงได้ถึง 74% เพื่อให้อยู่บรรทัดเดียว ไม่พอค่อยขึ้นสองบรรทัด */
    function fitLines(ctx, text, weight, family, size, maxW, maxLines, minRatio) {
        for (let s = size; s >= size * 0.74; s -= size * 0.02) {
            ctx.font = fontOf(weight, s, family);
            if (ctx.measureText(text).width <= maxW) return { size: s, lines: [text] };
        }
        for (let s = size * 0.88; s >= size * minRatio; s -= size * 0.02) {
            ctx.font = fontOf(weight, s, family);
            const lines = wrap(ctx, text, maxW);
            if (lines.length <= maxLines && lines.every((l) => ctx.measureText(l).width <= maxW + 0.5)) return { size: s, lines: lines };
        }
        const s = size * minRatio;
        ctx.font = fontOf(weight, s, family);
        return { size: s, lines: wrap(ctx, text, maxW).slice(0, maxLines) };
    }

    function drawTextBlock(ctx, k, design, data, box) {
        const x = box.x * k;
        const w = box.w * k;
        const h = box.h * k;
        const align = box.align || 'left';
        const ax = align === 'center' ? x + w / 2 : (align === 'right' ? x + w : x);
        let scale = 1;
        let name, title, nameLh, titleLh, ruleGap, total;

        for (let i = 0; i < 24; i++) {
            name = fitLines(ctx, data.name || '', design.fonts.headWeight, design.fonts.head, box.size * k * scale, w, 2, 0.5);
            title = data.title ? fitLines(ctx, data.title, 400, design.fonts.body, 2.9 * k * scale, w, 2, 0.66) : null;
            nameLh = name.size * 1.32;
            titleLh = title ? title.size * 1.4 : 0;
            ruleGap = 1.5 * k * scale;
            total = name.lines.length * nameLh + (title ? title.lines.length * titleLh : 0) + ruleGap;
            if (total <= h) break;
            scale *= 0.96;
        }

        let y = box.y * k;
        if (box.valign === 'middle') y += Math.max(0, (h - total) / 2);
        if (box.valign === 'bottom') y += Math.max(0, h - total);

        ctx.textAlign = align;
        ctx.textBaseline = 'alphabetic';
        ctx.fillStyle = design.colors.name;
        ctx.font = fontOf(design.fonts.headWeight, name.size, design.fonts.head);
        name.lines.forEach((l) => { ctx.fillText(l, ax, y + nameLh * 0.77); y += nameLh; });

        if (title) {
            ctx.fillStyle = design.colors.accent;
            ctx.font = fontOf(400, title.size, design.fonts.body);
            title.lines.forEach((l) => { ctx.fillText(l, ax, y + titleLh * 0.74); y += titleLh; });
        }

        const rw = 9 * k;
        const rx = align === 'center' ? ax - rw / 2 : (align === 'right' ? ax - rw : ax);
        ctx.fillStyle = goldStroke(ctx, design.colors.accent, rx, y, rw, 0);
        ctx.fillRect(rx, y + ruleGap * 0.55, rw, 0.28 * k);
    }

    function drawIcon(ctx, key, x, y, size, color) {
        ctx.save();
        ctx.translate(x, y);
        ctx.scale(size / 24, size / 24);
        ctx.strokeStyle = color;
        ctx.lineWidth = 1.9;
        ctx.lineJoin = 'round';
        ctx.lineCap = 'round';
        ctx.stroke(new Path2D(ICONS[key]));
        ctx.restore();
    }

    function drawContacts(ctx, k, design, data, box) {
        const items = CONTACT_ORDER.filter((key) => data[key]).map((key) => ({ key: key, text: key === 'line' ? 'LINE: ' + data[key] : String(data[key]) }));
        if (! items.length) return;

        const w = box.w * k;
        const h = box.h * k;
        const align = box.align || 'left';
        const gap = 2.5 * k;
        let size = 2.5 * k;
        let rows, lh;

        // ย่อขนาดจนทุกแถวลงกล่อง — แถวสองคอลัมน์ที่ข้อความยาวเกินครึ่งจะกินเต็มแถว
        for (let i = 0; i < 30; i++) {
            lh = size * 1.62;
            ctx.font = fontOf(400, size, design.fonts.body);
            items.forEach((it) => { it.w = ctx.measureText(it.text).width + size * 1.55; });
            rows = [];
            let row = null;
            const half = (w - gap) / 2;
            items.forEach((it) => {
                const canPair = box.cols === 2 && row && row.length === 1 && row[0].w <= half && it.w <= half;
                if (canPair) {
                    row.push(it);
                } else {
                    row = [it];
                    rows.push(row);
                }
            });
            const tooWide = items.some((it) => it.w > w);
            if (rows.length * lh <= h && (! tooWide || size <= 1.75 * k)) break;
            size *= 0.965;
        }

        ctx.textBaseline = 'alphabetic';
        ctx.textAlign = 'left';
        let y = box.y * k;
        rows.forEach((row) => {
            const paired = box.cols === 2 && align === 'left';
            const rowW = row.reduce((s, it) => s + Math.min(it.w, w), 0) + gap * (row.length - 1);
            let x = box.x * k;
            if (align === 'center') x += (w - rowW) / 2;
            if (align === 'right') x += w - rowW;
            row.forEach((it, i) => {
                it.w = Math.min(it.w, w);
                const ix = paired && i === 1 ? box.x * k + (w + gap) / 2 : x;
                drawIcon(ctx, it.key, ix, y + lh * 0.5 - size * 0.58, size * 1.12, design.colors.accent);
                ctx.fillStyle = design.colors.sub;
                // อีเมลยาวผิดปกติที่ย่อสุดแล้วยังเกินกล่อง → บีบตามแนวนอนแทนการล้นไปทับ QR
                ctx.fillText(it.text, ix + size * 1.55, y + lh * 0.7, w - size * 1.55);
                x = ix + it.w + gap;
            });
            y += lh;
        });
    }

    /** QR บนแผ่นขาว สแกนติดทั้งจอและกระดาษ */
    function drawQr(ctx, k, design, qr, box) {
        const n = qr.length;
        const tile = Math.round(box.s * k);
        const x = Math.round(box.x * k);
        const y = Math.round(box.y * k);

        ctx.save();
        ctx.shadowColor = design.tone === 'dark' ? 'rgba(0,0,0,.45)' : 'rgba(40,30,10,.22)';
        ctx.shadowBlur = 1.6 * k;
        ctx.shadowOffsetY = 0.5 * k;
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.roundRect(x, y, tile, tile, 1.1 * k);
        ctx.fill();
        ctx.restore();

        // ขอบว่าง 3 โมดูลในแผ่นขาว + ปัดขอบโมดูลลงพิกเซลเต็ม ไม่มีเส้นเทาระหว่างช่อง
        const step = tile / (n + 6);
        const at = (i) => Math.round((i + 3) * step);
        ctx.fillStyle = '#0b1220';
        for (let r = 0; r < n; r++) {
            for (let c = 0; c < n; c++) {
                if (qr[r][c] === '1') ctx.fillRect(x + at(c), y + at(r), at(c + 1) - at(c), at(r + 1) - at(r));
            }
        }

        if (box.caption !== false) {
            ctx.textAlign = 'center';
            ctx.textBaseline = 'alphabetic';
            ctx.fillStyle = design.colors.sub;
            ctx.font = fontOf(600, 2 * k, design.fonts.body);
            ctx.fillText('สแกนเพื่อสมัคร', x + tile / 2, y + tile + 2.8 * k, tile + 4 * k);
        }
    }

    async function drawLogo(ctx, k, design, box, base) {
        const img = await loadImage(base.logos[design.tone]);
        const w = box.w * k;
        ctx.drawImage(img, box.x * k, box.y * k, w, w * img.naturalHeight / img.naturalWidth);
    }

    /** กรอบรูปหลังรวมตำแหน่งที่สมาชิกลากเอง */
    function photoBox(design, layout) {
        const p = design.photo;
        const m = layout && layout.place;

        return m ? Object.assign({}, p, { x: m.x, y: m.y, w: p.w * m.s, h: p.h * m.s }) : p;
    }

    async function drawPhoto(ctx, k, design, data, boxes) {
        const img = await loadImage(data.photo);
        const box = photoBox(design, data.layout);
        const x = box.x * k;
        const y = box.y * k;
        const w = box.w * k;
        const h = box.h * k;

        ctx.save();
        ctx.shadowColor = design.tone === 'dark' ? 'rgba(0,0,0,.5)' : 'rgba(50,38,16,.28)';
        ctx.shadowBlur = 2 * k;
        ctx.shadowOffsetY = 0.7 * k;
        ctx.fillStyle = design.colors.base;
        photoPath(ctx, box.shape, x, y, w, h);
        ctx.fill();
        ctx.restore();

        ctx.save();
        photoPath(ctx, box.shape, x, y, w, h);
        ctx.clip();
        const fit = coverDraw(ctx, img, x, y, w, h, (data.layout && data.layout.crop) || { z: 1, x: 0.5, y: 0.25 });
        ctx.restore();
        // ppi = ความละเอียดจริงของรูปเมื่อพิมพ์ ใช้เตือนเรื่องรูปแตก
        boxes.photo = { x: box.x, y: box.y, w: box.w, h: box.h, ox: fit.ox / k, oy: fit.oy / k, ppi: (k * 25.4) / fit.scale };

        if (box.border) {
            ctx.save();
            photoPath(ctx, box.shape, x, y, w, h);
            ctx.strokeStyle = goldStroke(ctx, design.colors.accent, x, y, w, h);
            ctx.lineWidth = box.border * k;
            ctx.stroke();
            ctx.restore();
        }
    }

    /** ข้อความเพิ่มเติมที่สมาชิกลากวางเอง — สีผูกกับแบบบัตร เปลี่ยนแบบแล้วยังอ่านออก */
    function drawTexts(ctx, k, design, data, side, boxes) {
        ((data.layout && data.layout.texts) || []).forEach((t, i) => {
            if (t.side !== side || ! String(t.t || '').trim()) return;
            const lines = String(t.t).split('\n').slice(0, 3);
            const weight = t.bold ? 600 : 400;
            let size = t.size * k;
            ctx.font = fontOf(weight, size, design.fonts.body);
            let w = Math.max(...lines.map((l) => ctx.measureText(l).width));
            const max = (TRIM_W - 4) * k;
            if (w > max) {
                size *= max / w;
                w = max;
                ctx.font = fontOf(weight, size, design.fonts.body);
            }
            const lh = size * 1.42;
            const h = lh * lines.length;
            // ไม่ให้ข้อความหลุดเข้าเขตตัด ไม่ว่าจะลากไปตรงไหน
            const x = Math.min(Math.max(t.x * k, 2 * k), TRIM_W * k - 2 * k - w);
            const y = Math.min(Math.max(t.y * k, 2 * k), TRIM_H * k - 2 * k - h);
            ctx.textAlign = 'left';
            ctx.textBaseline = 'alphabetic';
            ctx.fillStyle = design.colors[t.color] || design.colors.name;
            lines.forEach((l, n) => ctx.fillText(l, x, y + lh * n + lh * 0.74));
            boxes.texts[i] = { x: x / k, y: y / k, w: w / k, h: h / k };
        });
    }

    function drawScrims(ctx, k, scrims) {
        (scrims || []).forEach((s) => {
            const x = s[0] * k, y = s[1] * k, w = s[2] * k, h = s[3] * k;
            const g = s[6] === 'v' ? ctx.createLinearGradient(0, y, 0, y + h) : ctx.createLinearGradient(x, 0, x + w, 0);
            g.addColorStop(0, s[4]);
            g.addColorStop(1, s[5]);
            ctx.fillStyle = g;
            ctx.fillRect(x, y, w, h);
        });
    }

    /* ── หน้าและหลังบัตร ───────────────────────────────────── */

    async function drawFront(ctx, k, design, data, base, boxes) {
        const L = data.photo ? design : Object.assign({}, design, design.noPhoto || {});
        drawScrims(ctx, k, L.scrims);
        if (data.photo) await drawPhoto(ctx, k, design, data, boxes);
        await drawLogo(ctx, k, design, L.logo, base);
        drawTextBlock(ctx, k, design, data, L.text);
        drawContacts(ctx, k, design, data, L.contacts);
        drawTexts(ctx, k, design, data, 'front', boxes);
        // QR วาดท้ายสุดเสมอ รูปหรือข้อความที่ลากมาทับจะไม่บังจนสแกนไม่ติด
        drawQr(ctx, k, design, data.qr, L.qr);
    }

    async function drawBack(ctx, k, design, data, base, boxes) {
        await drawLogo(ctx, k, design, { x: 9, y: 11, w: 36 }, base);
        const x = 9 * k;
        const w = 41 * k;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'alphabetic';

        let y = 25.5 * k;
        const head = fitLines(ctx, 'ชวนคุณมาเติบโตไปด้วยกัน', design.fonts.headWeight, design.fonts.head, 3.7 * k, w, 2, 0.6);
        ctx.fillStyle = design.colors.name;
        ctx.font = fontOf(design.fonts.headWeight, head.size, design.fonts.head);
        head.lines.forEach((l) => { ctx.fillText(l, x, y + head.size); y += head.size * 1.4; });

        const sub = fitLines(ctx, 'สแกนเพื่อสมัครสมาชิก แนะนำโดย ' + (data.name || ''), 400, design.fonts.body, 2.5 * k, w, 3, 0.7);
        ctx.fillStyle = design.colors.sub;
        ctx.font = fontOf(400, sub.size, design.fonts.body);
        sub.lines.forEach((l) => { ctx.fillText(l, x, y + sub.size * 1.15); y += sub.size * 1.5; });
        if (data.code) {
            ctx.fillStyle = design.colors.accent;
            ctx.font = fontOf(600, 2.5 * k, design.fonts.body);
            ctx.fillText('รหัสผู้แนะนำ ' + data.code, x, y + 3.4 * k, w);
        }
        drawTexts(ctx, k, design, data, 'back', boxes);
        drawQr(ctx, k, design, data.qr, { x: 54, y: 11, s: 27 });
    }

    /**
     * วาดบัตรหนึ่งหน้า คืน canvas ใหม่
     *
     * @param {object} o  design, data, base {logos}, side front|back, dpi, bleed (รวมส่วนเผื่อตัดตกไหม)
     */
    async function render(o) {
        const k = (o.dpi || 300) / 25.4;
        const pad = o.bleed ? BLEED : 0;
        const canvas = document.createElement('canvas');
        canvas.width = Math.round((TRIM_W + pad * 2) * k);
        canvas.height = Math.round((TRIM_H + pad * 2) * k);
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingQuality = 'high';

        const back = o.side === 'back';
        const art = o.design.art[back ? 'back' : 'front'] || o.design.art.front;
        const [img] = await Promise.all([loadImage(art), loadFonts(o.design)]);

        ctx.fillStyle = o.design.colors.base;
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.translate(pad * k, pad * k);
        ctx.drawImage(img, -BLEED * k, -BLEED * k, (TRIM_W + BLEED * 2) * k, (TRIM_H + BLEED * 2) * k);

        const boxes = { photo: null, texts: [] };
        await (back ? drawBack : drawFront)(ctx, k, o.design, o.data, o.base, boxes);
        canvas.boxes = boxes; // ตำแหน่งจริง (มม.) ให้หน้าแก้ไขวางกรอบลากทับ

        return canvas;
    }

    global.TpBusinessCard = {
        render: render, loadImage: loadImage, TRIM_W: TRIM_W, TRIM_H: TRIM_H, BLEED: BLEED,
        // เครื่องมือวาดที่บัตรสมาชิก/ไรเดอร์ (id-card.js) ใช้ร่วมกัน
        kit: { loadImage: loadImage, fontOf: fontOf, goldStroke: goldStroke, coverDraw: coverDraw, drawQr: drawQr, wrap: wrap, hexToRgb: hexToRgb, SAMPLE: SAMPLE },
    };
})(window);
