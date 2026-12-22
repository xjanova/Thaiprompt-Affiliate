@extends('layouts.admin-royal')

@section('title', 'จัดการการจองโรงแรม')

@section('content')
<div x-data="{ cancelUrl: '', cancelNo: '' }">
    <x-royal.page-header title="จัดการการจองโรงแรม" icon="fa-calendar-check" sub="ระบบจัดการการจองและห้องพัก">
        <a href="{{ route('admin.hotels.bookings.calendar') }}" class="tr-btn"><i class="fas fa-calendar-days" aria-hidden="true"></i> ปฏิทิน</a>
        <a href="{{ route('admin.hotels.bookings.analytics') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> รายงาน</a>
        <a href="{{ route('admin.hotels.bookings.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> จองแบบ Manual</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    <x-royal.stats :items="[
        ['label' => 'การจองทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-calendar-check'],
        ['label' => 'รอชำระเงิน', 'value' => number_format($stats['pending']), 'icon' => 'fa-clock', 'tone' => 'warning'],
        ['label' => 'ยืนยันแล้ว', 'value' => number_format($stats['confirmed']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'รายได้รวม', 'value' => '฿'.number_format($stats['total_revenue']), 'icon' => 'fa-coins', 'tone' => 'info'],
    ]" />

    <section class="tr-card">
        @php
            $trTabs = [['label' => 'ทั้งหมด', 'href' => route('admin.hotels.bookings.index'), 'active' => in_array(request('status'), [null, '', 'all'], true), 'count' => $stats['total'], 'icon' => 'fa-list']];
            foreach (['pending' => ['รอชำระเงิน', 'fa-clock'], 'confirmed' => ['ยืนยันแล้ว', 'fa-circle-check'], 'checked_in' => ['เช็คอินแล้ว', 'fa-door-open'], 'checked_out' => ['เช็คเอาท์แล้ว', 'fa-door-closed'], 'completed' => ['เสร็จสิ้น', 'fa-flag-checkered'], 'cancelled' => ['ยกเลิกแล้ว', 'fa-ban']] as $v => [$l, $ic]) {
                $trTabs[] = ['label' => $l, 'href' => route('admin.hotels.bookings.index', ['status' => $v]), 'active' => request('status') === $v, 'count' => (int) ($statusCounts[$v] ?? 0), 'icon' => $ic];
            }
        @endphp
        <x-royal.tabs label="สถานะการจอง" :items="$trTabs" />
        <x-royal.toolbar :action="route('admin.hotels.bookings.index')" search="search" placeholder="เลขที่จอง หรือชื่อผู้จอง" :keep="['status', 'payment_status']">
            <select name="hotel_id" class="tr-select" aria-label="โรงแรม">
                <option value="">โรงแรมทั้งหมด</option>
                @foreach($hotels as $hotel)
                    <option value="{{ $hotel->id }}" @selected(request('hotel_id') == $hotel->id)>{{ $hotel->name }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input" aria-label="เช็คอินตั้งแต่" title="เช็คอินตั้งแต่">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input" aria-label="เช็คเอาท์ถึง" title="เช็คเอาท์ถึง">
        </x-royal.toolbar>
        @if($bookings->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>เลขที่จอง</th><th>โรงแรม</th><th>ผู้จอง</th><th>เช็คอิน / เช็คเอาท์</th><th class="num">คืน</th><th class="num">ยอดเงิน</th><th>สถานะ</th><th>ชำระเงิน</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($bookings as $booking)
                            <tr>
                                <td data-label="เลขที่จอง"><span><span class="tr-code">{{ $booking->booking_number }}</span><span class="sub">{{ $booking->created_at->format('d/m/Y H:i') }}</span></span></td>
                                <td data-label="โรงแรม"><span><b>{{ $booking->hotel->name ?? '-' }}</b><span class="sub">{{ $booking->roomType->name ?? '-' }}</span></span></td>
                                <td data-label="ผู้จอง"><span>{{ $booking->guest_name }}<span class="sub">{{ $booking->guest_email }}</span></span></td>
                                <td data-label="เช็คอิน / เช็คเอาท์"><span>{{ $booking->check_in_date->format('d/m/Y') }}<span class="sub">ถึง {{ $booking->check_out_date->format('d/m/Y') }}</span></span></td>
                                <td class="num" data-label="คืน">{{ $booking->number_of_nights }}</td>
                                <td class="num" data-label="ยอดเงิน">฿{{ number_format($booking->total_amount) }}</td>
                                <td data-label="สถานะ">@include('admin.hotels.bookings._status')</td>
                                <td data-label="ชำระเงิน">@include('admin.hotels.bookings._payment')</td>
                                <td class="act">
                                    <a href="{{ route('admin.hotels.bookings.show', $booking->id) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                    @include('admin.hotels.bookings._actions')
                                    @if(in_array($booking->status, ['pending', 'confirmed']))
                                        <button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ยกเลิก" aria-label="ยกเลิก"
                                                @click="cancelUrl = @js(route('admin.hotels.bookings.cancel', $booking->id)); cancelNo = @js($booking->booking_number); $refs.cancelModal.showModal()"><i class="fas fa-ban" aria-hidden="true"></i></button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ไม่พบข้อมูลการจอง" icon="fa-calendar-xmark">
                <a href="{{ route('admin.hotels.bookings.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> จองแบบ Manual</a>
            </x-royal.empty>
        @endif
    </section>

    {{ $bookings->links('components.royal.pagination') }}

    @include('admin.hotels.bookings._cancel')
</div>
</div>
@endsection
