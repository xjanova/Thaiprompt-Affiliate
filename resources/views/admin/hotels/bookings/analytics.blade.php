@extends('layouts.admin-royal')

@section('title', 'รายงานการจองโรงแรม')

@section('content')
<x-royal.page-header title="รายงานการจองโรงแรม" icon="fa-chart-line" sub="วิเคราะห์สถิติและประสิทธิภาพการจอง" :back="route('admin.hotels.bookings.index')">
    <button type="button" class="tr-btn" onclick="window.print()"><i class="fas fa-print" aria-hidden="true"></i> พิมพ์รายงาน</button>
</x-royal.page-header>

<div class="tr-card mb-5">
    <form method="GET" action="{{ route('admin.hotels.bookings.analytics') }}" class="tr-filter md:grid-cols-[200px_200px_minmax(0,1fr)_auto]">
        <div>
            <label class="tr-label" for="ha-start">จากวันที่</label>
            <input type="date" id="ha-start" name="start_date" value="{{ $startDate->format('Y-m-d') }}" class="tr-input">
        </div>
        <div>
            <label class="tr-label" for="ha-end">ถึงวันที่</label>
            <input type="date" id="ha-end" name="end_date" value="{{ $endDate->format('Y-m-d') }}" class="tr-input">
        </div>
        <div>
            <label class="tr-label" for="ha-hotel">โรงแรม</label>
            <select id="ha-hotel" name="hotel_id" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach($hotels as $hotel)
                    <option value="{{ $hotel->id }}" @selected(request('hotel_id') == $hotel->id)>{{ $hotel->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
    </form>
</div>

<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="การจองทั้งหมด" :value="number_format($stats['total_bookings'])" icon="fa-calendar-check" />
    <x-royal.kpi label="ยืนยันแล้ว" :value="number_format($stats['confirmed_bookings'])" icon="fa-circle-check" tone="success" />
    <x-royal.kpi label="ยกเลิกแล้ว" :value="number_format($stats['cancelled_bookings'])" icon="fa-ban" tone="danger" />
    <x-royal.kpi label="รายได้รวม" :value="'฿'.number_format($stats['total_revenue'])" icon="fa-coins" tone="success" />
    <x-royal.kpi label="ยอดเฉลี่ย/การจอง" :value="'฿'.number_format($stats['average_booking_value'] ?? 0)" icon="fa-calculator" tone="info" />
</div>

<div class="grid xl:grid-cols-3 gap-5 mb-5">
    <x-royal.card title="การจองแต่ละวัน" icon="fa-chart-line" class="xl:col-span-2">
        <div class="h-72 relative"><canvas id="bookingsChart" role="img" aria-label="กราฟการจองและรายได้แต่ละวัน"></canvas></div>
    </x-royal.card>
    <x-royal.card title="สถานะการจอง" icon="fa-chart-pie">
        <div class="h-72 relative"><canvas id="statusChart" role="img" aria-label="สัดส่วนสถานะการจอง"></canvas></div>
    </x-royal.card>
</div>

<x-royal.card title="โรงแรมยอดนิยม (Top 10)" icon="fa-trophy" flush class="overflow-hidden">
    @if($topHotels->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>#</th><th>โรงแรม</th><th class="num">จำนวนการจอง</th><th class="num">รายได้</th><th class="num">ยอดเฉลี่ย</th></tr></thead>
                <tbody>
                    @foreach($topHotels as $index => $item)
                        <tr>
                            <td data-label="อันดับ">{{ $index + 1 }}</td>
                            <td data-label="โรงแรม"><span><b>{{ $item->hotel->name ?? 'โรงแรมถูกลบ' }}</b><span class="sub">{{ $item->hotel->city ?? '' }}</span></span></td>
                            <td class="num" data-label="จำนวนการจอง">{{ number_format($item->bookings) }}</td>
                            <td class="num" data-label="รายได้">฿{{ number_format($item->revenue) }}</td>
                            <td class="num" data-label="ยอดเฉลี่ย">฿{{ number_format($item->revenue / max(1, $item->bookings)) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-royal.empty title="ไม่มีข้อมูล" />
    @endif
</x-royal.card>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
<script>
(function () {
    const css = getComputedStyle(document.documentElement);
    const token = (name) => css.getPropertyValue(name).trim();
    const text = token('--tr-muted');
    const grid = token('--tr-line');
    const bookingsData = @js($bookingsByDay);

    // แกนแยกกัน: จำนวน (ซ้าย) กับรายได้หลักพันบาท (ขวา)
    new Chart(document.getElementById('bookingsChart'), {
        type: 'line',
        data: {
            labels: bookingsData.map(i => i.date),
            datasets: [
                { label: 'จำนวนการจอง', data: bookingsData.map(i => i.count), borderColor: token('--tr-chart'), backgroundColor: token('--tr-chart'), tension: 0.3, yAxisID: 'y' },
                { label: 'รายได้ (x1000)', data: bookingsData.map(i => i.revenue / 1000), borderColor: token('--tr-gold'), backgroundColor: token('--tr-gold'), tension: 0.3, yAxisID: 'y1' }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top', labels: { color: text, usePointStyle: true } } },
            scales: {
                y: { beginAtZero: true, grid: { color: grid }, ticks: { color: text, precision: 0 } },
                y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { color: text } },
                x: { grid: { display: false }, ticks: { color: text } }
            }
        }
    });

    const total = {{ (int) $stats['total_bookings'] }};
    const known = [{{ (int) $stats['confirmed_bookings'] }}, {{ (int) ($stats['pending'] ?? 0) }}, {{ (int) $stats['cancelled_bookings'] }}, {{ (int) ($stats['completed'] ?? 0) }}];
    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: ['ยืนยันแล้ว', 'รอชำระ', 'ยกเลิก', 'เช็คเอาท์/เสร็จสิ้น', 'อื่น ๆ'],
            datasets: [{
                data: [...known, Math.max(0, total - known.reduce((a, b) => a + b, 0))],
                backgroundColor: [token('--tr-success'), token('--tr-warning'), token('--tr-danger'), token('--tr-chart'), token('--tr-muted')],
                borderWidth: 0
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { color: text, usePointStyle: true } } } }
    });
})();
</script>
@endpush
