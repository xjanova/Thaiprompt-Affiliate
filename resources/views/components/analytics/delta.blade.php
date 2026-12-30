{{-- เทียบช่วงก่อน · change = เปอร์เซ็นต์ (null = ไม่มียอดให้เทียบ) · upIsGood = เพิ่มขึ้นคือดี --}}
@props(['change' => null, 'upIsGood' => true, 'previous' => null])
@if($change === null)
    <span class="an-delta"><small>{{ $previous === null ? 'ไม่มีข้อมูลให้เทียบ' : 'ช่วงก่อนยังไม่มียอด' }}</small></span>
@elseif(abs($change) < 0.5)
    <span class="an-delta"><i class="fas fa-equals" aria-hidden="true"></i>เท่าเดิม</span>
@else
    <span class="an-delta {{ ($change > 0) === $upIsGood ? 'is-good' : 'is-bad' }}"><i class="fas {{ $change > 0 ? 'fa-arrow-up' : 'fa-arrow-down' }}" aria-hidden="true"></i>{{ $change > 0 ? 'เพิ่ม' : 'ลด' }} {{ abs($change) > 999 ? 'กว่า 999' : number_format(abs($change), abs($change) < 10 ? 1 : 0) }}%</span>
@endif
