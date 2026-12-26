{{--
    สถานะรับงานบนหน้าปัด — อยู่ใน x-data="rdDashboard" ของแดชบอร์ด และถูกส่งใหม่จาก user.rider.live
    ตัวแปร: $rider · บนเว็บปิดรับงานได้อย่างเดียว (เปิดรับงานในแอป)
--}}
@php
    $availability = $rider->status === 'approved' ? (string) $rider->availability : 'offline';
    [$stateLabel, $stateHint] = match ($availability) {
        'online' => ['พร้อมรับงาน', 'งานใหม่ใกล้คุณจะแจ้งเตือนในแอป'],
        'busy' => ['กำลังส่งงาน', 'อัปเดตสถานะงานในแอป'],
        default => ['ปิดรับงาน', $rider->status === 'approved' ? 'เปิดรับงานในแอป' : 'บัญชีถูกระงับ รับงานไม่ได้ตอนนี้'],
    };
@endphp
<div class="nvm-rc-state is-{{ $availability }}" role="status">
    <i class="nvm-rc-state__lamp" aria-hidden="true"></i>
    <span class="nvm-rc-state__txt"><b>{{ $stateLabel }}</b><small>{{ $stateHint }}</small></span>
    @if($availability === 'online')
        <button type="button" class="nvm-btn nvm-btn--ghost nvm-btn--sm" x-on:click="goOffline()" :disabled="busy" aria-label="ปิดรับงาน">
            <span x-text="busy ? 'กำลังปิด…' : 'แตะเพื่อปิดรับงาน'">แตะเพื่อปิดรับงาน</span>
        </button>
    @endif
</div>
