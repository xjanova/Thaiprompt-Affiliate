{{-- แบนเนอร์ชำระเงิน (QR) — ฝัง Dynamic QR ในภาพ banner ธนาคาร → ลด FB detection + filename hash ต่างทุกบิล
     โครง "ฟอร์มและตั้งค่า": ซ้ายตั้งค่า ขวาพรีวิว (AJAX ผ่าน paymentBannerEditor) --}}
@extends('layouts.admin-royal')

@section('title', 'แบนเนอร์ชำระเงิน (QR)')

@section('content')
<x-royal.page-header title="แบนเนอร์ชำระเงิน (QR)" icon="fa-qrcode" sub="ฝัง Dynamic QR ในภาพ banner ธนาคาร → ลด FB detection + filename hash ต่างทุกบิล">
    @if(Route::has('admin.fortune.payment-banner.download'))
        <a href="{{ route('admin.fortune.payment-banner.download') }}" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i> ดาวน์โหลด Template ปัจจุบัน</a>
    @endif
</x-royal.page-header>

<div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start" x-data="paymentBannerEditor()">
    {{-- ตั้งค่า --}}
    <div class="min-w-0 space-y-4">
        <form method="POST" action="{{ route('admin.fortune.payment-banner.update') }}" enctype="multipart/form-data" data-once>
            @csrf
            <section class="tr-card">
                <x-royal.section title="ตั้งค่า Banner" icon="fa-sliders">
                    <label class="tr-option">
                        <input type="checkbox" class="tr-switch" name="payment_banner_enabled" value="1" @checked($settings->isPaymentBannerEnabled())>
                        <span>
                            <span class="block font-semibold">เปิดใช้ Banner Composite</span>
                            <span class="tr-help block">ปิด = ส่ง QR เปลือยเหมือนเดิม</span>
                        </span>
                    </label>
                    <div>
                        <label class="tr-label" for="pb-image">Upload Banner Template (PNG/JPG, สูงสุด 4MB)</label>
                        <input id="pb-image" type="file" name="payment_banner_image" accept="image/png,image/jpeg" class="tr-input">
                        <p class="tr-help">แนะนำขนาด <b>1200x1600px</b> — ระบบจะวาด QR + ยอด + bill ทับลงไป<br>ปล่อยว่าง = ใช้ default ที่ระบบ generate (ม่วงเข้ม + ดาว + Thai font)</p>
                    </div>
                </x-royal.section>
                <x-royal.section title="ตำแหน่ง + ขนาด QR ใน Banner" icon="fa-up-down-left-right" hint="X=0, Y=0 = ระบบคำนวณกลางอัตโนมัติ">
                    <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(5.5rem,1fr));">
                        <div>
                            <label class="tr-label" for="pb-x">X (px)</label>
                            <input id="pb-x" type="number" name="payment_banner_qr_x" min="0" max="2000" value="{{ $settings->payment_banner_qr_x ?? 100 }}" class="tr-input">
                        </div>
                        <div>
                            <label class="tr-label" for="pb-y">Y (px)</label>
                            <input id="pb-y" type="number" name="payment_banner_qr_y" min="0" max="2000" value="{{ $settings->payment_banner_qr_y ?? 150 }}" class="tr-input">
                        </div>
                        <div>
                            <label class="tr-label" for="pb-size">Size (px)</label>
                            <input id="pb-size" type="number" name="payment_banner_qr_size" min="100" max="1000" value="{{ $settings->payment_banner_qr_size ?? 400 }}" class="tr-input">
                        </div>
                    </div>
                </x-royal.section>
            </section>
            <x-royal.savebar label="บันทึก" />
        </form>

        {{-- ฟอร์มรีเซ็ต (แยกฟอร์มกัน validation ปนกัน) --}}
        <form method="POST" action="{{ route('admin.fortune.payment-banner.reset') }}" data-once
              data-confirm="รีเซ็ตเป็น banner default ของระบบใช่ไหม? รูปที่อัปโหลดไว้จะถูกลบ" data-confirm-title="รีเซ็ตแบนเนอร์" data-confirm-ok="รีเซ็ต" data-confirm-tone="danger">
            @csrf
            <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-rotate-left" aria-hidden="true"></i> รีเซ็ตเป็น Banner Default ของระบบ</button>
        </form>
    </div>

    {{-- พรีวิว --}}
    <div class="min-w-0 space-y-4">
        <x-royal.card title="Template ปัจจุบัน" icon="fa-image">
            @if ($customBannerUrl)
                <p class="mb-2"><span class="tr-pill is-success"><i class="fas fa-circle-check" aria-hidden="true"></i> Admin Upload</span></p>
                <img src="{{ $customBannerUrl }}" alt="Custom Banner" class="w-full max-w-sm mx-auto rounded-lg">
            @elseif ($defaultBannerUrl)
                <p class="mb-2"><span class="tr-pill"><i class="fas fa-thumbtack" aria-hidden="true"></i> Default (ระบบ generate)</span></p>
                <img src="{{ $defaultBannerUrl }}" alt="Default Banner" class="w-full max-w-sm mx-auto rounded-lg">
            @else
                <div class="tr-alert is-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <span>ยังไม่มี template — ลองกด "บันทึก" หรือ "ทดสอบ Generate"</span></div>
            @endif
        </x-royal.card>

        <x-royal.card title="ทดสอบ Composite (banner + QR + ยอด)" icon="fa-flask">
            <div class="space-y-3">
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="tr-label" for="pb-pp">PromptPay ID</label>
                        <input id="pb-pp" type="text" x-model="testPromptpay" placeholder="0066885782958" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="pb-amount">ยอด (บาท)</label>
                        <input id="pb-amount" type="number" step="0.01" x-model="testAmount" placeholder="39.07" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="pb-bank">ธนาคาร</label>
                        <input id="pb-bank" type="text" x-model="testBank" placeholder="กสิกรไทย" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="pb-acc">เลขบัญชี</label>
                        <input id="pb-acc" type="text" x-model="testAccount" placeholder="066-8-85782958" class="tr-input">
                    </div>
                </div>
                <button type="button" @click="generatePreview()" :disabled="loading" class="tr-btn tr-btn-primary tr-btn-block">
                    <span x-show="!loading"><i class="fas fa-flask" aria-hidden="true"></i> ทดสอบ Generate</span>
                    <span x-show="loading" x-cloak><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังสร้าง...</span>
                </button>

                <div x-show="previewUrl" x-cloak>
                    <p class="mb-2 font-semibold"><i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> ผลลัพธ์ที่ลูกค้าจะได้รับ</p>
                    <img :src="previewUrl" alt="Preview" class="w-full max-w-sm mx-auto rounded-lg">
                    <p class="text-center mt-2"><a :href="previewUrl" target="_blank" class="tr-btn tr-btn-sm"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> เปิดในแท็บใหม่</a></p>
                </div>
                <div x-show="error" x-cloak class="tr-alert is-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <span x-text="error"></span></div>

                <div class="tr-alert is-info">
                    <i class="fas fa-circle-info" aria-hidden="true"></i>
                    <span>
                        <span class="block"><b>Anti-FB-detection:</b> ฝัง QR ใน design ดูเหมือน promotional graphic → ลด suspicion</span>
                        <span class="block"><b>Dynamic QR ทุกครั้ง:</b> filename hash ของ bill+amount+time → ภาพไม่ซ้ำ → FB perceptual hash ไม่ match</span>
                        <span class="block"><b>SMS Checker:</b> ยอด+ทศนิยมยังคงเดิม → จับคู่บิลปกติ</span>
                    </span>
                </div>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection

