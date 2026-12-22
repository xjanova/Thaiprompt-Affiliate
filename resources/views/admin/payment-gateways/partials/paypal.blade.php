{{-- PayPal Configuration --}}
<x-royal.section title="การตั้งค่า PayPal" icon="fa-wallet">
    <div class="space-y-4">
        <x-royal.alert tone="info">
            <strong>คำแนะนำ:</strong> PayPal เป็น Payment Gateway ที่ได้รับความนิยมทั่วโลก
                <a href="https://developer.paypal.com/dashboard/applications" target="_blank" class="tr-link">
                    ดูแอพของคุณที่นี่ <i class="fas fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i>
                </a>
        </x-royal.alert>

        <div>
            <label class="tr-label" for="cred_client_id">Client ID <span class="req">*</span></label>
            <input type="text" id="cred_client_id" name="credentials[client_id]"
                   value="{{ old('credentials.client_id', data_get($paymentGateway->credentials, 'client_id')) }}"
                   class="tr-input tr-code"
                   placeholder="AYourClientID..."
                   required>
            <p class="tr-help">
                PayPal Developer → My Apps & Credentials → Client ID
            </p>
        </div>

        <div>
            <label class="tr-label" for="cred_client_secret">Client Secret <span class="req">*</span></label>
            <input type="password" id="cred_client_secret" name="credentials[client_secret]"
                   value="{{ old('credentials.client_secret', data_get($paymentGateway->credentials, 'client_secret')) }}"
                   class="tr-input tr-code"
                   placeholder="EYourClientSecret..."
                   required>
            <p class="tr-help">
                PayPal Developer → My Apps & Credentials → Secret
            </p>
        </div>

        <div>
            <label class="tr-label" for="cred_mode">โหมด</label>
            <select id="cred_mode" name="credentials[mode]"
                    class="tr-select">
                <option value="sandbox" {{ old('credentials.mode', data_get($paymentGateway->credentials, 'mode', 'sandbox')) === 'sandbox' ? 'selected' : '' }}>
                    Sandbox (ทดสอบ)
                </option>
                <option value="live" {{ old('credentials.mode', data_get($paymentGateway->credentials, 'mode', 'sandbox')) === 'live' ? 'selected' : '' }}>
                    Live (จริง)
                </option>
            </select>
            <p class="tr-help">ใช้ Sandbox สำหรับการทดสอบ และ Live สำหรับการใช้งานจริง</p>
        </div>

        <div class="tr-total">
            <p class="mt-0 mb-2 font-semibold"><i class="fas fa-lightbulb text-tr-gold-ink" aria-hidden="true"></i> วิธีการรับ API Credentials</p>
            <ol class="list-decimal pl-5 m-0 space-y-1">
                <li>ไปที่ <a href="https://developer.paypal.com" target="_blank" class="tr-link">PayPal Developer</a></li>
                <li>Log in to Dashboard</li>
                <li>คลิก My Apps & Credentials</li>
                <li>สร้าง App ใหม่หรือเลือก App ที่มีอยู่</li>
                <li>คัดลอก Client ID และ Secret</li>
            </ol>
        </div>
    </div>
</x-royal.section>
