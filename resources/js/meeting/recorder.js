/**
 * บันทึกการประชุมเป็นไฟล์วิดีโอในเครื่องของคนที่กดบันทึก: วาดภาพรวมของห้องลง canvas + รวมเสียงทุกคนกับเสียงคลิป
 *
 * จับจังหวะวาดด้วย Worker เพราะแท็บที่ถูกบัง (หัวห้องสลับไปเปิดคลิปหรือไฟล์) จะไม่ได้ requestAnimationFrame
 * และบอกรีเลย์ว่ายังดูภาพอยู่ (watch) ไม่งั้น adaptive stream จะหยุดส่งวิดีโอตอนแท็บถูกบัง
 */
import { addChunk, holdFile, saveFile } from './vault.js';

const FPS = 24;
const TYPES = [
    'video/mp4;codecs=avc1.640028,mp4a.40.2', 'video/mp4;codecs=avc1.4D0028,mp4a.40.2', 'video/mp4;codecs=avc1.42E01F,mp4a.40.2', 'video/mp4',
    'video/webm;codecs=vp8,opus', 'video/webm',
];
const LOOKS = {
    royal: { line: '#f0c96a', tile: 'rgba(12, 22, 50, .72)', flat: '#060b1a' },
    pavilion: { line: '#ffd08a', tile: 'rgba(52, 26, 74, .72)', flat: '#1d0f30' },
    market: { line: '#13804a', tile: 'rgba(236, 247, 232, .86)', flat: '#fffdf6' },
};
const FONT = "'Anuphan', 'Noto Sans Thai', sans-serif";

export const canRecord = () => !!(window.MediaRecorder && window.indexedDB && HTMLCanvasElement.prototype.captureStream && window.Worker);

function ticker(ms, onTick) {
    const url = URL.createObjectURL(new Blob([`setInterval(() => postMessage(0), ${ms})`], { type: 'text/javascript' }));
    const worker = new Worker(url);
    worker.onmessage = onTick;
    return () => { worker.terminate(); URL.revokeObjectURL(url); };
}

export class MeetingRecorder {
    #canvas = document.createElement('canvas');

    #pen = this.#canvas.getContext('2d', { alpha: false });

    #scene;

    #audio = new AudioContext();

    #mix = this.#audio.createMediaStreamDestination();

    #inputs = new Map();

    #videos = new Map();

    #faces = new Map();

    #media = null;

    #stopTick = null;

    #file;

    #letGo = null;

    #writing = Promise.resolve();

    #failed = null;

    #since = 0;

    #ms = 0;

