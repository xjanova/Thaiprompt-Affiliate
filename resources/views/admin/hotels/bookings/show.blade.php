@extends('layouts.admin-royal')

@section('title', 'รายละเอียดการจอง #' . $booking->booking_number)

@section('content')
@php($hotel = $booking->roomType->hotel ?? $booking->hotel)
<div x-data="{ cancelUrl: @js(route('admin.hotels.bookings.cancel', $booking->id)), cancelNo: @js($booking->booking_number) }">
    <x-royal.page-header :title="'การจอง #'.$booking->booking_number" icon="fa-calendar-check" sub="รายละเอียดการจองโรงแรม" :back="route('admin.hotels.bookings.index')">
        @include('admin.hotels.bookings._status')
        @include('admin.hotels.bookings._payment')
    </x-royal.page-header>

    <div class="grid xl:grid-cols-3 gap-5 items-start">
        <div class="xl:col-span-2 grid gap-5 min-w-0">
            <x-royal.card title="รายละเอียดการจอง" icon="fa-hotel">
                <div class="grid md:grid-cols-2 gap-x-8">
                    <dl class="tr-dl">
                        <div><dt>โรงแรม</dt><dd>@if($hotel)<a href="{{ route('admin.hotels.show', $hotel->id) }}" class="tr-link">{{ $hotel->name }}</a>@else - @endif</dd></div>
                        <div><dt>ประเภทห้อง</dt><dd>{{ $booking->roomType->name ?? '-' }}</dd></div>
                        <div><dt>จำนวนห้อง</dt><dd>{{ $booking->number_of_rooms }} ห้อง</dd></div>
                    </dl>
                    <dl class="tr-dl">
                        <div><dt>เช็คอิน</dt><dd>{{ $booking->check_in_date->format('d/m/Y') }}</dd></div>
                        <div><dt>เช็คเอาท์</dt><dd>{{ $booking->check_out_date->format('d/m/Y') }}</dd></div>
                        <div><dt>จำนวนคืน</dt><dd>{{ $booking->number_of_nights }} คืน</dd></div>
                    </dl>
                </div>
            </x-royal.card>

            <div class="grid md:grid-cols-2 gap-5 items-start">
                <x-royal.card title="ผู้จอง" icon="fa-user">
                    <dl class="tr-dl">
                        <div><dt>ชื่อ</dt><dd>{{ $booking->user->name ?? '-' }}</dd></div>
                        <div><dt>อีเมล</dt><dd class="break-all">{{ $booking->user->email ?? '-' }}</dd></div>
                        <div><dt>โทรศัพท์</dt><dd>{{ $booking->user->phone ?? '-' }}</dd></div>
                    </dl>
                </x-royal.card>
                <x-royal.card title="ผู้เข้าพัก" icon="fa-users">
                    <dl class="tr-dl">
                        <div><dt>ชื่อ</dt><dd>{{ $booking->guest_name }}</dd></div>
                        <div><dt>อีเมล</dt><dd class="break-all">{{ $booking->guest_email }}</dd></div>
                        <div><dt>โทรศัพท์</dt><dd>{{ $booking->guest_phone }}</dd></div>
                        <div><dt>ผู้ใหญ่ / เด็ก</dt><dd>{{ $booking->number_of_adults }} / {{ $booking->number_of_children ?? 0 }}</dd></div>
                    </dl>
                </x-royal.card>
            </div>

            @if($booking->special_requests)
                <div class="tr-alert is-info"><i class="fas fa-comment" aria-hidden="true"></i><div><strong>คำขอพิเศษ</strong><p class="m-0 whitespace-pre-line">{{ $booking->special_requests }}</p></div></div>
            @endif
            @if($booking->status === 'cancelled' && $booking->cancellation_reason)
                <div class="tr-alert is-danger"><i class="fas fa-ban" aria-hidden="true"></i><div><strong>เหตุผลที่ยกเลิก</strong><p class="m-0">{{ $booking->cancellation_reason }}</p></div></div>
            @endif

            <x-royal.card title="ข้อมูลการชำระเงิน" icon="fa-receipt">
                <dl class="tr-dl mb-3">
                    <div><dt>ค่าห้องพัก</dt><dd class="tr-num">฿{{ number_format($booking->subtotal ?? 0, 2) }}</dd></div>
                    <div><dt>ภาษี</dt><dd class="tr-num">฿{{ number_format($booking->tax_amount ?? 0, 2) }}</dd></div>
                    @if((float) $booking->service_charge > 0)
                        <div><dt>ค่าบริการ (รายการเดิม)</dt><dd class="tr-num">฿{{ number_format($booking->service_charge, 2) }}</dd></div>
                    @endif
                    @if($booking->platform_gp_amount !== null)
                        {{-- แอดมินเห็นเท่านั้น: GP ที่บวกในราคาห้อง + เงินที่โรงแรมได้ (แขกไม่เห็นตัวเลขนี้) --}}
                        <div><dt>GP แพลตฟอร์ม {{ rtrim(rtrim(number_format((float) $booking->platform_gp_rate, 2), '0'), '.') }}% (อยู่ในราคาห้อง)</dt><dd class="tr-num">฿{{ number_format($booking->platform_gp_amount, 2) }}</dd></div>
                        <div><dt>โรงแรมได้รับ</dt><dd class="tr-num">฿{{ number_format($booking->hotel_net_amount, 2) }}</dd></div>
                    @endif
                    @if($booking->discount_amount > 0)
                        <div><dt>ส่วนลด</dt><dd class="tr-num text-tr-danger">-฿{{ number_format($booking->discount_amount, 2) }}</dd></div>
                    @endif
                    @if((float) $booking->refund_amount > 0)
                        <div><dt>ยอดคืนเงินที่บันทึกไว้</dt><dd class="tr-num">฿{{ number_format($booking->refund_amount, 2) }}</dd></div>
                    @endif
                </dl>
                <div class="tr-total"><span class="tr-hint">ยอดรวมทั้งสิ้น</span><b>฿{{ number_format($booking->total_amount, 2) }}</b></div>
                @if($booking->payment_status == 'paid')
                    <p class="tr-hint mt-3 mb-0">
                        @if($booking->payment_transaction_id)Transaction #{{ $booking->payment_transaction_id }} · @endif
                        ชำระเมื่อ: {{ $booking->payment_date?->format('d/m/Y H:i') ?? '-' }}
                    </p>
                @endif
            </x-royal.card>

            @if($booking->mlmMember)
                <x-royal.card title="ข้อมูลสมาชิกสายงาน" icon="fa-sitemap">
                    <dl class="tr-dl">
                        <div><dt>สมาชิกสายงาน</dt><dd>{{ $booking->mlmMember->user->name ?? 'N/A' }}</dd></div>
                        <div><dt>ค่าคอมมิชชั่น</dt><dd class="tr-num">฿{{ number_format($booking->commission_amount, 2) }}</dd></div>
                    </dl>
                </x-royal.card>
            @endif
        </div>

        <div class="grid gap-5 min-w-0">
            <x-royal.card title="สถานะ" icon="fa-circle-info">
                <dl class="tr-dl">
                    <div><dt>สถานะการจอง</dt><dd>@include('admin.hotels.bookings._status')</dd></div>
                    <div><dt>สถานะการชำระเงิน</dt><dd>@include('admin.hotels.bookings._payment')</dd></div>
                    <div><dt>สร้างเมื่อ</dt><dd>{{ $booking->created_at->format('d/m/Y H:i') }}</dd></div>
                </dl>
            </x-royal.card>

            @if(in_array($booking->status, ['pending', 'confirmed', 'checked_in', 'checked_out']))
                <x-royal.card title="การจัดการ" icon="fa-gears">
                    <div class="grid gap-3">
                        @include('admin.hotels.bookings._actions', ['btnClass' => 'tr-btn-primary tr-btn-block', 'withText' => true])
                        @if($booking->status == 'checked_out')
                            <form method="POST" action="{{ route('admin.hotels.bookings.update-status', $booking->id) }}" data-confirm="คุณต้องการเปลี่ยนสถานะ?" data-once>
                                @csrf
                                <input type="hidden" name="status" value="completed">
                                <button type="submit" class="tr-btn tr-btn-success tr-btn-block">ทำรายการสำเร็จ</button>
                            </form>
                        @endif
                        @if(in_array($booking->status, ['pending', 'confirmed']))
                            <button type="button" class="tr-btn tr-btn-danger-outline tr-btn-block" @click="$refs.cancelModal.showModal()"><i class="fas fa-ban" aria-hidden="true"></i> ยกเลิกการจอง</button>
                        @endif
                    </div>
                </x-royal.card>
            @endif
        </div>
    </div>

    @include('admin.hotels.bookings._cancel')
</div>
@endsection
