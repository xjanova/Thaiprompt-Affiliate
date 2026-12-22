@extends('layouts.admin-v3')

@section('title', 'Cloudflare Security Settings')

@section('content')
<div class="container-fluid" x-data="securityManager()">
    <!-- Header -->
    <div class="relative mb-8 overflow-hidden rounded-xl p-8 bg-tr-navy">
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGRlZnM+PHBhdHRlcm4gaWQ9ImdyaWQiIHdpZHRoPSI2MCIgaGVpZ2h0PSI2MCIgcGF0dGVyblVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+PHBhdGggZD0iTSAxMCAwIEwgMCAwIDAgMTAiIGZpbGw9Im5vbmUiIHN0cm9rZT0id2hpdGUiIHN0cm9rZS1vcGFjaXR5PSIwLjEiIHN0cm9rZS13aWR0aD0iMSIvPjwvcGF0dGVybj48L2RlZnM+PHJlY3Qgd2lkdGg9IjEwMCUiIGhlaWdodD0iMTAwJSIgZmlsbD0idXJsKCNncmlkKSIvPjwvc3ZnPg==')] opacity-30"></div>
        <div class="relative flex items-center justify-between">
            <div>
                <div class="flex items-center gap-3 mb-2">
                    <a href="{{ route('admin.cloudflare.index') }}" class="w-10 h-10 rounded-lg flex items-center justify-center hover:bg-white/20 transition-colors bg-white/15">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                        </svg>
                    </a>
                    <div class="w-14 h-14 rounded-xl flex items-center justify-center bg-white/15">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-1">Security Settings</h1>
                        <p class="text-white/85">ตั้งค่าความปลอดภัยของ Cloudflare</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if(!$isConfigured)
    <div class="mb-6 border-l-4 border-tr-warning p-4 rounded-xl bg-tr-warning-soft">
        <div class="flex items-start">
            <svg class="h-6 w-6 text-tr-warning mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <p class="text-tr-warning">ยังไม่ได้ตั้งค่า Cloudflare API</p>
        </div>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Security Level -->
        <div class="rounded-xl border border-tr-border p-6 bg-tr-surface">
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center mr-4 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <svg class="w-6 h-6 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-lg font-semibold text-tr-ink">Security Level</h3>
                    <p class="text-sm text-tr-muted">กำหนดระดับความเข้มงวดในการตรวจสอบ</p>
                </div>
            </div>

            <div class="space-y-3">
                @php
                    $levels = [
                        'off' => ['name' => 'Off', 'desc' => 'ไม่มีการตรวจสอบ (ไม่แนะนำ)', 'color' => 'gray'],
                        'essentially_off' => ['name' => 'Essentially Off', 'desc' => 'ตรวจสอบเฉพาะภัยคุกคามร้ายแรง', 'color' => 'gray'],
                        'low' => ['name' => 'Low', 'desc' => 'ตรวจสอบภัยคุกคามทั่วไป', 'color' => 'yellow'],
                        'medium' => ['name' => 'Medium', 'desc' => 'สมดุลระหว่างความปลอดภัยและ UX', 'color' => 'blue'],
                        'high' => ['name' => 'High', 'desc' => 'ตรวจสอบอย่างเข้มงวด', 'color' => 'green'],
                        'under_attack' => ['name' => 'Under Attack', 'desc' => 'ป้องกัน DDoS (แสดง JS Challenge)', 'color' => 'red'],
                    ];
                @endphp

                @foreach($levels as $level => $info)
                <label class="flex items-center p-4 rounded-lg border-2 cursor-pointer transition-all {{ $securityLevel === $level
                        ? 'border-' . $info['color'] . '-500 bg-' . $info['color'] . '-50 dark:bg-' . $info['color'] . '-900/20'
                        : 'border-tr-border hover:border-tr-border' }}">
                    <input type="radio"
                           name="security_level"
                           value="{{ $level }}"
                           x-model="selectedLevel"
                           {{ $securityLevel === $level ? 'checked' : '' }}
                           class="w-4 h-4 text-{{ $info['color'] }}-600 border-tr-field bg-tr-sunken focus:ring-{{ $info['color'] }}-500 ">
                    <div class="ml-3">
                        <span class="block text-sm font-medium text-tr-ink">{{ $info['name'] }}</span>
                        <span class="block text-xs text-tr-muted">{{ $info['desc'] }}</span>
                    </div>
                    @if($securityLevel === $level)
                    <span class="ml-auto px-2 py-1 text-xs font-medium text-{{ $info['color'] }}-600  bg-{{ $info['color'] }}-100  dark:bg-{{ $info['color'] }}-900/50 rounded-full">
                        ใช้งานอยู่
                    </span>
                    @endif
                </label>
                @endforeach
            </div>

            <button @click="setSecurityLevel()"
                    :disabled="loading || selectedLevel === '{{ $securityLevel }}' || !{{ $isConfigured ? 'true' : 'false' }}"
                    class="w-full mt-6 px-4 py-3 text-white rounded-lg font-medium transition-all disabled:opacity-50 disabled:cursor-not-allowed bg-tr-success-fill">
                <span x-show="!loading">บันทึก Security Level</span>
                <span x-show="loading" class="flex items-center justify-center">
                    <svg class="animate-spin h-5 w-5 mr-2" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                    </svg>
                    กำลังบันทึก...
                </span>
            </button>
        </div>

        <!-- Under Attack Mode -->
        <div class="rounded-xl border border-tr-border p-6 bg-tr-surface">
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center mr-4 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <svg class="w-6 h-6 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-lg font-semibold text-tr-ink">Under Attack Mode</h3>
                    <p class="text-sm text-tr-muted">ป้องกัน DDoS อย่างเข้มงวด</p>
                </div>
            </div>

            <div class=" bg-{{ $securityLevel === 'under_attack' ? 'red' : 'gray' }}-50  dark:bg-{{ $securityLevel === 'under_attack' ? 'red' : 'gray' }}-900/20 rounded-xl p-6 mb-6 text-center">
                <div class="w-20 h-20 mx-auto mb-4 rounded-full bg-{{ $securityLevel === 'under_attack' ? 'red' : 'gray' }}-100  dark:bg-{{ $securityLevel === 'under_attack' ? 'red' : 'gray' }}-800 flex items-center justify-center">
                    @if($securityLevel === 'under_attack')
                    <svg class="w-10 h-10 text-tr-danger" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    @else
                    <svg class="w-10 h-10 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    @endif
                </div>
                <h4 class="text-lg font-semibold text-tr-ink mb-2">
                    {{ $securityLevel === 'under_attack' ? 'Under Attack Mode เปิดอยู่' : 'Under Attack Mode ปิดอยู่' }}
                </h4>
                <p class="text-sm text-tr-muted">
                    @if($securityLevel === 'under_attack')
                        ผู้เข้าชมทุกคนจะต้องผ่าน JavaScript Challenge ก่อนเข้าถึงเว็บไซต์
                    @else
                        โหมดปกติ - ตรวจสอบตาม Security Level ที่กำหนด
                    @endif
                </p>
            </div>

            @if($securityLevel === 'under_attack')
                <button @click="disableUnderAttack()"
                        :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}"
                        class="w-full px-4 py-3 hover:bg-tr-sunken rounded-lg font-medium transition-all disabled:opacity-50 disabled:cursor-not-allowed bg-tr-surface border border-tr-border text-tr-ink">
                    ปิด Under Attack Mode
                </button>
            @else
                <button @click="enableUnderAttack()"
                        :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}"
                        class="w-full px-4 py-3 text-white rounded-lg font-medium transition-all disabled:opacity-50 disabled:cursor-not-allowed bg-tr-danger-fill">
                    เปิด Under Attack Mode
                </button>
            @endif
        </div>

        <!-- SSL Settings -->
        @if($sslSettings)
        <div class="rounded-xl border border-tr-border p-6 bg-tr-surface">
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center mr-4 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <svg class="w-6 h-6 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-lg font-semibold text-tr-ink">SSL/TLS</h3>
                    <p class="text-sm text-tr-muted">การตั้งค่า HTTPS</p>
                </div>
            </div>

            <div class="rounded-xl p-4 bg-tr-info-soft">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-tr-muted">SSL Mode</span>
                    <span class="px-3 py-1 text-tr-info rounded-full text-sm font-medium uppercase bg-tr-info-soft">
                        {{ $sslSettings['value'] ?? 'Unknown' }}
                    </span>
                </div>
            </div>
        </div>
        @endif

        <!-- Firewall Rules -->
        <div class="rounded-xl border border-tr-border p-6 bg-tr-surface">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center mr-4 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                        <svg class="w-6 h-6 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-lg font-semibold text-tr-ink">Firewall Rules</h3>
                        <p class="text-sm text-tr-muted">{{ count($firewallRules) }} rules</p>
                    </div>
                </div>
            </div>

            @if(count($firewallRules) > 0)
                <div class="space-y-2">
                    @foreach(array_slice($firewallRules, 0, 5) as $rule)
                    <div class="flex items-center justify-between p-3 rounded-lg bg-tr-sunken">
                        <span class="text-sm text-tr-ink">{{ $rule['description'] ?? 'No description' }}</span>
                        <span class="px-2 py-1 text-xs font-medium rounded-full {{ $rule['action'] === 'block' ? 'text-tr-danger bg-tr-danger-soft' :
                               ($rule['action'] === 'challenge' ? 'text-tr-warning bg-tr-warning-soft' :
                               'text-tr-success bg-tr-success-soft') }}">
                            {{ $rule['action'] ?? 'unknown' }}
                        </span>
                    </div>
                    @endforeach
                </div>
                @if(count($firewallRules) > 5)
                <p class="mt-3 text-sm text-tr-muted text-center">
                    และอีก {{ count($firewallRules) - 5 }} rules
                </p>
                @endif
            @else
                <div class="text-center py-8">
                    <svg class="w-12 h-12 mx-auto text-tr-muted mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                    </svg>
                    <p class="text-tr-muted">ไม่มี Firewall Rules</p>
                </div>
            @endif
        </div>
    </div>

    <!-- Result Message -->
    <div x-show="message"
         x-transition
         :class="messageType === 'success' ? 'border-tr-success bg-tr-success-soft' : 'border-tr-danger bg-tr-danger-soft'"
         class="fixed bottom-4 right-4 max-w-sm border-l-4 p-4 rounded-xl z-50">
        <div class="flex items-center">
            <template x-if="messageType === 'success'">
                <svg class="w-5 h-5 text-tr-success mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
            </template>
            <template x-if="messageType === 'error'">
                <svg class="w-5 h-5 text-tr-danger mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                </svg>
            </template>
            <span :class="messageType === 'success' ? 'text-tr-success' : 'text-tr-danger'" x-text="message"></span>
        </div>
    </div>
