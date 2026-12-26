/**
 * หน้าบัตรสมาชิก/บัตรไรเดอร์ (Alpine) — แสดง ดาวน์โหลดรูป พิมพ์ · แบบบัตรเปลี่ยนจากหน้านี้ไม่ได้
 *
 * cfg: {card: ชุดข้อมูลจาก IdCardService::bundle, file: ชื่อไฟล์ดาวน์โหลด}
 */
function tpIdCard(cfg) {
    const args = cfg.card;
    const names = {
        front: 'รูปหน้าบัตร', back: 'รูปหลังบัตร', fold: 'PDF สำหรับพิมพ์เอง', single: 'PDF ส่งร้านพิมพ์', sheet: 'PDF แผ่น A4',
    };

    return Object.assign(window.TpCardExport(), {
        show: false,
        frontSrc: '',
        drawError: false,

        async init() {
            await this.draw();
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
                    if (side === 'front') this.frontSrc = out.toDataURL('image/jpeg', 0.92);
                }
                if (this.$refs.qr) this.drawQr(this.$refs.qr);
            } catch (e) {
                this.drawError = true;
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
