@extends('layouts.admin-v3')

@section('title', $pageTitle ?? 'รายงานและสถิติการจองบริการ')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="mb-6 p-6 rounded-xl bg-tr-surface">
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">
                    <i class="fas fa-chart-line mr-3"></i>{{ $pageTitle ?? 'รายงานและสถิติการจองบริการ' }}
                </h1>
                <p class="text-tr-muted mt-1">วิเคราะห์ข้อมูลการจองบริการ ยอดขาย และประสิทธิภาพ</p>
            </div>
            <a href="{{ route('admin.service-bookings.index') }}" class="px-4 py-2 rounded-lg hover:bg-tr-sunken transition bg-tr-surface border border-tr-border text-tr-ink">
                <i class="fas fa-arrow-left mr-2"></i>กลับ
            </a>
        </div>
    </div>

    {{-- Date Filter --}}
    <div class="mb-6 p-4 rounded-xl bg-tr-surface">
        <form action="{{ route('admin.service-bookings.analytics') }}" method="GET" class="flex flex-wrap gap-4 items-end">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">วันที่เริ่มต้น</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="px-4 py-2 rounded-lg border border-tr-field">
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">วันที่สิ้นสุด</label>
                <input type="date" name="end_date" value="{{ $endDate }}" class="px-4 py-2 rounded-lg border border-tr-field">
            </div>
            <button type="submit" class="px-6 py-2 text-white rounded-lg hover:opacity-90 transition bg-tr-warning-fill">
                <i class="fas fa-filter mr-2"></i>กรอง
            </button>
        </form>
    </div>

    {{-- Stats Overview --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4 mb-6">
        <div class="p-6 rounded-xl text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm opacity-80">จองทั้งหมด</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['total_bookings'] ?? 0) }}</p>
                </div>
                <div class="w-12 h-12 rounded-full flex items-center justify-center bg-white/15">
                    <i class="fas fa-calendar-check text-2xl"></i>
                </div>
            </div>
        </div>
        <div class="p-6 rounded-xl text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm opacity-80">รายได้รวม</p>
                    <p class="text-3xl font-bold">฿{{ number_format($stats['total_revenue'] ?? 0, 0) }}</p>
                </div>
                <div class="w-12 h-12 rounded-full flex items-center justify-center bg-white/15">
                    <i class="fas fa-baht-sign text-2xl"></i>
                </div>
            </div>
        </div>
        <div class="p-6 rounded-xl text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm opacity-80">เสร็จสมบูรณ์</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['completed_bookings'] ?? 0) }}</p>
                </div>
                <div class="w-12 h-12 rounded-full flex items-center justify-center bg-white/15">
                    <i class="fas fa-check-circle text-2xl"></i>
                </div>
            </div>
        </div>
        <div class="p-6 rounded-xl text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm opacity-80">ยกเลิก</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['cancelled_bookings'] ?? 0) }}</p>
                </div>
                <div class="w-12 h-12 rounded-full flex items-center justify-center bg-white/15">
                    <i class="fas fa-times-circle text-2xl"></i>
                </div>
            </div>
        </div>
        <div class="p-6 rounded-xl text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm opacity-80">คะแนนเฉลี่ย</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['average_rating'] ?? 0, 1) }}</p>
                </div>
                <div class="w-12 h-12 rounded-full flex items-center justify-center bg-white/15">
                    <i class="fas fa-star text-2xl"></i>
                </div>
            </div>
        </div>
    </div>

    {{-- Charts --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        {{-- Daily Bookings Chart --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink">
                <i class="fas fa-chart-bar mr-2 text-tr-info"></i>การจองรายวัน
            </h2>
            <div class="h-64">
                <canvas id="dailyBookingsChart"></canvas>
            </div>
        </div>

        {{-- Daily Revenue Chart --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink">
                <i class="fas fa-chart-line mr-2 text-tr-success"></i>รายได้รายวัน
            </h2>
            <div class="h-64">
                <canvas id="dailyRevenueChart"></canvas>
            </div>
        </div>
    </div>

    {{-- Status Distribution & Top Data --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        {{-- Status Distribution --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink">
                <i class="fas fa-pie-chart mr-2 text-tr-gold-ink"></i>สัดส่วนตามสถานะ
            </h2>
            <div class="h-64">
                <canvas id="statusChart"></canvas>
            </div>
        </div>

        {{-- Top Services --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink">
                <i class="fas fa-trophy mr-2 text-tr-warning"></i>บริการยอดนิยม
            </h2>
            <div class="space-y-3">
                @forelse($topServices as $index => $item)
                    <div class="flex items-center justify-between p-2 rounded-lg {{ $index == 0 ? 'bg-tr-warning-soft' : 'hover:bg-tr-sunken' }}">
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 flex items-center justify-center rounded-full {{ $index == 0 ? 'text-white bg-tr-warning-fill' : 'text-tr-muted bg-tr-sunken' }} text-sm font-bold">
                                {{ $index + 1 }}
                            </span>
                            <span class="text-sm font-medium text-tr-ink">{{ $item->service->name ?? 'ไม่ระบุ' }}</span>
                        </div>
                        <span class="text-sm text-tr-muted">{{ $item->count }} ครั้ง</span>
                    </div>
                @empty
                    <p class="text-center text-tr-muted py-4">ไม่มีข้อมูล</p>
                @endforelse
            </div>
        </div>

        {{-- Top Providers --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink">
                <i class="fas fa-star mr-2 text-tr-warning"></i>ผู้ให้บริการยอดนิยม
            </h2>
            <div class="space-y-3">
                @forelse($topProviders as $index => $item)
                    <div class="flex items-center justify-between p-2 rounded-lg {{ $index == 0 ? 'bg-tr-warning-soft' : 'hover:bg-tr-sunken' }}">
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 flex items-center justify-center rounded-full {{ $index == 0 ? 'text-white bg-tr-warning-fill' : 'text-tr-muted bg-tr-sunken' }} text-sm font-bold">
                                {{ $index + 1 }}
                            </span>
                            <div>
                                <p class="text-sm font-medium text-tr-ink">{{ $item->provider->name ?? 'ไม่ระบุ' }}</p>
                                <p class="text-xs text-tr-muted">
                                    <i class="fas fa-star text-tr-warning"></i>
                                    {{ number_format($item->avg_rating ?? 0, 1) }}
                                </p>
                            </div>
                        </div>
                        <span class="text-sm text-tr-muted">{{ $item->count }} งาน</span>
                    </div>
                @empty
                    <p class="text-center text-tr-muted py-4">ไม่มีข้อมูล</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // ข้อมูลจาก Backend
    const dailyBookings = @json($dailyBookings);
    const dailyRevenue = @json($dailyRevenue);
    const statusStats = @json($statusStats);

    // สีสำหรับ dark mode
    const isDark = document.documentElement.classList.contains('dark');
    const textColor = isDark ? '#e5e7eb' : '#374151';
    const gridColor = isDark ? 'rgba(255, 255, 255, 0.1)' : 'rgba(0, 0, 0, 0.1)';

    // Daily Bookings Chart
    const bookingsCtx = document.getElementById('dailyBookingsChart').getContext('2d');
    new Chart(bookingsCtx, {
        type: 'bar',
        data: {
            labels: Object.keys(dailyBookings),
            datasets: [{
                label: 'จำนวนการจอง',
                data: Object.values(dailyBookings),
                backgroundColor: 'rgba(59, 130, 246, 0.8)',
                borderColor: 'rgb(59, 130, 246)',
                borderWidth: 1,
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
                x: {
                    grid: { color: gridColor },
                    ticks: { color: textColor }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: gridColor },
                    ticks: { color: textColor }
                }
            }
        }
    });

    // Daily Revenue Chart
    const revenueCtx = document.getElementById('dailyRevenueChart').getContext('2d');
    new Chart(revenueCtx, {
        type: 'line',
        data: {
            labels: Object.keys(dailyRevenue),
            datasets: [{
                label: 'รายได้ (฿)',
                data: Object.values(dailyRevenue),
                borderColor: 'rgb(34, 197, 94)',
                backgroundColor: 'rgba(34, 197, 94, 0.2)',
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
                x: {
                    grid: { color: gridColor },
                    ticks: { color: textColor }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: gridColor },
                    ticks: {
                        color: textColor,
                        callback: function(value) {
                            return '฿' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });

    // Status Distribution Chart
    const statusCtx = document.getElementById('statusChart').getContext('2d');
    const statusLabels = {
        'pending': 'รอดำเนินการ',
        'paid': 'ชำระแล้ว',
        'waiting_provider': 'รอผู้ให้บริการ',
        'provider_accepted': 'รับงานแล้ว',
        'provider_on_way': 'กำลังเดินทาง',
        'in_progress': 'กำลังดำเนินการ',
        'completed': 'เสร็จสิ้น',
        'cancelled': 'ยกเลิก',
    };
    const statusColors = {
        'pending': '#fbbf24',
        'paid': '#60a5fa',
        'waiting_provider': '#a78bfa',
        'provider_accepted': '#34d399',
        'provider_on_way': '#2dd4bf',
        'in_progress': '#f472b6',
        'completed': '#22c55e',
        'cancelled': '#ef4444',
    };

    new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: Object.keys(statusStats).map(k => statusLabels[k] || k),
            datasets: [{
                data: Object.values(statusStats),
                backgroundColor: Object.keys(statusStats).map(k => statusColors[k] || '#9ca3af'),
                borderWidth: 0,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { color: textColor }
                }
            }
        }
    });
});
</script>
@endpush
