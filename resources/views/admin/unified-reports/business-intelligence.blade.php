{{-- Business Intelligence: วิเคราะห์ภาพรวมจากหลายระบบ --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
@include('admin.unified-reports._head', [
    'title' => 'Business Intelligence', 'icon' => 'fa-bolt', 'type' => 'executive',
    'sub' => 'วิเคราะห์ภาพรวมธุรกิจจากทุกมิติ',
])

@php
    $revenue = $summary['revenue'] ?? [];
    $mlm = $summary['mlm'] ?? [];
    $shop = $summary['ecommerce'] ?? [];
    $fin = $financeReport['summary'] ?? [];
    $net = $fin['net_flow'] ?? 0;
    $revenueTrends = collect($trends['revenue'] ?? []);
    $userTrends = collect($trends['users'] ?? []);
    $flow = collect($financeReport['daily_flow'] ?? []);
    $statusDist = collect($ecommerceReport['order_status_distribution'] ?? []);
    $sources = collect($revenue['sources'] ?? [])->filter()->sortDesc();
    $typeLabels = ['unilevel_direct' => 'ยูนิเลเวล (ชั้นตรง)', 'unilevel_indirect' => 'ยูนิเลเวล (ชั้นลึก)', 'unilevel_rollup' => 'ยูนิเลเวล (Roll-up)', 'binary_pair' => 'ไบนารี (จับคู่)', 'binary_matching' => 'ไบนารี (Matching)', 'sponsor_bonus' => 'โบนัสผู้แนะนำ', 'rank_bonus' => 'โบนัสตำแหน่ง', 'leadership_bonus' => 'โบนัสผู้นำ', 'matching_bonus' => 'Matching โบนัส', 'pool_bonus' => 'โบนัสกองกลาง'];
    $statusLabels = ['pending' => 'รอดำเนินการ', 'processing' => 'กำลังดำเนินการ', 'confirmed' => 'ยืนยันแล้ว', 'paid' => 'ชำระแล้ว', 'shipped' => 'จัดส่งแล้ว', 'delivered' => 'ส่งถึงแล้ว', 'completed' => 'สำเร็จ', 'cancelled' => 'ยกเลิก', 'refunded' => 'คืนเงิน', 'failed' => 'ไม่สำเร็จ'];
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ยอดขายรวม', 'value' => '฿'.number_format($revenue['total'] ?? 0, 0), 'icon' => 'fa-baht-sign', 'tone' => 'success', 'note' => 'หักที่คืนลูกค้าแล้ว'],
        ['label' => 'ผู้ใช้', 'value' => number_format($summary['users']['total'] ?? 0), 'icon' => 'fa-users', 'tone' => 'info', 'note' => '+'.number_format($summary['users']['new'] ?? 0).' ใหม่'],
        ['label' => 'Affiliates', 'value' => number_format($mlm['total_affiliates'] ?? 0), 'icon' => 'fa-people-group', 'note' => number_format($mlm['active_affiliates'] ?? 0).' active'],
        ['label' => 'คำสั่งซื้อร้านค้าออนไลน์', 'value' => number_format($shop['total_orders'] ?? 0), 'icon' => 'fa-bag-shopping', 'tone' => 'warning', 'note' => number_format($shop['paid_orders'] ?? 0).' จ่ายแล้ว'],
        ['label' => 'คอมมิชชั่น', 'value' => '฿'.number_format($mlm['total_commissions'] ?? 0, 0), 'icon' => 'fa-hand-holding-dollar', 'note' => '฿'.number_format($mlm['pending_commissions'] ?? 0, 0).' รอจ่าย'],
    ]" />

    <div class="tr-report">
        @include('admin.unified-reports._chart', ['title' => 'แนวโน้มยอดขายรวม', 'icon' => 'fa-chart-line', 'height' => 320, 'cfg' => [
            'type' => 'line', 'money' => true,
            'labels' => $revenueTrends->pluck('date')->all(),
            'series' => [['label' => 'ยอดขาย', 'data' => $revenueTrends->pluck('total')->all(), 'color' => '--tr-chart']],
        ]])

        <x-royal.card title="ยอดขายมาจากไหน" icon="fa-chart-pie" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แหล่ง</th><th class="num">ยอดขาย</th><th class="num">สัดส่วน</th></tr></thead>
                    <tbody>
                        @forelse($sources as $key => $amount)
                            <tr>
                                <td data-label="แหล่ง">{{ \App\Services\Analytics\SalesBySource::SOURCES[$key]['label'] }}</td>
                                <td data-label="ยอดขาย" class="num">฿{{ number_format($amount, 0) }}</td>
                                <td data-label="สัดส่วน" class="num">{{ $revenue['total'] > 0 ? number_format($amount / $revenue['total'] * 100, 1).'%' : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5">
        @include('admin.unified-reports._chart', ['title' => 'การเติบโตผู้ใช้', 'icon' => 'fa-user-plus', 'cfg' => [
            'type' => 'bar',
            'labels' => $userTrends->pluck('date')->all(),
            'series' => [['label' => 'ผู้ใช้ใหม่', 'data' => $userTrends->pluck('count')->all(), 'color' => '--tr-gold-line']],
        ]])

        <x-royal.card title="คอมมิชชั่นสายงาน" icon="fa-layer-group">
            <dl class="tr-dl">
                <div><dt>คอมมิชชั่นรวม</dt><dd class="tr-num">฿{{ number_format($mlm['total_commissions'] ?? 0, 2) }}</dd></div>
                <div><dt>จ่ายแล้ว</dt><dd class="tr-num">฿{{ number_format($mlm['paid_commissions'] ?? 0, 0) }}</dd></div>
                <div><dt>รอจ่าย</dt><dd class="tr-num">฿{{ number_format($mlm['pending_commissions'] ?? 0, 0) }}</dd></div>
                @forelse(array_slice($mlmReport['commission_by_type'] ?? [], 0, 4) as $row)
                    <div><dt>{{ $typeLabels[data_get($row, 'type')] ?? data_get($row, 'type', '—') }} ({{ number_format(data_get($row, 'count', 0)) }})</dt>
                    <dd class="tr-num">฿{{ number_format(data_get($row, 'total', 0), 0) }}</dd></div>
                @empty
                    <div><dt>แยกตามประเภท</dt><dd>ไม่มีข้อมูลคอมมิชชั่น</dd></div>
                @endforelse
            </dl>
        </x-royal.card>

        <x-royal.card title="คำสั่งซื้อ" icon="fa-cart-shopping">
            <dl class="tr-dl">
                <div><dt>คำสั่งซื้อทั้งหมด</dt><dd class="tr-num">{{ number_format($ecommerceReport['summary']['total_orders'] ?? 0) }}</dd></div>
                <div><dt>มูลค่าเฉลี่ย</dt><dd class="tr-num">฿{{ number_format($ecommerceReport['summary']['average_order_value'] ?? 0, 0) }}</dd></div>
                @foreach($statusDist as $row)
                    <div><dt>{{ $statusLabels[data_get($row, 'status')] ?? data_get($row, 'status', '—') }}</dt>
                    <dd class="tr-num">{{ number_format(data_get($row, 'count', 0)) }}</dd></div>
                @endforeach
            </dl>
            @if(count($ecommerceReport['top_products'] ?? []) > 0)
                <p class="font-semibold text-tr-ink mt-4 mb-2">สินค้าขายดี</p>
                <dl class="tr-dl">
                    {{-- สินค้ามาจาก DB::table() จึงเป็น stdClass — อ่านด้วย data_get() --}}
                    @foreach(array_slice($ecommerceReport['top_products'], 0, 3) as $product)
                        <div><dt>{{ data_get($product, 'name') ?? '—' }}</dt>
                        <dd class="tr-num">{{ number_format(data_get($product, 'total_sold', 0)) }} ชิ้น</dd></div>
                    @endforeach
                </dl>
            @endif
        </x-royal.card>
    </div>

    <x-royal.stats :items="[
        ['label' => 'สมาชิกเติมเงิน', 'value' => '฿'.number_format($fin['total_deposits'] ?? 0, 0), 'icon' => 'fa-arrow-down', 'tone' => 'success'],
        ['label' => 'โอนถอนให้แล้ว', 'value' => '฿'.number_format($fin['total_withdrawals'] ?? 0, 0), 'icon' => 'fa-arrow-up', 'tone' => 'danger'],
        ['label' => 'เข้าลบออก', 'value' => '฿'.number_format($net, 0), 'icon' => 'fa-scale-balanced', 'tone' => $net >= 0 ? 'success' : 'danger'],
    ]" />

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        @include('admin.unified-reports._chart', ['title' => 'เงินเติมเข้าและถอนออก', 'icon' => 'fa-chart-column', 'cfg' => [
            'type' => 'bar', 'money' => true,
            'labels' => $flow->pluck('date')->all(),
            'series' => [
                ['label' => 'ฝาก', 'data' => $flow->pluck('deposits')->all(), 'color' => '--tr-success'],
                ['label' => 'ถอน', 'data' => $flow->pluck('withdrawals')->all(), 'color' => '--tr-danger'],
            ],
        ]])

        <x-royal.card title="ผู้มีรายได้สูงสุด" icon="fa-trophy" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>ชื่อ</th><th class="num">รายได้</th></tr></thead>
                    <tbody>
                        @php \App\Services\Classroom\CourseHonours::prime(array_column($mlmReport['top_earners'] ?? [], 'user_id')); @endphp
                        @forelse(($mlmReport['top_earners'] ?? []) as $index => $earner)
                            <tr>
                                <td data-label="#">{{ $index + 1 }}</td>
                                <td data-label="ชื่อ"><span class="block">{{ data_get($earner, 'user.name') ?? '—' }} <x-course-honours :user="data_get($earner, 'user_id')" :size="20" /><span class="sub break-all">{{ data_get($earner, 'user.email') }}</span></span></td>
                                <td data-label="รายได้" class="num">฿{{ number_format(data_get($earner, 'total_earned', 0), 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection
