/**
 * หน้าสร้าง QR และบาร์โค้ด (Alpine) — เลือกเนื้อหา แต่งสวย ทำป้าย ดาวน์โหลด พิมพ์ เก็บเข้าคลัง
 *
 * ต้องโหลดก่อน: vendor/qr-libs.js · qr-art.js · card-export.js · business-card-print.js
 * ค่าตั้งต้นมาจาก <script id="qr-studio-config"> (QrBarcodeController::index)
 */
(function () {
    'use strict';

    const { STYLE, CARD, BAR } = window.QrArt;
    const FIELDS = { url: '', line: '', phone: '', ssid: '', pass: '', sec: 'WPA', hide: '', name: '', org: '', role: '', tel: '', mail: '', web: '', addr: '', text: '', place: '', mailto: '', subject: '', body: '', smsto: '', smsbody: '' };
    const USES = { url: ['url'], line: ['line'], phone: ['phone'], wifi: ['ssid', 'pass', 'sec', 'hide'], vcard: ['name', 'org', 'role', 'tel', 'mail', 'web', 'addr'], text: ['text'], map: ['place'], email: ['mailto', 'subject', 'body'], sms: ['smsto', 'smsbody'] };
    const LINKS = ['url', 'product', 'mine', 'line', 'map'];
    const KEEP = 'tp_qr_style_v1', DRAFT = 'tp_qr_draft_v1';

    // แบบสำเร็จรูป — ทุกแบบผ่านตัวตรวจว่าสแกนง่าย
    const LOOKS = [
        { id: 'navy', name: 'กรมท่าเรียบหรู', s: {} },
        { id: 'thai', name: 'ทองไทย', s: { body: 'soft', frame: 'thai', ball: 'diamond', fill: 'linear', c1: '#6b4a12', c2: '#946714', bg: '#fffaf0' } },
        { id: 'royal', name: 'กรมท่าแต้มทอง', s: { body: 'dots', frame: 'thai', ball: 'diamond', eyeball: '#946714' } },
        { id: 'leaf', name: 'ใบไม้สด', s: { body: 'leaf', frame: 'leaf', ball: 'leaf', fill: 'linear', c1: '#14532d', c2: '#2f7a35', bg: '#fbfff6' } },
        { id: 'cafe', name: 'กาแฟอุ่น', s: { body: 'dots', frame: 'circle', ball: 'circle', c1: '#4a2f1d', c2: '#4a2f1d', bg: '#fdf6ec' } },
        { id: 'sweet', name: 'ชมพูหวาน', s: { body: 'dots', frame: 'rounded', ball: 'circle', fill: 'linear', c1: '#b02a63', c2: '#7b2d8b', bg: '#fff8fb' } },
        { id: 'sky', name: 'ฟ้าสดใส', s: { fill: 'linear', c1: '#0b57c2', c2: '#0a6f7a', bg: '#f7fbff' } },
        { id: 'lucky', name: 'แดงมงคล', s: { body: 'lines', c1: '#a3121b', c2: '#a3121b', eyeball: '#8a5a06', bg: '#fffaf3' } },
        { id: 'mystic', name: 'ม่วงสายมู', s: { body: 'diamond', frame: 'thai', ball: 'diamond', fill: 'radial', c1: '#7b1fa2', c2: '#2b1454', bg: '#fdf9ff' } },
        { id: 'line', name: 'เขียวแชต', s: { body: 'soft', ball: 'rounded', c1: '#066b35', c2: '#066b35', logo: 'line' } },
        { id: 'mono', name: 'มินิมอล', s: { body: 'bars', c1: '#141a2b', c2: '#141a2b' } },
        { id: 'sunset', name: 'ส้มยามเย็น', s: { body: 'liquid', frame: 'circle', ball: 'circle', fill: 'linear', c1: '#b5420a', c2: '#8a1c3c', bg: '#fffaf6' } },
    ];

    // ขนาดพิมพ์จริงของแต่ละแบบ (มิลลิเมตร ด้านกว้าง)
    const PRINT = {
        qr: [{ id: 's', name: 'เล็ก 4 ซม.', w: 40 }, { id: 'm', name: 'กลาง 8 ซม.', w: 80 }, { id: 'l', name: 'ใหญ่ 17 ซม.', w: 170 }],
        frame: [{ id: 's', name: 'เล็ก 5 ซม.', w: 50 }, { id: 'm', name: 'กลาง 9 ซม.', w: 90 }, { id: 'l', name: 'ใหญ่ 16 ซม.', w: 160 }],
        poster: [{ id: 'm', name: 'ตั้งโต๊ะ 9 × 13.5 ซม. (4 ใบต่อแผ่น)', w: 90 }, { id: 'l', name: 'ติดผนัง เต็ม A4', w: 186 }],
        tag: [{ id: 'm', name: 'ป้ายราคา 9 × 5.4 ซม. (10 ใบต่อแผ่น)', w: 90 }, { id: 'l', name: 'ป้ายใหญ่ 18 × 10.8 ซม. (2 ใบต่อแผ่น)', w: 180 }],
    };

    const BARS = {
        CODE128: { name: 'CODE 128', use: 'ใช้ทั่วไป รหัสสินค้าในร้าน', hint: 'ตัวอักษรอังกฤษ ตัวเลข และเครื่องหมาย ไม่เกิน 48 ตัว', sample: 'TP-000123', ok: /^[\x20-\x7e]{1,48}$/ },
        EAN13: { name: 'EAN-13', use: 'สินค้าขายปลีกทั่วไป', hint: 'ตัวเลข 12 หลัก ระบบเติมหลักตรวจสอบให้ หรือใส่ครบ 13 หลัก', sample: '885000012345', ok: /^\d{12,13}$/ },
        EAN8: { name: 'EAN-8', use: 'สินค้าชิ้นเล็ก', hint: 'ตัวเลข 7 หลัก หรือครบ 8 หลัก', sample: '8850123', ok: /^\d{7,8}$/ },
        UPC: { name: 'UPC-A', use: 'สินค้าขายในอเมริกา', hint: 'ตัวเลข 11 หลัก หรือครบ 12 หลัก', sample: '03600029145', ok: /^\d{11,12}$/ },
        CODE39: { name: 'CODE 39', use: 'ทรัพย์สิน คลังสินค้า', hint: 'ตัวเลข ตัวอังกฤษพิมพ์ใหญ่ และ - . $ / + %', sample: 'ASSET-01', ok: /^[0-9A-Z\-. $/+%]{1,40}$/ },
        ITF14: { name: 'ITF-14', use: 'กล่องลังสินค้า', hint: 'ตัวเลข 13 หลัก หรือครบ 14 หลัก', sample: '1885000012345', ok: /^\d{13,14}$/ },
        MSI: { name: 'MSI', use: 'ชั้นวางในคลัง', hint: 'ตัวเลขไม่เกิน 30 หลัก', sample: '1234567', ok: /^\d{1,30}$/ },
        pharmacode: { name: 'Pharmacode', use: 'กล่องยา', hint: 'ตัวเลข 3 ถึง 131070', sample: '1234', ok: /^\d{1,6}$/ },
    };

    const digits = (v) => String(v || '').replace(/[^\d+]/g, '').replace(/(?!^)\+/g, '');
    const esc = (v) => String(v || '').replace(/([\\;,:"])/g, '\\$1');
    const vesc = (v) => String(v || '').replace(/\\/g, '\\\\').replace(/\r?\n/g, '\\n').replace(/([;,])/g, '\\$1');
    const mail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    const money = (item) => (item && item.price > 0 ? '฿' + Number(item.price).toLocaleString('th-TH', { minimumFractionDigits: item.price % 1 ? 2 : 0, maximumFractionDigits: 2 }) + (item.unit ? '/' + item.unit : '') : '');

    // เติม https:// ให้ และรับเฉพาะเว็บ (กติกาเดียวกับ QrContent::url ฝั่งเซิร์ฟเวอร์)
    function webUrl(raw) {
        let v = String(raw || '').trim();
        if (v === '' || /\s/.test(v)) return null;
        if (! /^[a-z][a-z0-9+.-]*:/i.test(v) || /^[a-z0-9.-]+:\d+(\/|$)/i.test(v)) v = 'https://' + v.replace(/^\/+/, '');
        try {
            const u = new URL(v);
            if (! /^https?:$/.test(u.protocol) || u.username || u.password || ! (u.hostname.includes('.') || u.hostname === 'localhost')) return null;
            return u.href;
        } catch (e) { return null; }
    }

    function lineUrl(raw) {
        const v = String(raw || '').trim();
        if (v === '') return null;
        if (/^(https?:\/\/|line\.me|lin\.ee|page\.line\.me)/i.test(v)) return webUrl(v);
        if (! /^@?[a-z0-9._-]{3,30}$/i.test(v)) return null;
        return v.startsWith('@') ? 'https://line.me/R/ti/p/' + encodeURIComponent(v) : 'https://line.me/ti/p/~' + v;
    }

    // เนื้อหาของชนิดที่ผู้ใช้กรอกเอง → {text} หรือ {error} หรือ {} เมื่อยังไม่กรอก
    function build(kind, f) {
        switch (kind) {
            case 'url': return f.url.trim() === '' ? {} : (webUrl(f.url) ? { text: webUrl(f.url) } : { error: 'ลิงก์ยังไม่ถูกต้อง ใส่ชื่อเว็บเต็ม ๆ เช่น example.com' });
            case 'line': return f.line.trim() === '' ? {} : (lineUrl(f.line) ? { text: lineUrl(f.line) } : { error: 'ใส่ LINE ID ภาษาอังกฤษ เช่น myshop หรือ @myshop หรือวางลิงก์เพิ่มเพื่อน' });
            case 'phone': { const n = digits(f.phone); return n === '' ? {} : (n.replace('+', '').length >= 3 && n.length <= 16 ? { text: 'tel:' + n } : { error: 'เบอร์โทรสั้นหรือยาวเกินไป' }); }
            case 'text': return f.text.trim() === '' ? {} : { text: f.text.trim() };
            case 'map': {
                const v = f.place.trim();
                if (v === '') return {};
                if (/^https?:\/\//i.test(v)) return webUrl(v) ? { text: webUrl(v) } : { error: 'ลิงก์แผนที่ยังไม่ถูกต้อง' };
                return { text: 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(v) };
            }
            case 'wifi': {
                if (f.ssid.trim() === '') return f.pass ? { error: 'ใส่ชื่อ WiFi ก่อนนะคะ' } : {};
                if (f.sec !== 'nopass' && f.pass === '') return { error: 'ใส่รหัสผ่าน หรือเลือก "ไม่มีรหัสผ่าน"' };
                if (f.sec === 'WPA' && f.pass.length < 8) return { error: 'รหัส WiFi แบบ WPA ต้องมีอย่างน้อย 8 ตัว' };
                return { text: 'WIFI:T:' + f.sec + ';S:' + esc(f.ssid.trim()) + ';' + (f.sec === 'nopass' ? '' : 'P:' + esc(f.pass) + ';') + (f.hide ? 'H:true;' : '') + ';' };
            }
            case 'vcard': {
                if (f.name.trim() === '') return f.tel || f.mail || f.org ? { error: 'ใส่ชื่อก่อนนะคะ' } : {};
                if (f.mail && ! mail.test(f.mail.trim())) return { error: 'อีเมลยังไม่ถูกต้อง' };
                if (f.web && ! webUrl(f.web)) return { error: 'เว็บไซต์ยังไม่ถูกต้อง' };
                const rows = ['BEGIN:VCARD', 'VERSION:3.0', 'N:' + vesc(f.name.trim()) + ';;;;', 'FN:' + vesc(f.name.trim())];
                if (f.org) rows.push('ORG:' + vesc(f.org));
                if (f.role) rows.push('TITLE:' + vesc(f.role));
                if (digits(f.tel)) rows.push('TEL;TYPE=CELL:' + digits(f.tel));
                if (f.mail) rows.push('EMAIL:' + f.mail.trim());
                if (f.web) rows.push('URL:' + webUrl(f.web));
                if (f.addr) rows.push('ADR;TYPE=WORK:;;' + vesc(f.addr) + ';;;;');
                return { text: rows.concat('END:VCARD').join('\n') };
            }
            case 'email': {
                if (f.mailto.trim() === '') return {};
                if (! mail.test(f.mailto.trim())) return { error: 'อีเมลยังไม่ถูกต้อง' };
                const q = [f.subject && 'subject=' + encodeURIComponent(f.subject), f.body && 'body=' + encodeURIComponent(f.body)].filter(Boolean).join('&');
                return { text: 'mailto:' + f.mailto.trim() + (q ? '?' + q : '') };
            }
            case 'sms': { const n = digits(f.smsto); return n === '' ? {} : (n.length >= 3 ? { text: 'SMSTO:' + n + ':' + f.smsbody } : { error: 'เบอร์โทรสั้นเกินไป' }); }
            default: return {};
        }
    }

    // JPEG ใน PDF ไม่มีพื้นโปร่งใส → รองพื้นขาวไว้ข้างหลัง ไม่งั้นมุมป้ายเป็นสีดำ
    function white(c) {
        const x = c.getContext('2d');
        x.setTransform(1, 0, 0, 1, 0, 0);
        x.globalCompositeOperation = 'destination-over';
        x.fillStyle = '#ffffff';
        x.fillRect(0, 0, c.width, c.height);

        return c;
    }

    const plain = (o) => JSON.parse(JSON.stringify(o));
    const bytes = (t) => new TextEncoder().encode(t).length;
    const fileName = (t) => (String(t || '').replace(/[\\/:*?"<>|\s]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 50) || 'qr');
    const store = {
        get(box, key) { try { return JSON.parse(window[box].getItem(key)); } catch (e) { return null; } },
        set(box, key, v) { try { v === null ? window[box].removeItem(key) : window[box].setItem(key, JSON.stringify(v)); } catch (e) { /* โหมดส่วนตัวไม่ให้เก็บ */ } },
    };

    function studio() {
        const cfg = JSON.parse(document.getElementById('qr-studio-config').textContent);
        const thumbs = {};
        let timer = 0, turn = 0, finder = 0;

        return Object.assign(window.TpCardExport(), {
            cfg, looks: LOOKS, bars: BARS,
            mode: cfg.startType, step: 1, kind: cfg.loggedIn && cfg.counts.product + cfg.counts.listing > 0 ? 'product' : 'url',
            f: plain(FIELDS), style: plain(STYLE), card: plain(CARD), bar: plain(BAR),
            barFormat: 'CODE128', barValue: '',
            item: null, link: null,
            tracked: false, refer: false,
            title: '', titleTouched: false, cardTouched: {}, colorTouched: false, look: 'navy',
            saved: null, savedSig: '', saving: false,
            health: { level: 'good', tips: [], cm: 2 }, missing: null, drawError: false,
            px: 2048,
            pick: { tab: cfg.counts.product > 0 || cfg.counts.listing === 0 ? 'product' : 'listing', q: '', page: 1, last: 1, total: 0, items: [], loading: false, failed: false, multi: false, chosen: {} },
            print: { open: false, size: 'm', copies: 1, batch: null, note: '' },

            init() {
                const keep = store.get('localStorage', KEEP);
                if (keep && keep.style) { Object.assign(this.style, this.known(keep.style, STYLE), { logo: 'none', logoData: null }); this.look = keep.look || ''; this.colorTouched = true; }
                if (cfg.editing) this.load(cfg.editing);
                else if (cfg.picked) this.choosePicked(cfg.picked);
                else this.restoreDraft();

                if (this.kind === 'product' && cfg.loggedIn) this.search();
                ['mode', 'kind', 'f', 'style', 'card', 'bar', 'barFormat', 'barValue', 'item', 'link', 'tracked', 'refer'].forEach((key) => this.$watch(key, () => this.refresh()));
                this.$watch('kind', (k) => { if (k === 'product' && cfg.loggedIn && ! this.pick.items.length) this.search(); });
                this.$nextTick(() => this.refresh(0));
            },

            /* ── ค่าที่คำนวณ ─────────────────────────────── */

            known(from, base) { return Object.fromEntries(Object.keys(base).filter((k) => from[k] !== undefined).map((k) => [k, from[k]])); },
            isLink() { return this.mode === 'qrcode' && LINKS.includes(this.kind); },
            isTracked() { return this.isLink() && this.tracked && cfg.loggedIn; },
            source() { return this.kind === 'product' ? this.item : (this.kind === 'mine' ? this.link : null); },

            // เนื้อหาตรง ๆ ก่อนแปลงเป็นลิงก์ติดตาม
            raw() {
                if (this.mode === 'barcode') {
                    const v = this.barValue.trim();
                    if (v === '') return {};
                    return BARS[this.barFormat].ok.test(v) ? { text: v } : { error: 'รหัสไม่ตรงรูปแบบ ' + BARS[this.barFormat].name + ' — ' + BARS[this.barFormat].hint };
                }
                if (this.kind === 'product' || this.kind === 'mine') return this.source() ? { text: this.source().url } : {};
                const r = build(this.kind, this.f);
                return r.text && bytes(r.text) > 1500 ? { error: 'ข้อมูลยาวเกินไป QR จะถี่จนกล้องอ่านไม่ออก ตัดให้สั้นลงอีกนิดนะคะ' } : r;
            },

            // ข้อความที่ฝังลง QR ตอนนี้ · ลิงก์ติดตามที่ยังไม่บันทึกใช้ลิงก์ตรงเป็นตัวอย่างไปก่อน
            text() {
                const r = this.raw();
                if (! r.text) return null;
                return this.isTracked() && this.saved && this.saved.is_dynamic && (this.saved.editing || this.sig() === this.savedSig) ? this.saved.encoded : r.text;
            },

            filled() { return !! this.raw().text; },
            sample() { return ! this.filled(); },
            error() { return this.raw().error || ''; },
            sig() { return JSON.stringify([this.mode, this.mode === 'barcode' ? this.barFormat : this.kind, this.raw().text || '', this.isTracked(), this.isTracked() && this.refer]); },
            pending() { return this.isTracked() && ! this.sample() && ! this.saved; },

            autoTitle() {
                const s = this.source();
                if (s) return s.label;
                if (this.mode === 'barcode') return this.bar.label || 'บาร์โค้ด ' + this.barValue;
                switch (this.kind) {
                    case 'wifi': return 'WiFi ' + this.f.ssid;
                    case 'vcard': return this.f.name;
                    case 'line': return 'LINE ' + this.f.line.replace(/^https?:\/\/(www\.)?/, '');
                    case 'phone': return 'โทร ' + this.f.phone;
                    case 'email': return this.f.mailto;
                    case 'sms': return 'SMS ' + this.f.smsto;
                    case 'map': return /^https?:/i.test(this.f.place) ? 'แผนที่ร้าน' : this.f.place;
                    case 'text': return this.f.text;
                    default: { const u = webUrl(this.f.url); return u ? new URL(u).hostname.replace(/^www\./, '') : 'QR ของฉัน'; }
                }
            },
            titleText() { return (this.titleTouched && this.title.trim() ? this.title.trim() : this.autoTitle()).trim().slice(0, 100); },

            // ข้อความบนป้าย: เติมจากสินค้า/ร้านให้ จนกว่าผู้ใช้จะพิมพ์เอง
            fillCard() {
                const s = this.source(), put = (k, v) => { if (! this.cardTouched[k]) this.card[k] = v || ''; };
                const shop = cfg.links.find((l) => l.type === (s && s.type === 'listing' ? 'market' : 'store')) || cfg.links.find((l) => l.format === 'shop');
                const is = (type) => s && s.type === type;
                put('name', s && s.format === 'product' ? s.label : (s && s.format === 'shop' ? s.label : (this.kind === 'wifi' ? this.f.ssid : (this.kind === 'vcard' ? this.f.name : ''))));
                put('price', s && s.format === 'product' ? money(s) : '');
                put('shop', s && s.format === 'product' && shop ? shop.label : '');
                put('headline', s && s.format === 'product' ? 'สแกนสั่งซื้อได้เลย' : (s && s.format === 'shop' ? 'สแกนเข้าร้านของเรา' : (is('referral') ? 'มาเป็นสมาชิกด้วยกัน' : ({ wifi: 'WiFi ฟรีสำหรับลูกค้า', line: 'เพิ่มเพื่อนรับข่าวสาร', map: 'แผนที่มาร้าน', vcard: 'บันทึกเบอร์ติดต่อ', phone: 'โทรหาเราได้เลย' }[this.kind] || 'สแกนที่นี่'))));
                put('cta', s && s.format === 'product' ? 'สแกนสั่งซื้อ' : ({ wifi: 'สแกนต่อ WiFi', line: 'เพิ่มเพื่อน LINE', map: 'สแกนดูแผนที่', phone: 'สแกนโทรหาเรา' }[this.kind] || 'สแกนเลย'));
            },

            touch(key) { this.cardTouched[key] = true; },

            /* ── วาดตัวอย่าง ──────────────────────────────── */

            refresh(wait) {
                clearTimeout(timer);
                timer = setTimeout(() => this.paint(), wait === undefined ? 70 : wait);
            },

            job(over) {
                const s = this.source();
                return Object.assign({
                    text: this.text() || location.origin,
                    style: plain(this.style), card: plain(this.card),
                    photoUrl: s ? s.image : null, assets: cfg.assets, posters: cfg.options.posters,
                }, over || {});
            },

            async paint() {
                const mine = ++turn;
                this.fillCard();
                try {
                    if (this.mode === 'barcode') { this.paintBar(); this.drawError = false; return; }
                    const job = this.job(), made = await window.QrArt.prepare(job);
                    if (mine !== turn) return; // ผู้ใช้เปลี่ยนค่าไปแล้วระหว่างโหลดรูป
                    [this.$refs.big, this.$refs.mini].forEach((el, i) => { if (el) made.draw(el, i ? 160 : (job.card.layout === 'qr' ? 900 : 760), 1.6); });
                    this.health = window.QrArt.health(job.text, job.card.layout === 'qr' ? job.style : Object.assign({}, job.style, { clear: false }), made.logo);
                    this.missing = made.missing;
                    this.drawError = false;
                } catch (e) {
                    if (mine === turn) this.drawError = true;
                }
                if (! this.sample() && ! cfg.editing) store.set('localStorage', KEEP, { look: this.look, style: Object.assign({}, this.style, { logoData: null }) });
            },

            barOptions(scale) { return window.QrArt.barOptions(this.barFormat, this.bar, scale); },
            drawBar(canvas, scale) { return window.QrArt.drawBar(canvas, this.raw().text || BARS[this.barFormat].sample, this.barFormat, this.bar, scale); },
            paintBar() {
                const el = this.$refs.bar;
                if (! el) return;
                const ok = this.drawBar(el, 3);
                this.barBad = ! ok;
                if (this.$refs.mini && ok) { const m = this.$refs.mini; m.width = 200; m.height = Math.round(200 * el.height / el.width); m.getContext('2d').drawImage(el, 0, 0, m.width, m.height); }
            },
            barBad: false,

            /* ── ตัวเลือกแบบเห็นภาพ ───────────────────────── */

            thumb(over) {
                const key = JSON.stringify(over);
                if (! thumbs[key]) {
                    const st = Object.assign({}, STYLE, { body: 'square', frame: 'square', ball: 'square' }, over);
                    thumbs[key] = 'data:image/svg+xml,' + encodeURIComponent(window.QrArt.svg('THAIPROM', st, null, 120));
                }
                return thumbs[key];
            },

            applyLook(l) {
                const logo = this.style.logo, data = this.style.logoData;
                Object.assign(this.style, plain(STYLE), l.s);
                if (! l.s.logo && logo !== 'line') { this.style.logo = logo; this.style.logoData = data; }
                this.look = l.id; this.colorTouched = true;
            },

            set(key, value) { this.style[key] = value; this.look = ''; if (['c1', 'c2', 'eye', 'eyeball', 'bg'].includes(key)) this.colorTouched = true; },
            setFill(v) { this.set('fill', v); if (v !== 'solid' && this.style.c2 === this.style.c1) this.style.c2 = '#7b2d8b'; },
            swapColors() { const a = this.style.c1; this.style.c1 = this.style.bg; this.style.bg = a; this.style.fill = 'solid'; this.style.eye = this.style.eyeball = null; this.look = ''; },

            setLayout(v) { this.card.layout = v; },
            setPoster(id) {
                this.card.poster = id;
                // ยังไม่เคยเลือกสีเอง → ใช้สี QR ที่เข้ากับพื้นหลังป้าย
                if (! this.colorTouched) { this.style.c1 = this.style.c2 = cfg.options.posters[id].qr; this.look = ''; }
            },

            async uploadLogo(ev) {
                const file = ev.target.files[0];
                ev.target.value = '';
                if (! file) return;
                if (! /^image\/(png|jpe?g|webp)$/.test(file.type)) { window.TpCardSay('ใช้รูป PNG, JPG หรือ WebP นะคะ', 'error'); return; }
                try {
                    const url = URL.createObjectURL(file), img = await window.QrArt.loadImage(url);
                    if (! img) throw new Error('image');
                    let size = 320, data = '';
                    do {
                        const k = Math.min(1, size / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
                        c.width = Math.max(1, Math.round(img.naturalWidth * k)); c.height = Math.max(1, Math.round(img.naturalHeight * k));
                        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                        data = c.toDataURL('image/webp', 0.9);
                        if (! data.startsWith('data:image/webp')) data = c.toDataURL('image/png'); // Safari เก่าไม่มี WebP
                        size = Math.round(size * 0.75);
                    } while (data.length > cfg.options.max_logo_chars && size > 60);
                    URL.revokeObjectURL(url);
                    this.style.logoData = data; this.set('logo', 'upload');
                } catch (e) { window.TpCardSay('เปิดรูปนี้ไม่ได้ ลองรูปอื่นนะคะ', 'error'); }
            },

            /* ── เนื้อหา ───────────────────────────────── */

            setKind(k) { this.kind = k; },
            locate() {
                if (! navigator.geolocation) { window.TpCardSay('เบราว์เซอร์นี้หาตำแหน่งไม่ได้ วางลิงก์จาก Google Maps แทนได้ค่ะ', 'error'); return; }
                navigator.geolocation.getCurrentPosition(
                    (p) => { this.f.place = p.coords.latitude.toFixed(6) + ',' + p.coords.longitude.toFixed(6); },
                    () => window.TpCardSay('ยังไม่ได้อนุญาตตำแหน่ง วางลิงก์จาก Google Maps แทนได้ค่ะ', 'error'),
                    { enableHighAccuracy: true, timeout: 10000 },
                );
            },

            choosePicked(p) {
                if (p.format === 'product') { this.kind = 'product'; this.pick.tab = p.type; this.item = p; } else { this.kind = 'mine'; this.link = p; }
                this.tracked = true;
            },

            money,
            openPick(tab) { this.pick.tab = tab; this.pick.page = 1; this.search(); },
            typed() { clearTimeout(finder); finder = setTimeout(() => { this.pick.page = 1; this.search(); }, 300); },

            async search() {
                const p = this.pick, ask = p.ask = (p.ask || 0) + 1;
                p.loading = true; p.failed = false;
                try {
                    const r = await this.call('GET', cfg.urls.products + '?' + new URLSearchParams({ source: p.tab, q: p.q.trim(), page: p.page }));
                    if (ask !== p.ask) return;
                    Object.assign(p, { items: r.items, page: r.page, last: r.last_page, total: r.total });
                } catch (e) { if (ask === p.ask) p.failed = true; }
                if (ask === p.ask) p.loading = false;
            },
            go(d) { this.pick.page += d; this.search(); },

            key(i) { return i.type + ':' + i.id; },
            isPicked(i) { return this.pick.multi ? !! this.pick.chosen[this.key(i)] : !! this.item && this.key(this.item) === this.key(i); },
            choose(i) {
                if (! this.pick.multi) {
                    if (! this.item) this.tracked = true;
                    this.item = i;
                    return;
                }
                const k = this.key(i);
                if (this.pick.chosen[k]) { delete this.pick.chosen[k]; return; }
                if (this.chosenCount() >= 40) { window.TpCardSay('ทำพร้อมกันได้ครั้งละ 40 ชิ้นค่ะ', 'error'); return; }
                this.pick.chosen[k] = i;
            },
            chosenCount() { return Object.keys(this.pick.chosen).length; },
            chooseLink(l) { this.link = l; if (l.type !== 'referral') this.tracked = true; },

            /* ── เก็บเข้าคลัง ──────────────────────────────── */

            async call(method, url, body) {
                let r;
                try {
                    r = await fetch(url, { method, credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body ? { 'Content-Type': 'application/json' } : {}), body: body ? JSON.stringify(body) : undefined });
                } catch (e) { throw new Error('เชื่อมต่ออินเทอร์เน็ตไม่ได้ ลองใหม่อีกครั้งนะคะ'); }
                const d = await r.json().catch(() => ({}));
                if (r.ok && d.success !== false) return d;
                if (r.status === 419 || r.status === 401) throw new Error('เปิดหน้านี้ทิ้งไว้นาน กรุณารีเฟรชหน้าแล้วลองใหม่');
                if (r.status === 429) throw new Error('กดถี่ไปนิด รอสักครู่แล้วลองใหม่นะคะ');
                if (r.status === 422) throw new Error((d.errors && Object.values(d.errors)[0][0]) || d.message || 'ข้อมูลยังไม่ถูกต้อง');
                throw new Error('ระบบขัดข้องชั่วคราว ลองใหม่อีกครั้งนะคะ');
            },

            settings() {
                const f = Object.fromEntries((USES[this.kind] || []).map((k) => [k, this.f[k]]));
                return { style: plain(this.style), card: plain(this.card), bar: plain(this.bar), fields: this.mode === 'barcode' ? {} : f };
            },

            payload() {
                const s = this.source();
                const base = { title: this.titleText(), settings: this.settings(), with_referral: this.isTracked() && this.refer };
                if (this.mode === 'barcode') return Object.assign(base, { type: 'barcode', format: this.barFormat, content: this.raw().text });
                return Object.assign(base, { type: 'qrcode', format: s ? s.format : this.kind, is_dynamic: this.isTracked() }, s ? { source_type: s.type, source_id: s.id } : { content: this.raw().text });
            },

            /** บันทึกหรืออัปเดตของเดิม คืนแถวในคลัง (null = ไม่สำเร็จ แจ้งผู้ใช้แล้ว) */
            async save(quiet) {
                if (! cfg.loggedIn) { this.login(); return null; }
                if (this.saving) return null;
                if (this.sample()) { this.needContent(); return null; }
                this.saving = true;
                const sig = this.sig(), data = this.payload(), old = this.saved, same = sig === this.savedSig;
                try {
                    let r, note = 'เก็บเข้าคลังแล้ว';
                    if (old && (same || (old.is_dynamic && this.isTracked() && old.editing))) {
                        if (same) { delete data.content; delete data.source_type; delete data.source_id; delete data.format; }
                        delete data.type; delete data.is_dynamic;
                        r = await this.call('PUT', cfg.urls.update.replace('__ID__', old.id), data);
                        note = same ? 'บันทึกการแต่งแล้ว' : 'เปลี่ยนปลายทางแล้ว QR เดิมที่พิมพ์ไปใช้ต่อได้เลย';
                    } else {
                        r = await this.call('POST', cfg.urls.store, data);
                        if (old && old.editing) note = 'เนื้อหาเปลี่ยน จึงเก็บเป็น QR ใหม่ ของเดิมยังอยู่ในคลัง';
                    }
                    this.saved = Object.assign(r.data, { editing: !! (old && old.editing && old.id === r.data.id) });
                    this.savedSig = sig;
                    if (! quiet) window.TpCardSay(note, 'success');
                    await this.paint();
                    return this.saved;
                } catch (e) {
                    window.TpCardSay(e.message, 'error');
                    return null;
                } finally { this.saving = false; }
            },

            // เปิด QR จากคลังมาแก้
            load(row) {
                const s = row.settings || {};
                Object.assign(this.style, this.known(s.style || {}, STYLE));
                Object.assign(this.card, this.known(s.card || {}, CARD));
                Object.assign(this.bar, this.known(s.bar || {}, BAR));
                Object.assign(this.f, this.known(s.fields || {}, FIELDS));
                ['name', 'price', 'shop', 'headline', 'cta'].forEach((k) => { if (s.card && s.card[k]) this.cardTouched[k] = true; });
                this.look = ''; this.colorTouched = true;
                this.title = row.title; this.titleTouched = true;
                this.mode = row.type;
                if (row.type === 'barcode') { this.barFormat = BARS[row.format] ? row.format : 'CODE128'; this.barValue = row.content; } else if (cfg.picked) {
                    this.choosePicked(cfg.picked);
                } else {
                    this.kind = USES[row.format] ? row.format : 'url';
                    if (this.kind === 'url' && ! this.f.url) this.f.url = row.content;
                    if (this.kind === 'text' && ! this.f.text) this.f.text = row.content;
                }
                this.tracked = row.is_dynamic; this.refer = row.with_referral;
                this.saved = Object.assign({}, row, { editing: true });
                this.savedSig = this.sig();
            },

            login() {
                // จำสิ่งที่ทำค้างไว้ในแท็บนี้ ล็อกอินกลับมาแล้วทำต่อได้ทันที
                store.set('sessionStorage', DRAFT, { mode: this.mode, kind: this.kind, f: this.f, style: this.style, card: this.card, bar: this.bar, barFormat: this.barFormat, barValue: this.barValue, look: this.look });
                location.href = cfg.urls.login;
            },
            restoreDraft() {
                const d = store.get('sessionStorage', DRAFT);
                store.set('sessionStorage', DRAFT, null);
                if (! d) return;
                Object.assign(this.f, this.known(d.f || {}, FIELDS)); Object.assign(this.style, this.known(d.style || {}, STYLE));
                Object.assign(this.card, this.known(d.card || {}, CARD)); Object.assign(this.bar, this.known(d.bar || {}, BAR));
                this.mode = d.mode === 'barcode' ? 'barcode' : 'qrcode'; this.kind = d.kind || this.kind; this.look = d.look || '';
                this.barFormat = BARS[d.barFormat] ? d.barFormat : 'CODE128'; this.barValue = d.barValue || '';
            },

            needContent() {
                this.step = 1;
                window.TpCardSay(this.error() || (this.mode === 'barcode' ? 'ใส่รหัสก่อนนะคะ' : (this.kind === 'product' ? 'เลือกสินค้าก่อนนะคะ' : 'กรอกข้อมูลก่อนนะคะ')), 'error');
                this.$nextTick(() => { const el = this.$root.querySelector('[data-step="1"]'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
            },

            /* ── ดาวน์โหลด แชร์ พิมพ์ ───────────────────────── */

            // ลิงก์ติดตามต้องมีรหัสจริงก่อนถึงจะทำไฟล์ได้
            async settle() {
                if (this.sample()) { this.needContent(); return false; }
                if (this.isTracked() && (! this.saved || this.sig() !== this.savedSig)) { if (! await this.save(true)) return false; window.TpCardSay('สร้างลิงก์ติดตามและเก็บเข้าคลังให้แล้ว', 'success'); }
                await this.paint();
                return true;
            },

            async canvas(px) {
                const c = document.createElement('canvas');
                if (this.mode === 'barcode') { this.drawBar(c, px >= 4096 ? 12 : (px >= 2048 ? 8 : 5)); return c; }
                const made = await window.QrArt.prepare(this.job());
                // iPhone รับผืนภาพได้ไม่เกิน ~16.7 ล้านพิกเซล เกินนี้ได้ภาพว่างเปล่า
                return made.draw(c, Math.min(px, Math.floor(Math.sqrt(16.7e6 * made.size.w / made.size.h))));
            },

            async png() {
                await this.make('png', async () => {
                    if (! await this.settle()) return null;
                    return { blob: await window.QrArt.toBlob(await this.canvas(this.px)), name: fileName(this.titleText()) + '.png', label: this.mode === 'barcode' ? 'รูปบาร์โค้ด' : 'รูป QR' };
                });
            },

            async svg() {
                await this.make('svg', async () => {
                    if (! await this.settle()) return null;
                    let out;
                    if (this.mode === 'barcode') {
                        const el = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                        window.TPQrLibs.JsBarcode(el, this.raw().text, Object.assign(this.barOptions(2), { xmlDocument: document }));
                        out = new XMLSerializer().serializeToString(el);
                    } else {
                        const job = this.job(), made = await window.QrArt.prepare(job);
                        out = window.QrArt.svg(job.text, job.style, made.logo, 1024);
                    }
                    return { blob: new Blob([out], { type: 'image/svg+xml' }), name: fileName(this.titleText()) + '.svg', label: 'ไฟล์ SVG' };
                });
            },

            canCopy: !! (window.ClipboardItem && navigator.clipboard && navigator.clipboard.write),
            async copyImage() {
                if (this.busy) return;
                this.busy = 'copy';
                try {
                    if (await this.settle()) {
                        const c = await this.canvas(1024);
                        await navigator.clipboard.write([new window.ClipboardItem({ 'image/png': window.QrArt.toBlob(c) })]);
                        window.TpCardSay('คัดลอกรูปแล้ว นำไปวางในแชตได้เลย', 'success');
                    }
                } catch (e) { window.TpCardSay('เบราว์เซอร์นี้คัดลอกรูปไม่ได้ ใช้ปุ่มดาวน์โหลดแทนนะคะ', 'error'); } finally { this.busy = ''; }
            },

            sizes() { return PRINT[this.mode === 'barcode' ? 'qr' : this.print.batch && this.card.layout === 'qr' ? 'tag' : this.card.layout]; },
            printLayout() { return this.print.batch && this.card.layout === 'qr' ? 'tag' : this.card.layout; },
            async openPrint() {
                if (this.busy || ! await this.settle()) return;
                this.print.batch = null;
                this.print.size = 'm'; this.print.open = true;
                this.print.copies = this.perPage();
            },
            closePrint() { this.print.open = false; this.print.batch = null; },
            spec() {
                const w = (this.sizes().find((s) => s.id === this.print.size) || this.sizes()[0]).w;
                if (this.mode === 'barcode') { const b = this.$refs.bar; return { w, h: w * b.height / b.width, gap: 4 }; }
                const s = window.QrArt.sizeOf(Object.assign({}, this.card, { layout: this.printLayout() }));
                return { w, h: w * s.h / s.w, gap: this.printLayout() === 'tag' ? 0 : 4 };
            },
            perPage() { const s = this.spec(); return Math.max(1, Math.floor((198 + s.gap) / (s.w + s.gap))) * Math.max(1, Math.floor((285 + s.gap) / (s.h + s.gap))); },
            pages() { return Math.ceil((this.print.batch ? this.print.batch.length : 1) * this.copies() / this.perPage()); },
            copies() { return Math.min(200, Math.max(1, Math.round(Number(this.print.copies) || 1))); },
            setSize(id) { const full = ! this.print.batch && this.copies() === this.perPage(); this.print.size = id; if (full) this.print.copies = this.perPage(); },

            async pdf() {
                await this.make('pdf', async () => {
                    const spec = this.spec(), many = this.print.batch, px = Math.min(2200, Math.round(spec.w / 25.4 * (many ? 260 : 360)));
                    // วาดทีละป้ายตอนจะใช้ มือถือแรมน้อยไม่ต้องถือภาพใหญ่ 40 ผืนพร้อมกัน
                    const list = many
                        ? many.map((one) => async () => white((await window.QrArt.prepare(this.batchJob(one))).draw(document.createElement('canvas'), px)))
                        : [async () => white(await this.canvas(px))];
                    const order = list.flatMap((_, i) => Array(this.copies()).fill(i));
                    const blob = await window.TpBusinessCardPrint.tile(list, { w: spec.w, h: spec.h, gap: spec.gap, order });
                    const name = fileName(many ? 'ป้ายสินค้า-' + list.length + '-ชิ้น' : this.titleText()) + '.pdf';
                    this.closePrint();
                    return { blob, name, label: 'ไฟล์ PDF สำหรับพิมพ์' };
                });
            },

            batchJob(one) {
                return this.job({
                    text: one.row.encoded, photoUrl: one.item.image,
                    card: Object.assign(plain(this.card), { layout: this.printLayout(), name: one.item.label, price: money(one.item), shop: one.shop, headline: this.cardTouched.headline ? this.card.headline : 'สแกนสั่งซื้อได้เลย', cta: this.cardTouched.cta ? this.card.cta : 'สแกนสั่งซื้อ' }),
                });
            },

            /** ทำป้ายสินค้าหลายชิ้นรวดเดียว: ได้ลิงก์ติดตามของทุกชิ้นแล้วเปิดกล่องพิมพ์ */
            async makeBatch() {
                const items = Object.values(this.pick.chosen);
                if (! items.length || this.busy) return;
                this.busy = 'batch';
                try {
                    const r = await this.call('POST', cfg.urls.batch, { items: items.map((i) => ({ type: i.type, id: i.id })), settings: this.settings(), with_referral: this.refer });
                    const byKey = Object.fromEntries(items.map((i) => [this.key(i), i]));
                    this.print.batch = r.data.filter((row) => byKey[row.source_type + ':' + row.source_id]).map((row) => {
                        const item = byKey[row.source_type + ':' + row.source_id], shop = cfg.links.find((l) => l.type === (item.type === 'listing' ? 'market' : 'store'));
                        return { row, item, shop: shop ? shop.label : '' };
                    });
                    this.print.size = 'm'; this.print.copies = 1; this.print.open = true;
                    this.$nextTick(async () => {
                        const el = this.$refs.batch;
                        if (el) (await window.QrArt.prepare(this.batchJob(this.print.batch[0]))).draw(el, 560);
                    });
                } catch (e) { window.TpCardSay(e.message, 'error'); } finally { this.busy = ''; }
            },
        });
    }

    window.qrStudioLooks = { LOOKS, STYLE };
    document.addEventListener('alpine:init', () => window.Alpine.data('qrStudio', studio));
})();
