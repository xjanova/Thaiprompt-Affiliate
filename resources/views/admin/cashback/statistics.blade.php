@extends('layouts.admin-royal')

@section('title', 'สถิติ Cashback')

@section('content')
<x-royal.page-header title="รายงานสถิติ Cashback" icon="fa-chart-line" sub="ข้อมูลและการวิเคราะห์ระบบคืนเงิน" :back="route('admin.cashback.index')" />

<div class="space-y-4 md:space-y-5">
    {{-- ช่วงวันที่ --}}
    <section class="tr-card">
        <form method="GET" action="{{ route('admin.cashback.statistics') }}" class="tr-filter grid-cols-1 md:grid-cols-3">
            <div>
                <label class="tr-label" for="cb-start">วันที่เริ่มต้น</label>
                <input type="date" id="cb-start" name="start_date" value="{{ $startDate ? $startDate->format('Y-m-d') : '' }}" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="cb-end">วันที่สิ้นสุด</label>
                <input type="date" id="cb-end" name="end_date" value="{{ $endDate ? $endDate->format('Y-m-d') : '' }}" class="tr-input">
            </div>
            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>
    </section>

    {{-- ตัวเลขสรุป --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Cashback รวม" icon="fa-coins" :value="'฿'.number_format($stats['total_cashback'] ?? 0, 2)" />
        <x-royal.kpi label="คำสั่งซื้อที่มี Cashback" icon="fa-bag-shopping" tone="info" :value="number_format($stats['total_orders'] ?? 0)" unit="คำสั่งซื้อ" />
        <x-royal.kpi label="Cashback เฉลี่ย" icon="fa-chart-simple" :value="'฿'.number_format($stats['average_cashback'] ?? 0, 2)" unit="/คำสั่งซื้อ" />
        <x-royal.kpi label="การตั้งค่าที่ใช้งาน" icon="fa-gear" tone="success" :value="number_format($stats['active_settings'] ?? 0)" unit="รายการ" />
    </div>

    <div class="grid lg:grid-cols-2 gap-4 md:gap-5">
        {{-- ตามประเภท --}}
        <x-royal.card title="Cashback ตามประเภท" icon="fa-chart-pie">
            @if(isset($stats['by_type']) && count($stats['by_type']) > 0)
                <dl class="tr-dl">
                    @foreach($stats['by_type'] as $type => $data)
                        <div>
                            <dt>
                                <b class="text-tr-ink">
                                    @if($type === 'global')
                                        Global Cashback
                                    @else
                                        Product Cashback
                                    @endif
                                </b>
                                <span class="block tr-hint">{{ number_format($data['count'] ?? 0) }} คำสั่งซื้อ</span>
                            </dt>
                            <dd class="tr-num text-lg">฿{{ number_format($data['total'] ?? 0, 2) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <x-royal.empty />
            @endif
        </x-royal.card>

        {{-- สินค้าสูงสุด --}}
        <x-royal.card title="สินค้า Cashback สูงสุด" hint="(Top 5)" icon="fa-trophy">
            @if(isset($stats['top_products']) && count($stats['top_products']) > 0)
                <dl class="tr-dl">
                    @foreach($stats['top_products'] as $index => $product)
                        <div>
                            <dt>
                                <b class="text-tr-ink"><span class="tr-num">{{ $index + 1 }}.</span> {{ $product['name'] ?? 'N/A' }}</b>
                                <span class="block tr-hint">{{ number_format($product['count'] ?? 0) }} ครั้ง</span>
                            </dt>
                            <dd class="tr-num text-lg">฿{{ number_format($product['total'] ?? 0, 2) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <x-royal.empty />
            @endif
        </x-royal.card>
    </div>

    {{-- แนวโน้มรายเดือน --}}
    <x-royal.card title="แนวโน้ม Cashback รายเดือน" icon="fa-calendar" flush>
        @if(isset($stats['monthly_trend']) && count($stats['monthly_trend']) > 0)
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>เดือน</th><th class="num">จำนวนคำสั่งซื้อ</th><th class="num">Cashback รวม</th><th class="num">Cashback เฉลี่ย</th></tr>
                    </thead>
                    <tbody>
                        @foreach($stats['monthly_trend'] as $month => $data)
                            <tr>
                                <td data-label="เดือน"><b>{{ $month }}</b></td>
                                <td data-label="จำนวนคำสั่งซื้อ" class="num">{{ number_format($data['count'] ?? 0) }}</td>
                                <td data-label="Cashback รวม" class="num"><b>฿{{ number_format($data['total'] ?? 0, 2) }}</b></td>
                                <td data-label="Cashback เฉลี่ย" class="num">฿{{ number_format($data['average'] ?? 0, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ยังไม่มีข้อมูลแนวโน้มรายเดือน" />
        @endif
    </x-royal.card>

    {{-- ผู้ใช้สูงสุด --}}
    <x-royal.card title="ผู้ใช้ที่ได้รับ Cashback สูงสุด" hint="(Top 10)" icon="fa-users" flush>
        @if(isset($stats['top_users']) && count($stats['top_users']) > 0)
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>อันดับ</th><th>ผู้ใช้</th><th class="num">จำนวนคำสั่งซื้อ</th><th class="num">Cashback รวม</th></tr>
                    </thead>
                    <tbody>
                        @foreach($stats['top_users'] as $index => $user)
                            <tr>
                                <td data-label="อันดับ" class="tr-num"><b>{{ $index + 1 }}</b></td>
                                <td data-label="ผู้ใช้"><span class="block">{{ $user['name'] ?? 'N/A' }}<span class="sub">{{ $user['email'] ?? '' }}</span></span></td>
                                <td data-label="จำนวนคำสั่งซื้อ" class="num">{{ number_format($user['count'] ?? 0) }}</td>
                                <td data-label="Cashback รวม" class="num"><b>฿{{ number_format($user['total'] ?? 0, 2) }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ยังไม่มีข้อมูลผู้ใช้" icon="fa-users" />
        @endif
    </x-royal.card>

    {{-- ส่งออกรายงาน (ยังไม่เปิดใช้จริง) --}}
    <x-royal.card title="ส่งออกรายงาน" icon="fa-download">
        <div class="flex flex-wrap gap-3" x-data="{ soon() { this.$dispatch('notify', { type: 'info', message: 'ฟีเจอร์นี้จะพัฒนาในอนาคต' }) } }">
            <button type="button" class="tr-btn" @click="soon()"><i class="fas fa-file-excel" aria-hidden="true"></i> Excel</button>
            <button type="button" class="tr-btn" @click="soon()"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</button>
            <button type="button" class="tr-btn" @click="soon()"><i class="fas fa-envelope" aria-hidden="true"></i> ส่งอีเมล</button>
        </div>
    </x-royal.card>
</div>
@endsection
