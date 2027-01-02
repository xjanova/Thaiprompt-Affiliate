@extends('layouts.admin-royal')

@section('title', 'รายได้แพลตฟอร์ม')

@section('content')
@php
    use App\Services\Analytics\PlatformIncome;
    use App\Support\Analytics\Period;

    $trWalletIcon = ['fee' => 'fa-coins', 'gp_central' => 'fa-coins', 'vat' => 'fa-receipt', 'mlm_pool' => 'fa-users', 'admin_shop' => 'fa-store', 'admin_services' => 'fa-bell-concierge', 'refund_pool' => 'fa-rotate-left', 'withholding_tax' => 'fa-landmark', 'rank_bonus' => 'fa-gift', 'seller_escrow' => 'fa-hourglass-half'];
    $metric = fn (string $label, string $key, bool $up, string $note) => ['label' => $label, 'value' => $now[$key], 'previous' => $before[$key], 'change' => Period::change($now[$key], $before[$key]), 'format' => 'baht', 'up_is_good' => $up, 'note' => $note];
    $longest = max(array_merge([0.01], $now['by_revenue'], $now['by_cost']));
    $lines = fn (string $key, array $labels) => collect($now[$key])->filter(fn ($v) => abs($v) >= 0.01)->sortDesc()
        ->map(fn ($v, $k) => ['label' => $labels[$k], 'value' => ($v < 0 ? '-' : '').'฿'.number_format(abs($v), 2), 'share' => max(0, $v / $longest * 100), 'left' => 'ช่วงก่อน ฿'.number_format($before[$key][$k], 2)])->values()->all();
    $earned = $lines('by_revenue', PlatformIncome::REVENUE_LABELS);
    $spent = $lines('by_cost', PlatformIncome::COST_LABELS);
    $points = fn (array $totals, string $key) => array_map(fn ($b) => $b[$key], array_values($totals['buckets']));
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="รายได้แพลตฟอร์ม" icon="fa-chart-pie" sub="เฉพาะเงินที่เป็นของไทยพร้อม ไม่รวมเงินที่ถือไว้แทนผู้ขาย ภาษี และกองทุน" class="mb-0">
        <a href="{{ route('admin.platform-revenue.wallets.index') }}" class="tr-btn"><i class="fas fa-wallet" aria-hidden="true"></i>กระเป๋าเงิน</a>
        <a href="{{ route('admin.platform-revenue.reports') }}" class="tr-btn"><i class="fas fa-table" aria-hidden="true"></i>รายเดือน</a>
        <a href="{{ route('admin.platform-revenue.transactions') }}" class="tr-btn tr-btn-primary"><i class="fas fa-list" aria-hidden="true"></i>รายการธุรกรรม</a>
    </x-royal.page-header>

    <x-analytics.period :period="$period" />

    <div class="an-kpis is-three">
        <x-analytics.kpi :metric="$metric('คงเหลือหลังจ่ายส่วนแบ่ง', 'net', true, 'ยังไม่หักค่าเซิร์ฟเวอร์ ค่าแรง และภาษี')" hero />
        <x-analytics.kpi :metric="$metric('รายได้', 'revenue', true, 'GP ค่าธรรมเนียม ดูดวง และแพ็กเกจ')" />
        <x-analytics.kpi :metric="$metric('จ่ายออก', 'cost', false, 'ส่วนแบ่ง โปรโมชัน และค่าช่วยเหลือ')" />
    </div>

    <x-royal.card title="แนวโน้ม" icon="fa-chart-line">
        <x-analytics.line-chart :open="$period->isOpen()" title="รายได้แพลตฟอร์ม" :labels="array_values($period->buckets())" :previous-labels="array_values($period->buckets(true))" :series="[
            'revenue' => ['label' => 'รายได้', 'unit' => 'baht', 'now' => $points($now, 'revenue'), 'before' => $points($before, 'revenue')],
            'cost' => ['label' => 'จ่ายออก', 'unit' => 'baht', 'now' => $points($now, 'cost'), 'before' => $points($before, 'cost')],
        ]" />
    </x-royal.card>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="รายได้มาจากไหน" icon="fa-coins" flush>
            @if($earned === [])<x-royal.empty title="ยังไม่มีรายได้ในช่วงเวลานี้" icon="fa-coins" />@else<x-analytics.bars :items="$earned" />@endif
        </x-royal.card>
        <x-royal.card title="จ่ายไปกับอะไร" icon="fa-hand-holding-dollar" flush>
            @if($spent === [])<x-royal.empty title="ยังไม่มีรายจ่ายในช่วงเวลานี้" icon="fa-hand-holding-dollar" />@else<x-analytics.bars :items="$spent" cost />@endif
        </x-royal.card>

        @foreach([['เงินของไทยพร้อม', 'fa-wallet', $ownWallets], ['เงินที่ถือไว้แทนคนอื่น', 'fa-vault', $heldWallets]] as [$groupTitle, $groupIcon, $groupWallets])
            <x-royal.card :title="$groupTitle" :icon="$groupIcon" hint="ยอดตอนนี้" flush>
                <ul class="tr-list">
                    @foreach($groupWallets as $wallet)
                        <li><a href="{{ route('admin.platform-revenue.wallets.show', $wallet) }}">
                            <i class="fas {{ $trWalletIcon[$wallet->slug] ?? 'fa-piggy-bank' }}" aria-hidden="true"></i>
                            <span>{{ $wallet->name }}</span>
                            <b>฿{{ number_format($wallet->balance, 2) }}</b><i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </a></li>
                    @endforeach
                </ul>
                <div class="p-4"><div class="tr-total"><span class="text-tr-muted">รวม</span><b>฿{{ number_format($groupWallets->sum('balance'), 2) }}</b></div></div>
            </x-royal.card>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        {{-- คำขอถอนเงินที่รออนุมัติ (withdrawal_requests) --}}
        <x-royal.card title="คำขอถอนเงินรออนุมัติ" icon="fa-clock">
            <x-slot:actions>
                <a href="{{ route('admin.withdrawals.index') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </x-slot:actions>
            @if($pendingPayouts->isEmpty())
                <x-royal.empty title="ไม่มีคำขอถอนเงินรออนุมัติ" icon="fa-circle-check" />
            @else
                <div class="space-y-2">
                    @foreach($pendingPayouts as $payout)
                        <a href="{{ route('admin.withdrawals.show', $payout) }}" class="flex items-center justify-between gap-3 p-3 rounded-lg border border-tr-line hover:border-tr-gold-line">
                            <span class="min-w-0">
                                <span class="block font-medium text-tr-ink truncate"><i class="fas fa-user text-tr-gold-ink mr-2" aria-hidden="true"></i>{{ $payout->user->name ?? 'User #'.$payout->user_id }}</span>
                                <span class="block text-xs text-tr-muted truncate">{{ $payout->request_id }}</span>
                            </span>
                            <span class="text-right flex-none">
                                <b class="tr-num block text-tr-ink">฿{{ number_format($payout->net_amount, 2) }}</b>
                                <span class="block text-xs text-tr-muted">{{ $payout->created_at->locale('th')->diffForHumans() }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
            <div class="mt-4 pt-3 border-t border-tr-line flex justify-between text-sm">
                <span class="text-tr-muted">รอดำเนินการ: {{ $payoutStats['pending_count'] ?? 0 }} รายการ</span>
                <b class="tr-num text-tr-ink">฿{{ number_format($payoutStats['pending_amount'] ?? 0, 2) }}</b>
            </div>
        </x-royal.card>

        <x-royal.card title="สถานะหนี้" icon="fa-file-invoice-dollar">
            <x-slot:actions>
                <a href="{{ route('admin.platform-revenue.debts.index') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </x-slot:actions>
            <dl class="tr-dl">
                <div><dt><i class="fas fa-triangle-exclamation text-tr-danger mr-2" aria-hidden="true"></i>หนี้ค้างชำระ</dt><dd class="tr-num">{{ $debtStats['active']['count'] ?? 0 }} รายการ</dd></div>
                <div><dt><i class="fas fa-circle-check text-tr-success mr-2" aria-hidden="true"></i>ชำระแล้ว</dt><dd class="tr-num">{{ $debtStats['paid']['count'] ?? 0 }} รายการ</dd></div>
                <div><dt>ยอดหนี้คงค้าง</dt><dd class="tr-num">฿{{ number_format($debtStats['active']['amount'] ?? 0, 2) }}</dd></div>
                <div><dt>อัตราการเก็บหนี้</dt><dd class="tr-num">{{ number_format($debtStats['collection_rate'] ?? 0, 1) }}%</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-list" :flush="true">
        <x-slot:actions>
            <a href="{{ route('admin.platform-revenue.transactions') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </x-slot:actions>
        @if($recentTransactions->isEmpty())
            <x-royal.empty title="ไม่มีข้อมูล" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>กระเป๋า</th><th>ประเภท</th><th class="num">จำนวน</th><th>รายละเอียด</th><th>เวลา</th></tr></thead>
                    <tbody>
                        @foreach($recentTransactions as $tx)
                            <tr>
                                <td data-label="กระเป๋า">{{ $tx->wallet->name ?? '-' }}</td>
                                <td data-label="ประเภท">@include('admin.platform-revenue.partials.type')</td>
                                <td data-label="จำนวน" class="num">@include('admin.platform-revenue.partials.amount')</td>
                                <td data-label="รายละเอียด">{{ \Illuminate\Support\Str::limit($tx->description, 80) }}</td>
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
