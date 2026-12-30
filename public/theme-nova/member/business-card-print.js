/**
 * ไฟล์พิมพ์บัตร (PDF) — นามบัตร บัตรสมาชิก และบัตรไรเดอร์ — เขียน PDF เองจากรูป canvas ไม่พึ่งไลบรารี เพราะต้องกำหนดขอบตัด/ตัดตก (TrimBox/BleedBox) เอง
 *
 *   single  2 หน้า (หน้า-หลัง) เท่าขนาดบัตร + ตัดตก 3 มม. (นามบัตร = 96×60 มม.) — ส่งโรงพิมพ์
 *   sheet   A4 2 หน้า วางบัตรเต็มแผ่น พร้อมเส้นตัด — ปริ๊นเอง พลิกด้านยาวแล้วหน้า-หลังตรงกัน
 *   fold    A4 หน้าเดียว บัตรใบเดียว หน้ากับหลังติดกัน — ตัดแล้วพับครึ่งเคลือบได้เลย
 */
(function (global) {
    'use strict';

    const MM = 72 / 25.4;
    const DPI = 600;
    const n = (v) => String(Math.round(v * 1000) / 1000);
    const box = (x, y, w, h) => '[' + [x, y, x + w, y + h].map((v) => n(v * MM)).join(' ') + ']';

    function jpegBytes(canvas) {
        return new Promise((resolve, reject) => {
            canvas.toBlob((b) => (b ? b.arrayBuffer().then((a) => resolve(new Uint8Array(a)), reject) : reject(new Error('สร้างรูปไม่สำเร็จ'))), 'image/jpeg', 0.95);
        });
    }

    /** pages: [{w, h, trim, bleed, content, image}] หน่วยมิลลิเมตร */
    function buildPdf(images, pages) {
        const enc = new TextEncoder();
        const parts = [];
        const offsets = [];
        let size = 0;
        const push = (d) => { const b = typeof d === 'string' ? enc.encode(d) : d; parts.push(b); size += b.length; };
        const obj = (id, body) => { offsets[id] = size; push(id + ' 0 obj\n'); body(); push('\nendobj\n'); };
        const stream = (dict, data) => { push('<<' + dict + '/Length ' + data.length + '>>\nstream\n'); push(data); push('\nendstream'); };

        push('%PDF-1.4\n');
        push(new Uint8Array([37, 226, 227, 207, 211, 10]));
        const imgId = (i) => 3 + i;
        const pageId = (i) => 3 + images.length + i * 2;
        obj(1, () => push('<</Type/Catalog/Pages 2 0 R/ViewerPreferences<</PrintScaling/None/Duplex/DuplexFlipLongEdge>>>>'));
        obj(2, () => push('<</Type/Pages/Count ' + pages.length + '/Kids[' + pages.map((_, i) => pageId(i) + ' 0 R').join(' ') + ']>>'));
        images.forEach((im, i) => obj(imgId(i), () => stream('/Type/XObject/Subtype/Image/Width ' + im.w + '/Height ' + im.h + '/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode', im.bytes)));
        pages.forEach((p, i) => {
            obj(pageId(i), () => push('<</Type/Page/Parent 2 0 R/MediaBox' + box(0, 0, p.w, p.h)
                + (p.trim ? '/BleedBox' + box(0, 0, p.w, p.h) + '/TrimBox' + box(...p.trim) : '')
                + '/Resources<</XObject<</Im ' + imgId(p.image) + ' 0 R' + (p.back ? '/Bk ' + imgId(p.back) + ' 0 R' : '') + (p.list || []).map((k) => '/I' + k + ' ' + imgId(k) + ' 0 R').join('') + '>>>>/Contents ' + (pageId(i) + 1) + ' 0 R>>'));
            obj(pageId(i) + 1, () => stream('', enc.encode(p.content)));
        });
        const xref = size;
        const total = offsets.length;
        push('xref\n0 ' + total + '\n0000000000 65535 f \n');
        for (let i = 1; i < total; i++) push(String(offsets[i]).padStart(10, '0') + ' 00000 n \n');
        push('trailer\n<</Size ' + total + '/Root 1 0 R>>\nstartxref\n' + xref + '\n%%EOF\n');

        return new Blob(parts, { type: 'application/pdf' });
    }

    const nums = (list) => list.map((v) => n(v * MM)).join(' ');
    const place = (x, y, w, h) => 'q ' + nums([w, 0, 0, h, x, y]) + ' cm /Im Do Q\n';
    const stroke = (a, b, c, d) => nums([a, b]) + ' m ' + nums([c, d]) + ' l S\n';

    /** วางบัตรบน A4 พร้อมเส้นตัดนอกขอบบัตร */
    function sheetContent(card) {
        const cols = card.TRIM_W > card.TRIM_H ? 2 : 3;
        const rows = card.TRIM_W > card.TRIM_H ? 4 : 3;
        const gap = card.BLEED * 2;
        const x0 = (210 - cols * card.TRIM_W - (cols - 1) * gap) / 2;
        const y0 = (297 - rows * card.TRIM_H - (rows - 1) * gap) / 2;
        const xs = Array.from({ length: cols }, (_, i) => x0 + i * (card.TRIM_W + gap));
        const ys = Array.from({ length: rows }, (_, i) => y0 + i * (card.TRIM_H + gap));
        const right = xs[cols - 1] + card.TRIM_W;
        const top = ys[rows - 1] + card.TRIM_H;
        let out = '';
        xs.forEach((x) => ys.forEach((y) => { out += place(x - card.BLEED, y - card.BLEED, card.TRIM_W + gap, card.TRIM_H + gap); }));

        const line = (a, b, c, d) => { out += stroke(a, b, c, d); };
        out += '0.25 w 0 G\n';
        const off = card.BLEED + 1;
        xs.forEach((x) => [x, x + card.TRIM_W].forEach((v) => { line(v, y0 - off, v, y0 - off - 5); line(v, top + off, v, top + off + 5); }));
        ys.forEach((y) => [y, y + card.TRIM_H].forEach((v) => { line(x0 - off, v, x0 - off - 5, v); line(right + off, v, right + off + 5, v); }));

        return out;
    }

    /** บัตรใบเดียวกลางแผ่น A4: ซ้าย = หน้า ขวา = หลัง ใช้ขอบร่วมกันเป็นรอยพับ พับไปด้านหลังแล้วอ่านตั้งตรงทั้งสองหน้า */
    function foldContent(card) {
        const w = card.TRIM_W;
        const h = card.TRIM_H;
        const b = card.BLEED;
        const mid = 105;
        const x = mid - w;
        const y = 297 - 45 - h;
        // ตัดภาพแต่ละด้านไม่ให้ส่วนเผื่อตัดล้นข้ามรอยพับไปทับอีกด้าน
        const half = (left, cx, name) => 'q ' + nums([left, y - b, w + b, h + b * 2]) + ' re W n ' + nums([w + b * 2, 0, 0, h + b * 2, cx - b, y - b]) + ' cm /' + name + ' Do Q\n';
        let out = half(x - b, x, 'Im') + half(mid, mid, 'Bk') + '0.25 w 0 G\n';
        const off = b + 1;
        [x, mid + w].forEach((v) => { out += stroke(v, y - off, v, y - off - 5) + stroke(v, y + h + off, v, y + h + off + 5); });
        [y, y + h].forEach((v) => { out += stroke(x - off, v, x - off - 5, v) + stroke(mid + w + off, v, mid + w + off + 5, v); });

        return out + '[3 2] 0 d\n' + stroke(mid, y - off, mid, y - off - 9) + stroke(mid, y + h + off, mid, y + h + off + 9);
    }

    /**
     * @param {'single'|'sheet'|'fold'} kind
     * @param {object} o  design, data, base (ชุดเดียวกับ render) · card = ตัววาด+ขนาดบัตร ไม่ส่ง = นามบัตร
     */
    async function pdf(kind, o) {
        const card = o.card || global.TpBusinessCard;
        const images = [];
        // ทำทีละหน้า ไม่ให้มือถือแรมน้อยถือ canvas ใหญ่สองผืนพร้อมกัน
        for (const side of ['front', 'back']) {
            const canvas = await card.render(Object.assign({}, o, { side: side, dpi: DPI, bleed: true }));
            images.push({ w: canvas.width, h: canvas.height, bytes: await jpegBytes(canvas) });
            canvas.width = canvas.height = 0;
        }
        const w = card.TRIM_W + card.BLEED * 2;
        const h = card.TRIM_H + card.BLEED * 2;
        if (kind === 'fold') return buildPdf(images, [{ w: 210, h: 297, image: 0, back: 1, content: foldContent(card) }]);
        const pages = [0, 1].map((i) => (kind === 'sheet'
            ? { w: 210, h: 297, image: i, content: sheetContent(card) }
            : { w: w, h: h, image: i, trim: [card.BLEED, card.BLEED, card.TRIM_W, card.TRIM_H], content: place(0, 0, w, h) }));

        return buildPdf(images, pages);
    }

    /**
     * ป้ายหลายแบบเรียงบน A4 พร้อมเส้นตัด (ป้าย QR ของสตูดิโอ QR)
     *
     * @param {Array<() => Promise<HTMLCanvasElement>>} draws ตัววาดของแต่ละป้าย เรียกทีละอันแล้วคืนแรมทันที · ลำดับที่จะพิมพ์อยู่ใน order (เลขซ้ำได้ = หลายใบ)
     * @param {{w: number, h: number, gap: number, order: number[]}} o ขนาดจริงของป้ายเป็นมิลลิเมตร
     */
    async function tile(draws, o) {
        const images = [];
        for (const draw of draws) {
            const c = await draw();
            images.push({ w: c.width, h: c.height, bytes: await jpegBytes(c) });
            c.width = c.height = 0;
        }
        const cols = Math.max(1, Math.floor((210 - 12 + o.gap) / (o.w + o.gap)));
        const rows = Math.max(1, Math.floor((297 - 12 + o.gap) / (o.h + o.gap)));
        const x0 = (210 - cols * o.w - (cols - 1) * o.gap) / 2;
        const y0 = (297 - rows * o.h - (rows - 1) * o.gap) / 2;
        const pages = [];
        for (let at = 0; at < o.order.length; at += cols * rows) {
            const part = o.order.slice(at, at + cols * rows);
            let out = '0.25 w 0.6 G\n';
            part.forEach((k, i) => {
                const x = x0 + (i % cols) * (o.w + o.gap), y = 297 - y0 - o.h - Math.floor(i / cols) * (o.h + o.gap);
                out += 'q ' + nums([o.w, 0, 0, o.h, x, y]) + ' cm /I' + k + ' Do Q\n' + nums([x, y, o.w, o.h]) + ' re S\n';
            });
            pages.push({ w: 210, h: 297, image: 0, list: [...new Set(part)], content: out });
        }

        return buildPdf(images, pages);
    }

    global.TpBusinessCardPrint = { pdf: pdf, tile: tile, build: buildPdf };
})(window);
