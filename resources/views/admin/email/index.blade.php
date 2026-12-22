@extends('layouts.admin-v3')

@section('title', 'Email Dashboard')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">📧 Email Delivery System</h1>
            <p class="mt-1 text-sm text-tr-muted">ระบบควบคุมการส่งอีเมลแบบ Multi-Provider</p>
        </div>
        <button onclick="sendTestEmail()" class="px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition-colors bg-tr-primary text-tr-on-primary">
            ส่งอีเมลทดสอบ
        </button>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <!-- Total Sent -->
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ส่งทั้งหมด</p>
                    <p class="mt-1 text-3xl font-bold text-tr-ink">{{ number_format($stats['total']) }}</p>
                </div>
                <div class="p-3 rounded-full bg-tr-info-soft">
                    <span class="text-2xl">📧</span>
                </div>
            </div>
        </div>

        <!-- Success Rate -->
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ส่งสำเร็จ</p>
                    <p class="mt-1 text-3xl font-bold text-tr-success">{{ number_format($stats['sent']) }}</p>
                    @php
                        $successRate = $stats['total'] > 0 ? ($stats['sent'] / $stats['total']) * 100 : 0;
                    @endphp
                    <p class="text-xs text-tr-muted">{{ number_format($successRate, 1) }}%</p>
                </div>
                <div class="p-3 rounded-full bg-tr-success-soft">
                    <span class="text-2xl">✅</span>
                </div>
            </div>
        </div>

        <!-- Failed -->
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ล้มเหลว</p>
                    <p class="mt-1 text-3xl font-bold text-tr-danger">{{ number_format($stats['failed']) }}</p>
                </div>
                <div class="p-3 rounded-full bg-tr-danger-soft">
                    <span class="text-2xl">❌</span>
                </div>
            </div>
        </div>

        <!-- Pending -->
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">รอส่ง</p>
                    <p class="mt-1 text-3xl font-bold text-tr-warning">{{ number_format($stats['pending']) }}</p>
                </div>
                <div class="p-3 rounded-full bg-tr-warning-soft">
                    <span class="text-2xl">⏳</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Providers Status -->
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <h2 class="text-lg font-semibold text-tr-ink mb-4">📡 Email Providers</h2>
        <div class="space-y-4">
            @forelse($providers as $provider)
                <div class="flex items-center justify-between p-4 border border-tr-border rounded-xl">
                    <div class="flex items-center space-x-4">
                        <div class="flex-shrink-0">
                            @if($provider->is_active)
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                    ใช้งาน
                                </span>
                            @else
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-ink bg-tr-sunken">
                                    ปิด
                                </span>
                            @endif
                        </div>
                        <div>
                            <h3 class="text-sm font-medium text-tr-ink">{{ $provider->display_name }}</h3>
                            <p class="text-xs text-tr-muted">
                                {{ $provider->type === 'api' ? 'API' : 'SMTP' }} • Priority: {{ $provider->priority }}
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-4">
                        @if($provider->daily_limit)
                            <div class="text-right">
                                <p class="text-xs text-tr-muted">วันนี้</p>
                                <p class="text-sm font-medium text-tr-ink">
                                    {{ $provider->sent_today }} / {{ $provider->daily_limit }}
                                </p>
                            </div>
                        @endif
                        <a href="{{ route('admin.email.providers.edit', $provider) }}" class="text-tr-info hover:text-tr-info">
                            แก้ไข
                        </a>
                    </div>
                </div>
            @empty
                <div class="text-center py-8">
                    <p class="text-tr-muted">ยังไม่มี Email Provider</p>
                    <a href="{{ route('admin.email.providers.create') }}" class="mt-2 inline-block text-tr-info hover:text-tr-info">
                        เพิ่ม Provider แรก
                    </a>
                </div>
            @endforelse
        </div>
    </div>

    <!-- Recent Logs -->
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-semibold text-tr-ink">📝 ประวัติการส่งล่าสุด</h2>
            <a href="{{ route('admin.email.logs') }}" class="text-sm text-tr-info hover:text-tr-info">
                ดูทั้งหมด →
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ถึง</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">เรื่อง</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Provider</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">เวลา</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line tr-card">
                    @forelse($recentLogs as $log)
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">{{ $log->to_email }}</td>
                            <td class="px-6 py-4 text-sm text-tr-ink">{{ Str::limit($log->subject, 50) }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">{{ $log->provider }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($log->status === 'sent')
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-success bg-tr-success-soft">ส่งแล้ว</span>
                                @elseif($log->status === 'failed')
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-danger bg-tr-danger-soft">ล้มเหลว</span>
                                @else
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-warning bg-tr-warning-soft">{{ $log->status }}</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">{{ $log->created_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-4 text-center text-sm text-tr-muted">
                                ยังไม่มีประวัติการส่งอีเมล
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function sendTestEmail() {
    const email = prompt('กรุณาใส่อีเมลสำหรับทดสอบ:');
    if (!email) return;

    fetch('{{ route('admin.email.test') }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ to: email })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ ส่งอีเมลทดสอบสำเร็จ!');
        } else {
            alert('❌ เกิดข้อผิดพลาด: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => {
        alert('❌ เกิดข้อผิดพลาด: ' + error.message);
    });
}
</script>
@endsection
