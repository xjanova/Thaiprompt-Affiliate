{{-- ฟอร์มหมวดหมู่ซอฟต์แวร์ · รับ: $category (null = เพิ่มใหม่), $action --}}
@if($errors->any())
    <x-royal.alert tone="danger" title="ตรวจสอบข้อมูลอีกครั้ง" class="mb-4">
        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </x-royal.alert>
@endif

<form action="{{ $action }}" method="POST" class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
    @csrf
    @if($category) @method('PUT') @endif

    <x-royal.card title="ข้อมูลหมวดหมู่" icon="fa-tags" class="xl:col-span-2">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="tr-label" for="name">ชื่อหมวดหมู่ <span class="req">*</span></label>
                <input type="text" name="name" id="name" value="{{ old('name', $category?->name) }}" required maxlength="255" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="slug"><i class="fas fa-link" aria-hidden="true"></i> Slug</label>
                <input type="text" name="slug" id="slug" value="{{ old('slug', $category?->slug) }}" class="tr-input" placeholder="สร้างให้อัตโนมัติ">
            </div>
            <div class="md:col-span-2">
                <label class="tr-label" for="description">คำอธิบาย</label>
                <textarea name="description" id="description" rows="3" class="tr-textarea">{{ old('description', $category?->description) }}</textarea>
            </div>
            <div>
                <label class="tr-label" for="icon"><i class="fas fa-icons" aria-hidden="true"></i> ไอคอน</label>
                <input type="text" name="icon" id="icon" maxlength="100" value="{{ old('icon', $category?->icon) }}" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="image_url"><i class="fas fa-image" aria-hidden="true"></i> รูปภาพ (URL)</label>
                <input type="text" name="image_url" id="image_url" value="{{ old('image_url', $category?->image_url) }}" class="tr-input" placeholder="https://...">
            </div>
        </div>
    </x-royal.card>

    <x-royal.card title="การแสดงผล" icon="fa-eye">
        <div class="space-y-4">
            <div>
                <label class="tr-label" for="sort_order">ลำดับการแสดง</label>
                <input type="number" name="sort_order" id="sort_order" min="0" value="{{ old('sort_order', $category?->sort_order ?? 0) }}" class="tr-input">
            </div>
            <label class="tr-option">
                <input type="checkbox" name="is_active" value="1" class="tr-switch" {{ old('is_active', $category ? $category->is_active : true) ? 'checked' : '' }}>
                <span class="font-semibold">เปิดใช้งาน</span>
            </label>
            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
            <a href="{{ route('admin.software-categories.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
        </div>
    </x-royal.card>
</form>
