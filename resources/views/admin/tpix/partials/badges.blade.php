{{-- ป้ายประเภท/สถานะธุรกรรม TPIX · $part = 'type' | 'status' --}}
@php
    [$trTone, $trIcon, $trText] = $part === 'type'
        ? (['deposit' => ['success', 'fa-arrow-down', 'ฝาก'], 'withdrawal' => ['danger', 'fa-arrow-up', 'ถอน'], 'transfer' => ['info', 'fa-right-left', 'โอน'], 'swap' => ['neutral', 'fa-arrows-rotate', 'แลกเปลี่ยน'], 'stake' => ['warning', 'fa-lock', 'ฝากสเตก']][$tx->type] ?? ['neutral', 'fa-coins', ucfirst((string) $tx->type)])
        : (['pending' => ['warning', 'fa-clock', 'รอดำเนินการ'], 'confirmed' => ['success', 'fa-circle-check', 'ยืนยันแล้ว'], 'failed' => ['danger', 'fa-circle-xmark', 'ไม่สำเร็จ'], 'cancelled' => ['neutral', 'fa-ban', 'ยกเลิก']][$tx->status] ?? ['neutral', 'fa-circle', ucfirst((string) $tx->status)]);
@endphp
<x-royal.status :tone="$trTone" :icon="$trIcon" :label="$trText" />
