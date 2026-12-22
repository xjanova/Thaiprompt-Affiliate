@extends('layouts.admin-royal')

@section('title', 'แก้ไขไพ่ทาโร่ต์ - ' . $card->name_th)

@section('content')
<x-royal.page-header title="แก้ไขไพ่ทาโร่ต์" icon="fa-clone" :sub="$card->name_th.' ('.$card->name_en.')'" :back="route('admin.tarot.cards.index', session('tarot_cards_last_filter', []))">
    <a href="{{ route('admin.tarot.interpretations.edit', $card->id) }}" class="tr-btn"><i class="fas fa-book-open" aria-hidden="true"></i> คำทำนายตามหมวด</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<form action="{{ route('admin.tarot.cards.update', $card->id) }}" method="POST" enctype="multipart/form-data" x-data="cardImageUpload()">
    @csrf
    @method('PUT')

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="รูปภาพไพ่" icon="fa-image" class="xl:sticky xl:top-4">
            {{-- object-contain แสดงไพ่ 9:16 เต็มใบไม่ขาด --}}
            <div class="relative aspect-[9/16] w-full max-w-xs mx-auto rounded-xl overflow-hidden mb-4 border-2 border-dashed border-tr-gold-line bg-tr-raised"
                 @dragover.prevent="isDragging = true"
                 @dragleave.prevent="isDragging = false"
                 @drop.prevent="handleDrop($event)">
                <img x-show="currentImageUrl" :src="currentImageUrl" alt="{{ $card->name_th }}" class="w-full h-full object-contain">
                <div x-show="!currentImageUrl" x-cloak class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-tr-muted">
                    <i class="fas fa-image text-4xl" aria-hidden="true"></i>
                    <span class="text-sm">ยังไม่มีรูปภาพ</span>
                </div>
                <div x-show="isUploading" x-cloak class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-tr-raised text-tr-ink" role="status">
                    <i class="fas fa-spinner fa-spin text-3xl text-tr-gold-ink" aria-hidden="true"></i>
                    <span class="font-medium">กำลังอัพโหลด...</span>
                </div>
                <div x-show="isDragging && !isUploading" x-cloak class="absolute inset-0 flex items-center justify-center bg-tr-raised text-tr-gold-ink font-medium">วางรูปที่นี่</div>
            </div>

            <label class="tr-btn tr-btn-block cursor-pointer" :class="{ 'pointer-events-none opacity-50': isUploading }">
                <i class="fas fa-upload" aria-hidden="true"></i>
                <span x-text="isUploading ? 'กำลังอัพโหลด...' : 'เลือกรูปภาพ'">เลือกรูปภาพ</span>
                <input type="file" name="image" accept="image/*" @change="handleFileSelect($event)" class="sr-only" :disabled="isUploading">
            </label>

            <div x-show="statusMessage" x-cloak x-transition role="status"
                 :class="statusType === 'success' ? 'text-tr-success border-tr-success bg-tr-success-soft' : 'text-tr-danger border-tr-danger bg-tr-danger-soft'"
                 class="mt-3 p-3 rounded-xl border text-sm">
                <span x-text="statusMessage"></span>
            </div>

            <p class="tr-hint mt-3 text-center">JPG, PNG, GIF, WebP ไม่เกิน 20MB · อัพโหลดทันทีเมื่อเลือกรูป · ปรับขนาดให้พอดี 400×600</p>
        </x-royal.card>

        <div class="xl:col-span-2 space-y-4">
            @include('admin.tarot.cards._fields', ['card' => $card])
            <div class="flex flex-wrap justify-end gap-2">
                <a href="{{ route('admin.tarot.cards.index', session('tarot_cards_last_filter', [])) }}" class="tr-btn">ยกเลิก</a>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการเปลี่ยนแปลง</button>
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
        currentImageUrl: @js($card->image_url),
        isDragging: false,
        isUploading: false,
        uploadProgress: 0,
        statusMessage: '',
        statusType: '',

        handleFileSelect(event) {
            const file = event.target.files[0];
            if (file) {
                this.uploadImage(file);
                // อัพโหลดแบบ AJAX แล้ว ล้างช่องไฟล์ ไม่ให้ส่งซ้ำตอนกดบันทึก
                event.target.value = '';
            }
        },

        handleDrop(event) {
            this.isDragging = false;
            const file = event.dataTransfer.files[0];
            if (file && file.type.startsWith('image/')) {
                this.uploadImage(file);
            }
        },

        async uploadImage(file) {
            // Validate file size (20MB — synced with TarotManagementController validation 2026-05-04)
            if (file.size > 20 * 1024 * 1024) {
                this.showStatus('ไฟล์ใหญ่เกินไป (ขนาดสูงสุด 20MB)', 'error');
                return;
            }

            // Validate file type
            if (!file.type.startsWith('image/')) {
                this.showStatus('กรุณาเลือกไฟล์รูปภาพ', 'error');
                return;
            }

            // Show preview immediately
            const reader = new FileReader();
            reader.onload = (e) => {
                this.currentImageUrl = e.target.result;
            };
            reader.readAsDataURL(file);

            // Start upload
            this.isUploading = true;
            this.uploadProgress = 0;
            this.statusMessage = '';

            const formData = new FormData();
            formData.append('image', file);
            formData.append('_token', '{{ csrf_token() }}');

            try {
                const response = await fetch('{{ route("admin.tarot.cards.upload-image", $card->id) }}', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const data = await response.json();

                if (data.success) {
                    this.currentImageUrl = data.image_url;
                    this.showStatus('อัพโหลดรูปสำเร็จ!', 'success');
                } else {
                    this.showStatus(data.message || 'เกิดข้อผิดพลาดในการอัพโหลด', 'error');
                }
            } catch (error) {
                console.error('Upload error:', error);
                this.showStatus('เกิดข้อผิดพลาด: ' + error.message, 'error');
            } finally {
                this.isUploading = false;
                this.uploadProgress = 100;
            }
        },

        showStatus(message, type) {
            this.statusMessage = message;
            this.statusType = type;

            // Auto hide after 5 seconds
            setTimeout(() => {
                this.statusMessage = '';
            }, 5000);
        }
    }
}
</script>
@endpush
