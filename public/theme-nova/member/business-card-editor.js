/**
 * หน้าแก้ไขบัตรแนะนำตัว (Alpine) — เลือกแบบ เปิด/ปิดข้อมูล ลากวางรูปและข้อความ แชร์ ดาวน์โหลด
 *
 * หน่วยตำแหน่งทั้งหมดเป็นมิลลิเมตรบนบัตร 90×54 ตรงกับ business-card.js และไฟล์พิมพ์
 */
function nvmBusinessCard(cfg) {
    const Card = window.TpBusinessCard;
    const clamp = (v, min, max) => Math.min(max, Math.max(min, v));
    const round = (v) => Math.round(v * 100) / 100;
    const same = (v) => JSON.parse(JSON.stringify(v));
    const touch = window.matchMedia('(pointer: coarse)').matches;
    const inApp = /Line\/|FBAN|FBAV|Instagram/i.test(navigator.userAgent);
    let uid = 0;
    let saveTimer = null;
    let previewTimer = null;
    let thumbTimer = null;
    let saving = null;
    let dirty = false;
    let drawing = false;
    let redraw = false;
    let thumbRun = 0;
    let drag = null;
    let readyFile = null;

    // Alpine ห่อ object เป็น proxy — PHP ส่ง array ว่างมาเป็น [] ต้องแปลงเป็น object ก่อนใส่คีย์
    const layout = same(cfg.state.layout);
    if (Array.isArray(layout.place)) layout.place = {};
    layout.texts.forEach((t) => { t.id = ++uid; });

    return {
        design: cfg.state.design,
        category: cfg.designs[cfg.state.design].category,
        title: cfg.state.title,
        line_id: cfg.state.line_id,
        visible: same(cfg.state.visible),
        is_shared: cfg.state.is_shared,
        layout: layout,
        photo: cfg.values.photo,
        customPhoto: cfg.customPhoto,
        share: cfg.share,
        side: 'front',
        sel: null, // null | 'photo' | id ของข้อความ
        photoMode: 'move',
        boxes: { photo: null, texts: [] },
        status: 'idle', // idle | saving | saved | invalid | error
        statusText: '',
        errors: {},
        busy: '',
        drawError: '',
        ready: null, // ไฟล์ที่สร้างเสร็จ รอแตะบันทึก (มือถือ)
        ask: null, // กล่องยืนยัน
        inApp: inApp,
        maxTexts: cfg.maxTexts,

        init() {
            this.draw();
            this.thumbs();
            this.showCategory();
            new ResizeObserver(() => this.draw()).observe(this.$refs.stage);
            document.addEventListener('visibilitychange', () => { if (document.hidden && dirty) this.save(true); });
            if (this.share.needsPreview) this.queuePreview();
        },

        /* ── ข้อมูลบนบัตร ─────────────────────────────── */

        value(key) {
            if (key === 'title') return this.title.trim() || cfg.defaultTitle;
            if (key === 'line') return this.line_id.trim();
            if (key === 'photo') return this.photo;
            return cfg.values[key];
        },

        /** มีเฉพาะช่องที่เปิดและมีค่า — ชุดเดียวกับที่เซิร์ฟเวอร์ส่งให้หน้าสาธารณะ */
        cardData(design) {
            const d = { name: cfg.values.name, qr: cfg.values.qr };
            Object.keys(this.visible).forEach((k) => { if (this.visible[k] && this.value(k)) d[k] = this.value(k); });
            d.layout = same({ place: this.layout.place[design] || null, crop: this.layout.crop, texts: this.layout.texts });
            return d;
        },

        renderArgs(design) {
            return { design: cfg.designs[design], data: this.cardData(design), base: { logos: cfg.logos } };
        },

        /* ── วาดตัวอย่าง ──────────────────────────────── */

        async draw() {
            if (drawing) { redraw = true; return; }
            drawing = true;
            try {
                do {
                    redraw = false;
                    const px = Math.min(1500, Math.max(320, this.$refs.stage.clientWidth * (window.devicePixelRatio || 1)));
                    const out = await Card.render(Object.assign(this.renderArgs(this.design), { side: this.side, dpi: px / Card.TRIM_W * 25.4 }));
                    const c = this.$refs.canvas;
                    c.width = out.width;
                    c.height = out.height;
                    c.getContext('2d').drawImage(out, 0, 0);
                    this.boxes = out.boxes;
                    this.drawError = '';
                } while (redraw);
            } catch (e) {
                // รูปสมาชิกเปิดไม่ได้ (เช่น รูป LINE หมดอายุ) → ใช้บัตรแบบไม่มีรูปไปก่อน
                if (this.photo && await Card.loadImage(this.photo).then(() => false, () => true)) {
                    this.photo = null;
                    redraw = false;
                    setTimeout(() => { this.draw(); this.thumbs(); }, 0);
                    return;
                }
                this.drawError = 'แสดงตัวอย่างไม่สำเร็จ ตรวจอินเทอร์เน็ตแล้วรีเฟรชหน้าอีกครั้ง';
            } finally {
                drawing = false;
            }
        },

        /** ภาพย่อเฉพาะหมวดที่เปิดอยู่ ใช้ข้อมูลจริงของสมาชิก วาดทีละใบไม่ให้หน้าหน่วง (หมวดอื่นยังไม่โหลดรูปพื้นหลัง) */
        async thumbs() {
            const run = ++thumbRun;
            for (const id of Object.keys(cfg.designs).filter((d) => cfg.designs[d].category === this.category)) {
                try {
                    const out = await Card.render(Object.assign(this.renderArgs(id), { side: 'front', dpi: 118 }));
                    if (run !== thumbRun) return;
                    const c = this.$root.querySelector('[data-thumb="' + id + '"]');
                    c.width = out.width;
                    c.height = out.height;
                    c.getContext('2d').drawImage(out, 0, 0);
                } catch (e) { /* ภาพย่อใบเดียวพลาด ไม่กระทบใบอื่น */ }
                await new Promise((r) => setTimeout(r, 0));
            }
        },

        changed() {
            this.draw();
            clearTimeout(thumbTimer);
            thumbTimer = setTimeout(() => this.thumbs(), 900);
            dirty = true;
            clearTimeout(saveTimer);
            saveTimer = setTimeout(() => this.save(), 700);
        },

        openCategory(id) {
            if (this.category === id) return;
            this.category = id;
            this.$refs.designs.scrollLeft = 0;
            this.showCategory();
            this.thumbs();
        },

        /** มือถือ: เลื่อนแถบหมวดให้เห็นหมวดที่เปิดอยู่ (เลื่อนเฉพาะแถบ ไม่ขยับทั้งหน้า) */
        showCategory() {
            this.$nextTick(() => {
                const bar = this.$refs.cats, on = bar.querySelector('.is-on');
                if (on) bar.scrollLeft = on.offsetLeft - bar.offsetLeft - (bar.clientWidth - on.offsetWidth) / 2;
            });
        },

        pick(id) {
            this.design = id;
            this.sel = null;
            this.changed();
        },

        flip(side) {
            this.side = side;
            this.sel = null;
            this.draw();
        },

        /* ── บันทึก ───────────────────────────────────── */

        async api(method, url, body, keepalive) {
            const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' };
            if (body && ! (body instanceof FormData)) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
            const res = await fetch(url, { method: method, headers: headers, body: body, keepalive: !! keepalive });
            const json = await res.json().catch(() => ({}));
            if (! res.ok) {
                const msg = { 401: 'หมดเวลาเข้าสู่ระบบ รีเฟรชหน้าแล้วเข้าใหม่', 419: 'หน้านี้เปิดค้างนานเกินไป รีเฟรชแล้วลองใหม่', 429: 'ทำรายการถี่เกินไป รอสักครู่แล้วลองใหม่' }[res.status];
                throw Object.assign(new Error(msg || (res.status < 500 && json.message) || 'ระบบขัดข้อง ลองใหม่อีกครั้ง'), { status: res.status, errors: json.errors });
            }
            return json;
        },

        /** บันทึกทีละคำขอ แก้ระหว่างรอจะบันทึกซ้ำรอบถัดไปด้วยค่าล่าสุด */
        save(keepalive) {
            clearTimeout(saveTimer);
            if (saving) return saving;
            saving = (async () => {
                while (dirty) {
                    dirty = false;
                    this.status = 'saving';
                    try {
                        const r = await this.api('PUT', cfg.urls.update, {
                            design: this.design, title: this.title.trim(), line_id: this.line_id.trim(),
                            visible: this.visible, layout: this.layout, is_shared: this.is_shared,
                        }, keepalive);
                        this.errors = {};
                        this.status = 'saved';
                        this.share = r.share;
                        if (r.share.needsPreview) this.queuePreview();
                    } catch (e) {
                        if (e.status === 422 && e.errors) {
                            this.status = 'invalid';
                            this.errors = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]]));
                            this.statusText = Object.values(this.errors)[0];
                        } else {
                            this.status = 'error';
                            this.statusText = e.status ? e.message : 'ไม่มีอินเทอร์เน็ต ยังไม่ได้บันทึก';
                            if (! dirty) { dirty = true; return; } // เก็บไว้ลองใหม่ ไม่วนยิงซ้ำทันที
                        }
                    }
                }
            })().finally(() => { saving = null; });
            return saving;
        },

        /** ก่อนแชร์หรือดาวน์โหลด ข้อมูลล่าสุดต้องผ่านการตรวจและบันทึกแล้ว */
        async flush() {
            if (saving) await saving;
            if (dirty) await this.save();
            if (this.status === 'invalid' || this.status === 'error') {
                window.showNotification(this.statusText, 'error');
                return false;
            }
            return true;
        },

        /* ── รูปสมาชิก ─────────────────────────────────── */

        async upload(ev) {
            const file = ev.target.files[0];
            ev.target.value = '';
            if (! file || this.busy) return;
            this.busy = 'photo';
            try {
                const form = new FormData();
                form.append('photo', await this.shrink(file), 'photo.jpg');
                const r = await this.api('POST', cfg.urls.photo, form);
                this.applyPhoto(r);
                this.layout.crop = { z: 1, x: 0.5, y: 0.25 };
                this.visible.photo = true;
                this.side = 'front';
                this.sel = 'photo';
                this.photoMode = 'crop';
                this.changed();
            } catch (e) {
                window.showNotification((e.errors && e.errors.photo && e.errors.photo[0]) || e.message, 'error');
            } finally {
                this.busy = '';
            }
        },

        /** ย่อในเครื่องก่อนส่ง — รูปมือถือ 10 MB เหลือไม่กี่ร้อย KB และไม่มีพิกัด GPS ติดไป */
        async shrink(file) {
            const url = URL.createObjectURL(file);
            try {
                const img = await new Promise((ok, no) => {
                    const i = new Image();
                    i.onload = () => ok(i);
                    i.onerror = () => no(new Error('เปิดรูปนี้ไม่ได้ ใช้ไฟล์ JPG หรือ PNG'));
                    i.src = url;
                });
                const s = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
                const c = document.createElement('canvas');
                c.width = Math.max(1, Math.round(img.naturalWidth * s));
                c.height = Math.max(1, Math.round(img.naturalHeight * s));
                const ctx = c.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, c.width, c.height);
                ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(img, 0, 0, c.width, c.height);
                return await this.blob(c, 'image/jpeg', 0.92);
            } finally {
                URL.revokeObjectURL(url);
            }
        },

        async profilePhoto() {
            if (this.busy) return;
            this.busy = 'photo';
            try {
                this.applyPhoto(await this.api('DELETE', cfg.urls.photo));
                this.layout.crop = { z: 1, x: 0.5, y: 0.25 };
                this.changed();
            } catch (e) {
                window.showNotification(e.message, 'error');
            } finally {
                this.busy = '';
            }
        },

        applyPhoto(r) {
            this.photo = r.photo;
            this.customPhoto = r.custom;
            this.share = r.share;
        },

        /** กรอบรูปของแบบนี้ (มม.) สร้างจากตำแหน่งเดิมของแบบเมื่อเริ่มปรับครั้งแรก */
        place() {
            if (! this.layout.place[this.design]) {
                const p = cfg.designs[this.design].photo;
                this.layout.place[this.design] = { x: p.x, y: p.y, s: 1 };
            }
            return this.layout.place[this.design];
        },

        photoScale() {
            const p = this.layout.place[this.design];
            return Math.round((p ? p.s : 1) * 100);
        },

        /** ย่อขยายโดยตรึงจุดกลางรูปไว้ */
        setPhotoScale(pct) {
            const p = this.place();
            const o = cfg.designs[this.design].photo;
            const s = clamp(pct / 100, 0.4, 2);
            p.x = round(p.x + o.w * (p.s - s) / 2);
            p.y = round(p.y + o.h * (p.s - s) / 2);
            p.s = round(s);
            this.keepPhotoIn();
            this.changed();
        },

        /** จุดกลางรูปต้องอยู่บนบัตรเสมอ จะได้ลากกลับมาได้ */
        keepPhotoIn() {
            const p = this.place();
            const o = cfg.designs[this.design].photo;
            p.x = round(clamp(p.x, -o.w * p.s / 2, Card.TRIM_W - o.w * p.s / 2));
            p.y = round(clamp(p.y, -o.h * p.s / 2, Card.TRIM_H - o.h * p.s / 2));
        },

        resetPhoto() {
            delete this.layout.place[this.design];
            this.layout.crop = { z: 1, x: 0.5, y: 0.25 };
            this.changed();
        },

        /* ── ข้อความเพิ่มเติม ──────────────────────────── */

        addText() {
            if (this.layout.texts.length >= this.maxTexts) return;
            const here = this.layout.texts.filter((t) => t.side === this.side).length;
            const t = { id: ++uid, t: 'พิมพ์ข้อความ', x: 32, y: 5 + here * 6, size: 3.2, color: 'accent', bold: true, side: this.side };
            this.layout.texts.push(t);
            this.sel = t.id;
            this.changed();
            this.$nextTick(() => { const el = document.getElementById('nvm-bc-t-' + t.id); if (el) { el.focus({ preventScroll: true }); el.select(); } });
        },

        removeText(id) {
            this.layout.texts = this.layout.texts.filter((t) => t.id !== id);
            this.sel = null;
            this.changed();
        },

        colorOf(key) { return cfg.designs[this.design].colors[key]; },

        textError(i) {
            return this.errors['layout.texts.' + i + '.t'] || '';
        },

        selectText(t) {
            if (this.side !== t.side) { this.side = t.side; this.draw(); }
            this.sel = t.id;
        },

        /* ── ลากวางบนบัตร ─────────────────────────────── */

        boxStyle(b) {
            if (! b) return 'display:none';
            return 'left:' + b.x / 0.9 + '%;top:' + b.y / 0.54 + '%;width:' + b.w / 0.9 + '%;height:' + b.h / 0.54 + '%';
        },

        startDrag(ev, kind, t) {
            if (ev.button) return;
            ev.preventDefault();
            this.sel = kind === 'text' ? t.id : 'photo';
            const b = kind === 'text' ? this.boxes.texts[this.layout.texts.indexOf(t)] : this.boxes.photo;
            if (! b) return;
            const resize = !! ev.target.closest('[data-grip]');
            const el = ev.currentTarget;
            el.focus({ preventScroll: true });
            el.setPointerCapture(ev.pointerId);
            const mm = Card.TRIM_W / this.$refs.stage.clientWidth;
            drag = { id: ev.pointerId, kind: kind, resize: resize, t: t, x: ev.clientX, y: ev.clientY, mm: mm, box: same(b), moved: false,
                crop: same(this.layout.crop), size: t ? t.size : 0, place: kind === 'photo' ? same(this.layout.place[this.design] || { x: b.x, y: b.y, s: 1 }) : null };
        },

        moveDrag(ev) {
            if (! drag || ev.pointerId !== drag.id) return;
            const dx = (ev.clientX - drag.x) * drag.mm;
            const dy = (ev.clientY - drag.y) * drag.mm;
            if (! drag.moved && Math.hypot(dx, dy) < 0.4) return;
            drag.moved = true;
            const grow = Math.max(0.1, 1 + Math.max(dx / drag.box.w, dy / drag.box.h));
            if (drag.kind === 'text') {
                if (drag.resize) {
                    drag.t.size = round(clamp(drag.size * grow, 1.8, 9));
                } else {
                    drag.t.x = round(clamp(drag.box.x + dx, 2, Card.TRIM_W - 2 - drag.box.w));
                    drag.t.y = round(clamp(drag.box.y + dy, 2, Card.TRIM_H - 2 - drag.box.h));
                }
            } else if (drag.resize) {
                const p = this.place();
                p.s = round(clamp(drag.place.s * grow, 0.4, 2));
                this.keepPhotoIn();
            } else if (this.photoMode === 'crop') {
                const c = this.layout.crop;
                if (drag.box.ox > 0.05) c.x = clamp(drag.crop.x - dx / drag.box.ox, 0, 1);
                if (drag.box.oy > 0.05) c.y = clamp(drag.crop.y - dy / drag.box.oy, 0, 1);
            } else {
                const p = this.place();
                p.x = drag.place.x + dx;
                p.y = drag.place.y + dy;
                this.keepPhotoIn();
            }
            this.draw();
        },

        endDrag(ev) {
            if (! drag || ev.pointerId !== drag.id) return;
            const moved = drag.moved;
            drag = null;
            if (moved) this.changed();
        },

        /** ปุ่มลูกศรขยับทีละ 0.5 มม. (Shift = 2 มม.) */
        nudge(ev, kind, t) {
            const d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[ev.key];
            if (! d) return;
            ev.preventDefault();
            const step = ev.shiftKey ? 2 : 0.5;
            if (kind === 'text') {
                const b = this.boxes.texts[this.layout.texts.indexOf(t)];
                t.x = round(clamp(b.x + d[0] * step, 2, Card.TRIM_W - 2 - b.w));
                t.y = round(clamp(b.y + d[1] * step, 2, Card.TRIM_H - 2 - b.h));
            } else if (this.photoMode === 'crop') {
                this.layout.crop.x = clamp(this.layout.crop.x + d[0] * step / 20, 0, 1);
                this.layout.crop.y = clamp(this.layout.crop.y + d[1] * step / 20, 0, 1);
            } else {
                const p = this.place();
                p.x += d[0] * step;
                p.y += d[1] * step;
                this.keepPhotoIn();
            }
            this.changed();
        },

        /* ── แชร์ ──────────────────────────────────────── */

        queuePreview() {
            clearTimeout(previewTimer);
            previewTimer = setTimeout(() => this.sendPreview(), 1800);
        },

        /** รูปตัวอย่างตอนวางลิงก์ใน LINE/Facebook — ส่งพลาดไม่กระทบลิงก์ แค่ขึ้นโลโก้แทนรูปบัตร */
        async sendPreview() {
            if (dirty || saving || ! this.share.needsPreview) return;
            const hash = this.share.hash;
            try {
                const c = await Card.render(Object.assign(this.renderArgs(this.design), { side: 'front', dpi: 1200 / Card.TRIM_W * 25.4 }));
                const form = new FormData();
                form.append('hash', hash);
                form.append('image', await this.blob(c, 'image/jpeg', 0.9), 'preview.jpg');
                await this.api('POST', cfg.urls.preview, form);
                if (this.share.hash === hash) this.share.needsPreview = false;
            } catch (e) { /* ดูคอมเมนต์ด้านบน */ }
        },

        async copyLink() {
            if (! await this.flush()) return;
            this.sendPreview();
            window.nvmCopy(this.share.url, 'คัดลอกลิงก์บัตรแล้ว');
        },

        lineShare() {
            return 'https://line.me/R/msg/text/?' + encodeURIComponent('บัตรแนะนำตัวของ ' + cfg.values.name + '\n' + (this.share.url || ''));
        },

        askReset() {
            this.ask = {
                title: 'เปลี่ยนลิงก์บัตรใหม่?', text: 'ลิงก์เดิมที่ส่งให้คนอื่นไปแล้วจะเปิดไม่ได้ ส่วน QR บนบัตรที่พิมพ์ไปแล้วยังใช้ได้ตามปกติ', ok: 'เปลี่ยนลิงก์',
                run: async () => {
                    try {
                        if (! await this.flush()) return;
                        this.share = (await this.api('POST', cfg.urls.reset)).share;
                        window.showNotification('เปลี่ยนลิงก์แล้ว', 'success');
                    } catch (e) { window.showNotification(e.message, 'error'); }
                },
            };
        },

        confirmAsk() {
            const a = this.ask;
            this.ask = null;
            if (a) a.run();
        },

        /* ── ดาวน์โหลด ─────────────────────────────────── */

        blob(canvas, type, q) {
            return new Promise((ok, no) => canvas.toBlob((b) => (b ? ok(b) : no(new Error('สร้างไฟล์ไม่สำเร็จ'))), type, q));
        },

        async exportImage() {
            await this.make('image', async () => {
                const c = await Card.render(Object.assign(this.renderArgs(this.design), { side: this.side, dpi: 600 }));
                return { blob: await this.blob(c, 'image/jpeg', 0.95), name: 'business-card-' + this.side + '.jpg', label: this.side === 'front' ? 'รูปหน้าบัตร' : 'รูปหลังบัตร' };
            });
        },

        async exportPdf(kind) {
            await this.make(kind, async () => ({
                blob: await window.TpBusinessCardPrint.pdf(kind, this.renderArgs(this.design)),
                name: kind === 'sheet' ? 'business-card-a4.pdf' : 'business-card-print.pdf',
                label: kind === 'sheet' ? 'PDF แผ่น A4' : 'PDF ส่งโรงพิมพ์',
            }));
        },

        async make(key, build) {
            if (this.busy) return;
            this.busy = key;
            try {
                if (! await this.flush()) return;
                const f = await build();
                if (! touch && ! inApp) { this.saveBlob(f); return; }
                // มือถือ: ให้แตะอีกครั้งในกล่องนี้ เพราะ iOS ยอมแชร์/บันทึกไฟล์เฉพาะตอนแตะสด ๆ
                readyFile = new File([f.blob], f.name, { type: f.blob.type });
                const image = f.blob.type === 'image/jpeg';
                this.ready = {
                    label: f.label, image: image,
                    src: image ? await new Promise((ok) => { const r = new FileReader(); r.onload = () => ok(r.result); r.readAsDataURL(f.blob); }) : '',
                    canShare: !! (navigator.canShare && navigator.canShare({ files: [readyFile] })),
                };
            } catch (e) {
                window.showNotification('สร้างไฟล์ไม่สำเร็จ ลองใหม่อีกครั้ง', 'error');
            } finally {
                this.busy = '';
            }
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
}
