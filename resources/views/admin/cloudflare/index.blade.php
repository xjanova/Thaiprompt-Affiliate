@extends('layouts.admin-royal')

@section('title', 'Cloudflare Management')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="cloudflareManager()">
    <x-royal.page-header title="จัดการ Cloudflare" icon="fa-cloud" sub="CDN, Cache, DNS และความปลอดภัย">
        @if($isConfigured)
            <span class="tr-btn tr-btn-sm text-tr-success" style="pointer-events:none"><i class="fas fa-circle-check" aria-hidden="true"></i>เชื่อมต่อแล้ว</span>
        @else
            <span class="tr-btn tr-btn-sm text-tr-danger" style="pointer-events:none"><i class="fas fa-circle-xmark" aria-hidden="true"></i>ยังไม่ได้ตั้งค่า</span>
        @endif
    </x-royal.page-header>

    @if(!$isConfigured)
    <div class="tr-alert is-warning">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>ยังไม่ได้ตั้งค่า Cloudflare API — <a href="{{ route('admin.cloudflare.settings') }}" class="underline font-medium">ไปหน้าตั้งค่า</a></div>
    </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <div class="tr-card p-5 flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-tr-ink flex items-center gap-2"><i class="fas fa-trash text-tr-gold-ink" aria-hidden="true"></i>ล้าง Cache</h2>
                
            </div>
            <p class="text-sm text-tr-muted flex-1">ล้าง cache ทั้งหมดของ Cloudflare</p>
            <form @submit.prevent="purgeAllCache()" data-confirm="คุณต้องการล้าง cache ทั้งหมดใช่หรือไม่?" data-confirm-title="ล้าง Cache" data-confirm-ok="ล้างทั้งหมด" data-confirm-tone="danger">
                <button type="submit" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i><span x-text="loading ? 'กำลังดำเนินการ...' : 'ล้าง Cache ทั้งหมด'"></span></button>
            </form>
        </div>
        <div class="tr-card p-5 flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-tr-ink flex items-center gap-2"><i class="fas fa-code text-tr-gold-ink" aria-hidden="true"></i>Development Mode</h2>
                @if($developmentMode)
                <span class="text-xs font-semibold px-2 py-1 rounded-full {{ $developmentMode === 'on' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-muted bg-tr-sunken' }}">{{ $developmentMode === 'on' ? 'ON' : 'OFF' }}</span>
                @else
                <span class="text-xs font-semibold px-2 py-1 rounded-full text-tr-muted bg-tr-sunken">ไม่ทราบ</span>
                @endif
            </div>
            <p class="text-sm text-tr-muted flex-1">ปิด cache ชั่วคราว (3 ชม.)</p>
            <button type="button" @click="toggleDevMode()" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-primary tr-btn-block">{{ $developmentMode === 'on' ? 'ปิด' : 'เปิด' }} Development Mode</button>
        </div>
        <div class="tr-card p-5 flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-tr-ink flex items-center gap-2"><i class="fas fa-shield-virus text-tr-gold-ink" aria-hidden="true"></i>Under Attack Mode</h2>
                @if($securityLevel)
                <span class="text-xs font-semibold px-2 py-1 rounded-full {{ $securityLevel === 'under_attack' ? 'text-tr-danger bg-tr-danger-soft' : 'text-tr-muted bg-tr-sunken' }}">{{ $securityLevel === 'under_attack' ? 'ACTIVE' : 'INACTIVE' }}</span>
                @else
                <span class="text-xs font-semibold px-2 py-1 rounded-full text-tr-muted bg-tr-sunken">ไม่ทราบ</span>
                @endif
            </div>
            <p class="text-sm text-tr-muted flex-1">ป้องกัน DDoS แบบเข้มงวด</p>
            @if($securityLevel === 'under_attack')
                <button type="button" @click="disableUnderAttack()" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-primary tr-btn-block">ปิด Under Attack Mode</button>
            @else
            <form @submit.prevent="enableUnderAttack()" data-confirm="คุณต้องการเปิด Under Attack Mode ใช่หรือไม่? ผู้ใช้จะต้องรอ JavaScript Challenge ก่อนเข้าถึงเว็บไซต์" data-confirm-title="Under Attack Mode" data-confirm-ok="เปิดใช้งาน" data-confirm-tone="danger">
                <button type="submit" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-danger tr-btn-block">เปิด Under Attack Mode</button>
            </form>
            @endif
        </div>
        <div class="tr-card p-5 flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-tr-ink flex items-center gap-2"><i class="fas fa-shield-halved text-tr-gold-ink" aria-hidden="true"></i>Security Level</h2>
                @if($securityLevel)
                <span class="text-xs font-semibold px-2 py-1 rounded-full uppercase text-tr-success bg-tr-success-soft">{{ $securityLevel }}</span>
                @else
                <span class="text-xs font-semibold px-2 py-1 rounded-full text-tr-muted bg-tr-sunken">ไม่ทราบ</span>
                @endif
            </div>
            <p class="text-sm text-tr-muted flex-1">ระดับความปลอดภัยปัจจุบัน</p>
            <a href="{{ route('admin.cloudflare.security') }}" class="tr-btn tr-btn-block">จัดการ Security</a>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <x-royal.card title="ข้อมูล Zone" icon="fa-globe" class="xl:col-span-2">
            @if($zoneInfo)
                <dl class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="rounded-lg p-4 bg-tr-sunken min-w-0">
                        <dt class="text-sm text-tr-muted">Domain</dt>
                        <dd class="font-semibold text-tr-ink break-all">{{ $zoneInfo['name'] ?? '-' }}</dd>
                    </div>
                    <div class="rounded-lg p-4 bg-tr-sunken min-w-0">
                        <dt class="text-sm text-tr-muted">Zone ID</dt>
                        <dd class="font-semibold text-tr-ink break-all font-mono text-sm">{{ $zoneInfo['id'] ?? '-' }}</dd>
                    </div>
                    <div class="rounded-lg p-4 bg-tr-sunken min-w-0">
                        <dt class="text-sm text-tr-muted">สถานะ</dt>
                        <dd class="font-semibold text-tr-ink break-all"><span class="inline-flex px-2.5 py-0.5 rounded-full text-xs {{ ($zoneInfo['status'] ?? '') === 'active' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-ink bg-tr-surface' }}">{{ $zoneInfo['status'] ?? '-' }}</span></dd>
                    </div>
                    <div class="rounded-lg p-4 bg-tr-sunken min-w-0">
                        <dt class="text-sm text-tr-muted">Plan</dt>
                        <dd class="font-semibold text-tr-ink break-all">{{ $zoneInfo['plan']['name'] ?? 'Free' }}</dd>
                    </div>
                </dl>
            @else
                <x-royal.empty icon="fa-globe" title="ไม่สามารถดึงข้อมูล Zone ได้" />
            @endif
        </x-royal.card>

        <x-royal.card title="เมนู Cloudflare" icon="fa-bolt">
            <nav class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-1 gap-2">
                <a href="{{ route('admin.cloudflare.optimization') }}" class="tr-btn" style="justify-content:flex-start"><i class="fas fa-wand-magic-sparkles text-tr-gold-ink" aria-hidden="true"></i>One-Click Optimize</a>
                <a href="{{ route('admin.cloudflare.auto-under-attack') }}" class="tr-btn" style="justify-content:flex-start"><i class="fas fa-triangle-exclamation text-tr-gold-ink" aria-hidden="true"></i>Auto Under Attack</a>
                <a href="{{ route('admin.cloudflare.cache') }}" class="tr-btn" style="justify-content:flex-start"><i class="fas fa-trash text-tr-gold-ink" aria-hidden="true"></i>จัดการ Cache</a>
                <a href="{{ route('admin.cloudflare.dns') }}" class="tr-btn" style="justify-content:flex-start"><i class="fas fa-server text-tr-gold-ink" aria-hidden="true"></i>จัดการ DNS</a>
                <a href="{{ route('admin.cloudflare.security') }}" class="tr-btn" style="justify-content:flex-start"><i class="fas fa-shield-halved text-tr-gold-ink" aria-hidden="true"></i>จัดการ Security</a>
                <a href="{{ route('admin.cloudflare.analytics') }}" class="tr-btn" style="justify-content:flex-start"><i class="fas fa-chart-column text-tr-gold-ink" aria-hidden="true"></i>Analytics</a>
                <a href="{{ route('admin.cloudflare.page-rules') }}" class="tr-btn" style="justify-content:flex-start"><i class="fas fa-file-lines text-tr-gold-ink" aria-hidden="true"></i>Page Rules</a>
                <a href="{{ route('admin.cloudflare.settings') }}" class="tr-btn" style="justify-content:flex-start"><i class="fas fa-gear text-tr-gold-ink" aria-hidden="true"></i>ตั้งค่า API</a>
            </nav>
        </x-royal.card>
    </div>
</div>
@push('scripts')
<script>
function cloudflareManager() {
    return {
        loading: false,
        message: '',
        messageType: 'success',

        showMessage(msg, type = 'success') {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, message: msg } }));
        },

        async purgeAllCache() {
            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.purge-all") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const data = await response.json();

                if (data.success) {
                    this.showMessage(data.message || 'Purge cache สำเร็จ!', 'success');
                } else {
                    this.showMessage(data.message || 'เกิดข้อผิดพลาด', 'error');
                }
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        },

        async toggleDevMode() {
            this.loading = true;
            const currentMode = '{{ $developmentMode }}';
            const newMode = currentMode === 'on' ? false : true;

            try {
                const response = await fetch('{{ route("admin.cloudflare.toggle-dev-mode") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ enabled: newMode })
                });
                const data = await response.json();

                if (data.success) {
                    this.showMessage(data.message || 'เปลี่ยนสถานะสำเร็จ!', 'success');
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
                    this.showMessage(data.message || 'เปิด Under Attack Mode สำเร็จ!', 'success');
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
                    this.showMessage(data.message || 'ปิด Under Attack Mode สำเร็จ!', 'success');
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
