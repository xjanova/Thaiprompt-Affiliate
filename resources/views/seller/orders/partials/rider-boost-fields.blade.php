{{--
 | ช่องเลือกขนาดของ + โบนัสไรเดอร์ (2026-12-16)
 | เจ้าของ: "ถ้าเป็นของชิ้นใหญ่ ผู้ให้ส่งต้องกดเพิ่มโบนัสให้เอง ไม่งั้นอาจไม่มีไรเดอร์รับงาน"
 |
 | ใช้ภายในฟอร์มเรียกไรเดอร์ (request_rider) และฟอร์มเพิ่มโบนัส (boost_rider)
 |   $boost  = RiderSenderBoostService::optionsFor() — package_size, current_bonus, max_bonus, can_boost, sizes[]
 |   $compact = true → แสดงแบบย่อ (การ์ดในหน้ารายการ)
 |   $inputClass / $labelClass → คลาสของธีม (ร้านค้า v4 = tp-input/sv4-label · ตลาดไทยพร้อมโนวา = nvm-input)
 |
 | โบนัส = ยอดรวมที่ต้องการ (ไม่ใช่ยอดที่บวกเพิ่ม) · ลดต่ำกว่าเดิมไม่ได้ · หักจากรายได้ร้านตอนแบ่งเงิน
 |
 | ⚖️ น้ำหนักของ (2026-12-20): $boost['weight'] = RiderCargoService::shopQuote() + enforced
 |   ตอนเรียกไรเดอร์ (ยังไม่มีงาน) ร้านกรอก/ยืนยันน้ำหนักได้ (package_weight_kg) · ของหนักต้องตั้งโบนัส ≥ ค่าของหนัก
 |   ตัวเลขบนหน้าเป็นตัวอย่าง — server ตรวจซ้ำตอนกดเรียก (HEAVY_SURCHARGE_REQUIRED)
 --}}
@php
    $compact = $compact ?? false;
    $inputClass = $inputClass ?? 'tp-input';
    $labelClass = $labelClass ?? 'sv4-label';
    $hints = collect($boost['sizes'] ?? [])->mapWithKeys(fn ($s) => [$s['value'] => (float) $s['suggested_bonus']])->all();
    $current = (float) ($boost['current_bonus'] ?? 0);
    $max = (float) ($boost['max_bonus'] ?? $current);
    $canBoost = (bool) ($boost['can_boost'] ?? false);
    $weight = is_array($boost['weight'] ?? null) ? $boost['weight'] : null;
    $weightInput = $weight !== null && empty($boost['job_open']);
@endphp

