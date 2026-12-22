{{-- PromptPay Configuration --}}
<x-royal.section title="การตั้งค่า PromptPay" icon="fa-qrcode">
    <div class="space-y-4">
        <x-royal.alert tone="info">
            <strong>คำแนะนำ:</strong> PromptPay เป็นระบบชำระเงินของธนาคารแห่งประเทศไทย สามารถรับเงินผ่าน QR Code โดยใช้เบอร์โทรศัพท์หรือเลขบัตรประชาชน
        </x-royal.alert>

        <div>
            <label class="tr-label" for="cred_promptpay_id">PromptPay ID <span class="req">*</span></label>
            <input type="text" id="cred_promptpay_id" name="credentials[promptpay_id]"
                   value="{{ old('credentials.promptpay_id', data_get($paymentGateway->credentials, 'promptpay_id')) }}"
                   class="tr-input"
                   placeholder="0812345678 หรือ 1234567890123"
                   required>
            <p class="tr-help">เบอร์โทรศัพท์มือถือ (10 หลัก) หรือเลขบัตรประชาชน (13 หลัก)</p>
        </div>

        <div>
            <label class="tr-label" for="cred_promptpay_name">ชื่อบัญชี PromptPay <span class="req">*</span></label>
            <input type="text" id="cred_promptpay_name" name="credentials[promptpay_name]"
                   value="{{ old('credentials.promptpay_name', data_get($paymentGateway->credentials, 'promptpay_name')) }}"
                   class="tr-input"
                   placeholder="นายสมชาย ใจดี"
                   required>
            <p class="tr-help">ชื่อ-นามสกุล เจ้าของบัญชี PromptPay</p>
        </div>

        <div>
            <label class="tr-label" for="cred_promptpay_type">ประเภท PromptPay</label>
            <select id="cred_promptpay_type" name="credentials[promptpay_type]"
                    class="tr-select">
                <option value="phone" {{ old('credentials.promptpay_type', data_get($paymentGateway->credentials, 'promptpay_type', 'phone')) === 'phone' ? 'selected' : '' }}>
                    เบอร์โทรศัพท์
                </option>
                <option value="citizen_id" {{ old('credentials.promptpay_type', data_get($paymentGateway->credentials, 'promptpay_type', 'phone')) === 'citizen_id' ? 'selected' : '' }}>
                    เลขบัตรประชาชน
                </option>
                <option value="ewallet" {{ old('credentials.promptpay_type', data_get($paymentGateway->credentials, 'promptpay_type', 'phone')) === 'ewallet' ? 'selected' : '' }}>
                    E-Wallet Tax ID
                </option>
            </select>
        </div>

        <div class="tr-total">
            <p class="mt-0 mb-2 font-semibold"><i class="fas fa-lightbulb text-tr-gold-ink" aria-hidden="true"></i> วิธีการใช้งาน</p>
            <ol class="list-decimal pl-5 m-0 space-y-1">
                <li>กรอก PromptPay ID (เบอร์โทรหรือเลขบัตรประชาชน)</li>
                <li>ระบุชื่อเจ้าของบัญชี</li>
                <li>ระบบจะสร้าง QR Code อัตโนมัติเมื่อลูกค้าฝากเงิน</li>
                <li>ลูกค้าสแกน QR Code และชำระเงินผ่านแอปธนาคาร</li>
            </ol>
        </div>
    </div>
</x-royal.section>
