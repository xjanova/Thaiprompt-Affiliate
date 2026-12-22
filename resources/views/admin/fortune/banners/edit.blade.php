{{-- แก้ไขแบนเนอร์ DM — โครง "ฟอร์ม" + รูปปัจจุบัน --}}
@extends('layouts.admin-royal')

@section('title', 'แก้ไขแบนเนอร์: '.$banner->name)

@section('content')
<x-royal.page-header title="แก้ไขแบนเนอร์" icon="fa-pen" :sub="$banner->name" :back="route('admin.fortune.banners.index')" />

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <form action="{{ route('admin.fortune.banners.update', $banner) }}" method="POST" enctype="multipart/form-data" x-data="bannerEditForm()" class="xl:col-span-2 min-w-0" data-once>
        @csrf
        @method('PUT')
        <section class="tr-card">
            <x-royal.section title="รายละเอียดแบนเนอร์" icon="fa-pen">
                <div class="space-y-4">
                    <div>
                        <label class="tr-label" for="fb-name">ชื่อแบนเนอร์ <span class="req">*</span></label>
                        <input id="fb-name" type="text" name="name" required maxlength="100" value="{{ old('name', $banner->name) }}" placeholder="ตั้งชื่อแบนเนอร์" class="tr-input">
                        @error('name')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="fb-desc">คำอธิบาย</label>
                        <textarea id="fb-desc" name="description" rows="2" maxlength="500" placeholder="คำอธิบายเพิ่มเติม (ไม่บังคับ)" class="tr-textarea">{{ old('description', $banner->description) }}</textarea>
                    </div>
                    <div>
                        <label class="tr-label" for="fb-image">เปลี่ยนรูป (ไม่บังคับ)</label>
                        <input id="fb-image" type="file" name="image" accept="image/png,image/jpg,image/jpeg" x-ref="fileInput" @change="onFileChange($event)" class="tr-input">
                        <p class="tr-help">เว้นไว้ถ้าไม่ต้องการเปลี่ยนรูป · สูงสุด 10MB</p>
                        @error('image')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                        <template x-if="preview">
                            <div class="mt-2"><p class="tr-hint">พรีวิวรูปใหม่:</p><img :src="preview" alt="พรีวิวรูปใหม่" class="max-w-full rounded-lg"></div>
                        </template>
                    </div>
                    <div>
                        <label class="tr-label" for="fb-order">ลำดับการแสดง</label>
                        <input id="fb-order" type="number" name="sort_order" min="0" value="{{ old('sort_order', $banner->sort_order) }}" class="tr-input" style="max-width:12rem;">
                    </div>
                    <label class="tr-option">
                        <input type="checkbox" class="tr-switch" name="is_active" value="1" @checked(old('is_active', $banner->is_active))>
                        <span>เปิดใช้งาน</span>
                    </label>
                </div>
            </x-royal.section>
        </section>
        <x-royal.savebar label="บันทึก" :cancel="route('admin.fortune.banners.index')" />
    </form>

    <x-royal.card title="รูปปัจจุบัน" icon="fa-image" class="min-w-0">
        <img src="{{ $banner->image_url }}" alt="{{ $banner->name }}" class="w-full rounded-lg">
        <dl class="tr-dl mt-3">
            <div><dt>ขนาดภาพ</dt><dd class="tr-num">{{ $banner->width }}×{{ $banner->height }}</dd></div>
            <div><dt>ขนาดไฟล์</dt><dd class="tr-num">{{ round(($banner->file_size ?? 0) / 1024) }} KB</dd></div>
            <div><dt>ส่งไปแล้ว</dt><dd class="tr-num">{{ number_format($banner->send_count) }} ครั้ง</dd></div>
            <div><dt>สถานะ</dt><dd><x-royal.status :value="$banner->is_active ? 'active' : 'inactive'" :label="$banner->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" /></dd></div>
        </dl>
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script>
    // Alpine component สำหรับฟอร์มแก้ไขแบนเนอร์ — จัดการพรีวิวรูปใหม่ + ชื่อไฟล์
    function bannerEditForm() {
        return {
            preview: null,
            fileName: '',
            // เมื่อเลือกไฟล์รูปใหม่ — อ่านเป็น data URL เพื่อโชว์พรีวิว
            onFileChange(e) {
                const f = e.target.files[0];
                if (!f) {
                    this.preview = null;
                    this.fileName = '';
                    return;
                }
                this.fileName = f.name;
                const r = new FileReader();
                r.onload = (ev) => { this.preview = ev.target.result; };
                r.readAsDataURL(f);
            }
        };
    }
</script>
@endpush
