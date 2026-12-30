@extends('layouts.hotel-admin')

@section('title', 'การจอง '.$booking->booking_number)
@section('page-title', 'การจอง '.$booking->booking_number)

@php
    [$label, $tone] = \App\Services\Analytics\HotelAnalytics::STATUSES[$booking->status];
    $day = fn ($at) => $at->locale('th')->isoFormat('dddd D MMMM').' '.($at->year + 543);
    $stay = [
        'ห้อง' => ($booking->roomType->name ?? 'ไม่พบแบบห้อง').' จำนวน '.$booking->number_of_rooms.' ห้อง',
        'เช็กอิน' => $day($booking->check_in_date),
        'เช็กเอาต์' => $day($booking->check_out_date).' ('.$booking->number_of_nights.' คืน)',
        'ผู้เข้าพัก' => 'ผู้ใหญ่ '.$booking->number_of_adults.' เด็ก '.$booking->number_of_children,
        'คำขอพิเศษ' => $booking->special_requests ?: 'ไม่มี',
    ] + ($booking->status === 'cancelled' ? ['เหตุผลที่ยกเลิก' => $booking->cancellation_reason ?: 'ไม่ได้ระบุ'] : []);
    $net = $booking->hotel_net_amount ?? $booking->subtotal - $booking->discount_amount - $booking->platform_gp_amount;
@endphp

@section('content')
<div class="hotel-page an-page">
    <a class="an-link" href="{{ route('hotel-admin.bookings.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>การจองทั้งหมด</a>
    <div class="an-two">
        <section class="an-card">
            <div class="an-card-h"><h2>{{ $booking->guest_name }} <span class="an-tag {{ $tone }}">{{ $label }}</span></h2><p>จองเมื่อ {{ $day($booking->created_at) }}</p></div>
            @foreach($stay as $name => $value)
                <div class="an-sum"><span>{{ $name }}</span><strong style="text-align:right; overflow-wrap:anywhere;">{{ $value }}</strong></div>
            @endforeach
            <div class="an-sum"><span>ติดต่อ</span><span style="text-align:right"><a class="an-link" href="tel:{{ $booking->guest_phone }}">{{ $booking->guest_phone }}</a><br><a class="an-link" href="mailto:{{ $booking->guest_email }}" style="overflow-wrap:anywhere">{{ $booking->guest_email }}</a></span></div>
        </section>
        <section class="an-card">
            <div class="an-card-h"><h2>เงินของการจองนี้</h2><p>{{ $booking->payment_status === 'paid' ? 'ลูกค้าจ่ายแล้ว'.($booking->payment_date ? 'เมื่อ '.$day($booking->payment_date) : '') : ($booking->payment_status === 'refunded' ? 'คืนเงินแล้ว' : 'ลูกค้ายังไม่จ่าย') }}</p></div>
            <div class="an-sum"><span>ลูกค้าจ่ายทั้งหมด</span><b>฿{{ number_format($booking->total_amount, 2) }}</b></div>
            <div class="an-sum"><span>ภาษีมูลค่าเพิ่ม</span><b>฿{{ number_format($booking->tax_amount, 2) }}</b></div>
            <div class="an-sum"><span>GP ของแพลตฟอร์ม</span><b>฿{{ number_format($booking->platform_gp_amount, 2) }}</b></div>
            @if($booking->refund_amount > 0)<div class="an-sum"><span>คืนลูกค้า</span><b>฿{{ number_format($booking->refund_amount, 2) }}</b></div>@endif
            <div class="an-sum"><span>ส่วนของโรงแรม</span><b>฿{{ number_format($net, 2) }}</b></div>
            <div class="an-foot" style="padding-top:12px">การยืนยันหรือยกเลิกการจองทำโดยผู้ดูแลแพลตฟอร์ม</div>
        </section>
    </div>
</div>
@endsection
