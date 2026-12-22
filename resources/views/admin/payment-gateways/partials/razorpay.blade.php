{{-- Razorpay Configuration --}}
<x-royal.section title="การตั้งค่า Razorpay" icon="fa-bolt">
    <div class="space-y-4">
        <x-royal.alert tone="info">
            <strong>คำแนะนำ:</strong> Razorpay เป็น Payment Gateway ที่ได้รับความนิยมในอินเดีย รองรับหลายสกุลเงิน
                <a href="https://dashboard.razorpay.com/app/keys" target="_blank" class="tr-link">
                    ดูคีย์ของคุณที่นี่ <i class="fas fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i>
                </a>
        </x-royal.alert>

        <div>
            <label class="tr-label" for="cred_key_id">Key ID <span class="req">*</span></label>
            <input type="text" id="cred_key_id" name="credentials[key_id]"
                   value="{{ old('credentials.key_id', data_get($paymentGateway->credentials, 'key_id')) }}"
                   class="tr-input tr-code"
                   placeholder="rzp_live_..."
                   required>
            <p class="tr-help">
                Razorpay Dashboard → Settings → API Keys → Key ID
            </p>
        </div>

        <div>
            <label class="tr-label" for="cred_key_secret">Key Secret <span class="req">*</span></label>
            <input type="password" id="cred_key_secret" name="credentials[key_secret]"
                   value="{{ old('credentials.key_secret', data_get($paymentGateway->credentials, 'key_secret')) }}"
                   class="tr-input tr-code"
                   placeholder="Your Key Secret..."
                   required>
            <p class="tr-help">
                Razorpay Dashboard → Settings → API Keys → Key Secret
            </p>
        </div>

        <div>
            <label class="tr-label" for="cred_webhook_secret">Webhook Secret</label>
            <input type="password" id="cred_webhook_secret" name="credentials[webhook_secret]"
                   value="{{ old('credentials.webhook_secret', data_get($paymentGateway->credentials, 'webhook_secret')) }}"
                   class="tr-input tr-code"
                   placeholder="Webhook Secret...">
            <div class="mt-2 tr-help break-all">
                <strong>Webhook URL:</strong>
                <code class="tr-code">{{ url('/api/webhook/razorpay') }}</code>
            </div>
        </div>

        <div class="tr-total">
            <p class="mt-0 mb-2 font-semibold"><i class="fas fa-lightbulb text-tr-gold-ink" aria-hidden="true"></i> วิธีการรับ API Keys</p>
            <ol class="list-decimal pl-5 m-0 space-y-1">
                <li>เข้าสู่ระบบ <a href="https://dashboard.razorpay.com" target="_blank" class="tr-link">Razorpay Dashboard</a></li>
                <li>ไปที่ Settings → API Keys</li>
                <li>สร้าง API Key ใหม่ (ถ้ายังไม่มี)</li>
                <li>คัดลอก Key ID และ Key Secret</li>
                <li>สำหรับ Webhook: Settings → Webhooks → Add Webhook</li>
            </ol>
        </div>
    </div>
</x-royal.section>
