@extends('layouts.admin-royal')

@section('title', 'ตั้งค่า OTP')

@php
    // ส่งไม่ผ่าน → ยึดค่าที่เพิ่งกรอก (ช่องที่เอาติ๊กออกต้องไม่เด้งกลับ)
    $on = fn (string $key) => session()->hasOldInput() ? (bool) old($key) : (bool) $settings->{$key};
    $provider = old('provider', $settings->provider);
    $providers = ['twilio' => ['Twilio', 'fa-comments'], 'nexmo' => ['Nexmo', 'fa-comment-sms'], 'custom' => ['Custom API', 'fa-code']];
    // ค่าเดิมเป็น line (ไม่มีการ์ดเลือก) — คงตัวเลือกไว้ ไม่ให้บันทึกแล้วหาย
    if ($provider === 'line') {
        $providers['line'] = ['LINE', 'fa-message'];
    }
@endphp

@section('content')
<div class="space-y-5" x-data="otpPage()" @keydown.escape.window="testOpen = false">

    <x-royal.page-header title="ตั้งค่า OTP" icon="fa-shield-halved" sub="ยืนยันเบอร์โทรด้วยรหัสใช้ครั้งเดียว เลือกผู้ให้บริการและกติกาการส่ง">
        <a href="{{ route('admin.two-factor.settings') }}" class="tr-btn"><i class="fas fa-user-shield"></i> ตั้งค่า 2FA</a>
        <button type="button" class="tr-btn tr-btn-primary" @click="testOpen = true; result = null"><i class="fas fa-paper-plane"></i> ทดสอบส่ง OTP</button>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'ระบบ OTP', 'value' => $settings->enabled ? 'เปิดใช้' : 'ปิดอยู่', 'icon' => 'fa-power-off', 'tone' => $settings->enabled ? 'success' : 'danger'],
        ['label' => 'ผู้ให้บริการ', 'value' => ucfirst($settings->provider), 'icon' => 'fa-server'],
        ['label' => 'รหัส / อายุ', 'value' => $settings->otp_length . ' หลัก', 'icon' => 'fa-key', 'tone' => 'info', 'note' => 'ใช้ได้ ' . $settings->otp_expiry_minutes . ' นาที · ลองได้ ' . $settings->max_attempts . ' ครั้ง'],
        ['label' => 'จำกัดการขอ', 'value' => $settings->rate_limit_per_phone . ' ครั้ง', 'icon' => 'fa-gauge', 'tone' => 'warning', 'note' => 'ต่อเบอร์ ทุก ' . $settings->rate_limit_window . ' นาที'],
    ]" />

    @cannot('manage-login-security')
        @include('admin.settings._login-security-locked')
    @endcannot

    <form action="{{ route('admin.otp.settings.update') }}" method="POST">
        @csrf
        @method('PUT')
        <fieldset class="space-y-4 min-w-0" @disabled(! Gate::allows('manage-login-security'))>

        <div class="grid xl:grid-cols-3 gap-4 items-start">
            <div class="xl:col-span-2 space-y-4 min-w-0">
                <x-royal.card title="การเปิดใช้งาน" icon="fa-power-off">
                    <label class="flex items-center justify-between gap-4 cursor-pointer">
                        <span><span class="block font-semibold">เปิดใช้การยืนยันด้วย OTP</span><span class="tr-hint">ใช้ยืนยันเบอร์โทรศัพท์ด้วยรหัสใช้ครั้งเดียว</span></span>
                        <input type="checkbox" class="tr-switch" name="enabled" value="1" @checked($on('enabled'))>
                    </label>
                </x-royal.card>

                <x-royal.card title="ผู้ให้บริการ SMS" icon="fa-server">
                    <div class="grid sm:grid-cols-3 gap-3 mb-4">
                        @foreach($providers as $value => [$name, $icon])
                            <label class="tr-option">
                                <input type="radio" class="tr-check" name="provider" value="{{ $value }}" x-model="provider" @checked($provider === $value)>
                                <i class="fas {{ $icon }} text-tr-gold-ink"></i>
                                <span class="font-semibold">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div x-show="provider === 'twilio'" x-cloak class="grid md:grid-cols-3 gap-4">
                        <div>
                            <label class="tr-label" for="twilio_sid">Account SID</label>
                            <input type="text" id="twilio_sid" name="twilio_sid" class="tr-input" value="{{ old('twilio_sid', $settings->twilio_sid) }}" placeholder="ACxxxxxxxxxxxxxxxx" autocomplete="off">
                            @error('twilio_sid')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="twilio_token">Auth Token</label>
                            <input type="password" id="twilio_token" name="twilio_token" class="tr-input" autocomplete="new-password" placeholder="{{ $settings->twilio_token ? 'บันทึกแล้ว (เว้นว่าง = คงเดิม)' : 'Auth Token' }}">
                            @error('twilio_token')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="twilio_from">เบอร์ผู้ส่ง</label>
                            <input type="text" id="twilio_from" name="twilio_from" class="tr-input" value="{{ old('twilio_from', $settings->twilio_from) }}" placeholder="+1234567890">
                            @error('twilio_from')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <p class="tr-help md:col-span-3">ดูค่าได้จาก <a href="https://console.twilio.com" target="_blank" rel="noopener" class="tr-link">Twilio Console</a></p>
                    </div>

                    <div x-show="provider === 'nexmo'" x-cloak class="grid md:grid-cols-3 gap-4">
                        <div>
                            <label class="tr-label" for="nexmo_key">API Key</label>
                            <input type="text" id="nexmo_key" name="nexmo_key" class="tr-input" value="{{ old('nexmo_key', $settings->nexmo_key) }}" autocomplete="off">
                            @error('nexmo_key')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="nexmo_secret">API Secret</label>
                            <input type="password" id="nexmo_secret" name="nexmo_secret" class="tr-input" autocomplete="new-password" placeholder="{{ $settings->nexmo_secret ? 'บันทึกแล้ว (เว้นว่าง = คงเดิม)' : 'API Secret' }}">
                            @error('nexmo_secret')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="nexmo_from">ชื่อ/เบอร์ผู้ส่ง</label>
                            <input type="text" id="nexmo_from" name="nexmo_from" class="tr-input" value="{{ old('nexmo_from', $settings->nexmo_from) }}">
                            @error('nexmo_from')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div x-show="provider === 'custom'" x-cloak class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="tr-label" for="custom_api_url">API URL</label>
                            <input type="url" id="custom_api_url" name="custom_api_url" class="tr-input" value="{{ old('custom_api_url', $settings->custom_api_url) }}" placeholder="https://api.example.com/sms">
                            @error('custom_api_url')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="custom_api_key">API Key</label>
                            <input type="password" id="custom_api_key" name="custom_api_key" class="tr-input" autocomplete="new-password" placeholder="{{ $settings->custom_api_key ? 'บันทึกแล้ว (เว้นว่าง = คงเดิม)' : 'ไม่บังคับ' }}">
                        </div>
                        <div class="md:col-span-2">
                            <label class="tr-label" for="custom_api_headers">Headers (JSON)</label>
                            <textarea id="custom_api_headers" name="custom_api_headers" rows="3" class="tr-textarea" placeholder='{"Content-Type": "application/json"}'>{{ old('custom_api_headers', $settings->custom_api_headers) }}</textarea>
                        </div>
                    </div>
                </x-royal.card>

                <x-royal.card title="รหัส OTP และการจำกัด" icon="fa-key">
                    <div class="grid md:grid-cols-3 gap-4">
                        <div>
                            <label class="tr-label" for="otp_length">จำนวนหลัก <span class="req">*</span></label>
                            <input type="number" id="otp_length" name="otp_length" class="tr-input" min="4" max="8" required value="{{ old('otp_length', $settings->otp_length) }}">
                            <p class="tr-help">4 – 8 หลัก</p>
                        </div>
                        <div>
                            <label class="tr-label" for="otp_expiry_minutes">อายุรหัส (นาที) <span class="req">*</span></label>
                            <input type="number" id="otp_expiry_minutes" name="otp_expiry_minutes" class="tr-input" min="1" max="60" required x-model="expiry" value="{{ old('otp_expiry_minutes', $settings->otp_expiry_minutes) }}">
                            <p class="tr-help">1 – 60 นาที</p>
                        </div>
                        <div>
                            <label class="tr-label" for="max_attempts">กรอกผิดได้สูงสุด <span class="req">*</span></label>
                            <input type="number" id="max_attempts" name="max_attempts" class="tr-input" min="1" max="10" required value="{{ old('max_attempts', $settings->max_attempts) }}">
                            <p class="tr-help">1 – 10 ครั้ง</p>
                        </div>
                        <div>
                            <label class="tr-label" for="rate_limit_per_phone">ขอรหัสได้ต่อเบอร์ (ครั้ง) <span class="req">*</span></label>
                            <input type="number" id="rate_limit_per_phone" name="rate_limit_per_phone" class="tr-input" min="1" max="20" required value="{{ old('rate_limit_per_phone', $settings->rate_limit_per_phone) }}">
                        </div>
                        <div>
                            <label class="tr-label" for="rate_limit_window">ภายในช่วงเวลา (นาที) <span class="req">*</span></label>
                            <input type="number" id="rate_limit_window" name="rate_limit_window" class="tr-input" min="1" max="1440" required value="{{ old('rate_limit_window', $settings->rate_limit_window) }}">
                        </div>
                        <label class="tr-option justify-between self-end">
                            <span>ใช้ตัวอักษรผสมตัวเลข</span>
                            <input type="checkbox" class="tr-switch" name="alphanumeric" value="1" @checked($on('alphanumeric'))>
                        </label>
                    </div>
                </x-royal.card>
            </div>

            <div class="space-y-4 min-w-0">
                <x-royal.card title="ข้อความ SMS" icon="fa-envelope-open-text">
                    <label class="tr-label" for="message_template">ข้อความ <span class="req">*</span></label>
                    <textarea id="message_template" name="message_template" rows="3" class="tr-textarea" required x-model="template">{{ old('message_template', $settings->message_template) }}</textarea>
                    <p class="tr-help">ใช้ <code class="tr-code">{code}</code> แทนรหัส และ <code class="tr-code">{expiry}</code> แทนจำนวนนาที</p>
                    <div class="tr-label mt-3">ตัวอย่างที่ผู้ใช้เห็น</div>
                    <div class="tr-alert whitespace-pre-line" x-text="template.split('{code}').join('123456').split('{expiry}').join(expiry)"></div>
                </x-royal.card>

                {{-- เดิมหน้านี้ไม่มีช่องสองตัวนี้ กดบันทึกแล้ว LINE OTP ถูกปิดและข้อความถูกลบ --}}
                <x-royal.card title="OTP ผ่าน LINE" icon="fa-message">
                    <label class="flex items-center justify-between gap-4 cursor-pointer mb-3">
                        <span class="font-semibold">เปิดส่งรหัสผ่าน LINE</span>
                        <input type="checkbox" class="tr-switch" name="enable_line_otp" value="1" @checked($on('enable_line_otp'))>
                    </label>
                    <label class="tr-label" for="line_otp_message_template">ข้อความ LINE</label>
                    <textarea id="line_otp_message_template" name="line_otp_message_template" rows="3" class="tr-textarea">{{ old('line_otp_message_template', $settings->line_otp_message_template) }}</textarea>
                </x-royal.card>

                <x-royal.card title="รูปแบบเบอร์ที่รองรับ" icon="fa-phone">
                    <div class="flex flex-wrap gap-2">
                        <code class="tr-code">0812345678</code><code class="tr-code">66812345678</code><code class="tr-code">+66812345678</code>
                    </div>
                </x-royal.card>
            </div>
        </div>

        <div class="tr-card">
            <div class="tr-card-body flex flex-wrap items-center justify-between gap-3">
                <p class="text-tr-muted"><i class="fas fa-circle-info"></i> การเปลี่ยนแปลงมีผลทันที</p>
                @can('manage-login-security')
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึกการตั้งค่า</button>
                @endcan
            </div>
        </div>
        </fieldset>
    </form>

    <div class="tr-modal" x-show="testOpen" x-cloak @click.self="testOpen = false">
        <form class="tr-modal-box" @submit.prevent="sendTest()" role="dialog" aria-modal="true" aria-labelledby="test-title">
            <div class="tr-modal-h">
                <i class="fas fa-paper-plane" aria-hidden="true"></i>
                <h2 id="test-title">ทดสอบส่ง OTP</h2>
            </div>
            <div class="tr-modal-b space-y-3">
                <div>
                    <label for="test_phone" class="tr-label">เบอร์โทรศัพท์</label>
                    <input type="tel" id="test_phone" x-model="phone" class="tr-input" placeholder="0812345678" required>
                    <p class="tr-help">ส่ง SMS จริงไปที่เบอร์นี้ (มีค่าใช้จ่ายตามผู้ให้บริการ) ใช้ค่าที่บันทึกแล้ว</p>
                </div>
                <div x-show="result" x-cloak class="tr-alert" :class="result?.success ? 'is-success' : 'is-danger'" x-text="result?.message"></div>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="testOpen = false">ปิด</button>
                <button type="submit" class="tr-btn tr-btn-primary" :disabled="sending">
                    <span x-show="!sending">ส่ง OTP</span><span x-show="sending" x-cloak>กำลังส่ง...</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function otpPage() {
    return {
        provider: @js($provider),
        template: @js(old('message_template', $settings->message_template)),
        expiry: @js((string) old('otp_expiry_minutes', $settings->otp_expiry_minutes)),
        testOpen: false,
        sending: false,
        phone: '',
        result: null,

        sendTest() {
            if (this.sending) return;
            this.sending = true;
            this.result = null;

            fetch(@js(route('admin.otp.test')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ test_phone: this.phone }),
            })
            .then(r => r.json())
            .then(data => { this.result = data; })
            .catch(() => { this.result = { success: false, message: 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ ลองใหม่อีกครั้ง' }; })
            .finally(() => { this.sending = false; });
        },
    };
}
</script>
@endsection
