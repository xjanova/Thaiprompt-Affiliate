/**
 * ฉายคลิป YouTube ในห้องประชุม
 *
 * ทุกเครื่องเล่นคลิปเองจาก YouTube แล้วเลื่อนให้ตรงกับเวลาเซิร์ฟเวอร์ → ไม่ผ่านรีเลย์ ภาพชัด และไม่ต้องแชร์จอ
 * เสียงเบาลงเองเมื่อหัวห้องหรือผู้ช่วยพูด · iPad/iPhone ปรับความดังจากหน้าเว็บไม่ได้ จึงใช้ปิดเสียงชั่วคราวแทน
 */
const APPLE_TOUCH = /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Mac/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
const DUCK = .15; // ความดังที่เหลือระหว่าง MC พูด
const HOLD = 1500; // เงียบครบเท่านี้ค่อยดังกลับ ไม่ให้เสียงวูบตามจังหวะหายใจ
const ENDED = 0, PLAYING = 1, BUFFERING = 3; // เลขสถานะของ YouTube

let loading = null;
function youtube() {
    loading ??= new Promise((ok, fail) => {
        if (window.YT?.Player) { ok(window.YT); return; }
        window.onYouTubeIframeAPIReady = () => ok(window.YT);
        const script = document.createElement('script');
        script.src = 'https://www.youtube.com/iframe_api';
        script.onerror = () => { loading = null; script.remove(); fail(new Error('YouTube')); };
        document.head.appendChild(script);
    });
    return loading;
}

