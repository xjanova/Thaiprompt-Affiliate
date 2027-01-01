/**
 * หน้าบัตรสมาชิก/บัตรไรเดอร์ (Alpine) — แสดง ดาวน์โหลดรูป พิมพ์ · แบบบัตรเปลี่ยนจากหน้านี้ไม่ได้
 * เจ้าของบัตรซูมและเลื่อนรูปของตัวเองในกรอบได้ บันทึกให้เอง ทุกที่ที่แสดงบัตรใช้ค่าเดียวกัน
 *
 * cfg: {card: ชุดข้อมูลจาก IdCardService::bundle, file: ชื่อไฟล์ดาวน์โหลด, cropUrl: ที่บันทึกการปรับรูป (ไม่ส่ง = ปรับไม่ได้)}
 */
function tpIdCard(cfg) {
    const args = cfg.card;
    const names = {
        front: 'รูปหน้าบัตร', back: 'รูปหลังบัตร', fold: 'PDF สำหรับพิมพ์เอง', single: 'PDF ส่งร้านพิมพ์', sheet: 'PDF แผ่น A4',
    };

    const clamp = (v, min, max) => Math.min(max, Math.max(min, v));
    const size = args.spec.size;
    let drag = null;
    let drawing = false;
    let again = false;
    let saveTimer = 0;
    let dirty = false;

    return Object.assign(window.TpCardExport(), {
        crop: Object.assign({}, window.TpIdCard.CROP, args.data.crop || {}),
        box: null,
        tune: false,
        status: '',

        show: false,
        frontSrc: '',
        drawError: false,

        async init() {
            await this.draw();
            // ออกจากหน้าก่อนครบเวลาบันทึก → ส่งค่าล่าสุดทันที
            if (cfg.cropUrl) window.addEventListener('pagehide', () => { if (dirty) this.saveCrop(); });
            // มาจากปุ่ม e-card (…#ecard) → เปิดบัตรเต็มจอให้เลย
            if (location.hash === '#ecard' && ! this.drawError) this.show = true;
        },

        async draw() {
            this.drawError = false;
            try {
                for (const side of ['front', 'back']) {
                    const out = await window.TpIdCard.render(Object.assign({ side: side, dpi: 360 }, args));
                    const el = this.$refs[side];
                    el.width = out.width;
                    el.height = out.height;
                    el.getContext('2d').drawImage(out, 0, 0);
                    if (side === 'front') this.useFront(out);
                }
                if (this.$refs.qr) this.drawQr(this.$refs.qr);
            } catch (e) {
                this.drawError = true;
            }
        },

        useFront(out) {
            this.frontSrc = out.toDataURL('image/jpeg', 0.92);
            const b = out.boxes.photo;
            this.box = b && b.ox !== undefined ? b : null;
        },

        /* ── ปรับรูปในกรอบ ───────────────────────────────── */

        boxStyle() {
            const b = this.box;
            // คืนเป็น object: ถ้าเป็นข้อความ Alpine จะเขียนทับ display:none ของ x-show
            return b ? { left: b.x / size.w * 100 + '%', top: b.y / size.h * 100 + '%', width: b.w / size.w * 100 + '%', height: b.h / size.h * 100 + '%' } : {};
        },

        /** วาดด้านหน้าใหม่ระหว่างลาก ทีละรอบ ไม่ให้คิวค้าง */
        async redraw() {
            again = true;
            if (drawing) return;
            drawing = true;
            try {
                while (again) {
                    again = false;
                    args.data.crop = Object.assign({}, this.crop);
                    const out = await window.TpIdCard.render(Object.assign({ side: 'front', dpi: 360 }, args));
                    const el = this.$refs.front;
                    el.width = out.width;
                    el.height = out.height;
                    el.getContext('2d').drawImage(out, 0, 0);
                    this.useFront(out);
                    await new Promise((ok) => requestAnimationFrame(ok));
                }
            } catch (e) {
                this.drawError = true;
            } finally {
                drawing = false;
            }
        },

        changed() {
            dirty = true;
            this.status = '';
            this.redraw();
            clearTimeout(saveTimer);
            saveTimer = setTimeout(() => this.saveCrop(), 700);
        },

        setZoom(percent) {
            this.crop.z = clamp(percent / 100, 1, 4);
            this.changed();
        },

        resetCrop() {
            Object.assign(this.crop, window.TpIdCard.CROP);
            this.changed();
        },

        startDrag(ev) {
            if (ev.button || ! this.box) return;
            ev.preventDefault();
            const el = ev.currentTarget;
            el.focus({ preventScroll: true });
            el.setPointerCapture(ev.pointerId);
            drag = { id: ev.pointerId, x: ev.clientX, y: ev.clientY, mm: size.w / this.$refs.front.clientWidth, crop: Object.assign({}, this.crop), ox: this.box.ox, oy: this.box.oy };
        },

        moveDrag(ev) {
            if (! drag || ev.pointerId !== drag.id) return;
            if (drag.ox > 0.05) this.crop.x = clamp(drag.crop.x - (ev.clientX - drag.x) * drag.mm / drag.ox, 0, 1);
            if (drag.oy > 0.05) this.crop.y = clamp(drag.crop.y - (ev.clientY - drag.y) * drag.mm / drag.oy, 0, 1);
            this.changed();
        },

        endDrag(ev) {
            if (drag && ev.pointerId === drag.id) drag = null;
        },

        /** ปุ่มลูกศรเลื่อนรูป (Shift = ทีละมาก) · + และ - ซูม */
        nudge(ev) {
            const d = { ArrowLeft: [1, 0], ArrowRight: [-1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1] }[ev.key];
            const zoom = { '+': 10, '=': 10, '-': -10 }[ev.key];
            if (! d && ! zoom) return;
            ev.preventDefault();
            if (zoom) { this.setZoom(this.crop.z * 100 + zoom); return; }
            const step = ev.shiftKey ? 0.1 : 0.02;
            this.crop.x = clamp(this.crop.x + d[0] * step, 0, 1);
            this.crop.y = clamp(this.crop.y + d[1] * step, 0, 1);
            this.changed();
        },

        async saveCrop() {
            clearTimeout(saveTimer);
            dirty = false;
            this.status = 'saving';
            const sent = JSON.stringify(this.crop);
            try {
                const res = await fetch(cfg.cropUrl, {
                    method: 'POST', keepalive: true, body: sent,
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                });
                if (! res.ok) throw new Error(String(res.status));
                // ระหว่างรอ ผู้ใช้ปรับต่อแล้ว = รอผลของรอบถัดไป
                if (! dirty) this.status = 'saved';
            } catch (e) {
                dirty = true;
                this.status = 'error';
            }
        },

        /** QR ใหญ่ในกล่องแสดงบัตร ให้คนอื่นสแกนจากจอมือถือได้ง่าย */
        drawQr(el) {
            const qr = args.data.qr;
            const px = 8;
            const pad = 3;
            el.width = el.height = (qr.length + pad * 2) * px;
            const ctx = el.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, el.width, el.height);
            ctx.fillStyle = '#0b1220';
            qr.forEach((row, y) => [...row].forEach((v, x) => { if (v === '1') ctx.fillRect((x + pad) * px, (y + pad) * px, px, px); }));
        },

        exportImage(side) {
            return this.make(side, async () => {
                const c = await window.TpIdCard.render(Object.assign({ side: side, dpi: 600 }, args));
                return { blob: await this.toBlob(c, 'image/jpeg', 0.95), name: cfg.file + '-' + side + '.jpg', label: names[side] };
            });
        },

        exportPdf(kind) {
            return this.make(kind, async () => ({
                blob: await window.TpBusinessCardPrint.pdf(kind, Object.assign({ card: window.TpIdCard.printer(args.spec) }, args)),
                name: cfg.file + '-' + kind + '.pdf',
                label: names[kind],
            }));
        },
    });
}
