{{-- ป้ายสถานะธุรกรรม NFC --}}
@php
    $s = ['completed' => ['success', 'fa-circle-check'], 'pending' => ['warning', 'fa-clock'], 'processing' => ['info', 'fa-rotate'],
          'failed' => ['danger', 'fa-circle-xmark'], 'cancelled' => ['neutral', 'fa-ban'], 'refunded' => ['neutral', 'fa-rotate-left']][$tx->status] ?? ['neutral', 'fa-circle'];
@endphp
<x-royal.status :value="$tx->status" :tone="$s[0]" :icon="$s[1]" :label="$tx->status_label" />
