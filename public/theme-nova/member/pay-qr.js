/**
 * บันทึกรูป QR จ่ายเงินในหน้าบิลเติมเงิน (Alpine) — โหลดหลัง card-export.js
 *
 * คนที่เปิดบิลบนมือถือสแกนจอตัวเองไม่ได้ ต้องเก็บรูป QR แล้วเลือกรูปในแอปธนาคาร
 * คอมพิวเตอร์: ได้ไฟล์ทันที · มือถือ: เปิดกล่องให้กดค้างหรือแชร์ลงเครื่อง (ดู card-export.js)
 */
window.nvmPayQr = function (name) {
    'use strict';

    return Object.assign(window.TpCardExport(), {
        touch: window.matchMedia('(pointer: coarse)').matches,
        broken: false,

        saveQr() {
            const src = this.$refs.qr.src;

            return this.make('qr', async function () {
                const res = await fetch(src);
                if (! res.ok) throw new Error('โหลดรูป QR ไม่สำเร็จ');
                const blob = await res.blob();
                const ext = { 'image/png': 'png', 'image/webp': 'webp', 'image/gif': 'gif', 'image/svg+xml': 'svg' }[blob.type] || 'jpg';

                return { blob: blob, name: name + '.' + ext, label: 'รูป QR' };
            });
        },
    });
};
