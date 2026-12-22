@extends('layouts.admin-royal')

@section('title', 'คอมมิชชั่น Marketplace')

@section('content')
@php
    // 🚨 ด่านตรวจ "ลาซาด้าเคลียร์เงินให้เราหรือยัง" — ใช้ตัวเดียวกับที่ Controller ใช้ตอนกดปุ่ม
    //    หน้าจอกับหลังบ้านจึงตัดสินตรงกันเสมอ (ปุ่มที่กดไม่ได้ = หลังบ้านก็ปฏิเสธ)
    $settlementGuard = new \App\Services\Marketplace\AffiliateSettlementGuard;
    $commStates = [
        'pending' => ['รออนุมัติ', 'fa-clock', 'warning'],
        'approved' => ['อนุมัติแล้ว', 'fa-circle-check', 'info'],
        'paid' => ['จ่ายแล้ว', 'fa-money-bill-transfer', 'success'],
        'rejected' => ['ปฏิเสธ', 'fa-circle-xmark', 'danger'],
    ];
    $settleStyles = [
        'settled' => ['success', 'fa-circle-check'],
        'warn' => ['warning', 'fa-triangle-exclamation'],
        'blocked' => ['danger', 'fa-lock'],
        'na' => ['neutral', 'fa-minus'],
    ];
    $tabQuery = array_filter(request()->except(['status', 'page']), 'is_scalar');
    $current = request('status');
    $tabs = [['label' => 'ทั้งหมด', 'href' => route('admin.marketplace.commissions.index', $tabQuery), 'active' => ! $current, 'count' => $stats['total_commissions'] ?? 0]];
    foreach ($commStates as $key => [$label, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => route('admin.marketplace.commissions.index', $tabQuery + ['status' => $key]), 'active' => $current === $key, 'count' => $statusCounts[$key] ?? 0, 'hot' => $key === 'pending'];
    }
@endphp

