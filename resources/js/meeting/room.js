/**
 * ห้องประชุมไทยพร้อม (2026-12-30) — ภาพ เสียง แชร์หน้าจอพร้อมเสียง สไลด์ PDF แชท ยกมือ และคำสั่งหัวห้อง
 *
 * ภาพและเสียงวิ่งผ่านรีเลย์ LiveKit ของเรา · สิทธิ์เปิดไมค์/กล้อง/แชร์ บังคับที่รีเลย์ ปุ่มในหน้านี้แค่แสดงตาม
 * ธีม สวิตช์ห้อง และสไลด์ มาจาก metadata ของห้อง (เซิร์ฟเวอร์เป็นคนตั้ง) ทุกคนจึงเห็นตรงกัน
 */
import Alpine from 'alpinejs';
import {
    AudioPresets, DisconnectReason, Room, RoomEvent, ScreenSharePresets, Track, VideoPresets,
} from 'livekit-client';
import { SlideDeck } from './slides.js';
import { presentation } from './presentation.js';
import { clipPlayer } from './clips.js';
import { activities } from './activities.js';
import { TileMotion, flash, reveal, settle } from './motion.js';
import { SoundMeter } from './sound.js';
import { MeetingRecorder, canRecord } from './recorder.js';
import { canPickFolder, dropFile, folderReady, forgetFolder, listFiles, loadFolder, lowSpace, pickFolder, readFile, saveFile, writeToFolder } from './vault.js';

const boot = window.__meeting;
const REACTIONS = ['👏', '👍', '❤️', '😂', '🎉', '🙏'];
// เลขแหล่งสัญญาณของ LiveKit (TrackSource)
const SRC = { camera: 1, mic: 2, share: 3 };

// ตัวห้องและแทร็กอยู่นอก Alpine — ถ้าห่อด้วย proxy แล้ว WebRTC จะพัง
let room = null;
let confirmedRoom = null;
let preview = null;
let wakeLock = null;
const deck = new SlideDeck();
const lastSpoke = new Map();
let slots = [];
const tileMotion = new TileMotion();
const meter = new SoundMeter();
let micTest = null;
// จอที่เลือกแล้วแต่ยังไม่ส่ง เพราะไม่มีเสียงคลิปติดมาด้วย
let pendingShare = null;
let publishingStream = null;
const shareTracks = (me) => [...me.trackPublications.values()]
    .filter(p => p.source === Track.Source.ScreenShare || p.source === Track.Source.ScreenShareAudio)
    .map(p => p.track).filter(Boolean);

// ลำดับการประกาศจอ ไม่ขึ้นกับลำดับผู้เข้าห้องหรือความเร็วในการรับแทร็ก
const shareOrder = new WeakMap();
let shareSequence = 0;
function noteShare(pub) {
    if (pub?.source === Track.Source.ScreenShare && !shareOrder.has(pub)) shareOrder.set(pub, ++shareSequence);
}

function chooseShare(participants) {
    let selected = null;
    for (const person of participants) {
        const me = person === participants[0];
        for (const pub of person.videoTrackPublications.values()) {
            if (pub.source !== Track.Source.ScreenShare || !pub.track || pub.isMuted || (!me && !pub.isSubscribed)) continue;
            // จอที่มีอยู่แล้วเมื่อเข้าห้องไม่มีเหตุการณ์ TrackPublished ให้ใช้เวลาของรีเลย์
            const order = shareOrder.get(pub) || 0;
            const time = Number(pub.trackInfo?.version?.unixMicro) || Number(pub.trackName?.match(/^mt-share-(\d+)/)?.[1] || 0) * 1000;
            if (selected && (order < selected.order || (order === selected.order && time < selected.time))) continue;
            selected = { person, me, pub, order, time };
        }
        if (selected?.me) break;
    }
    if (!selected) return null;
    const { person, me, pub } = selected;
    // ตอนเปลี่ยนไฟล์คนเดียวกันมีแทร็กเก่าและใหม่ซ้อนกัน จับคู่เสียงตามชื่อชุดที่ส่ง
    const paired = pub.trackName?.startsWith('mt-share-');
    const audio = [...person.audioTrackPublications.values()].find(a => a.source === Track.Source.ScreenShareAudio
        && a.track && !a.isMuted && (me || a.isSubscribed)
        && (paired ? a.trackName === pub.trackName : !a.trackName?.startsWith('mt-share-')));
    return { id: person.identity, name: person.name, me, videoSid: pub.trackSid, audioSid: audio?.trackSid, sound: !!audio };
}

const selectedAudio = (pub, sharer) => pub.source !== Track.Source.ScreenShareAudio || pub.trackSid === sharer?.audioSid;
let micTrack = null;
// ตัวเฝ้าภาพจอแชร์ และจอที่ขอภาพใหม่อัตโนมัติไปแล้ว (ครั้งเดียวต่อจอ กันวนไม่จบ)
let shareWatch = null;
const reloadedShares = new Set();
// รอบที่กำลังต่อสายใหม่ (กดออกหรือเข้าใหม่เอง = รอบเก่าเลิกทำงาน)
let dropTurn = 0;
let micSince = 0;
let micHeard = false;
// ตัวบันทึกของเครื่องนี้ (null = เครื่องนี้ไม่ได้บันทึก)
let recorder = null;
// โฟลเดอร์ที่เลือกไว้เก็บไฟล์บันทึก (null = โฟลเดอร์ดาวน์โหลด)
let folder = null;
// คิวเซฟไฟล์: เก็บทีละไฟล์ ไฟล์ที่จบตามมาติด ๆ รอคิว ไม่ถูกข้าม
let saves = Promise.resolve();
const WEAK = ['poor', 'lost'];
// ค่าที่คนนี้เลือกไว้ในเบราว์เซอร์เครื่องนี้
const pref = {
    get(key, fallback) { try { return localStorage.getItem(key) ?? fallback; } catch { return fallback; } },
    set(key, value) { try { localStorage.setItem(key, value); } catch { /* โหมดส่วนตัวเก็บไม่ได้ ไม่เป็นไร */ } },
};
// ใครเริ่มพูดเมื่อไร ใช้ตัดสินว่าสปอตไลต์ควรย้ายไปหาใคร
const speakingSince = new Map();
const stopStream = (stream) => stream?.getTracks().forEach((t) => t.stop());
// หาชิ้นส่วนจากกรอบหน้าเสมอ — $refs ของ Alpine ใช้ไม่ได้เมื่อปุ่มที่เริ่มเรียกถูกถอดออกจากหน้าไปแล้ว
let frame = null;
const part = (name) => frame?.querySelector(`[data-part="${name}"]`);
const isMod = (role) => role === 'host' || role === 'cohost';
// ชื่อบนรีเลย์ = p<เลขผู้เข้าประชุม>-<รหัสเครื่อง> → คนเดียวเข้าหลายเครื่องได้ แต่นับเป็นคนเดียวกัน
const personOf = (identity) => parseInt(String(identity).slice(1), 10) || 0;
const tileOf = (identity) => 'p' + personOf(identity);
/** รหัสของเครื่องนี้ (จำไว้ในเบราว์เซอร์ เข้าใหม่จึงแทนที่ตัวเองเดิม ไม่ค้างเป็นคนซ้ำ) */
const deviceId = (() => {
    const make = () => [...crypto.getRandomValues(new Uint8Array(6))].map((n) => n.toString(16).padStart(2, '0')).join('');
    try {
        const saved = localStorage.getItem('mt-device');
        if (/^[a-z0-9]{6,16}$/.test(saved || '')) return saved;
        const made = make();
        localStorage.setItem('mt-device', made);
        return made;
    } catch { return make(); }
})();

const parse = (raw) => { try { return JSON.parse(raw || '{}'); } catch { return {}; } };
const mobile = () => window.matchMedia('(max-width: 860px)').matches;

async function api(path, body, method = 'POST', signal) {
    const isForm = body instanceof FormData;
    const res = await fetch(boot.base + path, {
        method,
        signal,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': boot.csrf,
            'X-Requested-With': 'XMLHttpRequest',
            ...(isForm || method === 'GET' ? {} : { 'Content-Type': 'application/json' }),
        },
        body: method === 'GET' ? undefined : (isForm ? body : JSON.stringify(body || {})),
    });
    const json = await res.json().catch(() => ({}));
    if (!res.ok && !json.state) {
        const first = json.errors ? Object.values(json.errors)[0]?.[0] : null;
        const known = { 401: 'หมดเวลาเข้าสู่ระบบ โหลดหน้านี้ใหม่', 413: 'ไฟล์ใหญ่เกินไป', 419: 'หน้านี้เปิดค้างนานเกินไป โหลดหน้าใหม่', 429: 'กดถี่เกินไป รอสักครู่' };
        throw new Error(first || known[res.status] || (/[ก-๙]/.test(json.message || '') ? json.message : 'ทำรายการไม่สำเร็จ ลองใหม่อีกครั้ง'));
    }
    return json;
}

function mediaError(e, what) {
    const name = e?.name || '';
    if (name === 'NotAllowedError' || name === 'SecurityError') return `ยังไม่ได้อนุญาตให้ใช้${what} — กดรูปแม่กุญแจข้างที่อยู่เว็บ แล้วเลือกอนุญาต`;
    if (name === 'NotFoundError' || name === 'OverconstrainedError') return `ไม่พบ${what}ในเครื่องนี้`;
    if (name === 'NotReadableError') return `${what}ถูกโปรแกรมอื่นใช้อยู่ ปิดโปรแกรมนั้นก่อน`;
    return `เปิด${what}ไม่ได้ ลองใหม่อีกครั้ง`;
}

