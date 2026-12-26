@extends('layouts.admin-royal')

@section('title', 'ตั้งค่า LINE Official Account')

@php
    // ค่าเชื่อมต่อ (Channel / Secret / Token / Callback) แก้ได้เฉพาะ Super Admin — ช่องที่ปิดไว้ไม่ถูกส่งไปกับฟอร์ม
    $canConnect = Gate::allows('manage-login-security');
@endphp

@section('content')
<div class="space-y-4 md:space-y-5" x-data="lineOaPage()" @keydown.escape.window="conn.open = false; msg.open = false">
    <x-royal.page-header title="LINE Official Account" icon="fa-comments" sub="เชื่อมต่อ LINE Login และ Messaging API">
        <a href="{{ route('admin.line-oa.logs') }}" class="tr-btn"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ประวัติการใช้งาน</a>
        <button type="button" class="tr-btn" @click="testConnection()"><i class="fas fa-plug" aria-hidden="true"></i> ทดสอบการเชื่อมต่อ</button>
        <button type="button" class="tr-btn" @click="openMessage()"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งข้อความทดสอบ</button>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'ระบบ LINE OA', 'value' => $settings->is_active ? 'เปิด' : 'ปิด', 'icon' => 'fa-power-off', 'tone' => $settings->is_active ? 'success' : 'danger'],
        ['label' => 'LINE Login', 'value' => $settings->login_channel_id ? 'ตั้งค่าแล้ว' : 'ยังไม่ตั้ง', 'icon' => 'fa-right-to-bracket', 'tone' => $settings->login_channel_id ? 'success' : 'warning'],
        ['label' => 'ส่งข้อความ', 'value' => $settings->enable_line_messaging ? 'เปิด' : 'ปิด', 'icon' => 'fa-comments', 'tone' => $settings->enable_line_messaging ? 'success' : 'warning'],
        ['label' => 'บังคับสมัครผ่าน LINE', 'value' => $settings->require_line_registration ? 'บังคับ' : 'ไม่บังคับ', 'icon' => 'fa-user-shield', 'tone' => 'info'],
        ['label' => 'Login แอปมือถือ', 'value' => $settings->mobile_login_channel_id ? 'ตั้งค่าแล้ว' : 'ยังไม่ตั้ง', 'icon' => 'fa-mobile-screen', 'tone' => $settings->mobile_login_channel_id ? 'success' : 'warning'],
    ]" />

    @cannot('manage-login-security')
        @include('admin.settings._login-security-locked')
    @endcannot

    <form method="POST" action="{{ route('admin.line-oa.update') }}" data-once>
        @csrf
        @method('PUT')

        <section class="tr-card">
            <x-royal.section title="การเปิดใช้งาน" icon="fa-toggle-on" hint="ทดสอบการเชื่อมต่อก่อนเปิดใช้งานจริง">
                    @foreach([['is_active', 'เปิดระบบ LINE OA', 'เปิดใช้การเชื่อมต่อ LINE'], ['enable_line_messaging', 'เปิดส่งข้อความ', 'ให้ระบบส่งข้อความผ่าน Messaging API'], ['require_line_registration', 'บังคับสมัครผ่าน LINE', 'ต้องล็อกอิน LINE ก่อนสมัคร (KYC ระดับ 1)']] as [$field, $label, $hint])
                        <label class="flex items-start gap-3">
                            <input type="hidden" name="{{ $field }}" value="0">
                            <input type="checkbox" id="{{ $field }}" class="tr-switch shrink-0" name="{{ $field }}" value="1" @checked(old($field, $settings->{$field}))>
                            <span><b>{{ $label }}</b><span class="block tr-hint">{{ $hint }}</span></span>
                        </label>
                    @endforeach
            </x-royal.section>

            <x-royal.section title="LINE Login Channel (OAuth)" icon="fa-right-to-bracket" hint="ใช้ให้ผู้ใช้เข้าสู่ระบบ/สมัคร (คนละ Channel กับ Messaging API)">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="login_channel_id">Channel ID <span class="req">*</span></label>
                        <input id="login_channel_id" type="text" name="login_channel_id" value="{{ old('login_channel_id', $settings->login_channel_id) }}" class="tr-input" placeholder="1234567890" @disabled(! $canConnect)>
                        <p class="tr-help">LINE Developers Console → Login Channel → Basic Settings</p>
                    </div>
                    @if($canConnect)
                    <div>
                        <label class="tr-label" for="channel_secret"><i class="fas fa-key text-tr-gold-ink" aria-hidden="true"></i> Channel Secret <span class="req">*</span></label>
                        <input id="channel_secret" type="password" name="channel_secret" class="tr-input" placeholder="{{ $settings->channel_secret ? 'ตั้งค่าไว้แล้ว เว้นว่างเพื่อคงค่าเดิม' : 'ยังไม่ได้ตั้งค่า' }}" autocomplete="new-password">
                        @if($settings->channel_secret)
                            <p class="tr-help"><i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> ตั้งค่าไว้แล้ว กรอกเฉพาะเมื่อต้องการเปลี่ยน</p>
                            <label class="flex items-center gap-2 mt-1 tr-hint"><input type="checkbox" name="clear_channel_secret" value="1" class="tr-check"> ลบค่าที่ตั้งไว้เมื่อบันทึก</label>
                        @endif
                    </div>
                    @endif
                    <div class="md:col-span-2">
                        <label class="tr-label" for="redirect_uri">Callback URL (Redirect URI) <span class="req">*</span></label>
                        <input id="redirect_uri" type="url" name="redirect_uri" value="{{ old('redirect_uri', $settings->redirect_uri) }}" class="tr-input" placeholder="{{ route('line.callback') }}" required @disabled(! $canConnect)>
                        <p class="tr-help">แนะนำ: <code class="tr-code break-all">{{ route('line.callback') }}</code></p>
                        <div class="tr-alert is-danger mt-2"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>ต้องลงทะเบียน URL นี้ให้ตรงทุกตัวอักษรใน LINE Developers Console → Login Channel → Callback URL ไม่เช่นนั้นจะเจอ “400 Bad Request - Invalid redirect_uri”</div></div>
                    </div>
                    <div>
                        <label class="tr-label" for="liff_id">LIFF ID (ไม่บังคับ)</label>
                        <input id="liff_id" type="text" name="liff_id" value="{{ old('liff_id', $settings->liff_id) }}" class="tr-input" placeholder="1234567890-abcdefgh">
                    </div>
                    <div>
                        <label class="tr-label" for="custom_oa_name">ชื่อ LINE OA ที่แสดงในระบบ</label>
                        <input id="custom_oa_name" type="text" name="custom_oa_name" value="{{ old('custom_oa_name', $settings->custom_oa_name) }}" class="tr-input" placeholder="เช่น MyBrand Official">
                        <p class="tr-help">เว้นว่าง = ใช้ชื่อจาก LINE API อัตโนมัติ</p>
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="Login สำหรับแอปมือถือ" icon="fa-mobile-screen" hint="แยก Channel เพื่อให้แอปล็อกอินแบบ native ได้">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="mobile_login_channel_id">Mobile Channel ID</label>
                        <input id="mobile_login_channel_id" type="text" name="mobile_login_channel_id" value="{{ old('mobile_login_channel_id', $settings->mobile_login_channel_id) }}" class="tr-input" placeholder="1234567890" @disabled(! $canConnect)>
                    </div>
                    @if($canConnect)
                    <div>
                        <label class="tr-label" for="mobile_login_channel_secret"><i class="fas fa-key text-tr-gold-ink" aria-hidden="true"></i> Mobile Channel Secret</label>
                        <input id="mobile_login_channel_secret" type="password" name="mobile_login_channel_secret" class="tr-input" placeholder="{{ $settings->mobile_login_channel_secret ? 'ตั้งค่าไว้แล้ว เว้นว่างเพื่อคงค่าเดิม' : 'ยังไม่ได้ตั้งค่า' }}" autocomplete="new-password">
                        @if($settings->mobile_login_channel_secret)
                            <p class="tr-help"><i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> ตั้งค่าไว้แล้ว กรอกเฉพาะเมื่อต้องการเปลี่ยน</p>
                            <label class="flex items-center gap-2 mt-1 tr-hint"><input type="checkbox" name="clear_mobile_login_channel_secret" value="1" class="tr-check"> ลบค่าที่ตั้งไว้เมื่อบันทึก</label>
                        @endif
                    </div>
                    @endif
                </div>
                <ol class="list-decimal pl-5 mt-3 mb-0 space-y-1 text-tr-muted">
                    <li>เปิด LINE Developers Console แล้วสร้าง LINE Login Channel ใหม่ใต้ Provider เดิม</li>
                    <li>คัดลอก Channel ID และ Secret มาวางที่นี่ (ไม่ต้องตั้ง Callback URL เพราะใช้ LINE SDK)</li>
                </ol>
                @if($settings->mobile_login_channel_id)
                    <p class="tr-help mt-2 mb-0">API: <code class="tr-code break-all">{{ url('/api/v1/auth/line-native/config') }}</code></p>
                @endif
            </x-royal.section>

            <x-royal.section title="Messaging API Channel" icon="fa-comments" hint="ใช้ส่งข้อความหาผู้ใช้">
                <div class="space-y-4">
                    <div>
                        <label class="tr-label" for="messaging_channel_id">Channel ID (ไว้อ้างอิง)</label>
                        <input id="messaging_channel_id" type="text" name="messaging_channel_id" value="{{ old('messaging_channel_id', $settings->messaging_channel_id) }}" class="tr-input" placeholder="1234567890" @disabled(! $canConnect)>
                    </div>
                    @if($canConnect)
                    <div>
                        <label class="tr-label" for="channel_access_token"><i class="fas fa-key text-tr-gold-ink" aria-hidden="true"></i> Channel Access Token (Long-lived)</label>
                        <textarea id="channel_access_token" name="channel_access_token" rows="3" class="tr-textarea tr-code" placeholder="{{ $settings->channel_access_token ? 'ตั้งค่าไว้แล้ว เว้นว่างเพื่อคงค่าเดิม' : 'ยังไม่ได้ตั้งค่า' }}" autocomplete="off" spellcheck="false"></textarea>
                        @if($settings->channel_access_token)
                            <p class="tr-help"><i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> ตั้งค่าไว้แล้ว กรอกเฉพาะเมื่อต้องการเปลี่ยน</p>
                            <label class="flex items-center gap-2 mt-1 tr-hint"><input type="checkbox" name="clear_channel_access_token" value="1" class="tr-check"> ลบค่าที่ตั้งไว้เมื่อบันทึก</label>
                        @endif
                        <p class="tr-help">LINE Developers Console → Messaging API Channel → แท็บ Messaging API</p>
                    </div>
                    @endif
                    <div class="tr-alert is-info"><i class="fas fa-link" aria-hidden="true"></i><div>Webhook URL: <code class="tr-code break-all">{{ url('/api/webhook/line') }}</code><br>ลงทะเบียนใน Messaging API Channel → Webhook settings</div></div>
                </div>
            </x-royal.section>

            <x-royal.section title="ข้อความอัตโนมัติ" icon="fa-envelope-open-text">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="welcome_message">ข้อความต้อนรับ</label>
                        <textarea id="welcome_message" name="welcome_message" rows="5" class="tr-textarea" placeholder="ยินดีต้อนรับสู่ระบบ Affiliate">{{ old('welcome_message', $settings->welcome_message) }}</textarea>
                        <p class="tr-help">ส่งเมื่อผู้ใช้เพิ่ม LINE OA เป็นเพื่อน</p>
                    </div>
                    <div>
                        <label class="tr-label" for="registration_success_message">ข้อความเมื่อสมัครสำเร็จ</label>
                        <textarea id="registration_success_message" name="registration_success_message" rows="5" class="tr-textarea" placeholder="ยินดีด้วย คุณสมัครสมาชิกสำเร็จแล้ว">{{ old('registration_success_message', $settings->registration_success_message) }}</textarea>
                        <p class="tr-help">ตัวแปร: <code class="tr-code">{name}</code> <code class="tr-code">{email}</code> <code class="tr-code">{referral_code}</code></p>
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="ขั้นตอนติดตั้ง" icon="fa-book">
                <ol class="list-decimal pl-5 m-0 space-y-1 text-tr-muted">
                    <li>สร้าง LINE Provider</li>
                    <li>สร้าง LINE Login Channel</li>
                    <li>คัดลอก Channel ID และ Secret</li>
                    <li>ตั้ง Callback URL</li>
                    <li>เปิด Messaging API</li>
                    <li>ตั้งค่า Webhook</li>
                    <li>ทดสอบแล้วเปิดใช้งาน</li>
                </ol>
                <div class="flex flex-wrap gap-2 mt-3">
                    <a href="https://developers.line.biz/console/" target="_blank" rel="noopener" class="tr-btn tr-btn-sm"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> LINE Console</a>
                    <a href="https://developers.line.biz/en/docs/line-login/" target="_blank" rel="noopener" class="tr-btn tr-btn-sm"><i class="fas fa-book-open" aria-hidden="true"></i> เอกสาร</a>
                </div>
            </x-royal.section>
        </section>

        <x-royal.savebar />
    </form>

    {{-- ผลทดสอบการเชื่อมต่อ --}}
    <div class="tr-modal" x-show="conn.open" x-cloak x-transition.opacity @click.self="conn.open = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="conn-title">
            <div class="tr-modal-h"><i class="fas fa-plug" aria-hidden="true"></i><h2 id="conn-title">ผลการทดสอบการเชื่อมต่อ</h2></div>
            <div class="tr-modal-b space-y-3 max-h-[65vh] overflow-y-auto">
                <p x-show="conn.busy" class="m-0"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังทดสอบ...</p>
                <div class="tr-alert is-danger" x-show="conn.error" role="alert"><i class="fas fa-circle-xmark" aria-hidden="true"></i><div x-text="conn.error"></div></div>
                <template x-for="t in conn.tests" :key="t.key">
                    <div class="tr-alert" :class="{ 'is-success': t.status === 'success', 'is-warning': t.status === 'warning', 'is-danger': t.status === 'error' }">
                        <i class="fas" :class="{ 'fa-circle-check': t.status === 'success', 'fa-triangle-exclamation': t.status === 'warning', 'fa-circle-xmark': t.status === 'error' }" aria-hidden="true"></i>
                        <div><b x-text="t.key.replace(/_/g, ' ')"></b><p class="m-0" x-text="t.message"></p>
                            <p class="m-0 break-all" x-show="t.bot_info" x-text="t.bot_info ? 'บอท: ' + t.bot_info.displayName + ' (' + t.bot_info.userId + ')' : ''"></p></div>
                    </div>
                </template>
            </div>
            <div class="tr-modal-f"><button type="button" class="tr-btn" @click="conn.open = false">ปิด</button></div>
        </div>
    </div>

    {{-- ส่งข้อความทดสอบ (push จริง นับโควต้า) --}}
    <div class="tr-modal" x-show="msg.open" x-cloak x-transition.opacity @click.self="msg.open = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="msg-title">
            <div class="tr-modal-h"><i class="fas fa-paper-plane" aria-hidden="true"></i><h2 id="msg-title">ส่งข้อความทดสอบ</h2></div>
            <form method="POST" action="{{ route('admin.line-oa.test-message') }}" data-confirm="ส่งข้อความจริงไปยังผู้รับนี้? นับโควต้าข้อความ LINE ของเดือนนี้" data-confirm-ok="ส่ง">
                @csrf
                <div class="tr-modal-b space-y-3 max-h-[65vh] overflow-y-auto">
                    <div>
                        <label class="tr-label" for="msg-to">LINE User ID ผู้รับ <span class="req">*</span></label>
                        <input id="msg-to" type="text" name="line_user_id" x-model="msg.to" required class="tr-input tr-code" placeholder="U1234567890abcdef...">
                    </div>
                    <div>
                        <label class="tr-label" for="msg-search">หรือเลือกจากสมาชิกที่เชื่อม LINE</label>
                        <input id="msg-search" type="search" x-model="msg.search" class="tr-input" placeholder="ค้นหาชื่อ อีเมล ชื่อ LINE">
                        <p class="tr-help" x-show="msg.loading">กำลังโหลด...</p>
                        <p class="tr-help" x-show="!msg.loading && !filtered().length">ไม่พบสมาชิกที่เชื่อม LINE</p>
                        <div class="max-h-48 overflow-y-auto mt-2 space-y-1">
                            <template x-for="u in filtered()" :key="u.id">
                                <button type="button" class="tr-btn tr-btn-block justify-start text-left" :class="msg.to === u.line_user_id && 'tr-btn-primary'" @click="msg.to = u.line_user_id">
                                    <i class="fas fa-user" aria-hidden="true"></i>
                                    <span class="truncate" x-text="(u.name || '-') + ' · ' + (u.line_display_name || u.email || '')"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <div>
                        <label class="tr-label" for="msg-text">ข้อความ <span class="req">*</span></label>
                        <textarea id="msg-text" name="message" rows="3" required class="tr-textarea">ทดสอบการส่งข้อความจากระบบ</textarea>
                    </div>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" @click="msg.open = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งข้อความ</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function lineOaPage() {
    return {
        conn: { open: false, busy: false, error: '', tests: [] },
        msg: { open: false, loading: false, to: '', search: '', users: [] },
        async testConnection() {
            this.conn = { open: true, busy: true, error: '', tests: [] };
            try {
                const res = await fetch(@js(route('admin.line-oa.test-connection')), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                });
                const data = await res.json();
                this.conn.tests = Object.entries(data.tests || {}).map(([key, t]) => ({ key, ...t }));
                if (!this.conn.tests.length) this.conn.error = data.message || 'ทดสอบไม่สำเร็จ';
            } catch (e) {
                this.conn.error = 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ';
            }
            this.conn.busy = false;
        },
        async openMessage() {
            this.msg.open = true;
            this.msg.loading = true;
            try {
                const res = await fetch(@js(route('admin.line-oa.line-users')), { headers: { 'Accept': 'application/json' } });
                this.msg.users = (await res.json()).data || [];
            } catch (e) {
                this.msg.users = [];
            }
            this.msg.loading = false;
        },
        filtered() {
            const q = this.msg.search.toLowerCase();
            return this.msg.users.filter((u) => [u.name, u.email, u.line_display_name, u.line_user_id].some((v) => (v || '').toLowerCase().includes(q)));
        },
    };
}
</script>
@endpush
