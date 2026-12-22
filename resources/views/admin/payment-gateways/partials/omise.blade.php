{{-- Omise Configuration --}}
<x-royal.section title="การตั้งค่า Omise" icon="fa-credit-card">
    <div class="space-y-4">
        <x-royal.alert tone="info">
            <strong>คำแนะนำ:</strong> Omise เป็น Payment Gateway ที่ได้รับความนิยมในเอเชียตะวันออกเฉียงใต้
                <a href="https://dashboard.omise.co/keys" target="_blank" class="tr-link">
                    ดูคีย์ของคุณที่นี่ <i class="fas fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i>
                </a>
        </x-royal.alert>

        <div>
            <label class="tr-label" for="cred_public_key">Public Key <span class="req">*</span></label>
            <input type="text" id="cred_public_key" name="credentials[public_key]"
                   value="{{ old('credentials.public_key', data_get($paymentGateway->credentials, 'public_key')) }}"
                   class="tr-input tr-code"
                   placeholder="pkey_..."
                   required>
            <p class="tr-help">
                Omise Dashboard → API Keys → Public key
            </p>
        </div>

        <div>
            <label class="tr-label" for="cred_secret_key">Secret Key <span class="req">*</span></label>
            <input type="password" id="cred_secret_key" name="credentials[secret_key]"
                   value="{{ old('credentials.secret_key', data_get($paymentGateway->credentials, 'secret_key')) }}"
                   class="tr-input tr-code"
                   placeholder="skey_..."
                   required>
            <p class="tr-help">
                Omise Dashboard → API Keys → Secret key
            </p>
        </div>

        <div class="tr-total">
            <p class="mt-0 mb-2 font-semibold"><i class="fas fa-lightbulb text-tr-gold-ink" aria-hidden="true"></i> วิธีการรับ API Keys</p>
            <ol class="list-decimal pl-5 m-0 space-y-1">
                <li>เข้าสู่ระบบ <a href="https://dashboard.omise.co" target="_blank" class="tr-link">Omise Dashboard</a></li>
                <li>ไปที่เมนู API Keys</li>
                <li>คัดลอก Public key และ Secret key</li>
                <li>ใช้ Test keys สำหรับการทดสอบ</li>
                <li>ใช้ Live keys สำหรับการใช้งานจริง</li>
            </ol>
        </div>
    </div>
</x-royal.section>
