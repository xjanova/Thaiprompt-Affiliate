/**
 * หน้าสแกน QR/บาร์โค้ด — อ่านบนเครื่องผู้ใช้ทั้งหมด ไม่มีการส่งผลสแกนไปเซิร์ฟเวอร์
 *
 * ใช้ตัวอ่านของเบราว์เซอร์ก่อน (BarcodeDetector — Android/Chrome) ไม่มีจึงโหลด ZXing
 * ล็อกรุ่นและตรวจลายเซ็นไฟล์ไว้ เว็บต้นทางเปลี่ยนไฟล์แล้วหน้านี้ไม่พังและไม่รันโค้ดแปลกปลอม
 */
(function () {
    'use strict';

    const LIB = { src: 'https://cdn.jsdelivr.net/npm/@zxing/library@0.21.3/umd/index.min.js', integrity: 'sha384-BzBxP10ZE72aitqj5UMmUsbKFliP/DZqA8Wq+BNNhlIJDGoEd1tpkMYXOg9+n6sB' };
    const say = (message, type) => window.showNotification
        ? window.showNotification(message, type)
        : window.dispatchEvent(new CustomEvent('notify', { detail: { message, type } }));
    let reader = null;

    /** คืนฟังก์ชัน (ผืนภาพ) → ข้อความ หรือ null */
    function getReader() {
        reader = reader || (async () => {
            if ('BarcodeDetector' in window) {
                const formats = await window.BarcodeDetector.getSupportedFormats().catch(() => []);
                if (formats.includes('qr_code')) {
                    const d = new window.BarcodeDetector({ formats });
                    return async (c) => { const r = await d.detect(c); return r.length ? r[0].rawValue : null; };
                }
            }
            await new Promise((ok, no) => {
                const s = document.createElement('script');
                Object.assign(s, { src: LIB.src, integrity: LIB.integrity, crossOrigin: 'anonymous', onload: ok, onerror: no });
                document.head.appendChild(s);
            });
            const Z = window.ZXing, core = new Z.MultiFormatReader();
            core.setHints(new Map([[Z.DecodeHintType.TRY_HARDER, true]]));

            return async (c) => {
                const light = new Z.HTMLCanvasElementLuminanceSource(c);
                for (const source of [light, light.invert()]) {
                    try { return core.decodeWithState(new Z.BinaryBitmap(new Z.HybridBinarizer(source))).getText(); } catch (e) { /* ไม่เจอในภาพนี้ */ }
                }
                return null;
            };
        })().catch((e) => { reader = null; throw e; });

        return reader;
    }

    const KINDS = [
        ['url', /^https?:\/\//i, 'ลิงก์เว็บ'], ['tel', /^tel:/i, 'เบอร์โทร'], ['mailto', /^mailto:/i, 'อีเมล'], ['sms', /^sms(to)?:/i, 'ข้อความ SMS'],
        ['wifi', /^WIFI:/i, 'WiFi'], ['vcard', /^BEGIN:VCARD/i, 'นามบัตร'], ['geo', /^geo:/i, 'ตำแหน่งแผนที่'], ['code', /^\d{8,14}$/, 'บาร์โค้ดสินค้า'],
    ];

    document.addEventListener('alpine:init', () => window.Alpine.data('qrScan', () => {
        let stream = null, turn = 0;

        return {
            state: 'idle', // idle | opening | on | denied | none | failed
            result: '', over: false, reading: false, many: false, facing: 'environment',

            init() {
                document.addEventListener('visibilitychange', () => { if (document.hidden && this.state === 'on') this.stop(); });
                // เคยอนุญาตกล้องแล้วเปิดให้เลย ครั้งแรกให้กดเองจะได้ไม่เด้งขอสิทธิ์โดยไม่รู้ที่มา
                if (navigator.permissions) navigator.permissions.query({ name: 'camera' }).then((p) => { if (p.state === 'granted' && ! this.result) this.start(); }).catch(() => {});
            },
            destroy() { this.stop(); },

            kind() { return KINDS.find((k) => k[1].test(this.result)) || ['text', null, 'ข้อความ']; },
            host() { try { return new URL(this.result).host; } catch (e) { return ''; } },
            // เปิดได้เฉพาะชนิดที่ปลอดภัย ลิงก์แบบ javascript: หรือ data: จะเห็นเป็นข้อความเฉยๆ
            canOpen() { return ['url', 'tel', 'mailto', 'sms'].includes(this.kind()[0]); },
            openText() { return { url: 'เปิด ' + this.host(), tel: 'โทรออก', mailto: 'เขียนอีเมล', sms: 'เขียนข้อความ' }[this.kind()[0]] || ''; },
            wifiPass() { const m = this.result.match(/;?P:((?:\\.|[^;])*)/i); return this.kind()[0] === 'wifi' && m ? m[1].replace(/\\(.)/g, '$1') : ''; },

            async start() {
                if (this.state === 'opening' || this.state === 'on') return;
                if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) { this.state = 'none'; return; }
                const mine = ++turn;
                this.result = ''; this.state = 'opening';
                try {
                    const got = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: this.facing }, width: { ideal: 1280 }, height: { ideal: 960 } } });
                    if (mine !== turn) { got.getTracks().forEach((t) => t.stop()); return; } // กดปิดระหว่างรออนุญาต
                    stream = got;
                    this.$refs.video.srcObject = stream;
                    await this.$refs.video.play();
                    this.many = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput').length > 1;
                    this.state = 'on';
                } catch (e) {
                    if (mine !== turn) return;
                    this.stop();
                    this.state = e.name === 'NotAllowedError' ? 'denied' : (e.name === 'NotFoundError' || e.name === 'OverconstrainedError' ? 'none' : 'failed');
                    return;
                }
                this.loop(mine);
            },

            async loop(mine) {
                let read;
                try { read = await getReader(); } catch (e) { this.stop(); this.state = 'failed'; say('โหลดตัวอ่านไม่สำเร็จ ตรวจอินเทอร์เน็ตแล้วลองใหม่นะคะ', 'error'); return; }
                const c = document.createElement('canvas');
                while (mine === turn && this.state === 'on') {
                    const v = this.$refs.video, w = v.videoWidth, h = v.videoHeight;
                    if (w) {
                        const k = Math.min(1, 960 / Math.max(w, h));
                        c.width = Math.round(w * k); c.height = Math.round(h * k);
                        c.getContext('2d', { willReadFrequently: true }).drawImage(v, 0, 0, c.width, c.height);
                        const text = await read(c).catch(() => null);
                        if (mine !== turn) return;
                        if (text) { this.found(text); return; }
                    }
                    await new Promise((r) => setTimeout(r, 160));
                }
            },

            stop() {
                turn++;
                if (stream) stream.getTracks().forEach((t) => t.stop());
                stream = null;
                if (this.$refs.video) this.$refs.video.srcObject = null;
                if (this.state === 'on' || this.state === 'opening') this.state = 'idle';
            },

            flip() { this.facing = this.facing === 'environment' ? 'user' : 'environment'; this.stop(); this.start(); },

            async file(list) {
                this.over = false;
                const f = list && list[0];
                if (! f) return;
                if (! /^image\//.test(f.type)) { say('เลือกไฟล์รูปภาพนะคะ', 'error'); return; }
                this.stop(); this.reading = true; this.result = '';
                const src = URL.createObjectURL(f);
                try {
                    const read = await getReader(), img = new Image();
                    await new Promise((ok, no) => { img.onload = ok; img.onerror = no; img.src = src; });
                    let text = null;
                    // รูปใหญ่ย่อหลายขนาด QR เล็กในรูปใหญ่กับ QR เต็มรูปต้องใช้คนละขนาด
                    for (const max of [1200, 2000, 640]) {
                        const k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas'), pad = 24;
                        c.width = Math.round(img.naturalWidth * k) + pad * 2; c.height = Math.round(img.naturalHeight * k) + pad * 2;
                        const x = c.getContext('2d', { willReadFrequently: true });
                        x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, pad, pad, c.width - pad * 2, c.height - pad * 2);
                        text = await read(c).catch(() => null);
                        if (text) break;
                    }
                    if (text) this.found(text); else say('ไม่พบ QR หรือบาร์โค้ดในรูปนี้ ลองถ่ายให้ตรงและใกล้ขึ้นนะคะ', 'error');
                } catch (e) { say('อ่านรูปนี้ไม่ได้ ลองรูปอื่นนะคะ', 'error'); } finally {
                    URL.revokeObjectURL(src);
                    this.reading = false;
                    if (this.$refs.file) this.$refs.file.value = '';
                }
            },

            found(text) {
                this.stop();
                this.result = text;
                if (navigator.vibrate) navigator.vibrate(60);
                this.$nextTick(() => this.$refs.result.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
            },

            open() {
                if (! this.canOpen()) return;
                if (this.kind()[0] === 'url') window.open(this.result, '_blank', 'noopener,noreferrer'); else location.href = this.result;
            },

            async copy(text) {
                try { await navigator.clipboard.writeText(text); say('คัดลอกแล้ว', 'success'); } catch (e) { say('คัดลอกไม่ได้ กดค้างที่ข้อความแล้วคัดลอกเองนะคะ', 'error'); }
            },
        };
    }));
})();
