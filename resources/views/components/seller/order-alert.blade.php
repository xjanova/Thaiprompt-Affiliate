{{--
 | 🔔 เสียงเตือนร้านบนเว็บ (ออเดอร์ใหม่ / ไรเดอร์ใกล้ถึง / ไรเดอร์ถึงแล้ว) — ตัวเดียวใช้ทุกหน้าของร้านค้าและร้านอาหาร
 | วางใน @push('scripts') ของ layouts.seller-v4, layouts.seller-nova และหน้า taladsod/seller-*
 |
 | ถาม GET taladsod.seller.order-alerts ทุก 20 วินาที (เมื่อเปิดหน้าดูอยู่ หรือเปิดเสียงไว้) → เล่นคลิปน้องพร้อมซ้ำจนกว่า
 | ร้านจะเปิดหน้าออเดอร์หรือรับออเดอร์ · ร้านปิดอยู่ = เซิร์ฟเวอร์ไม่ส่งรายการ = เงียบ
 | เบราว์เซอร์ห้ามเล่นเสียงก่อนผู้ใช้แตะหน้าจอ → ต้องกด "เปิดเสียงแจ้งเตือน" ครั้งแรก (จำไว้ในเครื่อง)
 --}}
@once
@auth
@php
    $soaClips = ['new_order' => 'np_seller_new_order.wav', 'rider_near' => 'np_seller_rider_near.wav', 'rider_arrived' => 'np_seller_rider_arrived.wav'];
    $soaCfg = [
        'uid' => (int) auth()->id(),
        'url' => route('taladsod.seller.order-alerts'),
        'sounds' => array_map(fn ($file) => asset('sounds/'.$file), $soaClips),
        // หน้ารายการออเดอร์ = ร้านเห็นออเดอร์แล้ว → หยุดเสียงของฝั่งนั้น
        'list' => request()->routeIs('seller.orders.index', 'seller.orders.pending-shipping') ? 'shop' : (request()->routeIs('taladsod.seller.orders') ? 'food' : ''),
        'listUrls' => ['shop' => route('seller.orders.index'), 'food' => route('taladsod.seller.orders')],
    ];
@endphp
<script>
    window.tpSellerOrderAlert = function (cfg) {
        const KEY = 'tp_seller_alert_' + cfg.uid;
        const POLL_MS = 20000;
        const REPEAT_MS = 9000;
        const WEEK_MS = 7 * 24 * 3600 * 1000;
        const audio = new Audio();
        let memory = {};
        let pollTimer = null;
        let playing = false;

        // จำในเครื่อง (ทุกแท็บใช้ร่วมกัน) — เปิดโหมดส่วนตัวแล้วเขียนไม่ได้ก็ยังใช้ได้ในหน้านี้
        const read = () => { try { return JSON.parse(localStorage.getItem(KEY)) || memory; } catch (e) { return memory; } };
        const write = (patch) => {
            memory = Object.assign({}, read(), patch);
            try { localStorage.setItem(KEY, JSON.stringify(memory)); } catch (e) { /* ใช้ค่าในหน้านี้แทน */ }
        };

        return {
            on: false, blocked: false, loggedOut: false, alerts: [], seen: {},

            init() {
                this.sync();
                this.poll();
                setInterval(() => this.ring(), REPEAT_MS);
                window.addEventListener('storage', (e) => { if (e.key === KEY) { this.sync(); } });
                document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { this.poll(); } });
                document.addEventListener('pointerdown', () => {
                    if (cfg.list) { this.see(this.waiting.filter((a) => a.source === cfg.list)); }
                    if (this.blocked) { this.blocked = false; this.ring(); }
                }, { passive: true });
            },

            sync() {
                const saved = read();
                const now = Date.now();
                this.on = !!saved.on;
                this.seen = Object.fromEntries(Object.entries(saved.seen || {}).filter(([, at]) => now - at < WEEK_MS));
            },

            /** เรื่องที่ร้านยังไม่ได้เปิดดู: ไรเดอร์ถึงแล้ว > ออเดอร์ใหม่ > ไรเดอร์ใกล้ถึง */
            get waiting() {
                const order = { rider_arrived: 0, new_order: 1, rider_near: 2 };
                return this.alerts.filter((a) => !this.seen[a.key]).sort((a, b) => order[a.kind] - order[b.kind]);
            },
            get first() { return this.waiting[0] || null; },
            get title() {
                if (!this.first) { return ''; }
                const same = this.waiting.filter((a) => a.kind === this.first.kind);
                if (this.first.kind === 'new_order') { return 'มีออเดอร์ใหม่ ' + same.length + ' รายการ'; }
                return (this.first.kind === 'rider_arrived' ? 'ไรเดอร์มาถึงร้านแล้ว' : 'ไรเดอร์ใกล้ถึงร้านแล้ว') + ' ออเดอร์ #' + this.first.order_number;
            },
            get href() {
                if (!this.first) { return cfg.listUrls.shop; }
                const same = this.waiting.filter((a) => a.kind === this.first.kind && a.source === this.first.source);
                return same.length > 1 ? cfg.listUrls[this.first.source] : this.first.url;
            },

            see(rows) {
                if (!rows.length) { return; }
                this.sync();
                rows.forEach((a) => { this.seen[a.key] = Date.now(); });
                this.seen = Object.assign({}, this.seen);
                write({ seen: this.seen });
                if (!this.first) { audio.pause(); }
            },

            openOrders() {
                const target = this.first;
                if (target) { this.see(this.waiting.filter((a) => a.kind === target.kind && a.source === target.source)); }
            },

            async poll() {
                clearTimeout(pollTimer);
                if (this.loggedOut) { return; }
                if (document.visibilityState === 'visible' || this.on) {
                    try {
                        const res = await fetch(cfg.url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                        if (res.status === 401) { this.loggedOut = true; this.alerts = []; audio.pause(); return; }
                        const body = res.ok ? await res.json() : null;
                        if (body && body.success) { this.receive(body.data.alerts || []); }
                    } catch (e) { /* เน็ตหลุด: คงรายการเดิมไว้ แล้วถามใหม่รอบหน้า */ }
                }
                clearTimeout(pollTimer);
                pollTimer = setTimeout(() => this.poll(), POLL_MS);
            },

            receive(rows) {
                const firstTime = !this.received;
                this.received = true;
                this.alerts = rows;
                // เปิดหน้าของออเดอร์นั้น หรือกดเข้าหน้ารายการเอง = เห็นแล้ว (หน้าที่รีเฟรชตัวเองไม่นับ ต้องแตะหน้าจอก่อน)
                const nav = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0]) || {};
                if (firstTime && nav.type !== 'reload' && document.visibilityState === 'visible') {
                    this.see(this.waiting.filter((a) => a.source === cfg.list || new URL(a.url, location.href).pathname === location.pathname));
                }
                if (this.first) { this.ring(); } else { audio.pause(); }
            },

            async ring() {
                if (!this.on || !this.first || playing || this.blocked) { return; }
                // หลายแท็บเปิดพร้อมกัน: แท็บอื่นเพิ่งดังไป = ข้ามรอบนี้
                if (Date.now() - (read().last || 0) < REPEAT_MS - 2000) { return; }
                const target = this.first;
                playing = true;
                write({ last: Date.now() });
                try {
                    audio.src = cfg.sounds[target.kind];
                    await audio.play();
                    // "ใกล้ถึง" บอกครั้งเดียวพอ · ออเดอร์ใหม่กับไรเดอร์ถึงแล้ว ดังซ้ำจนกว่าจะเปิดดู
                    if (target.kind === 'rider_near') { this.see([target]); }
                } catch (e) {
                    write({ last: 0 });
                    if (e && e.name === 'NotAllowedError') { this.blocked = true; }
                }
                playing = false;
            },

            async toggle() {
                this.sync();
                if (this.on && !this.blocked) {
                    this.on = false;
                    audio.pause();
                    write({ on: false });
                    return;
                }
                this.on = true;
                this.blocked = false;
                write({ on: true, last: Date.now() });
                try {
                    audio.src = cfg.sounds.new_order;
                    await audio.play();
                    window.dispatchEvent(new CustomEvent('notify', { detail: { message: 'เปิดเสียงแล้ว เปิดหน้านี้ค้างไว้เพื่อฟังเสียงเตือน', type: 'success' } }));
                } catch (e) {
                    this.blocked = true;
                    window.dispatchEvent(new CustomEvent('notify', { detail: { message: 'เบราว์เซอร์ไม่ยอมให้เล่นเสียง กรุณาอนุญาตเสียงของเว็บนี้แล้วลองใหม่', type: 'error' } }));
                }
            }
        };
    };
