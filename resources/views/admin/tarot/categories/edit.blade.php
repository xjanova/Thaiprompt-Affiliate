@extends('layouts.admin-v3')

@section('title', 'แก้ไขหมวดหมู่ - ' . $category->name_th)

@section('content')
<div class="" x-data="categoryForm()">
    {{-- Header --}}
    <div class="mb-8">
        <div class="flex items-center gap-4">
            <a href="{{ route('admin.tarot.categories.index') }}"
               class="p-2 rounded-xl hover:bg-tr-sunken transition-all bg-tr-sunken">
                <i class="fas fa-arrow-left text-tr-muted"></i>
            </a>
            <div>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center"
                         style="background: {{ $category->color ?? '#8B5CF6' }};">
                        <i class="fas {{ $category->icon ?? 'fa-star' }} text-white text-xl"></i>
                    </div>
                    แก้ไขหมวดหมู่
                </h1>
                <p class="text-tr-muted mt-1 ml-16">
                    {{ $category->name_th }}
                </p>
            </div>
        </div>
    </div>

    <form action="{{ route('admin.tarot.categories.update', $category->id) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Main Form --}}
            <div class="lg:col-span-2 space-y-6">
                {{-- Basic Info --}}
                <div class="p-6 tr-card">
                    <h2 class="text-lg font-bold text-tr-ink mb-6 flex items-center gap-2">
                        <i class="fas fa-info-circle text-tr-info"></i>
                        ข้อมูลพื้นฐาน
                    </h2>

                    <div class="space-y-6">
                        {{-- Names --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">
                                    ชื่อภาษาไทย <span class="text-tr-danger">*</span>
                                </label>
                                <input type="text"
                                       name="name_th"
                                       value="{{ old('name_th', $category->name_th) }}"
                                       required
                                       placeholder="เช่น ความรัก"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface">
                                @error('name_th')
                                    <p class="text-tr-danger text-sm mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">
                                    ชื่อภาษาอังกฤษ <span class="text-tr-danger">*</span>
                                </label>
                                <input type="text"
                                       name="name_en"
                                       value="{{ old('name_en', $category->name_en) }}"
                                       required
                                       placeholder="e.g. Love"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface">
                                @error('name_en')
                                    <p class="text-tr-danger text-sm mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- Descriptions --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">
                                    คำอธิบายภาษาไทย
                                </label>
                                <textarea name="description_th"
                                          rows="3"
                                          placeholder="อธิบายหมวดหมู่นี้..."
                                          class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all resize-none bg-tr-surface">{{ old('description_th', $category->description_th) }}</textarea>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">
                                    คำอธิบายภาษาอังกฤษ
                                </label>
                                <textarea name="description_en"
                                          rows="3"
                                          placeholder="Describe this category..."
                                          class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all resize-none bg-tr-surface">{{ old('description_en', $category->description_en) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Appearance --}}
                <div class="p-6 tr-card">
                    <h2 class="text-lg font-bold text-tr-ink mb-6 flex items-center gap-2">
                        <i class="fas fa-palette text-tr-gold-ink"></i>
                        ลักษณะที่ปรากฏ
                    </h2>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        {{-- Icon --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                ไอคอน (Font Awesome)
                            </label>
                            <div class="flex gap-3">
                                <input type="text"
                                       name="icon"
                                       x-model="icon"
                                       value="{{ old('icon', $category->icon) }}"
                                       placeholder="fa-heart"
                                       class="flex-1 px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface">
                                <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-ink text-xl"
                                     :style="{ background: color }">
                                    <i class="fas" :class="icon"></i>
                                </div>
                            </div>
                            <p class="text-xs text-tr-muted mt-2">
                                <i class="fas fa-info-circle mr-1"></i>
                                ใช้ชื่อ Font Awesome เช่น fa-heart, fa-star, fa-briefcase
                            </p>

                            {{-- Quick Icon Picker --}}
                            <div class="mt-3">
                                <p class="text-xs text-tr-muted mb-2">เลือกด่วน:</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach(['fa-heart', 'fa-star', 'fa-briefcase', 'fa-coins', 'fa-users', 'fa-graduation-cap', 'fa-plane', 'fa-home', 'fa-gem', 'fa-moon'] as $iconOption)
                                        <button type="button"
                                                @click="icon = '{{ $iconOption }}'"
                                                class="w-10 h-10 rounded-lg hover:bg-tr-raised flex items-center justify-center transition-colors bg-tr-sunken"
                                                :class="{ 'ring-2 ring-tr-gold-line': icon === '{{ $iconOption }}' }">
                                            <i class="fas {{ $iconOption }} text-tr-muted"></i>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        {{-- Color --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                สีประจำหมวดหมู่
                            </label>
                            <div class="flex gap-3 items-center">
                                <input type="color"
                                       name="color"
                                       x-model="color"
                                       value="{{ old('color', $category->color) }}"
                                       class="w-20 h-12 rounded-xl border border-tr-field cursor-pointer">
                                <input type="text"
                                       x-model="color"
                                       class="flex-1 px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all font-mono uppercase bg-tr-surface">
                            </div>

                            {{-- Quick Color Picker --}}
                            <div class="mt-3">
                                <p class="text-xs text-tr-muted mb-2">เลือกด่วน:</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach(['#EF4444', '#F97316', '#EAB308', '#22C55E', '#14B8A6', '#3B82F6', '#8B5CF6', '#EC4899', '#6B7280', '#1F2937'] as $colorOption)
                                        <button type="button"
                                                @click="color = '{{ $colorOption }}'"
                                                class="w-8 h-8 rounded-lg transition-transform"
                                                style="background: {{ $colorOption }};"
                                                :class="{ 'ring-2 ring-offset-2 ring-tr-border': color === '{{ $colorOption }}' }">
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Pricing --}}
                <div class="p-6 tr-card">
                    <h2 class="text-lg font-bold text-tr-ink mb-6 flex items-center gap-2">
                        <i class="fas fa-baht-sign text-tr-success"></i>
                        การตั้งราคา
                    </h2>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                ราคา (บาท) <span class="text-tr-danger">*</span>
                            </label>
                            <div class="relative">
                                <span class="absolute left-4 top-1/2 -translate-y-1/2 text-tr-muted">฿</span>
                                <input type="number"
                                       name="price"
                                       x-model="price"
                                       value="{{ old('price', $category->price) }}"
                                       step="1"
                                       min="0"
                                       required
                                       class="w-full pl-10 pr-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface">
                            </div>
                            <p class="text-xs text-tr-muted mt-2">
                                <i class="fas fa-info-circle mr-1"></i>
                                กำหนดเป็น 0 เพื่อให้ใช้งานฟรี
                            </p>
                        </div>

                        <div class="flex items-center">
                            <label class="flex items-center gap-3 cursor-pointer group">
                                <div class="relative">
                                    <input type="checkbox"
                                           name="is_free_first"
                                           value="1"
                                           x-model="isFreeFirst"
                                           :disabled="price == 0"
                                           {{ $category->is_free_first ? 'checked' : '' }}
                                           class="sr-only peer">
                                    <div class="w-12 h-7 rounded-full peer-checked:bg-tr-success-fill transition-colors peer-disabled:opacity-50 bg-tr-sunken"></div>
                                    <div class="absolute left-1 top-1 w-5 h-5 rounded-full shadow transition-transform peer-checked:translate-x-5 bg-tr-surface"></div>
                                </div>
                                <div>
                                    <span class="text-sm font-medium text-tr-ink">ฟรีครั้งแรกต่อวัน</span>
                                    <p class="text-xs text-tr-muted">ผู้ใช้สามารถดูดวงฟรี 1 ครั้ง/วัน</p>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Sidebar --}}
            <div class="space-y-6">
                {{-- Preview --}}
                <div class="p-6 tr-card">
                    <h2 class="text-lg font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-eye text-tr-gold-ink"></i>
                        ตัวอย่าง
                    </h2>

                    <div class="rounded-xl overflow-hidden border border-tr-border">
                        <div class="h-16 relative" :style="{ background: 'linear-gradient(135deg, ' + color + '40, ' + color + '20)' }">
                            <div class="absolute bottom-3 left-4">
                                <div class="w-10 h-10 rounded-lg flex items-center justify-center text-tr-ink"
                                     :style="{ background: color }">
                                    <i class="fas" :class="icon"></i>
                                </div>
                            </div>
                        </div>
                        <div class="p-4 bg-tr-surface">
                            <h3 class="font-bold text-tr-ink" x-text="nameTh || 'ชื่อหมวดหมู่'"></h3>
                            <template x-if="price > 0">
                                <div class="mt-2">
                                    <span class="text-lg font-bold text-tr-ink">฿<span x-text="Number(price).toLocaleString()"></span></span>
                                    <template x-if="isFreeFirst">
                                        <span class="text-xs text-tr-success ml-2">ฟรีครั้งแรก</span>
                                    </template>
                                </div>
                            </template>
                            <template x-if="price == 0">
                                <div class="mt-2 text-lg font-bold text-tr-success">
                                    <i class="fas fa-gift mr-1"></i> ฟรี
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Status --}}
                <div class="p-6 tr-card">
                    <h2 class="text-lg font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-toggle-on text-tr-info"></i>
                        สถานะ
                    </h2>

                    <label class="flex items-center gap-3 cursor-pointer group">
                        <div class="relative">
                            <input type="checkbox"
                                   name="is_active"
                                   value="1"
                                   {{ $category->is_active ? 'checked' : '' }}
                                   class="sr-only peer">
                            <div class="w-12 h-7 rounded-full peer-checked:bg-tr-success-fill transition-colors bg-tr-sunken"></div>
                            <div class="absolute left-1 top-1 w-5 h-5 rounded-full shadow transition-transform peer-checked:translate-x-5 bg-tr-surface"></div>
                        </div>
                        <div>
                            <span class="text-sm font-medium text-tr-ink">เปิดใช้งาน</span>
                            <p class="text-xs text-tr-muted">แสดงหมวดหมู่ให้ผู้ใช้เลือก</p>
                        </div>
                    </label>
                </div>

                {{-- Meta Info --}}
                <div class="p-6 tr-card">
                    <h2 class="text-lg font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-clock text-tr-muted"></i>
                        ข้อมูลเพิ่มเติม
                    </h2>

                    <div class="space-y-3 text-sm">
                        <div class="flex justify-between">
                            <span class="text-tr-muted">สร้างเมื่อ</span>
                            <span class="text-tr-ink">{{ $category->created_at->thaidate('j M Y') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">แก้ไขล่าสุด</span>
                            <span class="text-tr-ink">{{ $category->updated_at->thaidate('j M Y') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">ID</span>
                            <span class="text-tr-ink font-mono">#{{ $category->id }}</span>
                        </div>
                    </div>
                </div>

                {{-- Actions --}}
                <div class="p-6 tr-card">
                    <button type="submit"
                            class="w-full px-6 py-3 font-semibold rounded-xl transition-all flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-save"></i>
                        บันทึกการแก้ไข
                    </button>
                    <a href="{{ route('admin.tarot.categories.index') }}"
                       class="w-full mt-3 px-6 py-3 hover:bg-tr-sunken text-tr-ink font-medium rounded-xl transition-colors flex items-center justify-center gap-2 bg-tr-sunken">
                        <i class="fas fa-times"></i>
                        ยกเลิก
                    </a>
                </div>

                {{-- Danger Zone --}}
                <div class="p-6 border-tr-danger tr-card">
                    <h2 class="text-lg font-bold text-tr-danger mb-4 flex items-center gap-2">
                        <i class="fas fa-exclamation-triangle"></i>
                        โซนอันตราย
                    </h2>

                    <p class="text-sm text-tr-muted mb-4">
                        การลบหมวดหมู่จะไม่สามารถกู้คืนได้
                    </p>

                    <button type="button"
                            onclick="if(confirm('คุณแน่ใจหรือไม่ที่จะลบหมวดหมู่นี้?')) { document.getElementById('delete-form').submit(); }"
                            class="w-full px-6 py-3 hover:opacity-90 text-white font-medium rounded-xl transition-colors flex items-center justify-center gap-2 bg-tr-danger-fill">
                        <i class="fas fa-trash"></i>
                        ลบหมวดหมู่
                    </button>
                </div>
            </div>
        </div>
    </form>

    {{-- Hidden delete form --}}
    <form id="delete-form" action="{{ route('admin.tarot.categories.destroy', $category->id) }}" method="POST" class="hidden">
        @csrf
        @method('DELETE')
    </form>
</div>

<script>
function categoryForm() {
    return {
        nameTh: '{{ old("name_th", $category->name_th) }}',
        icon: '{{ old("icon", $category->icon ?? "fa-star") }}',
        color: '{{ old("color", $category->color ?? "#8B5CF6") }}',
        price: {{ old('price', $category->price ?? 0) }},
        isFreeFirst: {{ old('is_free_first', $category->is_free_first) ? 'true' : 'false' }},

        init() {
            // Sync with input
            const nameInput = document.querySelector('input[name="name_th"]');
            if (nameInput) {
                nameInput.addEventListener('input', (e) => {
                    this.nameTh = e.target.value;
                });
            }
        }
    }
}
</script>
@endsection
