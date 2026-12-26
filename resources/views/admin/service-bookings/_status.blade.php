{{-- ป้ายสถานะการจองบริการ (ใช้ $booking) --}}
@php
    [$bkTone, $bkIcon] = match ($booking->status) {
        'pending', 'waiting_provider', 'notifying_provider' => ['warning', 'fa-clock'],
        'paid', 'provider_accepted', 'provider_on_way', 'in_progress' => ['info', 'fa-spinner'],
        'completed' => ['success', 'fa-circle-check'],
        'provider_rejected' => ['danger', 'fa-circle-xmark'],
        default => ['neutral', 'fa-ban'],
    };
@endphp
<x-royal.status :tone="$bkTone" :icon="$bkIcon" :label="$booking->status_text" />
