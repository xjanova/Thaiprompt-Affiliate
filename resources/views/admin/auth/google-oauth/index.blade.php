@extends('layouts.admin-royal')

@section('title', 'ตั้งค่า Google Login (OAuth)')

@section('content')
<div class="space-y-5" x-data="googleOAuthPage()">

    <x-royal.page-header title="Google Login (OAuth)" icon="fa-right-to-bracket" sub="ให้ลูกค้าเข้าสู่ระบบด้วยบัญชี Google — ใช้ได้ทั้งเว็บและแอป Thai Prompt" />

    <x-royal.stats :items="[
        ['label' => 'สถานะ', 'value' => $isReady ? 'เปิดใช้งาน' : 'ยังไม่เปิด', 'icon' => 'fa-power-off', 'tone' => $isReady ? 'success' : 'warning'],
        ['label' => 'login ทั้งหมด', 'value' => number_format($settings->total_logins ?? 0), 'icon' => 'fa-users'],
        ['label' => 'ล่าสุด', 'value' => $settings->last_login_at ? $settings->last_login_at->diffForHumans() : '-', 'icon' => 'fa-clock', 'tone' => 'info'],
    ]" />

    @cannot('manage-login-security')
        @include('admin.settings._login-security-locked')
    @endcannot

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <form method="POST" action="{{ route('admin.auth.google-oauth.update') }}" class="xl:col-span-2 space-y-4 min-w-0">
            @csrf
            @method('PUT')
            <fieldset class="space-y-4 min-w-0" @disabled(! Gate::allows('manage-login-security'))>

            <div class="tr-card">
                <label class="tr-card-body flex items-center justify-between gap-4 cursor-pointer">
                    <span>
                        <span class="block font-semibold">เปิดใช้งาน Google Login</span>
                        <span class="tr-hint">เปิดแล้ว → ปุ่ม "เข้าสู่ระบบด้วย Google" แสดงบนเว็บและในแอป · ปิด = ซ่อนทุกที่</span>
                    </span>
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="tr-switch" @checked(old('is_active', $settings->is_active))>
                </label>
            </div>

            <x-royal.card title="ค่าจาก Google Cloud (OAuth client แบบ Web application)" icon="fa-key">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label for="client_id" class="tr-label">Client ID</label>
                        <input type="text" id="client_id" name="client_id" autocomplete="off" spellcheck="false"
                               value="{{ old('client_id', $settings->client_id) }}"
                               placeholder="เช่น 123456789012-abcdefg.apps.googleusercontent.com" class="tr-input">
                        <p class="tr-help">ลงท้ายด้วย .apps.googleusercontent.com</p>
                    </div>

                    {{-- Client secret (ไม่เคยแสดงค่าเดิม) --}}
                    <div>
                        <label for="client_secret" class="tr-label">
                            Client secret
                            @if($hasSecret)
                                <span class="text-tr-success ml-2"><i class="fas fa-check"></i> บันทึกแล้ว (ปล่อยว่างเพื่อคงค่าเดิม)</span>
                            @endif
                        </label>
                        <div class="flex gap-2">
                            <input :type="showSecret ? 'text' : 'password'" type="password" id="client_secret" name="client_secret" autocomplete="new-password" spellcheck="false"
                                   placeholder="{{ $hasSecret ? '••••••••••••••••' : 'วาง Client secret จาก Google Cloud' }}" class="tr-input">
                            <button type="button" class="tr-btn" @click="showSecret = !showSecret" :aria-label="showSecret ? 'ซ่อน' : 'แสดง'">
                                <i :class="showSecret ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                            </button>
                        </div>
                        <p class="tr-help"><i class="fas fa-triangle-exclamation text-tr-warning"></i> เป็นความลับ — เก็บแบบเข้ารหัสในฐานข้อมูล และจะไม่แสดงค่าเดิมบนหน้านี้อีก</p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="redirect_ro" class="tr-label">Redirect URI (วางใน Google Cloud)</label>
                        <div class="flex flex-col sm:flex-row gap-2">
                            <input type="text" id="redirect_ro" readonly value="{{ $redirectUri }}" class="tr-input flex-1">
                            <button type="button" class="tr-btn" @click="copy(@js($redirectUri), $event)"><i class="fas fa-copy"></i> คัดลอก</button>
                        </div>
                        <p class="tr-help">ใช้ URI นี้ตัวเดียวทั้งเว็บและแอป (แอปเปิดหน้าเว็บเข้าสู่ระบบแล้วพากลับแอปเอง)</p>
                    </div>
                </div>
            </x-royal.card>

            </fieldset>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-between gap-3">
                <button type="button" class="tr-btn" @click="testConfig()" :disabled="testing">
                    <i class="fas fa-plug"></i>
                    <span x-show="!testing">ตรวจการตั้งค่า</span>
                    <span x-show="testing" x-cloak>กำลังตรวจ...</span>
                </button>
                @can('manage-login-security')
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึกการตั้งค่า</button>
                @endcan
            </div>

            <div x-show="testResult" x-cloak x-transition class="tr-alert" :class="testResult?.success ? 'is-success' : 'is-danger'">
                <i class="fas" :class="testResult?.success ? 'fa-circle-check' : 'fa-triangle-exclamation'"></i>
                <div class="font-semibold" x-text="testResult?.message"></div>
            </div>
        </form>

        <x-royal.card title="วิธีตั้งค่า (ทำครั้งเดียว ประมาณ 5 นาที)" icon="fa-circle-info">
            <ol class="list-decimal pl-5 space-y-2">
                <li>เข้า <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener" class="tr-link">console.cloud.google.com → APIs &amp; Services → Credentials</a> (เลือกหรือสร้างโปรเจกต์)</li>
                <li>ครั้งแรกต้องตั้ง <strong>OAuth consent screen</strong> ก่อน: เลือก <strong>External</strong> → ใส่ชื่อแอป "Thai Prompt" + อีเมลติดต่อ → โดเมน <code class="tr-code">thaiprompt.online</code> → กด <strong>Publish app</strong> (ไม่งั้นล็อกอินได้เฉพาะอีเมลทดสอบ)</li>
                <li>กด <strong>Create credentials → OAuth client ID</strong> → Application type เลือก <strong>Web application</strong></li>
                <li>ช่อง <strong>Authorized redirect URIs</strong> กด Add URI แล้ววางค่านี้ (ต้องตรงทุกตัวอักษร):
                    <div class="mt-1"><code class="tr-code select-all break-all">{{ $redirectUri }}</code></div>
                </li>
                <li>กด Create → คัดลอก <strong>Client ID</strong> กับ <strong>Client secret</strong> มาวางในฟอร์ม → เปิด "เปิดใช้งาน" → บันทึก</li>
                <li>เสร็จแล้วปุ่ม "เข้าสู่ระบบด้วย Google" จะแสดงเองที่หน้า /login, /register และในแอป (แอปไม่ต้องอัปเดตค่าใดๆ เพิ่ม)</li>
            </ol>
        </x-royal.card>
    </div>
</div>

<script>
function googleOAuthPage() {
    return {
        showSecret: false,
        testing: false,
        testResult: null,

        // คัดลอก redirect URI
        copy(text, event) {
            const button = event.currentTarget;
            navigator.clipboard.writeText(text).then(() => {
                button.innerText = 'คัดลอกแล้ว';
            }).catch(() => {
                button.innerText = 'คัดลอกไม่ได้ — เลือกข้อความเอง';
            });
        },

        // ตรวจว่าตั้งค่าครบ (ไม่ยิงไป Google)
        testConfig() {
            this.testing = true;
            this.testResult = null;

            fetch(@js(route('admin.auth.google-oauth.test')), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': @js(csrf_token()),
                    'Accept': 'application/json',
                },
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
