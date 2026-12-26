@extends('layouts.admin-royal')

@section('title', 'ตั้งค่า Facebook Login (OAuth)')

@php
    $autoOptions = [
        ['key' => 'auto_create_user', 'label' => 'สร้าง User account อัตโนมัติ', 'desc' => 'ถ้าไม่มีในระบบ → สร้างใหม่จาก FB profile'],
        ['key' => 'auto_create_wallet', 'label' => 'สร้าง Wallet อัตโนมัติ', 'desc' => 'รองรับการรับคอมมิชชั่นทันที'],
        ['key' => 'auto_create_mlm_member', 'label' => 'สร้างสมาชิกสายงานอัตโนมัติ', 'desc' => 'ผูกสาย sponsor (default: Super Admin) — เข้าระบบ Affiliate'],
    ];
@endphp

@section('content')
<div class="space-y-5" x-data="facebookOAuthPage()">

    <x-royal.page-header title="Facebook Login (OAuth)" icon="fa-right-to-bracket" sub="ตั้งค่าให้ลูกค้า login ด้วย Facebook → เข้าหน้า wallet/รายได้" />

    <x-royal.stats :items="[
        ['label' => 'สถานะ', 'value' => $settings->is_enabled ? 'เปิดใช้งาน' : 'ยังไม่เปิด', 'icon' => 'fa-power-off', 'tone' => $settings->is_enabled ? 'success' : 'warning'],
        ['label' => 'login ทั้งหมด', 'value' => number_format($settings->total_logins ?? 0), 'icon' => 'fa-users'],
        ['label' => 'ล่าสุด', 'value' => $settings->last_login_at ? $settings->last_login_at->diffForHumans() : '-', 'icon' => 'fa-clock', 'tone' => 'info'],
    ]" />

    @cannot('manage-login-security')
        @include('admin.settings._login-security-locked')
    @endcannot

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <form method="POST" action="{{ route('admin.auth.facebook-oauth.update') }}" class="xl:col-span-2 space-y-4 min-w-0">
            @csrf
            @method('PUT')
            <fieldset class="space-y-4 min-w-0" @disabled(! Gate::allows('manage-login-security'))>

            <div class="tr-card">
                <label class="tr-card-body flex items-center justify-between gap-4 cursor-pointer">
                    <span>
                        <span class="block font-semibold">เปิดใช้งาน Facebook Login</span>
                        <span class="tr-hint">เมื่อเปิด → ปุ่ม "เข้าสู่ระบบด้วย Facebook" จะแสดงบนหน้า /login</span>
                    </span>
                    <input type="hidden" name="is_enabled" value="0">
                    <input type="checkbox" name="is_enabled" value="1" class="tr-switch" @checked(old('is_enabled', $settings->is_enabled))>
                </label>
            </div>

            <x-royal.card title="Credentials จาก Facebook Developer Console" icon="fa-key">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label for="app_id" class="tr-label">App ID (Client ID)</label>
                        <input type="text" id="app_id" name="app_id" value="{{ old('app_id', $settings->app_id) }}" placeholder="เช่น 664172615253513" class="tr-input">
                        <p class="tr-help">ตัวเลข ID ของ FB App</p>
                    </div>
                    <div>
                        <label for="app_secret" class="tr-label">
                            App Secret
                            @if($settings->app_secret)
                                <span class="text-tr-success ml-2"><i class="fas fa-check"></i> บันทึกแล้ว (ปล่อยว่างเพื่อคงค่าเดิม)</span>
                            @endif
                        </label>
                        <div class="flex gap-2">
                            <input :type="showSecret ? 'text' : 'password'" type="password" id="app_secret" name="app_secret" autocomplete="new-password"
                                   placeholder="{{ $settings->app_secret ? '••••••••••••••••' : 'กรอก App Secret จาก FB Console' }}" class="tr-input">
                            <button type="button" class="tr-btn" @click="showSecret = !showSecret" :aria-label="showSecret ? 'ซ่อน' : 'แสดง'">
                                <i :class="showSecret ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                            </button>
                        </div>
                        <p class="tr-help"><i class="fas fa-triangle-exclamation text-tr-warning"></i> App Secret เป็นความลับ — จัดเก็บแบบเข้ารหัสในฐานข้อมูล อย่าแชร์กับคนอื่น</p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="redirect_uri" class="tr-label">Redirect URI (Callback URL)</label>
                        <input type="text" id="redirect_uri" name="redirect_uri"
                               value="{{ old('redirect_uri', $settings->redirect_uri ?? $suggestedRedirectUri) }}"
                               placeholder="{{ $suggestedRedirectUri }}" class="tr-input">
                        <p class="tr-help">ต้องตรงกับ "Valid OAuth Redirect URIs" ใน FB Console เป๊ะๆ — แนะนำใช้: <code class="tr-code break-all">{{ $suggestedRedirectUri }}</code></p>
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="ตัวเลือกขั้นสูง" icon="fa-gear">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label for="graph_version" class="tr-label">Graph API Version</label>
                        <input id="graph_version" name="graph_version" type="text" readonly value="{{ \App\Support\FacebookGraphApi::VERSION }}" class="tr-input">
                    </div>
                    <div>
                        <label for="scopes" class="tr-label">OAuth Scopes (1 ตัวต่อบรรทัด)</label>
                        <textarea id="scopes" name="scopes" rows="2" placeholder="email&#10;public_profile" class="tr-textarea">{{ old('scopes', is_array($settings->scopes) ? implode("\n", $settings->scopes) : "email\npublic_profile") }}</textarea>
                    </div>
                </div>

                <div class="border-t border-tr-line pt-4 mt-4">
                    <p class="font-semibold mb-2">เมื่อมี user ใหม่ login ผ่าน FB:</p>
                    <div class="grid 2xl:grid-cols-3 gap-2">
                        @foreach ($autoOptions as $opt)
                            <label class="tr-option">
                                <input type="hidden" name="{{ $opt['key'] }}" value="0">
                                <input type="checkbox" name="{{ $opt['key'] }}" value="1" class="tr-check" @checked(old($opt['key'], $settings->{$opt['key']} ?? true))>
                                <span><span class="block font-semibold">{{ $opt['label'] }}</span><span class="tr-hint">{{ $opt['desc'] }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </x-royal.card>

            </fieldset>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-between gap-3">
                <button type="button" class="tr-btn" @click="testConfig()" :disabled="testing">
                    <i class="fas fa-plug"></i>
                    <span x-show="!testing">ทดสอบการตั้งค่า</span>
                    <span x-show="testing" x-cloak>กำลังทดสอบ...</span>
                </button>
                @can('manage-login-security')
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึกการตั้งค่า</button>
                @endcan
            </div>

            <div x-show="testResult" x-cloak x-transition class="tr-alert" :class="testResult?.success ? 'is-success' : 'is-danger'">
                <i class="fas" :class="testResult?.success ? 'fa-circle-check' : 'fa-triangle-exclamation'"></i>
                <div class="min-w-0">
                    <p class="font-semibold" x-text="testResult?.message"></p>
                    <template x-if="testResult?.success">
                        <div class="mt-2 space-y-1">
                            <div>Redirect URI: <code class="tr-code break-all" x-text="testResult?.redirect_uri"></code></div>
                            <div>Scopes: <code class="tr-code" x-text="testResult?.scopes?.join(', ')"></code></div>
                        </div>
                    </template>
                </div>
            </div>
        </form>

        <x-royal.card title="วิธีตั้งค่า Facebook App" icon="fa-circle-info">
            <ol class="list-decimal pl-5 space-y-2">
                <li>ไปที่ <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener" class="tr-link">developers.facebook.com/apps</a> → สร้าง App หรือเลือก App ที่มี</li>
                <li>เพิ่ม <strong>Facebook Login</strong> product → เปิด Web platform</li>
                <li>คัดลอก <strong>App ID</strong> + <strong>App Secret</strong> จาก Settings → Basic มาใส่ในฟอร์ม</li>
                <li>เพิ่ม <strong>Valid OAuth Redirect URIs</strong> ใน FB Console:
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <code class="tr-code select-all break-all">{{ $callbackRouteUrl }}</code>
                        <button type="button" class="tr-btn tr-btn-sm" @click="copy(@js($callbackRouteUrl), $event)"><i class="fas fa-copy"></i> คัดลอก</button>
                    </div>
                </li>
                <li>เปิดใช้งาน → บันทึก → ลูกค้าจะเห็นปุ่ม "เข้าสู่ระบบด้วย Facebook" บนหน้า /login</li>
            </ol>
        </x-royal.card>
    </div>
</div>

<script>
// แก้บั๊ก: เดิมหา component ด้วย document.querySelector('[x-data]') ซึ่งได้ของเปลือกหน้า ไม่ใช่ของหน้านี้
function facebookOAuthPage() {
    return {
        showSecret: false,
        testing: false,
        testResult: null,

        copy(text, event) {
            const button = event.currentTarget;
            navigator.clipboard.writeText(text)
                .then(() => { button.innerText = 'คัดลอกแล้ว'; })
                .catch(() => { button.innerText = 'คัดลอกไม่ได้ — เลือกข้อความเอง'; });
        },

        testConfig() {
            this.testing = true;
            this.testResult = null;

            fetch(@js(route('admin.auth.facebook-oauth.test')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json' },
            })
            .then(r => r.json())
            .then(data => { this.testResult = data; })
            .catch(() => { this.testResult = { success: false, message: 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ ลองใหม่อีกครั้ง' }; })
            .finally(() => { this.testing = false; });
        },
    };
}
</script>
@endsection
