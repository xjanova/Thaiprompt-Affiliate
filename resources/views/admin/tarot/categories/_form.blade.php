{{-- ฟอร์มหมวดหมู่ ใช้ร่วมกันหน้าเพิ่ม/แก้ไข · $category = null ตอนเพิ่มใหม่ --}}
@php
    $hasOld = session()->hasOldInput();
    $state = [
        'nameTh' => (string) old('name_th', $category?->name_th),
        'icon' => (string) old('icon', $category?->icon ?: 'fa-star'),
        'color' => (string) old('color', $category?->color ?: '#8B5CF6'),
        'price' => (float) old('price', $category?->price ?? 0),
        'isFreeFirst' => (bool) ($hasOld ? old('is_free_first') : ($category?->is_free_first ?? true)),
    ];
@endphp
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start" x-data="{{ \Illuminate\Support\Js::from($state) }}">
    <div class="xl:col-span-2 space-y-4">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="name_th">ชื่อภาษาไทย <span class="req">*</span></label>
                    <input type="text" id="name_th" name="name_th" x-model="nameTh" value="{{ old('name_th', $category?->name_th) }}" required placeholder="เช่น ความรัก" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label" for="name_en">ชื่อภาษาอังกฤษ <span class="req">*</span></label>
                    <input type="text" id="name_en" name="name_en" value="{{ old('name_en', $category?->name_en) }}" required placeholder="e.g. Love" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label" for="description_th">คำอธิบายภาษาไทย</label>
                    <textarea id="description_th" name="description_th" rows="3" placeholder="อธิบายหมวดหมู่นี้..." class="tr-textarea w-full">{{ old('description_th', $category?->description_th) }}</textarea>
                </div>
                <div>
                    <label class="tr-label" for="description_en">คำอธิบายภาษาอังกฤษ</label>
                    <textarea id="description_en" name="description_en" rows="3" placeholder="Describe this category..." class="tr-textarea w-full">{{ old('description_en', $category?->description_en) }}</textarea>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ลักษณะที่ปรากฏ" icon="fa-palette">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="icon">ไอคอน (Font Awesome)</label>
                    <input type="text" id="icon" name="icon" x-model="icon" value="{{ old('icon', $category?->icon) }}" placeholder="fa-heart" class="tr-input w-full">
                    <p class="tr-hint mt-1">เช่น fa-heart, fa-star, fa-briefcase</p>
                    <div class="flex flex-wrap gap-2 mt-2" role="group" aria-label="เลือกไอคอนด่วน">
                        @foreach(['fa-heart', 'fa-star', 'fa-briefcase', 'fa-coins', 'fa-users', 'fa-graduation-cap', 'fa-plane', 'fa-house', 'fa-gem', 'fa-moon'] as $opt)
                            <button type="button" @click="icon = '{{ $opt }}'" class="tr-btn" style="width:44px; padding:0;" :class="{ 'tr-btn-primary': icon === '{{ $opt }}' }" aria-label="{{ $opt }}" title="{{ $opt }}"><i class="fas {{ $opt }}" aria-hidden="true"></i></button>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label class="tr-label" for="color">สีประจำหมวดหมู่</label>
                    <div class="flex gap-2 items-center">
                        <input type="color" id="color" name="color" x-model="color" value="{{ old('color', $category?->color ?: '#8B5CF6') }}" class="w-16 h-11 rounded-lg border border-tr-field cursor-pointer">
                        <input type="text" x-model="color" aria-label="รหัสสี" class="tr-input flex-1 min-w-0 uppercase">
                    </div>
                    <div class="flex flex-wrap gap-2 mt-2" role="group" aria-label="เลือกสีด่วน">
                        @foreach(['#EF4444', '#F97316', '#EAB308', '#22C55E', '#14B8A6', '#3B82F6', '#8B5CF6', '#EC4899', '#6B7280', '#1F2937'] as $opt)
                            <button type="button" @click="color = '{{ $opt }}'" class="w-9 h-9 rounded-lg border-2 border-tr-border" style="background: {{ $opt }};" :class="{ 'ring-2 ring-tr-gold-line': color === '{{ $opt }}' }" aria-label="สี {{ $opt }}" title="{{ $opt }}"></button>
                        @endforeach
                    </div>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การตั้งราคา" icon="fa-coins">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-center">
                <div>
                    <label class="tr-label" for="price">ราคา (บาท) <span class="req">*</span></label>
                    <input type="number" id="price" name="price" x-model="price" value="{{ old('price', $category?->price ?? 0) }}" step="1" min="0" required class="tr-input w-full">
                    <p class="tr-hint mt-1">กำหนดเป็น 0 เพื่อให้ใช้งานฟรี</p>
                </div>
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="is_free_first" value="1" class="tr-switch" x-model="isFreeFirst" :disabled="price == 0" @checked($state['isFreeFirst'])>
                    <span>
                        <span class="block font-medium text-tr-ink">ฟรีครั้งแรกต่อวัน</span>
                        <span class="tr-hint">ผู้ใช้ดูดวงฟรีได้ 1 ครั้ง/วัน</span>
                    </span>
                </label>
            </div>
        </x-royal.card>
    </div>

    <div class="space-y-4">
        <x-royal.card title="ตัวอย่าง" icon="fa-eye">
            <div class="flex items-center gap-3">
                <span class="flex-none w-12 h-12 rounded-xl grid place-items-center text-xl text-tr-ink border-2" :style="{ borderColor: color }" aria-hidden="true"><i class="fas" :class="icon"></i></span>
                <div class="min-w-0">
                    <p class="font-semibold text-tr-ink" x-text="nameTh || 'ชื่อหมวดหมู่'"></p>
                    <p class="text-tr-ink" x-text="price > 0 ? '฿' + Number(price).toLocaleString() : 'ฟรี'"></p>
                    <p class="text-xs text-tr-success" x-show="price > 0 && isFreeFirst" x-cloak>ฟรีครั้งแรก</p>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="สถานะ" icon="fa-toggle-on">
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" name="is_active" value="1" class="tr-switch" @checked($hasOld ? old('is_active') : ($category?->is_active ?? true))>
                <span>
                    <span class="block font-medium text-tr-ink">เปิดใช้งาน</span>
                    <span class="tr-hint">แสดงหมวดหมู่ให้ผู้ใช้เลือก</span>
                </span>
            </label>
            @if($category)
                <dl class="mt-4 pt-3 border-t border-tr-line space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-tr-muted">สร้างเมื่อ</dt><dd class="text-tr-ink">{{ $category->created_at?->thaidate('j M Y') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-tr-muted">แก้ไขล่าสุด</dt><dd class="text-tr-ink">{{ $category->updated_at?->thaidate('j M Y') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-tr-muted">รหัส</dt><dd class="text-tr-ink">#{{ $category->id }}</dd></div>
                </dl>
            @endif
        </x-royal.card>

        <button type="submit" class="tr-btn tr-btn-primary tr-btn-block">
            <i class="fas {{ $category ? 'fa-floppy-disk' : 'fa-plus' }}" aria-hidden="true"></i> {{ $category ? 'บันทึกการแก้ไข' : 'สร้างหมวดหมู่' }}
        </button>
        <a href="{{ route('admin.tarot.categories.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
    </div>
</div>
