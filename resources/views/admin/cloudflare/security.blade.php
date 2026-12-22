@extends('layouts.admin-royal')

@section('title', 'Cloudflare Security Settings')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="securityManager()">
    <x-royal.page-header title="ความปลอดภัย Cloudflare" icon="fa-shield-halved" sub="ระดับการป้องกันและกฎ Firewall" :back="route('admin.cloudflare.index')" />

    @if(!$isConfigured)
    <div class="tr-alert is-warning">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>ยังไม่ได้ตั้งค่า Cloudflare API — <a href="{{ route('admin.cloudflare.settings') }}" class="underline font-medium">ไปหน้าตั้งค่า</a></div>
    </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="Security Level" icon="fa-shield-halved" class="xl:col-span-2">
            <p class="text-sm text-tr-muted mb-4">กำหนดระดับความเข้มงวดในการตรวจสอบ</p>
                @php
                    $levels = [
                        'off' => ['name' => 'Off', 'desc' => 'ไม่มีการตรวจสอบ (ไม่แนะนำ)'],
                        'essentially_off' => ['name' => 'Essentially Off', 'desc' => 'ตรวจสอบเฉพาะภัยคุกคามร้ายแรง'],
                        'low' => ['name' => 'Low', 'desc' => 'ตรวจสอบภัยคุกคามทั่วไป'],
                        'medium' => ['name' => 'Medium', 'desc' => 'สมดุลระหว่างความปลอดภัยและ UX'],
                        'high' => ['name' => 'High', 'desc' => 'ตรวจสอบอย่างเข้มงวด'],
                        'under_attack' => ['name' => 'Under Attack', 'desc' => 'ป้องกัน DDoS (แสดง JS Challenge)'],
                    ];
                @endphp
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach($levels as $level => $info)
                {{-- ป้าย "ใช้งานอยู่" แสดงเฉพาะตอนอ่านค่าจริงจาก Cloudflare ได้ --}}
                <label class="flex items-center gap-3 p-4 rounded-lg border cursor-pointer" :class="selectedLevel === '{{ $level }}' ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-border'">
                    <input type="radio" name="security_level" value="{{ $level }}" x-model="selectedLevel" {{ $securityLevel === $level ? 'checked' : '' }} class="text-tr-gold-ink">
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-medium text-tr-ink">{{ $info['name'] }}</span>
                        <span class="block text-xs text-tr-muted">{{ $info['desc'] }}</span>
                    </span>
                    @if($isConfigured && $securityLevel === $level)
                    <span class="px-2 py-1 text-xs font-medium rounded-full text-tr-success bg-tr-success-soft">ใช้งานอยู่</span>
                    @endif
                </label>
                @endforeach
            </div>
            <button type="button" @click="setSecurityLevel()" :disabled="loading || selectedLevel === '{{ $securityLevel }}' || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-primary tr-btn-block mt-4">
                <i class="fas fa-floppy-disk" aria-hidden="true"></i><span x-text="loading ? 'กำลังบันทึก...' : 'บันทึก Security Level'"></span>
            </button>
        </x-royal.card>

        <div class="space-y-4">
            <x-royal.card title="Under Attack Mode" icon="fa-shield-virus">
                <div class="tr-alert {{ $securityLevel === 'under_attack' ? 'is-danger' : 'is-info' }} mb-4">
                    <i class="fas {{ $securityLevel === 'under_attack' ? 'fa-triangle-exclamation' : 'fa-circle-info' }}" aria-hidden="true"></i>
                    <div>
                        @if($securityLevel === 'under_attack')
                            <strong>Under Attack Mode เปิดอยู่</strong><br>ผู้เข้าชมทุกคนจะต้องผ่าน JavaScript Challenge ก่อนเข้าถึงเว็บไซต์
                        @elseif($isConfigured)
                            <strong>Under Attack Mode ปิดอยู่</strong><br>โหมดปกติ - ตรวจสอบตาม Security Level ที่กำหนด
                        @else
                            <strong>ยังตรวจสอบสถานะไม่ได้</strong><br>ต้องตั้งค่า Cloudflare API ก่อน
                        @endif
                    </div>
                </div>
                @if($securityLevel === 'under_attack')
                    <button type="button" @click="disableUnderAttack()" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-block">ปิด Under Attack Mode</button>
                @else
            <form @submit.prevent="enableUnderAttack()" data-confirm="คุณต้องการเปิด Under Attack Mode ใช่หรือไม่?\n\nผู้ใช้ทุกคนจะต้องรอ JavaScript Challenge ก่อนเข้าถึงเว็บไซต์" data-confirm-title="Under Attack Mode" data-confirm-ok="เปิดใช้งาน" data-confirm-tone="danger">
                <button type="submit" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-danger tr-btn-block">เปิด Under Attack Mode</button>
            </form>
                @endif
            </x-royal.card>

            @if($sslSettings)
            <x-royal.card title="SSL/TLS" icon="fa-lock">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm text-tr-muted">SSL Mode</span>
                    <span class="px-3 py-1 text-tr-info rounded-full text-sm font-medium uppercase bg-tr-info-soft">{{ $sslSettings['value'] ?? 'Unknown' }}</span>
                </div>
            </x-royal.card>
            @endif

            <x-royal.card title="Firewall Rules" icon="fa-fire">
                @if(count($firewallRules) > 0)
                    <p class="text-sm text-tr-muted mb-3">{{ count($firewallRules) }} rules</p>
                    <div class="space-y-2">
                        @foreach(array_slice($firewallRules, 0, 5) as $rule)
                        @php $action = $rule['action'] ?? 'unknown'; @endphp
                        <div class="flex items-center justify-between gap-3 p-3 rounded-lg bg-tr-sunken">
                            <span class="text-sm text-tr-ink min-w-0 break-words">{{ $rule['description'] ?? 'No description' }}</span>
                            <span class="px-2 py-1 text-xs font-medium rounded-full {{ $action === 'block' ? 'text-tr-danger bg-tr-danger-soft' : ($action === 'challenge' ? 'text-tr-warning bg-tr-warning-soft' : 'text-tr-success bg-tr-success-soft') }}">{{ $action }}</span>
                        </div>
                        @endforeach
                    </div>
                    @if(count($firewallRules) > 5)
                    <p class="mt-3 text-sm text-tr-muted text-center">และอีก {{ count($firewallRules) - 5 }} rules</p>
                    @endif
                @else
                    <x-royal.empty icon="fa-fire" title="ไม่มี Firewall Rules" />
                @endif
            </x-royal.card>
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
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, message: msg } }));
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
