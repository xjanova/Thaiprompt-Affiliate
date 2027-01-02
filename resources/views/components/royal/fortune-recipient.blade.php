{{--
 | ผู้รับค่าแนะนำดูดวงในตาราง — ยอดที่เข้ากระเป๋ากลางขึ้นป้าย + เหตุผล แยกจากผู้แนะนำจริงให้เห็นทันที
 | <x-royal.fortune-recipient :commission="$c" />
 --}}
@props(['commission'])
<span>
    @if($commission->central_reason)
        <span class="tr-pill is-info"><i class="fas fa-building-columns" aria-hidden="true"></i>{{ $commission->recipient_name }}</span>
        <span class="sub">{{ $commission->central_reason }}</span>
    @else
        {{ Str::limit($commission->recipient_name, 24) }}
    @endif
    <span class="sub">{{ Str::limit($commission->user?->email ?? '', 28) }}</span>
</span>
