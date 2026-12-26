{{--
    💝 การ์ด "ให้ทิป / ส่งสติ๊กเกอร์" บนหน้าออเดอร์ของผู้ซื้อ

    ใช้: <x-gifts.tip-panel context-type="fresh_market_order" :context-id="$order->id" />
    ถามเซิร์ฟเวอร์ (GiftService::targets) ว่าผู้ใช้นี้ทิปใครได้บ้างในออเดอร์/งานนี้
    (ต้องเป็นผู้ซื้อ · ออเดอร์จ่ายแล้วไม่ถูกยกเลิก · ไรเดอร์ต้องรับงานแล้ว · ส่งสำเร็จแล้วไม่เกิน N วัน)
    ไม่มีใครทิปได้ = ไม่แสดงอะไรเลย
--}}
@props(['contextType', 'contextId', 'title' => 'ให้ทิป / ส่งสติ๊กเกอร์ขอบคุณ'])

@auth
@php
    $giftTargets = app(\App\Services\Gifts\GiftService::class)->targets(auth()->user(), (string) $contextType, (int) $contextId);
    $giftRoleText = ['rider' => 'ทิปไรเดอร์', 'store' => 'ทิปร้าน', 'host' => 'ส่งของขวัญ'];
    $giftRoleIcon = ['rider' => '🛵', 'store' => '🏪', 'host' => '🎥'];
@endphp
@if(count($giftTargets) > 0)
    <section {{ $attributes->merge(['class' => 'rounded-2xl border border-rose-200/60 dark:border-rose-500/20 bg-gradient-to-br from-white/90 to-rose-50/80 dark:from-gray-900/80 dark:to-rose-500/10 backdrop-blur-xl shadow-lg p-4 sm:p-5']) }}
             aria-label="{{ $title }}">
        <div class="flex items-center gap-3 mb-3">
            <span class="text-3xl leading-none" aria-hidden="true">💝</span>
            <div class="min-w-0">
                <h2 class="font-bold text-gray-900 dark:text-white">{{ $title }}</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">เงินเข้ากระเป๋าผู้รับทันที · กดสติ๊กเกอร์ หัวใจ ดอกไม้ ไปจนถึงปลาวาฬ 🐋</p>
            </div>
        </div>
        <div class="flex flex-col sm:flex-row gap-2">
            @foreach($giftTargets as $target)
                <div class="flex-1 flex items-center justify-between gap-3 rounded-xl bg-white/70 dark:bg-gray-800/60 border border-gray-200/70 dark:border-gray-700 px-3 py-2">
                    <div class="min-w-0">
                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $giftRoleIcon[$target['recipient_role']] ?? '🎁' }} {{ \App\Models\GiftSend::ROLE_LABELS[$target['recipient_role']] ?? '' }}</div>
                        <div class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $target['name'] }}</div>
                    </div>
                    <x-gifts.gift-sheet :recipient-role="$target['recipient_role']" :context-type="$contextType" :context-id="$contextId"
                                        :recipient-user-id="$target['recipient_user_id']" :recipient-name="$target['name']"
                                        :label="$giftRoleText[$target['recipient_role']] ?? 'ส่งของขวัญ'" />
                </div>
            @endforeach
        </div>
    </section>
@endif
@endauth
