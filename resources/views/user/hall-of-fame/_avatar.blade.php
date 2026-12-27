{{-- รูปสมาชิกบนทำเนียบ: รูปเสียหรือไม่มีรูป = เห็นอักษรแรกของชื่อ · $frame 1-3 = กรอบทอง/เงิน/ทองแดง --}}
@php $frame = $frame ?? null; @endphp
<span class="hof-av {{ $frame ? 'hof-av--frame' : '' }}" aria-hidden="true">
    <span class="hof-av__in">{{ mb_substr((string) $row['name'], 0, 1) }}@if($row['avatar'])<img src="{{ $row['avatar'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
    @if($frame)<img class="hof-av__frame" src="{{ asset('images/hall-of-fame/frame-'.$frame.'.webp') }}" alt="" width="400" height="400">@endif
</span>
