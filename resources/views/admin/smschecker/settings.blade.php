@extends('layouts.admin-royal')

@section('title', 'ตั้งค่า SMS Payment Checker')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ตั้งค่า SMS Payment Checker" icon="fa-gear" sub="การเชื่อมต่อและคู่มือการใช้งานแอป SmsChecker" :back="route('admin.smschecker.index')" class="!mb-0" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="เริ่มต้นใช้งาน" icon="fa-bolt">
            <ol class="m-0 p-0 list-none space-y-4">
                <li>
                    <b class="block">1. ดาวน์โหลดแอป SmsChecker</b>
                    <p class="tr-hint mt-0">ติดตั้งบนมือถือ Android ที่รับ SMS จากธนาคาร</p>
                    <a href="{{ $appDownloadUrl }}" target="_blank" rel="noopener" class="tr-btn tr-btn-sm"><i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลด APK</a>
                </li>
                <li>
                    <b class="block">2. สร้างอุปกรณ์ใหม่</b>
                    <p class="tr-hint mt-0">สร้าง Device เพื่อรับ API Key และ QR Code</p>
                    <a href="{{ route('admin.smschecker.device-create') }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างอุปกรณ์ใหม่</a>
                </li>
                <li><b class="block">3. สแกน QR Code</b><p class="tr-hint m-0">เปิดแอปแล้วสแกน QR Code ที่แสดงหลังสร้าง Device เพื่อเชื่อมต่ออัตโนมัติ</p></li>
                <li><b class="block">4. ให้สิทธิ์อ่าน SMS</b><p class="tr-hint m-0">อนุญาตให้แอปอ่าน SMS เพื่อตรวจจับการแจ้งเตือนจากธนาคาร</p></li>
            </ol>
            <hr class="tr-divider">
            <label class="tr-label" for="server_url"><i class="fas fa-server text-tr-gold-ink" aria-hidden="true"></i> Server URL</label>
            <div class="flex gap-2" x-data>
                <input id="server_url" type="text" value="{{ config('app.url') }}" readonly class="tr-input tr-code">
                <button type="button" class="tr-btn" title="คัดลอก" aria-label="คัดลอก Server URL"
                        @click="navigator.clipboard.writeText(@js(config('app.url'))).then(() => $dispatch('notify', { type: 'success', message: 'คัดลอกแล้ว!' }))"><i class="fas fa-copy" aria-hidden="true"></i></button>
            </div>
            <p class="tr-label mt-3 mb-1">API Endpoint</p>
            <p class="tr-code m-0">{{ config('app.url') }}/api/v1/sms-payment/notify</p>
        </x-royal.card>

        <x-royal.card title="Firebase Cloud Messaging (FCM)" icon="fa-bell">
            @if($fcmServiceAccount)
                <x-royal.alert tone="success">เชื่อมต่อ Firebase แล้ว<br><span class="tr-code">{{ $fcmServiceAccount }}</span></x-royal.alert>
            @else
                <x-royal.alert tone="warning">ยังไม่ได้ตั้งค่า Firebase อัปโหลด Service Account JSON เพื่อเปิดใช้งาน Push Notification</x-royal.alert>
            @endif

            {{-- FCM Settings Form - ใช้ Alpine.js + AJAX เพื่อป้องกัน session หมดอายุ --}}
            <div x-data="fcmSettingsForm()" class="mt-4">
                <form @submit.prevent="submitForm" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="hidden" name="fcm_enabled" value="0">
                            <input type="checkbox" name="fcm_enabled" value="1" @checked($fcmEnabled) class="tr-switch">
                            <span>เปิดใช้งาน FCM Push Notification</span>
                        </label>
                        <p class="tr-help">ส่ง push notification ไปยังแอป Android เมื่อมีบิลใหม่</p>
                    </div>
                    <div>
                        <label class="tr-label" for="fcm_project_id">Firebase Project ID <span class="req">*</span></label>
                        <input id="fcm_project_id" type="text" name="fcm_project_id" required maxlength="100" value="{{ old('fcm_project_id', $fcmProjectId) }}" class="tr-input tr-code" placeholder="your-project-id">
                        <p class="tr-help">ดูได้จาก Firebase Console → Project Settings → General</p>
                    </div>
                    <div>
                        <label class="tr-label" for="fcm_credentials">Service Account JSON</label>
                        <input id="fcm_credentials" type="file" name="fcm_credentials" accept=".json" class="tr-input">
                        <p class="tr-help">{{ $fcmCredentialsPath ? 'ไฟล์ปัจจุบัน: '.basename($fcmCredentialsPath) : 'ดาวน์โหลดจาก Firebase Console → Project Settings → Service accounts → Generate new private key' }}</p>
                    </div>
                    <div x-show="message" x-cloak x-transition class="tr-alert" :class="messageType === 'success' ? 'is-success' : 'is-danger'"><span x-text="message"></span></div>
                    <button type="submit" :disabled="submitting" class="tr-btn tr-btn-primary">
                        <i class="fas" :class="submitting ? 'fa-spinner fa-spin' : 'fa-floppy-disk'" aria-hidden="true"></i>
                        <span x-text="submitting ? 'กำลังบันทึก...' : 'บันทึก'">บันทึก</span>
                    </button>
                </form>
            </div>

