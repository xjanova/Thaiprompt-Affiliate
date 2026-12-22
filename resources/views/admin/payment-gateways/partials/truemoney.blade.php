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

        <div>
            <label class="tr-label" for="cred_app_secret">App Secret <span class="req">*</span></label>
            <input type="password" id="cred_app_secret" name="credentials[app_secret]"
                   value="{{ old('credentials.app_secret', data_get($paymentGateway->credentials, 'app_secret')) }}"
                   class="tr-input tr-code"
                   placeholder="Your App Secret..."
                   required>
        </div>

        <div>
            <label class="tr-label" for="cred_app_token">App Token</label>
            <input type="password" id="cred_app_token" name="credentials[app_token]"
                   value="{{ old('credentials.app_token', data_get($paymentGateway->credentials, 'app_token')) }}"
                   class="tr-input tr-code"
                   placeholder="Optional App Token...">
        </div>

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
