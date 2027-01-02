{{--
 | 💛 ลูกค้าล็อกไรเดอร์คนโปรดตอนสั่งซื้อ (2026-12-20) — ใช้ในหน้าชำระเงินร้านค้า + ตลาดไทยพร้อม (เว็บ)
 |
 | props:
 |   source      shop | fresh-market
 |   store-expr  นิพจน์ Alpine ที่ได้ id ร้าน (ประเมินใน scope ของฟอร์มชำระเงิน) — null = ซ่อน
 |   active-expr นิพจน์ Alpine ว่าตอนนี้เลือกส่งด้วยไรเดอร์อยู่หรือไม่
 |
 | ส่งไปกับฟอร์ม: preferred_rider_id (ว่าง = ไม่ล็อก)
 | ข้อมูล: GET user.favorite-riders.lock-options?source=&store_id= → riders[].availability (lockable, status_label, eta.label)
 | ล็อกได้เฉพาะไรเดอร์ที่ "ว่างตอนนี้" — ติดงานแสดงเวลาที่น่าจะว่าง เลือกไม่ได้ · เซิร์ฟเวอร์ตรวจซ้ำตอนกดสั่ง
 --}}
@props(['source', 'storeExpr', 'activeExpr' => 'true'])

<div x-data="riderLockPicker({ url: @js(route('user.favorite-riders.lock-options')), source: @js($source) })"
     x-effect="sync(({{ $activeExpr }}) ? ({{ $storeExpr }}) : null)"
     x-show="storeId" x-cloak
     {{ $attributes->merge(['class' => 'mt-3 rounded-2xl border border-amber-200 bg-amber-50/70 p-3 text-sm backdrop-blur dark:border-amber-800/60 dark:bg-amber-900/20']) }}>
    <input type="hidden" name="preferred_rider_id" :value="picked ? picked.id : ''">

    <div class="flex items-center justify-between gap-2">
        <div>
            <div class="font-bold text-gray-900 dark:text-gray-100">💛 ล็อกไรเดอร์คนโปรด <span class="font-normal text-gray-500 dark:text-gray-400">(ไม่บังคับ)</span></div>
            <div class="text-xs text-gray-600 dark:text-gray-400">ไรเดอร์ที่เลือกได้รับงานนี้ก่อนตอนร้านเรียก — ล็อกได้เฉพาะคนที่ว่างตอนนี้</div>
        </div>
        <button type="button" class="rounded-lg px-2 py-1 text-xs text-amber-700 hover:bg-amber-100 dark:text-amber-300 dark:hover:bg-amber-900/40" @click="load(true)" :disabled="loading">↻ อัปเดต</button>
    </div>

    <template x-if="loading">
        <div class="mt-2 animate-pulse text-xs text-gray-500 dark:text-gray-400">กำลังดูว่าไรเดอร์คนโปรดว่างไหม…</div>
    </template>
    <template x-if="error">
        <div class="mt-2 rounded-lg bg-rose-50 p-2 text-xs text-rose-700 dark:bg-rose-900/30 dark:text-rose-300" x-text="error"></div>
    </template>
    <template x-if="!loading && !error && riders.length === 0">
        <div class="mt-2 text-xs text-gray-600 dark:text-gray-400">
            ยังไม่มีไรเดอร์คนโปรด — กด 💛 ที่หน้าออเดอร์หลังไรเดอร์ส่งของถึงมือคุณ
            <a href="{{ route('user.favorite-riders.index') }}" class="font-semibold text-amber-700 underline dark:text-amber-300">จัดการไรเดอร์คนโปรด</a>
        </div>
    </template>

    <div class="mt-2 flex flex-col gap-2" x-show="riders.length > 0">
        <button type="button" class="flex items-center gap-2 rounded-xl border px-3 py-2 text-left transition"
                :class="!picked ? 'border-emerald-500 bg-white dark:bg-gray-800' : 'border-gray-200 bg-white/60 dark:border-gray-700 dark:bg-gray-800/60'"
                @click="picked = null">
            <span class="text-base">📡</span>
            <span class="flex-1 text-gray-800 dark:text-gray-200">ไม่ล็อก — ให้ร้านเรียกไรเดอร์ตามปกติ</span>
        </button>

        <template x-for="r in riders" :key="r.id">
            <button type="button" class="flex items-center gap-3 rounded-xl border px-3 py-2 text-left transition"
                    :class="[
                        picked && picked.id === r.id ? 'border-emerald-500 ring-2 ring-emerald-500/30 bg-white dark:bg-gray-800' : 'border-gray-200 bg-white/60 dark:border-gray-700 dark:bg-gray-800/60',
                        r.availability.lockable ? 'hover:bg-white dark:hover:bg-gray-800' : 'cursor-not-allowed opacity-60'
                    ]"
                    :disabled="!r.availability.lockable"
                    @click="if (r.availability.lockable) picked = r">
                <template x-if="r.photo_url"><img :src="r.photo_url" alt="" class="h-10 w-10 flex-none rounded-full object-cover" loading="lazy"></template>
                <template x-if="!r.photo_url"><span class="grid h-10 w-10 flex-none place-items-center rounded-full bg-gray-100 text-lg dark:bg-gray-700" x-text="r.vehicle_symbol || '📍'"></span></template>
                <span class="min-w-0 flex-1">
                    <span class="flex items-center gap-1 font-semibold text-gray-900 dark:text-gray-100">
                        <span class="truncate" x-text="r.display_name"></span>
                        <span x-show="r.verified" title="ยืนยันตัวตนแล้ว">✅</span>
                    </span>
                    <span class="flex flex-wrap gap-x-2 text-xs text-gray-600 dark:text-gray-400">
                        <span x-text="r.rating !== null ? ('⭐ ' + Number(r.rating).toFixed(1)) : '⭐ ยังไม่มีคะแนน'"></span>
                        <span x-text="'🏁 ' + r.completed_jobs + ' งาน'"></span>
                        <span x-show="r.availability.distance_km !== null" x-text="'📍 ' + r.availability.distance_km + ' กม. จากร้าน'"></span>
                    </span>
                    <x-rider.delivery-stats expr="r.delivery_stats" />
                    <span class="mt-0.5 inline-block rounded-full px-2 py-0.5 text-[11px]"
                          :class="r.availability.lockable ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : (r.availability.status === 'busy' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300')"
                          x-text="r.availability.status === 'busy' ? ('กำลังส่งงานอื่น · ' + r.availability.status_label) : r.availability.status_label"></span>
                </span>
            </button>
        </template>

        <div x-show="picked" x-cloak class="rounded-lg bg-emerald-50 p-2 text-xs leading-relaxed text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200">
            ล็อก <b x-text="picked ? picked.display_name : ''"></b> แล้ว · ตอนร้านเรียกไรเดอร์ คนนี้ได้สิทธิ์รับก่อน <span x-text="lockSeconds"></span> วินาที
            ถ้าไม่รับ/ไม่ว่าง ระบบจะหาไรเดอร์คนอื่นให้และแจ้งคุณในแอป
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            // ตัวเลือกล็อกไรเดอร์คนโปรด — โหลดเมื่อเลือกส่งด้วยไรเดอร์ / เปลี่ยนร้าน (ไม่โหลดซ้ำถ้าร้านเดิม)
            function riderLockPicker(cfg) {
                return {
                    storeId: null,
                    riders: [],
                    picked: null,
                    loading: false,
                    error: null,
                    lockSeconds: 60,
                    sync(storeId) {
                        const id = storeId ? Number(storeId) : null;
                        if (id === this.storeId) return;
                        this.storeId = id;
                        this.picked = null;
                        this.riders = [];
                        if (id) this.load(true);
                    },
                    async load(force = false) {
                        if (!this.storeId || this.loading) return;
                        this.loading = true;
                        this.error = null;
                        try {
                            const qs = new URLSearchParams({ source: cfg.source, store_id: String(this.storeId) });
                            const res = await fetch(cfg.url + '?' + qs.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                            const json = await res.json().catch(() => ({}));
                            if (!res.ok || !json.success) throw new Error(json.message || 'โหลดไรเดอร์คนโปรดไม่สำเร็จ');
                            this.riders = json.data.riders || [];
                            this.lockSeconds = json.data.lock_seconds || 60;
                            // ไรเดอร์ที่เลือกไว้ไม่ว่างแล้ว → ยกเลิกการเลือก
                            if (this.picked && !this.riders.some(r => r.id === this.picked.id && r.availability.lockable)) this.picked = null;
                        } catch (e) {
                            this.error = e.message || 'โหลดไรเดอร์คนโปรดไม่สำเร็จ ลองใหม่อีกครั้ง';
                        } finally {
                            this.loading = false;
                        }
                    },
                };
            }
        </script>
    @endpush
@endonce
