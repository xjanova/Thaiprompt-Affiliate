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
            if (hint > this.bonus) this.bonus = hint;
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
        <div class="leading-relaxed" style="color:var(--ink2); font-size:11.5px;">
            ของใหญ่/หนักควรเพิ่มโบนัส ไม่งั้นอาจไม่มีไรเดอร์รับงาน ·
            สูงสุด ฿{{ number_format($max, 0) }} · หักจากรายได้ร้านตอนแบ่งเงิน
            @if($current > 0) · ตอนนี้ ฿{{ number_format($current, 0) }} (ลดไม่ได้) @endif
        </div>
    @elseif(! empty($boost['boost_reason']))
        <div class="leading-relaxed" style="color:var(--ink2); font-size:11.5px;">{{ $boost['boost_reason'] }}</div>
    @endif
</div>
