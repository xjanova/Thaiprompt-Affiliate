/**
 * ผู้จัดการเขตใกล้คุณ — หน้าเขตของผู้ใช้ทั่วไป (เจ้าของสั่ง 2026-12-25)
 *
 * - หาเขตจาก: ตำแหน่งเครื่องตอนนี้ → อำเภอที่เลือกเอง → ที่อยู่ของบัญชี (เซิร์ฟเวอร์ตัดสิน และส่งมาเฉพาะเขตรอบตัว)
 * - เคยอนุญาตตำแหน่งแล้ว = ใช้ตำแหน่งตอนนี้ทันที · ยังไม่เคย = รอให้กดปุ่มก่อน ไม่เด้งถามเอง
 * - แชทกับผู้จัดการเขต · ร้องเรียน (เปิดเป็น Ticket ถึงทีมงาน)
 * - เปิดด้วยลิงก์ ?zone=<รหัสอำเภอ> / ?province=<รหัสจังหวัด> / ?chat=<user_id> หรือ event zone-map:go จากแชทน้อง Eve
 */
import { api, decodeArcs, emptyChat, mountZonePage, notify, toFeatures, zoneChatActions } from './zone-shared';

const R = Math.PI / 180;
const VIEW = 1000; // ความกว้างของ viewBox แผนที่เล็ก

// ข้อมูลแผนที่ (เก็บนอก Alpine ไม่ให้ proxy หุ้มพิกัดหลายหมื่นจุด)
const T = { amp: [], byCode: {} };

const point = (lon, lat) => [lon, -Math.log(Math.tan(Math.PI / 4 + (lat * R) / 2)) / R];

function eachRing(geometry, fn) {
    const polygons = geometry.type === 'Polygon' ? [geometry.coordinates] : geometry.coordinates;
    polygons.forEach((rings) => rings.forEach(fn));
}

function boxOf(feature) {
    if (!feature.box) {
        let [x0, y0, x1, y1] = [Infinity, Infinity, -Infinity, -Infinity];
        eachRing(feature.geometry, (ring) => ring.forEach(([lon, lat]) => {
            const [x, y] = point(lon, lat);
            x0 = Math.min(x0, x); x1 = Math.max(x1, x); y0 = Math.min(y0, y); y1 = Math.max(y1, y);
        }));
        feature.box = [x0, y0, x1, y1];
    }
    return feature.box;
}

