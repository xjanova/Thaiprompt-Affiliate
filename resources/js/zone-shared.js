/**
 * ของที่หน้าเขตทั้งสองหน้าใช้ร่วมกัน (2026-12-25)
 *   - zone-map.js    แผนที่ทั้งประเทศของผู้จัดการเขต
 *   - zone-nearby.js ผู้จัดการเขตใกล้คุณ ของผู้ใช้ทั่วไป
 */
const BANGKOK = '10';
export const ampTitle = (p) => (p.pro_code === BANGKOK ? 'เขต' : 'อ.') + p.amp_th;
export const proTitle = (p) => (p.pro_code === BANGKOK ? '' : 'จ.') + p.pro_th;

// ---------------------------------------------------------------------------
// TopoJSON → GeoJSON (ถอดเองแบบย่อ ไม่ต้องเพิ่มแพ็กเกจ)
// ---------------------------------------------------------------------------
export function decodeArcs(topo) {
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

export function toFeatures(topo, arcs, name) {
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

export async function api(url, { method = 'GET', body = null, form = null } = {}) {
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

export function notify(message, type = 'info') {
    if (window.showNotification) window.showNotification(message, type);
}

// ---------------------------------------------------------------------------
// แชทกับผู้จัดการเขต (หน้าที่ใช้ต้องมี cfg.urls.chat, me.unread และ chat = emptyChat())
// ---------------------------------------------------------------------------
export const emptyChat = () => ({ open: false, threads: [], peer: null, amp: null, messages: [], draft: '', sending: false, loading: false });

export const zoneChatActions = {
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

// ---------------------------------------------------------------------------
// ลงทะเบียน + เปิดใช้งานกล่องหลัก (รองรับทั้งกรณี Alpine เริ่มไปแล้วและยังไม่เริ่ม)
// ---------------------------------------------------------------------------
// เรียก initTree เร็วเกินไป (ก่อน Alpine.start ทำงานจบ) แล้วกล่องไม่ถูกสร้าง → ลองหลายจังหวะ และข้ามถ้าสร้างแล้ว
export function mountZonePage(id, name, factory) {
    let registered = false;
    const register = () => {
        if (registered || !window.Alpine) return;
        registered = true;
        window.Alpine.data(name, factory);
    };
    const mount = () => {
        const el = document.getElementById(id);
        if (!el || !window.Alpine || el._x_dataStack) return;
        el.removeAttribute('x-ignore');
        delete el._x_ignore;
        window.Alpine.initTree(el);
    };

    register();
    document.addEventListener('alpine:init', register);
    document.addEventListener('alpine:initialized', () => setTimeout(mount, 0));
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(mount, 0));
    } else {
        setTimeout(mount, 0);
    }
    window.addEventListener('load', () => setTimeout(mount, 0));
}
