@extends('layouts.admin-royal')

@section('title', 'Security Analytics')

@section('content')
<div x-data="{ period: {{ (int) $days }} }" class="space-y-4 md:space-y-5">
    <x-royal.page-header title="สถิติความปลอดภัย" icon="fa-chart-column" sub="ข้อมูลสถิติและวิเคราะห์ความปลอดภัย" :back="route('admin.security.index')">
        <select x-model="period" @change="window.location.href = '{{ route('admin.security.analytics') }}?days=' + period" class="tr-select" style="width:auto" aria-label="ช่วงเวลา">
            <option value="7">7 วันล่าสุด</option>
            <option value="30">30 วันล่าสุด</option>
            <option value="60">60 วันล่าสุด</option>
            <option value="90">90 วันล่าสุด</option>
        </select>
        <a href="{{ route('admin.security.export.logs') }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i>Export CSV</a>
        <a href="{{ route('admin.security.export.analytics', ['days' => $days]) }}" class="tr-btn tr-btn-primary"><i class="fas fa-file-code" aria-hidden="true"></i>Export JSON</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Auto-Ban ทั้งหมด" icon="fa-gavel" :value="number_format($autoBanStats['total_auto_bans'])" />
        <x-royal.kpi label="Auto-Ban วันนี้" icon="fa-fire" tone="warning" :value="number_format($autoBanStats['auto_bans_today'])" />
        <x-royal.kpi label="Auto-Ban สัปดาห์นี้" icon="fa-calendar-week" tone="info" :value="number_format($autoBanStats['auto_bans_this_week'])" />
        <x-royal.kpi label="IP ที่ถูกแบนอยู่" icon="fa-ban" tone="danger" :value="number_format($autoBanStats['currently_banned'])" />
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="เหตุการณ์ทั้งหมด" icon="fa-list" :value="number_format($analytics['total_events'])" :note="'ในช่วง '.$days.' วันที่ผ่านมา'" />
        <x-royal.kpi label="ระดับ Critical" icon="fa-circle-exclamation" tone="danger" :value="number_format($analytics['by_severity']['critical'] ?? 0)" />
        <x-royal.kpi label="เข้าผ่าน VPN/Proxy" icon="fa-shield-halved" tone="warning" :value="number_format($analytics['vpn_proxy_count'])" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <x-royal.card title="เหตุการณ์ความปลอดภัยรายวัน" icon="fa-chart-line">
            @if(count($timelineAll))
                <div style="position: relative; height: 300px;"><canvas id="timelineAllChart"></canvas></div>
            @else
                <x-royal.empty icon="fa-chart-line" title="ยังไม่มีข้อมูลในช่วงนี้" />
            @endif
        </x-royal.card>
        <x-royal.card title="Login ล้มเหลวรายวัน" icon="fa-lock">
            @if(count($timelineFailedLogins))
                <div style="position: relative; height: 300px;"><canvas id="timelineFailedLoginsChart"></canvas></div>
            @else
                <x-royal.empty icon="fa-lock" title="ยังไม่มีข้อมูลในช่วงนี้" />
            @endif
        </x-royal.card>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <x-royal.card title="ประเภทเหตุการณ์" icon="fa-list-check">
            @if(count($analytics['by_event_type']))
                <div style="position: relative; height: 300px;"><canvas id="eventTypesChart"></canvas></div>
            @else
                <x-royal.empty icon="fa-list-check" title="ยังไม่มีข้อมูลในช่วงนี้" />
            @endif
        </x-royal.card>
        <x-royal.card title="ระดับความรุนแรง" icon="fa-triangle-exclamation">
            @if(count($analytics['by_severity']))
                <div style="position: relative; height: 300px;"><canvas id="severityChart"></canvas></div>
            @else
                <x-royal.empty icon="fa-triangle-exclamation" title="ยังไม่มีข้อมูลในช่วงนี้" />
            @endif
        </x-royal.card>
        <x-royal.card title="ประเทศที่พบมากสุด" icon="fa-globe">
            @if(count($analytics['by_country']))
                <div style="position: relative; height: 300px;"><canvas id="countriesChart"></canvas></div>
            @else
                <x-royal.empty icon="fa-globe" title="ยังไม่มีข้อมูลในช่วงนี้" />
            @endif
        </x-royal.card>
        <x-royal.card title="การกระจายตามประเทศ" icon="fa-map-location-dot">
            <div class="space-y-2 max-h-80 overflow-y-auto">
                @forelse($analytics['by_country'] as $country)
                <div class="flex items-center justify-between gap-3 p-3 rounded-lg bg-tr-sunken">
                    <div class="min-w-0">
                        <p class="font-medium text-tr-ink">{{ $country['country_name'] }}</p>
                        <p class="text-sm text-tr-muted">{{ $country['country_code'] }}</p>
                    </div>
                    <span class="text-lg font-bold text-tr-ink">{{ number_format($country['count']) }}</span>
                </div>
                @empty
                <x-royal.empty icon="fa-globe" title="ยังไม่มีข้อมูลในช่วงนี้" />
                @endforelse
            </div>
        </x-royal.card>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-4">
        <x-royal.card title="ระบบปฏิบัติการ" icon="fa-desktop">
            @if(count($analytics['by_os']))
                <div style="position: relative; height: 260px;"><canvas id="osChart"></canvas></div>
            @else
                <x-royal.empty icon="fa-desktop" title="ยังไม่มีข้อมูลในช่วงนี้" />
            @endif
        </x-royal.card>
        <x-royal.card title="เบราว์เซอร์" icon="fa-window-maximize">
            @if(count($analytics['by_browser']))
                <div style="position: relative; height: 260px;"><canvas id="browserChart"></canvas></div>
            @else
                <x-royal.empty icon="fa-window-maximize" title="ยังไม่มีข้อมูลในช่วงนี้" />
            @endif
        </x-royal.card>
        <x-royal.card title="ประเภทอุปกรณ์" icon="fa-mobile-screen" class="lg:col-span-2 xl:col-span-1">
            @if(count($analytics['by_device']))
                <div style="position: relative; height: 260px;"><canvas id="deviceChart"></canvas></div>
            @else
                <x-royal.empty icon="fa-mobile-screen" title="ยังไม่มีข้อมูลในช่วงนี้" />
            @endif
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof Chart === 'undefined') return; // โหลด CDN ไม่ได้ → ปล่อยการ์ดว่างไว้ ไม่โยน error

    // Chart.js default configuration
    const css = getComputedStyle(document.documentElement);
    Chart.defaults.color = css.getPropertyValue('--tr-muted').trim() || '#6B7280';
    Chart.defaults.borderColor = css.getPropertyValue('--tr-line').trim() || 'rgba(0,0,0,.1)';
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    // กราฟที่ไม่มีข้อมูลจะไม่มี canvas ในหน้า → ข้าม
    const make = (id, config) => { const el = document.getElementById(id); if (el) new Chart(el, config); };

    // Timeline - All Events
    make('timelineAllChart', {
        type: 'line',
        data: {
            labels: @js(array_keys($timelineAll)),
            datasets: [{
                label: 'Security Events',
                data: @js(array_values($timelineAll)),
                borderColor: 'rgb(99, 102, 241)',
                backgroundColor: 'rgba(99, 102, 241, 0.1)',
                tension: 0.4,
                fill: true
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

    // Timeline - Failed Logins
    make('timelineFailedLoginsChart', {
        type: 'line',
        data: {
            labels: @js(array_keys($timelineFailedLogins)),
            datasets: [{
                label: 'Failed Logins',
                data: @js(array_values($timelineFailedLogins)),
                borderColor: 'rgb(239, 68, 68)',
                backgroundColor: 'rgba(239, 68, 68, 0.1)',
                tension: 0.4,
                fill: true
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

    // Event Types
    make('eventTypesChart', {
        type: 'doughnut',
        data: {
            labels: @js(array_keys($analytics['by_event_type'])),
            datasets: [{
                data: @js(array_values($analytics['by_event_type'])),
                backgroundColor: [
                    'rgb(239, 68, 68)',
                    'rgb(251, 146, 60)',
                    'rgb(234, 179, 8)',
                    'rgb(34, 197, 94)',
                    'rgb(59, 130, 246)',
                    'rgb(168, 85, 247)',
                    'rgb(236, 72, 153)',
                    'rgb(20, 184, 166)',
                    'rgb(148, 163, 184)',
                    'rgb(100, 116, 139)',
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right'
                }
            }
        }
    });

    // Severity Levels
    make('severityChart', {
        type: 'pie',
        data: {
            labels: ['Critical', 'High', 'Medium', 'Low'],
            datasets: [{
                data: [
                    {{ $analytics['by_severity']['critical'] ?? 0 }},
                    {{ $analytics['by_severity']['high'] ?? 0 }},
                    {{ $analytics['by_severity']['medium'] ?? 0 }},
                    {{ $analytics['by_severity']['low'] ?? 0 }}
                ],
                backgroundColor: [
                    'rgb(239, 68, 68)',
                    'rgb(251, 146, 60)',
                    'rgb(234, 179, 8)',
                    'rgb(59, 130, 246)',
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right'
                }
            }
        }
    });

    // Countries
    make('countriesChart', {
        type: 'bar',
        data: {
            labels: @js(array_map(fn ($c) => $c['country_name'], $analytics['by_country'])),
            datasets: [{
                label: 'Events',
                data: @js(array_map(fn ($c) => $c['count'], $analytics['by_country'])),
                backgroundColor: 'rgb(99, 102, 241)',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: 'y',
            plugins: {
                legend: { display: false }
            },
            scales: {
                x: { beginAtZero: true }
            }
        }
    });

    // Operating Systems
    make('osChart', {
        type: 'doughnut',
        data: {
            labels: @js(array_keys($analytics['by_os'])),
            datasets: [{
                data: @js(array_values($analytics['by_os'])),
                backgroundColor: [
                    'rgb(59, 130, 246)',
                    'rgb(168, 85, 247)',
                    'rgb(236, 72, 153)',
                    'rgb(251, 146, 60)',
                    'rgb(34, 197, 94)',
                    'rgb(234, 179, 8)',
                    'rgb(20, 184, 166)',
                    'rgb(239, 68, 68)',
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right'
                }
            }
        }
    });

    // Browsers
    make('browserChart', {
        type: 'doughnut',
        data: {
            labels: @js(array_keys($analytics['by_browser'])),
            datasets: [{
                data: @js(array_values($analytics['by_browser'])),
                backgroundColor: [
                    'rgb(234, 179, 8)',
                    'rgb(251, 146, 60)',
                    'rgb(59, 130, 246)',
                    'rgb(34, 197, 94)',
                    'rgb(239, 68, 68)',
                    'rgb(168, 85, 247)',
                    'rgb(236, 72, 153)',
                    'rgb(20, 184, 166)',
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right'
                }
            }
        }
    });

    // Device Types
    make('deviceChart', {
        type: 'bar',
        data: {
            labels: @js(array_keys($analytics['by_device'])),
            datasets: [{
                label: 'Devices',
                data: @js(array_values($analytics['by_device'])),
                backgroundColor: [
                    'rgb(99, 102, 241)',
                    'rgb(168, 85, 247)',
                    'rgb(236, 72, 153)',
                    'rgb(251, 146, 60)',
                ]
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
});
</script>
@endpush
