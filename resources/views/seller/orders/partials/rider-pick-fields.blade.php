{{--
 | เลือกวิธีเรียกไรเดอร์ (2026-12-19)
 | เจ้าของ: "การเรียกไรเดอร์ร้านต้องเลือกไรเดอร์ได้ เห็นคะแนนไรเดอร์ หรือจะเลือกยิงไปหาไรเดอร์ที่ใกล้ฉันทั้งหมดก็ได้ ที่รับงานได้คือยังว่าง"
 |
 | ใช้ภายในฟอร์ม request_rider (หน้าออเดอร์ + การ์ดในรายการ)
 |   $order   = ออเดอร์
 |   $compact = true → แบบย่อ (การ์ดในหน้ารายการ)
 |
 | ส่งไปกับฟอร์ม: rider_pick = nearby | rider · pick_rider_id
 | ไรเดอร์ที่เลือกได้สิทธิ์รับก่อนช่วงสั้นๆ (lock_seconds) ไม่รับ/ไม่ว่าง → ระบบยิงหาไรเดอร์ว่างใกล้ร้านทุกคนต่ออัตโนมัติ
 |
 | ⏱️ (2026-12-23) แต่ละคนบอกเวลาถึงร้านโดยประมาณ (eta_to_pickup_minutes) · ป้าย "ใกล้ที่สุด" (is_nearest)
 |   · เตือนเมื่อตำแหน่งเก่าเกิน 5 นาที (location_age_minutes) · คนโปรดที่ติดงานบอกว่าจะว่างเมื่อไหร่ (free_in_minutes)
 |   รายชื่อโหลดใหม่ทุกครั้งที่กดเปิด + ทุก 30 วินาทีระหว่างเปิดดู + มีปุ่มอัปเดต
 --}}
@php
    $compact = $compact ?? false;
    // ตลาดไทยพร้อมส่ง URL ของตัวเองมา (taladsod.seller.*) · ร้านค้าใช้ค่าเดิม
    $pickUrl = $pickUrl ?? route('seller.orders.rider-candidates', $order->id);
    $favUrl = $favUrl ?? route('seller.riders.favorite', ['riderId' => '__ID__']);
    $banUrl = $banUrl ?? route('seller.riders.ban', ['riderId' => '__ID__']);
    // 💛 ลูกค้าล็อกไรเดอร์คนโปรดไว้และเขาว่างอยู่ → ร้านเลือกเองไม่ได้ (ซ่อนตัวเลือก ส่ง nearby = ระบบส่งให้คนที่ลูกค้าล็อกก่อน)
    $customerLock = app(\App\Services\Rider\CustomerRiderLockService::class)->presentFor($order, 'store');
@endphp
<x-gifts.cosmetic-assets />{{-- 🏅 สีชื่อ/ป้ายเกียรติยศของไรเดอร์ --}}

@include('seller.orders.partials.rider-customer-lock-banner', ['lock' => $customerLock])

@if($customerLock['pick_disabled'] ?? false)
    <input type="hidden" name="rider_pick" value="nearby">
