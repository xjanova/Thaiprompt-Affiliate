{{--
    สถานะรับงานบนหน้าปัด — อยู่ใน x-data="pvDashboard" และถูกส่งใหม่จาก provider.live
    ตัวแปร: $provider, $newBookings, $activeBookings, $workHours (WorkHours::present)
--}}
@php
    $lamp = \App\Support\ProviderPanel::lampOf($provider);
    $canSwitch = \App\Support\ProviderPanel::stageOf($provider) === \App\Support\ProviderPanel::STAGE_APPROVED;
    $hasJob = $newBookings->isNotEmpty() || $activeBookings->isNotEmpty();
    [$stateLabel, $stateHint] = match (true) {
        ! $canSwitch => ['บัญชีถูกปิดไว้', 'รับงานไม่ได้ตอนนี้ ติดต่อทีมงานเพื่อเปิดใช้'],
        $lamp === 'online' && ! $workHours['on_shift'] => ['นอกเวลาทำงาน', 'งานด่วนเริ่มส่งให้'.$workHours['next_shift_text'].' ส่วนงานนัดที่ตรงเวลาทำงานยังส่งมาได้'],
        $lamp === 'online' => ['พร้อมรับงาน', $activeBookings->isNotEmpty() ? 'มีนัดล่วงหน้าอยู่ ระหว่างนี้รับงานอื่นได้' : 'มีงานตรงกับที่ตั้งไว้เมื่อไร จะแจ้งเตือนทันที'],
        $lamp === 'busy' => [$newBookings->isNotEmpty() ? 'มีงานรอคุณตอบ' : 'กำลังมีงาน', $newBookings->isNotEmpty() ? 'ตอบก่อนหมดเวลา ไม่อย่างนั้นระบบจะส่งต่อให้คนอื่น' : 'จบงานนี้แล้วระบบเปิดรับงานต่อให้เอง'],
        default => ['ปิดรับงาน', 'เปิดเมื่อพร้อม ระบบจะเริ่มส่งงานให้'],
    };
@endphp
<div class="nvm-rc-state is-{{ $lamp === 'online' && ! $workHours['on_shift'] ? 'busy' : $lamp }}" role="status">
    <i class="nvm-rc-state__lamp" aria-hidden="true"></i>
    <span class="nvm-rc-state__txt"><b>{{ $stateLabel }}</b><small>{{ $stateHint }}</small></span>
    @if($canSwitch && $lamp === 'offline')
        <button type="button" class="nvm-btn nvm-btn--gold nvm-btn--sm" x-on:click="setOnline(true)" :disabled="busy"><span x-text="busy ? 'กำลังเปิด…' : 'เปิดรับงาน'">เปิดรับงาน</span></button>
    @elseif($canSwitch && ! $hasJob)
        <button type="button" class="nvm-btn nvm-btn--ghost nvm-btn--sm" x-on:click="setOnline(false)" :disabled="busy"><span x-text="busy ? 'กำลังปิด…' : 'ปิดรับงาน'">ปิดรับงาน</span></button>
    @endif
</div>
