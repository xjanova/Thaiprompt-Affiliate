@extends($layout ?? 'layouts.seller-v4')

@section('title', 'ไรเดอร์ของร้าน')

{{--
 | 🛵 ไรเดอร์ของร้าน (2026-12-19) — คนโปรด + ที่แบน
 | เจ้าของ: "เพิ่มระบบไรเดอร์คนโปรด … มีระบบแบนไรเดอร์ของร้านได้"
 |   $favorites, $banned = StoreRiderPickerService::favoritesOf()/bannedOf()
 |   ($layout, $favUrl, $banUrl — ร้านตลาดไทยพร้อมใช้หน้าเดียวกันผ่าน taladsod.seller.riders, 2026-12-20)
 | เพิ่มคนโปรด/แบนได้จากหน้าต่าง "เลือกไรเดอร์" ตอนกดเรียกไรเดอร์ในหน้าคำสั่งซื้อ
 --}}

@section('content')
<x-gifts.cosmetic-assets />{{-- 🏅 สีชื่อ/ป้าย/กรอบเกียรติยศของไรเดอร์ (ต้องอยู่นอก template) --}}
<div class="sv4-page" x-data="storeRiders({
        favUrl: @js($favUrl ?? route('seller.riders.favorite', ['riderId' => '__ID__'])),
        banUrl: @js($banUrl ?? route('seller.riders.ban', ['riderId' => '__ID__'])),
        token: @js(csrf_token()),
        favorites: @js($favorites),
        banned: @js($banned),
     })">
    <div class="mb-5" data-tour="shop.riders.head">
        <h1 class="text-2xl font-extrabold text-gray-900 dark:text-white">🛵 ไรเดอร์ของร้าน</h1>
        @unless(isset($layout))
            <p class="mt-1 text-sm font-semibold text-gray-700 dark:text-gray-300">ใช้กับออเดอร์จากเครื่อง POS เท่านั้น ส่งของด่วนผู้ซื้อเป็นคนเรียกคนส่งเอง</p>
        @endunless
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            ไรเดอร์คนโปรดขึ้นก่อนในหน้าต่างเลือกไรเดอร์ · ไรเดอร์ที่แบนจะไม่ได้รับแจ้งและรับงานของร้านคุณไม่ได้
        </p>
    </div>

    <div x-show="message" x-cloak x-transition class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200" x-text="message"></div>
    <div x-show="error" x-cloak x-transition class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-800 dark:bg-rose-900/30 dark:text-rose-300" x-text="error"></div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- คนโปรด --}}
        <section data-tour="shop.riders.favorites" class="rounded-2xl border border-white/40 bg-white/80 p-5 shadow-sm backdrop-blur dark:border-gray-700 dark:bg-gray-800/80">
            <h2 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">💛 ไรเดอร์คนโปรด <span class="text-sm font-normal text-gray-500" x-text="'(' + favorites.length + ')'"></span></h2>

            <template x-if="favorites.length === 0">
                <div class="rounded-xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500 dark:border-gray-600 dark:text-gray-400">
                    ยังไม่มีไรเดอร์คนโปรด — ตอนกด "เรียกไรเดอร์" เลือก "⭐ เลือกไรเดอร์เอง" แล้วแตะ 🤍 ที่ไรเดอร์ที่ไว้ใจ
                </div>
            </template>

            <div class="flex flex-col gap-2">
                <template x-for="r in favorites" :key="r.id">
                    <div class="flex items-center gap-3 rounded-xl border border-gray-200 p-3 dark:border-gray-700">
                        <x-gifts.alpine-frame cosmetics="r.cosmetics">
                            <template x-if="r.photo_url"><img :src="r.photo_url" alt="" class="h-11 w-11 rounded-full object-cover" loading="lazy"></template>
                            <template x-if="!r.photo_url"><div class="grid h-11 w-11 place-items-center rounded-full bg-gray-100 text-xl dark:bg-gray-700">🛵</div></template>
                        </x-gifts.alpine-frame>
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-gray-900 dark:text-white"><x-gifts.alpine-name name="r.display_name" cosmetics="r.cosmetics" /></div>
                            <div class="flex flex-wrap gap-x-2 text-xs text-gray-500 dark:text-gray-400">
                                <span x-text="r.rating !== null ? ('⭐ ' + r.rating.toFixed(1) + ' (' + r.rating_count + ')') : '⭐ ยังไม่มีคะแนน'"></span>
                                <span x-text="'🏁 ' + r.completed_jobs + ' งาน'"></span>
                                <span x-text="r.vehicle_label"></span>
                                <template x-if="r.reputation"><span x-text="'🛡️ ' + r.reputation.score"></span></template>
                            </div>
                            <x-rider.delivery-stats expr="r.delivery_stats" />
                        </div>
                        <button type="button" class="min-h-[44px] rounded-lg px-3 text-sm text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"
                                @click="unfavorite(r)">เอาออก</button>
                    </div>
                </template>
            </div>
        </section>

        {{-- ที่แบน --}}
        <section data-tour="shop.riders.banned" class="rounded-2xl border border-white/40 bg-white/80 p-5 shadow-sm backdrop-blur dark:border-gray-700 dark:bg-gray-800/80">
            <h2 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">🚫 ไรเดอร์ที่แบน <span class="text-sm font-normal text-gray-500" x-text="'(' + banned.length + ')'"></span></h2>

            <template x-if="banned.length === 0">
                <div class="rounded-xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500 dark:border-gray-600 dark:text-gray-400">ยังไม่ได้แบนไรเดอร์คนใด</div>
            </template>

            <div class="flex flex-col gap-2">
                <template x-for="r in banned" :key="r.id">
                    <div class="flex items-center gap-3 rounded-xl border border-rose-200 p-3 dark:border-rose-900">
                        <div class="grid h-11 w-11 place-items-center rounded-full bg-rose-50 text-xl dark:bg-rose-900/30">🚫</div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-bold text-gray-900 dark:text-white" x-text="r.display_name"></div>
                            <div class="truncate text-xs text-gray-500 dark:text-gray-400" x-text="r.reason ? ('เหตุผล: ' + r.reason) : 'ไม่ได้ระบุเหตุผล'"></div>
                        </div>
                        <button type="button" class="min-h-[44px] rounded-lg px-3 text-sm text-rose-600 hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-900/30"
                                @click="unban(r)">เลิกแบน</button>
                    </div>
                </template>
            </div>
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">การแบนทุกครั้งแอดมินเห็น · ถ้าไรเดอร์ทำผิดร้ายแรง ให้กด "รายงาน" ในหน้าคำสั่งซื้อด้วย แอดมินจะตรวจสอบ</p>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // หน้าไรเดอร์ของร้าน: เอาออกจากคนโปรด / เลิกแบน (ยืนยันก่อนทุกครั้ง)
    function storeRiders(cfg) {
        return {
            favorites: cfg.favorites || [],
            banned: cfg.banned || [],
            message: null,
            error: null,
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
            async unfavorite(r) {
                if (!window.confirm('เอา ' + r.display_name + ' ออกจากไรเดอร์คนโปรด?')) return;
                this.error = null;
                try {
                    const json = await this.post(cfg.favUrl.replace('__ID__', r.id), { favorite: false });
                    this.favorites = this.favorites.filter(x => x.id !== r.id);
                    this.message = json.message;
                } catch (e) { this.error = e.message; }
            },
            async unban(r) {
                if (!window.confirm('เลิกแบน ' + r.display_name + '? ไรเดอร์คนนี้จะกลับมารับงานของร้านคุณได้')) return;
                this.error = null;
                try {
                    const json = await this.post(cfg.banUrl.replace('__ID__', r.id), { banned: false });
                    this.banned = this.banned.filter(x => x.id !== r.id);
                    this.message = json.message;
                } catch (e) { this.error = e.message; }
            },
        };
    }
</script>
@endpush

{{-- 🔔 หน้านี้ใช้ร่วมกับร้านอาหาร (layouts.user-nova) ซึ่งไม่มีเสียงเตือนของร้านในเปลือก --}}
@if(! str_starts_with($layout ?? 'layouts.seller-v4', 'layouts.seller'))
    @push('scripts')
        <x-seller.order-alert />
    @endpush
@endif