<x-royal.page-header title="คอมมิชชั่น Marketplace Affiliate" icon="fa-coins" sub="จัดการคอมมิชชั่นจาก Lazada, Shopee, TikTok Shop" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รายการทั้งหมด', 'value' => number_format($stats['total_commissions'] ?? 0), 'icon' => 'fa-list'],
        ['label' => 'ยอดรออนุมัติ', 'value' => '฿'.number_format($stats['total_pending_amount'] ?? 0, 2), 'icon' => 'fa-hourglass-half', 'tone' => 'warning'],
        ['label' => 'ยอดจ่ายแล้ว', 'value' => '฿'.number_format($stats['total_paid_amount'] ?? 0, 2), 'icon' => 'fa-wallet', 'tone' => 'success'],
    ]" />

    {{-- 🚨 คำเตือนกฎการจ่ายเงิน — ให้แอดมินเห็นก่อนกดทุกครั้ง --}}
    <div class="tr-alert is-warning">
        <i class="fas fa-shield-halved" aria-hidden="true"></i>
        <div>
            <strong>กฎการจ่ายค่าคอม Lazada</strong>
            <p class="m-0">จ่ายได้เฉพาะรายการที่ขึ้นว่า <b>“ลาซาด้ายืนยันแล้ว”</b> เท่านั้น — รายการที่ขึ้นว่า <b>“รอลาซาด้ายืนยัน”</b> แปลว่าลาซาด้ายังไม่โอนค่าคอมงวดนั้นมาให้เรา ปุ่มจึงถูกปิดไว้ และจะถูกข้ามอัตโนมัติเมื่อกดแบบกลุ่ม</p>
        </div>
    </div>

    <section class="tr-card">
        <x-royal.tabs label="สถานะคอมมิชชั่น" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.marketplace.commissions.index')" search="search" placeholder="ค้นหาชื่อ อีเมลผู้รับ" :keep="['status', 'user', 'date_from', 'date_to']">
            <select name="platform" class="tr-select" aria-label="แพลตฟอร์ม">
                <option value="">ทุก Platform</option>
                @foreach($platforms ?? [] as $platform)
                    <option value="{{ $platform->id }}" @selected(request('platform') == $platform->id)>{{ $platform->name }}</option>
                @endforeach
            </select>
            <select name="type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                <option value="direct" @selected(request('type') === 'direct')>Direct</option>
                <option value="mlm" @selected(request('type') === 'mlm')>สายงาน</option>
            </select>
        </x-royal.toolbar>

        <div class="flex flex-wrap items-center gap-2 px-4 py-3 border-b border-tr-line">
            <button type="button" onclick="bulkApprove()" class="tr-btn tr-btn-sm tr-btn-primary" id="bulk-approve-btn" disabled><i class="fas fa-check" aria-hidden="true"></i> อนุมัติที่เลือก</button>
            <button type="button" onclick="bulkPay()" class="tr-btn tr-btn-sm" id="bulk-pay-btn" disabled><i class="fas fa-money-bill" aria-hidden="true"></i> จ่ายที่เลือก</button>
            <span id="selected-count" class="tr-hint ml-auto">เลือก 0 รายการ</span>
        </div>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="select-all" class="tr-check" aria-label="เลือกทั้งหมด"></th>
                        <th>ผู้รับ</th><th>ออเดอร์</th><th>ประเภท</th><th class="num">จำนวน</th><th>สถานะ</th><th>ลาซาด้ายืนยัน</th><th>วันที่</th><th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($commissions as $commission)
                        @php
                            // ผลด่านตรวจของแถวนี้ (settled | warn | blocked | na)
                            $settle = $settlementGuard->settlementBadge($commission);
                            $settleStyle = $settleStyles[$settle['state']] ?? $settleStyles['na'];
                            $state = $commStates[$commission->status] ?? [$commission->status, 'fa-circle', 'neutral'];
                        @endphp
                        <tr>
                            <td data-label="เลือก">
                                {{-- แถวที่ด่านตรวจไม่ผ่าน = เลือกไม่ได้ กันไปโผล่ในคำสั่งแบบกลุ่ม --}}
                                <input type="checkbox" class="tr-check commission-checkbox disabled:opacity-40" aria-label="เลือกรายการของ {{ $commission->user->name ?? '-' }}"
                                       value="{{ $commission->id }}"
                                       data-status="{{ $commission->status }}"
                                       data-blocked="{{ $settle['blocked'] ? '1' : '0' }}"
                                       @if($settle['blocked']) disabled title="{{ $settle['tooltip'] }}" @endif>
                            </td>
                            <td data-label="ผู้รับ"><b>{{ $commission->user->name ?? '-' }}</b><span class="sub">{{ $commission->user->email ?? '-' }}</span></td>
                            <td data-label="ออเดอร์">
                                <a href="{{ route('admin.marketplace.orders.show', $commission->order_id) }}" class="tr-rowlink">{{ $commission->order->external_order_id ?? '-' }}</a>
                                <span class="sub">{{ $commission->order->platform->name ?? '' }}</span>
                            </td>
                            <td data-label="ประเภท">{{ ['direct' => 'Direct', 'mlm' => 'สายงาน'][$commission->commission_type] ?? $commission->commission_type }}@if($commission->mlm_level) <span class="tr-count">L{{ $commission->mlm_level }}</span>@endif</td>
                            <td data-label="จำนวน" class="num">฿{{ number_format($commission->commission_amount, 2) }}</td>
                            <td data-label="สถานะ"><x-royal.status :tone="$state[2]" :icon="$state[1]" :label="$state[0]" /></td>
                            {{-- สถานะการเคลียร์เงินจากลาซาด้า — ตัวชี้ขาดว่าจ่ายได้หรือยัง --}}
                            <td data-label="ลาซาด้ายืนยัน"><span title="{{ $settle['tooltip'] }}"><x-royal.status :tone="$settleStyle[0]" :icon="$settleStyle[1]" :label="$settle['label']" /></span></td>
                            <td data-label="วันที่">{{ $commission->created_at->format('d/m/Y') }}<span class="sub">{{ $commission->created_at->format('H:i') }} น.</span></td>
                            <td class="act">
                                @if($commission->status === 'pending')
                                    @if($settle['blocked'])
                                        {{-- ด่านตรวจไม่ผ่าน = ปุ่มต้องกดไม่ได้ (หลังบ้านก็ปฏิเสธเช่นกัน) --}}
                                        <button type="button" disabled class="tr-btn tr-btn-sm" title="อนุมัติไม่ได้: {{ $settle['tooltip'] }}" aria-label="อนุมัติไม่ได้"><i class="fas fa-lock" aria-hidden="true"></i></button>
                                    @else
                                        <button type="button" onclick="approveCommission({{ $commission->id }})" class="tr-btn tr-btn-sm" title="อนุมัติ" aria-label="อนุมัติ"><i class="fas fa-check" aria-hidden="true"></i></button>
                                    @endif
                                @endif
                                @if($commission->status === 'approved')
                                    @if($settle['blocked'])
                                        <button type="button" disabled class="tr-btn tr-btn-sm" title="จ่ายไม่ได้: {{ $settle['tooltip'] }}" aria-label="จ่ายไม่ได้"><i class="fas fa-lock" aria-hidden="true"></i></button>
                                    @else
                                        <button type="button" onclick="payCommission({{ $commission->id }})" class="tr-btn tr-btn-sm" title="จ่ายเงิน" aria-label="จ่ายเงิน"><i class="fas fa-money-bill" aria-hidden="true"></i></button>
                                    @endif
                                @endif
                                <a href="{{ route('admin.marketplace.commissions.show', $commission) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="full"><x-royal.empty icon="fa-coins" title="ยังไม่มีคอมมิชชั่น" text="คอมมิชชั่นจะปรากฏเมื่อมีออเดอร์สำเร็จ" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $commissions->links('components.royal.pagination') }}
