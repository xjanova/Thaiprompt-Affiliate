{{--
 | 📞 จอรับสายสอบถามของร้านบนหน้าเว็บ (2026-12-30) — วางครั้งเดียวผ่าน <x-seller.order-alert /> จึงมีทุกหน้าของร้าน
 |
 | ถาม GET /order-chat/shop-calls/listen?web=1 ทุก ~8 วินาที = รับสายเข้า + บอกระบบว่าร้านรับสายที่หน้าเว็บได้
 |   (เซิร์ฟเวอร์เปิดปุ่ม "โทรหาร้าน" ให้ลูกค้าเมื่อร้านเปิดหน้าเว็บอยู่หรือมีแอปที่รับสายได้)
 | หลายแท็บ: ทั้งเบราว์เซอร์ถามครั้งเดียวต่อรอบ (จดเวลาใน localStorage) แล้วส่งต่อให้แท็บอื่น · รับจากแท็บไหนก็ได้ แท็บอื่นเลิกดังเอง
 | เบราว์เซอร์รับสายไม่ได้ / เจ้าของไม่อนุญาตไมค์ = ไม่ถาม (ไม่หลอกลูกค้าว่าโทรได้)
 | ตัวจับเวลาอยู่ใน Web Worker — แท็บที่ถูกพับไว้ เบราว์เซอร์หน่วง setInterval ของหน้าเหลือนาทีละครั้ง
 --}}
@once
@auth
@if(app(\App\Services\OrderChat\OrderChatSettings::class)->shopCallsEnabled() && app(\App\Services\OrderChat\ShopCallReach::class)->ownsShop((int) auth()->id()))
@php
    $sscCfg = [
        'uid' => (int) auth()->id(),
        'base' => url('/order-chat/shop-calls'),
        'callsBase' => url('/order-chat/calls'),
        'listenMs' => (int) config('order_chat.shop_calls.listen_ms', 8000),
        'sound' => asset('sounds/incoming_call.wav'),
    ];
