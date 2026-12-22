/**
 * ไฟล์พิมพ์นามบัตร (PDF) — เขียน PDF เองจากรูป canvas ไม่พึ่งไลบรารี เพราะต้องกำหนดขอบตัด/ตัดตก (TrimBox/BleedBox) เอง
 *
 *   single  2 หน้า (หน้า-หลัง) ขนาด 96×60 มม. ขอบตัด 90×54 มม. ตัดตก 3 มม. — ส่งโรงพิมพ์
 *   sheet   A4 2 หน้า หน้าละ 8 ใบ พร้อมเส้นตัด — ปริ๊นเอง พลิกด้านยาวแล้วหน้า-หลังตรงกัน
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
                + '/Resources<</XObject<</Im ' + imgId(p.image) + ' 0 R>>>>/Contents ' + (pageId(i) + 1) + ' 0 R>>'));
            obj(pageId(i) + 1, () => stream('', enc.encode(p.content)));
        });
        const xref = size;
        const total = offsets.length;
        push('xref\n0 ' + total + '\n0000000000 65535 f \n');
        for (let i = 1; i < total; i++) push(String(offsets[i]).padStart(10, '0') + ' 00000 n \n');
        push('trailer\n<</Size ' + total + '/Root 1 0 R>>\nstartxref\n' + xref + '\n%%EOF\n');

        return new Blob(parts, { type: 'application/pdf' });
    }

    const place = (x, y, w, h) => 'q ' + [w, 0, 0, h, x, y].map((v) => n(v * MM)).join(' ') + ' cm /Im Do Q\n';

    /** วางบัตรบน A4 พร้อมเส้นตัดนอกขอบบัตร */
    function sheetContent(card) {
        const cols = 2;
        const rows = 4;
        const gap = card.BLEED * 2;
        const x0 = (210 - cols * card.TRIM_W - (cols - 1) * gap) / 2;
        const y0 = (297 - rows * card.TRIM_H - (rows - 1) * gap) / 2;
        const xs = Array.from({ length: cols }, (_, i) => x0 + i * (card.TRIM_W + gap));
        const ys = Array.from({ length: rows }, (_, i) => y0 + i * (card.TRIM_H + gap));
        const right = xs[cols - 1] + card.TRIM_W;
        const top = ys[rows - 1] + card.TRIM_H;
        let out = '';
        xs.forEach((x) => ys.forEach((y) => { out += place(x - card.BLEED, y - card.BLEED, card.TRIM_W + gap, card.TRIM_H + gap); }));

        const line = (a, b, c, d) => { out += [a, b].map((v) => n(v * MM)).join(' ') + ' m ' + [c, d].map((v) => n(v * MM)).join(' ') + ' l S\n'; };
        out += '0.25 w 0 G\n';
        const off = card.BLEED + 1;
        xs.forEach((x) => [x, x + card.TRIM_W].forEach((v) => { line(v, y0 - off, v, y0 - off - 5); line(v, top + off, v, top + off + 5); }));
        ys.forEach((y) => [y, y + card.TRIM_H].forEach((v) => { line(x0 - off, v, x0 - off - 5, v); line(right + off, v, right + off + 5, v); }));

        return out;
    }

    /**
     * @param {'single'|'sheet'} kind
     * @param {object} o  design, data, base (ชุดเดียวกับ TpBusinessCard.render)
     */
    async function pdf(kind, o) {
        const card = global.TpBusinessCard;
        const images = [];
        // ทำทีละหน้า ไม่ให้มือถือแรมน้อยถือ canvas ใหญ่สองผืนพร้อมกัน
        for (const side of ['front', 'back']) {
            const canvas = await card.render(Object.assign({}, o, { side: side, dpi: DPI, bleed: true }));
            images.push({ w: canvas.width, h: canvas.height, bytes: await jpegBytes(canvas) });
            canvas.width = canvas.height = 0;
        }
        const w = card.TRIM_W + card.BLEED * 2;
        const h = card.TRIM_H + card.BLEED * 2;
        const pages = [0, 1].map((i) => (kind === 'sheet'
            ? { w: 210, h: 297, image: i, content: sheetContent(card) }
            : { w: w, h: h, image: i, trim: [card.BLEED, card.BLEED, card.TRIM_W, card.TRIM_H], content: place(0, 0, w, h) }));

        return buildPdf(images, pages);
    }

    global.TpBusinessCardPrint = { pdf: pdf };
})(window);