<script>
            /**
             * FCM Settings Form - ใช้ AJAX + refresh CSRF token ก่อน submit
             * ป้องกัน session หมดอายุเมื่อเปิดหน้าค้างไว้นาน
             */
            function fcmSettingsForm() {
                return {
                    submitting: false,
                    message: '',
                    messageType: 'success',

                    async submitForm(e) {
                        this.submitting = true;
                        this.message = '';

                        try {
                            // ขอ CSRF token ใหม่ก่อน submit (ป้องกัน session หมดอายุ)
                            const tokenResponse = await fetch('{{ route("admin.smschecker.settings") }}', {
                                method: 'GET',
                                credentials: 'same-origin',
                                headers: { 'X-Requested-With': 'XMLHttpRequest' }
                            });

                            if (!tokenResponse.ok) {
                                throw new Error('ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้ กรุณา refresh หน้าและลองใหม่');
                            }

                            // ดึง CSRF token ใหม่จาก response HTML
                            const html = await tokenResponse.text();
                            const tokenMatch = html.match(/name="_token"\s+value="([^"]+)"/);
                            const freshToken = tokenMatch ? tokenMatch[1] : null;

                            if (!freshToken) {
                                // Session หมดจริงๆ → redirect ไปหน้า login
                                throw new Error('Session หมดอายุ กรุณา login ใหม่');
                            }

                            // สร้าง FormData พร้อม CSRF token ใหม่
                            const form = e.target;
                            const formData = new FormData(form);
                            formData.set('_token', freshToken);

                            // ส่งข้อมูลไป server ผ่าน AJAX
                            const response = await fetch('{{ route("admin.smschecker.settings-fcm") }}', {
                                method: 'POST',
                                body: formData,
                                credentials: 'same-origin',
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json'
                                }
                            });

                            if (response.ok) {
                                const data = await response.json().catch(() => null);
                                this.message = data?.message || 'บันทึกการตั้งค่า FCM เรียบร้อยแล้ว';
                                this.messageType = (data?.success !== false) ? 'success' : 'error';
                                // Reload หน้าหลังจากแสดง message 1 วินาที เพื่ออัพเดท status
                                if (this.messageType === 'success') {
                                    setTimeout(() => window.location.reload(), 1000);
                                }
                            } else if (response.status === 419) {
                                // CSRF ยังไม่ถูกต้อง → reload หน้าใหม่
                                this.message = 'Session หมดอายุ กำลัง refresh หน้า...';
                                this.messageType = 'error';
                                setTimeout(() => window.location.reload(), 1500);
                            } else if (response.status === 422) {
                                const data = await response.json().catch(() => null);
                                this.message = data?.message || 'ไฟล์ JSON ไม่ถูกต้อง';
                                this.messageType = 'error';
                            } else if (response.redirected) {
                                // Server redirect (เช่น login page) → follow redirect
                                window.location.href = response.url;
                            } else {
                                throw new Error('เกิดข้อผิดพลาดในการบันทึก (HTTP ' + response.status + ')');
                            }

                        } catch (err) {
                            this.message = err.message || 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง';
                            this.messageType = 'error';
                        } finally {
                            this.submitting = false;
                        }
                    }
                };
            }
            </script>

            @if($fcmServiceAccount)
                <div class="mt-4 pt-4 border-t border-tr-border" x-data="{ testing: false, testMsg: '', testType: '' }">
                    <button type="button" @click="testFcm($el)" :disabled="testing" class="tr-btn">
                        <i class="fas" :class="testing ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i>
                        <span x-text="testing ? 'กำลังทดสอบ...' : 'ทดสอบส่ง FCM'">ทดสอบส่ง FCM</span>
                    </button>
                    <p class="tr-help">ส่ง silent push ไปยังอุปกรณ์ที่ใช้งานอยู่ทั้งหมด</p>
                    <div x-show="testMsg" x-cloak x-transition class="tr-alert" :class="testType === 'success' ? 'is-success' : 'is-danger'"><span x-text="testMsg"></span></div>
                </div>

