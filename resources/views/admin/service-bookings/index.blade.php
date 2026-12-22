@extends('layouts.admin-royal')

@section('title', 'การจองบริการทั้งหมด')

@section('content')
<x-royal.page-header title="การจองบริการทั้งหมด" icon="fa-calendar-check" sub="ติดตามงานจองตั้งแต่ชำระเงินจนเสร็จ">
    <a href="{{ route('admin.service-bookings.analytics') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> รายงานและสถิติ</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">

<x-royal.stats :items="[
    ['label' => 'ทั้งหมด', 'value' => number_format($stats['total'] ?? 0), 'icon' => 'fa-calendar-check'],
    ['label' => 'รอช่างตอบรับ', 'value' => number_format($stats['waiting_provider'] ?? 0), 'icon' => 'fa-hourglass-half', 'tone' => 'warning'],
    ['label' => 'กำลังทำ', 'value' => number_format($stats['active'] ?? 0), 'icon' => 'fa-screwdriver-wrench', 'tone' => 'info'],
    ['label' => 'เสร็จสิ้น', 'value' => number_format($stats['completed'] ?? 0), 'icon' => 'fa-circle-check', 'tone' => 'success'],
]" />

<section class="tr-card">
    @php
        $trTabs = [['label' => 'ทั้งหมด', 'href' => route('admin.service-bookings.index'), 'active' => ! request()->filled('status'), 'count' => $stats['total'] ?? 0, 'icon' => 'fa-list']];
        foreach (['pending' => ['รอชำระเงิน', 'fa-clock'], 'waiting_provider' => ['รอช่างตอบรับ', 'fa-hourglass-half'], 'in_progress' => ['กำลังให้บริการ', 'fa-screwdriver-wrench'], 'completed' => ['เสร็จสิ้น', 'fa-circle-check'], 'cancelled' => ['ยกเลิก', 'fa-ban']] as $v => [$l, $ic]) {
            $trTabs[] = ['label' => $l, 'href' => route('admin.service-bookings.index', ['status' => $v]), 'active' => request('status') === $v, 'count' => (int) ($statusCounts[$v] ?? 0), 'icon' => $ic];
        }
    @endphp
    <x-royal.tabs label="สถานะการจอง" :items="$trTabs" />
    <x-royal.toolbar :action="route('admin.service-bookings.index')" search="search" placeholder="เลขที่จอง หรือชื่อลูกค้า">
        <select name="status" class="tr-select" aria-label="สถานะ">
            <option value="">ทุกสถานะ</option>
            @foreach(['pending' => 'รอชำระเงิน', 'paid' => 'ชำระเงินแล้ว', 'notifying_provider' => 'กำลังแจ้งเตือนผู้ให้บริการ', 'waiting_provider' => 'รอผู้ให้บริการตอบกลับ', 'provider_accepted' => 'ผู้ให้บริการรับงาน', 'provider_rejected' => 'ผู้ให้บริการปฏิเสธ', 'provider_on_way' => 'กำลังเดินทาง', 'in_progress' => 'กำลังให้บริการ', 'completed' => 'เสร็จสิ้น', 'cancelled' => 'ยกเลิก'] as $value => $text)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $text }}</option>
            @endforeach
        </select>
        <input type="date" name="date" value="{{ request('date') }}" class="tr-input" aria-label="วันที่นัดหมาย" title="วันที่นัดหมาย">
    </x-royal.toolbar>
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
</section>

{{ $bookings->links('components.royal.pagination') }}
</div>
@endsection