@else
<div x-data="riderPicker({ url: @js($pickUrl), favUrl: @js($favUrl), banUrl: @js($banUrl), token: @js(csrf_token()) })"
     class="flex flex-col gap-2 {{ $compact ? 'text-xs' : 'text-sm' }}" style="margin-bottom:8px;">
    <input type="hidden" name="rider_pick" :value="mode">
    <input type="hidden" name="pick_rider_id" :value="mode === 'rider' && picked ? picked.id : ''">

    <span class="sv4-label" style="margin:0;">🛵 วิธีเรียกไรเดอร์</span>
    <div class="grid grid-cols-2 gap-2">
        <button type="button" @click="mode = 'nearby'"
                class="rounded-xl border px-3 py-2 text-left transition"
                :class="mode === 'nearby' ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-900/30' : 'border-gray-200 dark:border-gray-700'">
            <div class="font-bold">📡 ทุกคนที่ว่างใกล้ร้าน</div>
            <div style="color:var(--ink2); font-size:11px;">ใครกดรับก่อนได้งาน เร็วที่สุด</div>
        </button>
        <button type="button" @click="open()"
                class="rounded-xl border px-3 py-2 text-left transition"
                :class="mode === 'rider' ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-900/30' : 'border-gray-200 dark:border-gray-700'">
            <div class="font-bold">⭐ เลือกไรเดอร์เอง</div>
            <div style="color:var(--ink2); font-size:11px;">ดูคะแนนแล้วเลือกคนที่ไว้ใจ</div>
        </button>
    </div>

    <div x-show="mode === 'rider'" x-cloak class="flex flex-col gap-2">
        <div class="flex items-center justify-between gap-2">
            <span style="color:var(--ink2); font-size:11.5px;">ระยะและเวลาเป็นค่าประมาณ</span>
            <button type="button" @click="load(true)" :disabled="busy"
                    class="inline-flex min-h-[36px] items-center gap-1 rounded-lg border border-gray-200 px-3 py-1 text-xs font-bold hover:bg-gray-50 disabled:opacity-60 dark:border-gray-700 dark:hover:bg-gray-800"
                    x-text="busy ? 'กำลังอัปเดต…' : '🔄 อัปเดตรายชื่อ'"></button>
        </div>
        <template x-if="lostPick">
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-200" x-text="lostPick"></div>
        </template>
        <template x-if="loading">
            <div class="animate-pulse rounded-xl border border-gray-200 p-3 dark:border-gray-700" style="color:var(--ink2);">กำลังหาไรเดอร์ใกล้ร้าน…</div>
        </template>
        <template x-if="error">
            <div class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-rose-700 dark:border-rose-800 dark:bg-rose-900/30 dark:text-rose-300" x-text="error"></div>
        </template>
        <template x-if="!loading && !error && riders.length === 0">
            <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-700" style="color:var(--ink2);">
                ตอนนี้ไม่มีไรเดอร์ว่างใกล้ร้าน — เลือก "ทุกคนที่ว่างใกล้ร้าน" ระบบจะขยายรัศมีหาให้อัตโนมัติ
            </div>
        </template>

        <div class="flex max-h-80 flex-col gap-2 overflow-y-auto pr-1">
            <template x-for="r in riders" :key="r.id">
                <div class="flex items-center gap-3 rounded-xl border p-2.5 transition"
                     :class="[
                        picked && picked.id === r.id ? 'border-emerald-500 ring-2 ring-emerald-500/30' : 'border-gray-200 dark:border-gray-700',
                        r.selectable ? 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800' : 'opacity-60'
                     ]"
                     @click="choose(r)">
                    <template x-if="r.photo_url">
                        <img :src="r.photo_url" alt="" class="h-11 w-11 flex-none rounded-full object-cover" loading="lazy">
                    </template>
                    <template x-if="!r.photo_url">
                        <div class="grid h-11 w-11 flex-none place-items-center rounded-full bg-gray-100 text-xl dark:bg-gray-800">🛵</div>
                    </template>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1 font-bold">
                            <x-gifts.alpine-name name="r.display_name" cosmetics="r.cosmetics" />
                            <span x-show="r.verified" title="ยืนยันตัวตนแล้ว">✅</span>
                            <span x-show="r.is_favorite" title="ไรเดอร์คนโปรด">💛</span>
                            <span x-show="r.is_nearest" class="flex-none rounded-full bg-emerald-600 px-2 py-0.5 text-white dark:bg-emerald-500" style="font-size:10.5px;">ใกล้ที่สุด</span>
                        </div>
                        <div class="flex flex-wrap gap-x-2" style="color:var(--ink2); font-size:11.5px;">
                            <span x-text="r.rating !== null ? ('⭐ ' + r.rating.toFixed(1) + ' (' + r.rating_count + ')') : '⭐ ยังไม่มีคะแนน'"></span>
                            <span x-text="'🏁 ' + r.completed_jobs + ' งาน'"></span>
                            <span x-text="'❤️ ' + r.hearts_total"></span>
                            <span x-show="r.distance_km !== null" x-text="'📍 ~' + r.distance_km + ' กม.'"></span>
                        </div>
                        <x-rider.delivery-stats expr="r.delivery_stats" />
                        <div class="font-bold text-emerald-700 dark:text-emerald-300" style="font-size:12px;"
                             x-show="r.eta_to_pickup_minutes" x-text="'⏱️ ถึงร้านประมาณ ' + r.eta_to_pickup_minutes + ' นาที'"></div>
                        <div class="font-bold text-amber-700 dark:text-amber-300" style="font-size:12px;"
                             x-show="r.free_in_minutes" x-text="'⏳ ว่างในประมาณ ' + r.free_in_minutes + ' นาที'"></div>
                        <div class="text-amber-700 dark:text-amber-300" style="font-size:11.5px;"
                             x-show="r.location_age_minutes !== null && r.location_age_minutes !== undefined && r.location_age_minutes >= {{ \App\Support\RiderEta::STALE_MINUTES }}"
                             x-text="'⚠️ ตำแหน่งเมื่อ ' + r.location_age_minutes + ' นาทีก่อน อาจไม่ตรงตอนนี้'"></div>
                        <div class="mt-0.5 flex flex-wrap items-center gap-1" style="font-size:11px;">
                            <span class="rounded-full px-2 py-0.5"
                                  :class="r.selectable ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400'"
                                  x-text="r.status_label"></span>
                            <template x-if="r.reputation">
                                <span class="rounded-full px-2 py-0.5"
                                      :class="{
                                        'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300': r.reputation.level === 'good',
                                        'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300': r.reputation.level === 'watch',
                                        'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300': r.reputation.level === 'risk',
                                      }"
                                      :title="reportText(r.reputation)"
                                      x-text="'🛡️ ' + r.reputation.score + ' · ถูกรายงาน ' + r.reputation.reports_total + ' ครั้ง'"></span>
                            </template>
                        </div>
                    </div>
                    <div class="flex flex-none flex-col gap-1">
                        <button type="button" class="rounded-lg px-2 py-1 text-xs hover:bg-amber-50 dark:hover:bg-amber-900/30"
                                :title="r.is_favorite ? 'เอาออกจากคนโปรด' : 'เพิ่มเป็นคนโปรด'"
                                @click.stop="toggleFavorite(r)" x-text="r.is_favorite ? '💛' : '🤍'"></button>
                        <button type="button" class="rounded-lg px-2 py-1 text-xs hover:bg-rose-50 dark:hover:bg-rose-900/30"
                                title="แบนไรเดอร์คนนี้ (จะไม่ได้รับงานของร้านคุณอีก)" @click.stop="ban(r)">🚫</button>
                    </div>
                </div>
            </template>
        </div>

        <div x-show="picked" x-cloak class="rounded-xl bg-emerald-50 p-2.5 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200" style="font-size:12px; line-height:1.55;">
            เลือก <b x-text="picked ? picked.display_name : ''"></b> แล้ว · ไรเดอร์คนนี้ได้สิทธิ์รับก่อน <span x-text="lockSeconds"></span> วินาที
            ถ้าไม่รับ/ไม่ว่าง ระบบจะแจ้งไรเดอร์ว่างใกล้ร้านทุกคนต่อให้ทันที
        </div>
        <div x-show="!picked && riders.length > 0" style="color:var(--ink2); font-size:11.5px;">แตะเลือกไรเดอร์ที่ "ว่าง พร้อมรับงาน" 1 คน</div>
    </div>