<script>
            /**
             * ทดสอบส่ง FCM push notification ผ่าน AJAX
             * ป้องกัน session หมดอายุ โดยขอ CSRF token ใหม่ก่อนส่ง
             */
            async function testFcm(el) {
                const component = Alpine.$data(el.closest('[x-data]'));
                component.testing = true;
                component.testMsg = '';

                try {
                    // ขอ CSRF token ใหม่
                    const tokenRes = await fetch('{{ route("admin.smschecker.settings") }}', {
                        method: 'GET', credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const html = await tokenRes.text();
                    const match = html.match(/name="_token"\s+value="([^"]+)"/);
                    const token = match ? match[1] : null;

                    if (!token) {
                        throw new Error('Session หมดอายุ กรุณา login ใหม่');
                    }

                    const res = await fetch('{{ route("admin.smschecker.settings-fcm-test") }}', {
                        method: 'POST', credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        },
                        body: '_token=' + encodeURIComponent(token)
                    });

                    if (res.ok) {
                        const data = await res.json().catch(() => null);
                        component.testMsg = data?.message || 'ส่ง FCM test push สำเร็จ!';
                        component.testType = data?.success !== false ? 'success' : 'error';
                    } else if (res.status === 419) {
                        component.testMsg = 'Session หมดอายุ กำลัง refresh...';
                        component.testType = 'error';
                        setTimeout(() => window.location.reload(), 1500);
                    } else {
                        throw new Error('เกิดข้อผิดพลาด (HTTP ' + res.status + ')');
                    }
                } catch (err) {
                    component.testMsg = err.message || 'เกิดข้อผิดพลาด';
                    component.testType = 'error';
                } finally {
                    component.testing = false;
                }
            }
            </script>
            @endif

            <p class="mb-0 mt-4"><a href="https://console.firebase.google.com" target="_blank" rel="noopener" class="tr-link"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> เปิด Firebase Console</a></p>
        </x-royal.card>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="การตั้งค่าปัจจุบัน" icon="fa-sliders">
                <p class="tr-hint mt-0">การตั้งค่าเก็บใน <code>config/smschecker.php</code></p>
                <dl class="tr-dl">
                    <div><dt>ระบบ</dt><dd>@if($settings['enabled'])<x-royal.status tone="success" icon="fa-circle-check" label="เปิดใช้งาน" />@else<x-royal.status tone="danger" icon="fa-circle-xmark" label="ปิดใช้งาน" />@endif</dd></div>
                    <div><dt>อายุยอดเฉพาะ (Unique Amount)</dt><dd class="tr-num">{{ $settings['unique_amount_expiry'] }} นาที</dd></div>
                    <div><dt>Sync Interval</dt><dd class="tr-num">{{ $settings['sync_interval'] }} วินาที</dd></div>
                    <div><dt>โหมดอนุมัติเริ่มต้น</dt><dd>{{ ucfirst($settings['default_approval_mode']) }}</dd></div>
                    <div><dt>อนุมัติอัตโนมัติ</dt><dd>@if($settings['auto_confirm_matched'])<x-royal.status tone="success" icon="fa-circle-check" label="เปิด" />@else<x-royal.status tone="warning" icon="fa-triangle-exclamation" label="ต้องอนุมัติเอง" />@endif</dd></div>
                    <div><dt>Rate Limit</dt><dd class="tr-num">{{ $settings['rate_limit_per_minute'] }} ครั้ง/นาที</dd></div>
                </dl>
            </x-royal.card>

            <x-royal.card title="URL ดาวน์โหลดแอป SmsChecker" icon="fa-link">
                <div x-data="appDownloadForm()">
                    <form @submit.prevent="saveUrl" class="space-y-3">
                        @csrf
                        <div>
                            <label class="tr-label" for="dl-url">URL ดาวน์โหลดแอป</label>
                            <input id="dl-url" type="url" name="smschecker_app_download_url" maxlength="500" x-model="downloadUrl" class="tr-input tr-code" placeholder="{{ \App\Models\SiteSetting::SMSCHECKER_APP_DOWNLOAD_URL }}">
                            <p class="tr-help">URL ที่แอดมินและร้านค้า Enterprise ใช้ดาวน์โหลดแอป (เว้นว่างเพื่อใช้ค่าเริ่มต้น xman4289.com · ลิงก์ GitHub ใช้ไม่ได้แล้วเพราะ repo เป็น private)</p>
                        </div>
                        <div x-show="message" x-cloak x-transition class="tr-alert" :class="messageType === 'success' ? 'is-success' : 'is-danger'"><span x-text="message"></span></div>
                        <button type="submit" :disabled="saving" class="tr-btn tr-btn-primary">
                            <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'" aria-hidden="true"></i>
                            <span x-text="saving ? 'กำลังบันทึก...' : 'บันทึก URL'">บันทึก URL</span>
                        </button>
                    </form>

