{{-- ช่องกรอกร่วมของหน้าสร้าง/แก้ไขหมวดหมู่บริการ · $category = null ตอนสร้าง --}}
<div class="grid xl:grid-cols-3 gap-5 items-start" x-data="categoryForm()">
    <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info" class="xl:col-span-2">
        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="tr-label" for="name">ชื่อหมวดหมู่ <span class="req">*</span></label>
                <input type="text" id="name" name="name" value="{{ old('name', $category?->name) }}" required maxlength="255"
                       x-model="form.name" @input="updateSlug()" class="tr-input" placeholder="เช่น นวดและสปา" @error('name') aria-invalid="true" @enderror>
                @error('name')<p class="tr-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="tr-label" for="slug">URL Slug <span class="req">*</span></label>
                <input type="text" id="slug" name="slug" value="{{ old('slug', $category?->slug) }}" required maxlength="255"
                       x-model="form.slug" class="tr-input tr-code" placeholder="massage-and-spa" @error('slug') aria-invalid="true" @enderror>
                <p class="tr-help">URL slug จะถูกสร้างอัตโนมัติจากชื่อหมวดหมู่</p>
                @error('slug')<p class="tr-error">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2">
                <label class="tr-label" for="description">คำอธิบาย</label>
                <textarea id="description" name="description" rows="4" class="tr-textarea" placeholder="คำอธิบายหมวดหมู่บริการ" @error('description') aria-invalid="true" @enderror>{{ old('description', $category?->description) }}</textarea>
                @error('description')<p class="tr-error">{{ $message }}</p>@enderror
            </div>
        </div>
    </x-royal.card>

    <div class="grid gap-5">
        <x-royal.card title="การแสดงผล" icon="fa-palette">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="icon">ไอคอน (Emoji)</label>
                    <input type="text" id="icon" name="icon" value="{{ old('icon', $category?->icon) }}" maxlength="10" x-model="form.icon" class="tr-input text-center text-2xl" @error('icon') aria-invalid="true" @enderror>
                    <p class="tr-help">ใส่อีโมจิ 1 ตัวที่สื่อถึงหมวดนี้ (ใช้แสดงให้ลูกค้าเห็น)</p>
                    @error('icon')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="color">สีประจำหมวดหมู่</label>
                    <div class="flex items-center gap-3">
                        <input type="color" id="color" name="color" value="{{ old('color', $category?->color ?? '#9333EA') }}" x-model="form.color" class="h-11 w-16 flex-none rounded-lg border border-tr-field cursor-pointer bg-tr-surface">
                        <input type="text" :value="form.color" @input="form.color = $event.target.value" class="tr-input tr-code" placeholder="#9333EA" aria-label="รหัสสี">
                        <span class="flex-none w-12 h-11 rounded-lg flex items-center justify-center text-2xl border" :style="`background: ${form.color}33; border-color: ${form.color};`"><span x-text="form.icon"></span></span>
                    </div>
                    @error('color')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การตั้งค่า" icon="fa-gear">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="sort_order">ลำดับการแสดงผล</label>
                    <input type="number" id="sort_order" name="sort_order" value="{{ old('sort_order', $category?->sort_order ?? 0) }}" min="0" class="tr-input tr-num" @error('sort_order') aria-invalid="true" @enderror>
                    <p class="tr-help">ตัวเลขน้อยจะแสดงก่อน (หรือลากเรียงลำดับในหน้ารายการ)</p>
                    @error('sort_order')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-center gap-3">
                    {{-- ส่ง 0 เมื่อปิดสวิตช์ ไม่เช่นนั้นปิดใช้งานไม่ได้ --}}
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" class="tr-switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $category?->is_active ?? true))>
                    <span><b class="block">เปิดใช้งานหมวดหมู่</b><span class="tr-hint">หมวดหมู่ที่ปิดใช้งานจะไม่แสดงในหน้าเว็บไซต์</span></span>
                </label>
                @if($category)
                    <dl class="tr-dl">
                        <div><dt>บริการที่เปิดใช้</dt><dd>{{ number_format($category->active_services_count ?? 0) }}</dd></div>
                        <div><dt>อัพเดทล่าสุด</dt><dd>{{ $category->updated_at?->diffForHumans() ?? '-' }}</dd></div>
                    </dl>
                @endif
            </div>
        </x-royal.card>
    </div>
</div>

@push('scripts')
<script>
function categoryForm() {
    return {
        form: {
            name: @js(old('name', $category?->name) ?? ''),
            slug: @js(old('slug', $category?->slug) ?? ''),
            icon: @js(old('icon', $category?->icon) ?? ''),
            color: @js(old('color', $category?->color) ?? '#9333EA')
        },

        updateSlug() {
            this.form.slug = this.form.name.toLowerCase()
                .replace(/\s+/g, '-')           // แทนที่ช่องว่างด้วย -
                .replace(/[^\w\-ก-๙]+/g, '')    // เอาอักษรพิเศษออก
                .replace(/\-\-+/g, '-')         // แทนที่ -- หลายตัวด้วย -
                .replace(/^-+/, '')             // ตัด - หน้า
                .replace(/-+$/, '');            // ตัด - หลัง
        }
    }
}
</script>
@endpush
