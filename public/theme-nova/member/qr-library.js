/**
 * คลัง QR และหน้าสถิติ — วาดรูปย่อจากค่าการแต่งที่เก็บไว้ (เซิร์ฟเวอร์ไม่เก็บไฟล์ภาพ)
 *
 * ต้องโหลดก่อน: vendor/qr-libs.js, qr-art.js · ค่าจากหน้า: <script id="qr-library-config">
 * ปักดาว ลบ แก้ปลายทาง เปิดปิดลิงก์ และดาวน์โหลด PNG ทำได้จากหน้าคลัง/สถิติโดยไม่ต้องเข้าสตูดิโอ
 */
(function () {
    'use strict';

    const { STYLE, CARD, BAR } = window.QrArt;
    const config = () => JSON.parse(document.getElementById('qr-library-config').textContent);
    const say = (message, type) => window.showNotification
        ? window.showNotification(message, type)
        : window.dispatchEvent(new CustomEvent('notify', { detail: { message, type } }));

    /** วาดหนึ่งแถวของคลังลงผืนภาพ */
    async function drawRow(canvas, row, cfg, width) {
        const s = row.settings || {};
        if (row.type === 'barcode') {
            return window.QrArt.drawBar(canvas, row.encoded, row.format, Object.assign({}, BAR, s.bar), width > 900 ? 6 : 3);
        }
        const job = { text: row.encoded, style: Object.assign({}, STYLE, s.style), card: Object.assign({}, CARD, s.card), photoUrl: row.image, assets: cfg.assets, posters: cfg.options.posters };
        (await window.QrArt.prepare(job)).draw(canvas, width);

        return true;
    }

    async function call(cfg, method, url, body) {
        let r;
        try {
            r = await fetch(url, { method, credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body ? { 'Content-Type': 'application/json' } : {}), body: body ? JSON.stringify(body) : undefined });
        } catch (e) { throw new Error('เชื่อมต่ออินเทอร์เน็ตไม่ได้ ลองใหม่อีกครั้งนะคะ'); }
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.success !== false) return d;
        if (r.status === 419 || r.status === 401) throw new Error('เปิดหน้านี้ทิ้งไว้นาน กรุณารีเฟรชหน้าแล้วลองใหม่');
        if (r.status === 422) throw new Error((d.errors && Object.values(d.errors)[0][0]) || d.message || 'ข้อมูลยังไม่ถูกต้อง');
        throw new Error('ระบบขัดข้องชั่วคราว ลองใหม่อีกครั้งนะคะ');
    }

    async function copy(text) {
        try {
            await navigator.clipboard.writeText(text);
            say('คัดลอกลิงก์แล้ว', 'success');
        } catch (e) { say('คัดลอกไม่ได้ กดค้างที่ลิงก์แล้วคัดลอกเองนะคะ', 'error'); }
    }

    const shared = (cfg) => ({
        busy: '',
        url(name, id) { return cfg.urls[name].replace('__ID__', id); },
        copy,

        async run(name, job) {
            if (this.busy) return;
            this.busy = name;
            try { await job(); } catch (e) { say(e.message, 'error'); } finally { this.busy = ''; }
        },

        draw(canvas, row, width) {
            (document.fonts ? document.fonts.ready : Promise.resolve())
                .then(() => drawRow(canvas, row, cfg, width || 480))
                .catch(() => { canvas.hidden = true; });
        },
    });

    document.addEventListener('alpine:init', () => {
        window.Alpine.data('qrLibrary', () => {
            const cfg = config();

            return Object.assign(shared(cfg), {
                rows: cfg.rows,
                gone: null, // แถวที่กำลังถามยืนยันลบ

                init() {
                    // วาดเมื่อเลื่อนมาถึง หน้าไม่ค้างแม้มีหลายอัน
                    const see = new IntersectionObserver((list) => list.filter((e) => e.isIntersecting).forEach((e) => {
                        see.unobserve(e.target);
                        const row = this.rows.find((r) => r.id === Number(e.target.dataset.id));
                        if (row) this.draw(e.target, row);
                    }), { rootMargin: '300px' });
                    this.$nextTick(() => this.$root.querySelectorAll('canvas[data-id]').forEach((el) => see.observe(el)));
                },

                star(row) {
                    return this.run('star' + row.id, async () => {
                        row.is_favorite = (await call(cfg, 'POST', this.url('favorite', row.id))).is_favorite;
                    });
                },

                remove() {
                    const row = this.gone;

                    return this.run('remove', async () => {
                        await call(cfg, 'DELETE', this.url('destroy', row.id));
                        this.gone = null;
                        location.reload(); // จำนวนรวมและเลขหน้าเปลี่ยนตาม
                    });
                },
            });
        });

        window.Alpine.data('qrDetail', () => {
            const cfg = config();

            return Object.assign(shared(cfg), {
                row: cfg.row,
                edit: false,
                target: cfg.row.source_type ? '' : cfg.row.content,
                asking: false,

                init() { this.$nextTick(() => this.draw(this.$refs.pic, this.row, 800)); },

                /** เปลี่ยนปลายทางของลิงก์ติดตาม — QR ที่พิมพ์ไปแล้วไม่ต้องพิมพ์ใหม่ */
                move() {
                    return this.run('move', async () => {
                        await call(cfg, 'PUT', this.url('update', this.row.id), { content: this.target.trim() });
                        location.reload();
                    });
                },

                toggle() {
                    return this.run('toggle', async () => {
                        const r = await call(cfg, 'PUT', this.url('update', this.row.id), { is_active: ! this.row.is_active });
                        this.row.is_active = r.data.is_active;
                        say(this.row.is_active ? 'เปิดลิงก์แล้ว' : 'ปิดลิงก์แล้ว คนที่สแกนจะเห็นว่าลิงก์นี้ปิดอยู่', 'success');
                    });
                },

                download() {
                    return this.run('download', async () => {
                        const c = document.createElement('canvas');
                        await drawRow(c, this.row, cfg, 2048);
                        const blob = await window.QrArt.toBlob(c), a = document.createElement('a');
                        a.href = URL.createObjectURL(blob);
                        a.download = (this.row.title || 'qr').replace(/[\\/:*?"<>|]+/g, ' ').trim().slice(0, 60) + '.png';
                        document.body.appendChild(a); a.click(); a.remove();
                        setTimeout(() => URL.revokeObjectURL(a.href), 30000);
                    });
                },

                remove() {
                    return this.run('remove', async () => {
                        await call(cfg, 'DELETE', this.url('destroy', this.row.id));
                        location.href = cfg.library;
                    });
                },
            });
        });
    });
})();
