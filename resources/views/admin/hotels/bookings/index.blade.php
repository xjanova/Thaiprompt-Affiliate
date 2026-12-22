@extends('layouts.admin-royal')

@section('title', 'จัดการการจองโรงแรม')

@section('content')
<div x-data="{ cancelUrl: '', cancelNo: '' }">
    <x-royal.page-header title="จัดการการจองโรงแรม" icon="fa-calendar-check" sub="ระบบจัดการการจองและห้องพัก">
        <a href="{{ route('admin.hotels.bookings.calendar') }}" class="tr-btn"><i class="fas fa-calendar-days" aria-hidden="true"></i> ปฏิทิน</a>
        <a href="{{ route('admin.hotels.bookings.analytics') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> รายงาน</a>
        <a href="{{ route('admin.hotels.bookings.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> จองแบบ Manual</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-5">
        <x-royal.kpi label="การจองทั้งหมด" :value="number_format($stats['total'])" icon="fa-calendar-check" />
        <x-royal.kpi label="รอชำระเงิน" :value="number_format($stats['pending'])" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="ยืนยันแล้ว" :value="number_format($stats['confirmed'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="รายได้รวม" :value="'฿'.number_format($stats['total_revenue'])" icon="fa-coins" tone="info" />
    </div>

    <div class="tr-card mb-5">
        <form method="GET" action="{{ route('admin.hotels.bookings.index') }}" class="tr-filter md:grid-cols-3 xl:grid-cols-[minmax(0,1fr)_180px_240px_170px_170px_auto]">
            <div>
                <label class="tr-label" for="hb-search">ค้นหา</label>
                <input type="text" id="hb-search" name="search" value="{{ request('search') }}" placeholder="ค้นหาเลขที่จอง, ชื่อผู้จอง..." class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="hb-status">สถานะ</label>
                <select id="hb-status" name="status" class="tr-select">
                    <option value="all">สถานะทั้งหมด</option>
                    @foreach(['pending' => 'รอชำระเงิน', 'confirmed' => 'ยืนยันแล้ว', 'checked_in' => 'เช็คอินแล้ว', 'checked_out' => 'เช็คเอาท์แล้ว', 'cancelled' => 'ยกเลิกแล้ว', 'completed' => 'เสร็จสิ้น'] as $value => $text)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="hb-hotel">โรงแรม</label>
                <select id="hb-hotel" name="hotel_id" class="tr-select">
                    <option value="">โรงแรมทั้งหมด</option>
                    @foreach($hotels as $hotel)
                        <option value="{{ $hotel->id }}" @selected(request('hotel_id') == $hotel->id)>{{ $hotel->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="hb-from">เช็คอินตั้งแต่</label>
                <input type="date" id="hb-from" name="date_from" value="{{ request('date_from') }}" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="hb-to">เช็คเอาท์ถึง</label>
                <input type="date" id="hb-to" name="date_to" value="{{ request('date_to') }}" class="tr-input">
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>
    </div>

    <x-royal.card title="รายการจอง" icon="fa-list" flush class="overflow-hidden">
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
            <x-royal.empty title="ไม่พบข้อมูลการจอง" icon="fa-calendar-xmark" />
        @endif
    </x-royal.card>

    @if($bookings->hasPages())
        <div class="mt-5">{{ $bookings->links('components.royal.pagination') }}</div>
    @endif

    @include('admin.hotels.bookings._cancel')
</div>
@endsection
