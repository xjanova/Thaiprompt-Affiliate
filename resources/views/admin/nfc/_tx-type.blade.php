{{-- ป้ายประเภทธุรกรรม NFC --}}
@php
    $t = ['payment' => ['info', 'fa-cart-shopping'], 'topup' => ['success', 'fa-circle-plus'], 'refund' => ['warning', 'fa-rotate-left'],
          'transfer' => ['neutral', 'fa-right-left'], 'verification' => ['neutral', 'fa-shield-halved']][$tx->type] ?? ['neutral', 'fa-circle'];
@endphp
<x-royal.status :value="$tx->type" :tone="$t[0]" :icon="$t[1]" :label="$tx->type_label" />
