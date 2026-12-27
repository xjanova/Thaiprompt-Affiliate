{{-- ช่องข้อมูลบทบาท (ใช้ร่วม สร้าง / แก้ไข) · $role = null ตอนสร้าง --}}
@php $system = (bool) ($role->is_system_role ?? false); @endphp
<section class="tr-card">
<x-royal.section title="ข้อมูลบทบาท" icon="fa-pen-to-square">
    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label for="name" class="tr-label">ชื่อบทบาท (ภาษาอังกฤษ) <span class="req">*</span></label>
            <input type="text" id="name" name="name" value="{{ old('name', $role->name ?? '') }}" required @readonly($system) maxlength="50" @if(! $system) autocapitalize="none" spellcheck="false" @endif
                   placeholder="เช่น manager, supervisor" class="tr-input" @error('name') aria-invalid="true" @enderror>
            <p class="tr-help">{{ $system ? 'ชื่อของบทบาทระบบเปลี่ยนไม่ได้' : 'ใช้ a-z ตัวเล็ก ตัวเลข และ _ เท่านั้น' }}</p>
            @error('name')<p class="tr-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="display_name" class="tr-label">ชื่อที่แสดง <span class="req">*</span></label>
            <input type="text" id="display_name" name="display_name" value="{{ old('display_name', $role->display_name ?? '') }}" required
                   placeholder="เช่น ผู้จัดการ, ผู้ดูแลระบบ" class="tr-input" @error('display_name') aria-invalid="true" @enderror>
            <p class="tr-help">ชื่อที่จะแสดงให้ผู้ใช้เห็น</p>
            @error('display_name')<p class="tr-error">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <label for="description" class="tr-label">คำอธิบาย</label>
            <textarea id="description" name="description" rows="3" class="tr-textarea"
                      placeholder="อธิบายหน้าที่และความรับผิดชอบของบทบาทนี้">{{ old('description', $role->description ?? '') }}</textarea>
            @error('description')<p class="tr-error">{{ $message }}</p>@enderror
        </div>
    </div>
</x-royal.section>
</section>
