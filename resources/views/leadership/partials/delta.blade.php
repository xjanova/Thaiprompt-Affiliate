{{-- เทียบช่วงก่อน: $now $before --}}
@php $ch = \App\Services\Leadership\ZoneSales::change((float) $now, (float) $before); @endphp
@if($ch === null)
    {{ $now > 0 ? 'ช่วงก่อนยังไม่มี' : 'ยังไม่มีในช่วงนี้' }}
@elseif($ch == 0)
    เท่ากับช่วงก่อน
@else
    {{ $ch > 0 ? '▲ เพิ่ม' : '▼ ลด' }} {{ number_format(abs($ch), 1) }}% จากช่วงก่อน
@endif
