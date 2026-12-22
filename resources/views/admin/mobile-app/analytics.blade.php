@extends('layouts.admin-royal')

@section('title', 'Device Analytics')

@section('content')
<x-royal.page-header title="Device Analytics" icon="fa-chart-line" sub="สถิติเครื่องที่ลงทะเบียนแอปมือถือ" :back="route('admin.mobile-app.index')">
    <a href="{{ route('admin.mobile-app.analytics.export') }}" class="tr-btn tr-btn-primary"><i class="fas fa-file-export" aria-hidden="true"></i> ส่งออก CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="เครื่องทั้งหมด" :value="number_format($totalDevices)" icon="fa-mobile-screen" />
        <x-royal.kpi label="ใช้งานใน 7 วัน" :value="number_format($activeDevices)" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="อัตราคงอยู่ (7 วัน)" :value="$retentionRate.'%'" icon="fa-rotate" tone="info" />
        <x-royal.kpi label="iOS / Android" :value="number_format($byPlatform['ios'] ?? 0).' / '.number_format($byPlatform['android'] ?? 0)" icon="fa-layer-group" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5">
        <x-royal.card title="ผู้ใช้งานรายวัน (30 วัน)" icon="fa-calendar">
            {{-- Alpine เรียก init() ให้เอง — ห้ามใส่ x-init ซ้ำ (กราฟจะสร้างสองรอบแล้ว error) --}}
            <div class="h-64" x-data="dauChart()"><canvas x-ref="chart" aria-label="กราฟผู้ใช้งานรายวัน"></canvas></div>
        </x-royal.card>
        <x-royal.card title="เครื่องใหม่ต่อวัน (30 วัน)" icon="fa-plus">
            <div class="h-64" x-data="newDevicesChart()"><canvas x-ref="chart" aria-label="กราฟเครื่องใหม่ต่อวัน"></canvas></div>
        </x-royal.card>
    </div>

    <x-royal.card title="เวอร์ชันแอปที่ใช้อยู่" icon="fa-code-branch">
        @if($byAppVersion->count())
            <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
                @foreach($byAppVersion as $version)
                    <div class="tr-total text-center">
                        <span class="block font-semibold">v{{ $version->app_version }}</span>
                        <b>{{ number_format($version->count) }}</b>
                        <span class="tr-hint">{{ $totalDevices > 0 ? round(($version->count / $totalDevices) * 100, 1) : 0 }}%</span>
                    </div>
                @endforeach
            </div>
        @else
            <x-royal.empty icon="fa-code-branch" title="ยังไม่มีข้อมูล" />
        @endif
    </x-royal.card>

    <x-royal.card title="เครื่องที่ลงทะเบียนล่าสุด" icon="fa-clock" flush>
        @if($recentDevices->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>เครื่อง</th><th>ระบบ</th><th>เวอร์ชันแอป</th><th>ผู้ใช้</th><th>ใช้งานล่าสุด</th><th>ลงทะเบียนเมื่อ</th></tr></thead>
                    <tbody>
                        @foreach($recentDevices as $device)
                            <tr>
                                <td data-label="เครื่อง"><span><b>{{ $device->device_brand }} {{ $device->device_model }}</b><span class="sub">{{ Str::limit($device->device_id, 20) }}</span></span></td>
                                <td data-label="ระบบ"><span class="tr-pill"><i class="fab {{ $device->platform === 'ios' ? 'fa-apple' : 'fa-android' }}" aria-hidden="true"></i>{{ strtoupper($device->platform) }}</span></td>
                                <td data-label="เวอร์ชันแอป">v{{ $device->app_version }}</td>
                                <td data-label="ผู้ใช้">{{ $device->user?->name ?? '-' }}</td>
                                <td data-label="ใช้งานล่าสุด">{{ $device->last_active_at?->diffForHumans() ?? '-' }}</td>
                                <td data-label="ลงทะเบียนเมื่อ">{{ $device->created_at->format('d/m/Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-mobile-screen" title="ยังไม่มีเครื่องลงทะเบียน" />
        @endif
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // สีกราฟอ่านจากตัวแปรธีม จะได้ตามโหมดสว่าง/มืด
    function trColor(name) { return getComputedStyle(document.documentElement).getPropertyValue(name).trim(); }
    function trChart(canvas, type, rows, label) {
        const color = trColor('--tr-chart'), grid = trColor('--tr-line'), ink = trColor('--tr-muted');
        new Chart(canvas.getContext('2d'), {
            type: type,
            data: {
                labels: rows.map(d => d.date),
                datasets: [{ label: label, data: rows.map(d => d.count), borderColor: color, backgroundColor: type === 'bar' ? color : color + '22', fill: true, tension: 0.4, borderRadius: 4 }],
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { x: { ticks: { color: ink }, grid: { color: grid } }, y: { beginAtZero: true, ticks: { color: ink, precision: 0 }, grid: { color: grid } } },
            },
        });
    }
    function dauChart() {
        return { init() { trChart(this.$refs.chart, 'line', @json($dailyActiveUsers), 'ผู้ใช้งาน'); } };
    }
    function newDevicesChart() {
        return { init() { trChart(this.$refs.chart, 'bar', @json($newDevicesPerDay), 'เครื่องใหม่'); } };
    }
</script>
@endpush
