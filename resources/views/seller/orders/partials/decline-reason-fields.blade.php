{{--
 | ช่องเหตุผลที่ร้านยกเลิก/ปฏิเสธ/ไม่กดรับออเดอร์ (2026-12-23) — ฟอร์มทุกหน้าบนเว็บใช้ไฟล์นี้
 | รายการเหตุผลมาจาก App\Support\Shop\ShopDeclineReasons ที่เดียว (แอปและ LINE ใช้ชุดเดียวกัน)
 |
 |   $fieldId → id ของช่อง (หน้าเดียวมีหลายฟอร์มต้องไม่ซ้ำกัน)
 |   $keepOld → true = เติมค่าเดิม + ข้อความผิดพลาดเมื่อส่งไม่ผ่าน (หน้าที่มีหลายฟอร์มส่ง false ให้ฟอร์มที่ไม่ได้ส่ง)
 |   $inputClass / $labelClass / $errorClass / $textareaClass → คลาสของธีม (ร้านค้า V4 = ค่าเริ่มต้น · โนวา = nvm-*)
 |
 | ส่งไปกับฟอร์ม: reason_code (บังคับ) · reason (บังคับเฉพาะ "เหตุผลอื่น" — ข้ออื่นพิมพ์เพิ่มได้) — เซิร์ฟเวอร์ตรวจซ้ำทุกครั้ง
 --}}
@php
    $drId = $fieldId ?? 'decline-reason';
    $drKeep = $keepOld ?? true;
    $drInput = $inputClass ?? 'tp-input';
    $drTextarea = $textareaClass ?? $drInput;
    $drLabel = $labelClass ?? 'sv4-label';
    $drError = $errorClass ?? 'sv4-err';
    $drOther = \App\Support\Shop\ShopDeclineReasons::OTHER;
    $drCode = $drKeep && \App\Support\Shop\ShopDeclineReasons::exists(is_string(old('reason_code')) ? old('reason_code') : null) ? old('reason_code') : '';
    $drText = $drKeep && is_string(old('reason')) ? old('reason') : '';
@endphp
<div x-data="{ code: @js($drCode) }" style="display:flex; flex-direction:column; gap:12px; text-align:left;">
    <div>
        <label class="{{ $drLabel }}" for="{{ $drId }}-code">เหตุผล</label>
        <select id="{{ $drId }}-code" name="reason_code" class="{{ $drInput }}" required x-model="code">
            <option value="">เลือกเหตุผล</option>
            @foreach(\App\Support\Shop\ShopDeclineReasons::options() as $drOption)
                <option value="{{ $drOption['code'] }}" @selected($drCode === $drOption['code'])>{{ $drOption['label'] }}</option>
            @endforeach
        </select>
        @if($drKeep) @error('reason_code')<div class="{{ $drError }}">{{ $message }}</div>@enderror @endif
    </div>
    <div>
        <label class="{{ $drLabel }}" for="{{ $drId }}-text" x-text="code === @js($drOther) ? 'พิมพ์เหตุผล' : 'รายละเอียดเพิ่มเติม (ไม่บังคับ)'">รายละเอียดเพิ่มเติม (ไม่บังคับ)</label>
        <textarea id="{{ $drId }}-text" name="reason" class="{{ $drTextarea }}" rows="2" maxlength="{{ \App\Support\Shop\ShopDeclineReasons::MAX_TEXT }}"
                  :required="code === @js($drOther)" :minlength="code === @js($drOther) ? {{ \App\Support\Shop\ShopDeclineReasons::MIN_TEXT }} : null"
                  placeholder="ลูกค้าและแอดมินเห็นข้อความนี้">{{ $drText }}</textarea>
        @if($drKeep) @error('reason')<div class="{{ $drError }}">{{ $message }}</div>@enderror @endif
    </div>
</div>
