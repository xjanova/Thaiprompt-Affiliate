{{--
 | ป้ายสถานะ: ไอคอน + ข้อความไทย (ไม่ใช้สีอย่างเดียว)
 | <x-royal.status :value="$w->status" />  ·  เปลี่ยนข้อความ: label="..."  ·  กำหนดเอง: tone="info" icon="fa-..." label="..."
 --}}
@props(['value' => null, 'label' => null, 'tone' => null, 'icon' => null])
@php
    $trMap = [
        'pending'    => ['warning', 'fa-clock', 'รอดำเนินการ'],
        'reviewing'  => ['info', 'fa-magnifying-glass', 'กำลังตรวจสอบ'],
        'processing' => ['info', 'fa-spinner', 'กำลังดำเนินการ'],
        'approved'   => ['info', 'fa-circle-check', 'อนุมัติแล้ว'],
        'verified'   => ['success', 'fa-circle-check', 'ยืนยันแล้ว'],
        'paid'       => ['success', 'fa-money-bill-transfer', 'จ่ายเงินแล้ว'],
        'completed'  => ['success', 'fa-circle-check', 'สำเร็จ'],
        'success'    => ['success', 'fa-circle-check', 'สำเร็จ'],
        'active'     => ['success', 'fa-circle-check', 'ใช้งาน'],
        'open'       => ['warning', 'fa-envelope-open', 'เปิดอยู่'],
        'closed'     => ['neutral', 'fa-circle-check', 'ปิดแล้ว'],
        'resolved'   => ['success', 'fa-circle-check', 'แก้ไขแล้ว'],
        'inactive'   => ['neutral', 'fa-circle-minus', 'ปิดใช้งาน'],
        'rejected'   => ['danger', 'fa-circle-xmark', 'ปฏิเสธ'],
        'failed'     => ['danger', 'fa-triangle-exclamation', 'ไม่สำเร็จ'],
        'cancelled'  => ['neutral', 'fa-ban', 'ยกเลิก'],
        'expired'    => ['neutral', 'fa-hourglass-end', 'หมดอายุ'],
        'suspended'  => ['danger', 'fa-ban', 'ระงับ'],
        'locked'     => ['danger', 'fa-lock', 'ล็อก'],
    ];
    $trHit = $trMap[strtolower((string) $value)] ?? ['neutral', 'fa-circle', (string) $value];
    $trTone = $tone ?: $trHit[0];
@endphp
<span {{ $attributes->merge(['class' => 'tr-pill'.($trTone !== 'neutral' ? " is-{$trTone}" : '')]) }}><i class="fas {{ $icon ?: $trHit[1] }}" aria-hidden="true"></i>{{ $label ?? $trHit[2] }}</span>