@endphp
@include('order-chat._rtc-script')
@include('order-chat._call-script')
<script>
    window.tpShopCallListener = function (cfg) {
        const KEY = 'tp_shop_call_' + cfg.uid;
        const TAB = Math.random().toString(36).slice(2);
        const ring = new Audio(cfg.sound);
        ring.loop = true;
        let channel = null;
        let titleTimer = null;
        let pageTitle = '';
        let asking = false;
        let micDenied = false;

        const lastAsk = () => { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { return {}; } };
        const markAsk = () => { try { localStorage.setItem(KEY, JSON.stringify({ at: Date.now(), tab: TAB })); } catch (e) { /* โหมดส่วนตัว: แต่ละแท็บถามเอง */ } };
        const toast = (message, type) => window.dispatchEvent(new CustomEvent('notify', { detail: { message, type } }));

        return Object.assign(window.orderCallMixin({
            callsBase: cfg.callsBase,
            iceUrl: (callId) => cfg.callsBase + '/' + callId + '/ice-servers',
            keepRingingOnMicError: true,
            leaveRinging: true,
            onCallClosed() {
                this.quiet();
                this.blockAsk = false;
            },
        }), {
            blockAsk: false,
            blocking: false,

            init() {
                if (!this.rtcOk) { return; }
                this.watchPageLeave();
                this.watchMic();
                if ('BroadcastChannel' in window) {
                    channel = new BroadcastChannel(KEY);
                    channel.onmessage = (e) => {
                        const msg = e.data || {};
                        if (msg.stop && this.callPhase === 'incoming' && !this.callBusy && this.call.id === msg.stop) { this.cleanupCall(); }
                        if (msg.call && document.visibilityState === 'visible') { this.receive(msg.call, false); }
                    };
                }
                // เลิกดังทันทีที่แท็บนี้รับ/ปฏิเสธ/สายจบ แล้วบอกแท็บอื่นด้วย (แท็บที่พับไว้เช็คเองได้ช้า)
                this.$watch('callPhase', (phase) => {
                    if (phase === 'incoming') { this.ringId = this.call.id; return; }
                    this.quiet();
                    if (this.ringId && channel) { channel.postMessage({ stop: this.ringId }); }
                    this.ringId = null;
                });
                this.$watch('error', (text) => { if (text && !this.call) { toast(text, 'error'); this.error = ''; } });
                document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { this.ask(true); } });
                document.addEventListener('pointerdown', () => { if (this.callPhase === 'incoming' && this.ringing && ring.paused) { ring.play().catch(() => {}); } }, { passive: true });
                this.ask(false);
                this.every(cfg.listenMs, () => { if (this.call) { this.pollCall(); } else { this.ask(false); } });
            },

            every(ms, fn) {
                try {
                    const url = URL.createObjectURL(new Blob(['setInterval(function(){postMessage(1)},' + Number(ms) + ')'], { type: 'text/javascript' }));
                    const worker = new Worker(url);
                    worker.onmessage = fn;
                    worker.onerror = () => { worker.terminate(); setInterval(fn, ms); };
                } catch (e) {
                    setInterval(fn, ms);
                }
            },

            watchMic() {
                if (!navigator.permissions || !navigator.permissions.query) { return; }
                navigator.permissions.query({ name: 'microphone' }).then((state) => {
                    micDenied = state.state === 'denied';
                    state.onchange = () => { micDenied = state.state === 'denied'; };
                }).catch(() => { /* เบราว์เซอร์ไม่บอก: ให้ตอนกดรับสายเป็นคนถาม */ });
            },

            /** ถามสายเข้า (แท็บอื่นเพิ่งถามไป = ข้ามรอบนี้ แท็บนั้นจะส่งต่อให้เอง) */
            async ask(now) {
                if (asking || this.call || micDenied) { return; }
                const last = lastAsk();
                if (!now && last.tab !== TAB && Date.now() - (last.at || 0) < cfg.listenMs * 0.9) { return; }
                asking = true;
                markAsk();
                const r = await window.orderCallApi('GET', cfg.base + '/listen?web=1');
                asking = false;
                if (r.ok && r.data) {
                    if (channel) { channel.postMessage({ call: r.data }); }
                    this.receive(r.data, true);
                }
            },

            receive(call, sound) {
                if (this.call || !call) { return; }
                this.blockAsk = false;
                this.handleActiveCall(call);
                if (this.callPhase !== 'incoming') { return; }
                pageTitle = pageTitle || document.title;
                let on = false;
                clearInterval(titleTimer);
                titleTimer = setInterval(() => { on = !on; document.title = on ? '📞 ลูกค้าโทรมา' : pageTitle; }, 1000);
                if (sound) {
                    this.ringing = true;
                    ring.currentTime = 0;
                    ring.play().catch(() => { /* ยังไม่เคยแตะหน้านี้ เบราว์เซอร์ห้ามเล่นเสียง — ดังเมื่อแตะหน้าจอ */ });
                }
            },

            ringing: false,
            ringId: null,

            quiet() {
                this.ringing = false;
                ring.pause();
                clearInterval(titleTimer);
                if (pageTitle) { document.title = pageTitle; pageTitle = ''; }
            },

            async blockCaller() {
                if (!this.call || this.blocking) { return; }
                this.blocking = true;
                const r = await window.orderCallApi('POST', cfg.base + '/calls/' + this.call.id + '/block');
                this.blocking = false;
                if (r.ok) { this.cleanupCall(); }
                toast(r.message, r.ok ? 'success' : 'error');
            },
        });
    };
</script>
<div x-data="tpShopCallListener(@js($sscCfg))" data-shop-call-listener>
    <template x-teleport="body">
        <div>@include('order-chat._call-screens', ['callNoun' => 'สอบถาม', 'callBlock' => true])</div>
    </template>
</div>
@endif
@endauth
@endonce
