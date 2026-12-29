@extends('layouts.admin-royal')

@section('title', isset($account) ? 'แก้ไขบัญชีธนาคาร' : 'เพิ่มบัญชีธนาคาร')

@section('content')
<x-royal.page-header :title="isset($account) ? 'แก้ไขบัญชีธนาคาร' : 'เพิ่มบัญชีธนาคาร'" icon="fa-building-columns"
                     sub="กรอกข้อมูลบัญชีธนาคารสำหรับรับชำระเงิน" :back="route('admin.payment-bank-accounts.index')" />

<div>
    <form method="POST"
          action="{{ isset($account) ? route('admin.payment-bank-accounts.update', $account) : route('admin.payment-bank-accounts.store') }}"
          enctype="multipart/form-data">
        @csrf
        @if(isset($account))
            @method('PUT')
        @endif

        <section class="tr-card">
            <x-royal.section title="ข้อมูลธนาคาร" icon="fa-building-columns">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="bank_code">ธนาคาร <span class="req">*</span></label>
                        <select name="bank_code" id="bank_code" class="tr-select" onchange="updateBankName(this)" required>
                            <option value="">-- เลือกธนาคาร --</option>
                            @foreach($banks as $code => $name)
                                <option value="{{ $code }}"
                                        data-name="{{ $name }}"
                                        {{ old('bank_code', $account->bank_code ?? '') === $code ? 'selected' : '' }}>
                                    {{ $name }} ({{ $code }})
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="bank_name" id="bank_name" value="{{ old('bank_name', $account->bank_name ?? '') }}">
                    </div>
                    <div>
                        <label class="tr-label" for="branch">สาขา</label>
                        <input type="text" id="branch" name="branch" value="{{ old('branch', $account->branch ?? '') }}"
                               class="tr-input" placeholder="เช่น สาขาเซ็นทรัลเวิลด์">
                    </div>
                    <div>
                        <label class="tr-label" for="account_number">เลขที่บัญชี <span class="req">*</span></label>
                        <input type="text" id="account_number" name="account_number" value="{{ old('account_number', $account->account_number ?? '') }}"
                               class="tr-input tr-num" placeholder="เช่น 123-4-56789-0" required>
                    </div>
                    <div>
                        <label class="tr-label" for="account_name">ชื่อบัญชี <span class="req">*</span></label>
                        <input type="text" id="account_name" name="account_name" value="{{ old('account_name', $account->account_name ?? '') }}"
                               class="tr-input" placeholder="เช่น นายสมชาย ใจดี" required>
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="PromptPay (ไม่บังคับ)" icon="fa-qrcode">
                <p class="tr-help mt-0">เชื่อม PromptPay กับบัญชีนี้ เพื่อให้ลูกค้าโอนผ่าน QR Code PromptPay ได้</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="promptpay_id">หมายเลข PromptPay</label>
                        <input type="text" id="promptpay_id" name="promptpay_id" value="{{ old('promptpay_id', $account->promptpay_id ?? '') }}"
                               class="tr-input tr-num" placeholder="เบอร์โทร หรือ เลขบัตร ปชช.">
                    </div>
                    <div>
                        <label class="tr-label" for="promptpay_type">ประเภท PromptPay</label>
                        <select id="promptpay_type" name="promptpay_type" class="tr-select">
                            <option value="">-- ไม่ใช้ PromptPay --</option>
                            <option value="phone" {{ old('promptpay_type', $account->promptpay_type ?? '') === 'phone' ? 'selected' : '' }}>เบอร์โทรศัพท์</option>
                            <option value="citizen_id" {{ old('promptpay_type', $account->promptpay_type ?? '') === 'citizen_id' ? 'selected' : '' }}>เลขบัตรประจำตัวประชาชน</option>
                            <option value="ewallet" {{ old('promptpay_type', $account->promptpay_type ?? '') === 'ewallet' ? 'selected' : '' }}>e-Wallet ID</option>
                        </select>
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="QR Code & SMS Checker" icon="fa-mobile-screen">
                <div class="space-y-4">
                    <div>
                        <label class="tr-label" for="qr_image">QR Code สำหรับชำระเงิน</label>
                        @if(isset($account) && $account->qr_image)
                            <img src="{{ $account->qr_image_url }}" alt="QR Code" class="w-32 h-auto mb-2 rounded-lg border border-tr-border">
                        @endif
                        <input type="file" id="qr_image" name="qr_image" accept="image/*" class="tr-input">
                        <p class="tr-help">อัพโหลดรูป QR Code ของบัญชีนี้ ใช้รูปโปสเตอร์ทั้งใบได้ หน้าชำระเงินแสดงตามสัดส่วนรูปจริง - ไม่บังคับ</p>
                    </div>

                    <div class="flex items-center justify-between gap-4 p-3 rounded-xl border border-tr-border">
                        <label for="sms_checker_enabled" class="flex-1">
                            <b class="block">เปิดใช้ SMS Checker ยืนยันอัตโนมัติ</b>
                            <span class="tr-help">เมื่อมีเงินโอนเข้าบัญชีนี้ ระบบจะตรวจจับ SMS จากธนาคารและยืนยันอัตโนมัติ</span>
                        </label>
                        <input type="hidden" name="sms_checker_enabled" value="0">
                        <input type="checkbox" name="sms_checker_enabled" value="1" id="sms_checker_enabled" class="tr-switch"
                               {{ old('sms_checker_enabled', $account->sms_checker_enabled ?? false) ? 'checked' : '' }}>
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="ตั้งค่า" icon="fa-gear">
                <div class="space-y-4">
                    <div class="flex items-center justify-between gap-4">
                        <label for="is_active" class="flex-1">เปิดใช้งานบัญชีนี้</label>
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" id="is_active" class="tr-switch"
                               {{ old('is_active', $account->is_active ?? true) ? 'checked' : '' }}>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <label for="is_default" class="flex-1">ตั้งเป็นบัญชีหลัก (default)</label>
                        <input type="hidden" name="is_default" value="0">
                        <input type="checkbox" name="is_default" value="1" id="is_default" class="tr-switch"
                               {{ old('is_default', $account->is_default ?? false) ? 'checked' : '' }}>
                    </div>
                    <div>
                        <label class="tr-label" for="notes">หมายเหตุ (admin only)</label>
                        <textarea id="notes" name="notes" rows="2" class="tr-textarea" placeholder="หมายเหตุสำหรับ admin">{{ old('notes', $account->notes ?? '') }}</textarea>
                    </div>
                </div>
            </x-royal.section>
        </section>

        <x-royal.savebar :label="isset($account) ? 'บันทึก' : 'เพิ่มบัญชี'" :hint="isset($account) ? 'แก้ไขแล้วอย่าลืมบันทึก' : 'กรอกครบแล้วกดเพิ่มบัญชี'" :cancel="route('admin.payment-bank-accounts.index')" />
    </form>
</div>

<script>
    // อัพเดทชื่อธนาคารเมื่อเลือก dropdown
    function updateBankName(select) {
        const selected = select.options[select.selectedIndex];
        document.getElementById('bank_name').value = selected.dataset.name || '';
    }
</script>
@endsection
