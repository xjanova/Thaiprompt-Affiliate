/**
 * แผนที่เขตผู้จัดการสายงาน (2026-12-17)
 *
 * - วาดแผนที่ประเทศไทย 3 ชั้น (ภาค → จังหวัด → อำเภอ) จาก public/data/thailand-zones.topo.json ด้วย D3 (SVG)
 * - คลิกพื้นที่เพื่อซูมลงทีละระดับ · ระดับจังหวัดคลิกอำเภอเพื่อจอง/ยกเลิก/แชทหาเจ้าของ
 * - หมุดรูปผู้จัดการบนอำเภอที่จองแล้ว · หมุดออฟฟิศสีทอง (ปักเอง/ย้ายได้จาก Google Maps)
 * - แชทหากันแบบดึงข้อมูลเป็นรอบ (หยุดดึงเมื่อแท็บถูกซ่อน)
 * - ช่องเลือกจังหวัด/อำเภอเหนือแผนที่ (พิมพ์หรือเลือก) → แผนที่บินไปที่นั่น · ปุ่ม "ให้น้อง Eve เลือกให้" (cfg.urls.suggest)
 * - เปิดด้วยลิงก์ ?zone=<รหัสอำเภอ>&from=eve / ?province=<รหัสจังหวัด> หรือ event zone-map:go จากแชทน้อง Eve → บินไปรอให้กดจอง
 * - ซูเปอร์แอดมิน (cfg.superAdmin): จองให้สมาชิกคนอื่น / ยกเลิกการจองของใครก็ได้
 *
 * ⚠️ app.js เรียก Alpine.start() ไปก่อนไฟล์นี้โหลด → กล่องหลักมี x-ignore แล้วไฟล์นี้ปลดและ initTree เอง
 */
import { geoPath, geoTransform, select, zoom, zoomIdentity } from 'd3';

const REGIONS = {
    North: 'ภาคเหนือ',
    Northeast: 'ภาคอีสาน',
    Central: 'ภาคกลาง',
    East: 'ภาคตะวันออก',
    West: 'ภาคตะวันตก',
    South: 'ภาคใต้',
};

// สีนีออนประจำภาค (ตามม็อกอัป docs/design/zone-map/zone-map-ui-v2-office.png) — ใช้ระบายพื้นที่ที่ยังว่างและแผนที่ย่อ
const REGION_HUES = {
    North: '#34d399',
    Northeast: '#c084fc',
    Central: '#38bdf8',
    East: '#fb923c',
    West: '#f472b6',
    South: '#60a5fa',
};

const SVGNS = 'http://www.w3.org/2000/svg';

// ชื่อที่คนพิมพ์กันจริงแต่ไม่ตรงกับไฟล์แผนที่ (ชุดเดียวกับ ThaiAmphoeLocator ฝั่งเซิร์ฟเวอร์)
const PLACE_ALIASES = { 10: 'กทม', 14: 'อยุธยา', 30: 'โคราช', 1028: 'สาธร', 4906: 'หว้านใหญ่', 9310: 'ป่าพะยอม', 9508: 'กรงปินัง' };

const BANGKOK = '10';
const ampTitle = (p) => (p.pro_code === BANGKOK ? 'เขต' : 'อ.') + p.amp_th;
const proTitle = (p) => (p.pro_code === BANGKOK ? '' : 'จ.') + p.pro_th;

// ตัดช่องว่างและคำนำหน้าออก ให้ "อ. แม่ริม" กับ "แม่ริม" หาเจอเหมือนกัน
const placeKey = (s) => s.replace(/[\s-]+/g, '').replace(/^(จังหวัด|จ\.|อำเภอ|อ\.|เขต)/, '').replace(/ฯ/g, '');

// จอที่แผงขวาอยู่ข้างแผนที่ (lg ของ Tailwind) — เล็กกว่านี้ใช้การ์ดจองลอยบนแผนที่แทน
const isWide = () => window.matchMedia('(min-width: 1024px)').matches;

// ---------------------------------------------------------------------------
// TopoJSON → GeoJSON (ถอดเองแบบย่อ ไม่ต้องเพิ่มแพ็กเกจ)
// ---------------------------------------------------------------------------
function decodeArcs(topo) {
    const t = topo.transform || { scale: [1, 1], translate: [0, 0] };
    return topo.arcs.map((arc) => {
        let x = 0;
        let y = 0;
        return arc.map((p) => {
            x += p[0];
            y += p[1];
            return [x * t.scale[0] + t.translate[0], y * t.scale[1] + t.translate[1]];
        });
    });
}

function ringFrom(arcs, idxs) {
    const pts = [];
    idxs.forEach((i, k) => {
        let a = i < 0 ? arcs[~i].slice().reverse() : arcs[i];
        if (k > 0) a = a.slice(1);
        for (const p of a) pts.push(p);
    });
    return pts;
}

function toFeatures(topo, arcs, name) {
    return topo.objects[name].geometries.map((g) => {
        let coordinates;
        if (g.type === 'Polygon') {
            coordinates = g.arcs.map((r) => ringFrom(arcs, r));
        } else {
            coordinates = g.arcs.map((poly) => poly.map((r) => ringFrom(arcs, r)));
        }
        return { type: 'Feature', properties: g.properties || {}, geometry: { type: g.type, coordinates } };
    });
}

// ---------------------------------------------------------------------------
// ตัวช่วยเรียก API
// ---------------------------------------------------------------------------
function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

async function api(url, { method = 'GET', body = null, form = null } = {}) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' };
    let payload = null;
    if (form) {
        payload = form;
    } else if (body) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }
    let res;
    try {
        res = await fetch(url, { method, headers, body: payload, credentials: 'same-origin' });
    } catch (e) {
        throw new Error('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองใหม่');
    }
    let json = {};
    try {
        json = await res.json();
    } catch (e) {
        json = {};
    }
    if (!res.ok) {
        const first = json.errors ? Object.values(json.errors)[0] : null;
        const msg = (Array.isArray(first) ? first[0] : first)
            || json.message
            || (res.status === 419 ? 'หน้านี้เปิดนานเกินไป กรุณารีเฟรชหน้าแล้วลองใหม่'
                : res.status === 429 ? 'ทำรายการถี่เกินไป กรุณารอสักครู่'
                    : 'เกิดข้อผิดพลาด กรุณาลองใหม่');
        const err = new Error(msg);
        err.payload = json;
        throw err;
    }
    return json;
}

function notify(message, type = 'info') {
    if (window.showNotification) window.showNotification(message, type);
}

// ---------------------------------------------------------------------------
// ตัวแผนที่ (เก็บนอก Alpine เพื่อไม่ให้ proxy หุ้มวัตถุ D3 ขนาดใหญ่)
// ---------------------------------------------------------------------------
const M = {
    svg: null,
    root: null,
    zoomer: null,
    path: null,
    amp: [],
    pro: [],
    reg: [],
    ampByCode: {},
    proByCode: {},
    regByKey: {},
    ampSel: null,
    k: 1,
    W: 0,
    H: 0,
    cw: 0,
    ch: 0,
};

