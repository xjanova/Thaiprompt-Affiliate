{{--
    ช่องกรอกของแต่งเกียรติยศ 1 รายการ (ฟอร์มเพิ่ม + ฟอร์มแก้ในตาราง)
    $item = GiftItem|null (null = ฟอร์มเพิ่มใหม่)
--}}
@php
    $style = $item ? \App\Services\Gifts\CosmeticStyles::sanitize((string) $item->kind, (array) ($item->style ?? [])) : ['colors' => ['#D4A017', '#F5C542'], 'effect' => 'shimmer'];
@endphp
<label class="text-[11.5px] font-bold">รหัส
    <input type="text" name="code" maxlength="40" required pattern="[a-z0-9_]+" class="tp-input !w-full !min-h-[40px]" value="{{ $item?->code }}">
</label>
<label class="text-[11.5px] font-bold">ชนิด
    <select name="kind" class="tp-input !w-full !min-h-[40px]">
        @foreach(\App\Models\GiftItem::COSMETIC_KINDS as $kind)
            <option value="{{ $kind }}" @selected(($item?->kind ?? 'name_color') === $kind)>{{ \App\Models\GiftItem::KIND_LABELS[$kind] }}</option>
        @endforeach
    </select>
</label>
<label class="text-[11.5px] font-bold">ชื่อ
    <input type="text" name="name_th" maxlength="100" required class="tp-input !w-full !min-h-[40px]" value="{{ $item?->name_th }}">
</label>
<label class="text-[11.5px] font-bold">อีโมจิ/ไอคอน
    <input type="text" name="emoji" maxlength="16" required class="tp-input !w-full !min-h-[40px]" value="{{ $item?->emoji ?? '✨' }}">
</label>
<label class="text-[11.5px] font-bold">สี (#RRGGBB คั่นด้วย ,)
    <input type="text" name="colors" maxlength="120" required class="tp-input !w-full !min-h-[40px]" value="{{ implode(', ', $style['colors']) }}" placeholder="#D4A017, #F5C542">
</label>
<label class="text-[11.5px] font-bold">เอฟเฟกต์
    <select name="effect" class="tp-input !w-full !min-h-[40px]">
        @foreach(\App\Services\Gifts\CosmeticStyles::EFFECT_LABELS as $key => $label)
            <option value="{{ $key }}" @selected($style['effect'] === $key)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label class="text-[11.5px] font-bold">ราคา (฿)
    <input type="number" name="price_thb" min="10" step="1" required class="tp-input !w-full !min-h-[40px]" value="{{ $item ? (float) $item->price_thb : 29 }}">
</label>
<label class="text-[11.5px] font-bold">ใช้ได้ (วัน · ว่าง = ถาวร)
    <input type="number" name="duration_days" min="1" max="3650" step="1" class="tp-input !w-full !min-h-[40px]" value="{{ $item ? $item->duration_days : 30 }}">
</label>
<label class="text-[11.5px] font-bold">ลำดับ
    <input type="number" name="sort_order" min="0" step="1" class="tp-input !w-full !min-h-[40px]" value="{{ $item?->sort_order ?? 1000 }}">
</label>
<label class="text-[11.5px] font-bold flex items-center gap-[6px] min-h-[40px] mt-[16px]">
    <input type="hidden" name="is_active" value="0">
    <input type="checkbox" name="is_active" value="1" @checked($item?->is_active ?? true)> เปิดขาย
</label>