document.addEventListener('alpine:init', () => {
    Alpine.data('meetingRoom', () => ({
        ...presentation(),
        ...clipPlayer({ api, part }),
        ...activities({ api, part, chime: (kind) => meter.chime(kind) }),
        boot,
        reactions: REACTIONS,
        phase: boot.ended ? 'gone' : 'lobby',
        intro: false,
        introMuted: false,
        gone: { title: 'การประชุมนี้จบแล้ว', text: 'ขอลิงก์ห้องใหม่จากหัวห้องได้เลย', retry: false },
        state: boot.state,
        moderator: boot.moderator,
        role: boot.moderator ? 'host' : 'member',
        busy: false,
        lobbyError: '',
        wantMic: boot.moderator || !boot.state.mute_on_join,
        wantCam: false,
        devices: { audioinput: [], videoinput: [], audiooutput: [] },
        picked: { audioinput: '', videoinput: '', audiooutput: '' },

        people: [],
        extras: [],
        total: 0,
        speakers: [],
        sharer: null,
        pinned: null,
        small: mobile(),
        can: { mic: true, cam: true, share: false, chat: true },
        mic: false,
        cam: false,
        sharing: false,
        hand: false,
        link: 'ok',
        needTap: false,
        shareView: '', // ภาพจอแชร์ของคนอื่น: '' ขึ้นแล้ว · wait กำลังรอ · stuck ไม่ขึ้น
        reloading: false,

        panel: '',
        modal: '',
        messages: [],
        unread: 0,
        draft: '',
        waiting: [],
        toastText: '',
        flying: [],
        page: 1,
        pages: 0,
        deckState: '',
        uploading: false,
        micSilent: false,
        testing: false,
        clipVolume: 1,
        lead: null,
        // ไอดีเดียวกันหลายเครื่อง: เครื่องที่ตามมาเข้าแบบเงียบ กันเสียงหอนใส่กัน
        others: 0,
        quiet: false,
        hearOwn: false,
        // สปอตไลต์: ห้องตั้งโดยหัวห้อง (state.spotlight) · mySpot = ที่คนนี้เลือกเองเฉพาะจอตัวเอง (null = ตามห้อง)
        mySpot: null,
        spot: null,
        // บันทึกการประชุม: rec = ใครกำลังบันทึกอยู่ (ทุกคนเห็น) · files = ไฟล์ที่พักอยู่ในเครื่องนี้
        rec: null,
        recBusy: false,
        recTime: '',
        sharp: false,
        files: [],
        fresh: null,
        folderName: '',
        saving: 0,
        clock: '',
        menuFor: null,
        // เหลืออีกกี่วินาทีถึงเวลานัด (0 = เข้าได้แล้ว)
        opensIn: boot.opensIn || 0,
        // เสียงเตือนหัวห้องเมื่อมีคนยกมือหรือรอเข้าห้อง
        alerts: pref.get('mt-alerts', '1') === '1',
        // ประหยัดเน็ต: ไม่รับภาพกล้องของคนอื่น จอที่แชร์และสไลด์ยังเห็นตามปกติ
        lite: pref.get('mt-lite', '0') === '1',
        backCam: false,
        flipping: false,

        init() {
            frame = this.$el;
            // $watch ถูกเรียกทุกครั้งที่ห้องอัปเดต (เช่นมีคนพูด) แม้ค่าเดิม → ต้องเทียบก่อนเล่นแสง ไม่งั้นจอกระพริบ
            this.$watch('focus', (now, was) => { if (now === 'pin' && was !== 'pin') this.$nextTick(() => reveal(part('focus'))); });
            this.$watch('focus', (now, was) => { if (now !== was && this.state.clip) this.$nextTick(() => this.syncClip()); });
            this.$watch('spot', (now, was) => { if (now !== was && this.focus === 'spot') this.$nextTick(() => settle(part('big'))); });
            this.loadFiles();
            // เพิ่งโหลดหน้าใหม่กลางบันทึก ไฟล์อาจยังถูกแท็บเดิมจองอยู่ชั่วครู่ ดูซ้ำอีกครั้ง
            setTimeout(() => this.loadFiles(), 9000);
            if (this.canPickFolder) loadFolder(boot.me.id).then((dir) => { folder = dir || null; this.folderName = dir?.name || ''; });
            // ปิดแท็บระหว่างบันทึก = ถามก่อน (ถ้าปิดจริง ส่วนที่บันทึกแล้วยังกู้ได้จากหน้านี้)
            window.addEventListener('beforeunload', (e) => { if (recorder || this.saving) { e.preventDefault(); e.returnValue = ''; } });
            // ออกจากห้องเมื่อหน้าปิดจริงเท่านั้น — กดยกเลิกในหน้าต่างถามด้านบน ต้องยังอยู่ในห้องและบันทึกต่อ
            window.addEventListener('pagehide', () => { this.cancelShare(true); room?.disconnect(); });
            this.$watch('theme', (now, was) => { if (now !== was && !this.calm) this.$nextTick(() => flash(part('wave'), part('scene'))); });
            this.$watch('modal', (now) => { if (now !== 'nosound') { stopStream(pendingShare); pendingShare = null; } });
            this.$watch('phase', (now) => { if (now === 'room') this.$nextTick(() => flash(part('wave'), part('scene'))); else tileMotion.detach(); });
            window.matchMedia('(max-width: 860px)').addEventListener('change', (e) => { this.small = e.matches; this.refresh(); });
            document.addEventListener('visibilitychange', () => { if (!document.hidden && this.phase === 'room') this.keepAwake(); });
            navigator.mediaDevices?.addEventListener?.('devicechange', () => this.listDevices());
            // เบราว์เซอร์กันเสียงไว้จนกว่าจะแตะจอ → แตะตรงไหนก็เปิดเสียงให้
            // iPad นับว่าผู้ใช้แตะตอนยกนิ้วเท่านั้น แตะลงแล้วสั่งเล่นทันทีจะถูกปฏิเสธ
            ['pointerup', 'touchend'].forEach((ev) => document.addEventListener(ev, () => { if (this.needTap) this.tapAudio(); }));
            this.startIntro();
            if (this.opensIn) this.countDown();
        },

        // ── ยังไม่ถึงเวลานัด: นับถอยหลังแล้วเปิดปุ่มให้เอง ──
        countDown() {
            // นับจากนาฬิกาที่เดินตลอด แท็บที่ถูกพักไว้กลับมาแล้วจึงยังตรง
            const at = performance.now() + this.opensIn * 1000;
            const timer = setInterval(() => {
                this.opensIn = Math.max(0, Math.ceil((at - performance.now()) / 1000));
                if (!this.opensIn) { clearInterval(timer); this.lobbyError = ''; }
            }, 1000);
        },
        get opensText() {
            const s = this.opensIn;
            const d = Math.floor(s / 86400), h = Math.floor(s / 3600) % 24, m = Math.floor(s / 60) % 60;
            if (d) return `เข้าได้ในอีก ${d} วัน` + (h ? ` ${h} ชม.` : '');
            return 'เข้าได้ในอีก ' + (h ? `${h} ชม. ${m} นาที` : `${m}:${String(s % 60).padStart(2, '0')} นาที`);
        },

        // ── คลิปโลโก้หน้าห้อง: เล่นครั้งเดียวต่อหนึ่งแท็บ ข้ามได้ และไม่ถ่วงคนที่เน็ตช้า ──
        startIntro() {
            const clip = part('intro')?.querySelector('video');
            if (!clip) return;
            this.intro = true;
            const end = () => this.endIntro();
            clip.addEventListener('ended', end, { once: true });
            clip.addEventListener('error', end, { once: true });
            const start = () => {
                // โหลดไม่ทันใน 4 วินาที = ไม่ให้รอ เข้าหน้าเตรียมตัวเลย
                this._intro = setTimeout(() => { if (clip.currentTime < .1) end(); }, 4000);
                clip.muted = false;
                clip.play().catch(() => {
                    if (!this.intro) return;
                    // เบราว์เซอร์ยังไม่ให้ออกเสียงเอง → เล่นแบบเงียบ แล้วมีปุ่มเปิดเสียง
                    clip.muted = this.introMuted = true;
                    clip.play().catch(end);
                });
            };
            if (document.hidden) document.addEventListener('visibilitychange', start, { once: true });
            else start();
        },
        introSound() {
            const clip = part('intro')?.querySelector('video');
            if (clip) clip.muted = this.introMuted = false;
        },
        endIntro() {
            if (!this.intro) return;
            this.intro = false;
            clearTimeout(this._intro);
            try { sessionStorage.setItem('mt-intro' + boot.base, '1'); } catch { /* โหมดส่วนตัวเก็บไม่ได้ ไม่เป็นไร */ }
            setTimeout(() => part('intro')?.remove(), 700);
        },

        get theme() { return this.state.theme || 'royal'; },
        get focus() {
            if (this.sharer) return 'share';
            if (this.state.slides?.showing) return 'slides';
            if (this.state.clip) return 'clip';
            if (this.pinnedCard) return 'pin';
            return this.spotOn && this.spotCard && this.people.length > 1 ? 'spot' : '';
        },
        get spotOn() { return this.mySpot ?? !!this.state.spotlight; },
        get spotCard() { return this.spot ? this.cards.find((p) => p.id === this.spot) : null; },
        /** คนที่อยู่จอใหญ่ (ขยายเอง หรือสปอตไลต์) */
        get big() { return this.focus === 'pin' ? this.pinnedCard : this.focus === 'spot' ? this.spotCard : null; },
        get cards() { return [...this.people, ...this.extras]; },
        get pinnedCard() { return this.pinned ? this.cards.find((p) => p.id === this.pinned) : null; },
        /** กำลังดูจอแชร์ สไลด์ หรือคลิป = หยุดแสงและการเคลื่อนไหวทั้งหมด ไม่ให้รบกวนภาพ */
        get calm() { return ['share', 'slides', 'clip'].includes(this.focus); },
        get tiles() {
            const byId = new Map(this.cards.map((p) => [p.id, p]));
            let list = slots.map((id) => byId.get(id)).filter(Boolean);
            if (this.big) list = list.filter((p) => p.id !== this.big.id);
            if (this.theme === 'market' && this.focus && !this.small) {
                const main = list.find((p) => p.id === this.lead) || list.find((p) => p.role === 'host') || list[0];
                if (main) list = [main, ...list.filter((p) => p !== main)];
            }
            return list;
        },
        get hidden() { return Math.max(0, this.cards.length - this.tiles.length - (this.big ? 1 : 0)); },
        get cols() {
            const n = this.tiles.length + (this.hidden ? 1 : 0);
            if (this.small) return this.focus ? 3 : (n <= 2 ? 1 : 2);
            return n <= 1 ? 1 : n <= 4 ? 2 : n <= 9 ? 3 : n <= 16 ? 4 : 5;
        },
        /** ขนาดช่องคน: จำนวนแถว สัดส่วน และเว้นที่ให้เห็นฉากเมื่อคนยังน้อย */
        get gridStyle() {
            const n = this.tiles.length + (this.hidden ? 1 : 0);
            return {
                '--cols': this.cols,
                '--rows': Math.max(1, Math.ceil(n / this.cols)),
                '--ratio': this.small ? (this.cols === 1 ? 1.2 : .82) : 1.7778,
                '--fit': n <= 2 ? .82 : n <= 4 ? .94 : 1,
            };
        },
        /** วาดสไลด์ใหม่ทุกครั้งที่จอใหญ่โผล่หรือเปลี่ยนขนาด (เปิดสไลด์ซ้ำ เปลี่ยนธีม เปิดแผงข้าง หมุนมือถือ) */
        watchFocus(el) { new ResizeObserver(() => this.drawSlide()).observe(el); },
        watchGrid(el) { tileMotion.attach(el, frame); },
        get hands() { return this.people.filter((p) => p.hand).sort((a, b) => a.hand - b.hand); },
        get canShareScreen() { return !!navigator.mediaDevices?.getDisplayMedia; },

        /** รูปโปรไฟล์เปิดไม่ได้ (เช่นลิงก์รูป LINE หมดอายุ) = วงกลมตัวอักษรแรกของชื่อแทน */
        initial(name) { return [...(name || 'ส').replace(/^[เแโใไ]/, '')][0] || 'ส'; },
        letter(name) {
            const first = this.initial(name).replace(/[<>&"']/g, '•');
            return 'data:image/svg+xml,' + encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96"><rect width="96" height="96" fill="#7a4fb5"/><text x="48" y="62" font-size="44" font-family="sans-serif" fill="#fff" text-anchor="middle">${first}</text></svg>`);
        },

        toast(text, ms = 4200) {
            this.toastText = text;
            clearTimeout(this._toast);
            this._toast = setTimeout(() => { this.toastText = ''; }, ms);
        },

        // ── ก่อนเข้าห้อง ──────────────────────────────
        async listDevices() {
            const all = await navigator.mediaDevices?.enumerateDevices?.().catch(() => []) || [];
            for (const kind of Object.keys(this.devices)) this.devices[kind] = all.filter((d) => d.kind === kind && d.deviceId).map((d, i) => ({ id: d.deviceId, label: d.label || `อุปกรณ์ ${i + 1}` }));
        },
        async togglePreview() {
            this.lobbyError = '';
            if (this.wantCam) { this.stopPreview(); this.wantCam = false; return; }
            try {
                preview = await navigator.mediaDevices.getUserMedia({ video: { width: 640, height: 480, facingMode: 'user' } });
                this.wantCam = true;
                this.$nextTick(() => { part('preview').srcObject = preview; });
                this.listDevices();
            } catch (e) { this.lobbyError = mediaError(e, 'กล้อง'); }
        },
        stopPreview() { stopStream(preview); preview = null; this.stopMicTest(); },
        async testMic() {
            if (this.testing) return this.stopMicTest();
            this.lobbyError = '';
            try {
                micTest = await navigator.mediaDevices.getUserMedia({ audio: { deviceId: this.picked.audioinput || undefined } });
                this.testing = true;
                this.listDevices();
                this.startMeter();
            } catch (e) { this.lobbyError = mediaError(e, 'ไมค์'); }
        },
        stopMicTest() {
            if (micTest) clearInterval(this._meter);
            stopStream(micTest);
            micTest = null;
            this.testing = false;
        },

        async ask() {
            if (this.busy || this.opensIn) return;
            this._drop = null;
            this.busy = true;
            this.lobbyError = '';
            try { await this.handleJoin(await api('/join', { device: deviceId })); } catch (e) { this.lobbyError = e.message; this.phase = 'lobby'; }
            this.busy = false;
        },
        async handleJoin(res) {
            if (res.state === 'admitted') return this.enter(res);
            if (res.state === 'waiting') {
                this.phase = 'waiting';
                clearTimeout(this._wait);
                this._wait = setTimeout(async () => {
                    if (this.phase !== 'waiting') return;
                    try { await this.handleJoin(await api('/join', { poll: true, device: deviceId })); } catch { this.handleJoin({ state: 'waiting' }); }
                }, 3500);
                return;
            }
            if (res.state === 'error') { this.lobbyError = res.message; this.phase = 'lobby'; return; }
            this.leaveTo(res.state === 'ended'
                ? { title: 'การประชุมนี้จบแล้ว', text: 'ขอลิงก์ห้องใหม่จากหัวห้องได้เลย', retry: false }
                : { title: 'หัวห้องยังไม่ให้เข้าห้องนี้', text: 'ติดต่อหัวห้อง แล้วกดขอเข้าอีกครั้ง', retry: true });
        },
        cancelWait() { clearTimeout(this._wait); this.phase = 'lobby'; },

        // ── เข้าห้อง ──────────────────────────────
        async enter(res) {
            this.setClipClock(res.now);
            this.myVote = res.vote || null;
            this.role = res.role;
            this.moderator = isMod(res.role);
            this.applyState(res.room);
            this.stopPreview();
            const next = new Room({
                adaptiveStream: true,
                dynacast: true,
                disconnectOnPageLeave: false,
                audioCaptureDefaults: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, deviceId: this.picked.audioinput || undefined },
                videoCaptureDefaults: { resolution: VideoPresets.h360.resolution, deviceId: this.picked.videoinput || undefined, facingMode: 'user' },
                publishDefaults: {
                    simulcast: true, videoCodec: 'vp8', dtx: true, red: true, audioPreset: AudioPresets.music,
                    videoEncoding: VideoPresets.h360.encoding, videoSimulcastLayers: [VideoPresets.h180],
                    screenShareEncoding: ScreenSharePresets.h1080fps15.encoding,
                },
            });
            this.wire(next);
            room = next;
            try {
                await next.connect(res.url, res.token);
            } catch (e) {
                room = null;
                this.phase = 'lobby';
                this.lobbyError = 'ต่อเข้าห้องไม่ได้ เช็กอินเทอร์เน็ตแล้วลองใหม่';
                return;
            }
            // สายหลุดแล้วต่อกลับเอง = ใช้ค่าเดิม · เข้าใหม่ตอนไอดีนี้อยู่ในห้องแล้วจากอีกเครื่อง = เข้าแบบเงียบ
            const mine = personOf(next.localParticipant.identity);
            const second = !this._retries && [...next.remoteParticipants.values()].some((p) => personOf(p.identity) === mine);
            if (!this._retries) this.quiet = second;
            this.phase = 'room';
            this._retries = 0;
            this._hands = null;
            this.backCam = false;
            this.applyLite();
            this.confirmConnection(next);
            this.applyState(parse(next.metadata));
            this.readPermissions();
            this.refresh();
            next.startAudio().catch(() => this.checkTap());
            this.keepAwake();
            this.listDevices();
            this.startMeter();
            // สายหลุดระหว่างบันทึกแล้วต่อใหม่: ป้ายหายไปพร้อมสายเก่า ติดใหม่ให้ทุกคนเห็นก่อน แล้วค่อยบันทึกต่อ
            if (recorder) this.rejoinRec();
            if (second) this.toast('ไอดีนี้อยู่ในห้องแล้วจากอีกเครื่อง เครื่องนี้จึงปิดไมค์และเสียงไว้ก่อน กันเสียงหอน', 9000);
            else if (this.wantMic && this.can.mic) await this.setMic(true);
            if (this.wantCam && this.can.cam) await this.setCam(true);
            if (this.moderator) this.pollWaiting();
            this.tick();
        },

        async confirmConnection(here, delay = 1000) {
            if (!here || room !== here || confirmedRoom === here) return;
            // รีเลย์อาจยังไม่รายงาน ACTIVE หรือ API อาจขาดช่วง ลองต่อจนกว่าจะยืนยันหรือออกจากห้อง
            const signal = AbortSignal.timeout?.(delay ? 12000 : 2500);
            const result = await api('/connected', { device: deviceId }, 'POST', signal).catch(() => null);
            if (room !== here) return;
            if (result?.confirmed) confirmedRoom = here;
            if (delay && confirmedRoom !== here) {
                this._confirm = setTimeout(() => this.confirmConnection(here, Math.min(30000, delay * 2)), delay);
            }
        },

        wire(r) {
            const again = () => this.refresh();
            [RoomEvent.ParticipantConnected, RoomEvent.ParticipantDisconnected, RoomEvent.TrackPublished, RoomEvent.TrackUnpublished,
                RoomEvent.TrackMuted, RoomEvent.TrackUnmuted, RoomEvent.LocalTrackPublished, RoomEvent.LocalTrackUnpublished,
                RoomEvent.ParticipantAttributesChanged, RoomEvent.ParticipantMetadataChanged, RoomEvent.ParticipantNameChanged,
                RoomEvent.TrackStreamStateChanged].forEach((ev) => r.on(ev, again));
            r.on(RoomEvent.TrackPublished, noteShare);
            r.on(RoomEvent.TrackPublished, () => this.applyLite());
            r.on(RoomEvent.ConnectionQualityChanged, (quality, p) => {
                again();
                if (p === r.localParticipant) this.watchQuality(quality);
            });
            r.on(RoomEvent.LocalTrackPublished, noteShare);
            r.on(RoomEvent.TrackSubscribed, (track) => {
                if (track.kind === Track.Kind.Audio) {
                    const el = track.attach();
                    el.muted = this.quiet || track.source === Track.Source.ScreenShareAudio;
                    part('audio').appendChild(el);
                }
                this.applySound();
                this.refresh();
            });
            r.on(RoomEvent.TrackUnsubscribed, (track) => { track.detach().forEach((el) => { if (el.tagName === 'AUDIO') el.remove(); }); this.refresh(); });
            r.on(RoomEvent.ParticipantAttributesChanged, (changed, p) => { if (p === r.localParticipant && 'rec' in changed) this.obeyRec(changed.rec); });
            r.on(RoomEvent.ActiveSpeakersChanged, (list) => {
                const now = Date.now();
                const ids = new Set(list.map((p) => tileOf(p.identity)));
                ids.forEach((id) => { if (!speakingSince.has(id)) speakingSince.set(id, now); });
                speakingSince.forEach((_t, id) => { if (!ids.has(id)) { speakingSince.delete(id); lastSpoke.set(id, now); } });
                list.forEach((p) => lastSpoke.set(tileOf(p.identity), now));
                this.speakers = list.map((p) => p.identity);
                this.duckClip(list.some((p) => p.isMicrophoneEnabled && isMod(parse(p.metadata).role)));
                this.refresh();
            });
            r.on(RoomEvent.RoomMetadataChanged, (raw) => this.applyState(parse(raw)));
            r.on(RoomEvent.DataReceived, (bytes, from) => this.onData(bytes, from));
            r.on(RoomEvent.TrackMuted, (pub, p) => {
                if (p === r.localParticipant && pub.source === Track.Source.Microphone && !this._mine) this.toast('หัวห้องปิดไมค์ของคุณแล้ว');
            });
            r.on(RoomEvent.ParticipantMetadataChanged, (_old, p) => { if (p === r.localParticipant) this.readRole(); });
            r.on(RoomEvent.ParticipantPermissionsChanged, (_old, p) => { if (p === r.localParticipant) this.readPermissions(true); });
            r.on(RoomEvent.LocalTrackUnpublished, (pub) => { if (pub.source === Track.Source.ScreenShare) this.sharing = false; });
            r.on(RoomEvent.Reconnecting, () => { this.link = 'wait'; });
            r.on(RoomEvent.SignalReconnecting, () => { this.link = 'wait'; });
            r.on(RoomEvent.Reconnected, () => { this.link = 'ok'; this.refresh(); });
            // iPad โหมดประหยัดพลังงานไม่ยอมเล่นภาพเองจนกว่าจะแตะจอ ต้องขอแตะทั้งตอนเสียงและภาพถูกกัน
            [RoomEvent.AudioPlaybackStatusChanged, RoomEvent.VideoPlaybackStatusChanged].forEach((ev) => r.on(ev, () => this.checkTap()));
            r.on(RoomEvent.MediaDevicesError, (e) => this.toast(mediaError(e, 'กล้องหรือไมค์')));
            r.on(RoomEvent.Disconnected, (reason) => { if (room === r) this.onDrop(reason); });
        },

        async onDrop(reason) {
            room = null;
            confirmedRoom = null;
            clearTimeout(this._confirm);
            this.cancelShare();
            this.sharing = false;
            this.sharer = null;
            this.holdRec();
            const R = DisconnectReason;
            const ends = {
                [R.CLIENT_INITIATED]: { title: 'คุณออกจากห้องแล้ว', text: 'กลับเข้าห้องได้ตลอดที่ยังประชุมอยู่', retry: true },
                [R.DUPLICATE_IDENTITY]: { title: 'ห้องนี้เปิดอยู่ในอีกแท็บแล้ว', text: 'เครื่องเดียวกันเปิดห้องได้ทีละแท็บ', retry: true },
                [R.PARTICIPANT_REMOVED]: { title: 'หัวห้องเชิญคุณออกจากห้อง', text: 'ขอเข้าใหม่ได้ แต่ต้องรอหัวห้องอนุมัติ', retry: true },
                [R.ROOM_DELETED]: { title: 'การประชุมจบแล้ว', text: 'ขอบคุณที่เข้าร่วมประชุม', retry: false },
            };
            if (reason === R.PARTICIPANT_REMOVED) {
                // ถูกเอาออกได้สองเหตุ: หัวห้องเชิญออก หรือห้องนี้ให้เข้าทีละเครื่องแล้วไอดีนี้ไปเปิดอีกเครื่อง
                const still = await api('/join', { check: true }).then((r) => r.state === 'admitted').catch(() => false);
                if (still) return this.leaveTo({ title: 'ไอดีนี้ใช้ห้องอยู่ที่อีกเครื่องแล้ว', text: 'หัวห้องตั้งให้หนึ่งไอดีเข้าได้ทีละเครื่อง', retry: true });
            }
            if (ends[reason]) return this.leaveTo(ends[reason]);
            // สายหลุดเอง → ต่อใหม่ให้อัตโนมัติ 6 ครั้ง ห่างขึ้นเรื่อย ๆ (รวมราว 30 วินาที พอให้รีเลย์เริ่มใหม่ทัน)
            this.link = 'wait';
            // ใช้เลข ไม่ใช้ object: Alpine ห่อ object ด้วย proxy แล้วเทียบกันไม่เท่า
            const turn = this._drop = ++dropTurn;
            this._retries = (this._retries || 0) + 1;
            if (this._retries > 6) return this.leaveTo({ title: 'สายหลุดจากห้องประชุม', text: 'เช็กอินเทอร์เน็ต แล้วกดกลับเข้าห้อง', retry: true });
            this.wantMic = this.mic;
            this.wantCam = this.cam;
            await new Promise((ok) => setTimeout(ok, Math.min(8000, 1500 * this._retries)));
            // กดออกระหว่างรอต่อใหม่ = ไม่พากลับเข้าห้อง
            if (this._drop !== turn) return;
            try {
                const res = await api('/join', { device: deviceId });
                if (this._drop !== turn) return;
                await this.handleJoin(res);
                // ต่อไม่ติดแล้วกลับไปหน้าเตรียมตัว → อยู่หน้าห้องต่อ ลองรอบถัดไป
                if (this.phase === 'lobby') { this.phase = 'room'; this.onDrop(-1); } else if (this.phase === 'room') this.link = 'ok';
            } catch { if (this._drop === turn) this.onDrop(-1); }
        },
        leaveTo(gone) {
            this.cancelShare(true);
            this._drop = null;
            clearInterval(this._clock);
            this._began = null;
            this._hands = null;
            this.finishRec();
            this.toastText = '';
            clearTimeout(this._poll);
            clearInterval(this._meter);
            this.stopPreview();
            meter.close();
            micTrack = null;
            this.micSilent = false;
            wakeLock?.release?.().catch(() => {});
            wakeLock = null;
            part('audio').replaceChildren();
            this.gone = gone;
            this.phase = 'gone';
            this.closeClip();
            this.closeActivities();
            this.link = 'ok';
            this.modal = '';
            this.panel = '';
            this.people = [];
            this.extras = [];
            this.others = 0;
            this.quiet = false;
            this._told = false;
            this.sharer = null;
            this.rec = null;
            this.spot = null;
            this.mySpot = null;
            speakingSince.clear();
            slots = [];
        },
        back() { this.wantMic = this.moderator || (!this.state.mute_on_join && this.state.allow_unmute); this._retries = 0; this.phase = 'lobby'; this.lobbyError = ''; },
        async leave() {
            this.modal = '';
            const here = room;
            // สายหลุดและกำลังต่อใหม่อยู่: ไม่มีสายให้ตัด ออกได้ทันที
            if (!here) return this.leaveTo({ title: 'คุณออกจากห้องแล้ว', text: 'กลับเข้าห้องได้ตลอดที่ยังประชุมอยู่', retry: true });
            await Promise.all([this.finishRec(), this.confirmConnection(here, 0)]);
            if (room === here) await here?.disconnect();
        },
        async endForAll() {
            this.modal = '';
            await this.finishRec();
            try { await api('/end', {}); } catch (e) { this.toast(e.message); }
        },
        async keepAwake() { try { wakeLock = await navigator.wakeLock?.request('screen'); } catch { /* เครื่องไม่รองรับ */ } },
        tick() {
            // สายหลุดแล้วต่อใหม่ เวลาต้องเดินต่อ ไม่เริ่มนับศูนย์
            const started = this._began ??= Date.now();
            clearInterval(this._clock);
            this._clock = setInterval(() => {
                this.clock = this.span(Date.now() - started);
                if (recorder) this.recTime = this.span(recorder.ms);
            }, 1000);
        },

        // ── สถานะห้อง ──────────────────────────────
        applyState(next) {
            if (!next || !next.theme) return;
            const before = this.state.slides?.url;
            const lit = !!next.spotlight;
            if (lit !== this._lit) {
                if (this._lit !== undefined && this.phase === 'room') this.toast(lit ? 'เปิดสปอตไลต์แล้ว จอใหญ่ตามคนที่กำลังพูด' : 'ปิดสปอตไลต์แล้ว เห็นทุกคนเท่ากัน');
                this._lit = lit;
                this.mySpot = null;
            }
            if (this._paging && next.slides) next.slides.page = this.page;
            this.state = next;
            tileMotion.calm = this.calm || this.spotOn;
            document.title = next.title + ' · ห้องประชุมไทยพร้อม';
            if (next.slides) {
                this.page = next.slides.page;
                if (next.slides.url !== before || !deck.ready) this.openDeck(); else this.drawSlide();
            } else { deck.close(); this.pages = 0; }
            this.$nextTick(() => { this.syncClip(); this.syncActivities(); });
            this.refresh();
        },
        readRole() {
            const role = parse(room?.localParticipant.metadata).role;
            if (!role || role === this.role) return;
            this.role = role;
            const was = this.moderator;
            this.moderator = isMod(role);
            if (this.moderator && !was) { this.toast('หัวห้องตั้งคุณเป็นผู้ช่วยหัวห้อง'); this.pollWaiting(); }
            if (!this.moderator) { clearTimeout(this._poll); this.waiting = []; }
        },
        readPermissions(tell = false) {
            const p = room?.localParticipant.permissions;
            if (!p) return;
            const has = (n) => p.canPublish && (!p.canPublishSources?.length || p.canPublishSources.includes(n));
            const next = { mic: has(SRC.mic), cam: has(SRC.camera), share: has(SRC.share), chat: p.canPublishData };
            if (tell && next.mic !== this.can.mic) this.toast(next.mic ? 'คุณเปิดไมค์พูดได้แล้ว กดปุ่มไมค์ได้เลย' : 'หัวห้องปิดสิทธิ์เปิดไมค์ กดยกมือเพื่อขอพูด');
            else if (tell && next.share && !this.can.share) this.toast('หัวห้องให้คุณแชร์หน้าจอได้แล้ว');
            if (!next.share && this.can.share) {
                this.stopShare();
                if (['share', 'nosound'].includes(this.modal)) this.modal = '';
            }
            this.can = next;
            this.refresh();
        },

        refresh() {
            if (this._raf || !room) return;
            // แท็บถูกบังอยู่จะไม่ได้ requestAnimationFrame จึงมีตัวจับเวลาสำรอง (ไฟล์บันทึกต้องเดินต่อ)
            const go = () => { cancelAnimationFrame(this._raf); clearTimeout(this._late); this._raf = null; this.rebuild(); };
            this._raf = requestAnimationFrame(go);
            this._late = setTimeout(go, 250);
        },
        rebuild() {
            if (!room) return;
            const all = [room.localParticipant, ...room.remoteParticipants.values()];
            const speaking = new Set(this.speakers);
            const sharer = chooseShare(all);
            const devices = all.map((p) => {
                const meta = parse(p.metadata);
                const camPub = p.getTrackPublication(Track.Source.Camera);
                const sharePub = p.getTrackPublication(Track.Source.ScreenShare);
                const me = p === room.localParticipant;
                return {
                    id: tileOf(p.identity), src: p.identity, pid: personOf(p.identity), name: p.name || 'สมาชิก', avatar: meta.avatar || '', role: meta.role || 'member', me,
                    mic: p.isMicrophoneEnabled, cam: !!camPub?.track && !camPub.isMuted, speaking: speaking.has(p.identity) && p.isMicrophoneEnabled,
                    hand: Number(p.attributes?.hand || 0), share: !!sharePub, camSid: camPub?.trackSid || '', devices: 1,
                    weak: WEAK.includes(p.connectionQuality),
                };
            });
            // รวมทุกเครื่องของไอดีเดียวกันเป็นคนเดียว · กล้องตัวที่สองเป็นต้นไปได้ช่องของตัวเอง (เช่น มือถือส่องของให้ดู)
            const people = new Map();
            const extras = [];
            devices.forEach((d) => {
                const p = people.get(d.pid);
                if (!p) { people.set(d.pid, { ...d }); return; }
                p.devices += 1;
                if (d.cam && p.cam) extras.push({ ...d, id: d.src, name: d.name + ' (อีกกล้อง)', hand: 0, extra: true });
                else if (d.cam) Object.assign(p, { cam: true, src: d.src, camSid: d.camSid });
                for (const key of ['mic', 'speaking', 'share']) p[key] = p[key] || d[key];
                p.hand = Math.max(p.hand, d.hand);
            });
            this.people = [...people.values()];
            this.noticeHands();
            this.extras = extras;
            this.sharer = sharer;
            this.readRec(all);
            this.moveSpot();
            tileMotion.calm = this.calm || this.spotOn;
            if (this.speakers.length) this.lead = tileOf(this.speakers[0]);
            const mine = devices[0];
            this.mic = mine.mic;
            this.cam = mine.cam;
            this.hand = this.people[0].hand > 0;
            this.sharing = mine.share;
            this.others = this.people[0].devices - 1;
            if (this.quiet && !this.others) { this.quiet = false; this.toast('เหลือเครื่องนี้เครื่องเดียวแล้ว เปิดเสียงให้แล้ว'); }
            if (!this._told && !this.quiet && !this.hearOwn && devices.some((d) => d.pid === mine.pid && !d.me && d.mic)) {
                this._told = true;
                this.toast('อีกเครื่องของคุณเปิดไมค์อยู่ ถ้าอยู่คนละที่ กดตั้งค่าเพื่อเปิดฟังเสียงเครื่องนั้น', 7000);
            }
            this.applySound();

            // เลือกคนที่ขึ้นจอ: คงที่เท่าที่ทำได้ คนกำลังพูดแทรกเข้ามาแทนคนที่เงียบนานสุด
            const max = this.small ? (this.focus ? 5 : 6) : (this.focus ? 8 : 12);
            const rank = (p) => (p.role === 'host' ? 8 : 0) + (p.me ? 4 : 0) + (p.cam ? 2 : 0) + (p.hand ? 1 : 0);
            const cards = this.cards;
            const ids = new Set(cards.map((p) => p.id));
            const cap = cards.length > max ? max - 1 : max;
            slots = slots.filter((id) => ids.has(id)).slice(0, cap);
            const rest = cards.filter((p) => !slots.includes(p.id)).sort((a, b) => rank(b) - rank(a));
            while (slots.length < cap && rest.length) slots.push(rest.shift().id);
            rest.filter((p) => p.speaking).forEach((p) => {
                const out = cards.filter((q) => slots.includes(q.id) && !q.me && q.role !== 'host' && !q.speaking)
                    .sort((a, b) => (lastSpoke.get(a.id) || 0) - (lastSpoke.get(b.id) || 0))[0];
                if (out) slots[slots.indexOf(out.id)] = p.id;
            });
            // สปอตไลต์: คนที่ถูกส่องอยู่ลำดับแรกเสมอ สลับที่กับคนก่อนหน้า ช่องอื่นจึงไม่ขยับตาม
            const at = this.spotOn ? slots.indexOf(this.spot) : -1;
            if (at > 0) [slots[0], slots[at]] = [slots[at], slots[0]];

            this.$nextTick(() => {
                // ปล่อยวิดีโอของช่องที่หายไปแล้ว ไม่ให้รีเลย์ส่งภาพทิ้งเปล่า
                all.forEach((p) => p.videoTrackPublications.forEach((pub) => pub.track?.attachedElements.slice().forEach((el) => { if (!el.isConnected) pub.track.detach(el); })));
            });
        },
        /** หัวห้องรู้ทันทีเมื่อมีคนยกมือ (คนที่ยกอยู่ก่อนเราเข้าห้องไม่เตือนซ้ำ) */
        noticeHands() {
            const now = new Map(this.people.filter((p) => p.hand && !p.me).map((p) => [p.id, p]));
            const before = this._hands;
            this._hands = new Set(now.keys());
            if (!before || !this.moderator) return;
            const fresh = [...now.values()].filter((p) => !before.has(p.id));
            if (!fresh.length) return;
            this.toast(fresh.length > 1 ? `มีคนยกมือขอพูด ${fresh.length} คน` : `${fresh[0].name} ยกมือขอพูด`);
            this.ring('hand');
        },
        ring(kind) { if (this.alerts && !this.quiet) meter.chime(kind); },
        toggleAlerts() { this.alerts = !this.alerts; pref.set('mt-alerts', this.alerts ? '1' : '0'); this.ring('hand'); },

        // ── เน็ตช้า ──
        toggleLite() { this.lite = !this.lite; pref.set('mt-lite', this.lite ? '1' : '0'); this.applyLite(); this.refresh(); },
        applyLite() {
            room?.remoteParticipants.forEach((p) => p.trackPublications.forEach((pub) => {
                if (pub.source === Track.Source.Camera && pub.isDesired === this.lite) pub.setSubscribed(!this.lite);
            }));
        },
        /** เน็ตเครื่องนี้แย่ต่อเนื่อง 8 วินาที = แนะนำให้ประหยัดเน็ต ครั้งเดียวต่อการเข้าห้อง */
        watchQuality(quality) {
            clearTimeout(this._weak);
            if (!WEAK.includes(quality) || this.lite || this._advised) return;
            this._weak = setTimeout(() => {
                if (!room || this.lite) return;
                this._advised = true;
                this.toast('เน็ตของคุณไม่ค่อยดี กดตั้งค่าแล้วเปิด ประหยัดเน็ต เสียงจะสะดุดน้อยลง', 9000);
            }, 8000);
        },
        /** ย้ายสปอตไลต์ไปหาคนที่กำลังพูด — คนเดิมต้องเงียบสักครู่ก่อน จอใหญ่จึงไม่กระโดดไปมาเมื่อพูดแทรกหรือไอ */
        moveSpot() {
            clearTimeout(this._spot);
            const here = (id) => id && this.people.some((p) => p.id === id);
            const now = Date.now();
            const talking = this.speakers.map(tileOf).filter((id, i, all) => all.indexOf(id) === i && here(id));
            if (!here(this.spot)) this.spot = talking[0] || (this.people.find((p) => p.role === 'host') || this.people[0])?.id || null;
            const next = talking.find((id) => id !== this.spot);
            if (!next || talking.includes(this.spot)) return;
            const wait = Math.max(700 - (now - (speakingSince.get(next) || now)), 900 - (now - (lastSpoke.get(this.spot) || 0)));
            if (wait <= 0) this.spot = next;
            else if (this.spotOn) this._spot = setTimeout(() => this.refresh(), wait + 20);
        },
        /** หัวห้องกด = ทั้งห้องเห็นเหมือนกัน · สมาชิกกด = เฉพาะจอตัวเอง */
        toggleSpot() {
            if (this.moderator) { this.mySpot = null; this.save({ spotlight: !this.state.spotlight }); return; }
            this.mySpot = !this.spotOn;
            this.refresh();
            this.toast(this.mySpot ? 'จอใหญ่ตามคนที่กำลังพูด เฉพาะจอของคุณ' : 'เห็นทุกคนเท่ากัน เฉพาะจอของคุณ');
        },
        /** เสียงที่เครื่องนี้เล่น: เครื่องเงียบ = ไม่เล่นอะไรเลย · ไมค์จากเครื่องอื่นของตัวเองไม่เล่น (วนเข้าไมค์แล้วหอน) นอกจากสั่งเปิดฟัง */
        applySound() {
            this.applyFileSound();
            this.applyClipSound();
            if (!room) return;
            const mine = personOf(room.localParticipant.identity);
            room.remoteParticipants.forEach((p) => p.audioTrackPublications.forEach((pub) => {
                const off = this.quiet || !selectedAudio(pub, this.sharer)
                    || (!this.hearOwn && pub.source === Track.Source.Microphone && personOf(p.identity) === mine);
                if (pub.source === Track.Source.ScreenShareAudio) pub.track?.setVolume(off ? 0 : Number(this.clipVolume));
                pub.track?.attachedElements.forEach((el) => { if (el.muted !== off) el.muted = off; });
            }));
        },
        toggleQuiet() {
            this.quiet = !this.quiet;
            this.applySound();
            this.toast(this.quiet ? 'ปิดเสียงเครื่องนี้แล้ว' : 'เปิดเสียงเครื่องนี้แล้ว ถ้าอยู่ใกล้อีกเครื่อง ใส่หูฟังจะไม่หอน');
        },
        /** ต่อภาพเข้าช่องวิดีโอ (เรียกซ้ำได้) */
        bind(el, id, source) {
            const p = room && (room.localParticipant.identity === id ? room.localParticipant : room.remoteParticipants.get(id));
            const track = source === 'share' ? p?.trackPublications.get(this.sharer?.videoSid)?.track
                : p?.getTrackPublication(Track.Source.Camera)?.track;
            if (el._track === track) return;
            el._track?.detach(el);
            el._track = track;
            track?.attach(el);
            if (source === 'share') this.watchShare(el, p !== room?.localParticipant);
        },
        /**
         * เฝ้าภาพจอแชร์ของคนอื่น: Safari บน iPad บางครั้งต่อสายแล้วแต่ไม่วาดภาพ เห็นเป็นสีพื้นหลังเปล่า (ธีมศาลา = จอม่วง)
         * สั่งเล่นซ้ำ → ต่อภาพเข้าช่องใหม่ → ขอภาพจากรีเลย์ใหม่หนึ่งครั้ง → บอกผู้ใช้พร้อมปุ่มโหลดใหม่
         */
        watchShare(el, remote) {
            clearInterval(shareWatch);
            this.shareView = '';
            if (!remote || !el._track) return;
            const sid = this.sharer?.videoSid;
            let wait = 0;
            const watch = shareWatch = setInterval(() => {
                if (!el.isConnected || !el._track) { clearInterval(watch); if (shareWatch === watch) this.shareView = ''; return; }
                if (document.hidden) { wait = 0; return; }
                if (el.videoWidth && el.readyState >= 2 && !el.paused) { wait = 0; this.shareView = ''; return; }
                wait++;
                if (wait < 2) return;
                this.shareView = wait < 12 ? 'wait' : 'stuck';
                if (wait === 4) { el._track.detach(el); el._track.attach(el); }
                else if (wait === 8 && !reloadedShares.has(sid)) { reloadedShares.add(sid); this.reloadShare(); }
                else el.play().catch(() => {});
            }, 1000);
        },
        /** ขอภาพจอแชร์จากรีเลย์ใหม่ทั้งสาย (ได้ตัวถอดรหัสภาพใหม่ด้วย) */
        async reloadShare() {
            const pub = room?.remoteParticipants.get(this.sharer?.id)?.trackPublications.get(this.sharer?.videoSid);
            if (!pub || this.reloading) return;
            this.reloading = true;
            pub.setSubscribed(false);
            await new Promise((done) => setTimeout(done, 500));
            pub.setSubscribed(true);
            this.reloading = false;
            this.refresh();
        },

        // ── ปุ่มของตัวเอง ──────────────────────────────
        async setMic(on) {
            if (!room) return;
            if (on && !this.can.mic) { this.toast('ตอนนี้เปิดไมค์เองไม่ได้ กดยกมือเพื่อขอพูด'); return; }
            if (on && [...room.remoteParticipants.values()].some((p) => tileOf(p.identity) === tileOf(room.localParticipant.identity) && p.isMicrophoneEnabled)) {
                this.toast('อีกเครื่องของคุณเปิดไมค์อยู่ เปิดพร้อมกันอาจมีเสียงก้อง', 6000);
            }
            this._mine = true;
            try { await room.localParticipant.setMicrophoneEnabled(on); } catch (e) { this.toast(mediaError(e, 'ไมค์')); }
            this._mine = false;
            this.refresh();
        },
        async setCam(on) {
            if (!room) return;
            if (on && !this.can.cam) { this.toast('หัวห้องปิดการใช้กล้องของสมาชิกอยู่'); return; }
            try { await room.localParticipant.setCameraEnabled(on); } catch (e) { this.toast(mediaError(e, 'กล้อง')); }
            this.refresh();
        },
        get myId() { return this.people.length && room ? room.localParticipant.identity : ''; },
        get canFlip() { return this.cam && this.devices.videoinput.length > 1 && window.matchMedia('(pointer: coarse)').matches; },
        /** สลับกล้องหน้า/หลังของมือถือ เช่น ส่องสินค้าหรือหน้าร้านให้ดู */
        async flipCam() {
            const track = room?.localParticipant.getTrackPublication(Track.Source.Camera)?.track;
            if (!track || this.flipping) return;
            this.flipping = true;
            const use = (back) => track.restartTrack({ resolution: VideoPresets.h360.resolution, facingMode: back ? 'environment' : 'user' });
            try {
                await use(!this.backCam);
                this.backCam = !this.backCam;
            } catch (e) {
                this.toast(mediaError(e, 'กล้อง'));
                await use(this.backCam).catch(() => this.setCam(false));
            }
            this.flipping = false;
            this.refresh();
        },
        async toggleHand() {
            const up = !this.hand;
            this.hand = up;
            try { await api('/hand', { up }); } catch (e) { this.toast(e.message); this.hand = !up; }
        },
        /** ระดับเสียงบนจอ และเตือนเมื่อเปิดไมค์แล้วแต่ไม่มีเสียงเข้าเลย */
        startMeter() {
            clearInterval(this._meter);
            this._meter = setInterval(() => {
                const me = room?.localParticipant;
                const pub = me?.getTrackPublication(Track.Source.Microphone);
                const track = micTest?.getAudioTracks()[0] || (pub && !pub.isMuted ? pub.track?.mediaStreamTrack : null) || null;
                const mic = meter.level('mic', track);
                const clip = meter.level('clip', me?.getTrackPublication(Track.Source.ScreenShareAudio)?.track?.mediaStreamTrack || null);
                if (track !== micTrack) { micTrack = track; micSince = Date.now(); micHeard = false; }
                if (mic > .01) micHeard = true;
                this.micSilent = !!track && !micHeard && Date.now() - micSince > 7000;
                // เสียงพูดปกติอยู่แถว 0.05-0.3 จึงขยายช่วงล่างให้เห็นชัด
                for (const [name, value] of Object.entries({ mic, clip })) {
                    frame.querySelectorAll(`[data-level="${name}"]`).forEach((el) => { el.style.transform = `scaleX(${Math.min(1, Math.sqrt(value) * 1.3).toFixed(2)})`; });
                }
            }, 120);
        },
        /**
         * เลือกจอที่จะแชร์: clip = แท็บที่เปิดคลิป ภาพลื่นและต้องมีเสียง · screen = หน้าจอหรือโปรแกรม ตัวหนังสือคม
         * เลือกจอก่อนค่อยส่ง จึงถามได้ทันทีเมื่อลืมเปิดสวิตช์แชร์เสียง
         */
        async shareScreen(kind) {
            if (!room || !this.can.share || this.fileBusy || this.publishing) return;
            const version = this.shareVersion;
            const clip = kind === 'clip';
            const { width, height, frameRate } = (clip ? ScreenSharePresets.h720fps30 : ScreenSharePresets.h1080fps15).resolution;
            const controller = window.CaptureController ? new CaptureController() : undefined;
            this.modal = '';
            let stream;
            try {
                stream = await navigator.mediaDevices.getDisplayMedia({
                    ...(controller && { controller }),
                    video: { displaySurface: clip ? 'browser' : 'monitor', width, height, frameRate },
                    // เสียงจากเครื่อง: ไม่ตัดเสียงรบกวน เพลงและคลิปจึงไม่เพี้ยน · restrictOwnAudio = ไม่วนเสียงคนในห้องกลับไป
                    audio: { echoCancellation: false, noiseSuppression: false, autoGainControl: false, channelCount: 2, restrictOwnAudio: true },
                    systemAudio: 'include',
                    windowAudio: 'system',
                    surfaceSwitching: 'include',
                    selfBrowserSurface: 'exclude',
                });
            } catch (e) {
                if (e?.name !== 'NotAllowedError') this.toast('แชร์หน้าจอไม่สำเร็จ ลองใหม่อีกครั้ง');
                return;
            }
            const silent = clip && !stream.getAudioTracks().length;
            // ไม่มีเสียง = อยู่หน้านี้ต่อเพื่อให้เห็นคำถาม (แชร์ทั้งจอไม่มีการสลับหน้า จึงตั้งค่านี้ไม่ได้)
            try { controller?.setFocusBehavior(silent ? 'no-focus-change' : 'focus-captured-surface'); } catch { /* แชร์ทั้งจอ */ }
            if (!room || !this.can.share || version !== this.shareVersion) { stopStream(stream); return; }
            if (silent) { this.modal = 'nosound'; pendingShare = stream; return; }
            await this.publishShare(stream, clip);
        },
        async shareSilent() {
            const stream = pendingShare;
            pendingShare = null;
            this.modal = '';
            if (stream?.active) await this.publishShare(stream, true);
        },
        async publishShare(stream, clip) {
            if (!room || !this.can.share || this.publishing) { stopStream(stream); return false; }
            this.publishing = true;
            publishingStream = stream;
            const version = this.shareVersion;
            const me = room.localParticipant;
            const cancelled = () => version !== this.shareVersion || me !== room?.localParticipant || !this.can.share;
            const [video] = stream.getVideoTracks();
            const [audio] = stream.getAudioTracks();
            video.contentHint = clip ? 'motion' : 'detail';
            // เปลี่ยนจอระหว่างแชร์: ส่งจอใหม่ให้ถึงก่อนแล้วค่อยถอนจอเก่า คนดูจึงไม่เห็นหน้าห้องเด้งกลับมาแวบหนึ่ง
            const old = shareTracks(me);
            const name = 'mt-share-' + Date.now();
            try {
                const results = await Promise.allSettled([
                    me.publishTrack(video, { name, source: Track.Source.ScreenShare, screenShareEncoding: (clip ? ScreenSharePresets.h720fps30 : ScreenSharePresets.h1080fps15).encoding }),
                    audio && me.publishTrack(audio, { name, source: Track.Source.ScreenShareAudio, audioPreset: AudioPresets.musicHighQualityStereo, dtx: false, red: false, forceStereo: true }),
                ]);
                if (cancelled() || results.some(r => r.status === 'rejected')) throw new Error();
                await me.unpublishTracks(old);
                if (cancelled()) throw new Error();
                this.releaseFile();
                return true;
            } catch {
                // จอเก่ายังแชร์ต่อได้ตามเดิม ถอนเฉพาะจอใหม่ที่ส่งไม่ครบ
                stopStream(stream);
                await me.unpublishTracks(shareTracks(me).filter(t => !old.includes(t))).catch(() => {});
                if (!cancelled()) this.toast('แชร์หน้าจอไม่สำเร็จ ลองใหม่อีกครั้ง');
                return false;
            } finally {
                publishingStream = null;
                this.publishing = false;
                this.refresh();
            }
        },
        setClipVolume() { this.applySound(); },
        publishing: false,
        shareVersion: 0,
        cancelShare(clear = false) {
            // ยกเลิกตั้งแต่ตอนเลือกหน้าจอ/เตรียมเสียง จนถึงช่วงรอรีเลย์รับแทร็กใหม่
            this.shareVersion++;
            stopStream(pendingShare);
            pendingShare = null;
            stopStream(publishingStream);
            this.releaseFile(clear);
        },
        async stopShare() {
            this.cancelShare();
            const me = room?.localParticipant;
            if (!me) return;
            try { await me.unpublishTracks(shareTracks(me)); }
            catch { this.toast('หยุดแชร์ไม่สำเร็จ ลองอีกครั้ง'); }
            finally { this.refresh(); }
        },
        async pick(kind) {
            if (kind === 'audioinput' && this.testing) { this.stopMicTest(); await this.testMic(); return; }
            try { await room?.switchActiveDevice(kind, this.picked[kind]); } catch { this.toast('เปลี่ยนอุปกรณ์ไม่สำเร็จ'); }
        },
        checkTap() { this.needTap = !!room && (!room.canPlaybackAudio || room.canPlaybackVideo === false); },
        async tapAudio() {
            // สั่งพร้อมกันในจังหวะแตะเดียว ถ้ารอเสียงก่อน Safari จะไม่นับว่าภาพมาจากการแตะ
            await Promise.allSettled([room?.startAudio(), room?.startVideo?.()]);
            this.checkTap();
        },
        pin(id) { this.pinned = this.pinned === id ? null : id; this.refresh(); },
        fullscreen() {
            if (document.fullscreenElement) document.exitFullscreen(); else part('focus').requestFullscreen?.();
        },
        get canFull() { return !!document.fullscreenEnabled; },

        // ── บันทึกการประชุม ──────────────────────────────
        get canRecord() { return this.moderator && canRecord(); },
        /** ไฟล์ที่ยังไม่แน่ใจว่าอยู่ในเครื่องแล้ว (ดาวน์โหลดอาจถูกยกเลิกหรือถูกบล็อก) */
        get unsaved() { return this.files.filter((f) => !f.savedIn || f.id === this.fresh?.id); },
        get recent() { return this.files.filter((f) => f.id === this.fresh?.id); },
        /** สั่งพักหรือหยุดได้: เครื่องที่บันทึกเอง หรือหัวห้อง */
        get recMine() { return !!this.rec && (this.rec.me || this.role === 'host'); },
        /** ป้ายบันทึกมาจากรีเลย์ ทุกคนเห็นตรงกัน และหายเองเมื่อเครื่องที่บันทึกหลุดจากห้อง */
        readRec(all) {
            const p = all.find((one) => one.attributes?.rec);
            const next = p ? { id: p.identity, name: p.name || 'หัวห้อง', state: p.attributes.rec, me: p === room.localParticipant } : null;
            const was = this.rec;
            if (next?.id === was?.id && next?.state === was?.state) return;
            this.rec = next;
            // เครื่องที่บันทึกเองมีหน้าต่างบอกอยู่แล้ว ไม่ทับข้อความที่บอกว่าทำไมถึงหยุด
            if (!next) { if (!was.me) this.toast('หยุดบันทึกการประชุมแล้ว'); return; }
            if (next.state === 'paused') { this.toast('พักการบันทึกไว้ก่อน'); return; }
            this.toast(was ? 'บันทึกการประชุมต่อแล้ว' : (next.me ? 'เริ่มบันทึกแล้ว ทุกคนในห้องเห็นป้ายกำลังบันทึก' : 'ห้องนี้กำลังบันทึกภาพและเสียง'), was ? 4200 : 7000);
        },
        async tellRec(state, who = null) { await api('/record', { state, device: deviceId, ...(who && { who }) }); },
        /** บอกห้องให้ได้แม้เน็ตสะดุด: ลองซ้ำห่างขึ้นเรื่อย ๆ — still() เป็นเท็จ = เรื่องเปลี่ยนไปแล้ว เลิกบอก */
        async tellRecSure(state, still) {
            for (let i = 1; ; i += 1) {
                try { await this.tellRec(state); return; } catch (e) { if (i > 3) throw e; }
                await new Promise((ok) => setTimeout(ok, 1500 * i));
                if (!still()) return;
            }
        },
        /** สายหลุด = พักไว้ก่อน ไม่เก็บภาพและเสียงช่วงที่คนในห้องไม่เห็นป้ายบันทึก */
        holdRec() {
            if (recorder?.state !== 'recording') return;
            recorder.pause();
            this._recAgain = true;
            if (this.rec?.me) this.rec = { ...this.rec, state: 'paused' };
        },
        /** กลับเข้าห้องแล้ว: ติดป้ายให้ทุกคนเห็นก่อน แล้วบันทึกต่อ (ถ้าก่อนหลุดพักอยู่ ก็พักต่อ) */
        async rejoinRec() {
            this.holdRec();
            const [mine, here] = [recorder, room];
            const same = () => recorder === mine && room === here;
            try {
                await this.tellRecSure(this._recAgain ? 'on' : 'paused', same);
                if (!same()) return;
                if (this._recAgain) mine.resume();
                this._recAgain = false;
            } catch (e) { if (same()) this.finishRec(e.message); }
        },
        /** ภาพและเสียงของห้องตอนนี้สำหรับไฟล์บันทึก (จัดจอเหมือนที่คนบันทึกเห็น) */
        recScene() {
            const who = (id) => room && (room.localParticipant.identity === id ? room.localParticipant : room.remoteParticipants.get(id));
            const video = (id, source) => who(id)?.getTrackPublication(source)?.track;
            const card = (p) => ({
                name: p.name, avatar: p.avatar, letter: this.initial(p.name), speaking: p.speaking, cam: p.cam,
                track: p.cam ? video(p.src, Track.Source.Camera) : null,
            });
            // คลิป YouTube อยู่ในกรอบของ YouTube เอง เบราว์เซอร์ไม่ให้นำภาพและเสียงมาบันทึก จึงบันทึกภาพคนในห้องแทน
            const focus = this.focus === 'clip' ? '' : this.focus;
            return {
                theme: this.theme, title: this.state.title, focus, tiles: this.tiles.map(card),
                big: focus === 'share' ? who(this.sharer.id)?.trackPublications.get(this.sharer.videoSid)?.track : (this.big ? card(this.big) : null),
                slide: focus === 'slides' && deck.ready ? deck.still(Math.min(this.page, this.pages || 1)) : null,
                sounds: room ? [room.localParticipant, ...room.remoteParticipants.values()].flatMap(p => [...p.audioTrackPublications.values()]
                    .filter(pub => selectedAudio(pub, this.sharer)).map(pub => pub.track?.mediaStreamTrack)) : [],
            };
        },
        async startRec() {
            if (this.recBusy || recorder || !room || !this.canRecord) return;
            this.recBusy = true;
            this._recAgain = false;
            const here = room;
            // ออกจากห้อง สายหลุด หรือถูกปลดระหว่างรอ = ไม่เริ่ม
            const check = () => { if (room !== here || this.phase !== 'room' || !this.moderator) throw new Error('ยังเริ่มบันทึกไม่ได้ ลองกดอีกครั้ง'); };
            // เปิดเว็บใหม่แล้วเบราว์เซอร์ต้องถามอนุญาตโฟลเดอร์อีกครั้ง ถามตอนกดเริ่ม ไม่ใช่ตอนจบซึ่งอาจไม่มีใครอยู่หน้าจอ
            const kept = !folder || await folderReady(folder, true);
            const next = new MeetingRecorder(() => this.recScene(), {
                title: this.state.title, sharp: this.sharp, owner: boot.me.id,
                onFail: () => this.finishRec('พื้นที่ในเครื่องไม่พอหรือเครื่องบันทึกต่อไม่ไหว หยุดบันทึกและเก็บส่วนที่ได้ไว้แล้ว'),
            });
            try {
                // บอกทุกคนในห้องให้ได้ก่อน แล้วค่อยเริ่มบันทึก
                await this.tellRec('on');
                check();
                recorder = next;
                await next.start();
                check();
                this.recTime = '00:00';
                this.modal = '';
                if (!kept) this.toast(`ยังไม่ได้อนุญาตโฟลเดอร์ ${this.folderName} ไฟล์จะลงโฟลเดอร์ดาวน์โหลดแทน`, 8000);
                else if (await lowSpace()) this.toast('พื้นที่ว่างในเครื่องเหลือน้อย บันทึกได้ไม่นาน', 8000);
            } catch (e) {
                recorder = null;
                await next.stop().catch(() => {});
                await dropFile(next.file.id).catch(() => {});
                this.tellRecSure('off', () => !recorder && !!room).catch(() => {});
                if (this.phase === 'room') this.toast(/[ก-๙]/.test(e?.message || '') ? e.message : 'เครื่องนี้บันทึกไม่ได้ ลองใช้ Chrome บนคอมพิวเตอร์');
            }
            this.recBusy = false;
        },
        /** พัก = หยุดเก็บทันทีแล้วค่อยบอกห้อง · บันทึกต่อ = บอกห้องก่อนแล้วค่อยเก็บ */
        async pauseRec() {
            if (this.recBusy || !this.recMine || !room) return;
            this.recBusy = true;
            const here = room;
            const paused = this.rec.state === 'paused';
            const held = this.rec.me && !paused && recorder?.state === 'recording';
            try {
                if (held) recorder.pause();
                await this.tellRec(paused ? 'on' : 'paused', this.rec.id);
                if (this.rec?.me && paused && room === here) recorder?.resume();
            } catch (e) {
                // พักไม่สำเร็จและป้ายยังขึ้นว่ากำลังบันทึก = บันทึกต่อ ไม่ให้หยุดเงียบ ๆ โดยไม่มีใครรู้
                if (held && room === here && here.localParticipant.attributes.rec === 'on') recorder?.resume();
                this.toast(e.message);
            }
            this.recBusy = false;
        },
        async stopRec() {
            if (this.recBusy || !this.recMine) return;
            this.recBusy = true;
            // ป้ายค้างทั้งที่เครื่องนี้หยุดบันทึกไปแล้ว (บอกห้องไม่สำเร็จ) = กดหยุดอีกครั้งเพื่อเอาป้ายออก
            if (this.rec.me && recorder) await this.finishRec();
            else try { await this.tellRec('off', this.rec.id); } catch (e) { this.toast(e.message); }
            this.recBusy = false;
        },
        /** หัวห้องสั่งเครื่องนี้พัก บันทึกต่อ หรือหยุด (หรือเครื่องนี้ถูกปลดจากผู้ช่วย) */
        obeyRec(state) {
            if (!recorder) return;
            if (!state) this.finishRec('หัวห้องหยุดการบันทึกแล้ว ไฟล์อยู่ในเครื่องนี้');
            else if (state === 'paused') recorder.pause();
            else recorder.resume();
        },
        /** ปิดไฟล์ เซฟลงเครื่อง และเอาป้ายบันทึกออก (เรียกซ้ำได้) */
        async finishRec(why = '') {
            const done = recorder;
            if (!done) return;
            recorder = null;
            this._recAgain = false;
            const file = await done.stop();
            if (room) this.tellRecSure('off', () => !recorder && !!room).catch(() => {});
            else this.rec = null;
            await this.loadFiles();
            // พื้นที่เต็มจนปิดไฟล์ในที่พักไม่ลง: ชิ้นที่เก็บไปแล้วยังอยู่ ต้องเซฟได้
            if (file.bytes > 5000 && !this.files.some((f) => f.id === file.id)) this.files.unshift({ ...file });
            this.fresh = this.files.find((f) => f.id === file.id) || null;
            if (this.phase === 'room') { this.modal = 'recorded'; if (why) this.toast(why, 8000); }
            // ไม่รอจนเก็บเสร็จ: กดออกจากห้องต้องออกทันที ไฟล์เก็บต่อในหน้าถัดไปเอง
            if (this.fresh) this.saveRec(this.fresh);
        },
        async loadFiles() {
            try { this.files = (await listFiles()).filter((f) => f.owner === boot.me.id && f.id !== recorder?.file.id); } catch { this.files = []; }
        },
        /** เซฟไฟล์: ลงโฟลเดอร์ที่เลือกไว้ก่อน ลงไม่ได้ค่อยใช้โฟลเดอร์ดาวน์โหลด · ask = คนกดเอง ถามอนุญาตได้ */
        saveRec(f, ask = false) {
            saves = saves.then(() => this.saveOne(f, ask));
            return saves;
        },
        async saveOne(f, ask) {
            this.saving = f.id;
            const dir = await folderReady(folder, ask) ? folder : null;
            try {
                const blob = await readFile({ ...f });
                let savedIn = '';
                if (dir) {
                    try {
                        await writeToFolder(dir, this.fileName(f), blob);
                        savedIn = dir.name;
                    } catch { this.toast(`เก็บลงโฟลเดอร์ ${dir.name} ไม่ได้ ส่งไปโฟลเดอร์ดาวน์โหลดแทน`, 8000); }
                }
                if (!savedIn) {
                    const link = document.createElement('a');
                    link.href = URL.createObjectURL(blob);
                    link.download = this.fileName(f);
                    link.click();
                    setTimeout(() => URL.revokeObjectURL(link.href), 600000);
                }
                // รายการบนจออาจถูกโหลดใหม่ระหว่างเซฟ จึงแก้ตัวที่แสดงอยู่ด้วย
                [f, ...this.files.filter((x) => x.id === f.id)].forEach((x) => Object.assign(x, { saved: true, savedIn }));
                await saveFile({ ...f }).catch(() => {});
            } catch { this.toast('เซฟไฟล์ไม่สำเร็จ ลองกดเซฟอีกครั้ง'); }
            this.saving = 0;
        },
        async dropRec(f) {
            if (!window.confirm('ลบไฟล์บันทึกนี้ออกจากเบราว์เซอร์? ไฟล์ที่เซฟลงเครื่องแล้วไม่ถูกลบ')) return;
            await dropFile(f.id).catch(() => {});
            await this.loadFiles();
        },
        get canPickFolder() { return canPickFolder(); },
        async chooseFolder() {
            try {
                folder = await pickFolder(boot.me.id);
                this.folderName = folder.name;
                this.toast(`ไฟล์บันทึกจะเก็บไว้ที่โฟลเดอร์ ${folder.name}`);
            } catch (e) { if (e?.name !== 'AbortError') this.toast('ใช้โฟลเดอร์นี้ไม่ได้ ลองเลือกโฟลเดอร์อื่น'); }
        },
        async clearFolder() {
            await forgetFolder(boot.me.id).catch(() => {});
            folder = null;
            this.folderName = '';
        },
        fileState(f) {
            if (this.saving === f.id) return 'กำลังเก็บไฟล์…';
            if (!f.saved) return 'ยังไม่ได้เซฟ';
            return f.savedIn ? `อยู่ในโฟลเดอร์ ${f.savedIn}` : 'ส่งไปโฟลเดอร์ดาวน์โหลดแล้ว';
        },
        fileName(f) {
            const d = new Date(f.at);
            const pad = (n) => String(n).padStart(2, '0');
            const title = (f.title || 'ห้องประชุม').replace(/[\\/:*?"<>|\p{Cc}]/gu, ' ').trim().slice(0, 60);
            return `${title} ${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}.${pad(d.getMinutes())}.${f.type.includes('mp4') ? 'mp4' : 'webm'}`;
        },
        fileInfo(f) {
            const mb = f.bytes / 1048576;
            return `${this.span(f.ms)} · ${mb >= 1000 ? (mb / 1024).toFixed(1) + ' GB' : Math.max(1, Math.round(mb)) + ' MB'}`;
        },
        fileDate(f) { return new Date(f.at).toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); },
        span(ms) {
            const s = Math.max(0, Math.floor(ms / 1000));
            const pad = (n) => String(n).padStart(2, '0');
            return (s >= 3600 ? Math.floor(s / 3600) + ':' : '') + pad(Math.floor(s / 60) % 60) + ':' + pad(s % 60);
        },

        // ── แชทและอีโมจิ ──────────────────────────────
        async publish(data) {
            await room.localParticipant.publishData(new TextEncoder().encode(JSON.stringify(data)), { reliable: true, topic: 'mt' });
        },
        async sendChat() {
            const text = this.draft.trim().slice(0, 1000);
            if (!text || !room) return;
            try {
                await this.publish({ t: 'chat', text });
                this.draft = '';
                this.addMessage(room.localParticipant, text, true);
            } catch { this.toast('ส่งข้อความไม่ได้ ลองใหม่อีกครั้ง'); }
        },
        addMessage(p, text, me = false) {
            const parts = text.split(/(https?:\/\/[^\s]+)/g).filter(Boolean).map((s) => ({ s, url: /^https?:\/\//.test(s) }));
            this.messages.push({ id: Date.now() + Math.random(), name: p.name || 'สมาชิก', me, parts });
            if (this.messages.length > 300) this.messages.shift();
            if (this.panel !== 'chat') this.unread += 1;
            this.$nextTick(() => { const box = part('chat'); if (box) box.scrollTop = box.scrollHeight; });
        },
        react(e) {
            if (!room || Date.now() - (this._reacted || 0) < 400) return;
            this._reacted = Date.now();
            this.publish({ t: 'react', e }).catch(() => {});
            this.fly(e, 'คุณ');
        },
        fly(e, name) {
            const id = Date.now() + Math.random();
            this.flying.push({ id, e, name, x: Math.round(Math.random() * 120) });
            if (this.flying.length > 30) this.flying.shift();
            setTimeout(() => { this.flying = this.flying.filter((f) => f.id !== id); }, 3000);
        },
        onData(bytes, from) {
            if (!from || bytes.length > 8000) return;
            const d = parse(new TextDecoder().decode(bytes));
            if (d.t === 'chat' && typeof d.text === 'string') this.addMessage(from, d.text.slice(0, 1000), tileOf(from.identity) === tileOf(room.localParticipant.identity));
            else if (d.t === 'react' && REACTIONS.includes(d.e)) this.fly(d.e, from.name || '');
            else if (d.t === 'page' && Number.isInteger(d.n) && isMod(parse(from.metadata).role)) { this.page = d.n; this.drawSlide(); }
        },
        openPanel(name) {
            this.panel = this.panel === name ? '' : name;
            if (this.panel === 'chat') { this.unread = 0; this.$nextTick(() => { const b = part('chat'); if (b) b.scrollTop = b.scrollHeight; }); }
            setTimeout(() => this.drawSlide(), 60);
        },

        // ── สไลด์ ──────────────────────────────
        async openDeck() {
            const slides = this.state.slides;
            this.deckState = 'loading';
            try {
                this.pages = await deck.open(slides.url);
                this.deckState = '';
                this.drawSlide();
            } catch { if (this.state.slides?.url === slides.url) this.deckState = 'error'; }
        },
        drawSlide() {
            if (!this.state.slides?.showing || !deck.ready) return;
            this.$nextTick(async () => {
                if (!part('slide') || !part('focus')) return;
                await deck.draw(part('slide'), Math.min(this.page, this.pages || 1), part('focus'));
            });
        },
        turn(step) {
            const n = Math.min(Math.max(1, this.page + step), this.pages || 1);
            if (n === this.page || !this.moderator) return;
            this.page = n;
            this.drawSlide();
            this.publish({ t: 'page', n }).catch(() => {});
            clearTimeout(this._paging);
            this._paging = setTimeout(async () => { this._paging = null; try { await api('/update', { slides_page: this.page }); } catch { /* หน้าถัดไปจะส่งใหม่เอง */ } }, 500);
        },
        keys(e) {
            if (this.phase !== 'room' || this.modal || /INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) return;
            // ปุ่มลัด ดูตำแหน่งปุ่ม ไม่ดูตัวอักษร จึงใช้ได้ทั้งตอนแป้นเป็นไทยและอังกฤษ
            if (!e.ctrlKey && !e.metaKey && !e.altKey && !e.repeat) {
                const run = { KeyM: () => this.setMic(!this.mic), KeyV: () => this.setCam(!this.cam), KeyH: () => !this.moderator && this.toggleHand() }[e.code];
                if (run) { e.preventDefault(); run(); return; }
            }
            const file = this.presenting?.pages && this.sharer?.me;
            if (!file && (!this.moderator || this.focus !== 'slides')) return;
            const delta = ['ArrowRight', 'PageDown'].includes(e.key) ? 1 : ['ArrowLeft', 'PageUp'].includes(e.key) ? -1 : 0;
            if (!delta) return;
            e.preventDefault();
            if (file) this.turnFile(delta); else this.turn(delta);
        },
        async upload(e) {
            const file = e.target.files[0];
            e.target.value = '';
            if (!file) return;
            if (file.size > boot.slidesMaxMb * 1048576) { this.toast(`ไฟล์ใหญ่เกิน ${boot.slidesMaxMb} MB`); return; }
            this.uploading = true;
            const form = new FormData();
            form.append('file', file);
            try { const r = await api('/slides', form); this.applyState(r.room); this.modal = ''; } catch (err) { this.toast(err.message); }
            this.uploading = false;
        },

        // ── คำสั่งหัวห้อง ──────────────────────────────
        async save(changes) {
            const before = { ...this.state };
            this.state = { ...this.state, ...changes };
            try { const r = await api('/update', { ...changes, device: deviceId }); this.applyState(r.room); } catch (e) { this.state = before; this.toast(e.message); }
        },
        async showSlides(on) { await this.save({ slides_showing: on }); this.modal = ''; },
        async muteAll() {
            try { const r = await api('/mute-all', {}); this.toast(r.count ? `ปิดไมค์แล้ว ${r.count} คน` : 'ไม่มีใครเปิดไมค์อยู่'); } catch (e) { this.toast(e.message); }
        },
        async person(p, action) {
            this.menuFor = null;
            if (action === 'remove' && !window.confirm(`เชิญ ${p.name} ออกจากห้อง?`)) return;
            try {
                await api('/person/' + p.pid, { action });
                const done = { allow_mic: `ให้ ${p.name} เปิดไมค์ได้แล้ว`, deny_mic: `ปิดสิทธิ์ไมค์ของ ${p.name} แล้ว`, allow_share: `ให้ ${p.name} แชร์จอได้แล้ว`, deny_share: `ปิดสิทธิ์แชร์จอของ ${p.name} แล้ว`, cohost: `ตั้ง ${p.name} เป็นผู้ช่วยแล้ว`, uncohost: `ปลด ${p.name} จากผู้ช่วยแล้ว` }[action];
                if (done) this.toast(done);
            } catch (e) { this.toast(e.message); }
        },
        async pollWaiting() {
            clearTimeout(this._poll);
            if (!this.moderator || this.phase !== 'room') return;
            if (room && Date.now() >= (this._nextQuality || 0)) {
                this._nextQuality = Date.now() + 30000;
                const quality = [room.localParticipant, ...room.remoteParticipants.values()].map(p => p.connectionQuality);
                api('/quality', {
                    good: quality.filter(q => q === 'excellent' || q === 'good').length,
                    poor: quality.filter(q => q === 'poor' || q === 'lost').length,
                }).catch(() => {});
            }
            try {
                const list = (await api('/waiting', null, 'GET')).waiting || [];
                if (list.length > this.waiting.length) { this.toast(`มีคนรอเข้าห้อง ${list.length} คน`); this.ring('door'); }
                this.waiting = list;
            } catch { /* รอบหน้าลองใหม่ */ }
            this._poll = setTimeout(() => this.pollWaiting(), 4000);
        },
        async admit(id, allow) {
            this.waiting = id ? this.waiting.filter((w) => w.id !== id) : [];
            try { await api('/admit', { id, allow }); } catch (e) { this.toast(e.message); }
        },
        async copyLink() {
            const text = `ห้องประชุม ${this.state.title}\n${boot.startsAt ? boot.startsAt + '\n' : ''}${boot.invite}`;
            try { await navigator.clipboard.writeText(text); this.toast('คัดลอกลิงก์เชิญแล้ว ส่งใน LINE ได้เลย'); } catch { window.prompt('คัดลอกลิงก์นี้', boot.invite); }
        },
        async invite() {
            if (this.small && navigator.share) { try { await navigator.share({ title: this.state.title, text: 'ห้องประชุม ' + this.state.title, url: boot.invite }); return; } catch { return; } }
            this.copyLink();
        },
    }));
});

window.Alpine = Alpine;
Alpine.start();
