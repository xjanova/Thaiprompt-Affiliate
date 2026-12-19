{{--
    ช่องกรอกสติ๊กเกอร์ 1 รายการ (ใช้ทั้งฟอร์มเพิ่มและฟอร์มแก้ในตาราง)
    $item = GiftItem|null (null = ฟอร์มเพิ่มใหม่)
--}}
@php
    $animationLabels = [
        'heart' => 'หัวใจลอย', 'flower' => 'กลีบดอกไม้โปรย', 'coffee' => 'ไอกาแฟ', 'bouquet' => 'ช่อดอกไม้',
        'sports_car' => 'รถสปอร์ตวิ่งผ่าน', 'whale' => 'ปลาวาฬว่ายผ่าน', 'rocket' => 'จรวดพุ่ง', 'burst' => 'พลุระเบิด',
    ];
@endphp
<label style="font-size:11.5px; font-weight:700;">รหัส
    <input type="text" name="code" maxlength="40" required pattern="[a-z0-9_]+" class="tp-input" style="width:100%; min-height:40px;" value="{{ $item?->code }}">
</label>
<label style="font-size:11.5px; font-weight:700;">ชื่อ
    <input type="text" name="name_th" maxlength="100" required class="tp-input" style="width:100%; min-height:40px;" value="{{ $item?->name_th }}">
</label>
<label style="font-size:11.5px; font-weight:700;">อีโมจิ
    <input type="text" name="emoji" maxlength="16" required class="tp-input" style="width:100%; min-height:40px;" value="{{ $item?->emoji }}">
</label>
<label style="font-size:11.5px; font-weight:700;">ราคา (฿)
    <input type="number" name="price_thb" min="10" step="1" required class="tp-input" style="width:100%; min-height:40px;" value="{{ $item ? (float) $item->price_thb : 10 }}">
</label>
<label style="font-size:11.5px; font-weight:700;">ระดับ
    <select name="tier" class="tp-input" style="width:100%; min-height:40px;">
        @foreach(\App\Models\GiftItem::TIER_LABELS as $tier => $label)
            <option value="{{ $tier }}" @selected(($item?->tier ?? 'small') === $tier)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label style="font-size:11.5px; font-weight:700;">แอนิเมชัน
    <select name="animation" class="tp-input" style="width:100%; min-height:40px;">
        @foreach($animationLabels as $key => $label)
            <option value="{{ $key }}" @selected(($item?->animation ?? 'burst') === $key)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label style="font-size:11.5px; font-weight:700;">ลำดับ
    <input type="number" name="sort_order" min="0" step="1" class="tp-input" style="width:100%; min-height:40px;" value="{{ $item?->sort_order ?? 0 }}">
</label>
<label style="font-size:11.5px; font-weight:700; display:flex; align-items:center; gap:6px; min-height:40px; margin-top:16px;">
    <input type="hidden" name="is_active" value="0">
    <input type="checkbox" name="is_active" value="1" @checked($item?->is_active ?? true)> เปิดขาย
</label>
