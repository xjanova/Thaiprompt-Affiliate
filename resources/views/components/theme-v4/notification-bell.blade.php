{{--
 | กระดิ่งแจ้งเตือน (Topbar V4) — ใช้ได้ทั้งแอดมิน / ร้านค้า / ผู้ใช้
 | ดึงจาก {prefix}.notifications.unread (ยังไม่อ่านล่าสุด 10 รายการ + จำนวนทั้งหมด)
 | กดรายการ = ทำเครื่องหมายอ่านแล้วไปที่ลิงก์ของรายการนั้น · "อ่านทั้งหมด" = {prefix}.notifications.read-all
 | อัปเดตอัตโนมัติทุก 30 วินาที (หยุดเมื่อแท็บถูกซ่อน) เมื่อเปิดรายการ และเมื่อกดย้อนกลับมาหน้าเดิม
 | หลังบ้าน: คำตอบมี work_counts → อัปเดตทุกที่ที่มี data-work-count (เมนู/แดชบอร์ด) + ส่ง event tp-work-counts
 |
 | @props prefix: admin | seller | user (ไม่ส่ง = ดูจาก route ปัจจุบัน)
 --}}
@props(['prefix' => null])
@php
    $routeName = request()->route() ? (string) request()->route()->getName() : '';
    $bellPrefix = $prefix ?: (str_starts_with($routeName, 'seller.') ? 'seller' : (str_starts_with($routeName, 'user.') ? 'user' : 'admin'));

    $has = fn (string $name) => \Illuminate\Support\Facades\Route::has("{$bellPrefix}.notifications.{$name}");
    $bellOk = auth()->check() && $has('unread') && $has('read-all');

    // แอดมิน: หน้า notifications.index คือหน้าจัดการการแจ้งเตือนทั้งระบบ — ใช้เป็นลิงก์ "ดูทั้งหมด" ได้เหมือนกัน
    $bellAllUrl = $has('index') ? route("{$bellPrefix}.notifications.index") : null;
    $bellConfig = $bellOk ? [
        'unreadUrl' => route("{$bellPrefix}.notifications.unread"),
        'readAllUrl' => route("{$bellPrefix}.notifications.read-all"),
        // ใส่ __ID__ แล้วแทนด้วย id จริงฝั่ง JS (กัน route() ต้องการพารามิเตอร์ตอน render)
        'readUrl' => $has('read') ? route("{$bellPrefix}.notifications.read", ['id' => '__ID__']) : null,
    ] : null;
@endphp

