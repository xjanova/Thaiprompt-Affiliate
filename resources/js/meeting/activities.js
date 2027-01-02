/**
 * กิจกรรมในห้องประชุม: โพล วงล้อสุ่มชื่อ และจับเวลาพูด
 *
 * ผลทุกอย่างมาจากเซิร์ฟเวอร์ (state.poll, state.draw, state.timer) หน้านี้แค่วาดตามเวลาเซิร์ฟเวอร์ ทุกจอจึงตรงกัน
 */
const COLORS = ['#c8443a', '#e0a02f', '#2f8f5b', '#2b6fb3', '#7a4fb5', '#c2578f'];
const still = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** @param {{ api: Function, part: Function, chime: Function }} tools */
export function activities({ api, part, chime }) {
    let pollSeen = 0;
    let pollOpen = false;
    let drawSeen = 0;
    let reveal = null;
    let ticker = null;
    let rang = 0; // เลขรอบของนาฬิกาที่ดังไปแล้ว

    return {
        actTab: 'poll',
        actBusy: false,
        actError: '',
        pollQuestion: '',
        pollOptions: ['', ''],
        myVote: null,
        drawTopic: '',
        drawAgain: false,
        wheelOn: false,
        wheelDone: false,
        timerWho: '',
        timerMinutes: 7,
        timerText: '',
        timerLevel: '', // '' ปกติ · soon ใกล้หมด · over หมดแล้ว

        openActivities(tab = '') {
            this.actTab = tab || (this.state.timer ? 'timer' : this.actTab);
            this.actError = '';
            this.modal = 'activities';
        },
        /** คำสั่งหัวห้อง — สำเร็จคืน true */
        async act(action, more = {}) {
            if (this.actBusy) return false;
            this.actBusy = true;
            this.actError = '';
            let done = false;
            try {
                this.tookActivity(await api('/activity', { action, ...more }));
                done = true;
            } catch (e) {
                this.actError = e.message;
                if (this.modal !== 'activities') this.toast(e.message);
            }
            this.actBusy = false;
            return done;
        },
        tookActivity(res) {
            this.setClipClock(res.now);
            this.myVote = res.vote;
            this.applyState(res.room);
        },
        /** เรียกทุกครั้งที่สถานะห้องเปลี่ยน (เรียกซ้ำได้) */
        syncActivities() {
            if (this.phase !== 'room') return;
            this.syncPoll();
            this.syncDraw();
            this.syncTimer();
        },
        closeActivities() {
            clearInterval(ticker);
            clearTimeout(reveal);
            ticker = reveal = null;
            pollSeen = drawSeen = 0;
            pollOpen = false;
            this.wheelOn = false;
            this.timerText = '';
        },
        /** โพลและวงล้ออยู่นอกจอที่ขยายเต็ม ต้องออกจากเต็มจอก่อนจึงเห็น */
        showOver() { if (document.fullscreenElement) document.exitFullscreen().catch(() => {}); },

        // ── โพล ──
        syncPoll() {
            const poll = this.state.poll;
            if (!poll) { pollSeen = 0; if (this.panel === 'poll') this.panel = ''; return; }
            if (poll.id !== pollSeen) {
                pollSeen = poll.id;
                pollOpen = poll.open;
                if (!poll.open) return;
                this.showOver();
                if (this.panel !== 'poll') this.openPanel('poll');
                if (!this.moderator) { this.toast('หัวห้องเปิดโพล เลือกคำตอบได้เลย'); if (!this.quiet) chime('hand'); }
            } else if (pollOpen && !poll.open) {
                pollOpen = false;
                this.toast('ปิดโหวตแล้ว ดูผลได้เลย');
                if (this.panel !== 'poll') this.openPanel('poll');
            }
        },
        voted() { const p = this.state.poll; return p && this.myVote?.poll === p.id ? this.myVote.choice : null; },
        /** เห็นผลเมื่อโหวตแล้ว ปิดโหวตแล้ว หรือเป็นหัวห้อง จะได้ไม่เลือกตามกัน */
        showVotes() { const p = this.state.poll; return !!p && (!p.open || this.moderator || this.voted() !== null); },
        voteTotal() { return (this.state.poll?.votes || []).reduce((a, b) => a + b, 0); },
        votePercent(i) { const all = this.voteTotal(); return all ? Math.round(this.state.poll.votes[i] / all * 100) : 0; },
        async vote(choice) {
            const poll = this.state.poll;
            if (!poll?.open || this.actBusy || this.voted() === choice) return;
            this.actBusy = true;
            try { this.tookActivity(await api('/vote', { poll: poll.id, choice })); } catch (e) { this.toast(e.message); }
            this.actBusy = false;
        },
        async startPoll() {
            const options = this.pollOptions.map((o) => o.trim()).filter(Boolean);
            if (!this.pollQuestion.trim() || options.length < 2) { this.actError = 'ใส่คำถาม และคำตอบอย่างน้อย 2 ข้อ'; return; }
            if (!await this.act('poll_start', { question: this.pollQuestion.trim(), options })) return;
            this.modal = '';
            this.pollQuestion = '';
            this.pollOptions = ['', ''];
        },
        clearPoll() {
            if (window.confirm('เอาโพลนี้ออก? ผลโหวตจะถูกลบ')) this.act('poll_clear');
        },

        // ── วงล้อ ──
        async spin() {
            if (await this.act('draw', { topic: this.drawTopic.trim() || null, again: this.drawAgain })) {
                this.drawAgain = false;
                this.modal = '';
            }
        },
        syncDraw() {
            const draw = this.state.draw;
            if (!draw) { clearTimeout(reveal); drawSeen = 0; this.wheelOn = false; return; }
            if (draw.seq === drawSeen) return;
            drawSeen = draw.seq;
            const left = draw.at + draw.spin - this.serverNow();
            // เข้าห้องมาหลังวงล้อหยุดนานแล้ว ไม่ต้องเด้งให้ดู
            if (left < -15000) return;
            this.showOver();
            this.wheelDone = false;
            this.wheelOn = true;
            clearTimeout(reveal);
            reveal = setTimeout(() => {
                this.wheelDone = true;
                if (!this.quiet) chime('win');
                if (!still()) for (let i = 0; i < 8; i++) setTimeout(() => this.fly('🎉', ''), i * 130);
            }, Math.max(0, left));
            this.$nextTick(() => this.turnWheel(draw));
        },
        turnWheel(draw) {
            const wheel = part('wheel');
            if (!wheel) return;
            this.paintWheel(wheel, draw.names);
            const slice = 360 / draw.names.length;
            // เข็มอยู่ด้านบน: หมุนให้กลางช่องของคนที่ได้มาหยุดใต้เข็ม เยื้องนิดหน่อยตามเลขรอบ ทุกจอจึงหยุดตำแหน่งเดียวกัน
            const off = ((draw.seq % 100) / 100 - .5) * slice * .6;
            const end = 360 * 7 - (draw.win + .5) * slice + off;
            wheel.getAnimations().forEach((a) => a.cancel());
            wheel.style.transform = `rotate(${end}deg)`;
            if (still()) return;
            const run = wheel.animate([{ transform: 'rotate(0deg)' }, { transform: `rotate(${end}deg)` }], { duration: draw.spin, easing: 'cubic-bezier(.12, .62, .12, 1)', fill: 'backwards' });
            // ก่อนถึงเวลาเริ่ม = ค่าติดลบ วงล้อรออยู่ที่เดิม
            run.currentTime = Math.min(draw.spin, this.serverNow() - draw.at);
        },
        paintWheel(wheel, names) {
            const size = wheel.width, mid = size / 2, ctx = wheel.getContext('2d'), slice = Math.PI * 2 / names.length;
            const font = Math.max(13, Math.min(30, size * 1.25 / names.length));
            ctx.clearRect(0, 0, size, size);
            names.forEach((name, i) => {
                const from = i * slice - Math.PI / 2;
                ctx.beginPath();
                ctx.moveTo(mid, mid);
                ctx.arc(mid, mid, mid - 4, from, from + slice);
                // ช่องสุดท้ายติดกับช่องแรก สีต้องไม่ซ้ำกัน
                ctx.fillStyle = COLORS[i === names.length - 1 && i % COLORS.length === 0 && i ? 2 : i % COLORS.length];
                ctx.fill();
                ctx.strokeStyle = 'rgba(255,255,255,.55)';
                ctx.lineWidth = 2;
                ctx.stroke();
                ctx.save();
                ctx.translate(mid, mid);
                ctx.rotate(from + slice / 2);
                ctx.font = `600 ${font}px Anuphan, sans-serif`;
                ctx.fillStyle = '#fff';
                ctx.textAlign = 'right';
                ctx.textBaseline = 'middle';
                let text = name;
                while (text.length > 2 && ctx.measureText(text + '…').width > mid * .62) text = text.slice(0, -1);
                ctx.fillText(text === name ? name : text + '…', mid - 46, 0);
                ctx.restore();
            });
        },

        // ── จับเวลาพูด ──
        async startTimer(minutes) {
            const seconds = Math.round(Number(minutes) * 60);
            if (!(seconds >= 10 && seconds <= 10800)) { this.actError = 'ตั้งเวลาได้ตั้งแต่ 1 ถึง 180 นาที'; return; }
            if (await this.act('timer_start', { seconds, who: Number(this.timerWho) || null })) { this.modal = ''; this.timerWho = ''; }
        },
        timeFor(p) { this.menuFor = null; this.timerWho = String(p.pid); this.openActivities('timer'); },
        syncTimer() {
            if (!this.state.timer) { clearInterval(ticker); ticker = null; this.timerText = this.timerLevel = ''; return; }
            ticker ??= setInterval(() => this.tickTimer(), 250);
            this.tickTimer();
        },
        tickTimer() {
            const t = this.state.timer;
            if (!t) return;
            const ms = t.left ?? t.ends - this.serverNow();
            // ปัดขึ้น: ขึ้น 0:00 พอดีกับเสียงหมดเวลา · เลยเวลาแล้วนับเพิ่มให้เห็นว่าเกินไปเท่าไร
            const s = ms > 0 ? Math.ceil(ms / 1000) : Math.floor(-ms / 1000);
            this.timerText = (ms > 0 ? '' : '+') + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
            this.timerLevel = ms <= 0 ? 'over' : ms <= 30000 ? 'soon' : '';
            if (ms > 0) { if (rang === t.seq) rang = 0; return; }
            if (rang === t.seq || t.left !== null) return;
            rang = t.seq;
            // เข้าห้องมาหลังหมดเวลาไปแล้ว ไม่ต้องดังซ้ำ
            if (ms < -3000) return;
            this.toast(t.who ? `หมดเวลาของ ${t.who} แล้ว` : 'หมดเวลาแล้ว', 6000);
            if (!this.quiet) chime('time');
        },

        // ── เตือนก่อนเริ่มประชุม (หน้าก่อนเข้าห้อง) ──
        async remindMe() {
            if (this.actBusy) return;
            this.actBusy = true;
            try { await api('/remind', {}); this.boot.remind = true; } catch (e) { this.lobbyError = e.message; }
            this.actBusy = false;
        },
    };
}
