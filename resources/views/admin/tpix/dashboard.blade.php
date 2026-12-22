@extends('layouts.admin-royal')

@section('title', 'TPIX Blockchain Dashboard')

@section('content')
@php($trOffline = ! empty($networkInfo['error']))
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="TPIX Blockchain Dashboard" icon="fa-cubes" sub="ภาพรวมระบบ TPIX Blockchain และ Smart Contracts">
        <a href="{{ route('admin.tpix.network-status') }}" class="tr-btn"><i class="fas fa-network-wired" aria-hidden="true"></i>สถานะเครือข่าย</a>
        <a href="{{ route('admin.tpix.settings') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i>ตั้งค่า</a>
    </x-royal.page-header>

    @if($trOffline)
        <x-royal.alert tone="warning">เชื่อมต่อ TPIX Blockchain ไม่ได้ ตัวเลขที่แสดงมาจากฐานข้อมูลเท่านั้น</x-royal.alert>
    @endif

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ยอดในระบบทั้งหมด" :value="number_format($stats['total_balance'], 2)" unit="TPIX" icon="fa-wallet" :href="route('admin.tpix.wallets')" />
        <x-royal.kpi label="ฝากรอดำเนินการ" :value="number_format($stats['deposits_pending'])" unit="รายการ" icon="fa-arrow-down" tone="success" :href="route('admin.tpix.transactions', ['type' => 'deposit', 'status' => 'pending'])" />
        <x-royal.kpi label="ถอนรอดำเนินการ" :value="number_format($stats['withdrawals_pending'])" unit="รายการ" icon="fa-arrow-up" tone="warning" :href="route('admin.tpix.transactions', ['type' => 'withdrawal', 'status' => 'pending'])" />
        <x-royal.kpi label="Current Block" :value="number_format($stats['current_block'])" icon="fa-cube" tone="info" :note="'Chain ID: '.($networkInfo['chainId'] ?? 'N/A')" />
        <x-royal.kpi label="Total Supply (TPIX)" :value="number_format($stats['total_supply'])" icon="fa-coins" />
        <x-royal.kpi label="กระเป๋าทั้งหมด" :value="number_format($stats['total_wallets'])" icon="fa-users" :note="number_format($stats['active_wallets']).' ใช้งาน'" />
        <x-royal.kpi label="ธุรกรรม 24 ชม." :value="number_format($stats['transactions_24h'])" unit="รายการ" icon="fa-right-left" />
        <x-royal.kpi label="ปริมาณ 24 ชม." :value="number_format($stats['volume_24h'], 2)" unit="TPIX" icon="fa-chart-simple" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <x-royal.card class="xl:col-span-2" title="ปริมาณการทำธุรกรรม (30 วันล่าสุด)" icon="fa-chart-line">
            @if($volumeData->isEmpty())
                <x-royal.empty title="ยังไม่มีธุรกรรมที่ยืนยันใน 30 วันนี้" icon="fa-chart-line" />
            @else
                <div class="relative h-80"><canvas id="volumeChart" role="img" aria-label="กราฟปริมาณธุรกรรม 30 วันล่าสุด"></canvas></div>
            @endif
        </x-royal.card>

        <x-royal.card title="Top 10 กระเป๋า" icon="fa-trophy">
            <x-slot:actions>
                <a href="{{ route('admin.tpix.wallets', ['sort' => 'balance', 'order' => 'desc']) }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </x-slot:actions>
            @forelse($topWallets as $index => $wallet)
                <div class="flex items-center justify-between gap-3 py-2 border-b border-tr-line last:border-0">
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-tr-ink truncate"><span class="text-tr-gold-ink mr-2">#{{ $index + 1 }}</span>{{ $wallet->user->name ?? 'ไม่ทราบชื่อ' }}</div>
                        <div class="text-xs text-tr-muted font-mono truncate">{{ \Illuminate\Support\Str::limit($wallet->address, 20) }}</div>
                    </div>
                    <div class="tr-num text-sm font-bold text-tr-ink flex-none">{{ number_format($wallet->balance, 2) }} TPIX</div>
                </div>
            @empty
                <x-royal.empty title="ไม่มีข้อมูลกระเป๋า" icon="fa-wallet" />
            @endforelse
        </x-royal.card>
    </div>

    <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-bolt" :flush="true">
        <x-slot:actions>
            <a href="{{ route('admin.tpix.transactions') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </x-slot:actions>
        @if($recentTransactions->isEmpty())
            <x-royal.empty title="ไม่มีธุรกรรมล่าสุด" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ประเภท</th><th>ผู้ใช้</th><th class="num">จำนวน</th><th>สถานะ</th><th>เวลา</th></tr></thead>
                    <tbody>
                        @foreach($recentTransactions as $tx)
                            <tr>
                                <td data-label="ประเภท">@include('admin.tpix.partials.badges', ['part' => 'type'])</td>
                                <td data-label="ผู้ใช้"><span>{{ $tx->user->name ?? 'ไม่ทราบชื่อ' }}<span class="sub">{{ $tx->user->email ?? '-' }}</span></span></td>
                                <td data-label="จำนวน" class="num"><b>{{ number_format($tx->amount, 4) }}</b> TPIX</td>
                                <td data-label="สถานะ">@include('admin.tpix.partials.badges', ['part' => 'status'])</td>
                                <td data-label="เวลา">{{ $tx->created_at->locale('th')->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('volumeChart');
    if (!el || typeof Chart === 'undefined') return;
    const css = (n) => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
    new Chart(el, {
        type: 'line',
        data: {
            labels: @json($volumeData->pluck('date')->map(fn ($d) => \Carbon\Carbon::parse($d)->format('d/m'))),
            datasets: [{ label: 'Volume (TPIX)', data: @json($volumeData->pluck('volume')), borderColor: css('--tr-chart'), backgroundColor: css('--tr-chart'), tension: 0.3 }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { labels: { color: css('--tr-muted') } } },
            scales: {
                y: { beginAtZero: true, ticks: { color: css('--tr-muted') }, grid: { color: css('--tr-line') } },
                x: { ticks: { color: css('--tr-muted') }, grid: { color: css('--tr-line') } },
            },
        },
    });
});
</script>
@endpush
