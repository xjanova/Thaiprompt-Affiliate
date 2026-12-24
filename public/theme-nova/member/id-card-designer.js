/**
 * หน้าแอดมินปรับแบบบัตรสมาชิก/บัตรไรเดอร์ (Alpine) — ลากวางบนบัตรจริง หน่วยเป็นมิลลิเมตร
 *
 * cfg มาจาก Admin\IdCardController::designer · เซิร์ฟเวอร์จัดค่าทุกตัวให้อยู่ในขอบเขตอีกครั้งตอนบันทึก
 */
function idCardDesigner(cfg) {
    const spec = cfg.card.spec;
    const W = spec.size.w;
    const H = spec.size.h;
    const clone = (v) => JSON.parse(JSON.stringify(v));
    const clamp = (v, min, max) => Math.min(max, Math.max(min, v));
    const round = (v) => Math.round(v * 100) / 100;
    const LONG = { member: 'สุวรรณเกศินี ศรีวัฒนาพาณิชย์กุลชัย', rider: 'พงศ์พิพัฒน์ ศรีวัฒนาพาณิชย์กุล' };
    let drawing = false;
    let redraw = false;
    let drag = null;

    /** PHP ส่ง array ว่างมาเป็น [] ต้องเป็น object ก่อนใส่คีย์ */
    const prepare = (raw) => {
        const s = clone(raw);
        ['place', 'show'].forEach((k) => { if (Array.isArray(s[k])) s[k] = {}; });

        return s;
    };

    return {
        s: prepare(cfg.settings),
        uploadUrl: cfg.uploadUrl,
        arts: cfg.arts,
        side: 'front',
        sel: null,
        boxes: {},
        long: false,
        busy: '',
        dirty: false,
        applyAll: false,
        drawError: false,
        elements: Object.entries(spec.elements).map(([id, el]) => ({ id: id, name: el.name })),

        init() {
            this.draw();
            new ResizeObserver(() => this.draw()).observe(this.$refs.stage);
            this.$watch('s', () => { this.dirty = true; this.draw(); });
            this.$watch('long', () => this.draw());
            this.$watch('side', () => { this.sel = null; this.draw(); });
            window.addEventListener('beforeunload', (e) => { if (this.dirty) e.preventDefault(); });
        },

        /* ── วาดตัวอย่าง ──────────────────────────────── */

        design() {
            const art = this.arts.find((a) => a.id === this.s.artId);

            return Object.assign(clone(this.s), { art: this.s.upload ? this.uploadUrl : art.url });
        },

        async draw() {
            if (drawing) { redraw = true; return; }
            drawing = true;
            try {
                do {
                    redraw = false;
                    const px = Math.min(1500, this.$refs.stage.clientWidth * Math.max(1.5, window.devicePixelRatio || 1));
                    const data = this.long ? Object.assign({}, cfg.card.data, { name: LONG[cfg.type] }) : cfg.card.data;
                    const out = await window.TpIdCard.render({ spec: spec, design: this.design(), data: data, base: cfg.card.base, side: this.side, dpi: px / W * 25.4, guides: true });
                    const el = this.$refs.canvas;
                    el.width = out.width;
                    el.height = out.height;
                    el.getContext('2d').drawImage(out, 0, 0);
                    this.boxes = out.boxes;
                    this.drawError = false;
                } while (redraw);
            } catch (e) {
                this.drawError = true;
            } finally {
                drawing = false;
            }
        },

        /* ── ภาพพื้นหลังและสี ─────────────────────────── */

        pick(art) {
            this.s.artId = art.id;
            this.s.upload = null;
            this.s.tone = art.tone;
            this.s.veil = art.veil;
            this.s.colors = clone(art.colors);
        },

        async upload(e) {
            const file = e.target.files[0];
            e.target.value = '';
            if (! file || this.busy) return;
            this.busy = 'upload';
            try {
                const form = new FormData();
                form.append('image', file);
                const res = await this.post(cfg.urls.upload, form);
                this.uploadUrl = res.url;
                this.s.upload = res.path;
            } catch (err) {
                window.TpCardSay(err.message, 'error');
            } finally {
                this.busy = '';
            }
        },

        /* ── ตำแหน่ง ขนาด และการแสดง ──────────────────── */

        place(id) {
            return Object.assign({ x: spec.elements[id].x, y: spec.elements[id].y, s: 1 }, this.s.place[id]);
        },

        setPlace(id, patch) {
            const p = Object.assign(this.place(id), patch);
            this.s.place = Object.assign({}, this.s.place, { [id]: { x: round(clamp(p.x, 0, W - 2)), y: round(clamp(p.y, 0, H - 2)), s: round(clamp(p.s, id === 'qr' ? 0.85 : 0.5, 2)) } });
        },

        undoPlace(id) {
            const next = Object.assign({}, this.s.place);
            delete next[id];
            this.s.place = next;
        },

        hitStyle(id) {
            const b = this.boxes[id];

            return b ? 'left:' + b.x / W * 100 + '%;top:' + b.y / H * 100 + '%;width:' + b.w / W * 100 + '%;height:' + b.h / H * 100 + '%' : 'display:none';
        },

        nameOf(id) { return spec.elements[id] ? spec.elements[id].name : ''; },

        grab(e, id) {
            this.sel = id;
            const p = this.place(id);
            drag = { id: id, sx: e.clientX, sy: e.clientY, x: p.x, y: p.y, box: clone(this.boxes[id]), mm: W / this.$refs.stage.clientWidth };
            e.target.setPointerCapture(e.pointerId);
        },

        move(e) {
            if (! drag) return;
            const b = drag.box;
            // กรอบทั้งชิ้นต้องอยู่ในบัตร ห่างขอบตัด 2 มม.
            const dx = clamp((e.clientX - drag.sx) * drag.mm, 2 - b.x, Math.max(2 - b.x, W - 2 - b.w - b.x));
            const dy = clamp((e.clientY - drag.sy) * drag.mm, 2 - b.y, Math.max(2 - b.y, H - 2 - b.h - b.y));
            this.setPlace(drag.id, { x: drag.x + dx, y: drag.y + dy });
        },

        drop() { drag = null; },

        nudge(e, id) {
            const step = { ArrowLeft: [-0.25, 0], ArrowRight: [0.25, 0], ArrowUp: [0, -0.25], ArrowDown: [0, 0.25] }[e.key];
            if (! step) return;
            e.preventDefault();
            const p = this.place(id);
            this.setPlace(id, { x: p.x + step[0], y: p.y + step[1] });
        },

        /* ── เงื่อนไขหลังบัตร ─────────────────────────── */

        addRule() { if (this.s.texts.rules.length < 5) this.s.texts.rules.push(''); },

        removeRule(i) { this.s.texts.rules.splice(i, 1); },

        /* ── บันทึก ───────────────────────────────────── */

        async post(url, body) {
            const json = ! (body instanceof FormData);
            const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content };
            if (json) headers['Content-Type'] = 'application/json';
            const res = await fetch(url, { method: 'POST', headers: headers, body: json ? JSON.stringify(body) : body }).catch(() => null);
            if (! res) throw new Error('เชื่อมต่อไม่ได้ ตรวจอินเทอร์เน็ตแล้วลองใหม่');
            const data = await res.json().catch(() => ({}));
            if (! res.ok) {
                const first = data.errors ? Object.values(data.errors)[0][0] : '';
                throw new Error(res.status === 419 ? 'หน้านี้เปิดค้างไว้นาน รีเฟรชแล้วลองใหม่' : first || (res.status < 500 && data.message) || 'ทำรายการไม่สำเร็จ ลองใหม่อีกครั้ง');
            }

            return data;
        },

        async save() {
            if (this.busy) return;
            if (this.applyAll && ! await window.trAsk('ตำแหน่ง ขนาด การเปิด/ปิด และข้อความของบัตรสมาชิกทุกระดับจะเปลี่ยนตามแบบนี้ สีและภาพพื้นหลังของแต่ละระดับคงเดิม', { title: 'ใช้การจัดวางนี้กับทุกระดับ', ok: 'บันทึกทุกระดับ' })) return;
            this.busy = 'save';
            try {
                const res = await this.post(cfg.urls.save, { type: cfg.type, rank_level: cfg.level, design: this.s, apply_all: this.applyAll });
                this.dirty = false;
                this.applyAll = false;
                window.TpCardSay(res.message, 'success');
            } catch (e) {
                window.TpCardSay(e.message, 'error');
            } finally {
                this.busy = '';
            }
        },

        async reset() {
            if (this.busy || ! await window.trAsk('ค่าที่ปรับไว้ของบัตรนี้จะหายทั้งหมด และย้อนกลับไม่ได้', { title: 'กลับไปใช้แบบเริ่มต้น', ok: 'ใช้แบบเริ่มต้น', tone: 'danger' })) return;
            this.busy = 'reset';
            try {
                const res = await this.post(cfg.urls.reset, { type: cfg.type, rank_level: cfg.level });
                this.s = prepare(cfg.defaults);
                this.sel = null;
                this.$nextTick(() => { this.dirty = false; });
                window.TpCardSay(res.message, 'success');
            } catch (e) {
                window.TpCardSay(e.message, 'error');
            } finally {
                this.busy = '';
            }
        },

        async go(url) {
            if (this.dirty && ! await window.trAsk('มีการแก้ไขที่ยังไม่ได้บันทึก ไปหน้าอื่นแล้วจะหาย', { title: 'ยังไม่ได้บันทึก', ok: 'ไปโดยไม่บันทึก', tone: 'danger' })) {
                this.$refs.target.value = [...this.$refs.target.options].find((o) => o.defaultSelected).value;
                return;
            }
            this.dirty = false;
            location.href = url;
        },
    };
}
