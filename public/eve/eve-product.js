/**
 * น้อง Eve ลงสินค้าจากรูปถ่าย — ตัวทำงานของการ์ดในแชท (resources/views/components/eve/product-helper.blade.php)
 *
 * อยู่ในขอบเขต Alpine ของ eveWidget(): this.open / messages / scroll() / speak() / noEmoji() / productCard เป็นของแชท
 * ข้อมูลและราคาทั้งหมดมาจากเซิร์ฟเวอร์ (draft) — ไฟล์นี้ไม่คำนวณเงินเอง
 */
function eveProduct(config) {
    var MAX_SIDE = 1600, POLL_MS = 3000;
    // จำการ์ดไว้เอง: ปุ่มที่ถูกกดมักถูกถอดออกจากหน้าเมื่อสถานะเปลี่ยน แล้ว $refs / $root ของปุ่มนั้นจะหาอะไรไม่เจออีก
    var card = null;

    return {
        draft: null,
        editing: false,
        form: {},
        working: '',        // photo | save | confirm | state | cancel
        error: '',
        errorLink: null,
        notice: '',
        inApp: !!window.ReactNativeWebView,   // แอปมือถือ: จ่ายค่าบริการดิจิทัลในแอปไม่ได้ (กติกา Google Play)
        hasCamera: window.matchMedia('(pointer: coarse)').matches,   // คอมไม่มีกล้องหลัง ปุ่มถ่ายจะเปิดหน้าต่างเดียวกับเลือกไฟล์ → โชว์ปุ่มเดียว
        evpAsked: '',
        evpTimer: null,
        evpSettle: null,
        evpSeq: 0,
        evpKey: 0,
        evpLoaded: false,

        init() {
            card = this.$el;
            // เปิดแชทครั้งแรก → เอาสินค้าที่ทำค้างไว้กลับมา (เช่น กลับมาจากหน้าเติมเงิน)
            this.$watch('open', (open) => {
                if (!open || this.evpLoaded) return;
                this.evpLoaded = true;
                this.restore();
            });
        },

        // ───────── เรียกเซิร์ฟเวอร์ ─────────

        async call(method, url, body) {
            var form = body instanceof FormData;
            var res, data = null;
            try {
                res = await fetch(url, {
                    method: method,
                    headers: Object.assign({
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrf,
                    }, body && !form ? { 'Content-Type': 'application/json' } : {}),
                    body: body ? (form ? body : JSON.stringify(body)) : undefined,
                });
                data = await res.json().catch(() => null);
            } catch (e) {
                return { ok: false, offline: true, message: 'เชื่อมต่อไม่ได้ค่ะ ตรวจอินเทอร์เน็ตแล้วลองใหม่นะคะ' };
            }
            if (res.ok && data && data.success) return { ok: true, draft: data.draft, notes: data.notes || [] };

            var message = res.status === 419 || res.status === 401 ? 'หน้านี้เปิดค้างไว้นานค่ะ รีเฟรชหน้าแล้วทำต่อได้เลย ข้อมูลที่บันทึกไว้แล้วยังอยู่'
                : res.status === 429 ? 'ทำรายการถี่ไปนิดค่ะ รอสักครู่แล้วลองใหม่นะคะ'
                : res.status === 413 ? 'รูปใหญ่เกินไปค่ะ ลองเลือกรูปที่เล็กลง'
                : (data && data.code && data.message) || 'ทำรายการไม่สำเร็จค่ะ ลองใหม่อีกครั้งนะคะ';

            return { ok: false, offline: res.status >= 500 && !(data && data.code), message: message, draft: data && data.draft, code: data && data.code, link: data && data.data && data.data.url ? { url: data.data.url, label: data.data.url_label || 'ไปทำขั้นตอนนี้' } : null };
        },

        /** ทำงาน 1 อย่างแล้วอัปเดตการ์ด — คืนผลให้ผู้เรียกใช้ต่อ */
        async run(kind, method, url, body) {
            if (this.working) return { ok: false };
            this.working = kind; this.clear();
            var result = await this.call(method, url, body);
            this.working = '';
            if (result.draft) this.show(result.draft);
            if (!result.ok) this.fail(result.message, result.link);
            else if (result.notes.length) this.notice = result.notes.join(' ');

            return result;
        },

        clear() { this.error = ''; this.errorLink = null; this.notice = ''; },

        fail(message, link) {
            this.error = message; this.errorLink = link || null;
            this.$nextTick(() => { var el = card.querySelector('.evp-alert'); if (el) el.scrollIntoView({ block: 'nearest' }); });
        },

        /** เลื่อนให้เห็นข้อความล่าสุดของ Eve (หรือหัวการ์ด) — เลื่อนสุดล่างเลยจะข้ามคำถามและบททวน */
        settle(selector) {
            clearTimeout(this.evpSettle);
            var go = () => {
                var list = card.closest('.eve-body-c'), found = list ? list.querySelectorAll(selector || '.eve-msg') : [];
                if (!found.length) return;
                list.scrollTop += found[found.length - 1].getBoundingClientRect().top - list.getBoundingClientRect().top - 10;
            };
            // เลื่อนซ้ำหลังวาดเสร็จ: Alpine แสดงการ์ดใหม่ในเฟรมถัดไป เลื่อนครั้งแรกอาจติดก้นรายการที่ยังสั้นอยู่
            this.evpSettle = setTimeout(() => { go(); requestAnimationFrame(() => requestAnimationFrame(go)); }, 150);
        },

        show(draft) {
            this.draft = draft && draft.status !== 'cancelled' ? draft : null;
            this.productCard = !this.draft ? '' : (this.draft.status === 'done' ? 'done' : 'open');
            if (!this.draft || !this.editable()) this.editing = false;
            this.poll();
        },

        // ───────── เปิด / เก็บข้อมูล ─────────

        async restore() {
            var result = await this.call('GET', config.urls.show);
            // รอให้แชทเติมบทสนทนาเก่า/คำทักทายก่อน ไม่งั้นข้อความนี้จะไปอยู่เหนือของเก่า
            for (var i = 0; i < 40 && !this.messages.length; i++) await new Promise((done) => setTimeout(done, 150));
            if (!result.ok || !result.draft || this.draft) return;
            this.show(result.draft);
            this.say(this.draft.status === 'processing' ? 'Eve กำลังทำสินค้าชิ้นก่อนให้อยู่ค่ะ เสร็จแล้วจะขึ้นในการ์ดนี้' : 'มีสินค้าที่ทำค้างไว้ค่ะ ทำต่อจากเดิมได้เลย', this.draft.question);
        },

        /** ปุ่มกล้องในแชท หรือปุ่มในหน้าลงสินค้า */
        async begin(channel) {
            this.evpLoaded = true;
            if (!this.open) await this.toggle();
            if (this.draft && this.draft.status === 'done') this.close();
            if (this.draft) { this.settle(); return; }
            var result = await this.run('state', 'POST', config.urls.start, { channel: channel || null });
            if (result.ok) {
                var d = this.draft, fresh = !d.photo && !d.fields.name;
                this.say(fresh ? 'Eve ช่วยคิดราคา แต่งรูป และลงสินค้าให้ค่ะ' + (d.fee > 0 ? ' ค่าบริการครั้งละ ' + d.fee_text + ' หักตอนกด OK หลังทวนข้อมูลแล้วเท่านั้น' : '') : 'มีสินค้าที่ทำค้างไว้ค่ะ ทำต่อจากเดิมได้เลย', d.question);
            } else if (result.message) { this.clear(); this.say(result.message, null, result.link); }
        },

        /** ร่างที่มากับคำตอบในแชท (เซิร์ฟเวอร์ถามคำถามถัดไปในข้อความให้แล้ว) */
        receive(draft) {
            this.clear();
            this.editing = false;
            this.evpLoaded = true;
            this.show(draft);
            this.evpAsked = this.draft && this.draft.question ? this.draft.question.key : '';
            this.settle();
        },

        /** ให้ Eve พูดในแชท + คำถามถัดไปพร้อมปุ่มตอบด่วน */
        say(text, question, link) {
            var content = [text, question ? question.text : ''].filter(Boolean).join('\n');
            this.evpAsked = question ? question.key : '';
            if (!content) return;
            this.messages.push({ role: 'assistant', content: this.noEmoji(content), actions: (question ? question.chips : []).concat(link ? [link] : []) });
            this.settle();
            this.speak(content);
        },

        /** หลังแก้จากการ์ด: ถามข้อถัดไปเฉพาะเมื่อคำถามเปลี่ยน */
        askNext() {
            if (!this.draft || !this.editable()) return;
            var question = this.draft.question;
            if (question && question.key !== this.evpAsked) this.say('', question);
            else if (!question && this.evpAsked) this.say('ข้อมูลครบแล้วค่ะ ตรวจในการ์ดก่อน ถ้าถูกต้องกด OK ได้เลย');
        },

        async upload(event) {
            var input = event.target, file = input.files && input.files[0];
            if (!file || this.working) return;
            this.working = 'photo'; this.clear();
            var body = new FormData();
            try {
                body.append('photo', await this.shrink(file), 'photo.jpg');
            } catch (e) {
                body.append('photo', file); // เบราว์เซอร์ย่อไม่ได้ → ส่งไฟล์เดิม ให้เซิร์ฟเวอร์ตัดสิน
            }
            if (this.draft && this.draft.channel) body.append('channel', this.draft.channel);
            input.value = '';
            this.working = '';
            var result = await this.run('photo', 'POST', config.urls.photo, body);
            if (result.ok) this.askNext();
        },

        /** รูปที่แนบจากช่องพิมพ์ของแชท (มีข้อความมาด้วย = ข้อมูลสินค้า ส่งต่อให้อ่านหลังรูปขึ้นแล้ว) */
        async takePhoto(detail) {
            if (!detail || !detail.file) return;
            this.evpLoaded = true;
            if (this.draft && this.draft.status === 'done') this.close();
            await this.upload({ target: { files: [detail.file] } });
            if (!this.draft) {
                // ยังไม่มีการ์ดให้แสดงข้อผิดพลาด → บอกในแชท
                var message = this.error, link = this.errorLink;
                this.clear();
                if (message) this.say(message, null, link);
                if (detail.text) this.input = detail.text;
            } else if (detail.text) { this.input = detail.text; this.send(); }
        },

        /** ย่อรูปก่อนส่ง — รูปจากกล้องมือถือ 5-12MB ส่งผ่านเน็ตมือถือช้าและชนเพดานอัปโหลด */
        async shrink(file) {
            var bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            var scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
            var canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale); canvas.height = Math.round(bitmap.height * scale);
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            if (bitmap.close) bitmap.close();

            return new Promise((resolve, reject) => canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('blob')), 'image/jpeg', 0.9));
        },

        async patch(fields, channel) {
            var result = await this.run('save', 'PATCH', config.urls.update, Object.assign({ draft: this.draft.id, fields: fields }, channel ? { channel: channel } : {}));
            if (result.ok) this.askNext();

            return result;
        },

        // ───────── ฟอร์ม ─────────

        edit() {
            var f = this.draft.fields, text = (v) => v === null || v === undefined ? '' : String(v);
            this.form = {
                name: text(f.name), category_id: text(f.category_id), cost: text(f.cost), profit: text(f.profit), profit_unit: f.profit_unit || 'baht',
                price: text(f.price), pv: text(f.pv), quantity: text(f.quantity), unit: text(f.unit), made_to_order: !!f.made_to_order, description: text(f.description),
                addons: (f.addons || []).map((a) => ({ key: ++this.evpKey, name: a.name, price: String(a.price), kind: a.kind })),
            };
            this.clear();
            this.editing = true;
        },

        addAddon() { this.form.addons.push({ key: ++this.evpKey, name: '', price: '', kind: 'topping' }); },

        async saveForm() {
            var f = this.form, orNull = (v) => String(v).trim() === '' ? null : v;
            var bad = f.addons.find((a) => a.name.trim() !== '' && String(a.price).trim() === '');
            if (bad) { this.fail('ใส่ราคาเพิ่มของ "' + bad.name.trim() + '" ด้วยค่ะ ถ้าไม่บวกเงินใส่ 0'); return; }
            var fields = {
                name: orNull(f.name), category_id: orNull(f.category_id), cost: orNull(f.cost), profit: orNull(f.profit), profit_unit: f.profit_unit, price: orNull(f.price),
                quantity: orNull(f.quantity), unit: orNull(f.unit), made_to_order: f.made_to_order, description: orNull(f.description),
                addons: f.addons.filter((a) => a.name.trim() !== '').map((a) => ({ name: a.name.trim(), price: a.price, kind: a.kind })),
            };
            if (this.draft.uses_pv) fields.pv = orNull(f.pv);
            this.editing = false;
            var said = this.messages.length;
            var result = await this.patch(fields);
            if (!result.ok) this.editing = true; // บันทึกไม่ได้ → สิ่งที่พิมพ์ต้องไม่หาย
            else if (this.messages.length === said) this.settle('.evp-card'); // แก้เสร็จ → เห็นบททวนตั้งแต่บรรทัดแรก
        },

        // ───────── กด OK / รอผล ─────────

        async confirmPay() {
            if (!this.draft || !this.draft.ready || this.working) return;
            var id = this.draft.id, attempt = this.draft.attempt;
            this.stopSpeak();
            this.working = 'confirm'; this.clear();
            // บางเซิร์ฟเวอร์ตอบกลับช้าเพราะเริ่มทำรูปไปแล้ว → ถามสถานะคู่ไปด้วย การ์ดจะเปลี่ยนทันทีที่เริ่ม
            this.poll(true);
            var result = await this.call('POST', config.urls.confirm, { draft: id, revision: this.draft.revision });
            this.working = '';
            this.stopPoll();
            if (!this.draft || this.draft.status === 'processing') this.poll();
            if (!this.draft || this.draft.id !== id || this.draft.attempt !== attempt) return; // สถานะจริงมาถึงก่อนแล้ว
            if (result.offline) {
                // เน็ตหลุดหลังกด: เงินอาจถูกหักแล้ว → ถามสถานะจริงก่อน ห้ามเดา (กดซ้ำก็ไม่หักซ้ำ)
                this.fail('การเชื่อมต่อขาดหลังกด OK กำลังเช็กว่าเริ่มทำแล้วหรือยัง ไม่หักเงินซ้ำแน่นอนค่ะ');
                this.poll(true);
                return;
            }
            if (result.draft) this.arrive(result.draft);
            if (!result.ok) this.fail(result.message, result.link);
        },

        stopPoll() { this.evpSeq++; clearTimeout(this.evpTimer); },

        poll(force) {
            this.stopPoll();
            if (!this.draft || !(force || this.draft.status === 'processing')) return;
            var id = this.draft.id, seq = this.evpSeq;
            this.evpTimer = setTimeout(async () => {
                var result = await this.call('GET', config.urls.show + '?draft=' + encodeURIComponent(id));
                if (seq !== this.evpSeq || !this.draft || this.draft.id !== id) return;
                if (!result.ok || !result.draft) { this.poll(true); return; }
                // attempt = รอบที่หักเงิน: ยังเลขเดิม = เซิร์ฟเวอร์ยังไม่ได้เริ่มรอบนี้
                if (result.draft.attempt === this.draft.attempt && this.editable()) {
                    if (this.working === 'confirm') this.poll(true);
                    else this.fail('ยังไม่ได้เริ่มทำ และยังไม่หักเงินค่ะ กด OK ใหม่ได้เลย');
                    return;
                }
                this.clear();
                this.arrive(result.draft);
            }, POLL_MS);
        },

        /** สถานะใหม่จากเซิร์ฟเวอร์ → เปลี่ยนการ์ดและบอกในแชทครั้งเดียวต่อการเปลี่ยน 1 ครั้ง */
        arrive(draft) {
            var before = this.draft.status + this.draft.attempt;
            this.show(draft);
            if (!this.draft || this.draft.status + this.draft.attempt === before) return;
            if (this.draft.status === 'processing') this.say('รับทราบค่ะ Eve กำลังแต่งรูปและลงสินค้าให้ ปกติใช้เวลา 1 ถึง 2 นาที');
            else if (this.draft.status === 'done') { this.emotion = 'happy'; this.say('ลงสินค้าให้เรียบร้อยแล้วค่ะ เลือกได้ว่าจะใช้รูปไหนเป็นรูปหลัก และเข้าไปแก้ไขเพิ่มได้ทุกช่อง'); }
            else if (this.draft.status === 'failed') this.say(this.draft.message + ' ข้อมูลยังอยู่ครบ แก้หรือกด OK ใหม่ได้ค่ะ');
        },

        async mainPhoto(kind) {
            if (this.draft.main_photo !== kind) await this.run('save', 'POST', config.urls.mainPhoto, { draft: this.draft.id, kind: kind });
        },

        async refresh() { return this.run('state', 'GET', config.urls.show + '?draft=' + encodeURIComponent(this.draft.id)); },

        /** กลับมาจากแท็บเติมเงิน → ยอดในการ์ดต้องเป็นยอดล่าสุด */
        refreshBalance() { if (this.draft && this.open && !this.editing && !this.draft.enough && this.editable() && !this.working) this.refresh(); },

        async cancel() {
            if (!confirm('ยกเลิกสินค้านี้ใช่ไหมคะ? รูปและข้อมูลที่กรอกไว้จะถูกลบ (ยังไม่มีการหักเงิน)')) return;
            var result = await this.run('cancel', 'POST', config.urls.cancel, { draft: this.draft.id });
            if (result.ok) this.say('ยกเลิกแล้วค่ะ ไม่มีการหักเงิน');
        },

        close() { this.draft = null; this.productCard = ''; this.stopPoll(); },

        another() { var channel = this.draft.channel; this.close(); this.begin(channel); },

        // ───────── ข้อความบนการ์ด ─────────

        editable() { return !!this.draft && ['collecting', 'failed'].includes(this.draft.status); },

        title() {
            return { processing: 'กำลังทำให้อยู่ค่ะ', done: 'ลงสินค้าแล้ว', failed: 'รอบที่แล้วทำไม่สำเร็จ' }[this.draft.status]
                || (this.draft.recap ? 'พร้อมลงสินค้า' : 'ลงสินค้ากับน้อง Eve');
        },

        workingText() { return { photo: 'กำลังส่งรูป', save: 'กำลังบันทึก', confirm: 'กำลังตรวจสินค้าและเริ่มทำ', state: 'กำลังโหลด', cancel: 'กำลังยกเลิก' }[this.working] || ''; },

        noted() {
            var f = this.draft.fields, num = (v) => Number(v).toLocaleString('th-TH', { maximumFractionDigits: 2 }), rows = [];
            var add = (label, value, show) => { if (show) rows.push([label, value]); };
            var category = (this.draft.categories || []).find((c) => c.id === f.category_id);
            add('ชื่อ', f.name, f.name);
            add('ต้นทุน', num(f.cost) + ' บาท', f.cost !== null);
            add('กำไรที่อยากได้', num(f.profit) + (f.profit_unit === 'percent' ? '% ของต้นทุน' : ' บาท'), f.profit !== null);
            add('ราคาขาย', num(f.price) + ' บาท', f.price !== null);
            add('PV', num(f.pv), this.draft.uses_pv && f.pv !== null);
            add('หมวด', category && category.name, category);
            add('จำนวน', f.made_to_order ? 'ทำตามสั่ง' : num(f.quantity) + ' ' + (f.unit || 'ชิ้น'), f.made_to_order || f.quantity !== null);
            add('ตัวเลือกเสริม', (f.addons || []).map((a) => a.name + ' +' + num(a.price)).join(' · '), (f.addons || []).length);

            return rows;
        },
    };
}
