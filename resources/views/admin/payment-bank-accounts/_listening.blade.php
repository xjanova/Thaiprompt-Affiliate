{{-- แจ้งเงินเข้าของบัญชีนี้มาถึงเว็บไหม · $watch จาก ReceivingAccountWatch (null = บัญชีนี้ไม่ได้ใช้ SMS Checker) --}}
@if($watch)
    @php
        [$lsTone, $lsIcon, $lsLabel, $lsNote] = match ($watch['state']) {
            'ok' => ['success', 'fa-bell', 'ได้รับแจ้งเงินเข้า', 'ล่าสุด '.$watch['heard_at']->diffForHumans()],
            'quiet' => ['warning', 'fa-bell-slash', 'แจ้งเตือนเงียบไป', 'ล่าสุด '.$watch['heard_at']->diffForHumans()],
            'offline' => ['danger', 'fa-mobile-screen', 'มือถือขาดการติดต่อ', $watch['phone_at'] ? 'ติดต่อล่าสุด '.$watch['phone_at']->diffForHumans() : 'ยังไม่เคยติดต่อ'],
            default => ['danger', 'fa-bell-slash', 'ไม่มีแจ้งเงินเข้า', $watch['other_accounts'] ? '30 วันนี้มีแต่ของบัญชีอื่นในธนาคารนี้' : 'ไม่มีเข้ามาเลยใน 30 วัน'],
        };
    @endphp
    <span class="block"><x-royal.status :tone="$lsTone" :icon="$lsIcon" :label="$lsLabel" /> <span class="sub">{{ $lsNote }}</span></span>
@endif
