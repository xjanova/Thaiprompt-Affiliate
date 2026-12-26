{{-- ป้ายสถานะ SMS Notification ($n) --}}
@php($sm = [
    'pending' => ['warning', 'fa-clock', 'รอจับคู่'], 'matched' => ['info', 'fa-link', 'จับคู่แล้ว'],
    'confirmed' => ['success', 'fa-circle-check', 'ยืนยันแล้ว'], 'rejected' => ['danger', 'fa-circle-xmark', 'ปฏิเสธ'],
    'expired' => ['neutral', 'fa-hourglass-end', 'หมดอายุ'], 'external' => ['neutral', 'fa-globe', 'ของ จันทรา.online'],
][$n->status] ?? ['neutral', 'fa-circle', $n->status])
<x-royal.status :tone="$sm[0]" :icon="$sm[1]" :label="$sm[2]" />
