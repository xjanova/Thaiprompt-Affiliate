{{--
 | ช่องเลือกขนาดของ + โบนัสไรเดอร์ (2026-12-16)
 | เจ้าของ: "ถ้าเป็นของชิ้นใหญ่ ผู้ให้ส่งต้องกดเพิ่มโบนัสให้เอง ไม่งั้นอาจไม่มีไรเดอร์รับงาน"
 |
 | ใช้ภายในฟอร์มเรียกไรเดอร์ (request_rider) และฟอร์มเพิ่มโบนัส (boost_rider)
 |   $boost  = RiderSenderBoostService::optionsFor() — package_size, current_bonus, max_bonus, can_boost, sizes[]
 |   $compact = true → แสดงแบบย่อ (การ์ดในหน้ารายการ)
 |   $inputClass / $labelClass → คลาสของธีม (ร้านค้า v4 = tp-input/sv4-label · ตลาดสดโนวา = nvm-input)
 |
 | โบนัส = ยอดรวมที่ต้องการ (ไม่ใช่ยอดที่บวกเพิ่ม) · ลดต่ำกว่าเดิมไม่ได้ · หักจากรายได้ร้านตอนแบ่งเงิน
 --}}
@php
    $compact = $compact ?? false;
    $inputClass = $inputClass ?? 'tp-input';
    $labelClass = $labelClass ?? 'sv4-label';
    $hints = collect($boost['sizes'] ?? [])->mapWithKeys(fn ($s) => [$s['value'] => (float) $s['suggested_bonus']])->all();
    $current = (float) ($boost['current_bonus'] ?? 0);
    $max = (float) ($boost['max_bonus'] ?? $current);
    $canBoost = (bool) ($boost['can_boost'] ?? false);
@endphp

<div x-data="{
        size: @js($boost['package_size'] ?? 'small'),
        bonus: @js($current),
        min: @js($current),
        max: @js($max),
        hints: @js($hints),
        pickSize() {
            const hint = Math.min(this.hints[this.size] ?? 0, this.max);
            // โบนัสใหม่ต้องเริ่มที่ ฿10 — คำแนะนำที่ต่ำกว่านั้นไม่เติมให้ (ไม่งั้นกดเรียกไรเดอร์ไม่ผ่าน)
            if (hint >= {{ \App\Services\ShippingService::MIN_CHARGE_FEE }} && hint > this.bonus) this.bonus = hint;
        },
     }"
     class="flex flex-col gap-2 {{ $compact ? 'text-xs' : 'text-sm' }}" style="margin-bottom:8px;">
    <label class="flex flex-col gap-1">
        <span class="{{ $labelClass }}" style="margin:0;">📦 ขนาดของ</span>
        <select name="package_size" x-model="size" @change="pickSize()" class="{{ $inputClass }}">
            @foreach($boost['sizes'] ?? [] as $s)
                <option value="{{ $s['value'] }}">
                    {{ $s['label'] }}@if($s['suggested_bonus'] > 0) (แนะนำโบนัส ฿{{ number_format($s['suggested_bonus'], 0) }})@endif
                </option>
            @endforeach
        </select>
    </label>

    @if($canBoost)
        <label class="flex flex-col gap-1">
            <span class="{{ $labelClass }}" style="margin:0;">💰 โบนัสให้ไรเดอร์ (บาท)</span>
            <input type="number" name="rider_bonus" x-model.number="bonus" :min="min" :max="max" step="1"
                   inputmode="numeric" class="{{ $inputClass }} tp-num">
        </label>
        {{-- ปุ่มลัดโบนัส (2026-12-19 เจ้าของ: เงินที่ตั้งเริ่มที่ ฿10) — ไม่ต่ำกว่าโบนัสเดิม ไม่เกินเพดาน --}}
        <div class="flex flex-wrap gap-1.5">
            @foreach([10, 20, 30, 50, 100] as $chip)
                <button type="button" x-show="{{ $chip }} >= min && {{ $chip }} <= max"
                        @click="bonus = {{ $chip }}"
                        class="rounded-full border px-2.5 py-1 text-xs font-semibold transition"
                        :class="bonus === {{ $chip }} ? 'border-amber-500 bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : 'border-gray-200 dark:border-gray-700'">
                    ฿{{ $chip }}
                </button>
            @endforeach
            <button type="button" x-show="bonus > 0 && min === 0" @click="bonus = 0"
                    class="rounded-full border border-gray-200 px-2.5 py-1 text-xs dark:border-gray-700">ไม่ให้โบนัส</button>
        </div>
        <div class="leading-relaxed" style="color:var(--ink2); font-size:11.5px;">
            ของใหญ่/หนักควรเพิ่มโบนัส ไม่งั้นอาจไม่มีไรเดอร์รับงาน · ให้โบนัสเริ่มที่ ฿10 ·
            สูงสุด ฿{{ number_format($max, 0) }} · หักจากรายได้ร้านตอนแบ่งเงิน
            @if($current > 0) · ตอนนี้ ฿{{ number_format($current, 0) }} (ลดไม่ได้) @endif
        </div>
    @elseif(! empty($boost['boost_reason']))
        <div class="leading-relaxed" style="color:var(--ink2); font-size:11.5px;">{{ $boost['boost_reason'] }}</div>
    @endif
</div>