/** @param {{ api: Function, part: Function }} tools */
export function clipPlayer({ api, part }) {
    let player = null; // ตัวเล่นที่พร้อมรับคำสั่ง
    let making = false;
    let turn = 0; // ปิดตัวเล่นระหว่างรอ YouTube โหลด = ตัวที่ตามมาทีหลังเลิกทำงาน
    let shown = 0; // เลขรอบที่โหลดเข้าตัวเล่นแล้ว
    let told = 0; // เลขรอบที่แจ้งว่าจบไปแล้ว
    let offset = 0; // นาฬิกาเซิร์ฟเวอร์ - นาฬิกาเครื่องนี้
    let stuck = 0;
    let blocked = false; // เบราว์เซอร์กันเสียงจริง (ไม่ใช่แค่โหลดช้า)
    let retries = 0;
    let seeked = 0;
    let volume = 1;
    let fade = null;
    let release = null;
    let timer = null;

    return {
        clips: [],
        clipTabs: {},
        clipTab: '',
        clipFind: '',
        clipLink: '',
        clipBusy: false,
        clipError: '',
        clipLoading: false,
        clipDuck: false,
        clipMute: false,
        clipTap: false, // เบราว์เซอร์กันเสียงไว้ ต้องแตะก่อน
        clipTouch: APPLE_TOUCH,

        setClipClock(now) { if (now) offset = now - Date.now(); },
        /** เวลาเซิร์ฟเวอร์ตอนนี้ (มิลลิวินาที) */
        serverNow() { return Date.now() + offset; },
        clipTarget() {
            const c = this.state.clip;
            return c.paused ? c.pos : c.pos + Math.max(0, Date.now() + offset - c.at) / 1000;
        },
        clipRows() {
            const find = this.clipFind.trim().toLowerCase();
            return this.clips.filter((c) => (!this.clipTab || c.channel === this.clipTab) && (!find || c.title.toLowerCase().includes(find)));
        },

        // ── คำสั่งหัวห้อง ──
        async openClips() {
            this.modal = 'clips';
            this.clipError = '';
            if (this.clips.length || this.clipLoading) return;
            this.clipLoading = true;
            try {
                const res = await api('/clips', null, 'GET');
                this.clipTabs = res.channels;
                this.clips = res.clips;
            } catch (e) { this.clipError = e.message; }
            this.clipLoading = false;
        },
        async clipSend(action, more = {}) {
            if (this.clipBusy) return;
            this.clipBusy = true;
            this.clipError = '';
            try {
                const res = await api('/clip', { action, ...more });
                this.setClipClock(res.now);
                this.applyState(res.room);
                if (action === 'play' || action === 'shuffle') {
                    this.modal = '';
                    this.clipLink = '';
                    if (this.rec) this.toast('ไฟล์บันทึกการประชุมจะไม่มีภาพและเสียงของคลิป YouTube', 7000);
                }
            } catch (e) {
                this.clipError = e.message;
                if (this.modal !== 'clips') this.toast(e.message);
            }
            this.clipBusy = false;
        },

        // ── ตัวเล่นของเครื่องนี้ ──
        /** เรียกซ้ำได้ทุกครั้งที่สถานะห้องเปลี่ยน */
        syncClip() {
            if (!this.state.clip || this.phase !== 'room') { this.closeClip(); return; }
            timer ??= setInterval(() => this.stepClip(), 1000);
            this.stepClip();
        },
        closeClip() {
            clearInterval(timer);
            clearInterval(fade);
            clearTimeout(release);
            timer = fade = release = null;
            turn++;
            making = false;
            try { player?.destroy(); } catch { /* ตัวเล่นถูกถอดไปพร้อมหน้าแล้ว */ }
            player = null;
            shown = stuck = retries = 0;
            blocked = false;
            volume = 1;
            this.clipDuck = this.clipTap = false;
        },
        async makePlayer() {
            const mine = ++turn;
            making = true;
            try {
                const YT = await youtube();
                const box = part('clip');
                if (mine !== turn) return;
                if (!box) { making = false; return; }
                const slot = document.createElement('div');
                box.replaceChildren(slot);
                const made = new YT.Player(slot, {
                    width: '100%',
                    height: '100%',
                    // iPad ต้องแตะที่ตัวคลิปเองจึงเปิดเสียงได้ จึงเหลือปุ่มของ YouTube ไว้
                    playerVars: { autoplay: 1, controls: APPLE_TOUCH ? 1 : 0, disablekb: 1, playsinline: 1, rel: 0, fs: 0, iv_load_policy: 3, origin: location.origin },
                    events: {
                        onReady: () => {
                            if (mine !== turn) { made.destroy(); return; }
                            making = false;
                            player = made;
                            this.applyClipSound(true);
                            this.stepClip();
                        },
                        onStateChange: (e) => { if (mine === turn && e.data === ENDED) this.clipOver(); },
                        onAutoplayBlocked: () => { if (mine === turn && player) { blocked = true; this.clipSilent(); } },
                        // คลิปของเรามีคำบรรยายในภาพอยู่แล้ว คำบรรยายอัตโนมัติของ YouTube จะขึ้นซ้อนทับ
                        onApiChange: () => { try { made.unloadModule('captions'); } catch { /* คลิปนี้ไม่มีคำบรรยาย */ } },
                        onError: () => { if (mine === turn) this.clipBroken(); },
                    },
                });
            } catch {
                if (mine !== turn) return;
                making = false;
                if (!this._clipTold) { this._clipTold = true; this.toast('เครื่องนี้เปิด YouTube ไม่ได้ ตรวจเน็ตหรือตัวบล็อกโฆษณา', 7000); }
            }
        },
        stepClip() {
            const c = this.state.clip;
            if (!c) return;
            if (this.focus !== 'clip') {
                // มีคนแชร์จอหรือเปิดสไลด์ทับอยู่: พักไว้ก่อน แล้วไล่ให้ทันเมื่อกลับมา
                if (player && [PLAYING, BUFFERING].includes(player.getPlayerState())) player.pauseVideo();
                return;
            }
            // ต่อสายใหม่แล้วหน้าห้องถูกวาดใหม่ ตัวเล่นเดิมหลุดไปกับหน้าเก่า
            if (player && !player.getIframe()?.isConnected) { player = null; shown = 0; }
            if (!player) { if (!making) this.makePlayer(); return; }
            const at = this.clipTarget();
            if (shown !== c.seq) {
                shown = c.seq;
                stuck = 0;
                seeked = Date.now();
                this.applyClipSound(true);
                player.loadVideoById({ videoId: c.id, startSeconds: Math.max(0, at) });
                return;
            }
            const now = player.getPlayerState();
            const length = player.getDuration() || 0;
            const here = player.getCurrentTime() || 0;
            if (now === ENDED || (length && at > length + 1 && !c.paused)) { this.clipOver(); return; }
            if (this.clipTap && !player.isMuted()) { this.clipTap = false; this.applyClipSound(true); }
            if (c.paused) {
                if (now === PLAYING) player.pauseVideo();
                if (length && Math.abs(here - at) > 1.5) player.seekTo(at, true);
                return;
            }
            if (now === PLAYING) {
                stuck = 0;
                // ปิดเสียงไว้เพราะโหลดช้า ไม่ใช่เพราะถูกกัน → เปิดเสียงกลับเอง
                if (this.clipTap && !blocked) { this.clipTap = false; this.applyClipSound(true); }
                // คลิปสดไม่มีความยาว ไม่ต้องไล่เวลา · เว้นช่วงหลังเลื่อน ให้โหลดทันก่อนวัดใหม่
                if (length && Math.abs(here - at) > 2.5 && Date.now() - seeked > 8000) { seeked = Date.now(); player.seekTo(at, true); }
            } else if (now !== BUFFERING) {
                stuck++;
                // เน็ตช้าก็ค้างสถานะนี้ได้ รอให้นานพอ ค้างซ้ำหลังเปิดเสียงกลับ = ถูกกันจริง
                if (stuck > 8 && !this.clipTap && !player.isMuted()) { blocked = ++retries > 1; this.clipSilent(); }
                player.playVideo();
            }
        },
        /** เล่นแบบเงียบไปก่อน แล้วขอให้แตะเปิดเสียง */
        clipSilent() {
            stuck = 0;
            this.clipTap = true;
            player.mute();
            player.playVideo();
        },
        /** คลิปจบ: เครื่องหัวห้องและผู้ช่วยแจ้ง เซิร์ฟเวอร์เลื่อนให้ครั้งเดียวต่อรอบ */
        clipOver() {
            const c = this.state.clip;
            if (!c || !this.moderator || told === c.seq) return;
            told = c.seq;
            this.nextClip(c.seq);
        },
        clipBroken() {
            const c = this.state.clip;
            if (!c || this.role !== 'host' || told === c.seq) return;
            told = c.seq;
            this.toast(c.shuffle ? 'คลิปนี้เปิดในเว็บอื่นไม่ได้ ข้ามไปคลิปถัดไป' : 'คลิปนี้เปิดในเว็บอื่นไม่ได้ ใช้แชร์แท็บพร้อมเสียงแทน', 7000);
            // รอสักครู่ก่อนข้าม ถ้าเสียติดกันหลายคลิปจะไม่ยิงถี่
            setTimeout(() => this.nextClip(c.seq), 2500);
        },
        async nextClip(seq) {
            try {
                const res = await api('/clip', { action: 'next', seq });
                this.setClipClock(res.now);
                this.applyState(res.room);
            } catch { if (told === seq) setTimeout(() => { if (told === seq) told = 0; }, 5000); }
        },
        clipUnmute() {
            this.clipTap = blocked = false;
            stuck = retries = 0;
            player?.unMute();
            player?.playVideo();
            this.applyClipSound(true);
        },

        // ── เสียง ──
        /** MC (หัวห้องหรือผู้ช่วย) กำลังพูดหรือไม่ */
        duckClip(talking) {
            if (!this.state.clip) return;
            if (talking) {
                clearTimeout(release);
                release = null;
                if (!this.clipDuck) { this.clipDuck = true; this.applyClipSound(); }
            } else if (this.clipDuck && !release) {
                release = setTimeout(() => { release = null; this.clipDuck = false; this.applyClipSound(); }, HOLD);
            }
        },
        applyClipSound(now = false) {
            clearInterval(fade);
            if (!player || this.clipTap) return;
            const off = this.quiet || this.clipMute || (APPLE_TOUCH && this.clipDuck);
            if (off !== player.isMuted()) { if (off) player.mute(); else player.unMute(); }
            const goal = Number(this.clipVolume) * (this.clipDuck ? DUCK : 1);
            if (now) volume = goal;
            const set = () => player?.setVolume(Math.round(volume * 100));
            set();
            if (volume === goal) return;
            // ลงเร็ว ขึ้นช้า
            const step = (goal - volume) / (goal < volume ? 5 : 16);
            fade = setInterval(() => {
                volume += step;
                if ((step > 0) === (volume >= goal)) { volume = goal; clearInterval(fade); }
                set();
            }, 50);
        },
    };
}
