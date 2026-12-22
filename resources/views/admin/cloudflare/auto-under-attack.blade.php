@extends('layouts.admin-royal')

@section('title', 'Auto Under Attack Mode')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="autoUnderAttack()">
    <x-royal.page-header title="Auto Under Attack Mode" icon="fa-shield-virus" sub="เปิด Under Attack Mode อัตโนมัติเมื่อตรวจพบการโจมตี" :back="route('admin.cloudflare.index')" />

@php
    // ตอน Auto Mode ปิดอยู่ service ไม่ส่ง threat_score / threshold และ metrics เป็นอาร์เรย์ว่าง → เติมค่าเริ่มต้น
    $metricsData = array_merge(['failed_logins' => 0, 'rate_limit_exceeded' => 0, 'turnstile_failures' => 0, 'unique_attack_ips' => 0], $checkResult['metrics'] ?? []);
    $checkData = array_merge(['threat_score' => 0, 'threshold' => $settings['threshold']], $checkResult);
@endphp
    @if(!$isConfigured)
    <div class="tr-alert is-warning">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>ยังไม่ได้ตั้งค่า Cloudflare API — <a href="{{ route('admin.cloudflare.settings') }}" class="underline font-medium">ไปหน้าตั้งค่า</a></div>
    </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <!-- Left Column: Status & Controls -->
        <div class="xl:col-span-2 space-y-4">
            <!-- Current Status Card -->
            <div class="tr-card p-5 md:p-6">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-base font-semibold text-tr-ink">สถานะปัจจุบัน</h2>
                    <button type="button" @click="refreshStatus" :disabled="refreshing" class="tr-btn tr-btn-sm">
                        <svg :class="{'animate-spin': refreshing}" class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        รีเฟรช
                    </button>
                </div>

                <!-- Status Indicator -->
                <div class="flex items-center p-4 rounded-xl" :class="status.is_under_attack ? 'bg-tr-danger-soft' : (status.current_security_level ? 'bg-tr-success-soft' : 'bg-tr-sunken')">
                    <div class="w-14 h-14 flex-shrink-0 rounded-full flex items-center justify-center mr-4" :class="status.is_under_attack ? 'bg-tr-danger-fill' : (status.current_security_level ? 'bg-tr-success-fill' : 'bg-tr-navy')">
                        <template x-if="status.is_under_attack">
                            <svg class="w-8 h-8 text-white animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                        </template>
                        <template x-if="!status.is_under_attack">
                            <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                        </template>
                    </div>
                    <div>
                        <h4 class="text-xl font-bold" :class="status.is_under_attack ? 'text-tr-danger' : (status.current_security_level ? 'text-tr-success' : 'text-tr-ink')" x-text="status.is_under_attack ? 'Under Attack Mode เปิดอยู่!' : (status.current_security_level ? 'ปกติ (ไม่ได้เปิด Under Attack Mode)' : 'ยังตรวจสอบสถานะไม่ได้')"></h4>
                        <p class="text-sm" :class="status.is_under_attack ? 'text-tr-danger' : (status.current_security_level ? 'text-tr-success' : 'text-tr-muted')">
                            <span>Security Level: <strong x-text="status.current_security_level || 'ไม่ทราบ'"></strong></span>
                        </p>
                        <template x-if="status.auto_enabled && status.auto_reason">
                            <p class="text-sm text-tr-danger mt-1">
                                เหตุผล: <span x-text="status.auto_reason"></span>
                            </p>
                        </template>
                    </div>
                </div>

                <!-- Manual Toggle -->
                <div class="mt-6 flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-tr-sunken">
                    <div>
                        <h4 class="font-medium text-tr-ink">เปิด/ปิด Under Attack Mode ด้วยตนเอง</h4>
                        <p class="text-sm text-tr-muted">ควบคุมการเปิด Under Attack Mode ทันที</p>
                    </div>
                    <div class="flex gap-2">
                        <form @submit.prevent="toggleUnderAttack(true)" data-confirm="เปิด Under Attack Mode? ผู้เข้าชมทุกคนจะต้องผ่าน JavaScript Challenge ก่อนเข้าถึงเว็บไซต์" data-confirm-title="Under Attack Mode" data-confirm-ok="เปิดใช้งาน" data-confirm-tone="danger">
                            <button type="submit" :disabled="toggling || status.is_under_attack || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-danger">
                                <i x-show="toggling" class="fas fa-spinner fa-spin" aria-hidden="true"></i>เปิด
                            </button>
                        </form>
                        <button type="button" @click="toggleUnderAttack(false)" :disabled="toggling || !status.is_under_attack" class="tr-btn tr-btn-success">
                            <i x-show="toggling" class="fas fa-spinner fa-spin" aria-hidden="true"></i>ปิด
                        </button>
                    </div>
                </div>
            </div>

            <!-- Live Metrics Card -->
            <div class="tr-card p-5 md:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
                    <h2 class="text-base font-semibold text-tr-ink">สถิติการโจมตี (ใน <span x-text="checkResult.time_window || 5"></span> นาทีที่ผ่านมา)</h2>
                    <button type="button" @click="testDetection" :disabled="testing" class="tr-btn tr-btn-sm">
                        <svg :class="{'animate-spin': testing}" class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                        </svg>
                        ทดสอบการตรวจจับ
                    </button>
                </div>

                <!-- Threat Score -->
                <div class="mb-6">
                    <div class="flex justify-between items-center mb-2">
                        <span class="text-sm font-medium text-tr-ink">Threat Score</span>
                        <span class="text-sm font-bold" :class="checkResult.threat_score >= checkResult.threshold ? 'text-tr-danger' : 'text-tr-success'" x-text="checkResult.threat_score + ' / ' + checkResult.threshold"></span>
                    </div>
                    <div class="w-full rounded-full h-4 bg-tr-sunken">
                        <div class="h-4 rounded-full transition-all duration-500"
                             :class="checkResult.threat_score >= checkResult.threshold ? 'bg-tr-danger-fill' : 'bg-tr-success-fill'"
                             :style="'width: ' + Math.min((checkResult.threat_score / checkResult.threshold) * 100, 100) + '%'"></div>
                    </div>
                    <p class="mt-2 text-sm" :class="checkResult.should_activate ? 'text-tr-danger font-medium' : 'text-tr-muted'" x-text="checkResult.reason"></p>
                </div>

                <!-- Metrics Grid -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <div class="p-4 rounded-xl text-center bg-tr-sunken">
                        <div class="text-2xl font-bold text-tr-ink" x-text="metrics.failed_logins"></div>
                        <div class="text-xs text-tr-muted">Failed Logins</div>
                    </div>
                    <div class="p-4 rounded-xl text-center bg-tr-sunken">
                        <div class="text-2xl font-bold text-tr-ink" x-text="metrics.rate_limit_exceeded"></div>
                        <div class="text-xs text-tr-muted">Rate Limit Exceeded</div>
                    </div>
                    <div class="p-4 rounded-xl text-center bg-tr-sunken">
                        <div class="text-2xl font-bold text-tr-ink" x-text="metrics.turnstile_failures"></div>
                        <div class="text-xs text-tr-muted">Turnstile Failures</div>
                    </div>
                    <div class="p-4 rounded-xl text-center bg-tr-sunken">
                        <div class="text-2xl font-bold text-tr-ink" x-text="metrics.unique_attack_ips"></div>
                        <div class="text-xs text-tr-muted">Unique Attack IPs</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: Settings -->
        <div class="space-y-4">
            <!-- Settings Card -->
            <div class="tr-card p-5 md:p-6">
                <h2 class="text-base font-semibold text-tr-ink mb-6">การตั้งค่า</h2>

                <form @submit.prevent="saveSettings" class="space-y-5">
                    <!-- Enable Toggle -->
                    <div class="flex items-center justify-between p-4 rounded-xl bg-tr-sunken">
                        <div>
                            <h4 class="font-medium text-tr-ink">เปิดใช้งาน Auto Mode</h4>
                            <p class="text-xs text-tr-muted">เปิด Under Attack อัตโนมัติเมื่อถูกโจมตี</p>
                        </div>
                        <input type="checkbox" class="tr-switch" x-model="settings.enabled" aria-label="เปิดใช้งาน Auto Mode">
                    </div>

                    <!-- Threshold -->
                    <div>
                        <label class="tr-label">Threat Score Threshold</label>
                        <input type="number" x-model="settings.threshold" min="10" max="1000" class="tr-input">
                        <p class="text-xs text-tr-muted mt-1">เปิด Under Attack เมื่อ score ถึงค่านี้</p>
                    </div>

                    <!-- Time Window -->
                    <div>
                        <label class="tr-label">Time Window (นาที)</label>
                        <input type="number" x-model="settings.time_window" min="1" max="60" class="tr-input">
                        <p class="text-xs text-tr-muted mt-1">ตรวจสอบข้อมูลใน X นาทีที่ผ่านมา</p>
                    </div>

                    <!-- Auto Disable After -->
                    <div>
                        <label class="tr-label">ปิดอัตโนมัติหลัง (นาที)</label>
                        <input type="number" x-model="settings.auto_disable_after" min="5" max="180" class="tr-input">
                        <p class="text-xs text-tr-muted mt-1">ปิด Under Attack หลังจากเปิดไป X นาที</p>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" :disabled="saving" class="tr-btn tr-btn-primary tr-btn-block">
                        <svg x-show="saving" class="animate-spin -ml-1 mr-2 h-5 w-5" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <span x-text="saving ? 'กำลังบันทึก...' : 'บันทึกการตั้งค่า'"></span>
                    </button>
                </form>

                <!-- Message -->
                <div x-show="message" x-cloak class="mt-4">
                    <div :class="messageSuccess ? 'text-tr-success border-tr-success bg-tr-success-soft' : 'text-tr-danger border-tr-danger bg-tr-danger-soft'"
                         class="p-3 rounded-lg border text-sm" x-text="message"></div>
                </div>
            </div>

            <!-- Info Card -->
            <div class="tr-card p-5 md:p-6">
                <h2 class="text-base font-semibold text-tr-ink mb-4">วิธีการทำงาน</h2>
                <div class="space-y-3 text-sm text-tr-ink">
                    <div class="flex items-start">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold mr-2 flex-shrink-0 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">1</span>
                        <p>ระบบตรวจสอบ Security Logs (Failed Login, Rate Limit, Turnstile) ทุกนาที</p>
                    </div>
                    <div class="flex items-start">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold mr-2 flex-shrink-0 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">2</span>
                        <p>คำนวณ Threat Score จากจำนวนการโจมตีใน Time Window</p>
                    </div>
                    <div class="flex items-start">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold mr-2 flex-shrink-0 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">3</span>
                        <p>ถ้า Score เกิน Threshold → เปิด Under Attack Mode อัตโนมัติ</p>
                    </div>
                    <div class="flex items-start">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold mr-2 flex-shrink-0 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">4</span>
                        <p>ปิด Under Attack Mode อัตโนมัติเมื่อหมดเวลาที่กำหนด</p>
                    </div>
                </div>

                <div class="mt-4 p-3 rounded-lg border border-tr-warning bg-tr-warning-soft">
                    <p class="text-xs text-tr-warning">
                        <strong>หมายเหตุ:</strong> ต้องตั้งค่า Scheduler (cron job) เพื่อให้ระบบตรวจสอบอัตโนมัติ<br>
                        <code class="px-1 rounded bg-tr-warning-soft">* * * * * php artisan cloudflare:check-attack</code>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
