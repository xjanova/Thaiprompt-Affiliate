/**
 * ดาวน์โหลด/แชร์ไฟล์บัตรจากเบราว์เซอร์ (Alpine) — นามบัตร บัตรสมาชิก และบัตรไรเดอร์ใช้ร่วมกัน
 *
 * คอมพิวเตอร์: บันทึกไฟล์ทันที · มือถือ: เปิดกล่อง ready ให้แตะอีกครั้ง
 * เพราะ iOS ยอมแชร์/บันทึกไฟล์เฉพาะตอนแตะสด ๆ และเบราว์เซอร์ในแอป LINE/Facebook บันทึกตรงไม่ได้
 */
window.TpCardSay = function (message, type) {
    // หน้าผู้ใช้มี showNotification · หน้าแอดมินฟังเหตุการณ์ notify ที่ window
    if (window.showNotification) window.showNotification(message, type);
    else window.dispatchEvent(new CustomEvent('notify', { detail: { type: type, message: message } }));
};

window.TpCardExport = function () {
    'use strict';

    const touch = window.matchMedia('(pointer: coarse)').matches;
    const inApp = /Line\/|FBAN|FBAV|Instagram/i.test(navigator.userAgent);
    let readyFile = null;

    return {
        busy: '',
        ready: null,
        inApp: inApp,

        /** build คืน {blob, name, label} หรือค่าว่างเมื่อยกเลิก */
        async make(key, build) {
            if (this.busy) return;
            this.busy = key;
            try {
                const f = await build();
                if (! f) return;
                if (! touch && ! inApp) { this.saveBlob(f); return; }
                readyFile = new File([f.blob], f.name, { type: f.blob.type });
                const image = f.blob.type.startsWith('image/');
                this.ready = {
                    label: f.label, image: image,
                    src: image ? await new Promise((ok) => { const r = new FileReader(); r.onload = () => ok(r.result); r.readAsDataURL(f.blob); }) : '',
                    canShare: !! (navigator.canShare && navigator.canShare({ files: [readyFile] })),
                };
            } catch (e) {
                window.TpCardSay('สร้างไฟล์ไม่สำเร็จ ลองใหม่อีกครั้ง', 'error');
            } finally {
                this.busy = '';
            }
        },

        toBlob(canvas, type, quality) {
            return new Promise((ok, no) => canvas.toBlob((b) => (b ? ok(b) : no(new Error('สร้างรูปไม่สำเร็จ'))), type, quality));
        },

        saveBlob(f) {
            const a = document.createElement('a');
            a.href = URL.createObjectURL(f.blob || f);
            a.download = f.name;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(a.href), 60000);
        },

        readySave() { this.saveBlob(readyFile); },

        async readyShare() {
            try { await navigator.share({ files: [readyFile] }); } catch (e) { /* ผู้ใช้กดยกเลิก */ }
        },

        openOutside() {
            const u = new URL(location.href);
            u.searchParams.set('openExternalBrowser', '1');
            location.href = u.toString();
        },
    };
};