<div x-data="{
        size: @js($boost['package_size'] ?? 'small'),
        bonus: @js($current),
        min: @js($current),
        max: @js($max),
        hints: @js($hints),
        w: @js($weight),
        kg: @js($weight['entered_weight_kg'] ?? null),
        canBoost: @js($canBoost),
        pickSize() {
            const hint = Math.min(this.hints[this.size] ?? 0, this.max);
            // โบนัสใหม่ต้องเริ่มที่ ฿10 — คำแนะนำที่ต่ำกว่านั้นไม่เติมให้ (ไม่งั้นกดเรียกไรเดอร์ไม่ผ่าน)
            if (hint >= {{ \App\Services\ShippingService::MIN_CHARGE_FEE }} && hint > this.bonus) this.bonus = hint;
        },
        {{-- น้ำหนักที่ใช้คิด = max(จากสินค้า, ที่กรอก) — สูตรเดียวกับ DeliveryFeeCalculator::weightRule --}}
        weightKg() {
            if (!this.w) return 0;
            return Math.max(Number(this.w.computed_weight_kg) || 0, Number(this.kg) || 0);
        },
        required() {
            if (!this.w) return 0;
            const extra = Math.ceil(Math.round(Math.max(0, this.weightKg() - Number(this.w.free_kg)) * 1000) / 1000);
            const fee = extra * Number(this.w.per_kg);
            return fee > 0 ? Math.ceil(Math.round(Math.max(fee, Number(this.w.min_bonus) || 10) * 100) / 100) : 0;
        },
        {{-- บังคับโบนัส ≥ ค่าของหนักเฉพาะตอนเรียกไรเดอร์ (server บังคับที่จุดเดียวกัน) · ระหว่างรอไรเดอร์แสดงอย่างเดียว --}}
        enforce: @js($weightInput && $canBoost),
        overweight() {
            return !!this.w && Number(this.w.max_kg) > 0 && this.weightKg() > Number(this.w.max_kg);
        },
        minBonus() {
            return this.enforce ? Math.max(this.min, this.required()) : this.min;
        },
        syncHeavy() {
            const need = this.required();
            if (this.enforce && need > this.bonus) this.bonus = need;
        },
        {{-- รายได้ร้านจากออเดอร์นี้ไม่พอจ่ายค่าของหนัก (budget_max) → server ปฏิเสธแน่นอน บอกก่อนกดเรียก --}}
        blocked() {
            return @js($weightInput) && !!this.w && !!this.w.enforceable && this.w.budget_max !== null
                && this.required() > Number(this.w.budget_max);
        },
     }"
     x-init="syncHeavy()"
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

    @if($weight !== null)
        {{-- ⚖️ น้ำหนักของ + ค่าของหนัก --}}
        <div class="flex flex-col gap-1">
            @if($weightInput)
                <label class="flex flex-col gap-1">
                    <span class="{{ $labelClass }}" style="margin:0;">⚖️ น้ำหนักรวมโดยประมาณ (กก.)</span>
                    <input type="number" name="package_weight_kg" x-model.number="kg" @input="syncHeavy()" min="0" max="{{ (int) ($weight['max_input_kg'] ?? 500) }}" step="0.1"
                           inputmode="decimal" placeholder="{{ (float) $weight['computed_weight_kg'] > 0 ? number_format((float) $weight['computed_weight_kg'], 2) : 'เช่น 2.5' }}"
                           class="{{ $inputClass }} tp-num">
                </label>
            @endif
            <div class="leading-relaxed text-gray-500 dark:text-gray-400" style="font-size:11.5px;">
                น้ำหนักจากสินค้า {{ number_format((float) $weight['computed_weight_kg'], 2) }} กก.
                @if(($weight['missing_weight_count'] ?? 0) > 0)
                    · ไม่ทราบน้ำหนัก {{ (int) $weight['missing_weight_count'] }} รายการ — กรุณากรอกน้ำหนักรวมเอง
                @endif
                · เกิน {{ rtrim(rtrim(number_format((float) $weight['free_kg'], 2), '0'), '.') }} กก. คิดค่าของหนักกิโลละ ฿{{ number_format((float) $weight['per_kg'], 0) }} (ไรเดอร์ได้เต็ม)
            </div>
            <div x-show="required() > 0 || overweight()" x-cloak
                 class="rounded-lg border px-3 py-2 font-semibold"
                 :class="overweight() ? 'border-red-300 bg-red-50 text-red-700 dark:border-red-700 dark:bg-red-900/30 dark:text-red-300' : 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-300'"
                 style="font-size:12px;">
                <span x-show="overweight()">⚠️ ของหนัก <span class="tp-num" x-text="weightKg().toFixed(1)"></span> กก. เกินที่ไรเดอร์มอเตอร์ไซค์รับได้ ({{ rtrim(rtrim(number_format((float) $weight['max_kg'], 2), '0'), '.') }} กก.) — ควรแยกส่งหลายรอบ ไรเดอร์อาจไม่รับงาน</span>
                <span x-show="!overweight()">⚖️ ของหนัก <span class="tp-num" x-text="weightKg().toFixed(1)"></span> กก.</span>
                <span x-show="required() > 0">
                    · <span x-text="enforce ? 'ต้องให้โบนัสไรเดอร์อย่างน้อย' : 'ค่าของหนักที่ควรให้ไรเดอร์'"></span> <span class="tp-num" x-text="'฿' + required()"></span>
                    @if(empty($weight['enforceable'])) (ออเดอร์นี้ระบบหักเงินร้านไม่ได้ — กรุณาตกลงค่าของหนักกับไรเดอร์เอง) @endif
                </span>
            </div>
            <div x-show="blocked()" x-cloak role="alert"
                 class="rounded-lg border border-red-300 bg-red-50 px-3 py-2 font-semibold text-red-700 dark:border-red-700 dark:bg-red-900/30 dark:text-red-300"
                 style="font-size:12px;">
                ⛔ รายได้ร้านจากออเดอร์นี้ตั้งโบนัสได้สูงสุด <span class="tp-num" x-text="'฿' + Math.floor(Number(w?.budget_max) || 0)"></span>
                ไม่พอจ่ายค่าของหนัก <span class="tp-num" x-text="'฿' + required()"></span> — ลดน้ำหนัก/แยกส่ง หรือติดต่อแอดมิน
            </div>
        </div>
    @endif

    @if($canBoost)
        <label class="flex flex-col gap-1">
            <span class="{{ $labelClass }}" style="margin:0;">💰 โบนัสให้ไรเดอร์ (บาท)</span>
            <input type="number" name="rider_bonus" x-model.number="bonus" :min="minBonus()" :max="Math.max(max, required())" step="1"
                   inputmode="numeric" class="{{ $inputClass }} tp-num">
        </label>
        {{-- ปุ่มลัดโบนัส (2026-12-19 เจ้าของ: เงินที่ตั้งเริ่มที่ ฿10) — ไม่ต่ำกว่าโบนัสเดิม ไม่เกินเพดาน --}}
        <div class="flex flex-wrap gap-1.5">
            @foreach([10, 20, 30, 50, 100] as $chip)
                <button type="button" x-show="{{ $chip }} >= minBonus() && {{ $chip }} <= Math.max(max, required())"
                        @click="bonus = {{ $chip }}"
                        class="rounded-full border px-2.5 py-1 text-xs font-semibold transition"
                        :class="bonus === {{ $chip }} ? 'border-amber-500 bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : 'border-gray-200 dark:border-gray-700'">
                    ฿{{ $chip }}
                </button>
            @endforeach
            <button type="button" x-show="bonus > 0 && minBonus() === 0" @click="bonus = 0"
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