</script>
{{-- 📞 (2026-12-30) สายที่ลูกค้าโทรสอบถามร้าน — วางตรงนี้จึงรับสายได้จากทุกหน้าของร้าน --}}
<x-seller.shop-call />
{{-- ยกพ้นแถบล่างมือถือ (--nvm-tabbar-space) และแถบปุ่มบันทึกที่ตรึงชิดล่างของบางหน้า --}}
<div x-data="tpSellerOrderAlert(@js($soaCfg))" x-cloak data-seller-order-alert style="bottom:calc(84px + var(--nvm-tabbar-space, 0px));"
     class="pointer-events-none fixed left-3 z-40 flex max-w-sm flex-col items-start gap-2 text-gray-900 dark:text-gray-100">
    <a x-show="first" :href="href" x-on:click="openOrders()" role="alert"
       class="pointer-events-auto flex min-h-[44px] items-center gap-3 rounded-xl border border-amber-500 bg-white px-4 py-3 shadow-lg dark:bg-gray-800">
        <span class="text-2xl animate-pulse" aria-hidden="true">🔔</span>
        <span class="min-w-0">
            <span class="block text-sm font-bold" x-text="title"></span>
            <span class="block text-xs opacity-70">แตะเพื่อดูออเดอร์</span>
        </span>
    </a>
    <button type="button" x-show="! loggedOut && (! on || blocked)" x-on:click="toggle()"
            class="pointer-events-auto min-h-[44px] rounded-xl border border-gray-200 bg-white px-4 py-2 text-sm font-bold shadow-lg dark:border-gray-700 dark:bg-gray-800">🔔 เปิดเสียงแจ้งเตือน</button>
    <button type="button" x-show="! loggedOut && on && ! blocked" x-on:click="toggle()" title="ปิดเสียงแจ้งเตือน" aria-label="ปิดเสียงแจ้งเตือน"
            class="pointer-events-auto h-11 w-11 rounded-full border border-gray-200 bg-white text-lg shadow-lg dark:border-gray-700 dark:bg-gray-800">🔊</button>
    <a x-show="loggedOut" href="{{ route('login') }}"
       class="pointer-events-auto rounded-xl border border-red-500 bg-white px-4 py-3 text-sm font-bold shadow-lg dark:bg-gray-800">ออกจากระบบแล้ว เสียงเตือนหยุดทำงาน แตะเพื่อเข้าสู่ระบบ</a>
</div>
@endauth
@endonce
