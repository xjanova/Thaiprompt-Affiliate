@extends('layouts.admin-v3')

@section('title', 'Device Analytics')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <span class="text-4xl">📊</span>
                Device Analytics
            </h1>
            <p class="text-tr-muted mt-2">
                สถิติเครื่องที่ลงทะเบียนแอพมือถือ
            </p>
        </div>
        <div class="mt-4 md:mt-0 flex gap-3">
            <a href="{{ route('admin.mobile-app.analytics.export') }}"
               class="inline-flex items-center gap-2 px-4 py-2 hover:opacity-90 text-white rounded-lg transition bg-tr-success-fill">
                <span>📥</span>
                <span>Export CSV</span>
            </a>
            <a href="{{ route('admin.mobile-app.index') }}"
               class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-sunken rounded-lg transition bg-tr-surface border border-tr-border text-tr-ink">
                <span>←</span>
                <span>กลับ</span>
            </a>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-xl flex items-center justify-center text-2xl bg-tr-info-soft">
                    📱
                </div>
                <div>
                    <p class="text-sm text-tr-muted">เครื่องทั้งหมด</p>
                    <p class="text-3xl font-bold text-tr-ink">
                        {{ number_format($totalDevices) }}
                    </p>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-xl flex items-center justify-center text-2xl bg-tr-success-soft">
                    ✅
                </div>
                <div>
                    <p class="text-sm text-tr-muted">Active (7 วัน)</p>
                    <p class="text-3xl font-bold text-tr-success">
                        {{ number_format($activeDevices) }}
                    </p>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-xl flex items-center justify-center text-2xl bg-tr-raised">
                    📈
                </div>
                <div>
                    <p class="text-sm text-tr-muted">Retention Rate</p>
                    <p class="text-3xl font-bold text-tr-gold-ink">
                        {{ $retentionRate }}%
                    </p>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <div class="flex items-center gap-4">
                <div class="flex gap-2">
                    <div class="text-center">
                        <div class="w-12 h-12 rounded-xl flex items-center justify-center text-xl mb-1 bg-tr-sunken">

                        </div>
                        <p class="text-lg font-bold text-tr-ink">
                            {{ number_format($byPlatform['ios'] ?? 0) }}
                        </p>
                        <p class="text-xs text-tr-muted">iOS</p>
                    </div>
                    <div class="text-center">
                        <div class="w-12 h-12 rounded-xl flex items-center justify-center text-xl mb-1 bg-tr-sunken">
                            🤖
                        </div>
                        <p class="text-lg font-bold text-tr-ink">
                            {{ number_format($byPlatform['android'] ?? 0) }}
                        </p>
                        <p class="text-xs text-tr-muted">Android</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
        {{-- DAU Chart --}}
        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <h3 class="text-lg font-semibold text-tr-ink mb-4">
                📅 Daily Active Users (30 วัน)
            </h3>
            <div class="h-64" x-data="dauChart()" x-init="init()">
                <canvas x-ref="chart"></canvas>
            </div>
        </div>

        {{-- New Devices Chart --}}
        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <h3 class="text-lg font-semibold text-tr-ink mb-4">
                📈 เครื่องใหม่ต่อวัน (30 วัน)
            </h3>
            <div class="h-64" x-data="newDevicesChart()" x-init="init()">
                <canvas x-ref="chart"></canvas>
            </div>
        </div>
    </div>

    {{-- App Version Distribution --}}
    <div class="rounded-xl p-6 border border-tr-border mb-8 bg-tr-surface">
        <h3 class="text-lg font-semibold text-tr-ink mb-4">
            📦 App Version Distribution
        </h3>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
            @forelse($byAppVersion as $version)
                <div class="rounded-xl p-4 text-center bg-tr-sunken">
                    <p class="text-lg font-bold text-tr-ink">
                        v{{ $version->app_version }}
                    </p>
                    <p class="text-2xl font-bold text-tr-info">
                        {{ number_format($version->count) }}
                    </p>
                    <p class="text-xs text-tr-muted">
                        {{ $totalDevices > 0 ? round(($version->count / $totalDevices) * 100, 1) : 0 }}%
                    </p>
                </div>
            @empty
                <div class="col-span-5 text-center text-tr-muted py-8">
                    ยังไม่มีข้อมูล
                </div>
            @endforelse
        </div>
    </div>

    {{-- Recent Devices Table --}}
    <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
        <div class="px-6 py-4 border-b border-tr-border">
            <h3 class="text-lg font-semibold text-tr-ink">
                🕐 เครื่องที่ลงทะเบียนล่าสุด
            </h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            Device
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            Platform
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            App Version
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            User
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            Last Active
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            Registered
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($recentDevices as $device)
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-6 py-4">
                                <div class="font-medium text-tr-ink">
                                    {{ $device->device_brand }} {{ $device->device_model }}
                                </div>
                                <div class="text-xs text-tr-muted">
                                    {{ Str::limit($device->device_id, 20) }}
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium {{ $device->platform === 'ios' ? 'text-tr-ink bg-tr-sunken' : 'text-tr-success bg-tr-success-soft' }}">
                                    {{ $device->platform === 'ios' ? '' : '🤖' }}
                                    {{ strtoupper($device->platform) }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-tr-muted">
                                v{{ $device->app_version }}
                            </td>
                            <td class="px-6 py-4">
                                @if($device->user)
                                    <div class="text-tr-ink">{{ $device->user->name }}</div>
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-tr-muted">
                                {{ $device->last_active_at?->diffForHumans() ?? '-' }}
                            </td>
                            <td class="px-6 py-4 text-tr-muted">
                                {{ $device->created_at->format('d/m/Y H:i') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-tr-muted">
                                ยังไม่มีเครื่องลงทะเบียน
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    function dauChart() {
        return {
            init() {
                const ctx = this.$refs.chart.getContext('2d');
                const data = @json($dailyActiveUsers);

                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: data.map(d => d.date),
                        datasets: [{
                            label: 'Active Users',
                            data: data.map(d => d.count),
                            borderColor: '#3B82F6',
                            backgroundColor: 'rgba(59, 130, 246, 0.1)',
                            fill: true,
                            tension: 0.4,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: { beginAtZero: true }
                        }
                    }
                });
            }
        }
    }

    function newDevicesChart() {
        return {
            init() {
                const ctx = this.$refs.chart.getContext('2d');
                const data = @json($newDevicesPerDay);

                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: data.map(d => d.date),
                        datasets: [{
                            label: 'New Devices',
                            data: data.map(d => d.count),
                            backgroundColor: '#10B981',
                            borderRadius: 4,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: { beginAtZero: true }
                        }
                    }
                });
            }
        }
    }
</script>
@endpush
@endsection