</div>
@endsection

@push('scripts')
<script>
    // 🚨 แถวที่ด่านตรวจไม่ผ่านจะถูก disabled ไว้ตั้งแต่ฝั่ง Blade
    //    ทุกที่ที่อ่านรายการที่เลือก ต้องใช้ :not(:disabled) เสมอ
    //    (input ที่ disabled ยังถูกตั้ง .checked = true ได้ด้วย JS → ถ้าไม่กรอง จะหลุดไปกับคำสั่งกลุ่ม)

    // Select All Checkbox
    document.getElementById('select-all').addEventListener('change', function() {
        document.querySelectorAll('.commission-checkbox:not(:disabled)').forEach(cb => {
            cb.checked = this.checked;
        });
        updateBulkButtons();
    });

    // Individual Checkboxes
    document.querySelectorAll('.commission-checkbox').forEach(cb => {
        cb.addEventListener('change', updateBulkButtons);
    });

    function updateBulkButtons() {
        const checked = document.querySelectorAll('.commission-checkbox:checked:not(:disabled)');
        const pendingCount = Array.from(checked).filter(cb => cb.dataset.status === 'pending').length;
        const approvedCount = Array.from(checked).filter(cb => cb.dataset.status === 'approved').length;

        document.getElementById('bulk-approve-btn').disabled = pendingCount === 0;
        document.getElementById('bulk-pay-btn').disabled = approvedCount === 0;
        document.getElementById('selected-count').textContent = `เลือก ${checked.length} รายการ`;
    }

    function getSelectedIds(status = null) {
        const checkboxes = document.querySelectorAll('.commission-checkbox:checked:not(:disabled)');
        if (status) {
            return Array.from(checkboxes)
                .filter(cb => cb.dataset.status === status)
                .map(cb => cb.value);
        }
        return Array.from(checkboxes).map(cb => cb.value);
    }

    async function approveCommission(id) {
        if (! await trAsk('ต้องการอนุมัติคอมมิชชั่นนี้?', { title: 'อนุมัติคอมมิชชั่น', ok: 'อนุมัติ' })) return;
        processAction(`{{ url('admin/marketplace/commissions') }}/${id}/approve`);
    }

    async function payCommission(id) {
        if (! await trAsk('ต้องการจ่ายคอมมิชชั่นนี้?', { title: 'จ่ายคอมมิชชั่น', ok: 'จ่ายเงิน' })) return;
        processAction(`{{ url('admin/marketplace/commissions') }}/${id}/pay`);
    }

    async function bulkApprove() {
        const ids = getSelectedIds('pending');
        if (ids.length === 0) {
            showToast('error', 'กรุณาเลือกรายการที่รออนุมัติ');
            return;
        }
        if (! await trAsk(`ต้องการอนุมัติ ${ids.length} รายการ?`, { title: 'อนุมัติหลายรายการ', ok: 'อนุมัติ' })) return;

        fetch(`{{ route('admin.marketplace.commissions.bulk-approve') }}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ ids })
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.success ? 'success' : 'error', data.message);
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('error', 'เกิดข้อผิดพลาด: ' + error.message));
    }

    async function bulkPay() {
        const ids = getSelectedIds('approved');
        if (ids.length === 0) {
            showToast('error', 'กรุณาเลือกรายการที่อนุมัติแล้ว');
            return;
        }
        if (! await trAsk(`ต้องการจ่าย ${ids.length} รายการ?`, { title: 'จ่ายหลายรายการ', ok: 'จ่ายเงิน' })) return;

        fetch(`{{ route('admin.marketplace.commissions.bulk-pay') }}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ ids })
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.success ? 'success' : 'error', data.message);
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('error', 'เกิดข้อผิดพลาด: ' + error.message));
    }

    function processAction(url) {
        fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.success ? 'success' : 'error', data.message);
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('error', 'เกิดข้อผิดพลาด: ' + error.message));
    }

    // แจ้งผลผ่าน toast กลางของ layout
    function showToast(type, message) {
        window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
    }
</script>
@endpush