function zoneMap(cfg) {
    return {
        // ---------------- สถานะ ----------------
        cfg,
        ready: false,
        loadError: '',
        // keyman = คีย์แมนที่แอดมินกำหนด (ผู้จัดการเขตได้) · คนอื่นดูเขต + แชทหาผู้จัดการเขตได้อย่างเดียว
        me: { id: 0, keyman: !!cfg.keyman, profile: false, suggested_name: '', suggested_photo: '', unread: 0 },
        managers: [],
        claims: {},
        total: 928,
        maxClaims: 150,
        palette: [],
        level: 'country', // country | region | province
        region: null,
        province: null,
        selected: null,
        focusManager: null,
        hover: { show: false, x: 0, y: 0, title: '', sub: '' },
        search: '',
        tab: 'area', // area | profile | office | officeView
        officeView: null,
        officePop: { show: false, x: 0, y: 0, below: false },
        busy: false,
        profileForm: { display_name: '', color: '', photoFile: null, preview: '' },
        officeForm: { lat: null, lng: null, address: '', name: '', hours: '' },
        mapsState: 'idle', // idle | loading | ready | nokey | error
        chat: { open: false, threads: [], peer: null, amp: null, messages: [], draft: '', sending: false, loading: false },
        counter: 0,
        _timers: [],
        // ซูเปอร์แอดมิน: กล่องเลือกสมาชิกที่จะจองให้
        assign: { open: false, codes: [], label: '', q: '', results: [], searched: false, loading: false },
        _assignSeq: 0,
        // ช่องเลือกจังหวัด/อำเภอ: q = ข้อความในช่อง · typed = กำลังพิมพ์ค้นหา (ยังไม่พิมพ์ = แสดงทั้งหมด) · at = แถวที่เลือกด้วยคีย์บอร์ด
        combo: {
            province: { q: '', open: false, typed: false, at: 0 },
            amphoe: { q: '', open: false, typed: false, at: 0 },
        },
        // เขตที่น้อง Eve เลือกให้ (เรียงจากเหมาะที่สุด) · note = ข้อความเมื่อเลือกให้ไม่ได้
        eve: { loading: false, list: [], note: '' },

        // ---------------- ค่าที่คำนวณ ----------------
        get managerById() {
            const m = {};
            for (const x of this.managers) m[x.id] = x;
            return m;
        },
        get myManager() {
            return this.managerById[this.me.id] || null;
        },
        get claimedCount() {
            return Object.keys(this.claims).length;
        },
        get myCount() {
            let n = 0;
            for (const c in this.claims) if (this.claims[c] === this.me.id) n++;
            return n;
        },
        get percent() {
            return this.total ? Math.round((this.claimedCount / this.total) * 10000) / 100 : 0;
        },
        get filteredManagers() {
            const q = this.search.trim().toLowerCase();
            const list = this.managers.filter((m) => m.count > 0 || m.office || m.id === this.me.id);
            if (!q) return list;
            return list.filter((m) => m.name.toLowerCase().includes(q) || (m.provinces || []).some((p) => p.includes(q)));
        },
        get placeResults() {
            const q = this.search.trim();
            if (!this.ready || q.length < 2) return [];
            const out = [];
            for (const p of M.pro) {
                if (p.properties.pro_th.includes(q)) out.push({ kind: 'province', code: p.properties.pro_code, label: proTitle(p.properties) });
                if (out.length >= 4) break;
            }
            for (const a of M.amp) {
                if (out.length >= 8) break;
                if (a.properties.amp_th.includes(q)) out.push({ kind: 'amphoe', code: a.properties.amp_code, label: ampTitle(a.properties) + ' ' + proTitle(a.properties) });
            }
            return out;
        },
        get selectedInfo() {
            if (!this.ready || !this.selected) return null;
            const f = M.ampByCode[this.selected];
            if (!f) return null;
            const p = f.properties;
            const owner = this.claims[p.amp_code];
            return {
                code: p.amp_code,
                name: p.amp_th,
                title: ampTitle(p),
                province: proTitle(p),
                region: REGIONS[p.reg_royin] || '',
                owner: owner ? this.managerById[owner] || { id: owner, name: 'ผู้จัดการเขต', color: '#94a3b8', photo: '' } : null,
                mine: owner === this.me.id,
            };
        },
        get provinceInfo() {
            if (!this.ready || !this.province) return null;
            const f = M.proByCode[this.province];
            if (!f) return null;
            const amps = M.amp.filter((a) => a.properties.pro_code === this.province);
            let free = 0;
            let mine = 0;
            for (const a of amps) {
                const o = this.claims[a.properties.amp_code];
                if (!o) free++;
                else if (o === this.me.id) mine++;
            }
            return { name: f.properties.pro_th, region: REGIONS[f.properties.reg_royin] || '', count: amps.length, free, mine };
        },
        // ---------------- ช่องเลือกจังหวัด/อำเภอ ----------------
        get provinceOptions() {
            if (!this.ready) return [];
            const free = {};
            const all = {};
            for (const a of M.amp) {
                const p = a.properties.pro_code;
                all[p] = (all[p] || 0) + 1;
                if (!this.claims[a.properties.amp_code]) free[p] = (free[p] || 0) + 1;
            }
            const list = M.proSorted.map(({ properties: p }) => {
                const n = free[p.pro_code] || 0;
                const taken = all[p.pro_code] - n;
                return {
                    code: p.pro_code,
                    label: p.pro_th,
                    sub: '',
                    status: this.me.keyman ? (n ? 'ว่าง ' + n : 'เต็มแล้ว') : (taken ? 'มีผู้ดูแล ' + taken : 'ยังไม่มีผู้ดูแล'),
                    tone: this.me.keyman === (n > 0) ? 'free' : 'taken',
                };
            });
            return this.matchPlaces(list, this.combo.province);
        },
        // ยังไม่เลือกจังหวัด → พิมพ์ชื่ออำเภอหาจากทั้งประเทศได้เลย
        get amphoeOptions() {
            if (!this.ready) return [];
            const c = this.combo.amphoe;
            if (!this.province && (!c.typed || !placeKey(c.q))) return [];
            const list = M.ampSorted.filter((a) => !this.province || a.properties.pro_code === this.province).map(({ properties: p }) => {
                const o = this.claims[p.amp_code];
                return {
                    code: p.amp_code,
                    label: p.amp_th,
                    sub: this.province ? '' : proTitle(p),
                    status: !o ? (this.me.keyman ? 'ว่าง' : 'ยังไม่มีผู้ดูแล') : (o === this.me.id ? 'ของฉัน' : 'มีผู้ดูแล'),
                    tone: !o ? 'free' : (o === this.me.id ? 'mine' : 'taken'),
                };
            });
            return this.matchPlaces(list, c).slice(0, 60);
        },
        get selectedHint() {
            return this.selected ? this.eve.list.find((z) => z.code === this.selected) || null : null;
        },
        get legend() {
            // อ่าน ready ก่อน — ข้อมูลแผนที่ (M) ไม่ใช่ค่า reactive จึงต้องผูกกับ ready ให้คำนวณใหม่ตอนโหลดเสร็จ
            if (!this.ready) return [];
            const ids = new Set();
            const scope = this.level === 'province' ? (a) => a.properties.pro_code === this.province
                : this.level === 'region' ? (a) => a.properties.reg_royin === this.region : () => true;
            for (const a of M.amp) {
                if (!scope(a)) continue;
                const o = this.claims[a.properties.amp_code];
                if (o) ids.add(o);
            }
            return [...ids].map((id) => this.managerById[id]).filter(Boolean).slice(0, 10);
        },
        // รายชื่อในกล่อง "จองให้ใคร": ยังไม่พิมพ์ = ผู้จัดการเขตบนแผนที่ · พิมพ์แล้ว = ผลค้นหาจากสมาชิกทั้งหมด
        get assignChoices() {
            if (this.assign.searched || this.assign.loading) return this.assign.results;
            return this.managers.filter((m) => m.id !== this.me.id)
                .map((m) => ({ id: m.id, name: m.name, photo: m.photo, count: m.count, hint: this.zoneText(m), eligible: true }));
        },
        // การ์ดชื่อพื้นที่บนแผนที่ (ทอง) — เช่น "จังหวัดขอนแก่น · 26 อำเภอ"
        get areaTitle() {
            if (!this.ready) return null;
            if (this.level === 'province' && M.proByCode[this.province]) {
                const n = M.amp.filter((a) => a.properties.pro_code === this.province).length;
                return { name: 'จังหวัด' + M.proByCode[this.province].properties.pro_th, sub: n + ' อำเภอ' };
            }
            if (this.level === 'region' && this.region) {
                const p = M.pro.filter((f) => f.properties.reg_royin === this.region).length;
                const a = M.amp.filter((f) => f.properties.reg_royin === this.region).length;
                return { name: REGIONS[this.region], sub: p + ' จังหวัด · ' + a + ' อำเภอ' };
            }
            return { name: 'ประเทศไทย', sub: M.pro.length + ' จังหวัด · ' + M.amp.length + ' อำเภอ' };
        },
        // เขตหลักของผู้จัดการ เช่น "ขอนแก่น (อีสาน)"
        zoneText(m) {
            if (!m.provinces || !m.provinces.length) return m.office ? 'มีออฟฟิศ · ยังไม่จองพื้นที่' : 'ยังไม่จองพื้นที่';
            const first = m.provinces[0];
            let reg = '';
            if (this.ready) {
                const f = M.pro.find((p) => p.properties.pro_th === first);
                if (f) reg = (REGIONS[f.properties.reg_royin] || '').replace('ภาค', '');
            }
            return first + (reg ? ' (' + reg + ')' : '') + (m.provinces.length > 1 ? ' +' + (m.provinces.length - 1) : '');
        },
        get crumbs() {
            const c = [{ label: 'ประเทศไทย', go: () => this.goCountry() }];
            if (!this.ready) return c;
            if (this.region) c.push({ label: REGIONS[this.region] || this.region, go: () => this.goRegion(this.region) });
            if (this.province && M.proByCode[this.province]) c.push({ label: M.proByCode[this.province].properties.pro_th, go: () => this.goProvince(this.province) });
            return c;
        },
        comboOptions(kind) {
            return kind === 'province' ? this.provinceOptions : this.amphoeOptions;
        },

        // ชื่อที่ขึ้นต้นด้วยคำที่พิมพ์มาก่อน แล้วจึงชื่อที่มีคำนั้นอยู่ข้างใน
        matchPlaces(list, c) {
            const q = c.typed ? placeKey(c.q) : '';
            if (!q) return list;
            const names = (o) => [o.label.replace('-', ''), PLACE_ALIASES[o.code] || ''];
            const starts = list.filter((o) => names(o).some((n) => n.startsWith(q)));
            const inside = list.filter((o) => !starts.includes(o) && names(o).some((n) => n.includes(q)));
            return starts.concat(inside);
        },

        openCombo(kind, el) {
            for (const k in this.combo) if (k !== kind) this.closeCombo(k);
            const c = this.combo[kind];
            if (!c.open) {
                Object.assign(c, { open: true, typed: false });
                const now = kind === 'province' ? this.province : this.selected;
                c.at = Math.max(0, this.comboOptions(kind).findIndex((o) => o.code === now));
                el?.select();
                this.showComboRow(kind);
            }
        },

        typeCombo(kind) {
            Object.assign(this.combo[kind], { open: true, typed: true, at: 0 });
        },

        moveCombo(kind, step) {
            const c = this.combo[kind];
            const n = this.comboOptions(kind).length;
            if (!c.open) return this.openCombo(kind);
            if (n) c.at = (c.at + step + n) % n;
            this.showComboRow(kind);
        },

        showComboRow(kind) {
            this.$nextTick(() => {
                const row = document.getElementById('zm-' + kind + '-' + this.combo[kind].at);
                if (row) row.parentElement.scrollTop = row.offsetTop - row.parentElement.clientHeight / 2;
            });
        },

        enterCombo(kind) {
            const c = this.combo[kind];
            const o = this.comboOptions(kind)[c.at];
            if (c.open && o) this.chooseCombo(kind, o.code);
        },

        // ปิดโดยไม่ได้เลือก → ข้อความในช่องกลับเป็นที่ที่แผนที่แสดงอยู่
        closeCombo(kind) {
            Object.assign(this.combo[kind], { open: false, typed: false });
            this.syncCombo();
        },

        syncCombo() {
            if (!this.ready) return;
            const { province, amphoe } = this.combo;
            if (!province.typed) province.q = M.proByCode[this.province]?.properties.pro_th || '';
            if (!amphoe.typed) amphoe.q = M.ampByCode[this.selected]?.properties.amp_th || '';
        },

        chooseCombo(kind, code) {
            this.eve.note = '';
            document.activeElement?.blur?.();
            this.closeCombo(kind);
            if (kind === 'province') this.goProvince(code);
            else this.flyTo(code);
            this.syncCombo();
            this.showMap();
        },

        clearCombo(kind) {
            this.eve.note = '';
            if (kind === 'province') {
                this.goCountry();
            } else {
                this.selected = null;
                if (this.province) this.goProvince(this.province);
            }
            this.closeCombo(kind);
        },

        // ---------------- เริ่มต้น ----------------
        async init() {
            // ช่องเลือกตามที่กดบนแผนที่เสมอ
            this.$watch('selected', (code) => {
                this.syncCombo();
                document.documentElement.classList.toggle('zm-card-open', !!code);
            });
            this.$watch('province', () => this.syncCombo());
            // เปลี่ยนอำเภอ/จังหวัดระหว่างเลือกคน → ปิดกล่อง กันจองผิดพื้นที่
            this.$watch('selected', () => this.closeAssign());
            this.$watch('province', () => this.closeAssign());
            try {
                const [topo] = await Promise.all([
                    fetch(this.cfg.topoUrl, { credentials: 'same-origin' }).then((r) => {
                        if (!r.ok) throw new Error('topo');
                        return r.json();
                    }),
                    this.reload(),
                ]);
                const arcs = decodeArcs(topo);
                M.amp = toFeatures(topo, arcs, 'amphoe');
                M.pro = toFeatures(topo, arcs, 'province');
                M.reg = toFeatures(topo, arcs, 'region');
                M.ampByCode = Object.fromEntries(M.amp.map((f) => [f.properties.amp_code, f]));
                M.proByCode = Object.fromEntries(M.pro.map((f) => [f.properties.pro_code, f]));
                M.regByKey = Object.fromEntries(M.reg.map((f) => [f.properties.reg_royin, f]));
                M.proSorted = [...M.pro].sort((a, b) => a.properties.pro_th.localeCompare(b.properties.pro_th, 'th'));
                M.ampSorted = [...M.amp].sort((a, b) => a.properties.amp_th.localeCompare(b.properties.amp_th, 'th'));
                this.buildMap();
                this.ready = true;
                this.animateCounter();
                this.$watch('claims', () => this.animateCounter());
            } catch (e) {
                this.loadError = 'โหลดแผนที่ไม่สำเร็จ กรุณารีเฟรชหน้าอีกครั้ง';
                return;
            }

            if (!this.me.profile) {
                this.profileForm.display_name = this.me.suggested_name;
            }

            this.openZoneFromUrl();
            // แชทน้อง Eve ในหน้านี้: กดปุ่มเขตแล้วบินไปเลย ไม่ต้องโหลดหน้าใหม่
            window.addEventListener('zone-map:go', (ev) => {
                if (ev.detail && this.goZone(ev.detail)) ev.detail.handled = true;
            });

            // กล่องแชทเปิดไว้ตั้งแต่แรก (ตามแบบ) — โหลดรายการห้องแชท
            // ?chat=<user_id> (มาจากการกดแจ้งเตือนข้อความใหม่) → เปิดห้องคุยกับคนนั้นเลย
            this.openChat()
                .then(() => this.openChatFromUrl())
                .catch(() => {});

            // ดึงข้อมูลใหม่เป็นรอบ (เฉพาะตอนแท็บเปิดอยู่)
            this._timers.push(setInterval(() => {
                if (document.hidden) return;
                if (this.chat.open && this.chat.peer) this.pollMessages();
                else this.pollThreads();
            }, 8000));
            this._timers.push(setInterval(() => {
                if (!document.hidden && !this.busy) this.reload().then(() => this.paint());
            }, 60000));

            window.addEventListener('resize', () => this.onResize());
        },

        destroy() {
            this._timers.forEach(clearInterval);
        },

        async reload() {
            const json = await api(this.cfg.urls.data);
            const d = json.data;
            this.me = d.me;
            this.managers = d.managers;
            this.claims = d.claims || {};
            this.total = d.total;
            this.maxClaims = d.max_claims;
            this.palette = d.palette;
            if (this.myManager && !this.profileForm.display_name) {
                this.profileForm.display_name = this.myManager.name;
                this.profileForm.color = this.myManager.color;
            }
        },

        // ตัวเลขจำนวนที่จองวิ่งจากค่าปัจจุบันไปค่าใหม่ (ตอนโหลดครั้งแรก และทุกครั้งที่ข้อมูลการจองเปลี่ยน)
        animateCounter() {
            const from = this.counter;
            const target = this.claimedCount;
            if (from === target) return;
            const start = performance.now();
            const step = (t) => {
                const p = Math.min(1, (t - start) / 1200);
                this.counter = Math.round(from + (target - from) * (1 - Math.pow(1 - p, 3)));
                if (p < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        },

        // ---------------- วาดแผนที่ ----------------
        buildMap() {
            const box = this.$refs.mapBox;
            const R = Math.PI / 180;
            const merc = (lon, lat) => [lon, Math.log(Math.tan(Math.PI / 4 + (lat * R) / 2)) / R];

            // หากรอบของประเทศในพิกัดเมอร์เคเตอร์ แล้วแปลงเป็นพื้นที่ภาพขนาด W×H
            let x0 = Infinity; let y0 = Infinity; let x1 = -Infinity; let y1 = -Infinity;
            const scan = (c) => {
                if (typeof c[0] === 'number') {
                    const [x, y] = merc(c[0], c[1]);
                    if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
                    return;
                }
                c.forEach(scan);
            };
            M.reg.forEach((f) => scan(f.geometry.coordinates));
            M.W = 600;
            const s = M.W / (x1 - x0);
            M.H = (y1 - y0) * s;
            const proj = geoTransform({
                point(lon, lat) {
                    const [x, y] = merc(lon, lat);
                    this.stream.point((x - x0) * s, (y1 - y) * s);
                },
            });
            M.path = geoPath(proj);
            M.project = (lon, lat) => { const [x, y] = merc(lon, lat); return [(x - x0) * s, (y1 - y) * s]; };

            const svg = select(box).append('svg')
                .attr('class', 'zm-svg block w-full h-full touch-none select-none')
                .attr('role', 'img')
                .attr('aria-label', 'แผนที่ประเทศไทยแบ่งตามเขตผู้จัดการ');
            M.svg = svg;

            // นิยามที่ใช้ร่วม: ตัดรูปโปรไฟล์เป็นวงกลม + เงาเรืองแสง
            const defs = svg.append('defs');
            defs.append('clipPath').attr('id', 'zm-clip-circle').attr('clipPathUnits', 'objectBoundingBox')
                .append('circle').attr('cx', 0.5).attr('cy', 0.5).attr('r', 0.5);
            const glow = defs.append('filter').attr('id', 'zm-glow').attr('x', '-50%').attr('y', '-50%').attr('width', '200%').attr('height', '200%');
            glow.append('feGaussianBlur').attr('stdDeviation', 3).attr('result', 'b');
            const fm = glow.append('feMerge');
            fm.append('feMergeNode').attr('in', 'b');
            fm.append('feMergeNode').attr('in', 'SourceGraphic');

            const root = svg.append('g');
            M.root = root;
            const self = this;

            // ชั้นอำเภอ (ใช้รับคลิก/โฮเวอร์ทุกระดับ)
            M.ampSel = root.append('g').attr('class', 'zm-amp')
                .selectAll('path').data(M.amp).join('path')
                .attr('d', M.path)
                .attr('vector-effect', 'non-scaling-stroke')
                .attr('class', 'zm-area cursor-pointer')
                .style('animation-delay', (d) => (Object.keys(REGIONS).indexOf(d.properties.reg_royin) * 120 + (parseInt(d.properties.amp_code, 10) % 17) * 18) + 'ms')
                .on('mousemove', (ev, d) => self.onHover(ev, d))
                .on('mouseleave', () => { self.hover.show = false; })
                .on('click', (ev, d) => { ev.stopPropagation(); self.onAreaClick(d); });

            // เส้นขอบจังหวัดและภาค (ไม่รับคลิก)
            root.append('g').attr('class', 'zm-pro pointer-events-none')
                .selectAll('path').data(M.pro).join('path')
                .attr('d', M.path).attr('vector-effect', 'non-scaling-stroke');
            root.append('g').attr('class', 'zm-reg pointer-events-none')
                .selectAll('path').data(M.reg).join('path')
                .attr('d', M.path).attr('vector-effect', 'non-scaling-stroke');

            root.append('g').attr('class', 'zm-glow-layer pointer-events-none');
            root.append('g').attr('class', 'zm-labels pointer-events-none');
            root.append('g').attr('class', 'zm-pins');
            root.append('g').attr('class', 'zm-offices');

            M.zoomer = zoom().scaleExtent([0.8, 80])
                .on('zoom', (ev) => {
                    root.attr('transform', ev.transform);
                    M.k = ev.transform.k;
                    M.t = ev.transform;
                    self.rescale();
                    self.placeOfficePop();
                });
            svg.call(M.zoomer).on('dblclick.zoom', null);
            svg.on('click', () => { self.selected = null; self.officePop.show = false; self.paintGlow(); });

            this.measure();
            svg.call(M.zoomer.transform, this.fitTransform([[0, 0], [M.W, M.H]], 0.94));
            this.buildMini();
            this.paint();
        },

        // แผนที่ย่อมุมซ้ายบน: 6 ภาคสีนีออน ภาคที่กำลังดูเรืองแสง · คลิกเพื่อไปภาคนั้น
        buildMini() {
            const box = this.$refs.miniBox;
            if (!box) return;
            const self = this;
            const svg = select(box).append('svg')
                .attr('viewBox', `-4 -4 ${M.W + 8} ${M.H + 8}`)
                .attr('class', 'block h-full w-full')
                .attr('aria-hidden', 'true');
            M.miniSel = svg.append('g').selectAll('path').data(M.reg).join('path')
                .attr('d', M.path)
                .attr('class', 'zm-mini cursor-pointer')
                .style('fill', (d) => REGION_HUES[d.properties.reg_royin] || '#a78bfa')
                .on('click', (ev, d) => { ev.stopPropagation(); self.goRegion(d.properties.reg_royin); });
        },

        paintMini() {
            if (!M.miniSel) return;
            M.miniSel.classed('zm-mini-on', (d) => d.properties.reg_royin === this.region)
                .classed('zm-mini-off', (d) => !!this.region && d.properties.reg_royin !== this.region);
        },

        // วางป๊อปอัปออฟฟิศให้ลอยเหนือหมุดตามการซูม/เลื่อนแผนที่
        placeOfficePop() {
            const m = this.officeView;
            if (!this.officePop.show || !m || !m.office || !M.t) return;
            const [x, y] = M.project(m.office.lng, m.office.lat);
            const sx = M.t.x + x * M.t.k;
            const sy = M.t.y + y * M.t.k;
            const r = this.$refs.mapBox.getBoundingClientRect();
            const vx = sx * (r.width / M.cw);
            const vy = sy * (r.height / M.ch);
            this.officePop.x = Math.max(150, Math.min(r.width - 150, vx));
            this.officePop.y = vy;
            this.officePop.below = vy < 230;
        },

        measure() {
            const r = this.$refs.mapBox.getBoundingClientRect();
            M.cw = Math.max(240, r.width);
            M.ch = Math.max(320, r.height);
            M.svg.attr('viewBox', `0 0 ${M.cw} ${M.ch}`);
        },

        onResize() {
            if (!M.svg) return;
            clearTimeout(this._rz);
            this._rz = setTimeout(() => {
                this.measure();
                if (this.selected && this._flown === this.selected) this.zoomToAmp(this.selected, false);
                else M.svg.call(M.zoomer.transform, this.fitTransform(this.currentBounds(), 0.9));
            }, 150);
        },

        currentBounds() {
            if (this.level === 'province' && M.proByCode[this.province]) return M.path.bounds(M.proByCode[this.province]);
            if (this.level === 'region' && M.regByKey[this.region]) return M.path.bounds(M.regByKey[this.region]);
            return [[0, 0], [M.W, M.H]];
        },

        // bottom = ความสูงด้านล่างที่มีการ์ดบังอยู่ (จัดให้อยู่กลางส่วนที่มองเห็น)
        fitTransform([[a, b], [c, d]], pad = 0.88, bottom = 0) {
            const h = M.ch - bottom;
            const k = Math.min(80, pad / Math.max((c - a) / M.cw, (d - b) / h));
            return zoomIdentity.translate(M.cw / 2 - k * (a + c) / 2, h / 2 - k * (b + d) / 2).scale(k);
        },

        zoomTo(bounds, pad, bottom) {
            M.svg.transition().duration(900).call(M.zoomer.transform, this.fitTransform(bounds, pad, bottom));
        },

        zoomBy(f) {
            if (M.svg) M.svg.transition().duration(400).call(M.zoomer.scaleBy, f);
        },

        resetView() {
            this.focusManager = null;
            this.goCountry();
        },

        // อำเภอที่จองแล้ว = สีผู้จัดการ · ที่ยังว่าง = สีนีออนประจำภาค (โปร่ง, ดูคลาส zm-free)
        fillFor(d) {
            const o = this.claims[d.properties.amp_code];
            if (!o) return REGION_HUES[d.properties.reg_royin] || '#a78bfa';
            return (this.managerById[o] || {}).color || '#94a3b8';
        },

        // ระบายสีตามผู้จอง + หรี่พื้นที่ที่ไม่ใช่ของผู้จัดการที่เลือก
        paint() {
            if (!M.ampSel) return;
            const focus = this.focusManager;
            M.ampSel
                .classed('zm-free', (d) => !this.claims[d.properties.amp_code])
                .classed('zm-dim', (d) => {
                    if (focus) return this.claims[d.properties.amp_code] !== focus;
                    if (this.level === 'region') return d.properties.reg_royin !== this.region;
                    if (this.level === 'province') return d.properties.pro_code !== this.province;
                    return false;
                })
                .style('fill', (d) => this.fillFor(d));
            this.paintMini();
            this.paintLabels();
            this.paintPins();
            this.paintOffices();
            this.paintGlow();
        },

        paintGlow() {
            const g = M.root.select('.zm-glow-layer');
            const f = this.selected ? M.ampByCode[this.selected] : null;
            g.selectAll('path').data(f ? [f] : [], (d) => d.properties.amp_code).join(
                (enter) => enter.append('path').attr('class', 'zm-selected').attr('vector-effect', 'non-scaling-stroke').attr('filter', 'url(#zm-glow)').attr('d', M.path),
                (update) => update,
                (exit) => exit.remove(),
            );
        },

        paintLabels() {
            let items = [];
            if (this.level === 'country') {
                items = M.reg.map((f) => ({ key: 'r' + f.properties.reg_royin, c: M.path.centroid(f), t: REGIONS[f.properties.reg_royin], size: 15 }));
            } else if (this.level === 'region') {
                items = M.pro.filter((f) => f.properties.reg_royin === this.region)
                    .map((f) => ({ key: 'p' + f.properties.pro_code, c: M.path.centroid(f), t: f.properties.pro_th, size: 12 }));
            } else {
                items = M.amp.filter((f) => f.properties.pro_code === this.province)
                    .map((f) => ({ key: 'a' + f.properties.amp_code, c: M.path.centroid(f), t: ampTitle(f.properties), size: 11, pinned: !!this.claims[f.properties.amp_code] }));
            }
            M.root.select('.zm-labels').selectAll('text').data(items, (d) => d.key).join(
                (enter) => enter.append('text').attr('class', 'zm-label').attr('text-anchor', 'middle'),
            )
                // อำเภอที่มีหมุดรูปคน → ชื่ออยู่ใต้หมุด (em ย่อ/ขยายตามขนาดตัวอักษรจึงคงที่บนจอ)
                .attr('dy', (d) => (d.pinned ? '1.45em' : '0.35em'))
                .attr('x', (d) => d.c[0]).attr('y', (d) => d.c[1])
                .attr('data-size', (d) => d.size)
                .text((d) => d.t);
            this.rescale();
        },

        // หมุดรูปผู้จัดการบนอำเภอที่จองแล้ว (เฉพาะจังหวัดที่ซูมอยู่)
        paintPins() {
            const items = [];
            if (this.level === 'province') {
                // ระดับจังหวัด: หมุดละอำเภอที่จองแล้ว
                for (const f of M.amp) {
                    if (f.properties.pro_code !== this.province) continue;
                    const o = this.claims[f.properties.amp_code];
                    if (!o || !this.managerById[o]) continue;
                    const m = this.managerById[o];
                    const c = M.path.centroid(f);
                    items.push({ key: 'a' + f.properties.amp_code + ':' + o, x: c[0], y: c[1], m, code: f.properties.amp_code });
                }
            } else {
                // ระดับประเทศ/ภาค: หมุดเดียวต่อผู้จัดการต่อจังหวัด (กลางอำเภอที่จอง) — ไม่ให้หมุดล้นแผนที่
                const groups = {};
                for (const f of M.amp) {
                    if (this.level === 'region' && f.properties.reg_royin !== this.region) continue;
                    const o = this.claims[f.properties.amp_code];
                    if (!o || !this.managerById[o]) continue;
                    const k = o + ':' + f.properties.pro_code;
                    const c = M.path.centroid(f);
                    const g = groups[k] || (groups[k] = { x: 0, y: 0, n: 0, o, code: f.properties.amp_code });
                    g.x += c[0]; g.y += c[1]; g.n++;
                }
                for (const k in groups) {
                    const g = groups[k];
                    items.push({ key: 'p' + k, x: g.x / g.n, y: g.y / g.n, m: this.managerById[g.o], code: g.code });
                }
            }
            const self = this;
            M.root.select('.zm-pins').selectAll('g.zm-pin').data(items, (d) => d.key).join(
                (enter) => {
                    const g = enter.append('g').attr('class', 'zm-pin cursor-pointer')
                        .on('click', (ev, d) => { ev.stopPropagation(); self.selectAmp(d.code); });
                    const inner = g.append('g').attr('class', 'zm-pin-drop');
                    // วงเรืองแสงที่ฐานหมุด
                    const ring = inner.append('ellipse').attr('cx', 0).attr('cy', 0).attr('rx', 8).attr('ry', 3.5)
                        .attr('fill', 'none').attr('stroke', (d) => d.m.color).attr('stroke-width', 1.6);
                    ring.append('animate').attr('attributeName', 'rx').attr('values', '6;20').attr('dur', '2.4s').attr('repeatCount', 'indefinite');
                    ring.append('animate').attr('attributeName', 'ry').attr('values', '2.5;8').attr('dur', '2.4s').attr('repeatCount', 'indefinite');
                    ring.append('animate').attr('attributeName', 'opacity').attr('values', '0.95;0').attr('dur', '2.4s').attr('repeatCount', 'indefinite');
                    inner.append('ellipse').attr('rx', 6).attr('ry', 2.4).attr('fill', (d) => d.m.color).attr('opacity', 0.7);
                    // ก้านหมุด + รูปวงกลมขอบสีประจำตัว
                    inner.append('path').attr('d', 'M-5,-14 L0,-1 L5,-14Z').attr('fill', (d) => d.m.color);
                    inner.append('circle').attr('cy', -29).attr('r', 17).attr('fill', (d) => d.m.color)
                        .attr('stroke', '#fff').attr('stroke-width', 2).attr('filter', 'url(#zm-glow)');
                    inner.append('image').attr('x', -14).attr('y', -43).attr('width', 28).attr('height', 28)
                        .attr('preserveAspectRatio', 'xMidYMid slice').attr('clip-path', 'url(#zm-clip-circle)')
                        .attr('href', (d) => d.m.photo);
                    inner.append('title').text((d) => d.m.name);
                    return g;
                },
            ).attr('data-x', (d) => d.x).attr('data-y', (d) => d.y);
            this.rescale();
        },

        // หมุดออฟฟิศสีทอง (แสดงทุกระดับ)
        paintOffices() {
            const items = this.managers.filter((m) => m.office).map((m) => {
                const [x, y] = M.project(m.office.lng, m.office.lat);
                return { key: 'o' + m.id, x, y, m };
            });
            const self = this;
            M.root.select('.zm-offices').selectAll('g.zm-office').data(items, (d) => d.key).join(
                (enter) => {
                    const g = enter.append('g').attr('class', 'zm-office cursor-pointer')
                        .on('click', (ev, d) => { ev.stopPropagation(); self.showOffice(d.m.id); });
                    const inner = g.append('g').attr('class', 'zm-pin-drop');
                    const ring = inner.append('circle').attr('r', 6).attr('fill', 'none').attr('stroke', '#FBBF24').attr('stroke-width', 2);
                    ring.append('animate').attr('attributeName', 'r').attr('values', '6;22').attr('dur', '2.2s').attr('repeatCount', 'indefinite');
                    ring.append('animate').attr('attributeName', 'opacity').attr('values', '0.9;0').attr('dur', '2.2s').attr('repeatCount', 'indefinite');
                    inner.append('rect').attr('x', -11).attr('y', -11).attr('width', 22).attr('height', 22).attr('rx', 6)
                        .attr('fill', '#F59E0B').attr('stroke', '#FEF3C7').attr('stroke-width', 1.5).attr('filter', 'url(#zm-glow)');
                    inner.append('text').attr('text-anchor', 'middle').attr('dy', '0.38em').attr('font-size', 13).text('🏢');
                    inner.append('title').text((d) => 'ออฟฟิศ ' + d.m.name);
                    return g;
                },
            ).attr('data-x', (d) => d.x).attr('data-y', (d) => d.y);
            this.rescale();
        },

        // ขนาดหมุด/ตัวหนังสือคงที่บนจอไม่ว่าจะซูมเท่าไร
        rescale() {
            if (!M.root) return;
            const k = M.k || 1;
            M.root.selectAll('.zm-label').attr('font-size', function () { return (+this.getAttribute('data-size') || 12) / k; })
                .attr('stroke-width', 3 / k);
            M.root.selectAll('g.zm-pin, g.zm-office').attr('transform', function () {
                return `translate(${this.getAttribute('data-x')},${this.getAttribute('data-y')}) scale(${1 / k})`;
            });
        },

        // ---------------- การโต้ตอบกับแผนที่ ----------------
        onHover(ev, d) {
            const r = this.$refs.mapBox.getBoundingClientRect();
            const o = this.claims[d.properties.amp_code];
            const m = o ? this.managerById[o] : null;
            this.hover = {
                show: true,
                x: ev.clientX - r.left,
                y: ev.clientY - r.top,
                title: this.level === 'country' ? REGIONS[d.properties.reg_royin]
                    : this.level === 'region' ? proTitle(d.properties) : ampTitle(d.properties),
                sub: this.level === 'province' ? (m ? 'ดูแลโดย ' + m.name : (this.me.keyman ? 'ว่าง — คลิกเพื่อจอง' : 'ยังไม่มีผู้จัดการเขต')) : 'คลิกเพื่อซูมเข้า',
            };
        },

        onAreaClick(d) {
            const p = d.properties;
            if (this.level === 'country') return this.goRegion(p.reg_royin);
            if (this.level === 'region') {
                if (p.reg_royin !== this.region) return this.goRegion(p.reg_royin);
                return this.goProvince(p.pro_code);
            }
            if (p.pro_code !== this.province) return this.goProvince(p.pro_code);
            this.selectAmp(p.amp_code);
        },

        goCountry() {
            this.level = 'country';
            this.region = null;
            this.province = null;
            this.selected = null;
            this.zoomTo([[0, 0], [M.W, M.H]], 0.94);
            this.paint();
        },

        goRegion(key) {
            if (!M.regByKey[key]) return;
            this.level = 'region';
            this.region = key;
            this.province = null;
            this.selected = null;
            this.zoomTo(M.path.bounds(M.regByKey[key]));
            this.paint();
        },

        goProvince(code) {
            const f = M.proByCode[code];
            if (!f) return;
            this.level = 'province';
            this.region = f.properties.reg_royin;
            this.province = code;
            this.selected = null;
            this.tab = 'area';
            this.zoomTo(M.path.bounds(f));
            this.paint();
        },

        selectAmp(code) {
            const f = M.ampByCode[code];
            if (!f) return;
            if (this.province !== f.properties.pro_code) this.goProvince(f.properties.pro_code);
            this.selected = code;
            this.tab = 'area';
            this.paintGlow();
            // จอเล็กมีการ์ดจองลอยบนแผนที่แล้ว ไม่ต้องเลื่อนหน้าหนีแผนที่
            if (isWide()) this.$nextTick(() => this.$refs.panel?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
        },

        // เลือกอำเภอแล้วบินไปให้เห็นชัด ๆ (จากช่องเลือก / น้อง Eve / ลิงก์)
        flyTo(code) {
            if (!M.ampByCode[code]) return false;
            this.focusManager = null;
            this.selectAmp(code);
            this.paint();
            this.zoomToAmp(code);
            return true;
        },

        zoomToAmp(code, animate = true) {
            this._flown = code;
            // รอการ์ดจองขึ้นก่อน จะได้รู้ว่าบังแผนที่ไปเท่าไร
            this.$nextTick(() => {
                const bounds = M.path.bounds(M.ampByCode[code]);
                const bottom = this.hiddenBelow();
                if (animate) this.zoomTo(bounds, 0.5, bottom);
                else M.svg.call(M.zoomer.transform, this.fitTransform(bounds, 0.5, bottom));
            });
        },

        // จอเล็ก: ความสูงส่วนล่างของแผนที่ที่การ์ดจองกับขอบจอบังอยู่ เมื่อเลื่อนให้ช่องเลือกอยู่บนสุดของจอแล้ว (ดู showMap)
        hiddenBelow() {
            const card = this.$refs.card;
            if (isWide() || !card) return 0;
            const top = this.$refs.mapBox.getBoundingClientRect().top - this.$refs.picker.getBoundingClientRect().top
                + parseFloat(getComputedStyle(this.$refs.picker).scrollMarginTop);
            const visible = window.innerHeight - parseFloat(getComputedStyle(card).bottom) - top - card.offsetHeight;
            return Math.max(card.offsetHeight, Math.min(M.ch - 140, M.ch - visible));
        },

        // เลื่อนหน้าให้เห็นแผนที่ (จอเล็ก หรือกดมาจากส่วนอื่นของหน้า)
        showMap() {
            this.$nextTick(() => {
                const r = this.$refs.mapBox.getBoundingClientRect();
                const seen = Math.min(r.bottom, window.innerHeight) - Math.max(r.top, 0);
                const card = !isWide() && this.selected; // การ์ดจองกินที่ครึ่งล่าง ต้องเลื่อนแผนที่ขึ้นเสมอ
                if (card || seen < Math.min(r.height, window.innerHeight) * 0.7) this.$refs.picker.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        },

        pickPlace(r) {
            this.search = '';
            if (r.kind === 'province') this.goProvince(r.code);
            else this.flyTo(r.code);
            this.showMap();
        },

        // ---------------- น้อง Eve เลือกเขตให้ ----------------
        async eveChoose() {
            if (this.eve.loading) return;
            Object.assign(this.eve, { loading: true, note: '' });
            try {
                const asked = this.province;
                const at = this.selected;
                const { data } = await api(this.cfg.urls.suggest + (asked ? '?province=' + asked : ''));
                // ผู้ใช้เลือกที่อื่นเองระหว่างรอ → ไม่ดึงแผนที่กลับ
                if (this.province !== asked || this.selected !== at) return;
                if (data.status === 'ok') {
                    this.eve.list = data.zones;
                    this.flyTo(data.zones[0].code);
                    this.showMap();
                } else if (data.status === 'need_province') {
                    this.eve.note = 'บอกจังหวัดที่อยากดูแลก่อนนะคะ เลือกแล้วกดปุ่มนี้อีกครั้ง Eve จะเลือกอำเภอที่ยังว่างให้';
                    this.$refs.comboProvince?.focus();
                } else if (data.status === 'full') {
                    this.eve.note = 'คุณจองครบ ' + this.maxClaims + ' อำเภอแล้วค่ะ ยกเลิกเขตที่ไม่ได้ดูแลก่อน แล้วค่อยจองเขตใหม่';
                } else {
                    this.eve.note = (asked ? proTitle(M.proByCode[asked].properties) + ' ' : '') + 'มีผู้ดูแลครบทุกเขตแล้วค่ะ ลองเลือกจังหวัดอื่น';
                }
            } catch (e) {
                notify(e.message, 'error');
            } finally {
                this.eve.loading = false;
            }
        },

        // เขตถัดไปที่ Eve เลือกไว้ (ข้ามเขตที่มีคนจองไปแล้วระหว่างนี้)
        get eveNext() {
            const list = this.eve.list;
            const at = list.findIndex((z) => z.code === this.selected);
            for (let i = 1; at >= 0 && i < list.length; i++) {
                const z = list[(at + i) % list.length];
                if (!this.claims[z.code]) return z;
            }
            return null;
        },

        // ไปที่เขต/จังหวัดตามที่น้อง Eve หรือลิงก์บอก · รหัสที่ไม่มีจริง = ไม่ทำอะไร
        goZone({ zone = '', province = '', eve = false }) {
            if (!this.ready) return false;
            if (M.ampByCode[zone]) {
                if (eve && !this.eve.list.some((z) => z.code === zone)) this.eve.list = [{ code: zone, reason: '' }];
                this.flyTo(zone);
            } else if (M.proByCode[province]) {
                this.goProvince(province);
            } else {
                return false;
            }
            this.showMap();
            return true;
        },

        openZoneFromUrl() {
            const q = new URLSearchParams(window.location.search);
            if (q.has('zone') || q.has('province')) {
                this.goZone({ zone: q.get('zone') || '', province: q.get('province') || '', eve: q.get('from') === 'eve' });
            }
        },

        toggleFocus(m) {
            this.focusManager = this.focusManager === m.id ? null : m.id;
            this.paint();
            if (this.focusManager) {
                const mine = M.amp.filter((f) => this.claims[f.properties.amp_code] === m.id);
                if (mine.length) {
                    let a = Infinity; let b = Infinity; let c = -Infinity; let d = -Infinity;
                    for (const f of mine) {
                        const [[x0, y0], [x1, y1]] = M.path.bounds(f);
                        a = Math.min(a, x0); b = Math.min(b, y0); c = Math.max(c, x1); d = Math.max(d, y1);
                    }
                    this.zoomTo([[a, b], [c, d]], 0.8);
                } else if (m.office) {
                    const [x, y] = M.project(m.office.lng, m.office.lat);
                    this.zoomTo([[x - 20, y - 20], [x + 20, y + 20]], 0.5);
                }
            }
        },

        // ---------------- จอง / ยกเลิก ----------------
        ensureProfile() {
            if (!this.me.keyman) {
                // server ปฏิเสธอยู่แล้ว (403) — กันกดแล้วรอเปล่า ๆ
                notify('เฉพาะคนที่บริษัทกำหนดเป็นผู้จัดการเขตเท่านั้นที่จองเขตได้', 'info');
                return false;
            }
            if (this.me.profile) return true;
            this.tab = 'profile';
            notify('กรุณาลงชื่อผู้จัดการเขตก่อน แล้วค่อยจองพื้นที่', 'info');
            return false;
        },

        async claimCodes(codes) {
            if (this.busy || !codes.length || !this.ensureProfile()) return;
            this.busy = true;
            try {
                const r = await api(this.cfg.urls.claim, { method: 'POST', body: { codes } });
                notify(r.message, r.success ? 'success' : 'error');
                await this.reload();
                this.paint();
            } catch (e) {
                if (e.payload?.need_profile) this.tab = 'profile';
                notify(e.message, 'error');
            } finally {
                this.busy = false;
            }
        },

        async releaseCodes(codes, label) {
            if (this.busy || !codes.length) return;
            if (!window.confirm('ยืนยันยกเลิกการจอง ' + label + ' ?\nพื้นที่จะกลับเป็น "ว่าง" และคนอื่นจองได้ทันที')) return;
            this.busy = true;
            try {
                const r = await api(this.cfg.urls.claim, { method: 'DELETE', body: { codes } });
                notify(r.message, r.success ? 'success' : 'error');
                await this.reload();
                this.paint();
            } catch (e) {
                notify(e.message, 'error');
            } finally {
                this.busy = false;
            }
        },

        // จองเขตที่เลือกอยู่ — ยังไม่เคยลงชื่อก็กดครั้งเดียวได้ (บันทึกชื่อในช่องให้ก่อน แล้วจองต่อเลย)
        async claimSelected() {
            const code = this.selected;
            if (!code || this.busy) return;
            if (this.me.keyman && !this.me.profile && !(await this.saveProfile(true))) return;
            await this.claimCodes([code]);
        },

        releaseSelected() {
            const i = this.selectedInfo;
            if (i) this.releaseCodes([i.code], i.title);
        },

        claimProvince() {
            const codes = M.amp.filter((a) => a.properties.pro_code === this.province && !this.claims[a.properties.amp_code]).map((a) => a.properties.amp_code);
            if (!codes.length) return notify('จังหวัดนี้ไม่มีอำเภอว่างแล้ว', 'info');
            if (!window.confirm('จองอำเภอที่ว่างทั้งหมด ' + codes.length + ' อำเภอในจังหวัดนี้?')) return;
            this.claimCodes(codes);
        },

        releaseProvince() {
            const codes = M.amp.filter((a) => a.properties.pro_code === this.province && this.claims[a.properties.amp_code] === this.me.id).map((a) => a.properties.amp_code);
            if (codes.length) this.releaseCodes(codes, 'ทั้งหมด ' + codes.length + ' อำเภอของคุณในจังหวัดนี้');
        },

        // ---------------- ซูเปอร์แอดมิน: จอง/ยกเลิกแทนสมาชิก ----------------
        openAssign(codes, label) {
            if (!this.cfg.superAdmin || !codes.length) return;
            this._assignSeq++;
            this.assign = { open: true, codes, label, q: '', results: [], searched: false, loading: false };
            this.$nextTick(() => this.$refs.assignBox?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
        },

        closeAssign() {
            this._assignSeq++; // ผลค้นหาที่ยังค้างอยู่ถือว่าเก่า
            clearTimeout(this._assignTimer);
            this.assign.open = false;
        },

        openAssignSelected() {
            const i = this.selectedInfo;
            if (i && !i.owner) this.openAssign([i.code], i.title);
        },

        openAssignProvince() {
            const codes = M.amp.filter((a) => a.properties.pro_code === this.province && !this.claims[a.properties.amp_code]).map((a) => a.properties.amp_code);
            if (!codes.length) return notify('จังหวัดนี้ไม่มีอำเภอว่างแล้ว', 'info');
            this.openAssign(codes, 'อำเภอที่ว่าง ' + codes.length + ' อำเภอ จ.' + M.proByCode[this.province].properties.pro_th);
        },

        assignTyped() {
            clearTimeout(this._assignTimer);
            const q = this.assign.q.trim();
            const seq = ++this._assignSeq;
            // สั้นเกินไป (ตัวเลขตัวเดียว = ไอดีสมาชิก ค้นได้) → กลับไปแสดงรายชื่อผู้จัดการเขต
            if (q.length < 2 && !/^\d+$/.test(q)) {
                Object.assign(this.assign, { results: [], searched: false, loading: false });
                return;
            }
            Object.assign(this.assign, { results: [], searched: false, loading: true });
            this._assignTimer = setTimeout(() => this.searchMembers(q, seq), 300);
        },

        async searchMembers(q, seq) {
            try {
                const r = await api(this.cfg.urls.adminMembers + '?q=' + encodeURIComponent(q));
                if (seq !== this._assignSeq) return; // พิมพ์ต่อ/ปิดกล่องไปแล้ว
                Object.assign(this.assign, { results: r.members, searched: true, loading: false });
            } catch (e) {
                if (seq !== this._assignSeq) return;
                this.assign.loading = false;
                notify(e.message, 'error');
            }
        },

        async assignTo(user) {
            if (this.busy || !user.eligible || !this.assign.open) return;
            const codes = [...this.assign.codes];
            if (!window.confirm('ยืนยันจอง ' + this.assign.label + ' ให้ ' + user.name + ' ?')) return;
            this.busy = true;
            try {
                const r = await api(this.cfg.urls.adminClaims, { method: 'POST', body: { user_id: user.id, codes } });
                notify(r.message, r.success ? 'success' : 'error');
                if (r.success) this.closeAssign();
                await this.reload();
                this.paint();
            } catch (e) {
                notify(e.message, 'error');
            } finally {
                this.busy = false;
            }
        },

        // items = { รหัสอำเภอ: ไอดีผู้จองที่เห็นอยู่ } — เปลี่ยนมือไปแล้ว server จะไม่ยกเลิกให้
        async adminRelease(items, label) {
            if (this.busy || !this.cfg.superAdmin || !Object.keys(items).length) return;
            if (!window.confirm('ยืนยันยกเลิกการจอง ' + label + ' ?\nพื้นที่จะกลับเป็น "ว่าง" และคนอื่นจองได้ทันที')) return;
            this.busy = true;
            try {
                const r = await api(this.cfg.urls.adminClaims, { method: 'DELETE', body: { items } });
                notify(r.message, r.success ? 'success' : 'error');
                await this.reload();
                this.paint();
            } catch (e) {
                notify(e.message, 'error');
            } finally {
                this.busy = false;
            }
        },

        adminReleaseSelected() {
            const i = this.selectedInfo;
            if (i && i.owner && !i.mine) this.adminRelease({ [i.code]: i.owner.id }, i.title + ' ของ ' + i.owner.name);
        },

        adminReleaseProvince() {
            const items = {};
            for (const a of M.amp) {
                const code = a.properties.amp_code;
                if (a.properties.pro_code === this.province && this.claims[code] && this.claims[code] !== this.me.id) items[code] = this.claims[code];
            }
            const n = Object.keys(items).length;
            const people = new Set(Object.values(items)).size;
            if (n) this.adminRelease(items, n + ' อำเภอ ของสมาชิก ' + people + ' คนในจังหวัดนี้');
        },

        // ---------------- โปรไฟล์ ----------------
        pickPhoto(ev) {
            const file = ev.target.files && ev.target.files[0];
            if (!file) return;
            if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                ev.target.value = '';
                return notify('รองรับเฉพาะรูป JPG, PNG หรือ WEBP', 'error');
            }
            if (file.size > 5 * 1024 * 1024) {
                ev.target.value = '';
                return notify('รูปต้องมีขนาดไม่เกิน 5 MB', 'error');
            }
            if (this.profileForm.preview) URL.revokeObjectURL(this.profileForm.preview);
            this.profileForm.photoFile = file;
            this.profileForm.preview = URL.createObjectURL(file);
        },

        // quiet = บันทึกเพื่อจองต่อทันที (ไม่ขึ้นข้อความซ้อนกับผลการจอง) · คืน true เมื่อบันทึกได้
        async saveProfile(quiet = false) {
            if (this.busy) return false;
            const name = this.profileForm.display_name.trim();
            if (!name) {
                notify('กรุณากรอกชื่อที่จะแสดงบนแผนที่', 'error');
                return false;
            }
            this.busy = true;
            try {
                const fd = new FormData();
                fd.append('display_name', name);
                if (this.profileForm.color) fd.append('color', this.profileForm.color);
                if (this.profileForm.photoFile) fd.append('photo', this.profileForm.photoFile);
                const r = await api(this.cfg.urls.profile, { method: 'POST', form: fd });
                if (!quiet) notify(r.message, 'success');
                this.profileForm.photoFile = null;
                await this.reload();
                this.paint();
                this.tab = 'area';
                return true;
            } catch (e) {
                notify(e.message, 'error');
                return false;
            } finally {
                this.busy = false;
            }
        },

        // ---------------- ออฟฟิศ / Google Maps ----------------
        showOffice(id) {
            const m = this.managerById[id];
            if (!m || !m.office) return;
            this.officeView = m;
            // ป๊อปอัปลอยบนแผนที่ (ตามแบบ) · จอเล็กไม่มีที่พอ → ใช้แท็บด้านข้างแทน
            if (window.matchMedia('(min-width: 768px)').matches) {
                this.officePop.show = true;
                this.placeOfficePop();
            } else {
                this.tab = 'officeView';
                this.$nextTick(() => this.$refs.panel?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
            }
        },

        navUrl(o) {
            return 'https://www.google.com/maps/dir/?api=1&destination=' + o.lat + ',' + o.lng;
        },

        openOfficeTab() {
            if (!this.ensureProfile()) return;
            this.tab = 'office';
            const o = this.myManager?.office;
            if (o) this.officeForm = { lat: o.lat, lng: o.lng, address: o.address || '', name: o.name || '', hours: o.hours || '' };
            this.$nextTick(() => this.loadGoogleMaps());
        },

        loadGoogleMaps() {
            if (this.mapsState === 'ready') return this.mountPicker();
            if (this.mapsState === 'loading') return;
            if (!this.cfg.mapsKey) {
                this.mapsState = 'nokey';
                return;
            }
            this.mapsState = 'loading';
            window.__zmMapsReady = () => {
                this.mapsState = 'ready';
                this.$nextTick(() => this.mountPicker());
            };
            const s = document.createElement('script');
            s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(this.cfg.mapsKey)
                + '&libraries=places&language=th&region=TH&loading=async&callback=__zmMapsReady';
            s.async = true;
            s.onerror = () => { this.mapsState = 'error'; };
            document.head.appendChild(s);
        },

        mountPicker() {
            const el = this.$refs.gmap;
            const g = window.google && window.google.maps;
            if (!el || !g) return;
            const start = this.officeForm.lat ? { lat: +this.officeForm.lat, lng: +this.officeForm.lng }
                : this.selected && M.ampByCode[this.selected] ? { lat: M.ampByCode[this.selected].properties.lat, lng: M.ampByCode[this.selected].properties.lon }
                    : { lat: 13.7563, lng: 100.5018 };
            if (this._gmap && this._gmapEl === el) {
                this._gmap.setCenter(start);
                this._gmarker.setPosition(start);
                return;
            }
            this._gmapEl = el;
            this._gmap = new g.Map(el, {
                center: start,
                zoom: this.officeForm.lat ? 16 : 12,
                disableDefaultUI: true,
                zoomControl: true,
                gestureHandling: 'greedy',
                colorScheme: document.documentElement.classList.contains('dark') ? 'DARK' : 'LIGHT',
            });
            this._gmarker = new g.Marker({ position: start, map: this._gmap, draggable: true, title: 'ลากหมุดเพื่อย้ายตำแหน่ง' });
            this._geocoder = new g.Geocoder();
            this._gmarker.addListener('dragend', (e) => this.setOfficePoint(e.latLng.lat(), e.latLng.lng(), true));
            this._gmap.addListener('click', (e) => this.setOfficePoint(e.latLng.lat(), e.latLng.lng(), true));
            try {
                if (g.places && g.places.Autocomplete) {
                    const ac = new g.places.Autocomplete(this.$refs.gsearch, { componentRestrictions: { country: 'th' }, fields: ['geometry', 'formatted_address', 'name'] });
                    ac.addListener('place_changed', () => {
                        const p = ac.getPlace();
                        if (!p || !p.geometry) return;
                        this.setOfficePoint(p.geometry.location.lat(), p.geometry.location.lng(), false);
                        this.officeForm.address = p.formatted_address || '';
                        if (!this.officeForm.name && p.name) this.officeForm.name = p.name;
                        this._gmap.setZoom(17);
                    });
                }
            } catch (e) {
                // Places ไม่เปิดใช้กับคีย์นี้ — ใช้ค้นหาด้วย Geocoder (กด Enter) แทน
            }
            if (!this.officeForm.lat) this.setOfficePoint(start.lat, start.lng, true);
        },

        setOfficePoint(lat, lng, reverse) {
            this.officeForm.lat = Math.round(lat * 1e7) / 1e7;
            this.officeForm.lng = Math.round(lng * 1e7) / 1e7;
            if (this._gmarker) {
                this._gmarker.setPosition({ lat, lng });
                this._gmap.panTo({ lat, lng });
            }
            if (reverse && this._geocoder) {
                this._geocoder.geocode({ location: { lat, lng } }).then((r) => {
                    if (r.results && r.results[0]) this.officeForm.address = r.results[0].formatted_address;
                }).catch(() => {});
            }
        },

        searchAddress() {
            const q = (this.$refs.gsearch?.value || '').trim();
            if (!q || !this._geocoder) return;
            this._geocoder.geocode({ address: q, region: 'TH' }).then((r) => {
                const x = r.results && r.results[0];
                if (!x) return notify('ไม่พบสถานที่นี้', 'error');
                this.setOfficePoint(x.geometry.location.lat(), x.geometry.location.lng(), false);
                this.officeForm.address = x.formatted_address;
                this._gmap.setZoom(17);
            }).catch(() => notify('ไม่พบสถานที่นี้', 'error'));
        },

        useMyLocation() {
            if (!navigator.geolocation) return notify('อุปกรณ์นี้ไม่รองรับการระบุตำแหน่ง', 'error');
            navigator.geolocation.getCurrentPosition(
                (p) => this.setOfficePoint(p.coords.latitude, p.coords.longitude, true),
                () => notify('ไม่ได้รับอนุญาตให้ใช้ตำแหน่ง กรุณาเปิดสิทธิ์ตำแหน่งในเบราว์เซอร์', 'error'),
                { enableHighAccuracy: true, timeout: 10000 },
            );
        },

        async saveOffice() {
            if (this.busy) return;
            const f = this.officeForm;
            if (f.lat === null || f.lng === null || f.lat === '' || f.lng === '') return notify('กรุณาเลือกตำแหน่งออฟฟิศบนแผนที่', 'error');
            this.busy = true;
            try {
                const r = await api(this.cfg.urls.office, { method: 'POST', body: { lat: +f.lat, lng: +f.lng, address: f.address, name: f.name, hours: f.hours } });
                notify(r.message, 'success');
                await this.reload();
                this.paint();
            } catch (e) {
                notify(e.message, 'error');
            } finally {
                this.busy = false;
            }
        },

        async removeOffice() {
            if (this.busy || !window.confirm('เอาหมุดออฟฟิศออกจากแผนที่?')) return;
            this.busy = true;
            try {
                const r = await api(this.cfg.urls.office, { method: 'DELETE' });
                notify(r.message, 'success');
                this.officeForm = { lat: null, lng: null, address: '', name: '', hours: '' };
                await this.reload();
                this.paint();
            } catch (e) {
                notify(e.message, 'error');
            } finally {
                this.busy = false;
            }
        },

        // ---------------- แชท ----------------
        async openChat(managerId = null, amp = null) {
            // ทุกคนแชทหาผู้จัดการเขตได้ ไม่ต้องลงทะเบียนก่อน (server ตรวจสิทธิ์ผู้รับเอง)
            this.chat.open = true;
            if (managerId) {
                const m = this.managerById[managerId];
                this.chat.peer = m ? { id: m.id, name: m.name, photo: m.photo, color: m.color } : { id: managerId, name: 'ผู้จัดการเขต', photo: '', color: '#94a3b8' };
                this.chat.amp = amp;
                this.chat.messages = [];
                if (amp && M.ampByCode[amp] && !this.chat.draft) {
                    const where = ampTitle(M.ampByCode[amp].properties) + ' ' + proTitle(M.ampByCode[amp].properties);
                    this.chat.draft = this.me.keyman
                        ? 'สวัสดีครับ/ค่ะ สนใจขอดูแลพื้นที่ ' + where + ' ได้ไหมคะ/ครับ'
                        : 'สวัสดีครับ/ค่ะ ขอติดต่อสอบถามเรื่องพื้นที่ ' + where + ' ครับ/ค่ะ';
                }
                await this.loadMessages();
            } else {
                await this.pollThreads();
            }
        },

        // เปิดห้องแชทตาม ?chat=<user_id> ในลิงก์ (แจ้งเตือนบนเว็บ/แอปพามาที่นี่)
        openChatFromUrl() {
            let id = 0;
            try {
                id = parseInt(new URLSearchParams(window.location.search).get('chat') || '', 10);
            } catch (e) {
                return;
            }
            if (!Number.isInteger(id) || id <= 0 || id === this.me.id) return;
            const t = this.chat.threads.find((x) => x.user_id === id);
            if (t) this.openThread(t);
            else if (this.managerById[id]) this.openChat(id);
            else return;
            this.$nextTick(() => this.$refs.chatBox?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },

        openThread(t) {
            this.chat.peer = { id: t.user_id, name: t.name, photo: t.photo, color: t.color };
            this.chat.amp = null;
            this.chat.messages = [];
            this.loadMessages();
        },

        backToThreads() {
            this.chat.peer = null;
            this.chat.amp = null;
            this.pollThreads();
        },

        async loadMessages() {
            if (!this.chat.peer) return;
            this.chat.loading = true;
            const peerId = this.chat.peer.id;
            try {
                const r = await api(this.cfg.urls.chat + '/' + peerId);
                if (this.chat.peer?.id !== peerId) return; // ผู้ใช้เปลี่ยนห้องระหว่างรอ
                this.chat.messages = r.messages;
                this.scrollChat();
                this.pollThreads();
            } catch (e) {
                notify(e.message, 'error');
            } finally {
                this.chat.loading = false;
            }
        },

        async pollMessages() {
            if (!this.chat.peer || this.chat.loading) return;
            const peerId = this.chat.peer.id;
            const last = this.chat.messages.length ? this.chat.messages[this.chat.messages.length - 1].id : 0;
            try {
                const r = await api(this.cfg.urls.chat + '/' + peerId + '?after=' + last);
                if (this.chat.peer?.id !== peerId || !r.messages.length) return;
                const have = new Set(this.chat.messages.map((m) => m.id));
                const fresh = r.messages.filter((m) => !have.has(m.id));
                if (fresh.length) {
                    this.chat.messages.push(...fresh);
                    this.scrollChat();
                }
            } catch (e) {
                // เงียบไว้ — รอบถัดไปลองใหม่
            }
        },

        async pollThreads() {
            try {
                const r = await api(this.cfg.urls.chat);
                this.chat.threads = r.threads;
                this.me.unread = r.unread;
            } catch (e) {
                // เงียบไว้ — รอบถัดไปลองใหม่
            }
        },

        async sendChat() {
            const body = this.chat.draft.trim();
            if (!body || this.chat.sending || !this.chat.peer) return;
            this.chat.sending = true;
            const peerId = this.chat.peer.id;
            try {
                await api(this.cfg.urls.chat + '/' + peerId, { method: 'POST', body: { body, amp_code: this.chat.amp } });
                this.chat.draft = '';
                this.chat.amp = null;
                await this.pollMessages();
            } catch (e) {
                notify(e.message, 'error');
            } finally {
                this.chat.sending = false;
            }
        },

        scrollChat() {
            this.$nextTick(() => {
                const el = this.$refs.chatList;
                if (el) el.scrollTop = el.scrollHeight;
            });
        },

        timeText(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            const today = new Date();
            const hm = d.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' });
            return d.toDateString() === today.toDateString() ? hm : d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short' }) + ' ' + hm;
        },
    };
}

// ---------------------------------------------------------------------------
// ลงทะเบียน + เปิดใช้งานกล่องหลัก (รองรับทั้งกรณี Alpine เริ่มไปแล้วและยังไม่เริ่ม)
// ---------------------------------------------------------------------------
// เรียก initTree เร็วเกินไป (ก่อน Alpine.start ทำงานจบ) แล้วกล่องไม่ถูกสร้าง → ลองหลายจังหวะ และข้ามถ้าสร้างแล้ว
function mount() {
    const el = document.getElementById('zone-map-app');
    if (!el || !window.Alpine || el._x_dataStack) return;
    el.removeAttribute('x-ignore');
    delete el._x_ignore;
    window.Alpine.initTree(el);
}

let registered = false;
function register() {
    if (registered || !window.Alpine) return;
    registered = true;
    window.Alpine.data('zoneMap', zoneMap);
}

register();
document.addEventListener('alpine:init', register);
document.addEventListener('alpine:initialized', () => setTimeout(mount, 0));
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => setTimeout(mount, 0));
} else {
    setTimeout(mount, 0);
}
window.addEventListener('load', () => setTimeout(mount, 0));
