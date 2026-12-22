{{-- แท็บสถานะคำขอถอนเงิน ใช้ร่วมหน้าคิว (pending) และหน้าประวัติ (index) · $current = สถานะที่เปิดอยู่ ('' = ทั้งหมด) --}}
<x-royal.tabs label="สถานะคำขอถอนเงิน" :items="[
    ['label' => 'รออนุมัติ', 'icon' => 'fa-clock', 'href' => route('admin.withdrawals.pending'), 'active' => $current === 'queue', 'count' => $statusCounts['pending'] ?? 0, 'hot' => true],
    ['label' => 'อนุมัติแล้ว รอโอน', 'icon' => 'fa-hourglass-half', 'href' => route('admin.withdrawals.index', ['status' => 'approved']), 'active' => $current === 'approved', 'count' => $statusCounts['approved'] ?? 0, 'hot' => true],
    ['label' => 'โอนแล้ว', 'icon' => 'fa-circle-check', 'href' => route('admin.withdrawals.index', ['status' => 'completed']), 'active' => $current === 'completed', 'count' => $statusCounts['completed'] ?? 0],
    ['label' => 'ปฏิเสธ', 'icon' => 'fa-circle-xmark', 'href' => route('admin.withdrawals.index', ['status' => 'rejected']), 'active' => $current === 'rejected', 'count' => $statusCounts['rejected'] ?? 0],
    ['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => route('admin.withdrawals.index'), 'active' => $current === '', 'count' => array_sum($statusCounts)],
]" />
