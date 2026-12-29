/**
 * เฝ้ารอเงินเข้าในหน้าบิลเติมเงิน (Alpine)
 *
 * เงินเข้าแล้ว = เปลี่ยนเป็นหน้าสำเร็จทันที แม้ลูกค้ากำลังเลือกรูปสลิปอยู่ (ไม่ต้องแนบแล้ว)
 * กด "โอนแล้ว" = เช็คถี่ขึ้น · ครบ 90 วินาทียังไม่เข้า = เปิดช่องแนบสลิปให้เอง ไม่ปล่อยให้รอลอย ๆ
 *
 * o.url      ที่อยู่เช็คสถานะ
 * o.id       รหัสรายการ (จำว่ากด "โอนแล้ว" ไว้ในแท็บนี้ รีโหลดแล้วไม่เริ่มนับใหม่)
 * o.expires  เวลาหมดอายุ ISO หรือ null
 * o.slip     บิลนี้แนบสลิปแล้ว
 * o.decided  สลิปมีผลตรวจแล้ว รอแอดมินอยู่ (เงินยังเข้าเองได้ถ้าธนาคารแจ้งช้า)
 */
window.nvmTopupWatch = function (o) {
    'use strict';

    const LATE_SECONDS = 90;
    const KEY = 'nvm-topup-sent:' + o.id;
    const memory = {
        get() { try { return Number(sessionStorage.getItem(KEY)) || 0; } catch (e) { return 0; } },
        set(v) { try { v ? sessionStorage.setItem(KEY, v) : sessionStorage.removeItem(KEY); } catch (e) { /* โหมดส่วนตัว */ } },
    };

    return {
        left: null,
        phase: 'idle', // idle | checking | late
        sentAt: 0,
        busy: false,
        stopped: false,
        rounds: 0,
        clockTimer: null,
        pollTimer: null,
        onSeen: null,

        get clock() {
            const m = Math.floor(this.left / 60), s = this.left % 60;
            return m >= 60 ? Math.floor(m / 60) + ' ชม. ' + (m % 60) + ' นาที' : m + ':' + String(s).padStart(2, '0') + ' นาที';
        },

        init() {
            this.sentAt = memory.get();
            this.tick();
            this.clockTimer = setInterval(() => this.tick(), 1000);
            // กลับมาจากแอปธนาคาร → เช็คทันที ไม่ต้องรอรอบถัดไป
            this.onSeen = () => { if (! document.hidden) this.check(); };
            document.addEventListener('visibilitychange', this.onSeen);
            this.next();
        },

        tick() {
            if (o.expires) this.left = Math.max(0, Math.round((new Date(o.expires).getTime() - Date.now()) / 1000));

            const before = this.phase;
            this.phase = ! this.sentAt ? 'idle' : (Date.now() - this.sentAt < LATE_SECONDS * 1000 ? 'checking' : 'late');
            if (this.phase === 'late' && before !== 'late') {
                this.$nextTick(() => { if (this.$refs.slip) this.$refs.slip.open = true; });
            }
        },

        sent() {
            this.sentAt = Date.now();
            memory.set(this.sentAt);
            this.tick();
            this.check();
            this.next();
        },

        next() {
            clearTimeout(this.pollTimer);
            if (this.stopped) return;
            const wait = o.decided ? 15000 : (this.phase === 'checking' ? 2500 : 5000);
            this.pollTimer = setTimeout(() => {
                // บิลสลิป: ผลตรวจอัตโนมัติไม่ควรเกิน ~3 นาที ส่วนที่รอแอดมินเฝ้าให้ 10 นาที (กลับมาเปิดแท็บยังเช็คอีกครั้ง)
                if (! document.hidden && o.slip && ++this.rounds > (o.decided ? 40 : 36)) return;
                this.check();
                this.next();
            }, wait);
        },

        check() {
            if (this.busy || this.stopped || document.hidden) return;
            this.busy = true;
            fetch(o.url, { headers: { Accept: 'application/json' }, cache: 'no-store' })
                .then((r) => r.json())
                .then((j) => { if (j.success && j.data) this.read(j.data); })
                .catch(() => { /* เน็ตหลุด: รอบหน้าลองใหม่ */ })
                .finally(() => { this.busy = false; });
        },

        read(d) {
            if (d.is_completed) return this.reload();

            // กำลังเลือกรูปสลิปอยู่ → อย่ารีโหลดทับ (ยกเว้นเงินเข้าแล้วข้างบน)
            const file = document.getElementById('ts-slip');
            if (file && file.files.length) return;

            if (d.is_expired || ['failed', 'cancelled'].includes(d.status) || (o.slip && ! o.decided && d.slip_check)) this.reload();
        },

        reload() {
            memory.set(0);
            this.destroy();
            window.location.reload();
        },

        destroy() {
            this.stopped = true;
            clearInterval(this.clockTimer);
            clearTimeout(this.pollTimer);
            document.removeEventListener('visibilitychange', this.onSeen);
        },
    };
};
