{{-- Stripe Configuration --}}
<x-royal.section title="การตั้งค่า Stripe" icon="fa-credit-card">
    <div class="space-y-4">
        <x-royal.alert tone="info">
            <strong>คำแนะนำ:</strong> Stripe เป็น Payment Gateway ระดับโลก รองรับบัตรเครดิต/เดบิตทั่วโลก
                <a href="https://dashboard.stripe.com/apikeys" target="_blank" class="tr-link">
                    ดูคีย์ของคุณที่นี่ <i class="fas fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i>
                </a>
        </x-royal.alert>

        <div>
            <label class="tr-label" for="cred_api_key">Publishable Key <span class="req">*</span></label>
            <input type="text" id="cred_api_key" name="credentials[api_key]"
                   value="{{ old('credentials.api_key', data_get($paymentGateway->credentials, 'api_key')) }}"
                   class="tr-input tr-code"
                   placeholder="pk_live_..."
                   required>
            <p class="tr-help">
                Stripe Dashboard → Developers → API Keys → Publishable key
            </p>
        </div>

        <div>
            <label class="tr-label" for="cred_secret_key">Secret Key <span class="req">*</span></label>
            <input type="password" id="cred_secret_key" name="credentials[secret_key]"
                   value="{{ old('credentials.secret_key', data_get($paymentGateway->credentials, 'secret_key')) }}"
                   class="tr-input tr-code"
                   placeholder="sk_live_..."
                   required>
            <p class="tr-help">
                Stripe Dashboard → Developers → API Keys → Secret key
            </p>
        </div>

        <div>
            <label class="tr-label" for="cred_webhook_secret">Webhook Secret</label>
            <input type="password" id="cred_webhook_secret" name="credentials[webhook_secret]"
                   value="{{ old('credentials.webhook_secret', data_get($paymentGateway->credentials, 'webhook_secret')) }}"
                   class="tr-input tr-code"
                   placeholder="whsec_...">
            <p class="tr-help">
                Stripe Dashboard → Developers → Webhooks → Add endpoint
            </p>
            <div class="mt-2 tr-help break-all">
                <strong>Webhook URL:</strong>
                <code class="tr-code">{{ url('/api/webhook/stripe') }}</code>
            </div>
        </div>

        <div x-show="testMode" class="border-t border-tr-border pt-4">
            <h3 class="mt-0 mb-3 font-semibold"><i class="fas fa-flask text-tr-gold-ink" aria-hidden="true"></i> คีย์สำหรับโหมดทดสอบ (Test Mode)</h3>

            <div class="space-y-3">
                <div>
                    <label class="tr-label" for="test_credentials_api_key">Test Publishable Key</label>
                    <input type="text" id="test_credentials_api_key" name="test_credentials[api_key]"
                           value="{{ old('test_credentials.api_key', $paymentGateway->test_credentials['api_key'] ?? '') }}"
                           class="tr-input tr-code"
                           placeholder="pk_test_...">
                </div>

                <div>
                    <label class="tr-label" for="test_credentials_secret_key">Test Secret Key</label>
                    <input type="password" id="test_credentials_secret_key" name="test_credentials[secret_key]"
                           value="{{ old('test_credentials.secret_key', $paymentGateway->test_credentials['secret_key'] ?? '') }}"
                           class="tr-input tr-code"
                           placeholder="sk_test_...">
                </div>
            </div>
        </div>

        <div class="tr-total">
            <p class="mt-0 mb-2 font-semibold"><i class="fas fa-lightbulb text-tr-gold-ink" aria-hidden="true"></i> วิธีการรับ API Keys</p>
            <ol class="list-decimal pl-5 m-0 space-y-1">
                <li>เข้าสู่ระบบ <a href="https://dashboard.stripe.com" target="_blank" class="tr-link">Stripe Dashboard</a></li>
                <li>คลิกที่ Developers → API Keys</li>
                <li>คัดลอก Publishable key และ Secret key</li>
                <li>สำหรับ Webhook: Developers → Webhooks → Add endpoint</li>
                <li>ใส่ URL: <code class="tr-code">{{ url('/api/webhook/stripe') }}</code></li>
            </ol>
        </div>
    </div>
</x-royal.section>
