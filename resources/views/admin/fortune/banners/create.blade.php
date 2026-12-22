{{-- อัพโหลดแบนเนอร์ DM — โครง "ฟอร์ม" + พรีวิว --}}
@extends('layouts.admin-royal')

@section('title', 'อัพโหลดแบนเนอร์ใหม่')

@section('content')
<x-royal.page-header title="อัพโหลดแบนเนอร์ใหม่" icon="fa-images" sub="ระบบจะ resize เป็น 1280px wide + แปลงเป็น JPEG quality 85 อัตโนมัติ" :back="route('admin.fortune.banners.index')" />

<div x-data="fortuneBannerCreate()" class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <form id="fortuneBannerForm" action="{{ route('admin.fortune.banners.store') }}" method="POST" enctype="multipart/form-data" class="xl:col-span-2 min-w-0" data-once>
        @csrf
        <section class="tr-card">
            <x-royal.section title="ข้อมูลแบนเนอร์" icon="fa-pen">
                <div class="space-y-4">
                    <div>
                        <label class="tr-label" for="fb-name">ชื่อแบนเนอร์ <span class="req">*</span></label>
                        <input type="text" id="fb-name" name="name" required maxlength="100" value="{{ old('name') }}" placeholder="เช่น: แบนเนอร์ #5 — promo สงกรานต์" x-model="form.name" class="tr-input">
                        @error('name')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="fb-desc">คำอธิบาย (เว้นว่างได้)</label>
                        <textarea id="fb-desc" name="description" rows="2" maxlength="500" placeholder="อธิบายสั้น ๆ เกี่ยวกับแบนเนอร์นี้" x-model="form.description" class="tr-textarea">{{ old('description') }}</textarea>
                        @error('description')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="fb-image">ไฟล์รูป <span class="req">*</span></label>
                        <input type="file" id="fb-image" name="image" required accept="image/png,image/jpg,image/jpeg" @change="onFileChange($event)" class="tr-input">
                        <p class="tr-help">รองรับ PNG, JPG, JPEG · สูงสุด 10 MB · แนะนำ 16:9 (เช่น 1920×1080, 1280×720)</p>
                        @error('image')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="fb-order">ลำดับการแสดง</label>
                        <input type="number" id="fb-order" name="sort_order" min="0" value="{{ old('sort_order', 0) }}" class="tr-input" style="max-width:12rem;">
                        <p class="tr-help">เลขน้อย = มาก่อน</p>
                        @error('sort_order')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    {{-- hidden 0: เอาติ๊กออกแล้วต้องบันทึกเป็นปิดจริง (controller ถือว่าไม่ส่ง = เปิด) --}}
                    <input type="hidden" name="is_active" value="0">
                    <label class="tr-option">
                        <input type="checkbox" class="tr-switch" name="is_active" value="1" checked x-model="form.is_active">
                        <span x-text="form.is_active ? 'เปิดใช้งานทันที' : 'ปิดใช้งาน'">เปิดใช้งานทันที</span>
                    </label>
                </div>
            </x-royal.section>
        </section>
        <x-royal.savebar label="อัพโหลดแบนเนอร์" :cancel="route('admin.fortune.banners.index')" />
    </form>

    <x-royal.card title="ตัวอย่างแบนเนอร์" icon="fa-eye" class="min-w-0">
        <template x-if="preview">
            <div>
                <img :src="preview" alt="ตัวอย่างแบนเนอร์" class="w-full rounded-lg">
                <p class="tr-hint mt-2" x-text="filename"></p>
            </div>
        </template>
        <template x-if="!preview">
            <x-royal.empty title="ยังไม่ได้เลือกรูป" text="เลือกไฟล์เพื่อดูตัวอย่างที่นี่" icon="fa-image" />
        </template>
        <dl class="tr-dl mt-3">
            <div><dt>ชื่อ</dt><dd x-text="form.name || '—'"></dd></div>
            <div><dt>สถานะ</dt><dd x-text="form.is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'"></dd></div>
        </dl>
        <p class="tr-help">ใช้รูปอัตราส่วน 16:9 เพื่อให้แสดงผลใน DM ได้สวยที่สุด ระบบจะย่อขนาดและบีบอัดเป็น JPEG ให้อัตโนมัติ</p>
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script>
    // ===== Alpine component: ฟอร์มอัพโหลดแบนเนอร์ DM =====
    // จัดการพรีวิวรูปสดด้วย FileReader + sync ชื่อ/สถานะ (logic ฝั่ง client ล้วน ไม่มี AJAX)
    function fortuneBannerCreate() {
        return {
            // สถานะพรีวิว
            preview: null,    // data URL ของรูปที่เลือก
            filename: null,   // ชื่อไฟล์ที่เลือก

            // สถานะฟอร์ม — ใช้ค่า old() เป็นค่าเริ่มต้นเพื่อให้พรีวิวตรงหลัง validation fail
            form: {
                name: @js(old('name', '')),
                description: @js(old('description', '')),
                is_active: true,
            },

            // อ่านไฟล์ที่เลือกแล้วแสดงพรีวิวสด (logic เดิม)
            onFileChange(e) {
                const file = e.target.files[0];
                if (!file) { this.preview = null; this.filename = null; return; }
                this.filename = file.name;
                const reader = new FileReader();
                reader.onload = (ev) => { this.preview = ev.target.result; };
                reader.readAsDataURL(file);
            },
        };
    }
</script>
@endpush
