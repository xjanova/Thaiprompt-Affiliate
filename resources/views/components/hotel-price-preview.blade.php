@props(['hotel' => null, 'input' => 'base_price'])
@php
    // ตัวช่วยตั้งราคาห้อง (เจ้าของสั่ง 2026-12-19): โรงแรมกรอกราคาห้อง → เห็นราคาที่แขกจ่าย และเงินที่โรงแรมได้จริง
    // อัตรา GP/VAT มาจาก PricingEngine (สูตรเดียวกับตอนจองจริง) — JS แค่คูณตามอัตราที่เซิร์ฟเวอร์ส่งมา
    $engine = app(\App\Services\Pricing\PricingEngine::class);
    $gpInfo = $engine->gpRateInfoForHotel($hotel);
    $vatRate = $engine->buyerVatRate();
@endphp
<div x-data="{
        price: 0,
        gp: {{ json_encode((float) $gpInfo['rate']) }},
        vat: {{ json_encode((float) $vatRate) }},
        r(v) { return Math.round((v + Number.EPSILON) * 100) / 100 },
        get guest() { return this.r(this.price * (1 + this.gp / 100)) },
        get gpAmount() { return this.r(this.guest - this.price) },
        get vatAmount() { return this.r(this.guest * this.vat / 100) },
        get guestPays() { return this.r(this.guest + this.vatAmount) },
        fmt(v) { return v.toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
     }"
     x-init="const el = document.querySelector('[name={{ $input }}]'); if (el) { price = parseFloat(el.value) || 0; el.addEventListener('input', e => price = parseFloat(e.target.value) || 0) }"
     class="mt-4 rounded-xl border border-blue-200 dark:border-blue-800 bg-blue-50/70 dark:bg-blue-900/20 p-4 text-sm">
    <p class="font-semibold text-gray-900 dark:text-white mb-2">💡 ตัวช่วยตั้งราคาห้อง (ต่อคืน)</p>
    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1">
        <div class="flex justify-between"><dt class="text-gray-600 dark:text-gray-400">ราคาห้องที่โรงแรมตั้ง</dt><dd class="font-medium text-gray-900 dark:text-white">฿<span x-text="fmt(price)"></span></dd></div>
        <div class="flex justify-between"><dt class="text-gray-600 dark:text-gray-400">GP แพลตฟอร์ม <span x-text="gp"></span>% (บวกให้อัตโนมัติ)</dt><dd class="font-medium text-gray-900 dark:text-white">+฿<span x-text="fmt(gpAmount)"></span></dd></div>
        <div class="flex justify-between"><dt class="text-gray-600 dark:text-gray-400">ราคาที่แขกเห็น</dt><dd class="font-medium text-gray-900 dark:text-white">฿<span x-text="fmt(guest)"></span></dd></div>
        <div class="flex justify-between"><dt class="text-gray-600 dark:text-gray-400">VAT <span x-text="vat"></span>% (แขกจ่ายเพิ่ม)</dt><dd class="font-medium text-gray-900 dark:text-white">+฿<span x-text="fmt(vatAmount)"></span></dd></div>
        <div class="flex justify-between"><dt class="text-gray-600 dark:text-gray-400">แขกจ่ายทั้งหมด</dt><dd class="font-semibold text-gray-900 dark:text-white">฿<span x-text="fmt(guestPays)"></span></dd></div>
        <div class="flex justify-between"><dt class="text-emerald-700 dark:text-emerald-400 font-semibold">โรงแรมได้รับจริง</dt><dd class="font-bold text-emerald-700 dark:text-emerald-400">฿<span x-text="fmt(price)"></span></dd></div>
    </dl>
    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ $gpInfo['label_th'] }} · ไม่มีค่าบริการแยก แขกไม่เห็น GP แยก เห็นแค่ราคาห้อง + VAT</p>
</div>
