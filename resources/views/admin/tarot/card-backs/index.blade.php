@extends('layouts.admin-royal')

@section('title', 'จัดการรูปหลังไพ่ทาโร่ต์')

@section('content')
<div x-data="cardBackManager()">
    <x-royal.page-header title="รูปหลังไพ่" icon="fa-layer-group" sub="อัพโหลดและจัดการรูปหลังไพ่ทาโร่ต์">
        <button type="button" @click="showUploadForm = !showUploadForm" class="tr-btn tr-btn-primary" :aria-expanded="showUploadForm">
            <i class="fas fa-plus" aria-hidden="true"></i> อัพโหลดรูปใหม่
        </button>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

    <div x-show="showUploadForm" x-cloak x-transition >
        <x-royal.card title="อัพโหลดรูปหลังไพ่ใหม่" icon="fa-upload">
            <form action="{{ route('admin.tarot.card-backs.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-[220px_1fr] gap-5">
                    <div class="relative aspect-[9/16] w-full max-w-[220px] mx-auto rounded-xl overflow-hidden border-2 border-dashed border-tr-gold-line bg-tr-raised"
                         @dragover.prevent="isDragging = true"
                         @dragleave.prevent="isDragging = false"
                         @drop.prevent="handleDrop($event)">
                        <img x-show="previewUrl" :src="previewUrl" alt="ตัวอย่างรูปหลังไพ่" class="w-full h-full object-contain">
                        <div x-show="!previewUrl" class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-center p-3 text-tr-muted">
                            <i class="fas fa-image text-4xl" aria-hidden="true"></i>
                            <span class="text-sm">ลากไฟล์มาวาง หรือคลิกเลือกไฟล์</span>
                        </div>
                        <div x-show="isDragging" class="absolute inset-0 flex items-center justify-center bg-tr-raised text-tr-gold-ink font-medium">วางรูปที่นี่</div>
                        <input type="file" name="image" accept="image/*" required aria-label="เลือกรูปหลังไพ่" @change="handleFileSelect($event)" class="absolute inset-0 opacity-0 cursor-pointer">
                    </div>

                    <div class="space-y-4">
                        <div>
                            <label class="tr-label" for="name">ชื่อรูปหลังไพ่ <span class="req">*</span></label>
                            <input type="text" id="name" name="name" required value="{{ old('name') }}" placeholder="เช่น ลายคลาสสิก, ลายมังกร" class="tr-input w-full">
                        </div>
                        <div class="flex flex-wrap items-center gap-6">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="is_default" value="1" class="tr-check">
                                <span class="text-tr-ink">ตั้งเป็นรูปเริ่มต้น</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="is_active" value="1" class="tr-check" checked>
                                <span class="text-tr-ink">เปิดใช้งาน</span>
                            </label>
                        </div>
                        <p class="tr-hint">JPG, PNG, WebP ไม่เกิน 20MB · แนะนำอัตราส่วน 2:3 (เช่น 400×600px)</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-upload" aria-hidden="true"></i> อัพโหลด</button>
                            <button type="button" @click="showUploadForm = false; previewUrl = null" class="tr-btn">ยกเลิก</button>
                        </div>
                    </div>
                </div>
            </form>
        </x-royal.card>
    </div>

    @if($cardBacks->isEmpty())
        <div class="tr-card">
            <x-royal.empty title="ยังไม่มีรูปหลังไพ่" icon="fa-layer-group">
                <button type="button" @click="showUploadForm = true" class="tr-btn tr-btn-primary"><i class="fas fa-upload" aria-hidden="true"></i> อัพโหลดรูปแรก</button>
            </x-royal.empty>
        </div>
    @else
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-4">
            @foreach($cardBacks as $cardBack)
                <div class="tr-card overflow-hidden flex flex-col">
                    <div class="aspect-[9/16] bg-tr-raised">
                        <img src="{{ $cardBack->image_url }}" alt="{{ $cardBack->name }}" loading="lazy" class="w-full h-full object-contain">
                    </div>
                    <div class="p-3 flex-1 flex flex-col gap-2">
                        <div class="min-w-0">
                            <h2 class="font-semibold text-tr-ink text-sm truncate">{{ $cardBack->name }}</h2>
                            <p class="tr-hint">ลำดับ: {{ $cardBack->sort_order }}</p>
                        </div>
                        <div class="flex flex-wrap gap-1">
                            @if($cardBack->is_default)
                                <x-royal.status tone="warning" icon="fa-star" label="เริ่มต้น" />
                            @endif
                            <x-royal.status :value="$cardBack->is_active ? 'active' : 'inactive'" />
                        </div>
                        @unless($cardBack->is_default)
                            <div class="mt-auto space-y-1">
                                <form action="{{ route('admin.tarot.card-backs.set-default', $cardBack->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-block"><i class="fas fa-star" aria-hidden="true"></i> ตั้งเป็นเริ่มต้น</button>
                                </form>
                                <form action="{{ route('admin.tarot.card-backs.destroy', $cardBack->id) }}" method="POST"
                                      data-confirm="ลบรูปหลังไพ่ “{{ $cardBack->name }}”? กู้คืนไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            </div>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
</div>
@endsection

@push('scripts')
<script>
function cardBackManager() {
    return {
        showUploadForm: false,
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
                const input = event.target.closest('form').querySelector('input[type="file"]');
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
        }
    }
}
</script>
@endpush
