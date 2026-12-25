{{--
 | 💛 การ์ดไรเดอร์ในหน้าออเดอร์ของผู้ซื้อ (2026-12-20) — ร้านค้า (Order) + ตลาดไทยพร้อม (FreshMarketOrder)
 |
 | - ล็อกไรเดอร์คนโปรดไว้ → แสดงชื่อ + สถานะล็อก (รอร้านเรียก / ส่งงานให้แล้ว / รับงานแล้ว / เปลี่ยนเป็นคนอื่นเพราะ…)
 | - ไรเดอร์ส่งของถึงมือแล้ว → ปุ่ม 💛 เพิ่ม/เอาออกจากไรเดอร์คนโปรด (POST user.favorite-riders.toggle)
 | ไม่มีทั้งสองอย่าง = ไม่แสดงอะไร
 --}}
@props(['order'])

@php
    $lockService = app(\App\Services\Rider\CustomerRiderLockService::class);
    $buyerLock = $lockService->presentFor($order, 'buyer');
    $delivered = auth()->check() ? $lockService->deliveredRiderFor($order, auth()->user()) : null;
@endphp

@if($buyerLock || $delivered)
    <div {{ $attributes->merge(['class' => 'rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-sm backdrop-blur dark:border-amber-800/60 dark:bg-amber-900/20']) }}>
        @if($buyerLock)
            <div class="flex items-center gap-3">
                @if($buyerLock['rider']['photo_url'])
                    <img src="{{ $buyerLock['rider']['photo_url'] }}" alt="" class="h-10 w-10 flex-none rounded-full object-cover" loading="lazy">
                @else
                    <span class="grid h-10 w-10 flex-none place-items-center rounded-full bg-white text-lg dark:bg-gray-800">🛵</span>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="font-bold text-gray-900 dark:text-gray-100">💛 ไรเดอร์ที่คุณเลือก: {{ $buyerLock['rider']['display_name'] }}</div>
                    <div class="text-xs text-gray-600 dark:text-gray-400">{{ $buyerLock['status_label'] }}</div>
                    @if($buyerLock['pending'] && $buyerLock['availability'] && ! $buyerLock['available_now'])
                        <div class="mt-0.5 text-xs text-amber-700 dark:text-amber-300">ตอนนี้: {{ $buyerLock['availability']['status_label'] }} — ถ้ายังไม่ว่างตอนร้านเรียก ระบบจะหาไรเดอร์คนอื่นให้และแจ้งคุณ</div>
                    @endif
                </div>
            </div>
        @endif

        @if($delivered)
            <div x-data="{ fav: @js((bool) $delivered['is_favorite']), busy: false, msg: '' }"
                 class="flex items-center gap-3 {{ $buyerLock ? 'mt-3 border-t border-amber-200 pt-3 dark:border-amber-800/60' : '' }}">
                @if($delivered['rider']['photo_url'])
                    <img src="{{ $delivered['rider']['photo_url'] }}" alt="" class="h-10 w-10 flex-none rounded-full object-cover" loading="lazy">
                @else
                    <span class="grid h-10 w-10 flex-none place-items-center rounded-full bg-white text-lg dark:bg-gray-800">🛵</span>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="font-semibold text-gray-900 dark:text-gray-100">{{ $delivered['rider']['display_name'] }} ส่งของให้คุณแล้ว</div>
                    <div class="text-xs text-gray-600 dark:text-gray-400" x-text="msg || (fav ? 'อยู่ในไรเดอร์คนโปรดแล้ว — ล็อกไรเดอร์คนนี้ตอนสั่งครั้งหน้าได้เมื่อเขาว่าง' : 'ชอบไรเดอร์คนนี้? กด 💛 เก็บไว้เป็นไรเดอร์คนโปรด')"></div>
                </div>
                <button type="button" class="min-h-[44px] rounded-xl px-3 py-2 text-lg transition hover:bg-amber-100 dark:hover:bg-amber-900/40"
                        :disabled="busy" :title="fav ? 'เอาออกจากไรเดอร์คนโปรด' : 'เพิ่มเป็นไรเดอร์คนโปรด'"
                        @click="busy = true; fetch(@js(route('user.favorite-riders.toggle', ['riderId' => $delivered['rider']['id']])), {
                                method: 'POST',
                                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()), 'X-Requested-With': 'XMLHttpRequest' },
                                body: JSON.stringify({ favorite: !fav }),
                            }).then(r => r.json().then(j => ({ ok: r.ok, j }))).then(({ ok, j }) => {
                                if (ok && j.success) { fav = !!j.data.is_favorite; msg = j.message || ''; } else { msg = j.message || 'ทำรายการไม่สำเร็จ ลองใหม่อีกครั้ง'; }
                            }).catch(() => { msg = 'เชื่อมต่อไม่สำเร็จ ลองใหม่อีกครั้ง'; }).finally(() => { busy = false; })"
                        x-text="fav ? '💛' : '🤍'"></button>
            </div>
        @endif
    </div>
@endif
