{{-- ช่องกรอกร่วมของหน้าสร้าง/แก้ไขบริการ · $service = null ตอนสร้าง · ต้องอยู่ใน <form x-data="serviceForm()"> --}}
<x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label class="tr-label" for="sv-category">หมวดหมู่บริการ <span class="req">*</span></label>
            <select id="sv-category" name="category_id" required class="tr-select" @error('category_id') aria-invalid="true" @enderror>
                @unless($service)<option value="">-- เลือกหมวดหมู่ --</option>@endunless
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ old('category_id', $service?->category_id) == $category->id ? 'selected' : '' }}>{{ $category->icon }} {{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id')<p class="tr-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="tr-label" for="sv-name">ชื่อบริการ <span class="req">*</span></label>
            <input type="text" id="sv-name" name="name" value="{{ old('name', $service?->name) }}" required maxlength="255" class="tr-input" placeholder="เช่น นวดแผนไทย 60 นาที" @error('name') aria-invalid="true" @enderror>
            @error('name')<p class="tr-error">{{ $message }}</p>@enderror
        </div>
        @if($service)
            <div class="md:col-span-2">
                <label class="tr-label" for="sv-slug">URL Slug <span class="req">*</span></label>
                <input type="text" id="sv-slug" name="slug" value="{{ old('slug', $service->slug) }}" required maxlength="255" class="tr-input tr-code" @error('slug') aria-invalid="true" @enderror>
                @error('slug')<p class="tr-error">{{ $message }}</p>@enderror
            </div>
        @endif
        <div class="md:col-span-2">
            <label class="tr-label" for="sv-desc">คำอธิบาย <span class="req">*</span></label>
            <textarea id="sv-desc" name="description" rows="4" required class="tr-textarea" placeholder="รายละเอียดบริการ..." @error('description') aria-invalid="true" @enderror>{{ old('description', $service?->description) }}</textarea>
            @error('description')<p class="tr-error">{{ $message }}</p>@enderror
        </div>
    </div>
</x-royal.card>

<x-royal.card title="ราคาและค่าธรรมเนียม" icon="fa-baht-sign">
    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label class="tr-label" for="sv-price">ราคาพื้นฐาน (บาท) <span class="req">*</span></label>
            <input type="number" id="sv-price" name="base_price" x-model.number="price" value="{{ old('base_price', $service?->base_price ?? 1000) }}" required min="0" step="0.01" class="tr-input tr-num" @error('base_price') aria-invalid="true" @enderror>
            @error('base_price')<p class="tr-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="tr-label" for="sv-duration">ระยะเวลา (นาที) <span class="req">*</span></label>
            <input type="number" id="sv-duration" name="duration_minutes" value="{{ old('duration_minutes', $service?->duration_minutes ?? 60) }}" required min="1" step="1" class="tr-input tr-num" @error('duration_minutes') aria-invalid="true" @enderror>
            @error('duration_minutes')<p class="tr-error">{{ $message }}</p>@enderror
        </div>
    </div>

    <div class="tr-alert is-warning mt-5">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>ช่องด้านล่าง (ค่าแพลตฟอร์ม, Provider PV, Cashback, VAT, PV Value) <strong>ระบบยังไม่บันทึกค่าจากหน้านี้</strong></div>
    </div>

    <div class="grid md:grid-cols-2 2xl:grid-cols-3 gap-4 mt-4">
        @foreach([
            ['platform_fee_percentage', 'ค่าแพลตฟอร์ม (%)', 'platformFee', 10, 100, 'ค่าธรรมเนียมแพลตฟอร์ม (default: 10%)'],
            ['provider_pv_percentage', 'Provider PV (%)', 'providerPv', 5, 100, 'ค่าการตลาดของ Provider (ส่วนเสริมสำหรับบริการ)'],
            ['cashback_percentage', 'Cashback (%)', 'cashback', 0, 100, 'คืนเงินลูกค้า (Provider จ่าย)'],
            ['vat_percentage', 'VAT (%)', 'vat', 7, 100, 'ภาษีมูลค่าเพิ่ม (default: 7%)'],
            ['pv_value', 'PV Value (คะแนน)', 'pvValue', 0, null, 'PV สำหรับคำนวณค่าคอมมิชชั่นสายงาน (0 = ไม่มีคอม, หรือใช้ราคาเป็น PV)'],
        ] as [$field, $label, $model, $default, $max, $help])
            <div>
                <label class="tr-label" for="sv-{{ $field }}">{{ $label }}</label>
                <input type="number" id="sv-{{ $field }}" name="{{ $field }}" x-model.number="{{ $model }}" value="{{ old($field, $service?->{$field} ?? $default) }}" min="0" @if($max) max="{{ $max }}" @endif step="0.01" class="tr-input tr-num">
                <p class="tr-help">{{ $help }}</p>
            </div>
        @endforeach
    </div>
</x-royal.card>

<x-royal.card title="การตั้งค่า" icon="fa-gear">
    <div class="grid md:grid-cols-2 gap-4">
        {{-- hidden 0 ส่งค่าเมื่อปิดสวิตช์ ไม่เช่นนั้นปิดแล้วค่าเดิมค้าง --}}
        <label class="tr-option">
            <input type="hidden" name="requires_location" value="0">
            <input type="checkbox" class="tr-switch" name="requires_location" value="1" @checked(old('requires_location', $service?->requires_location ?? true))>
            <span><b class="block">ต้องระบุตำแหน่ง GPS</b><span class="tr-hint">บังคับให้ลูกค้าระบุตำแหน่งเพื่อคำนวณค่าระยะทาง</span></span>
        </label>
        <label class="tr-option">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" class="tr-switch" name="is_active" value="1" @checked(old('is_active', $service?->is_active ?? true))>
            <span><b class="block">เปิดใช้งานบริการ</b><span class="tr-hint">บริการที่ปิดใช้งานจะไม่แสดงในหน้าเว็บไซต์</span></span>
        </label>
    </div>
</x-royal.card>

@push('scripts')
<script>
function serviceForm() {
    return {
        // ค่าราคาในฟอร์ม
        price: {{ (float) old('base_price', $service?->base_price ?? 1000) }},
        platformFee: {{ (float) old('platform_fee_percentage', $service?->platform_fee_percentage ?? 10) }},
        providerPv: {{ (float) old('provider_pv_percentage', $service?->provider_pv_percentage ?? 5) }},
        cashback: {{ (float) old('cashback_percentage', $service?->cashback_percentage ?? 0) }},
        vat: {{ (float) old('vat_percentage', $service?->vat_percentage ?? 7) }},
        pvValue: {{ (float) old('pv_value', $service?->pv_value ?? 0) }}
    }
}
</script>
@endpush