function zoneNearby(cfg) {
    return {
        cfg,
        me: { id: cfg.me, unread: 0 },
        placesReady: false,
        loading: true,
        locating: false,
        status: '', // ok | need_place | outside
        from: '',
        here: '',
        zones: [],
        managers: [],
        selected: '',
        map: { height: 0, shapes: [], pins: [] },
        note: '',
        picker: { open: false, province: '', amphoe: '' },
        chat: emptyChat(),
        complaint: { open: false, code: '', topic: '', details: '', tell: false, sending: false, error: '', done: null },
        _timer: null,
        _seq: 0,
        _back: null,

        // ---------------- ค่าที่คำนวณ ----------------
        get managerById() {
            return Object.fromEntries(this.managers.map((m) => [m.id, m]));
        },
        get zone() {
            return this.zones.find((z) => z.code === this.selected) || null;
        },
        get zoneManager() {
            return this.zone ? this.managerById[this.zone.manager] || null : null;
        },
        get hereLabel() {
            return this.zones.find((z) => z.code === this.here)?.label || '';
        },
        get fromText() {
            return {
                gps: 'ตามตำแหน่งของคุณตอนนี้', picked: 'ตามอำเภอที่คุณเลือก', address: 'ตามที่อยู่จัดส่งของคุณ', shop: 'ตามที่ตั้งร้านของคุณ', claim: 'ตามเขตที่คุณเคยจอง',
            }[this.from] || '';
        },
        // เลือกอำเภอเอง = ไม่ได้แปลว่าตัวอยู่ตรงนั้น
        get hereWord() {
            return this.from === 'picked' ? 'เขตที่คุณเลือก' : 'เขตที่คุณอยู่';
        },
        get provinces() {
            if (!this.placesReady) return [];
            const seen = {};
            T.amp.forEach(({ properties: p }) => { seen[p.pro_code] = p.pro_th; });
            return Object.entries(seen).map(([code, name]) => ({ code, name })).sort((a, b) => a.name.localeCompare(b.name, 'th'));
        },
        get amphoes() {
            if (!this.placesReady || !this.picker.province) return [];
            return T.amp.filter((f) => f.properties.pro_code === this.picker.province)
                .map(({ properties: p }) => ({ code: p.amp_code, name: p.amp_th }))
                .sort((a, b) => a.name.localeCompare(b.name, 'th'));
        },
        get complaintZone() {
            return this.zones.find((z) => z.code === this.complaint.code) || null;
        },
        // ส่งให้ผู้จัดการเขตช่วยดูได้ไหม (มีผู้จัดการ และไม่ได้ร้องเรียนตัวผู้จัดการเอง)
        get canTell() {
            return !!this.complaintZone?.manager && this.complaint.topic !== 'manager';
        },

        // ---------------- เริ่มต้น ----------------
        async init() {
            this.loadPlaces();
            const q = new URLSearchParams(window.location.search);
            const zone = /^\d{4}$/.test(q.get('zone') || '') ? q.get('zone') : '';
            if (/^\d{2}$/.test(q.get('province') || '') && !zone) {
                Object.assign(this.picker, { open: true, province: q.get('province') });
            }

            if (zone) await this.find({ amp_code: zone });
            else if (await this.locationAllowed()) await this.useMyLocation(true);
            else await this.find({});

            if (this.cfg.chatPeer) this.chatWith(this.cfg.chatPeer);
            else this.pollThreads();

            // แชทน้อง Eve ในหน้านี้: กดปุ่มเขตแล้วเปลี่ยนที่เลย ไม่ต้องโหลดหน้าใหม่
            window.addEventListener('zone-map:go', (ev) => {
                const d = ev.detail || {};
                if (/^\d{4}$/.test(d.zone || '')) {
                    this.find({ amp_code: d.zone });
                    d.handled = true;
                } else if (/^\d{2}$/.test(d.province || '')) {
                    Object.assign(this.picker, { open: true, province: d.province, amphoe: '' });
                    d.handled = true;
                }
            });
            this._timer = setInterval(() => {
                if (document.hidden) return;
                if (this.chat.open && this.chat.peer) this.pollMessages();
                else this.pollThreads();
            }, 10000);
        },

        destroy() {
            clearInterval(this._timer);
        },

        async loadPlaces() {
            try {
                const res = await fetch(this.cfg.topoUrl, { credentials: 'same-origin' });
                if (!res.ok) throw new Error('topo');
                const topo = await res.json();
                T.amp = toFeatures(topo, decodeArcs(topo), 'amphoe');
                T.byCode = Object.fromEntries(T.amp.map((f) => [f.properties.amp_code, f]));
                this.placesReady = true;
                this.draw();
            } catch (e) {
                // แผนที่โหลดไม่ขึ้น → รายการเขต แชท และร้องเรียนยังใช้ได้
                this.note = 'โหลดแผนที่ไม่สำเร็จ ดูรายชื่อเขตด้านล่างได้ตามปกติ';
            }
        },

        // ---------------- หาเขต ----------------
        async locationAllowed() {
            try {
                return (await navigator.permissions.query({ name: 'geolocation' })).state === 'granted';
            } catch (e) {
                return false;
            }
        },

        // quiet = เรียกเองตอนเปิดหน้า: หาตำแหน่งไม่ได้ก็ใช้ที่อยู่ของบัญชีต่อ ไม่ต้องแจ้งเตือน
        async useMyLocation(quiet = false) {
            if (this.locating) return;
            this.locating = true;
            this.note = '';
            try {
                const p = await new Promise((resolve, reject) => {
                    if (!navigator.geolocation) return reject({ code: 0 });
                    navigator.geolocation.getCurrentPosition(resolve, reject, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
                });
                await this.find({ lat: p.coords.latitude, lng: p.coords.longitude });
            } catch (e) {
                if (quiet || !this.zones.length) await this.find({});
                if (!quiet) {
                    this.note = {
                        1: 'เครื่องนี้ยังไม่อนุญาตให้ใช้ตำแหน่ง เปิดสิทธิ์ตำแหน่งของเว็บนี้ก่อน หรือเลือกอำเภอเองได้เลย',
                        3: 'หาตำแหน่งนานเกินไป ลองกดอีกครั้งในที่โล่ง หรือเลือกอำเภอเองได้เลย',
                    }[e.code] || 'หาตำแหน่งของเครื่องนี้ไม่ได้ เลือกอำเภอเองได้เลย';
                    this.picker.open = true;
                }
            } finally {
                this.locating = false;
            }
        },

        async find(body) {
            const seq = ++this._seq;
            this.loading = true;
            try {
                const { data } = await api(this.cfg.urls.nearby, { method: 'POST', body });
                if (seq !== this._seq) return; // เลือกที่ใหม่ระหว่างรอ
                if (data.status === 'outside') {
                    this.note = 'ตำแหน่งตอนนี้อยู่นอกประเทศไทย เลือกอำเภอที่ต้องการดูได้เลย';
                    this.picker.open = true;
                    if (!this.zones.length) this.status = 'need_place';
                    return;
                }
                this.status = data.status;
                if (data.status !== 'ok') return;
                Object.assign(this, { from: data.from, here: data.here, zones: data.zones, managers: data.managers, selected: data.here });
                const here = data.zones[0];
                Object.assign(this.picker, { province: here.pro_code, amphoe: here.code, open: false });
                this.draw();
            } catch (e) {
                if (seq !== this._seq) return;
                if (!this.zones.length) this.status = 'error';
                notify(e.message, 'error');
            } finally {
                if (seq === this._seq) this.loading = false;
            }
        },

        pickAmphoe() {
            if (!this.picker.amphoe) return;
            this.note = '';
            this.find({ amp_code: this.picker.amphoe });
        },

        // ---------------- แผนที่เล็ก ----------------
        draw() {
            if (!this.placesReady || !this.zones.length) return;
            const near = this.zones.map((z) => T.byCode[z.code]).filter(Boolean);
            let [x0, y0, x1, y1] = [Infinity, Infinity, -Infinity, -Infinity];
            near.forEach((f) => {
                const b = boxOf(f);
                x0 = Math.min(x0, b[0]); y0 = Math.min(y0, b[1]); x1 = Math.max(x1, b[2]); y1 = Math.max(y1, b[3]);
            });
            // เผื่อขอบ และไม่ให้แผนที่ผอมหรือแบนเกินไป
            const pad = Math.max(x1 - x0, y1 - y0) * 0.06;
            let [w, h] = [x1 - x0 + pad * 2, y1 - y0 + pad * 2];
            const [cx, cy] = [(x0 + x1) / 2, (y0 + y1) / 2];
            w = Math.max(w, h * 1.15);
            h = Math.max(h, w * 0.62);
            [x0, y0] = [cx - w / 2, cy - h / 2];
            const s = VIEW / w;
            const at = (lon, lat) => { const [x, y] = point(lon, lat); return [(x - x0) * s, (y - y0) * s]; };
            const byCode = Object.fromEntries(this.zones.map((z) => [z.code, z]));

            const shapes = T.amp.filter((f) => {
                const b = boxOf(f);
                return b[2] > x0 && b[0] < x0 + w && b[3] > y0 && b[1] < y0 + h;
            }).map((f) => {
                let d = '';
                eachRing(f.geometry, (ring) => {
                    d += 'M' + ring.map(([lon, lat]) => at(lon, lat).map((n) => n.toFixed(1)).join(',')).join('L') + 'Z';
                });
                const z = byCode[f.properties.amp_code];
                return { code: f.properties.amp_code, d, near: !!z, managed: !!z?.manager };
            });
            const pins = this.zones.map((z, i) => {
                const f = T.byCode[z.code];
                if (!f) return null;
                const [x, y] = at(+f.properties.lon, +f.properties.lat);
                return { code: z.code, n: i + 1, x: Math.round(x), y: Math.round(y) };
            }).filter(Boolean);
            this.map = { height: Math.round(h * s), shapes, pins };
        },

        // SVG เป็นข้อความเดียว (Alpine วนลูปใน SVG ไม่ได้) — มีแต่ตัวเลขและพิกัด ไม่มีข้อความจากผู้ใช้
        // เขตที่เลือกวาดทีหลังสุด เส้นขอบจะได้ไม่ถูกเขตข้าง ๆ ทับ
        get mapSvg() {
            const { height, shapes, pins } = this.map;
            if (!shapes.length) return '';
            const area = (s) => {
                const on = s.code === this.selected;
                const fill = !s.near ? 'fill-slate-200/70 dark:fill-white/5'
                    : s.managed ? 'fill-indigo-300 hover:fill-indigo-400 dark:fill-indigo-500/70 dark:hover:fill-indigo-500'
                        : 'fill-white hover:fill-slate-100 dark:fill-white/15 dark:hover:fill-white/25';
                const line = on ? 'stroke-amber-500' : 'stroke-slate-400 dark:stroke-white/25';
                return `<path d="${s.d}" ${s.near ? `data-zone="${s.code}"` : ''} class="${fill} ${line} ${s.near ? 'cursor-pointer transition-colors' : ''}" stroke-width="${on ? 4 : 1}" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>`;
            };
            const pin = (p) => {
                const on = p.code === this.selected;
                return `<g data-zone="${p.code}" class="cursor-pointer" transform="translate(${p.x},${p.y})">`
                    + (p.code === this.here ? '<circle r="44" class="fill-amber-400/30 motion-safe:animate-pulse"/>' : '')
                    + `<circle r="28" class="${on ? 'fill-amber-400 stroke-white' : 'fill-[#14224d] stroke-white'}" stroke-width="5"/>`
                    + `<text text-anchor="middle" dy=".36em" font-size="32" font-weight="700" class="${on ? 'fill-slate-900' : 'fill-white'}">${p.n}</text></g>`;
            };
            const sorted = [...shapes].sort((a, b) => (a.code === this.selected) - (b.code === this.selected));
            return `<svg viewBox="0 0 ${VIEW} ${height}" class="block max-h-[26rem] w-full select-none" aria-hidden="true">${sorted.map(area).join('')}${pins.map(pin).join('')}</svg>`;
        },

        pickOnMap(ev) {
            const code = ev.target.closest('[data-zone]')?.dataset.zone;
            if (code) this.select(code);
        },

        select(code, scroll = false) {
            this.selected = code;
            if (scroll) this.$nextTick(() => this.$refs.detail?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
        },

        navUrl(o) {
            return 'https://www.google.com/maps/dir/?api=1&destination=' + o.lat + ',' + o.lng;
        },

        // ---------------- กล่องซ้อนหน้า (แชท / ร้องเรียน) ----------------
        openSheet(focus) {
            this._back = document.activeElement;
            document.documentElement.classList.add('zn-sheet');
            this.$nextTick(() => this.$refs[focus]?.focus({ preventScroll: true }));
        },
        closeSheet() {
            this.chat.open = false;
            this.complaint.open = false;
            document.documentElement.classList.remove('zn-sheet');
            this._back?.focus?.({ preventScroll: true });
        },

        // ---------------- แชท ----------------
        ...zoneChatActions,

        openThreads() {
            Object.assign(this.chat, { open: true, peer: null, amp: null });
            this.openSheet('chatBox');
            this.pollThreads();
        },

        chatWith(m, zone = null) {
            this.complaint.open = false;
            Object.assign(this.chat, { open: true, peer: { id: m.id, name: m.name, photo: m.photo, color: m.color }, amp: zone?.code || null, messages: [] });
            if (zone && !this.chat.draft) this.chat.draft = 'สวัสดี ขอสอบถามเรื่องพื้นที่ ' + zone.label + ' ';
            this.openSheet('chatInput');
            this.loadMessages();
        },

        // ---------------- ร้องเรียน ----------------
        openComplaint(code = '') {
            this.chat.open = false;
            Object.assign(this.complaint, { open: true, code: code || this.selected || this.here, error: '', done: null, tell: false });
            this.openSheet('complaintBox');
        },

        async sendComplaint() {
            const c = this.complaint;
            if (c.sending) return;
            c.error = !c.topic ? 'กรุณาเลือกเรื่องที่ร้องเรียน'
                : c.details.trim().length < 10 ? 'เล่ารายละเอียดเพิ่มอีกนิด (อย่างน้อย 10 ตัวอักษร)' : '';
            if (c.error) return;
            c.sending = true;
            try {
                c.done = await api(this.cfg.urls.complaints, {
                    method: 'POST',
                    body: { amp_code: c.code, topic: c.topic, details: c.details.trim(), tell_manager: c.tell && this.canTell },
                });
                Object.assign(c, { topic: '', details: '', tell: false });
                this.$nextTick(() => this.$refs.complaintBox?.focus({ preventScroll: true }));
            } catch (e) {
                c.error = e.message;
            } finally {
                c.sending = false;
            }
        },
    };
}

mountZonePage('zone-nearby-app', 'zoneNearby', zoneNearby);
