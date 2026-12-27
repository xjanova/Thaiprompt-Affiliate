{{--
    💛 ไรเดอร์คนโปรด (user.favorite-riders.index) — 2026-12-20
    ตัวแปร: favorites, recent (array จาก CustomerRiderLockService::manageList), lock_seconds, pageTitle

    - คนโปรด = ล็อกให้ส่งออเดอร์ตอนชำระเงินได้ (เฉพาะตอนเขาว่าง ออนไลน์ อยู่ในระยะร้าน)
    - เพิ่มคนโปรดได้เฉพาะไรเดอร์ที่เคยส่งของถึงมือเรา (ระบบตรวจซ้ำฝั่งเซิร์ฟเวอร์)
    - เอาออก → ยืนยันก่อน
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle)

@section('content')
<div class="mx-auto w-full max-w-3xl space-y-6 px-4 py-6"
     x-data="{
        favorites: @js($favorites),
        recent: @js($recent),
        busyId: null,
        message: '',
        error: '',
        async toggle(r, on) {
            if (this.busyId !== null) return;
            if (! on && ! confirm('เอา ' + r.display_name + ' ออกจากไรเดอร์คนโปรด?')) return;
            this.busyId = r.id;
            this.message = '';
            this.error = '';
            try {
                const res = await fetch(@js(route('user.favorite-riders.toggle', ['riderId' => 987654321])).replace('987654321', r.id), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ favorite: on }),
                });
                const json = await res.json().catch(() => ({}));
                if (! res.ok || ! json.success) {
                    this.error = json.message || 'ทำรายการไม่สำเร็จ ลองใหม่อีกครั้ง';
                    return;
                }
                r.is_favorite = !! json.data.is_favorite;
                if (r.is_favorite) {
                    this.recent = this.recent.filter(x => x.id !== r.id);
                    this.favorites = [r, ...this.favorites.filter(x => x.id !== r.id)];
                } else {
                    this.favorites = this.favorites.filter(x => x.id !== r.id);
                    if (r.trips > 0) this.recent = [r, ...this.recent];
                }
                this.message = json.message || '';
            } catch (e) {
                this.error = 'เชื่อมต่อไม่สำเร็จ ลองใหม่อีกครั้ง';
            } finally {
                this.busyId = null;
            }
        },
        tone(r) {
            const s = r.availability ? r.availability.status : 'unavailable';
            if (s === 'available') return 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200';
            if (s === 'busy') return 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200';
            return 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300';
        },
     }">

    {{-- หัวข้อ --}}
    <div class="rounded-2xl border border-amber-200/70 bg-gradient-to-br from-amber-50 to-rose-50 p-5 shadow-sm dark:border-amber-800/50 dark:from-amber-900/20 dark:to-rose-900/20" data-tour="service.fav-riders.rule">
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">💛 ไรเดอร์คนโปรด</h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
            ตอนชำระเงิน เลือกไรเดอร์คนโปรดให้มาส่งออเดอร์ได้ (ร้านเปลี่ยนเองไม่ได้) — ล็อกได้เฉพาะตอนเขาว่าง ออนไลน์ และอยู่ในระยะของร้าน
        </p>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            ถ้าไรเดอร์ไม่รับงานภายใน {{ $lock_seconds }} วินาที หรือออฟไลน์ไป ระบบจะหาไรเดอร์คนอื่นให้และแจ้งคุณในแอป
        </p>
    </div>

    <template x-if="message">
        <div class="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-200" x-text="message"></div>
    </template>
    <template x-if="error">
        <div class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:bg-rose-900/30 dark:text-rose-200" x-text="error"></div>
    </template>

    {{-- คนโปรด --}}
    <section class="rounded-2xl border border-gray-200 bg-white/80 p-4 shadow-sm backdrop-blur dark:border-gray-700 dark:bg-gray-800/80">
        <h2 class="mb-3 font-semibold text-gray-900 dark:text-gray-100" data-tour="service.fav-riders.favorites">คนโปรดของฉัน <span class="text-sm font-normal text-gray-500 dark:text-gray-400" x-text="'(' + favorites.length + ')'"></span></h2>

        <template x-if="favorites.length === 0">
            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">ยังไม่มีไรเดอร์คนโปรด — กด 💛 ที่ไรเดอร์ซึ่งเคยส่งของให้คุณด้านล่าง หรือในหน้าออเดอร์ที่ส่งถึงแล้ว</p>
        </template>

        <ul class="divide-y divide-gray-100 dark:divide-gray-700">
            <template x-for="r in favorites" :key="'f' + r.id">
                <li class="flex items-center gap-3 py-3" data-tour="service.fav-riders.row">
                    <template x-if="r.photo_url"><img :src="r.photo_url" alt="" class="h-11 w-11 flex-none rounded-full object-cover" loading="lazy"></template>
                    <template x-if="! r.photo_url"><span class="grid h-11 w-11 flex-none place-items-center rounded-full bg-amber-100 text-lg dark:bg-gray-700">🛵</span></template>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-semibold text-gray-900 dark:text-gray-100" x-text="r.display_name"></div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">
                            <span x-text="r.rating ? ('⭐ ' + r.rating + ' (' + r.rating_count + ')') : '⭐ ยังไม่มีคะแนน'"></span>
                            · <span x-text="'งานสำเร็จ ' + r.completed_jobs"></span>
                            · <span x-text="'❤️ ' + r.hearts_total"></span>
                            <template x-if="r.trips > 0"><span x-text="' · ส่งให้คุณ ' + r.trips + ' ครั้ง'"></span></template>
                        </div>
                        <x-rider.delivery-stats expr="r.delivery_stats" />
                        <span class="mt-1 inline-block rounded-full px-2 py-0.5 text-[11px] font-medium" :class="tone(r)" x-text="r.availability ? r.availability.status_label : 'ไม่พร้อมรับงาน'"></span>
                    </div>
                    <button type="button" class="min-h-[44px] min-w-[44px] rounded-xl px-3 py-2 text-lg transition hover:bg-amber-100 disabled:opacity-50 dark:hover:bg-amber-900/40"
                            :disabled="busyId === r.id" title="เอาออกจากไรเดอร์คนโปรด" @click="toggle(r, false)">💛</button>
                </li>
            </template>
        </ul>
    </section>

    {{-- เคยส่งให้ฉัน --}}
    <section class="rounded-2xl border border-gray-200 bg-white/80 p-4 shadow-sm backdrop-blur dark:border-gray-700 dark:bg-gray-800/80">
        <h2 class="mb-3 font-semibold text-gray-900 dark:text-gray-100" data-tour="service.fav-riders.recent">ไรเดอร์ที่เคยส่งของให้ฉัน</h2>

        <template x-if="recent.length === 0">
            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">ยังไม่มีไรเดอร์คนอื่นที่เคยส่งของให้คุณ</p>
        </template>

        <ul class="divide-y divide-gray-100 dark:divide-gray-700">
            <template x-for="r in recent" :key="'r' + r.id">
                <li class="flex items-center gap-3 py-3">
                    <template x-if="r.photo_url"><img :src="r.photo_url" alt="" class="h-11 w-11 flex-none rounded-full object-cover" loading="lazy"></template>
                    <template x-if="! r.photo_url"><span class="grid h-11 w-11 flex-none place-items-center rounded-full bg-gray-100 text-lg dark:bg-gray-700">🛵</span></template>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-semibold text-gray-900 dark:text-gray-100" x-text="r.display_name"></div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">
                            <span x-text="r.rating ? ('⭐ ' + r.rating) : '⭐ ยังไม่มีคะแนน'"></span>
                            · <span x-text="'ส่งให้คุณ ' + r.trips + ' ครั้ง'"></span>
                        </div>
                        <x-rider.delivery-stats expr="r.delivery_stats" />
                    </div>
                    <button type="button" class="min-h-[44px] min-w-[44px] rounded-xl px-3 py-2 text-lg transition hover:bg-amber-100 disabled:opacity-50 dark:hover:bg-amber-900/40"
                            :disabled="busyId === r.id" title="เพิ่มเป็นไรเดอร์คนโปรด" @click="toggle(r, true)">🤍</button>
                </li>
            </template>
        </ul>
    </section>
</div>
@endsection