@if($bellOk)
<div x-data="tpBell(@js($bellConfig))" @click.outside="open = false" @keydown.escape.window="open = false"
     style="position:relative;">
    <button type="button" class="tp-icon-btn" style="position:relative;" @click="toggle()"
            :aria-expanded="open.toString()" aria-haspopup="true"
            :aria-label="count > 0 ? 'การแจ้งเตือน ' + count + ' รายการที่ยังไม่ได้อ่าน' : 'การแจ้งเตือน'"
            title="การแจ้งเตือน">
        <i class="fas fa-bell"></i>
        <span x-show="count > 0" x-cloak x-text="count > 99 ? '99+' : count"
              class="tp-num grid"
              style="position:absolute; top:-5px; right:-5px; min-width:18px; height:18px; padding:0 4px; place-items:center; border-radius:9px; background:linear-gradient(135deg,#e0972e,#d9534f); color:#fff; font-size:10px; font-weight:700;"></span>
    </button>

    <div x-show="open" x-cloak x-transition.origin.top.right class="tp-card" role="menu"
         style="position:absolute; right:0; top:calc(100% + 8px); width:min(360px, calc(100vw - 24px)); padding:0; z-index:60; overflow:hidden;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; padding:12px 14px; border-bottom:1px solid color-mix(in srgb, var(--ink2) 14%, transparent);">
            <div style="font-weight:800; font-size:14px; color:var(--ink);">การแจ้งเตือน</div>
            <button type="button" x-show="count > 0" x-cloak @click="markAll()" :disabled="busy"
                    style="background:transparent; border:0; cursor:pointer; font-family:inherit; font-size:12px; font-weight:700; color:var(--deep1);">
                อ่านทั้งหมด
            </button>
        </div>

        <div style="max-height:min(420px, 60vh); overflow-y:auto;">
            <template x-if="loading && items.length === 0">
                <div class="tp-muted" style="padding:28px 14px; text-align:center; font-size:13px;">กำลังโหลด…</div>
            </template>
            <template x-if="failed && items.length === 0">
                <div class="tp-muted" style="padding:28px 14px; text-align:center; font-size:13px;">โหลดการแจ้งเตือนไม่สำเร็จ กรุณาลองใหม่อีกครั้ง</div>
            </template>
            <template x-if="!loading && !failed && items.length === 0">
                <div class="tp-muted" style="padding:28px 14px; text-align:center; font-size:13px;">ไม่มีการแจ้งเตือนใหม่</div>
            </template>

            <template x-for="n in items" :key="n.id">
                <a :href="n.action_url || '#'" @click="open_(n, $event)"
                   style="display:flex; gap:10px; padding:11px 14px; text-decoration:none; color:inherit; border-bottom:1px solid color-mix(in srgb, var(--ink2) 10%, transparent);"
                   :style="n.is_read ? '' : 'background:color-mix(in srgb, var(--accent1) 10%, transparent);'">
                    <span style="font-size:20px; line-height:1.3; flex:none;" x-text="n.icon || '🔔'"></span>
                    <span style="min-width:0; flex:1;">
                        <span style="display:flex; gap:6px; align-items:center;">
                            <span style="font-weight:700; font-size:13px; color:var(--ink); overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" x-text="n.title"></span>
                            <span x-show="n.is_important" x-cloak class="tp-pill tp-pill-soft" style="flex:none; font-size:10px;">สำคัญ</span>
                        </span>
                        <span style="display:block; font-size:12px; color:var(--ink2); line-height:1.5; margin-top:2px; overflow-wrap:anywhere;" x-text="n.message"></span>
                        <span style="display:block; font-size:11px; color:var(--ink2); opacity:.8; margin-top:3px;" x-text="ago(n.created_at)"></span>
                    </span>
                </a>
            </template>
        </div>

        @if($bellAllUrl)
        <a href="{{ $bellAllUrl }}" style="display:block; text-align:center; padding:11px 14px; font-size:12.5px; font-weight:700; color:var(--deep1); text-decoration:none; border-top:1px solid color-mix(in srgb, var(--ink2) 14%, transparent);">
            ดูการแจ้งเตือนทั้งหมด
        </a>
        @endif
    </div>
</div>