<script>
            function appDownloadForm() {
                return {
                    downloadUrl: @js($appDownloadUrl),
                    saving: false,
                    message: '',
                    messageType: 'success',

                    async saveUrl() {
                        this.saving = true;
                        this.message = '';

                        try {
                            // ขอ CSRF token ใหม่
                            const tokenRes = await fetch('{{ route("admin.smschecker.settings") }}', {
                                method: 'GET', credentials: 'same-origin',
                                headers: { 'X-Requested-With': 'XMLHttpRequest' }
                            });
                            const html = await tokenRes.text();
                            const match = html.match(/name="_token"\s+value="([^"]+)"/);
                            const token = match ? match[1] : null;

                            if (!token) throw new Error('Session หมดอายุ กรุณา login ใหม่');

                            const res = await fetch('{{ route("admin.smschecker.settings-download-url") }}', {
                                method: 'POST', credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json'
                                },
                                body: '_token=' + encodeURIComponent(token) + '&smschecker_app_download_url=' + encodeURIComponent(this.downloadUrl)
                            });

                            if (res.ok) {
                                const data = await res.json().catch(() => null);
                                this.message = data?.message || 'บันทึก URL เรียบร้อยแล้ว';
                                this.messageType = data?.success !== false ? 'success' : 'error';
                            } else if (res.status === 419) {
                                this.message = 'Session หมดอายุ กำลัง refresh...';
                                this.messageType = 'error';
                                setTimeout(() => window.location.reload(), 1500);
                            } else if (res.status === 422) {
                                // แสดงข้อความตรวจข้อมูลจากเซิร์ฟเวอร์ (เช่น URL ไม่ถูกต้อง)
                                const data = await res.json().catch(() => null);
                                this.message = data?.message || 'URL ไม่ถูกต้อง';
                                this.messageType = 'error';
                            } else {
                                throw new Error('เกิดข้อผิดพลาด (HTTP ' + res.status + ')');
                            }
                        } catch (err) {
                            this.message = err.message || 'เกิดข้อผิดพลาด';
                            this.messageType = 'error';
                        } finally {
                            this.saving = false;
                        }
                    }
                };
            }
            </script>
                </div>
            </x-royal.card>
        </div>
    </div>

    <x-royal.card title="ธนาคารที่รองรับ" icon="fa-building-columns" hint="แอปจะตรวจจับ SMS แจ้งเงินเข้าจากธนาคารเหล่านี้อัตโนมัติ">
        <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-6 gap-3">
            @foreach($supportedBanks as $code => $name)
                <div class="flex items-center gap-2 p-3 rounded-xl border border-tr-border">
                    <i class="fas fa-building-columns text-tr-gold-ink" aria-hidden="true"></i>
                    <span class="min-w-0"><b class="block tr-num">{{ $code }}</b><span class="tr-hint block">{{ $name }}</span></span>
                </div>
            @endforeach
        </div>
    </x-royal.card>
</div>
@endsection
