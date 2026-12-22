@extends('layouts.admin-royal')

@section('title', 'ออเดอร์ Marketplace')

@section('content')
@php
    $orderStates = [
        'pending' => ['รอดำเนินการ', 'fa-clock', 'warning'],
        'processing' => ['กำลังดำเนินการ', 'fa-spinner', 'info'],
        'shipped' => ['จัดส่งแล้ว', 'fa-truck', 'info'],
        'delivered' => ['ส่งถึงแล้ว', 'fa-box', 'info'],
        'completed' => ['สำเร็จ', 'fa-circle-check', 'success'],
        'cancelled' => ['ยกเลิก', 'fa-ban', 'neutral'],
    ];
    $commStates = [
        'pending' => ['รอคำนวณ', 'fa-clock', 'warning'],
        'calculated' => ['คำนวณแล้ว', 'fa-calculator', 'info'],
        'approved' => ['อนุมัติแล้ว', 'fa-circle-check', 'info'],
        'paid' => ['จ่ายแล้ว', 'fa-money-bill-transfer', 'success'],
    ];
    $tabQuery = array_filter(request()->except(['order_status', 'page']), 'is_scalar');
    $current = request('order_status');
    $tabs = [['label' => 'ทั้งหมด', 'href' => route('admin.marketplace.orders.index', $tabQuery), 'active' => ! $current, 'count' => $stats['total_orders'] ?? 0]];
    foreach ($orderStates as $key => [$label, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => route('admin.marketplace.orders.index', $tabQuery + ['order_status' => $key]), 'active' => $current === $key, 'count' => $statusCounts[$key] ?? 0];
    }
@endphp

<x-royal.page-header title="ออเดอร์ Marketplace" icon="fa-receipt" sub="ออเดอร์ที่ Sync มาจาก Lazada, Shopee, TikTok Shop" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ออเดอร์ทั้งหมด', 'value' => number_format($stats['total_orders'] ?? 0), 'icon' => 'fa-cart-shopping'],
        ['label' => 'ยอดขายรวม', 'value' => '฿'.number_format($stats['total_sales'] ?? 0, 0), 'icon' => 'fa-money-bill-wave', 'tone' => 'success'],
        ['label' => 'รอคำนวณคอมฯ', 'value' => number_format($stats['pending_commissions'] ?? 0), 'icon' => 'fa-calculator', 'tone' => 'warning'],
        ['label' => 'จ่ายคอมฯแล้ว', 'value' => number_format($stats['paid_commissions'] ?? 0), 'icon' => 'fa-coins', 'tone' => 'success'],
    ]" />

    <section class="tr-card">
        <x-royal.tabs label="สถานะออเดอร์" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.marketplace.orders.index')" search="search" placeholder="ค้นหาเลขออเดอร์ ชื่อลูกค้า" :keep="['order_status', 'account', 'date_from', 'date_to']">
            <select name="platform" class="tr-select" aria-label="แพลตฟอร์ม">
                <option value="">ทุก Platform</option>
                @foreach($platforms ?? [] as $platform)
                    <option value="{{ $platform->id }}" @selected(request('platform') == $platform->id)>{{ $platform->name }}</option>
                @endforeach
            </select>
            <select name="commission_status" class="tr-select" aria-label="สถานะคอมมิชชั่น">
                <option value="">สถานะคอมมิชชั่น</option>
                @foreach(['pending' => 'รอคำนวณ', 'calculated' => 'คำนวณแล้ว', 'paid' => 'จ่ายแล้ว'] as $val => $label)
                    <option value="{{ $val }}" @selected(request('commission_status') === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>ออเดอร์</th><th>Platform</th><th>ลูกค้า</th><th>สถานะ</th><th class="num">ยอดรวม</th><th>คอมมิชชั่น</th><th>วันที่</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        @php
                            $state = $orderStates[$order->order_status] ?? [$order->order_status, 'fa-circle', 'neutral'];
                            $comm = $commStates[$order->commission_status ?? 'pending'] ?? [$order->commission_status, 'fa-circle', 'neutral'];
                        @endphp
                        <tr>
                            <td data-label="ออเดอร์"><b>{{ $order->external_order_id }}</b><span class="sub">{{ $order->order_number }}</span></td>
                            <td data-label="Platform">{{ $order->platform->name ?? '-' }}</td>
                            <td data-label="ลูกค้า">{{ $order->customer_name ?? '-' }}<span class="sub">{{ $order->customer_email ?? $order->customer_phone ?? '-' }}</span></td>
                            <td data-label="สถานะ"><x-royal.status :tone="$state[2]" :icon="$state[1]" :label="$state[0]" /></td>
                            <td data-label="ยอดรวม" class="num">฿{{ number_format($order->total_amount, 2) }}</td>
                            <td data-label="คอมมิชชั่น"><x-royal.status :tone="$comm[2]" :icon="$comm[1]" :label="$comm[0]" /></td>
                            <td data-label="วันที่">
                                @if($order->ordered_at)
                                    {{ \Carbon\Carbon::parse($order->ordered_at)->format('d/m/Y') }}<span class="sub">{{ \Carbon\Carbon::parse($order->ordered_at)->format('H:i') }} น.</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.marketplace.orders.show', $order) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                @if($order->commission_status === 'pending' && $order->order_status === 'completed')
                                    <button type="button" onclick="calculateCommission({{ $order->id }})" class="tr-btn tr-btn-sm" title="คำนวณคอมมิชชั่น" aria-label="คำนวณคอมมิชชั่น"><i class="fas fa-calculator" aria-hidden="true"></i></button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full"><x-royal.empty icon="fa-cart-shopping" title="ยังไม่มีออเดอร์ Marketplace" text="รอ Sync ออเดอร์จากบัญชี Marketplace" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $orders->links('components.royal.pagination') }}
</div>
@endsection

@push('scripts')
<script>
    async function calculateCommission(orderId) {
        if (! await trAsk('ต้องการคำนวณคอมมิชชั่นสำหรับออเดอร์นี้?', { title: 'คำนวณคอมมิชชั่น', ok: 'คำนวณ' })) return;

        fetch(`{{ url('admin/marketplace/orders') }}/${orderId}/calculate-commission`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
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
