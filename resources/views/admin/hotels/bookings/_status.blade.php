{{-- ป้ายสถานะการจองโรงแรม (ใช้ $booking) --}}
@php
    [$hbTone, $hbIcon, $hbLabel] = [
        'pending' => ['warning', 'fa-clock', 'รอชำระเงิน'],
        'confirmed' => ['success', 'fa-circle-check', 'ยืนยันแล้ว'],
        'checked_in' => ['info', 'fa-door-open', 'เช็คอินแล้ว'],
        'checked_out' => ['info', 'fa-door-closed', 'เช็คเอาท์แล้ว'],
        'cancelled' => ['danger', 'fa-ban', 'ยกเลิกแล้ว'],
        'completed' => ['success', 'fa-flag-checkered', 'เสร็จสิ้น'],
        'no_show' => ['danger', 'fa-user-slash', 'ไม่มาเข้าพัก'],
    ][$booking->status] ?? ['neutral', 'fa-circle', $booking->status];
@endphp
<x-royal.status :tone="$hbTone" :icon="$hbIcon" :label="$hbLabel" />
