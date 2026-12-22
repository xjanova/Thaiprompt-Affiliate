@extends('layouts.admin-royal')

@section('title', 'การจองบริการทั้งหมด')

@section('content')
<x-royal.page-header title="การจองบริการทั้งหมด" icon="fa-calendar-check" sub="ติดตามงานจองตั้งแต่ชำระเงินจนเสร็จ">
    <a href="{{ route('admin.service-bookings.analytics') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> รายงานและสถิติ</a>
</x-royal.page-header>

<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="ทั้งหมด" :value="number_format($stats['total'] ?? 0)" icon="fa-calendar-check" />
    <x-royal.kpi label="รอชำระเงิน" :value="number_format($stats['pending'] ?? 0)" icon="fa-clock" tone="warning" />
    <x-royal.kpi label="รอช่างตอบรับ" :value="number_format($stats['waiting_provider'] ?? 0)" icon="fa-hourglass-half" tone="warning" />
    <x-royal.kpi label="กำลังทำ" :value="number_format($stats['active'] ?? 0)" icon="fa-screwdriver-wrench" tone="info" />
    <x-royal.kpi label="เสร็จสิ้น" :value="number_format($stats['completed'] ?? 0)" icon="fa-circle-check" tone="success" />
    <x-royal.kpi label="ยกเลิก" :value="number_format($stats['cancelled'] ?? 0)" icon="fa-ban" tone="danger" />
</div>

<div class="tr-card mb-5">
    <form method="GET" class="tr-filter md:grid-cols-[minmax(0,1fr)_240px_200px_auto]">
        <div>
            <label class="tr-label" for="bk-search">ค้นหา</label>
            <input type="text" id="bk-search" name="search" value="{{ request('search') }}" class="tr-input" placeholder="เลขที่จอง หรือชื่อลูกค้า...">
        </div>
        <div>
            <label class="tr-label" for="bk-status">สถานะ</label>
            <select id="bk-status" name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach(['pending' => 'รอชำระเงิน', 'paid' => 'ชำระเงินแล้ว', 'notifying_provider' => 'กำลังแจ้งเตือนผู้ให้บริการ', 'waiting_provider' => 'รอผู้ให้บริการตอบกลับ', 'provider_accepted' => 'ผู้ให้บริการรับงาน', 'provider_rejected' => 'ผู้ให้บริการปฏิเสธ', 'provider_on_way' => 'กำลังเดินทาง', 'in_progress' => 'กำลังให้บริการ', 'completed' => 'เสร็จสิ้น', 'cancelled' => 'ยกเลิก'] as $value => $text)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $text }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="tr-label" for="bk-date">วันที่นัดหมาย</label>
            <input type="date" id="bk-date" name="date" value="{{ request('date') }}" class="tr-input">
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
    </form>
</div>

<x-royal.card flush class="overflow-hidden">
    @if($bookings->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>เลขที่</th><th>บริการ</th><th>ลูกค้า</th><th>ผู้ให้บริการ</th><th class="num">ราคา</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($bookings as $booking)
                        <tr>
                            <td data-label="เลขที่"><span class="tr-code">{{ $booking->booking_number }}</span></td>
                            <td data-label="บริการ"><b>{{ $booking->service->name ?? 'บริการถูกลบ' }}</b></td>
                            <td data-label="ลูกค้า">{{ $booking->user->name ?? '-' }}</td>
                            <td data-label="ผู้ให้บริการ">{{ $booking->provider->name ?? 'ยังไม่มี' }}</td>
                            <td class="num" data-label="ราคา">฿{{ number_format($booking->total_amount ?? 0, 2) }}</td>
                            <td data-label="สถานะ">@include('admin.service-bookings._status')</td>
                            <td class="act">
                                <a href="{{ route('admin.service-bookings.show', $booking) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-royal.empty title="ไม่มีการจอง" icon="fa-calendar-xmark" />
    @endif
</x-royal.card>

@if($bookings->hasPages())
    <div class="mt-5">{{ $bookings->links('components.royal.pagination') }}</div>
@endif
@endsection