</div>
@endif

@once
    @push('scripts')
        <script>
            // หน้าต่างเลือกไรเดอร์ของร้าน — โหลดรายชื่อเมื่อกด "เลือกไรเดอร์เอง" และโหลดใหม่ทุก 30 วินาทีระหว่างที่ยังเปิดดูอยู่
            function riderPicker(cfg) {
                return {
                    mode: 'nearby',
                    loading: false,  // โหลดครั้งแรก (ยังไม่มีรายชื่อให้ดู)
                    busy: false,     // กำลังคุยกับเซิร์ฟเวอร์ (รวมรอบที่โหลดใหม่เงียบๆ)
                    loaded: false,
                    lostPick: '',
                    seq: 0,
                    timer: null,
                    error: null,
                    riders: [],
                    picked: null,
                    lockSeconds: 60,
                    init() {
                        this.timer = setInterval(() => {
                            // โหลดใหม่เฉพาะตอนที่ร้านเห็นรายชื่ออยู่จริง (แท็บเปิดอยู่ + กล่องไม่ถูกซ่อน)
                            if (this.mode === 'rider' && !document.hidden && this.$root.offsetParent !== null) this.load(true);
                        }, 30000);
                    },
                    destroy() { clearInterval(this.timer); },
                    open() {
                        this.mode = 'rider';
                        this.load(true);
                    },
                    // force = โหลดใหม่แม้มีรายชื่อแล้ว (คงรายชื่อเดิมไว้บนจอจนกว่าจะได้ชุดใหม่ ไม่กะพริบ)
                    async load(force = false) {
                        if ((this.loaded && !force) || this.busy) return;
                        const seq = ++this.seq;
                        this.busy = true;
                        this.loading = !this.loaded;
                        try {
                            const res = await fetch(cfg.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                            const json = await res.json().catch(() => ({}));
                            if (!res.ok || !json.success) throw new Error(json.message || 'โหลดรายชื่อไรเดอร์ไม่สำเร็จ');
                            if (seq !== this.seq) return; // ระหว่างโหลดร้านกดแบน/แก้คนโปรด → ทิ้งชุดเก่า รอบหน้าค่อยโหลดใหม่
                            this.riders = json.data.riders || [];
                            this.lockSeconds = json.data.lock_seconds || 60;
                            this.loaded = true;
                            this.error = null;
                            this.keepPick();
                        } catch (e) {
                            this.error = e.message || 'โหลดรายชื่อไรเดอร์ไม่สำเร็จ ลองใหม่อีกครั้ง';
                        } finally {
                            this.busy = false;
                            this.loading = false;
                        }
                    },
                    // คนที่เลือกไว้ยังว่าง → คงการเลือก (ข้อมูลชุดใหม่) · ไม่ว่างแล้ว → ล้างและบอกร้าน
                    keepPick() {
                        if (!this.picked) return;
                        const still = this.riders.find(r => r.id === this.picked.id && r.selectable);
                        this.lostPick = still ? '' : this.picked.display_name + ' ไม่ว่างแล้ว กรุณาเลือกคนอื่น หรือเลือก "ทุกคนที่ว่างใกล้ร้าน"';
                        this.picked = still || null;
                    },
                    choose(r) {
                        if (!r.selectable) return;
                        this.picked = r;
                        this.lostPick = '';
                    },
                    async post(url, body) {
                        const res = await fetch(url, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.token, 'X-Requested-With': 'XMLHttpRequest' },
                            body: JSON.stringify(body),
                        });
                        const json = await res.json().catch(() => ({}));
                        if (!res.ok || !json.success) throw new Error(json.message || 'ทำรายการไม่สำเร็จ');
                        return json;
                    },
                    async toggleFavorite(r) {
                        const next = !r.is_favorite;
                        this.seq++;
                        r.is_favorite = next; // แสดงผลทันที ถ้าพลาดค่อยย้อน
                        try {
                            await this.post(cfg.favUrl.replace('__ID__', r.id), { favorite: next });
                        } catch (e) {
                            r.is_favorite = !next;
                            this.error = e.message;
                        }
                    },
                    async ban(r) {
                        const reason = window.prompt('แบน ' + r.display_name + ' ? ไรเดอร์คนนี้จะไม่ได้รับงานของร้านคุณอีก (แอดมินเห็นการแบนนี้)\nเหตุผล (ไม่บังคับ):', '');
                        if (reason === null) return;
                        try {
                            await this.post(cfg.banUrl.replace('__ID__', r.id), { banned: true, reason: reason || null });
                            this.seq++;
                            this.riders = this.riders.filter(x => x.id !== r.id);
                            if (this.picked && this.picked.id === r.id) this.picked = null;
                        } catch (e) {
                            this.error = e.message;
                        }
                    },
                    reportText(rep) {
                        const parts = Object.entries(rep.by_category || {}).map(([k, v]) => k + ' ' + v + ' ครั้ง');
                        return parts.length ? 'ถูกรายงานเรื่อง: ' + parts.join(', ') : 'ยังไม่เคยถูกรายงาน';
                    },
                };
            }
        </script>
    @endpush
@endonce
