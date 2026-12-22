{{-- TrueMoney Configuration --}}
<x-royal.section title="การตั้งค่า TrueMoney Wallet" icon="fa-wallet">
    <div class="space-y-4">
        <x-royal.alert tone="info">
            <strong>คำแนะนำ:</strong> TrueMoney Wallet เป็นกระเป๋าเงินอิเล็กทรอนิกส์ที่ได้รับความนิยมในไทย
        </x-royal.alert>

        <div>
            <label class="tr-label" for="cred_app_id">App ID <span class="req">*</span></label>
            <input type="text" id="cred_app_id" name="credentials[app_id]"
                   value="{{ old('credentials.app_id', data_get($paymentGateway->credentials, 'app_id')) }}"
                   class="tr-input tr-code"
                   placeholder="Your App ID..."
                   required>
            <p class="tr-help">
                ติดต่อทีม TrueMoney Business เพื่อรับ App ID
            </p>
        </div>

        @include('admin.payment-gateways._secret', ['key' => 'app_secret', 'label' => 'App Secret', 'required' => true, 'placeholder' => 'Your App Secret...'])

        @include('admin.payment-gateways._secret', ['key' => 'app_token', 'label' => 'App Token', 'placeholder' => 'ไม่บังคับ'])

        <div class="tr-total">
            <p class="mt-0 mb-2 font-semibold"><i class="fas fa-lightbulb text-tr-gold-ink" aria-hidden="true"></i> วิธีการสมัครใช้งาน</p>
            <ol class="list-decimal pl-5 m-0 space-y-1">
                <li>ติดต่อทีม TrueMoney Business</li>
                <li>ส่งเอกสารสำหรับการสมัคร Merchant</li>
                <li>รอการอนุมัติ (ประมาณ 5-7 วัน)</li>
                <li>รับ App ID, App Secret, และ App Token</li>
                <li>ทดสอบในโหมด Sandbox ก่อนใช้งานจริง</li>
            </ol>
        </div>
    </div>
</x-royal.section>
