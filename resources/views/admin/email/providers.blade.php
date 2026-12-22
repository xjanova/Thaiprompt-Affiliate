@extends('layouts.admin-v3')

@section('title', 'Email Providers')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">🔌 Email Providers</h1>
            <p class="mt-1 text-sm text-tr-muted">จัดการบริการส่งอีเมล และตั้งค่า Failover</p>
        </div>
        <a href="{{ route('admin.email.providers.create') }}" class="px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition-colors bg-tr-primary text-tr-on-primary">
            + เพิ่ม Provider
        </a>
    </div>

    <!-- Info Box -->
    <div class="border border-tr-info rounded-xl p-4 bg-tr-info-soft">
        <div class="flex">
            <div class="flex-shrink-0">
                <span class="text-2xl">💡</span>
            </div>
            <div class="ml-3">
                <h3 class="text-sm font-medium text-tr-info">
                    ระบบ Auto Failover
                </h3>
                <div class="mt-2 text-sm text-tr-info">
                    <p>ระบบจะเลือก Provider ตาม Priority (สูงสุดก่อน) และสลับอัตโนมัติเมื่อ Provider ล้มเหลวหรือถึง Limit</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Providers Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($providers as $provider)
            <div class="p-6 border-2 tr-card {{ $provider->is_default ? 'border-tr-info' : 'border-tr-border' }}" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <!-- Header -->
                <div class="flex items-start justify-between mb-4">
                    <div>
                        <h3 class="text-lg font-semibold text-tr-ink">
                            {{ $provider->display_name }}
                            @if($provider->is_default)
                                <span class="ml-2 text-xs text-tr-info px-2 py-1 rounded-full bg-tr-info-soft">
                                    ⭐ Default
                                </span>
                            @endif
                        </h3>
                        <p class="text-sm text-tr-muted">
                            {{ $provider->type === 'api' ? 'API' : 'SMTP' }} • Priority: {{ $provider->priority }}
                        </p>
                    </div>
                    <div>
                        @if($provider->is_active)
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                ✅ ใช้งาน
                            </span>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-ink bg-tr-sunken">
                                ⭕ ปิด
                            </span>
                        @endif
                    </div>
                </div>

                <!-- Stats -->
                <div class="space-y-3 mb-4">
                    @if($provider->daily_limit)
                        <div>
                            <div class="flex items-center justify-between text-sm mb-1">
                                <span class="text-tr-muted">วันนี้</span>
                                <span class="text-tr-ink font-medium">
                                    {{ $provider->sent_today }} / {{ $provider->daily_limit }}
                                </span>
                            </div>
                            <div class="w-full rounded-full h-2 bg-tr-sunken">
                                @php
                                    $percentage = $provider->daily_limit > 0 ? ($provider->sent_today / $provider->daily_limit) * 100 : 0;
                                @endphp
                                <div class="h-2 rounded-full bg-tr-info-fill" style="width: {{ min($percentage, 100) }}%"></div>
                            </div>
                        </div>
                    @endif

                    @if($provider->hourly_limit)
                        <div>
                            <div class="flex items-center justify-between text-sm mb-1">
                                <span class="text-tr-muted">ชั่วโมงนี้</span>
                                <span class="text-tr-ink font-medium">
                                    {{ $provider->sent_this_hour }} / {{ $provider->hourly_limit }}
                                </span>
                            </div>
                            <div class="w-full rounded-full h-2 bg-tr-sunken">
                                @php
                                    $percentage = $provider->hourly_limit > 0 ? ($provider->sent_this_hour / $provider->hourly_limit) * 100 : 0;
                                @endphp
                                <div class="h-2 rounded-full bg-tr-success-fill" style="width: {{ min($percentage, 100) }}%"></div>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Health Status -->
                @if($provider->health_check && isset($provider->health_check['healthy']))
                    <div class="mb-4 p-3 rounded-xl {{ $provider->health_check['healthy'] ? 'bg-tr-success-soft' : 'bg-tr-danger-soft' }}">
                        <div class="flex items-center">
                            <span class="text-lg mr-2">{{ $provider->health_check['healthy'] ? '✅' : '❌' }}</span>
                            <span class="text-sm {{ $provider->health_check['healthy'] ? 'text-tr-success' : 'text-tr-danger' }}">
                                {{ $provider->health_check['healthy'] ? 'สุขภาพดี' : 'มีปัญหา' }}
                            </span>
                        </div>
                        @if(isset($provider->health_check['message']))
                            <p class="text-xs text-tr-muted mt-1">{{ $provider->health_check['message'] }}</p>
                        @endif
                    </div>
                @endif

                <!-- Actions -->
                <div class="flex items-center space-x-2">
                    <button onclick="testProvider({{ $provider->id }})" class="flex-1 px-3 py-2 text-tr-ink rounded hover:bg-tr-sunken text-sm bg-tr-sunken">
                        🧪 ทดสอบ
                    </button>
                    <a href="{{ route('admin.email.providers.edit', $provider) }}" class="flex-1 px-3 py-2 rounded hover:bg-tr-primary-hover text-sm text-center bg-tr-primary text-tr-on-primary">
                        แก้ไข
                    </a>
                    @if(!$provider->is_default)
                        <form action="{{ route('admin.email.providers.set-default', $provider) }}" method="POST" class="flex-1">
                            @csrf
                            <button type="submit" class="w-full px-3 py-2 text-white rounded hover:opacity-90 text-sm bg-tr-success-fill">
                                ⭐ ตั้งเป็น Default
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="col-span-3 text-center py-12">
                <span class="text-6xl">📭</span>
                <p class="mt-4 text-tr-muted">ยังไม่มี Email Provider</p>
                <a href="{{ route('admin.email.providers.create') }}" class="mt-4 inline-block px-6 py-3 rounded-xl hover:bg-tr-primary-hover bg-tr-primary text-tr-on-primary">
                    เพิ่ม Provider แรก
                </a>
            </div>
        @endforelse
    </div>
</div>

<script>
function testProvider(providerId) {
    if (!confirm('ทดสอบการเชื่อมต่อ Provider นี้?')) return;

    const button = event.target;
    button.disabled = true;
    button.innerHTML = '⏳ กำลังทดสอบ...';

    fetch(`/admin/email/providers/${providerId}/test`, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        }
    })
    .then(response => response.json())
    .then(data => {
        button.disabled = false;
        button.innerHTML = '🧪 ทดสอบ';

        if (data.healthy) {
            alert('✅ เชื่อมต่อสำเร็จ!\n' + (data.message || ''));
        } else {
            alert('❌ เชื่อมต่อล้มเหลว!\n' + (data.error || data.message || ''));
        }
        location.reload();
    })
    .catch(error => {
        button.disabled = false;
        button.innerHTML = '🧪 ทดสอบ';
        alert('❌ เกิดข้อผิดพลาด: ' + error.message);
    });
}
</script>
@endsection