    /**
     * @param {() => object} scene ภาพของห้องตอนนี้: theme · title · focus · big (คนหรือจอที่อยู่จอใหญ่) · tiles · slide · sounds
     * @param {{ title: string, sharp: boolean, owner: number, onFail: (e: Error) => void }} options
     */
    constructor(scene, { title, sharp, owner, onFail }) {
        this.#scene = scene;
        this.onFail = onFail;
        [this.#canvas.width, this.#canvas.height] = sharp ? [1920, 1080] : [1280, 720];
        this.sharp = sharp;
        this.#file = { id: Date.now(), at: Date.now(), owner, title, type: '', bytes: 0, chunks: 0, ms: 0, done: false };
    }

    get state() { return this.#media?.state || 'inactive'; }

    get ms() { return this.#ms + (this.state === 'recording' ? performance.now() - this.#since : 0); }

    get file() { return this.#file; }

    async start() {
        await this.#audio.resume();
        // เสียงเงียบสนิทตลอดเวลา 1 เส้น: ไม่มีใครเปิดไมค์ ไฟล์ก็ยังมีแทร็กเสียงเดินต่อ ภาพกับเสียงจึงไม่เลื่อนจากกัน
        const hush = this.#audio.createConstantSource();
        hush.offset.value = 0;
        hush.connect(this.#mix);
        hush.start();
        this.#syncAudio();
        this.#draw();
        const stream = new MediaStream([...this.#canvas.captureStream(FPS).getVideoTracks(), ...this.#mix.stream.getAudioTracks()]);
        const mimeType = TYPES.find((t) => MediaRecorder.isTypeSupported(t));
        this.#media = new MediaRecorder(stream, {
            mimeType, videoBitsPerSecond: this.sharp ? 3_500_000 : 1_800_000, audioBitsPerSecond: 128_000,
            // MP4 ตัดชิ้นได้ที่คีย์เฟรมเท่านั้น: ไม่กำหนดไว้ ชิ้นหนึ่งยาวเกิน 5 วินาที เครื่องดับแล้วหายทั้งชิ้น
            videoKeyFrameIntervalDuration: 2000,
        });
        this.#file.type = (this.#media.mimeType || mimeType || 'video/webm').split(';')[0];
        this.#letGo = await holdFile(this.#file.id);
        await saveFile(this.#file);
        this.#media.ondataavailable = (e) => this.#keep(e.data);
        this.#media.onerror = (e) => this.#fail(e.error || new Error('recorder'));
        this.#media.start(2000);
        this.#since = performance.now();
        this.#stopTick = ticker(1000 / FPS, () => { if (this.state === 'recording') this.#draw(); });
        this._sync = setInterval(() => this.#syncAudio(), 500);
    }

    pause() {
        if (this.state !== 'recording') return;
        this.#ms = this.ms;
        this.#media.pause();
    }

    resume() {
        if (this.state !== 'paused') return;
        this.#syncAudio();
        this.#draw();
        this.#media.resume();
        this.#since = performance.now();
    }

    /** หยุดและปิดไฟล์ — คืนข้อมูลไฟล์ที่พร้อมเซฟ */
    async stop() {
        this.#ms = this.ms;
        if (this.state !== 'inactive') {
            const ended = new Promise((ok) => { this.#media.onstop = ok; });
            this.#media.stop();
            await ended;
        }
        this.#release();
        await this.#writing;
        Object.assign(this.#file, { ms: Math.round(this.#ms), done: true });
        await saveFile(this.#file).catch(() => {});
        this.#letGo?.();
        return this.#file;
    }

    #release() {
        this.#stopTick?.();
        clearInterval(this._sync);
        this.#videos.forEach((v) => v.release());
        this.#videos.clear();
        this.#inputs.forEach((node) => node.disconnect());
        this.#inputs.clear();
        this.#audio.close().catch(() => {});
    }

    #keep(blob) {
        if (!blob.size || this.#failed) return;
        const n = this.#file.chunks;
        this.#file.chunks += 1;
        this.#file.bytes += blob.size;
        this.#file.touched = Date.now();
        this.#file.ms = Math.round(this.ms);
        const file = { ...this.#file };
        this.#writing = this.#writing.then(() => addChunk(file.id, n, blob)).then(() => saveFile(file)).catch((e) => this.#fail(e));
    }

    #fail(e) {
        if (this.#failed) return;
        this.#failed = e;
        this.onFail(e);
    }

    // ── เสียง: ต่อแทร็กที่เพิ่งมา ถอดแทร็กที่หายไป ──
    #syncAudio() {
        const now = new Map(this.#scene().sounds.filter((t) => t?.readyState === 'live').map((t) => [t.id, t]));
        this.#inputs.forEach((node, id) => { if (!now.has(id)) { node.disconnect(); this.#inputs.delete(id); } });
        now.forEach((track, id) => {
            if (this.#inputs.has(id)) return;
            const node = this.#audio.createMediaStreamSource(new MediaStream([track]));
            node.connect(this.#mix);
            this.#inputs.set(id, node);
        });
    }

    // ── ภาพ ──
    /** ภาพวิดีโอล่าสุดของแทร็กนี้ (ยังไม่มีภาพ = null) — w, h คือขนาดที่จะวาด ใช้บอกรีเลย์ว่าต้องการความคมแค่ไหน */
    #video(track, w, h) {
        if (!track?.mediaStreamTrack) return null;
        let v = this.#videos.get(track);
        if (v && v.source !== track.mediaStreamTrack) { v.release(); v = null; }
        if (!v) {
            const el = document.createElement('video');
            Object.assign(el, { muted: true, playsInline: true, srcObject: new MediaStream([track.mediaStreamTrack]) });
            el.play().catch(() => {});
            v = { el, source: track.mediaStreamTrack, release: () => { track.stopObservingElementInfo?.(v.watch); el.srcObject = null; } };
            v.watch = { element: el, visible: true, pictureInPicture: true, visibilityChangedAt: 0, size: [w, h], width: () => v.watch.size[0], height: () => v.watch.size[1], observe() {}, stopObserving() {} };
            if (track.isAdaptiveStream) track.observeElementInfo(v.watch);
            this.#videos.set(track, v);
        }
        v.used = this._frame;
        if (Math.abs(v.watch.size[0] - w) > 40) { v.watch.size = [w, h]; v.watch.handleResize?.(); }
        if (v.el.paused && v.el.readyState > 1) v.el.play().catch(() => {});
        return v.el.videoWidth ? v.el : null;
    }

    /** รูปโปรไฟล์ — โหลดแบบ CORS เท่านั้น รูปจากเว็บที่ไม่อนุญาตจะทำให้บันทึกไม่ได้ทั้งไฟล์ จึงใช้ตัวอักษรแรกแทน */
    #face(url) {
        if (!url) return null;
        let img = this.#faces.get(url);
        if (!img) {
            img = new Image();
            img.crossOrigin = 'anonymous';
            img.referrerPolicy = 'no-referrer';
            img.src = url;
            this.#faces.set(url, img);
        }
        return img.complete && img.naturalWidth ? img : null;
    }

    #fit(src, sw, sh, x, y, w, h, cover) {
        const k = cover ? Math.max(w / sw, h / sh) : Math.min(w / sw, h / sh);
        const [dw, dh] = [sw * k, sh * k];
        this.#pen.drawImage(src, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh);
    }

    #clip(x, y, w, h, r) {
        this.#pen.beginPath();
        this.#pen.roundRect(x, y, w, h, r);
    }

    #tile(p, x, y, w, h, look, u) {
        const g = this.#pen;
        g.save();
        this.#clip(x, y, w, h, 14 * u);
        g.fillStyle = look.tile;
        g.fill();
        g.clip();
        const video = p.cam ? this.#video(p.track, w, h) : null;
        if (video) this.#fit(video, video.videoWidth, video.videoHeight, x, y, w, h, true);
        else this.#avatar(p, x + w / 2, y + h / 2 - 8 * u, Math.min(w, h) * .26, look);
        g.font = `500 ${Math.round(Math.max(13, Math.min(20, h / 14)) * u)}px ${FONT}`;
        const size = parseInt(g.font.match(/(\d+)px/)[1], 10);
        const label = this.#short(p.name, w - 44 * u);
        const tw = g.measureText(label).width;
        g.fillStyle = 'rgba(6, 10, 24, .7)';
        this.#clip(x + 8 * u, y + h - size * 1.7 - 8 * u, tw + size * 1.2, size * 1.7, size);
        g.fill();
        g.fillStyle = '#fff';
        g.textBaseline = 'middle';
        g.fillText(label, x + 8 * u + size * .6, y + h - size * .85 - 7 * u);
        g.restore();
        if (p.speaking) {
            this.#clip(x + 2 * u, y + 2 * u, w - 4 * u, h - 4 * u, 13 * u);
            g.lineWidth = 4 * u;
            g.strokeStyle = look.line;
            g.stroke();
        }
    }

    #avatar(p, cx, cy, r, look) {
        const g = this.#pen;
        const img = this.#face(p.avatar);
        g.save();
        g.beginPath();
        g.arc(cx, cy, r, 0, Math.PI * 2);
        g.fillStyle = '#7a4fb5';
        g.fill();
        g.save();
        g.clip();
        if (img) this.#fit(img, img.naturalWidth, img.naturalHeight, cx - r, cy - r, r * 2, r * 2, true);
        else {
            g.fillStyle = '#fff';
            g.font = `600 ${Math.round(r * .95)}px ${FONT}`;
            g.textAlign = 'center';
            g.textBaseline = 'middle';
            g.fillText(p.letter, cx, cy + r * .06);
        }
        g.restore();
        g.lineWidth = Math.max(2, r * .05);
        g.strokeStyle = look.line;
        g.stroke();
        g.restore();
    }

    #short(text, max) {
        if (this.#pen.measureText(text).width <= max) return text;
        let cut = [...text];
        while (cut.length > 1 && this.#pen.measureText(cut.join('') + '…').width > max) cut = cut.slice(0, -1);
        return cut.join('') + '…';
    }

    #grid(tiles, x, y, w, h, look, u) {
        if (!tiles.length) return;
        const gap = 12 * u;
        let best = { size: 0 };
        for (let cols = 1; cols <= tiles.length; cols += 1) {
            const rows = Math.ceil(tiles.length / cols);
            const tw = Math.min((w - gap * (cols - 1)) / cols, ((h - gap * (rows - 1)) / rows) * (16 / 9));
            if (tw > best.size) best = { size: tw, cols, rows };
        }
        const tw = best.size;
        const th = tw * 9 / 16;
        const top = y + (h - best.rows * th - (best.rows - 1) * gap) / 2;
        tiles.forEach((p, i) => {
            const row = Math.floor(i / best.cols);
            const inRow = row === best.rows - 1 ? tiles.length - row * best.cols : best.cols;
            const left = x + (w - inRow * tw - (inRow - 1) * gap) / 2;
            this.#tile(p, left + (i % best.cols) * (tw + gap), top + row * (th + gap), tw, th, look, u);
        });
    }

    #draw() {
        this._frame = (this._frame || 0) + 1;
        const s = this.#scene();
        const g = this.#pen;
        const { width: W, height: H } = this.#canvas;
        const u = H / 720;
        const look = LOOKS[s.theme] || LOOKS.royal;
        const content = s.focus === 'share' || s.focus === 'slides';
        g.fillStyle = look.flat;
        g.fillRect(0, 0, W, H);
        if (!content) {
            const bg = this.#face(`/images/meeting/${LOOKS[s.theme] ? s.theme : 'royal'}.webp`);
            if (bg) this.#fit(bg, bg.naturalWidth, bg.naturalHeight, 0, 0, W, H, true);
        }
        const pad = 14 * u;
        const side = s.tiles.length && s.focus ? 210 * u : 0;
        const mainW = W - pad * 2 - (side ? side + pad : 0);
        const mainH = H - pad * 2;
        if (s.focus === 'share') {
            const v = this.#video(s.big, mainW, mainH);
            if (v) this.#fit(v, v.videoWidth, v.videoHeight, pad, pad, mainW, mainH, false);
        } else if (s.focus === 'slides') {
            if (s.slide?.width) this.#fit(s.slide, s.slide.width, s.slide.height, pad, pad, mainW, mainH, false);
        } else if (s.focus) {
            this.#tile(s.big, pad, pad, mainW, mainH, look, u);
        } else {
            this.#grid(s.tiles, pad, pad + 6 * u, W - pad * 2, H - pad * 2 - 34 * u, look, u);
        }
        if (side) {
            const th = side * .625;
            s.tiles.slice(0, Math.floor((mainH - 26 * u) / (th + 10 * u))).forEach((p, i) => this.#tile(p, W - pad - side, pad + i * (th + 10 * u), side, th, look, u));
        }
        // ชื่อห้องมุมล่าง อยู่ในป้ายพื้นเข้ม อ่านออกบนฉากทุกธีม
        g.font = `500 ${Math.round(14 * u)}px ${FONT}`;
        const text = this.#short(`ไทยพร้อม · ${s.title}`, (side || W * .6) - 24 * u);
        const tw = g.measureText(text).width + 24 * u;
        const left = side ? W - pad - side + (side - tw) / 2 : (W - tw) / 2;
        g.fillStyle = 'rgba(6, 10, 24, .7)';
        this.#clip(left, H - 36 * u, tw, 26 * u, 13 * u);
        g.fill();
        g.fillStyle = '#fff';
        g.textBaseline = 'middle';
        g.fillText(text, left + 12 * u, H - 22.5 * u);
        // แทร็กที่ไม่ได้วาดมาสักพักแล้ว ปล่อยคืน รีเลย์จะได้ไม่ส่งภาพทิ้งเปล่า
        if (this._frame % 48 === 0) this.#videos.forEach((v, track) => { if (this._frame - v.used > 48) { v.release(); this.#videos.delete(track); } });
    }
}
