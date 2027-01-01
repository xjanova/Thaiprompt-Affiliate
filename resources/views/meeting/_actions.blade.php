{{-- ปุ่มของห้องหนึ่งห้อง ($room, $available, $main = ปุ่มเข้าห้องแบบใหญ่) ต้องอยู่ใน x-data="mtgRoom" --}}
@if ($available)
    <a href="{{ route('meeting.show', $room) }}" class="{{ $main ? 'nvm-btn nvm-btn--gold' : 'mtg-act' }}">เข้าห้อง</a>
    <button type="button" class="mtg-act" :class="copied && 'is-on'" @click="copy({{ Js::from($say($room)) }})">@include('meeting._icon', ['name' => 'link'])<span x-text="copied ? 'คัดลอกแล้ว' : '{{ $main ? 'คัดลอกลิงก์เชิญ' : 'คัดลอกลิงก์' }}'">{{ $main ? 'คัดลอกลิงก์เชิญ' : 'คัดลอกลิงก์' }}</span></button>
    <a href="https://line.me/R/msg/text/?{{ rawurlencode($say($room)) }}" target="_blank" rel="noopener" class="mtg-act mtg-act--line">@include('meeting._icon', ['name' => 'send']){{ $main ? 'ส่งใน LINE' : 'LINE' }}</a>
    <button type="button" class="mtg-act" :aria-expanded="team" @click="team = !team">@include('meeting._icon', ['name' => 'people'])เชิญทีม</button>
@endif
<form method="POST" action="{{ route('meeting.end', $room) }}">@csrf
    <button class="mtg-act mtg-act--bad" data-ask="ปิดห้องนี้ไหม" data-ask-text="{{ $room->title }} จะจบทันที ทุกคนในห้องจะออก และลิงก์เดิมใช้ไม่ได้อีก" data-ask-ok="ปิดห้อง">{{ $room->isClosing() ? 'ลองปิดห้องอีกครั้ง' : 'ปิดห้อง' }}</button>
</form>
