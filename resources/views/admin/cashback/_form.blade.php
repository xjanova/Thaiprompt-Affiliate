{{-- ช่องกรอกร่วมของหน้าสร้าง/แก้ไข Cashback · $cashback = null ตอนสร้าง · ต้องอยู่ใน <form x-data="{ type, valueType }"> --}}

<x-royal.section title="ประเภท Cashback" icon="fa-tags" hint="ใช้กับทุกสินค้า หรือเฉพาะสินค้า">
{{-- ประเภท --}}
<fieldset class="m-0 p-0 border-0">
    <legend class="tr-label">ประเภท Cashback <span class="req">*</span></legend>
    <div class="grid md:grid-cols-2 gap-3">
        <label class="tr-option">
            <input type="radio" class="tr-check" name="type" value="global" x-model="type" @checked(old('type', $cashback?->type ?? 'global') === 'global') required>
            <span>
                <b class="block"><i class="fas fa-globe text-tr-gold-ink" aria-hidden="true"></i> Global Cashback</b>
                <span class="tr-hint">ใช้กับทุกสินค้าในระบบ</span>
            </span>
        </label>
        <label class="tr-option">
            <input type="radio" class="tr-check" name="type" value="product" x-model="type" @checked(old('type', $cashback?->type) === 'product') required>
            <span>
                <b class="block"><i class="fas fa-box text-tr-gold-ink" aria-hidden="true"></i> Product-specific Cashback</b>
                <span class="tr-hint">ใช้กับสินค้าเฉพาะ</span>
            </span>
        </label>
    </div>
    @error('type')<p class="tr-error">{{ $message }}</p>@enderror
</fieldset>

{{-- สินค้า (เฉพาะแบบรายสินค้า) --}}
<div x-show="type === 'product'" x-transition>
    <label class="tr-label" for="cb-product">เลือกสินค้า <span class="req">*</span></label>
    <select id="cb-product" name="product_id" class="tr-select" @error('product_id') aria-invalid="true" @enderror>
        <option value="">-- เลือกสินค้า --</option>
        @foreach($products as $product)
            <option value="{{ $product->id }}" {{ old('product_id', $cashback?->product_id) == $product->id ? 'selected' : '' }}>
                {{ $product->name }} (฿{{ number_format($product->price, 2) }})
            </option>
        @endforeach
    </select>
    @error('product_id')<p class="tr-error">{{ $message }}</p>@enderror
</div>

</x-royal.section>

<x-royal.section title="อัตราและเงื่อนไข" icon="fa-percent">
{{-- ประเภทค่า --}}
<fieldset class="m-0 p-0 border-0">
    <legend class="tr-label">ประเภทค่า Cashback <span class="req">*</span></legend>
    <div class="grid md:grid-cols-2 gap-3">
        <label class="tr-option">
            <input type="radio" class="tr-check" name="value_type" value="percentage" x-model="valueType" @checked(old('value_type', $cashback?->value_type ?? 'percentage') === 'percentage') required>
            <span>
                <b class="block"><i class="fas fa-percent text-tr-gold-ink" aria-hidden="true"></i> เปอร์เซ็นต์ (%)</b>
                <span class="tr-hint">คิดจากยอดคำสั่งซื้อ</span>
            </span>
        </label>
        <label class="tr-option">
            <input type="radio" class="tr-check" name="value_type" value="fixed" x-model="valueType" @checked(old('value_type', $cashback?->value_type) === 'fixed') required>
            <span>
                <b class="block"><i class="fas fa-baht-sign text-tr-gold-ink" aria-hidden="true"></i> จำนวนคงที่ (THB)</b>
                <span class="tr-hint">Cashback เท่ากันทุกครั้ง</span>
            </span>
        </label>
    </div>
    @error('value_type')<p class="tr-error">{{ $message }}</p>@enderror
</fieldset>

{{-- ค่า Cashback --}}
<div>
    <label class="tr-label" for="cb-value">
        <span x-show="valueType === 'percentage'">เปอร์เซ็นต์ Cashback</span>
        <span x-show="valueType === 'fixed'">จำนวน Cashback</span>
        <span class="req">*</span>
    </label>
    <div class="tr-affix">
        <input id="cb-value" type="number" name="value" value="{{ old('value', $cashback?->value) }}" step="0.01" min="0" max="100" :max="valueType === 'percentage' ? 100 : 999999" required class="tr-input tr-num" placeholder="0.00" @error('value') aria-invalid="true" @enderror>
        <span x-text="valueType === 'percentage' ? '%' : 'THB'"></span>
    </div>
    <p class="tr-help">
        <span x-show="valueType === 'percentage'">ค่าต้องไม่เกิน 100%</span>
        <span x-show="valueType === 'fixed'">ระบุจำนวนเงินที่ต้องการคืน</span>
    </p>
    @error('value')<p class="tr-error">{{ $message }}</p>@enderror
</div>

<div class="grid md:grid-cols-2 gap-4">
    <div>
        <label class="tr-label" for="cb-min">ยอดขั้นต่ำที่ต้องซื้อ (THB)</label>
        <input id="cb-min" type="number" name="min_order_amount" value="{{ old('min_order_amount', $cashback?->min_order_amount) }}" step="0.01" min="0" class="tr-input tr-num" placeholder="0.00" @error('min_order_amount') aria-invalid="true" @enderror>
        <p class="tr-help">ยอดคำสั่งซื้อขั้นต่ำที่จะได้รับ Cashback</p>
        @error('min_order_amount')<p class="tr-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="tr-label" for="cb-max">Cashback สูงสุด (THB)</label>
        <input id="cb-max" type="number" name="max_cashback_amount" value="{{ old('max_cashback_amount', $cashback?->max_cashback_amount) }}" step="0.01" min="0" class="tr-input tr-num" placeholder="0.00" @error('max_cashback_amount') aria-invalid="true" @enderror>
        <p class="tr-help">จำนวน Cashback สูงสุดที่จะได้รับต่อคำสั่งซื้อ</p>
        @error('max_cashback_amount')<p class="tr-error">{{ $message }}</p>@enderror
    </div>
</div>

</x-royal.section>

<x-royal.section title="รายละเอียดและสถานะ" icon="fa-circle-info">
<div>
    <label class="tr-label" for="cb-desc">คำอธิบาย</label>
    <textarea id="cb-desc" name="description" rows="3" class="tr-textarea" placeholder="คำอธิบายเพิ่มเติมเกี่ยวกับ Cashback นี้" @error('description') aria-invalid="true" @enderror>{{ old('description', $cashback?->description) }}</textarea>
    @error('description')<p class="tr-error">{{ $message }}</p>@enderror
</div>

{{-- สถานะเปิดใช้: ตอนสร้างติ๊กไว้เสมอ --}}
<label class="flex items-center gap-3" for="is_active">
    <input type="checkbox" class="tr-switch" name="is_active" id="is_active" value="1" @checked(session()->hasOldInput() ? old('is_active') : ($cashback?->is_active ?? true))>
    <span class="font-semibold">{{ $cashback ? 'เปิดใช้งาน' : 'เปิดใช้งานทันทีหลังสร้าง' }}</span>
</label>
</x-royal.section>
