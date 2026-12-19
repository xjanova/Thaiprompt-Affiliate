{{--
 | ตัวอย่างราคาตลาดสดแต่ละช่องทาง (เจ้าของสั่ง 2026-12-19) — ใช้ในหน้าตั้งค่า/ค่าธรรมเนียมตลาดสด
 | ใช้: @include('admin.fresh-market.partials.channel-pricing-example', ['exampleGpRate' => ?float])
 | ตัวเลขมาจาก PricingEngine::channelPreview(ราคาร้านตัวอย่าง, GP, ตลาดสด) — ตลาดสดไม่มี VAT ทุกกรณี
 --}}
@php
    $cpeStore = 100.0;
    try {
        $cpePreview = $exampleGpRate !== null
            ? app(\App\Services\Pricing\PricingEngine::class)->channelPreview($cpeStore, (float) $exampleGpRate, true, [], [
                \App\Services\Pricing\PricingEngine::CHANNEL_ONLINE,
                \App\Services\Pricing\PricingEngine::CHANNEL_PICKUP,
            ])
            : [];
    } catch (\Throwable) {
        $cpePreview = [];
    }
    $cpeLabels = [
        \App\Services\Pricing\PricingEngine::CHANNEL_ONLINE => 'สั่งออนไลน์ (ส่งไรเดอร์)',
        \App\Services\Pricing\PricingEngine::CHANNEL_PICKUP => 'รับเองที่ร้าน / ขายหน้าร้าน',
    ];
@endphp
@if (! empty($cpePreview))
    <div class="mt-3 rounded-2xl border border-gray-200 dark:border-gray-700 bg-white/60 dark:bg-gray-800/60 p-4" aria-label="ตัวอย่างราคาแต่ละช่องทาง">
        <div class="text-sm font-semibold text-gray-900 dark:text-gray-100">ตัวอย่าง: ร้านตั้งราคาร้าน ฿{{ number_format($cpeStore, 2) }}</div>
        <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach ($cpePreview as $cpeChannel => $cpeRow)
                <dl class="rounded-xl bg-gray-50 dark:bg-gray-900/40 p-3 text-sm text-gray-600 dark:text-gray-300 space-y-1">
                    <div class="font-semibold text-gray-900 dark:text-gray-100">{{ $cpeLabels[$cpeChannel] ?? $cpeRow['label_th'] }}</div>
                    <div class="flex justify-between gap-2"><dt>ลูกค้าจ่าย</dt><dd class="tabular-nums">฿{{ number_format((float) $cpeRow['customer_pays'], 2) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>ค่า GP แพลตฟอร์ม</dt><dd class="tabular-nums">฿{{ number_format((float) $cpeRow['gp_amount'], 2) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>VAT</dt><dd>ไม่มี</dd></div>
                    <div class="flex justify-between gap-2 font-semibold text-emerald-700 dark:text-emerald-400"><dt>ร้านได้จริง</dt><dd class="tabular-nums">฿{{ number_format((float) $cpeRow['seller_net'], 2) }}</dd></div>
                </dl>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">เปลี่ยนค่า GP แล้วระบบปรับราคาออนไลน์ของทุกสินค้าให้อัตโนมัติ (ราคาร้านไม่เปลี่ยน · ออเดอร์ที่สั่งไปแล้วไม่กระทบ)</p>
    </div>
@endif
