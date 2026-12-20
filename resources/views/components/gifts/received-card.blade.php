{{--
    🎁 การ์ด "ทิปและของขวัญที่ได้รับ" (หน้ารายได้ไรเดอร์ / แดชบอร์ดร้าน)

    ใช้: <x-gifts.received-card role="rider" />   role = rider|store|host|null (null = ทุกประเภท)
    แสดงยอดรวมที่ได้รับจริง (หลังหักค่าธรรมเนียม) + 5 รายการล่าสุด ของผู้ใช้ที่ล็อกอินอยู่เท่านั้น
--}}
@props(['role' => null, 'title' => 'ทิปและของขวัญที่ได้รับ', 'limit' => 5])

@auth
@php
    $giftService = app(\App\Services\Gifts\GiftService::class);
    $giftUserId = (int) auth()->id();
    $giftRole = in_array($role, \App\Models\GiftSend::ROLES, true) ? $role : null;
    $giftTotals = $giftService->receivedTotals($giftUserId, $giftRole);
    $giftRecent = \App\Models\GiftSend::receivedBy($giftUserId)
        ->when($giftRole, fn ($q) => $q->where('recipient_role', $giftRole))
        ->with('sender:id,name')
        ->latest('id')
        ->limit(max(1, min(20, (int) $limit)))
        ->get();
@endphp
<div {{ $attributes->merge(['class' => 'rounded-2xl border border-rose-200/60 dark:border-rose-500/20 bg-gradient-to-br from-rose-50/80 to-amber-50/80 dark:from-rose-500/10 dark:to-amber-500/5 backdrop-blur p-4 sm:p-5']) }}>
    <div class="flex items-center justify-between gap-3 mb-3">
        <h3 class="font-bold text-gray-900 dark:text-white flex items-center gap-2"><span class="text-xl">🎁</span> {{ $title }}</h3>
        <div class="text-right">
            <div class="text-lg font-extrabold text-rose-600 dark:text-rose-300">฿{{ number_format($giftTotals['amount'], 2) }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ number_format($giftTotals['count']) }} ครั้ง · เข้ากระเป๋าแล้ว</div>
        </div>
    </div>

    @forelse($giftRecent as $gift)
        <div class="flex items-center gap-3 py-2 border-t border-rose-100 dark:border-white/5 first:border-t-0">
            <span class="text-2xl leading-none w-8 text-center">{{ $gift->gift_snapshot['emoji'] ?? '💸' }}</span>
            <div class="min-w-0 flex-1">
                <div class="text-sm text-gray-800 dark:text-gray-200 truncate">
                    {{ \Illuminate\Support\Str::limit($gift->sender?->name ?? 'ลูกค้า', 24) }}
                    {{ in_array($gift->gift_snapshot['kind'] ?? null, \App\Models\GiftItem::COSMETIC_KINDS, true) ? 'มอบ' : 'ส่ง' }}{{ $gift->gift_snapshot['name_th'] ?? 'ทิป' }}{{ $gift->quantity > 1 ? ' x'.$gift->quantity : '' }}
                </div>
                @if($gift->message)
                    <div class="text-xs italic text-gray-500 dark:text-gray-400 truncate">“{{ $gift->message }}”</div>
                @endif
            </div>
            <div class="text-right shrink-0">
                <div class="text-sm font-bold text-emerald-600 dark:text-emerald-400">+฿{{ number_format((float) $gift->recipient_amount, 2) }}</div>
                <div class="text-[11px] text-gray-400">{{ $gift->created_at?->diffForHumans() }}</div>
            </div>
        </div>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400 py-2">ยังไม่มีทิปหรือของขวัญ — ลูกค้าส่งให้ได้จากหน้าออเดอร์{{ $giftRole === 'host' ? 'และห้องไลฟ์' : '' }}</p>
    @endforelse

    {{-- 🏅 ของแต่งเกียรติยศที่ได้รับ → เลือกสวมที่ตู้ของแต่ง --}}
    <a href="{{ route('gifts.wardrobe') }}" class="mt-3 inline-flex min-h-[44px] items-center gap-1.5 text-sm font-bold text-amber-700 hover:underline dark:text-amber-300">
        🏅 ตู้ของขวัญ / ของแต่ง →
    </a>
</div>
@endauth
