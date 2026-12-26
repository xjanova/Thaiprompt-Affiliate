{{-- ยอดเงิน: ชำระ = หัก, เติม/คืน = เพิ่ม, อื่นๆ ไม่ใส่เครื่องหมาย --}}
@if($tx->type === 'payment')<b class="text-tr-danger">-฿{{ number_format($tx->amount, 2) }}</b>
@elseif(in_array($tx->type, ['topup', 'refund']))<b class="text-tr-success">+฿{{ number_format($tx->amount, 2) }}</b>
@else<b>฿{{ number_format($tx->amount, 2) }}</b>@endif
