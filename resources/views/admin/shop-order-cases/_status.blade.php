{{-- ป้ายสถานะเรื่องร้านปฏิเสธออเดอร์ — ตัวแปร: $case --}}
@php
    [$socTone, $socIcon] = [
        'waiting_reason' => ['info', 'fa-hourglass-half'],
        'open' => ['warning', 'fa-clock'],
        'accepted_reason' => ['success', 'fa-circle-check'],
        'warned' => ['warning', 'fa-triangle-exclamation'],
        'penalized' => ['danger', 'fa-star-half-stroke'],
        'voided' => ['neutral', 'fa-rotate-left'],
    ][$case->status] ?? ['neutral', 'fa-circle-info'];
@endphp
<x-royal.status :tone="$socTone" :icon="$socIcon" :label="$case->statusLabel().($case->penalty_stars ? ' ('.$case->penalty_stars.' ดาว)' : '')" />