</div>

@push('scripts')
<script>
function securityManager() {
    return {
        loading: false,
        selectedLevel: '{{ $securityLevel }}',
        message: '',
        messageType: 'success',

        showMessage(msg, type = 'success') {
            this.message = msg;
            this.messageType = type;
            setTimeout(() => {
                this.message = '';
            }, 5000);
        },

        async setSecurityLevel() {
            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.set-security-level") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ level: this.selectedLevel })
                });
                const data = await response.json();

                if (data.success) {
                    this.showMessage(data.message || 'บันทึกสำเร็จ', 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    this.showMessage(data.message || 'เกิดข้อผิดพลาด', 'error');
                }
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        },

        async enableUnderAttack() {
            if (!confirm('คุณต้องการเปิด Under Attack Mode ใช่หรือไม่?\n\nผู้ใช้ทุกคนจะต้องรอ JavaScript Challenge ก่อนเข้าถึงเว็บไซต์')) return;

            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.enable-under-attack") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const data = await response.json();

                if (data.success) {
                    this.showMessage(data.message || 'เปิด Under Attack Mode สำเร็จ', 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    this.showMessage(data.message || 'เกิดข้อผิดพลาด', 'error');
                }
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        },

        async disableUnderAttack() {
            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.disable-under-attack") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const data = await response.json();

                if (data.success) {
                    this.showMessage(data.message || 'ปิด Under Attack Mode สำเร็จ', 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    this.showMessage(data.message || 'เกิดข้อผิดพลาด', 'error');
                }
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        }
    }
}
</script>
@endpush
@endsection
