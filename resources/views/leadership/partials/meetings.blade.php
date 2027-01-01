{{-- ห้องประชุมที่กำลังจะถึง: $meetings · $canInvite (CEO เชิญผู้จัดการเขตทั้งทีม) · $canHost --}}
<section class="nvm-card ld-box" data-tour="network.leadership.meetings">
    <div class="nvm-sec-h"><h2>ห้องประชุม</h2><a href="{{ route('meeting.calendar') }}">ปฏิทิน<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a></div>
    @if($meetings->isEmpty())
        <p class="ld-none">ยังไม่มีนัดประชุม</p>
    @else
        <ul class="ld-list">
            @foreach($meetings as $room)
                @php $own = (int) $room->host_id === (int) auth()->id(); @endphp
                <li>
                    <div class="ld-row {{ $room->status === 'live' ? 'is-ok' : '' }}">
                        <span class="ld-row__ic"><svg class="nvm-ico"><use href="#nvm-i-camera"/></svg></span>
                        <span class="ld-row__t"><b>{{ $room->title }}</b>
                            <small>{{ $room->status === 'live' ? 'กำลังประชุม' : ($room->starts_at ? \App\Services\ZoneReportService::thaiDate($room->starts_at).' เวลา '.$room->starts_at->format('H:i').' น.' : 'เปิดห้องไว้แล้ว เข้าได้เลย') }} · {{ $own ? 'คุณเป็นผู้จัด' : 'จัดโดย '.($room->host?->name ?? 'สมาชิก') }}</small></span>
                        <a class="nvm-btn nvm-btn--line" href="{{ route('meeting.show', $room) }}">เข้าห้อง</a>
                    </div>
                    @if($own && ! empty($canInvite))
                        <form method="POST" action="{{ route('user.ceo.meetings.invite', $room) }}" x-data="{ busy: false }" @submit="busy = true" class="ld-filter" style="padding-bottom:10px">
                            @csrf
                            <label class="ld-check"><input type="checkbox" name="waiting" value="1">รวมคนที่รออนุมัติ</label>
                            <button class="nvm-btn nvm-btn--line" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>เชิญผู้จัดการเขตทุกคน</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if($canHost)
        <a class="nvm-btn nvm-btn--gold nvm-gap-t" href="{{ route('meeting.index') }}"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>สร้างห้องประชุม</a>
    @else
        <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>สร้างห้องเองได้เมื่อบริษัทอนุมัติเป็นผู้จัดการเขตแล้ว ตอนนี้เข้าห้องที่ได้รับเชิญได้</p>
    @endif
</section>
