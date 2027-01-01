/**
 * ตัววาดบัตรสมาชิก (แนวนอน 85.6×54 มม.) และบัตรไรเดอร์ (แนวตั้ง 54×85.6 มม.)
 *
 * ใช้ตัวเดียวทั้งหน้าออกแบบของแอดมิน หน้าบัตรของผู้ใช้ รูปดาวน์โหลด และไฟล์พิมพ์ — ต้องโหลด business-card.js ก่อน
 * ค่าการจัดวางมาจาก config/id_cards.php (มิลลิเมตร) ทับด้วยค่าที่แอดมินปรับ (design.place / show / texts)
 */
(function (global) {
    'use strict';

    const kit = global.TpBusinessCard.kit;
    const BLEED = global.TpBusinessCard.BLEED;
    const HEAD = 'Kanit';
    const BODY = 'Sarabun';
    const MONO = 'IBM Plex Mono';
    // ระยะเส้นฐานของแต่ละฟอนต์เมื่อความสูงบรรทัด = 1.35 เท่าของขนาดอักษร
    const LINE = 1.35;
    const BASE = { [HEAD]: 1.03, [BODY]: 1.09, [MONO]: 1.05 };
    const STAR = 'M12 1.8l3.1 6.6 7.1.9-5.2 5 1.3 7.1L12 17.9l-6.3 3.5L7 14.3l-5.2-5 7.1-.9z';

    async function loadFonts() {
        if (! document.fonts || ! document.fonts.load) return;
        const jobs = [['500', HEAD], ['600', HEAD], ['400', BODY], ['600', MONO]].map((f) => document.fonts.load(f[0] + ' 32px "' + f[1] + '"', kit.SAMPLE));
        // เน็ตช้าหรือฟอนต์โหลดไม่ได้ → ใช้ฟอนต์ของเครื่องแทน ไม่ให้หน้าค้าง
        await Promise.race([Promise.allSettled(jobs), new Promise((r) => setTimeout(r, 6000))]);
    }

    /* ── เครื่องมือวาด ─────────────────────────────────────── */

    function alpha(hex, a) {
        return 'rgba(' + kit.hexToRgb(hex).join(',') + ',' + a + ')';
    }

    /** ตัวอักษรบนพื้นสีนี้ควรเป็นสีเข้มหรือขาว */
    function inkOn(hex) {
        const [r, g, b] = kit.hexToRgb(hex).map((v) => (v /= 255) <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4));
        return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.3 ? '#0A1526' : '#FFFFFF';
    }

    /**
     * ข้อความบรรทัดเดียว ย่อจนพอดีความกว้าง (ไม่เกินครึ่งหนึ่งของขนาดเดิม ที่เหลือบีบตามแนวนอน)
     * คืนกรอบเป็นพิกเซล · track = ช่องไฟ ใช้กับรหัสอักษรละตินเท่านั้น
     */
    function line(ctx, o) {
        let size = o.size;
        const font = (s) => kit.fontOf(o.weight, s, o.family);
        const measure = () => ctx.measureText(o.text).width + (o.track ? o.track * size * (o.text.length - 1) : 0);
        ctx.font = font(size);
        while (measure() > o.max && size > o.size * 0.5) {
            size -= o.size * 0.02;
            ctx.font = font(size);
        }
        const w = Math.min(measure(), o.max);
        const h = o.size * LINE;
        const x = o.align === 'center' ? o.x - w / 2 : o.x;
        const y = o.y + o.size * BASE[o.family] - (o.size - size) * 0.35;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'alphabetic';
        ctx.save();
        ctx.fillStyle = o.color;
        if (o.halo) {
            // เงาฟุ้งสีพื้นรอบตัวอักษร ให้ชื่อยาวที่พาดทับลวดลายสว่างยังอ่านออก
            ctx.shadowColor = o.halo;
            ctx.shadowBlur = o.size * 0.35;
        }
        if (o.track) {
            // วาดทีละตัวแทน letterSpacing เพราะ Safari รุ่นเก่ายังไม่รองรับ
            let cx = x;
            [...o.text].forEach((c) => { ctx.fillText(c, cx, y); cx += ctx.measureText(c).width + o.track * size; });
        } else {
            if (o.halo) ctx.fillText(o.text, x, y, o.max);
            ctx.fillText(o.text, x, y, o.max);
        }
        ctx.restore();

        return { x: x, y: o.y, w: w, h: h };
    }

    /** ความกว้างที่เหลือถึงขอบบัตร กันข้อความล้นเมื่อแอดมินเลื่อนตำแหน่ง */
    function room(spec, el) {
        const W = spec.size.w;
        return Math.max(4, Math.min(el.w * el.s, el.align === 'center' ? Math.min(el.x, W - el.x) * 2 - 4 : W - 3 - el.x));
    }

    const initials = (name) => [...String(name || '?').trim().replace(/^[เแโใไ]/, '')][0] || '?';

    /** ซูมและตำแหน่งรูปในกรอบ ถ้าเจ้าของบัตรยังไม่ได้ปรับ (เผื่อที่เหนือศีรษะ) */
    const CROP = { z: 1, x: 0.5, y: 0.18 };

    async function photo(ctx, k, el, design, data) {
        const x = el.x * k;
        const y = el.y * k;
        const w = el.w * el.s * k;
        const h = el.h * el.s * k;
        const r = el.radius * el.s * k;
        const path = () => { ctx.beginPath(); ctx.roundRect(x, y, w, h, r); };
        // รูปโหลดไม่ได้ = ใช้อักษรย่อแทน บัตรต้องไม่ว่างเปล่า
        const img = data.photo ? await kit.loadImage(data.photo).catch(() => null) : null;

        ctx.save();
        ctx.shadowColor = 'rgba(0,0,0,.35)';
        ctx.shadowBlur = 2 * k;
        ctx.shadowOffsetY = 0.6 * k;
        ctx.fillStyle = design.colors.base;
        path();
        ctx.fill();
        ctx.restore();
        ctx.save();
        path();
        ctx.clip();
        let fit = null;
        if (img) {
            fit = kit.coverDraw(ctx, img, x, y, w, h, data.crop || CROP);
        } else {
            ctx.fillStyle = alpha(design.colors.accent, 0.16);
            ctx.fillRect(x, y, w, h);
            ctx.fillStyle = design.colors.accent;
            ctx.font = kit.fontOf(600, h * 0.42, HEAD);
            ctx.textAlign = 'center';
            ctx.textBaseline = 'alphabetic';
            ctx.fillText(initials(data.name), x + w / 2, y + h * 0.64);
        }
        ctx.restore();
        path();
        ctx.strokeStyle = design.colors.accent;
        ctx.lineWidth = el.border * k;
        ctx.stroke();

        return { x: x, y: y, w: w, h: h, fit: fit };
    }

    function stars(ctx, k, el, count, color) {
        const size = el.size * el.s * k;
        const step = Math.min(size * 1.25, room({ size: { w: 85.6 } }, el) * k / count);
        for (let i = 0; i < count; i++) {
            ctx.save();
            ctx.translate(el.x * k + i * step, el.y * k + size * 0.175);
            ctx.scale(size / 24, size / 24);
            ctx.fillStyle = color;
            ctx.fill(new Path2D(STAR));
            ctx.restore();
        }

        return { x: el.x * k, y: el.y * k, w: step * (count - 1) + size, h: size * LINE };
    }

    async function logo(ctx, k, design, base, x, y, w, tone) {
        const img = await kit.loadImage(base.logos[tone || design.tone]);
        const h = w * img.naturalHeight / img.naturalWidth;
        ctx.drawImage(img, x * k, y * k, w * k, h * k);

        return { x: x * k, y: y * k, w: w * k, h: h * k };
    }

    function pill(ctx, k, el, text, colors, max) {
        const size = el.size * el.s * k;
        ctx.font = kit.fontOf(500, size, HEAD);
        const w = Math.min(ctx.measureText(text).width, max - 8 * k) + 8 * k;
        const h = size * LINE + 1 * k;
        const x = el.x * k - w / 2;
        const y = el.y * k;
        ctx.fillStyle = colors.accent;
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, h / 2);
        ctx.fill();
        line(ctx, { text: text, x: el.x * k, y: y + 0.5 * k, size: size, weight: 500, family: HEAD, color: inkOn(colors.accent), align: 'center', max: w - 8 * k + 1 });

        return { x: x, y: y, w: w, h: h };
    }

    /* ── บาร์โค้ด Code 128 ชุด B ───────────────────────────── */

    const C128 = ('212222222122222221121223121322131222122213122312132212221213221312231212112232122132122231113222123122123221223211221132'
        + '221231213212223112312131311222321122321221312212322112322211212123212321232121111323131123131321112313132113132311211313'
        + '231113231311112133112331132131113123113321133121313121211331231131213113213311213131311123311321331121312113312311332111'
        + '314111221411431111111224111422121124121421141122141221112214112412122114122411142112142211241211221114413111241112134111'
        + '111242121142121241114212124112124211411212421112421211212141214121412121111143111341131141114113114311411113411311113141'
        + '114131311141411131211412211214211232').match(/.{6}/g);

    /** ความกว้างสลับ ดำ-ขาว ของทั้งบาร์โค้ด · มีอักขระนอก ASCII = null */
    function code128(text) {
        if (! /^[\x20-\x7e]{1,24}$/.test(text)) return null;
        const values = [...text].map((c) => c.charCodeAt(0) - 32);
        const check = values.reduce((sum, v, i) => sum + v * (i + 1), 104) % 103;

        return [104, ...values, check].map((v) => C128[v]).join('') + '2331112';
    }

    function barcode(ctx, k, text, x, y, w, h) {
        const bars = code128(text);
        if (! bars) return;
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.roundRect(x * k, y * k, w * k, h * k, 0.8 * k);
        ctx.fill();
        const total = [...bars].reduce((s, d) => s + Number(d), 0);
        const unit = (w - 6) * k / total;
        let cx = (x + 3) * k;
        ctx.fillStyle = '#000000';
        [...bars].forEach((d, i) => {
            const next = cx + d * unit;
            if (i % 2 === 0) ctx.fillRect(Math.round(cx), (y + 0.9) * k, Math.round(next) - Math.round(cx), (h - 4) * k);
            cx = next;
        });
        line(ctx, { text: text, x: (x + w / 2) * k, y: (y + h - 2.8) * k, size: 1.75 * k, weight: 600, family: MONO, color: '#000000', align: 'center', track: 0.09, max: (w - 4) * k });
    }

    /* ── ด้านหน้า ──────────────────────────────────────────── */

    /** องค์ประกอบ + ค่าที่แอดมินปรับ */
    function element(spec, design, id) {
        const el = Object.assign({ s: 1 }, spec.elements[id], (design.place || {})[id]);
        el.on = ! design.show || design.show[id] !== false;

        return el;
    }

    async function front(ctx, k, o, boxes) {
        const spec = o.spec;
        const design = o.design;
        const data = o.data;
        const colors = design.colors;
        const put = (id, box) => { boxes[id] = { x: box.x / k, y: box.y / k, w: box.w / k, h: box.h / k }; };
        const text = (id, value, opt) => {
            const el = element(spec, design, id);
            if (! el.on || ! value) return;
            put(id, line(ctx, Object.assign({ text: String(value), x: el.x * k, y: el.y * k, size: el.size * el.s * k, align: el.align, halo: colors.base, max: room(spec, el) * k }, opt)));
        };
        const rider = spec.size.h > spec.size.w;

        const lg = element(spec, design, 'logo');
        if (lg.on) put('logo', await logo(ctx, k, design, o.base, lg.x, lg.y, lg.w * lg.s, rider ? 'dark' : ''));

        const ph = element(spec, design, 'photo');
        if (ph.on) {
            const box = await photo(ctx, k, ph, design, data);
            put('photo', box);
            // ระยะ (มม.) ที่เลื่อนรูปในกรอบได้ · ไม่มีค่า = ไม่มีรูปให้ปรับ
            if (box.fit) Object.assign(boxes.photo, { ox: box.fit.ox / k, oy: box.fit.oy / k });
        }

        const lb = element(spec, design, 'label');
        if (lb.pill && lb.on && design.texts.label) put('label', pill(ctx, k, lb, design.texts.label, colors, room(spec, lb) * k));
        if (! lb.pill) text('label', design.texts.label, { weight: 500, family: HEAD, color: colors.accent });

        text('name', data.name, { weight: 600, family: HEAD, color: colors.name });
        text('code', data.code, { weight: 600, family: MONO, color: rider ? colors.accent : colors.name, track: 0.09 });

        if (rider) {
            ['vehicle', 'plate'].forEach((id) => {
                const el = element(spec, design, id);
                if (! el.on || ! data[id]) return;
                const cap = line(ctx, { text: el.caption, x: el.x * k, y: el.y * k, size: 2.1 * el.s * k, weight: 400, family: BODY, color: colors.sub, halo: colors.base, max: room(spec, el) * k });
                const val = line(ctx, { text: String(data[id]), x: el.x * k, y: cap.y + cap.h, size: el.size * el.s * k, weight: 500, family: HEAD, color: colors.name, halo: colors.base, max: room(spec, el) * k });
                put(id, { x: cap.x, y: cap.y, w: Math.max(cap.w, val.w), h: cap.h + val.h });
            });
        } else {
            text('rank', data.rank, { weight: 600, family: HEAD, color: colors.accent });
            const st = element(spec, design, 'stars');
            if (st.on && data.stars > 0) put('stars', stars(ctx, k, st, data.stars, colors.accent));
            text('since', data.since, { weight: 400, family: BODY, color: colors.sub });
            text('site', design.texts.site, { weight: 400, family: BODY, color: colors.sub });
        }

        // QR วาดท้ายสุดเสมอ ไม่มีอะไรทับจนสแกนไม่ติด
        const qr = element(spec, design, 'qr');
        if (qr.on) {
            const s = qr.w * qr.s;
            kit.drawQr(ctx, k, design, data.qr, { x: qr.x, y: qr.y, s: s, caption: false });
            put('qr', { x: qr.x * k, y: qr.y * k, w: s * k, h: s * k });
        }
    }

    /* ── ด้านหลัง ──────────────────────────────────────────── */

    /** หัวข้อ + เงื่อนไขเป็นข้อ ย่อขนาดจนลงกล่องพอดี */
    function rules(ctx, k, design, box) {
        const list = (design.texts.rules || []).filter(Boolean);
        const max = box.w * k;
        let size = box.size * k;
        let rows;
        for (let i = 0; i < 25; i++) {
            ctx.font = kit.fontOf(400, size, BODY);
            const indent = size * 1.15;
            rows = list.flatMap((t, n) => kit.wrap(ctx, t, max - indent).map((l, j) => ({ no: j ? '' : (n + 1) + '.', text: l, indent: indent })));
            if ((size / box.size) * box.title * LINE + rows.length * size * 1.42 <= box.h * k) break;
            size *= 0.96;
        }
        const title = (size / box.size) * box.title;
        let y = box.y * k;
        line(ctx, { text: design.texts.rules_title || '', x: box.x * k, y: y, size: title, weight: 500, family: HEAD, color: box.titleColor, max: max });
        y += title * LINE + size * 0.15;
        ctx.font = kit.fontOf(400, size, BODY);
        ctx.fillStyle = design.colors.sub;
        rows.forEach((r) => {
            ctx.fillText(r.no, box.x * k, y + size * 1.09);
            ctx.fillText(r.text, box.x * k + r.indent, y + size * 1.09);
            y += size * 1.42;
        });
    }

    async function memberBack(ctx, k, o) {
        const design = o.design;
        const colors = design.colors;
        const centre = (text, y, size, weight, family, color) => line(ctx, { text: text, x: 68.6 * k, y: y * k, size: size * k, weight: weight, family: family, color: color, align: 'center', max: 29 * k });
        ctx.fillStyle = kit.goldStroke(ctx, colors.accent, -BLEED * k, 0, (85.6 + BLEED * 2) * k, 0);
        ctx.fillRect(-BLEED * k, -BLEED * k, (85.6 + BLEED * 2) * k, (BLEED + 1.4) * k);
        await logo(ctx, k, design, o.base, 6, 6, 28);
        const bar = ! design.show || design.show.barcode !== false;
        rules(ctx, k, design, { x: 6, y: 17.5, w: 46, h: bar ? 20 : 30, size: 2.25, title: 2.9, titleColor: colors.name });
        if (bar) barcode(ctx, k, o.data.barcode || '', 6, 38.4, 46, 9);
        kit.drawQr(ctx, k, design, o.data.qr, { x: 57.6, y: 11.5, s: 22, caption: false });
        centre('สแกนตรวจสอบสมาชิก', 34.6, 2.4, 500, HEAD, colors.accent);
        centre('main.thaiprompt.online', 43.8, 2.05, 400, BODY, colors.sub);
    }

    function riderBack(ctx, k, o) {
        const design = o.design;
        const colors = design.colors;
        const centre = (text, y, size, weight, family, color) => line(ctx, { text: text, x: 27 * k, y: y * k, size: size * k, weight: weight, family: family, color: color, align: 'center', max: 48 * k });
        centre('สแกนตรวจสอบไรเดอร์', 20, 3.7, 600, HEAD, colors.name);
        centre('ดูชื่อ รูป และสถานะล่าสุดว่ายังให้บริการอยู่', 25.4, 2.2, 400, BODY, colors.sub);
        kit.drawQr(ctx, k, design, o.data.qr, { x: 14, y: 30.4, s: 26, caption: false });
        rules(ctx, k, design, { x: 5, y: 59.4, w: 44, h: 23.5, size: 2.15, title: 2.7, titleColor: colors.accent });
        ctx.fillStyle = colors.accent;
        ctx.fillRect(-BLEED * k, 84.2 * k, (54 + BLEED * 2) * k, (1.4 + BLEED) * k);
    }

    /** แถบหัวบัตรไรเดอร์ + ช่องเจาะสายคล้อง (วาดเฉพาะไฟล์พิมพ์และหน้าออกแบบ) */
    async function riderHeader(ctx, k, o, withLogo) {
        const design = o.design;
        ctx.fillStyle = design.tone === 'light' ? '#0B1A33' : alpha(design.colors.base, 0.95);
        ctx.fillRect(-BLEED * k, -BLEED * k, (54 + BLEED * 2) * k, (16.5 + BLEED) * k);
        ctx.fillStyle = design.colors.accent;
        ctx.fillRect(-BLEED * k, 16.5 * k, (54 + BLEED * 2) * k, 0.7 * k);
        if (o.guides) {
            ctx.save();
            ctx.strokeStyle = 'rgba(255,255,255,.55)';
            ctx.lineWidth = 0.18 * k;
            ctx.setLineDash([0.8 * k, 0.6 * k]);
            ctx.beginPath();
            ctx.roundRect(20 * k, 2.4 * k, 14 * k, 2.6 * k, 1.3 * k);
            ctx.stroke();
            ctx.restore();
        }
        if (withLogo) await logo(ctx, k, design, o.base, 14.5, 6.4, 25, 'dark');
    }

    /**
     * วาดบัตรหนึ่งหน้า คืน canvas ใหม่ · canvas.boxes = กรอบจริง (มม.) ของแต่ละองค์ประกอบ
     *
     * @param {object} o  spec, design, data, base {logos}, side front|back, dpi, bleed, guides (ช่องเจาะสายคล้อง)
     */
    async function render(o) {
        const k = (o.dpi || 300) / 25.4;
        const W = o.spec.size.w;
        const H = o.spec.size.h;
        const pad = o.bleed ? BLEED : 0;
        const canvas = document.createElement('canvas');
        canvas.width = Math.round((W + pad * 2) * k);
        canvas.height = Math.round((H + pad * 2) * k);
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingQuality = 'high';
        const design = o.design;
        const base = design.colors.base;
        const [img] = await Promise.all([kit.loadImage(design.art), loadFonts()]);

        ctx.fillStyle = base;
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.translate(pad * k, pad * k);
        const full = [-BLEED * k, -BLEED * k, (W + BLEED * 2) * k, (H + BLEED * 2) * k];
        kit.coverDraw(ctx, img, ...full, { z: 1, x: 0.5, y: 0.5 });

        const boxes = {};
        const rider = H > W;
        if (o.side === 'back') {
            ctx.fillStyle = alpha(base, rider ? 0.88 : 0.85);
            ctx.fillRect(...full);
            if (rider) {
                await riderHeader(ctx, k, o, true);
                riderBack(ctx, k, o);
            } else {
                await memberBack(ctx, k, o);
            }
        } else {
            if (design.veil > 0) {
                // ม่านสีพื้นด้านซ้าย ให้ตัวหนังสืออ่านชัดบนทุกภาพ
                const v = design.veil / 100;
                const g = ctx.createLinearGradient(0, 0, W * k, 0);
                g.addColorStop(0, alpha(base, v));
                g.addColorStop(0.55, alpha(base, v * 0.67));
                g.addColorStop(0.82, alpha(base, 0));
                ctx.fillStyle = g;
                ctx.fillRect(...full);
            }
            if (rider) await riderHeader(ctx, k, o, false);
            await front(ctx, k, o, boxes);
        }
        canvas.boxes = boxes;

        return canvas;
    }

    /** ตัววาด + ขนาดบัตร สำหรับ TpBusinessCardPrint.pdf (ไฟล์พิมพ์มีช่องเจาะสายคล้องเสมอ) */
    function printer(spec) {
        return { TRIM_W: spec.size.w, TRIM_H: spec.size.h, BLEED: BLEED, render: (o) => render(Object.assign({ guides: true }, o)) };
    }

    global.TpIdCard = { CROP: CROP, render: render, printer: printer, code128: code128, inkOn: inkOn };
})(window);