{{-- scripts stack: Alpine component paymentBannerEditor() — คง AJAX endpoint/payload/logic เดิม 100% --}}
@push('scripts')
<script>
function paymentBannerEditor() {
    return {
        testPromptpay: '{{ $settings->promptpay_id ?? "0066885782958" }}',
        testAmount: 39.07,
        testBank: 'กสิกรไทย',
        testAccount: '066-8-85782958',
        loading: false,
        previewUrl: null,
        error: null,

        async generatePreview() {
            this.loading = true;
            this.error = null;
            this.previewUrl = null;

            try {
                const formData = new FormData();
                formData.append('_token', '{{ csrf_token() }}');
                formData.append('test_promptpay', this.testPromptpay);
                formData.append('test_amount', this.testAmount);
                formData.append('test_bank', this.testBank);
                formData.append('test_account', this.testAccount);

                const res = await fetch('{{ route("admin.fortune.payment-banner.preview") }}', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const data = await res.json();

                if (data.success) {
                    // Cache-bust
                    this.previewUrl = data.preview_url + '?t=' + Date.now();
                } else {
                    this.error = data.error || 'สร้าง preview ไม่สำเร็จ';
                }
            } catch (e) {
                this.error = 'เครือข่ายขัดข้อง: ' + e.message;
            } finally {
                this.loading = false;
            }
        },
    };
}
</script>
@endpush
