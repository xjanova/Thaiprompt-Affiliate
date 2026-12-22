{{-- ฟอร์มผลิตภัณฑ์ซอฟต์แวร์ ใช้ร่วมหน้าเพิ่ม/แก้ไข · รับ: $softwareProduct (null = เพิ่มใหม่), $categories, $action, $cancel --}}
@php($p = $softwareProduct)

@if($errors->any())
    <x-royal.alert tone="danger" title="ตรวจสอบข้อมูลอีกครั้ง" class="mb-4">
        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </x-royal.alert>
@endif

<form action="{{ $action }}" method="POST" class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start"
      x-data="{
          mainImage: @js((string) old('main_image_url', $p?->main_image_url)),
          gallery: @js(array_values((array) old('gallery_images', $p?->gallery_images ?? []))),
          features: @js(array_values((array) old('features', $p?->features ?? []))),
      }">
    @csrf
    @if($p) @method('PUT') @endif

    <div class="xl:col-span-2 space-y-4 md:space-y-5">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="tr-label" for="name">ชื่อผลิตภัณฑ์ <span class="req">*</span></label>
                    <input type="text" name="name" id="name" value="{{ old('name', $p?->name) }}" required maxlength="255" class="tr-input" placeholder="ระบบจัดการ...">
                </div>
                <div>
                    <label class="tr-label" for="slug"><i class="fas fa-link" aria-hidden="true"></i> Slug</label>
                    <input type="text" name="slug" id="slug" value="{{ old('slug', $p?->slug) }}" class="tr-input" placeholder="สร้างให้อัตโนมัติ">
                </div>
                <div>
                    <label class="tr-label" for="category_id"><i class="fas fa-tag" aria-hidden="true"></i> หมวดหมู่</label>
                    <select name="category_id" id="category_id" class="tr-select">
                        <option value="">ไม่ระบุ</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" {{ old('category_id', $p?->category_id) == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label" for="short_description">คำอธิบายสั้น</label>
                    <textarea name="short_description" id="short_description" rows="2" class="tr-textarea" placeholder="คำอธิบายสั้นๆ สำหรับแสดงในการ์ด">{{ old('short_description', $p?->short_description) }}</textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label" for="description">คำอธิบายแบบเต็ม</label>
                    <textarea name="description" id="description" rows="6" class="tr-textarea" placeholder="คำอธิบายโดยละเอียด">{{ old('description', $p?->description) }}</textarea>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="รูปภาพ" icon="fa-images">
            <div class="space-y-4">
                <div>
                    <label class="tr-label" for="main_image_url"><i class="fas fa-image" aria-hidden="true"></i> รูปภาพหลัก (URL)</label>
                    <input type="url" name="main_image_url" id="main_image_url" x-model="mainImage" value="{{ old('main_image_url', $p?->main_image_url) }}" class="tr-input" placeholder="https://...">
                    <template x-if="mainImage"><img :src="mainImage" alt="ตัวอย่างรูปหลัก" class="mt-3 w-full max-w-md h-48 object-cover rounded-xl"></template>
                </div>
                <div>
                    <span class="tr-label">แกลเลอรี่ (URL)</span>
                    <template x-for="(img, index) in gallery" :key="index">
                        <div class="flex gap-2 mb-2">
                            <input type="url" :name="'gallery_images[' + index + ']'" x-model="gallery[index]" class="tr-input flex-1" placeholder="https://..." aria-label="ลิงก์รูปในแกลเลอรี่">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="gallery.splice(index, 1)" aria-label="ลบรูปนี้" title="ลบรูปนี้"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                        </div>
                    </template>
                    <button type="button" class="tr-btn tr-btn-sm" @click="gallery.push('')"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มรูปภาพ</button>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="คุณสมบัติ" icon="fa-list-check">
            <template x-for="(feature, index) in features" :key="index">
                <div class="flex gap-2 mb-2">
                    <input type="text" :name="'features[' + index + ']'" x-model="features[index]" class="tr-input flex-1" placeholder="คุณสมบัติ..." aria-label="คุณสมบัติ">
                    <button type="button" class="tr-btn tr-btn-danger-outline" @click="features.splice(index, 1)" aria-label="ลบคุณสมบัตินี้" title="ลบคุณสมบัตินี้"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                </div>
            </template>
            <button type="button" class="tr-btn tr-btn-sm" @click="features.push('')"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มคุณสมบัติ</button>
        </x-royal.card>
    </div>

    <div class="space-y-4 md:space-y-5">
        <x-royal.card title="ราคา" icon="fa-coins">
            <div class="space-y-4">
                <div>
                    <label class="tr-label" for="base_price">ราคาเริ่มต้น <span class="req">*</span></label>
                    <input type="number" name="base_price" id="base_price" value="{{ old('base_price', $p?->base_price) }}" required min="0" step="0.01" class="tr-input tr-num" placeholder="0.00">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="tr-label" for="currency">สกุลเงิน</label>
                        <select name="currency" id="currency" class="tr-select">
                            @foreach(['THB', 'USD', 'EUR'] as $cur)
                                <option value="{{ $cur }}" {{ old('currency', $p?->currency ?? 'THB') == $cur ? 'selected' : '' }}>{{ $cur }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="price_label">ป้ายราคา</label>
                        <input type="text" name="price_label" id="price_label" maxlength="50" value="{{ old('price_label', $p?->price_label) }}" class="tr-input" placeholder="เริ่มต้น / ต่อเดือน">
                    </div>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ข้อมูลเพิ่มเติม" icon="fa-sliders">
            <div class="space-y-4">
                <div>
                    <label class="tr-label" for="demo_url">URL สาธิต</label>
                    <input type="url" name="demo_url" id="demo_url" value="{{ old('demo_url', $p?->demo_url) }}" class="tr-input" placeholder="https://demo...">
                </div>
                <div>
                    <label class="tr-label" for="documentation_url">URL เอกสาร</label>
                    <input type="url" name="documentation_url" id="documentation_url" value="{{ old('documentation_url', $p?->documentation_url) }}" class="tr-input" placeholder="https://docs...">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="tr-label" for="estimated_delivery_days">ส่งมอบ (วัน)</label>
                        <input type="number" name="estimated_delivery_days" id="estimated_delivery_days" min="0" value="{{ old('estimated_delivery_days', $p?->estimated_delivery_days) }}" class="tr-input" placeholder="7">
                    </div>
                    <div>
                        <label class="tr-label" for="sort_order">ลำดับการแสดง</label>
                        <input type="number" name="sort_order" id="sort_order" min="0" value="{{ old('sort_order', $p?->sort_order) }}" class="tr-input" placeholder="0">
                    </div>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ตัวเลือก" icon="fa-toggle-on">
            <div class="space-y-2">
                @foreach(['is_active' => ['เปิดใช้งาน', true], 'is_featured' => ['แนะนำ', false], 'is_customizable' => ['กำหนดเองได้', false], 'requires_consultation' => ['ต้องการคำปรึกษา', false]] as $field => [$label, $default])
                    <label class="tr-option">
                        <input type="checkbox" name="{{ $field }}" value="1" class="tr-switch" {{ old($field, $p ? $p->{$field} : $default) ? 'checked' : '' }}>
                        <span class="font-semibold">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            <div class="mt-4 space-y-2">
                <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $p ? 'บันทึกการเปลี่ยนแปลง' : 'บันทึกผลิตภัณฑ์' }}</button>
                <a href="{{ $cancel }}" class="tr-btn tr-btn-block">ยกเลิก</a>
            </div>
        </x-royal.card>
    </div>
</form>