@push('scripts')
<script>
function autoUnderAttack() {
    return {
        settings: @json($settings),
        status: @json($status),
        checkResult: @js($checkData),
        metrics: @json($metricsData),
        saving: false,
        refreshing: false,
        testing: false,
        toggling: false,
        message: '',
        messageSuccess: false,

        async saveSettings() {
            this.saving = true;
            this.message = '';

            try {
                const response = await fetch('{{ route("admin.cloudflare.auto-under-attack.settings") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(this.settings),
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    this.message = data.message;
                    this.messageSuccess = true;
                } else {
                    this.message = data.message || 'เกิดข้อผิดพลาด';
                    this.messageSuccess = false;
                }
            } catch (error) {
                this.message = 'เกิดข้อผิดพลาด: ' + error.message;
                this.messageSuccess = false;
            } finally {
                this.saving = false;
            }
        },

        async refreshStatus() {
            this.refreshing = true;

            try {
                const response = await fetch('{{ route("admin.cloudflare.auto-under-attack.status") }}');
                const data = await response.json();

                if (data.success) {
                    this.status = data.status;
                    this.checkResult = Object.assign({ threat_score: 0, threshold: this.settings.threshold }, data.check_result);
                    this.metrics = Object.assign({ failed_logins: 0, rate_limit_exceeded: 0, turnstile_failures: 0, unique_attack_ips: 0 }, data.check_result.metrics);
                }
            } catch (error) {
                console.error('Error refreshing status:', error);
            } finally {
                this.refreshing = false;
            }
        },

        async testDetection() {
            this.testing = true;

            try {
                const response = await fetch('{{ route("admin.cloudflare.auto-under-attack.test") }}');
                const data = await response.json();

                if (data.success) {
                    this.checkResult.threat_score = data.threat_score;
                    this.checkResult.threshold = data.threshold || this.settings.threshold;
                    this.checkResult.should_activate = data.would_activate;
                    this.checkResult.reason = data.reason;
                    this.metrics = Object.assign({ failed_logins: 0, rate_limit_exceeded: 0, turnstile_failures: 0, unique_attack_ips: 0 }, data.metrics);

                    if (data.would_activate) {
                        this.message = 'ตรวจพบการโจมตี! ถ้าเปิด Auto Mode จะเปิด Under Attack Mode';
                        this.messageSuccess = false;
                    } else {
                        this.message = 'ยังไม่ถึง threshold การโจมตี';
                        this.messageSuccess = true;
                    }
                }
            } catch (error) {
                console.error('Error testing detection:', error);
            } finally {
                this.testing = false;
            }
        },

        async toggleUnderAttack(enable) {
            this.toggling = true;
            this.message = '';

            try {
                const response = await fetch('{{ route("admin.cloudflare.auto-under-attack.toggle") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ enable: enable }),
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    this.message = data.message;
                    this.messageSuccess = true;
                    // Refresh status
                    await this.refreshStatus();
                } else {
                    this.message = data.message || 'เกิดข้อผิดพลาด';
                    this.messageSuccess = false;
                }
            } catch (error) {
                this.message = 'เกิดข้อผิดพลาด: ' + error.message;
                this.messageSuccess = false;
            } finally {
                this.toggling = false;
            }
        },

        init() {
            // Refresh status every 30 seconds
            setInterval(() => {
                this.refreshStatus();
            }, 30000);
        }
    };
}
</script>
@endpush
@endsection
