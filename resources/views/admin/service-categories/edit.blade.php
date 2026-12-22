@extends('layouts.admin-v3')

@section('title', 'แก้ไขหมวดหมู่บริการ')

@section('content')
<div class="" x-data="categoryForm()">
    {{-- Header --}}
    <div class="mb-6">
        <a href="{{ route('admin.service-categories.index') }}"
           class="inline-flex items-center gap-2 text-tr-muted hover:text-tr-gold-ink transition-colors mb-4">
            <i class="fas fa-arrow-left"></i>
            <span>กลับไปหน้ารายการ</span>
        </a>

        <div class="border border-tr-border rounded-xl p-6 bg-tr-surface">
            <h1 class="text-2xl font-bold text-tr-ink">
                <i class="fas fa-edit mr-3"></i>แก้ไขหมวดหมู่บริการ
            </h1>
            <p class="mt-2 text-sm text-tr-muted">
                แก้ไขข้อมูลหมวดหมู่ "{{ $category->name }}"
            </p>
        </div>
    </div>

    {{-- Form --}}
    <form action="{{ route('admin.service-categories.update', $category) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="space-y-6">
            {{-- Basic Information --}}
            <div class="border border-tr-border rounded-xl overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink">
                        <i class="fas fa-info-circle mr-2 text-tr-gold-ink"></i>
                        ข้อมูลพื้นฐาน
                    </h2>
                </div>

                <div class="p-6 space-y-6">
                    {{-- Category Name --}}
                    <div>
                        <label for="name" class="block text-sm font-semibold text-tr-ink mb-2">
                            ชื่อหมวดหมู่ <span class="text-tr-danger">*</span>
                        </label>
                        <input type="text"
                               id="name"
                               name="name"
                               value="{{ old('name', $category->name) }}"
                               required
                               @input="updateSlug()"
                               x-model="form.name"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent text-tr-ink placeholder-tr-muted transition-all duration-200 bg-tr-surface"
                               placeholder="เช่น นวดและสปา">
                        @error('name')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Slug --}}
                    <div>
                        <label for="slug" class="block text-sm font-semibold text-tr-ink mb-2">
                            URL Slug <span class="text-tr-danger">*</span>
                        </label>
                        <input type="text"
                               id="slug"
                               name="slug"
                               value="{{ old('slug', $category->slug) }}"
                               required
                               x-model="form.slug"
                               class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent text-tr-ink placeholder-tr-muted transition-all duration-200 font-mono bg-tr-surface"
                               placeholder="massage-and-spa">
                        <p class="mt-1 text-xs text-tr-muted">
                            <i class="fas fa-info-circle mr-1"></i>
                            URL slug จะถูกสร้างอัตโนมัติจากชื่อหมวดหมู่
                        </p>
                        @error('slug')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Description --}}
                    <div>
                        <label for="description" class="block text-sm font-semibold text-tr-ink mb-2">
                            คำอธิบาย
                        </label>
                        <textarea id="description"
                                  name="description"
                                  rows="3"
                                  class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent text-tr-ink placeholder-tr-muted transition-all duration-200 bg-tr-surface"
                                  placeholder="คำอธิบายหมวดหมู่บริการ">{{ old('description', $category->description) }}</textarea>
                        @error('description')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- Appearance Settings --}}
            <div class="border border-tr-border rounded-xl overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink">
                        <i class="fas fa-palette mr-2 text-tr-gold-ink"></i>
                        การแสดงผล
                    </h2>
                </div>

                <div class="p-6 space-y-6">
                    {{-- Icon (Emoji) --}}
                    <div>
                        <label for="icon" class="block text-sm font-semibold text-tr-ink mb-2">
                            ไอคอน (Emoji)
                        </label>
                        <div class="flex items-center gap-4">
                            <input type="text"
                                   id="icon"
                                   name="icon"
                                   value="{{ old('icon', $category->icon) }}"
                                   maxlength="10"
                                   x-model="form.icon"
                                   class="w-32 px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent text-tr-ink text-center text-2xl transition-all duration-200 bg-tr-surface"
                                   placeholder="💆">
                            <div class="flex-1">
                                <p class="text-sm text-tr-muted">
                                    ตัวอย่าง: 💆 (นวด), 🧹 (ทำความสะอาด), 🚚 (จัดส่ง), 🍕 (อาหาร)
                                </p>
                            </div>
                        </div>
                        @error('icon')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Color Picker --}}
                    <div>
                        <label for="color" class="block text-sm font-semibold text-tr-ink mb-2">
                            สีประจำหมวดหมู่
                        </label>
                        <div class="flex items-center gap-4">
                            <input type="color"
                                   id="color"
                                   name="color"
                                   value="{{ old('color', $category->color) }}"
                                   x-model="form.color"
                                   class="h-12 w-24 rounded-xl border-2 border-tr-field cursor-pointer">
                            <div class="flex-1">
                                <input type="text"
                                       :value="form.color"
                                       @input="form.color = $event.target.value"
                                       class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent text-tr-ink font-mono transition-all duration-200 bg-tr-surface"
                                       placeholder="#9333EA">
                            </div>
                            {{-- Color Preview --}}
                            <div class="w-24 h-12 rounded-xl flex items-center justify-center text-2xl"
                                 :style="`background: linear-gradient(135deg, ${form.color}CC, ${form.color}FF);`">
                                <span x-text="form.icon || '📦'"></span>
                            </div>
                        </div>
                        @error('color')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Image Upload --}}
                    <div>
                        <label for="image" class="block text-sm font-semibold text-tr-ink mb-2">
                            รูปภาพหมวดหมู่
                        </label>

                        {{-- Current Image --}}
                        @if($category->image_path)
                            <div class="mb-4 inline-block">
                                <div class="relative">
                                    <img src="{{ asset('storage/' . $category->image_path) }}"
                                         alt="{{ $category->name }}"
                                         class="w-32 h-32 rounded-xl object-cover border-2 border-tr-border">
                                    <div class="absolute -top-2 -right-2">
                                        <span class="inline-flex items-center px-2 py-1 text-tr-info text-xs font-semibold rounded-lg bg-tr-info-soft">
                                            รูปปัจจุบัน
                                        </span>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="flex items-start gap-4">
                            <div class="flex-1">
                                <input type="file"
                                       id="image"
                                       name="image"
                                       accept="image/*"
                                       @change="previewImage($event)"
                                       class="block w-full text-sm text-tr-ink file:mr-4 file:py-3 file:px-6 file:rounded-xl file:border-0 file:text-sm file:font-semibold file:bg-tr-raised file:text-tr-gold-ink hover:file:bg-tr-raised file:cursor-pointer cursor-pointer border border-tr-field rounded-xl transition-all duration-200 bg-tr-surface">
                                <p class="mt-1 text-xs text-tr-muted">
                                    อัพโหลดรูปใหม่เพื่อเปลี่ยน (PNG, JPG, GIF - แนะนำ 500x500px)
                                </p>
                            </div>
                            {{-- New Image Preview --}}
                            <div x-show="form.imagePreview"
                                 class="w-24 h-24 rounded-xl border-2 border-tr-gold-line overflow-hidden bg-tr-sunken">
                                <img :src="form.imagePreview" alt="Preview" class="w-full h-full object-cover">
                            </div>
                        </div>
                        @error('image')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- Settings --}}
            <div class="border border-tr-border rounded-xl overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink">
                        <i class="fas fa-cog mr-2 text-tr-gold-ink"></i>
                        การตั้งค่า
                    </h2>
                </div>

                <div class="p-6 space-y-4">
                    {{-- Sort Order --}}
                    <div>
                        <label for="sort_order" class="block text-sm font-semibold text-tr-ink mb-2">
                            ลำดับการแสดงผล
                        </label>
                        <input type="number"
                               id="sort_order"
                               name="sort_order"
                               value="{{ old('sort_order', $category->sort_order) }}"
                               min="0"
                               class="w-full md:w-48 px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent text-tr-ink transition-all duration-200 bg-tr-surface">
                        <p class="mt-1 text-xs text-tr-muted">
                            <i class="fas fa-info-circle mr-1"></i>
                            ตัวเลขน้อยจะแสดงก่อน (หรือลากเรียงลำดับในหน้ารายการ)
                        </p>
                        @error('sort_order')
                            <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Is Active Toggle --}}
                    <div class="flex items-center justify-between p-4 rounded-xl bg-tr-sunken">
                        <div>
                            <label for="is_active" class="text-sm font-semibold text-tr-ink">
                                เปิดใช้งานหมวดหมู่
                            </label>
                            <p class="text-xs text-tr-muted mt-1">
                                หมวดหมู่ที่ปิดใช้งานจะไม่แสดงในหน้าเว็บไซต์
                            </p>
                        </div>
                        <div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox"
                                       id="is_active"
                                       name="is_active"
                                       value="1"
                                       {{ old('is_active', $category->is_active) ? 'checked' : '' }}
                                       class="sr-only peer">
                                <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[4px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:bg-tr-navy bg-tr-sunken"></div>
                            </label>
                        </div>
                    </div>

                    {{-- Statistics (Read-only) --}}
                    <div class="p-4 border border-tr-info rounded-xl bg-tr-info-soft">
                        <div class="flex items-start gap-3">
                            <div class="flex-shrink-0">
                                <i class="fas fa-chart-bar text-tr-info text-xl"></i>
                            </div>
                            <div class="flex-1">
                                <h4 class="text-sm font-semibold text-tr-info mb-2">
                                    สถิติการใช้งาน
                                </h4>
                                <div class="grid grid-cols-2 gap-3 text-sm">
                                    <div>
                                        <span class="text-tr-info">บริการที่เปิดใช้:</span>
                                        <span class="font-semibold text-tr-info ml-1">
                                            {{ $category->active_services_count ?? 0 }}
                                        </span>
                                    </div>
                                    <div>
                                        <span class="text-tr-info">อัพเดทล่าสุด:</span>
                                        <span class="font-semibold text-tr-info ml-1">
                                            {{ $category->updated_at?->diffForHumans() ?? '-' }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Form Actions --}}
            <div class="flex flex-col sm:flex-row items-center gap-4">
                <button type="submit"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl font-semibold transform transition-all duration-200 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-save"></i>
                    <span>บันทึกการเปลี่ยนแปลง</span>
                </button>

                <a href="{{ route('admin.service-categories.index') }}"
                   class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-8 py-4 text-tr-ink border border-tr-border rounded-xl font-semibold shadow transition-all duration-200 bg-tr-surface">
                    <i class="fas fa-times"></i>
                    <span>ยกเลิก</span>
                </a>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
function categoryForm() {
    return {
        form: {
            name: '{{ old('name', $category->name) }}',
            slug: '{{ old('slug', $category->slug) }}',
            icon: '{{ old('icon', $category->icon) }}',
            color: '{{ old('color', $category->color) }}',
            imagePreview: null
        },

        updateSlug() {
            // แปลงภาษาไทยเป็น Romanization (ง่ายๆ)
            let slug = this.form.name.toLowerCase()
                .replace(/\s+/g, '-')           // แทนที่ช่องว่างด้วย -
                .replace(/[^\w\-ก-๙]+/g, '')    // เอาอักษรพิเศษออก
                .replace(/\-\-+/g, '-')         // แทนที่ -- หลายตัวด้วย -
                .replace(/^-+/, '')             // ตัด - หน้า
                .replace(/-+$/, '');            // ตัด - หลัง

            this.form.slug = slug;
        },

        previewImage(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    this.form.imagePreview = e.target.result;
                };
                reader.readAsDataURL(file);
            }
        }
    }
}
</script>
@endpush