@once
<script>
    // กระดิ่งแจ้งเตือน — ลงทะเบียนครั้งเดียวต่อหน้า (Alpine.data ต้องมาก่อน Alpine เริ่มทำงาน)
    document.addEventListener('alpine:init', function () {
        window.Alpine.data('tpBell', function (cfg) {
            return {
                open: false, loading: false, failed: false, busy: false,
                items: [], count: 0, timer: null,

                init() {
                    this.load();
                    // โพลทุก 30 วินาที เฉพาะตอนแท็บมองเห็นอยู่ (ไม่ยิงเปล่าตอนแท็บพื้นหลัง)
                    this.timer = setInterval(() => { if (!document.hidden) this.load(true); }, 30000);
                    document.addEventListener('visibilitychange', () => { if (!document.hidden) this.load(true); });
                    // กดย้อนกลับ = เบราว์เซอร์คืนหน้าเดิมจากหน่วยความจำ ตัวเลขเป็นของก่อนเคลียร์งาน
                    window.addEventListener('pageshow', (e) => { if (e.persisted) this.load(true); });
                },

                csrf() {
                    var m = document.querySelector('meta[name="csrf-token"]');
                    return m ? m.content : '';
                },

                async load(silent) {
                    if (!silent) this.loading = true;
                    try {
                        var r = await fetch(cfg.unreadUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                        if (!r.ok) throw new Error('HTTP ' + r.status);
                        var d = await r.json();
                        // รับเฉพาะลิงก์ http(s) หรือ path ในเว็บ — กัน javascript: จากข้อความแจ้งเตือนที่ใครสร้างก็ตาม
                    this.items = (Array.isArray(d.notifications) ? d.notifications : []).map(function (n) {
                        n.action_url = /^(https?:\/\/|\/(?!\/))/i.test(String(n.action_url || '')) ? n.action_url : null;
                        return n;
                    });
                        this.count = Number(d.unread_count) || 0;
                        this.failed = false;
                        this.showWork(d.work_counts);
                    } catch (e) {
                        // โพลเงียบๆ ล้มก็ไม่รบกวนผู้ใช้ — แสดงข้อความผิดพลาดเฉพาะตอนผู้ใช้เปิดรายการเอง
                        if (!silent) this.failed = true;
                    }
                    this.loading = false;
                },

                // จำนวนงานค้างของหลังบ้าน: data-work-count="kyc" = คิวเดียว · "*" = รวมทุกคิว
                showWork(counts) {
                    if (!counts || !Object.keys(counts).length) return;
                    var total = Object.values(counts).reduce(function (a, b) { return a + Number(b || 0); }, 0);
                    document.querySelectorAll('[data-work-count]').forEach(function (el) {
                        var key = el.dataset.workCount;
                        var n = key === '*' ? total : counts[key];
                        if (n === undefined) return;
                        el.textContent = Number(n).toLocaleString('en-US');
                        if (el.classList.contains('tp-count')) el.hidden = !(n > 0);
                    });
                    window.dispatchEvent(new CustomEvent('tp-work-counts', { detail: counts }));
                },

                toggle() {
                    this.open = !this.open;
                    if (this.open) this.load();
                },

                post(url) {
                    return fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': this.csrf(), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                },

                // กดรายการ: ทำเครื่องหมายอ่านก่อนแล้วค่อยไปต่อ (ไม่มีลิงก์ = แค่ทำเครื่องหมายอ่าน)
                async open_(n, ev) {
                    if (!n.action_url) ev.preventDefault();
                    if (n.is_read || !cfg.readUrl) return;
                    ev.preventDefault();
                    try { await this.post(cfg.readUrl.replace('__ID__', encodeURIComponent(n.id))); } catch (e) { /* ไปต่อได้ แม้ทำเครื่องหมายอ่านไม่สำเร็จ */ }
                    n.is_read = true;
                    this.count = Math.max(0, this.count - 1);
                    if (n.action_url) window.location.href = n.action_url; else this.load(true);
                },

                async markAll() {
                    if (this.busy) return;
                    this.busy = true;
                    try {
                        var r = await this.post(cfg.readAllUrl);
                        if (r.ok) { this.items = []; this.count = 0; }
                    } catch (e) { /* คงรายการเดิมไว้ให้ลองกดใหม่ */ }
                    this.busy = false;
                },

                ago(iso) {
                    var t = new Date(iso).getTime();
                    if (!t) return '';
                    var s = Math.max(0, Math.floor((Date.now() - t) / 1000));
                    if (s < 60) return 'เมื่อสักครู่';
                    if (s < 3600) return Math.floor(s / 60) + ' นาทีที่แล้ว';
                    if (s < 86400) return Math.floor(s / 3600) + ' ชั่วโมงที่แล้ว';
                    if (s < 604800) return Math.floor(s / 86400) + ' วันที่แล้ว';
                    return new Date(t).toLocaleDateString('th-TH', { year: 'numeric', month: 'short', day: 'numeric' });
                }
            };
        });
    });
</script>
@endonce
@endif
