@extends('layouts.admin-royal')

@section('title', 'เพิ่มไพ่ทาโร่ต์')

@section('content')
<x-royal.page-header title="เพิ่มไพ่ทาโร่ต์ใหม่" icon="fa-clone" :back="route('admin.tarot.cards.index', session('tarot_cards_last_filter', []))" />

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<form action="{{ route('admin.tarot.cards.store') }}" method="POST" enctype="multipart/form-data" x-data="cardImageUpload()">
    @csrf

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="รูปภาพไพ่" icon="fa-image" class="xl:sticky xl:top-4">
            {{-- object-contain แสดงไพ่ 9:16 เต็มใบไม่ขาด --}}
            <div class="relative aspect-[9/16] w-full max-w-xs mx-auto rounded-xl overflow-hidden mb-4 border-2 border-dashed border-tr-gold-line bg-tr-raised"
                 @dragover.prevent="isDragging = true"
                 @dragleave.prevent="isDragging = false"
                 @drop.prevent="handleDrop($event)">
                <img x-show="previewUrl" x-cloak :src="previewUrl" alt="ตัวอย่างรูปไพ่" class="w-full h-full object-contain">
                <div x-show="!previewUrl" class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-tr-muted">
                    <i class="fas fa-image text-4xl" aria-hidden="true"></i>
                    <span class="text-sm">ลากรูปมาวางที่นี่</span>
                </div>
                <div x-show="isDragging" x-cloak class="absolute inset-0 flex items-center justify-center bg-tr-raised text-tr-gold-ink font-medium">วางรูปที่นี่</div>
            </div>

            <label class="tr-btn tr-btn-block cursor-pointer">
                <i class="fas fa-upload" aria-hidden="true"></i> เลือกรูปภาพ
                <input type="file" name="image" accept="image/*" @change="handleFileSelect($event)" class="sr-only">
            </label>
            <button type="button" x-show="previewUrl" x-cloak @click="removePreview()" class="tr-btn tr-btn-danger-outline tr-btn-block mt-2">
                <i class="fas fa-xmark" aria-hidden="true"></i> ยกเลิกรูปที่เลือก
            </button>
            <p class="tr-hint mt-3 text-center">JPG, PNG, GIF, WebP ไม่เกิน 20MB · แปลงเป็น WebP และปรับขนาดให้พอดี 400×600 อัตโนมัติ</p>
        </x-royal.card>

        <div class="xl:col-span-2 space-y-4">
            @include('admin.tarot.cards._fields', ['card' => null])
            <div class="flex flex-wrap justify-end gap-2">
                <a href="{{ route('admin.tarot.cards.index', session('tarot_cards_last_filter', [])) }}" class="tr-btn">ยกเลิก</a>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างไพ่ใหม่</button>
            </div>
        </div>
    </div>
</form>
</div>
@endsection

@push('scripts')
<script>
function cardImageUpload() {
    return {
        previewUrl: null,
        isDragging: false,

        handleFileSelect(event) {
            const file = event.target.files[0];
            if (file) {
                this.createPreview(file);
            }
        },

        handleDrop(event) {
            this.isDragging = false;
            const file = event.dataTransfer.files[0];
            if (file && file.type.startsWith('image/')) {
                // ใส่ไฟล์ที่ลากมาเข้า input เพื่อให้ส่งไปกับฟอร์ม
                const input = this.$root.querySelector('input[type="file"]');
                const dataTransfer = new DataTransfer();
                dataTransfer.items.add(file);
                input.files = dataTransfer.files;
                this.createPreview(file);
            }
        },

        createPreview(file) {
            const reader = new FileReader();
            reader.onload = (e) => {
                this.previewUrl = e.target.result;
            };
            reader.readAsDataURL(file);
        },

        removePreview() {
            this.previewUrl = null;
            this.$root.querySelector('input[type="file"]').value = '';
        }
    }
}
</script>
@endpush
