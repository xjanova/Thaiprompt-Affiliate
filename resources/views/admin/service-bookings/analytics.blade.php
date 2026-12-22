@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงานและสถิติการจองบริการ')

@section('content')
<x-royal.page-header :title="$pageTitle ?? 'รายงานและสถิติการจองบริการ'" icon="fa-chart-line" sub="วิเคราะห์ข้อมูลการจองบริการ ยอดขาย และประสิทธิภาพ" :back="route('admin.service-bookings.index')" />

<div class="tr-card mb-5">
    <form action="{{ route('admin.service-bookings.analytics') }}" method="GET" class="tr-filter md:grid-cols-[220px_220px_auto] md:justify-start">
        <div>
            <label class="tr-label" for="an-start">วันที่เริ่มต้น</label>
            <input type="date" id="an-start" name="start_date" value="{{ $startDate }}" class="tr-input">
        </div>
        <div>
            <label class="tr-label" for="an-end">วันที่สิ้นสุด</label>
            <input type="date" id="an-end" name="end_date" value="{{ $endDate }}" class="tr-input">
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-filter" aria-hidden="true"></i> กรอง</button>
    </form>
</div>

<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="จองทั้งหมด" :value="number_format($stats['total_bookings'] ?? 0)" icon="fa-calendar-check" />
    <x-royal.kpi label="รายได้รวม" :value="'฿'.number_format($stats['total_revenue'] ?? 0, 0)" icon="fa-baht-sign" tone="success" />
    <x-royal.kpi label="เสร็จสมบูรณ์" :value="number_format($stats['completed_bookings'] ?? 0)" icon="fa-circle-check" tone="success" />
    <x-royal.kpi label="ยกเลิก" :value="number_format($stats['cancelled_bookings'] ?? 0)" icon="fa-circle-xmark" tone="danger" />
    <x-royal.kpi label="คะแนนเฉลี่ย" :value="number_format($stats['average_rating'] ?? 0, 1)" icon="fa-star" />
</div>

<div class="grid xl:grid-cols-2 gap-5 mb-5">
    <x-royal.card title="การจองรายวัน" icon="fa-chart-column">
        <div class="h-64 relative"><canvas id="dailyBookingsChart" role="img" aria-label="กราฟจำนวนการจองรายวัน"></canvas></div>
    </x-royal.card>
    <x-royal.card title="รายได้รายวัน" icon="fa-chart-line">
        <div class="h-64 relative"><canvas id="dailyRevenueChart" role="img" aria-label="กราฟรายได้รายวัน"></canvas></div>
    </x-royal.card>
</div>

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <x-royal.card title="สัดส่วนตามสถานะ" icon="fa-chart-pie">
        @if(empty($statusStats))
            <x-royal.empty title="ไม่มีข้อมูล" />
        @endif
        <div class="h-64 relative {{ empty($statusStats) ? 'hidden' : '' }}"><canvas id="statusChart" role="img" aria-label="สัดส่วนการจองตามสถานะ"></canvas></div>
    </x-royal.card>

    <x-royal.card title="บริการยอดนิยม" icon="fa-trophy">
        @forelse($topServices as $item)
            <div class="flex items-center justify-between gap-3 py-2 border-b border-tr-line">
                <span class="flex items-center gap-3 min-w-0">
                    <span class="flex-none w-7 h-7 flex items-center justify-center rounded-full text-sm font-bold border {{ $loop->first ? 'border-tr-gold-line bg-tr-raised text-tr-gold-ink' : 'border-tr-border text-tr-muted' }}">{{ $loop->iteration }}</span>
                    <span class="font-medium">{{ $item->service->name ?? 'ไม่ระบุ' }}</span>
                </span>
                <span class="flex-none tr-hint">{{ number_format($item->count) }} ครั้ง</span>
            </div>
        @empty
            <x-royal.empty title="ไม่มีข้อมูล" />
        @endforelse
    </x-royal.card>

    <x-royal.card title="ผู้ให้บริการยอดนิยม" icon="fa-star">
        @forelse($topProviders as $item)
            <div class="flex items-center justify-between gap-3 py-2 border-b border-tr-line">
                <span class="flex items-center gap-3 min-w-0">
                    <span class="flex-none w-7 h-7 flex items-center justify-center rounded-full text-sm font-bold border {{ $loop->first ? 'border-tr-gold-line bg-tr-raised text-tr-gold-ink' : 'border-tr-border text-tr-muted' }}">{{ $loop->iteration }}</span>
                    <span>
                        <span class="block font-medium">{{ $item->provider->name ?? 'ไม่ระบุ' }}</span>
                        <span class="tr-hint"><i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i> {{ number_format($item->avg_rating ?? 0, 1) }}</span>
                    </span>
                </span>
                <span class="flex-none tr-hint">{{ number_format($item->count) }} งาน</span>
            </div>
        @empty
            <x-royal.empty title="ไม่มีข้อมูล" />
        @endforelse
    </x-royal.card>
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

    // สีกราฟอ่านจากโทเคนของธีม (ตามโหมดสว่าง/มืดตอนโหลดหน้า)
    const css = getComputedStyle(document.documentElement);
    const token = (name) => css.getPropertyValue(name).trim();
    const textColor = token('--tr-muted');
    const gridColor = token('--tr-line');

    // Daily Bookings Chart
    const bookingsCtx = document.getElementById('dailyBookingsChart').getContext('2d');
    new Chart(bookingsCtx, {
        type: 'bar',
        data: {
            labels: Object.keys(dailyBookings),
            datasets: [{
                label: 'จำนวนการจอง',
                data: Object.values(dailyBookings),
                backgroundColor: token('--tr-chart'),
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
                borderColor: token('--tr-success'),
                backgroundColor: token('--tr-success-soft'),
                fill: true,
                tension: 0.3,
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
        'pending': 'รอชำระเงิน',
        'paid': 'ชำระแล้ว',
        'notifying_provider': 'กำลังแจ้งผู้ให้บริการ',
        'waiting_provider': 'รอผู้ให้บริการ',
        'provider_accepted': 'รับงานแล้ว',
        'provider_rejected': 'ผู้ให้บริการปฏิเสธ',
        'provider_on_way': 'กำลังเดินทาง',
        'in_progress': 'กำลังดำเนินการ',
        'completed': 'เสร็จสิ้น',
        'cancelled': 'ยกเลิก',
    };
    const statusColors = {
        'pending': token('--tr-warning'),
        'paid': token('--tr-info'),
        'notifying_provider': token('--tr-gold-line'),
        'waiting_provider': token('--tr-gold'),
        'provider_accepted': token('--tr-chart'),
        'provider_rejected': token('--tr-field'),
        'provider_on_way': token('--tr-link'),
        'in_progress': token('--tr-primary'),
        'completed': token('--tr-success'),
        'cancelled': token('--tr-danger'),
    };

    new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: Object.keys(statusStats).map(k => statusLabels[k] || k),
            datasets: [{
                data: Object.values(statusStats),
                backgroundColor: Object.keys(statusStats).map(k => statusColors[k] || token('--tr-muted')),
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
