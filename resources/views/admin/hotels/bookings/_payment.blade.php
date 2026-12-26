{{-- ป้ายสถานะการชำระเงินของการจองโรงแรม (ใช้ $booking) --}}
@php
    [$payTone, $payLabel] = [
        'paid' => ['success', 'ชำระแล้ว'],
        'pending' => ['warning', 'รอชำระ'],
        'failed' => ['danger', 'ล้มเหลว'],
        'refunded' => ['info', 'คืนเงินแล้ว'],
    ][$booking->payment_status] ?? ['neutral', $booking->payment_status];
@endphp
<x-royal.status :tone="$payTone" :label="$payLabel" />
