{{-- เครื่องหมายตามทิศทางเงิน: ประเภทที่ไม่ชัด (ปรับยอด/คืนเงิน) ดูจากยอดก่อน-หลัง --}}
@php
    $trIn = in_array($tx->type, ['income', 'transfer_in'], true)
        || (! in_array($tx->type, ['expense', 'transfer_out'], true) && (float) $tx->balance_after >= (float) $tx->balance_before);
@endphp
<b class="{{ $trIn ? 'text-tr-success' : 'text-tr-danger' }}">{{ $trIn ? '+' : '-' }}฿{{ number_format(abs($tx->amount), 2) }}</b>
