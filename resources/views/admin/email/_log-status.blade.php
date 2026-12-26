{{-- ป้ายสถานะอีเมล (ค่าตาม enum email_logs.status) · ต้องส่ง $status --}}
@php
    $mailStatus = [
        'pending' => ['warning', 'fa-clock', 'รอส่ง'],
        'sent' => ['success', 'fa-paper-plane', 'ส่งแล้ว'],
        'failed' => ['danger', 'fa-triangle-exclamation', 'ล้มเหลว'],
        'bounced' => ['warning', 'fa-reply', 'ตีกลับ'],
        'complained' => ['danger', 'fa-flag', 'ถูกร้องเรียน'],
        'opened' => ['info', 'fa-envelope-open', 'เปิดอ่านแล้ว'],
        'clicked' => ['info', 'fa-arrow-pointer', 'คลิกลิงก์แล้ว'],
    ];
    [$mailTone, $mailIcon, $mailLabel] = $mailStatus[$status] ?? ['neutral', 'fa-circle', $status];
@endphp
<x-royal.status :value="$status" :tone="$mailTone" :icon="$mailIcon" :label="$mailLabel" />
