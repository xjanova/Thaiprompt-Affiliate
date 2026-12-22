@extends('layouts.admin-royal')

@section('title', 'แดชบอร์ด')

@php
    use Illuminate\Support\Str;

    $thMonth = now()->locale('th')->translatedFormat('F');
    $thYear  = now()->year + 543;

    // ส่วนต่างเทียบเดือนก่อน เช่น "เพิ่มขึ้น 12.5% จากเดือนก่อน"
    $deltaNote = fn ($pct) => (float) $pct === 0.0
        ? null
        : ($pct > 0 ? 'เพิ่มขึ้น ' : 'ลดลง ').number_format(abs($pct), 1).'% จากเดือนก่อน';

    // งานที่รอแอดมิน: [ชื่อ, ไอคอน, จำนวน, ลิงก์]
    $queue = [
        ['คำขอถอนเงิน', 'fa-building-columns', $workQueue['withdrawals'], route('admin.withdrawals.pending')],
        ['สลิปรอตรวจ', 'fa-receipt', $workQueue['topup_slips'], route('admin.wallet-topup-slips.index')],
        ['ยืนยันบัญชี', 'fa-id-card', $workQueue['payout_accounts'], route('admin.payout-accounts.index')],
        ['ตรวจ KYC', 'fa-shield-halved', $workQueue['kyc'], route('admin.kyc.index')],
        ['Ticket เปิดอยู่', 'fa-headset', $workQueue['tickets'], route('admin.tickets.index')],
    ];

    // กราฟคอมมิชชันที่จ่าย: เรียงครบ 12 เดือนปฏิทิน เดือนที่ไม่มีรายการ = 0
    $paidByMonth = $monthlyRevenue->pluck('total', 'month');
    $months = collect(range(11, 0))->map(function ($ago) use ($paidByMonth) {
        $d = now()->startOfMonth()->subMonthsNoOverflow($ago)->locale('th');

        return ['label' => $d->translatedFormat('M'), 'full' => $d->translatedFormat('F').' '.($d->year + 543), 'total' => (float) ($paidByMonth[$d->format('Y-m')] ?? 0)];
    });
    $peak = (float) $months->max('total');
    // ปัดเพดานแกนเป็นเลขกลม (1, 2, 5 × 10^n ต่อช่อง) แบ่ง 4 ช่อง
    $rough = max($peak, 4) / 4;
    $mag = 10 ** floor(log10($rough));
    $step = collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $mag)->first(fn ($v) => $v >= $rough);
    $axisMax = $step * 4;

    // สัดส่วนสถานะคอมมิชชัน
    $segs = [
        ['label' => 'รอจ่าย',     'icon' => 'fa-clock',        'val' => (int) $commissionStatus['pending'],  'color' => 'var(--tr-gold-line)'],
        ['label' => 'อนุมัติแล้ว', 'icon' => 'fa-circle-check', 'val' => (int) $commissionStatus['approved'], 'color' => 'var(--tr-chart)'],
        ['label' => 'จ่ายแล้ว',    'icon' => 'fa-money-bill-transfer', 'val' => (int) $commissionStatus['paid'], 'color' => 'var(--tr-success)'],
        ['label' => 'ปฏิเสธ',      'icon' => 'fa-circle-xmark', 'val' => (int) $commissionStatus['rejected'], 'color' => 'var(--tr-danger)'],
    ];
    $segTotal = array_sum(array_column($segs, 'val'));

    $typeLabels = [
        'direct_referral' => 'แนะนำตรง', 'unilevel' => 'ยูนิเลเวล', 'unilevel_rollup' => 'ยูนิเลเวล (โรลอัพ)',
        'binary' => 'ไบนารี', 'binary_pair' => 'จับคู่ไบนารี', 'matching' => 'แมตชิ่ง', 'pool_bonus' => 'โบนัสกองกลาง',
    ];
    $priority = [
        'critical' => ['danger', 'fa-triangle-exclamation', 'วิกฤต'], 'high' => ['warning', 'fa-arrow-up', 'สูง'],
        'medium' => ['info', 'fa-minus', 'ปานกลาง'], 'low' => ['neutral', 'fa-arrow-down', 'ต่ำ'],
    ];
@endphp

@section('content')
<x-royal.page-header :title="'สวัสดี '.auth()->user()->name" :sub="'ภาพรวมระบบ · '.$thMonth.' '.$thYear">
    <a href="{{ route('admin.mlm.commissions.index', ['status' => 'pending']) }}" class="tr-btn tr-btn-primary">
        <i class="fas fa-coins" aria-hidden="true"></i> ออกรอบจ่ายคอมมิชชัน
    </a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ตัวเลขหลัก --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ผู้ใช้ทั้งหมด" :value="number_format($stats['total_users'])" unit="คน" icon="fa-users"
                     :note="$deltaNote($userGrowth)" :href="route('admin.users.index')" />
        <x-royal.kpi label="สมาชิกสายงาน" :value="number_format($stats['total_affiliates'])" unit="คน" icon="fa-sitemap"
                     :note="'ผ่านคุณสมบัติ '.number_format($stats['active_affiliates']).' คน'" :href="route('admin.mlm.members.index')" />
        <x-royal.kpi label="คอมมิชชันที่จ่ายแล้ว" :value="'฿'.number_format($stats['paid_commissions'], 2)" icon="fa-coins"
                     :note="$deltaNote($revenueGrowth)" :href="route('admin.mlm.commissions.index', ['status' => 'paid'])" />
        <x-royal.kpi label="คอมมิชชันรอจ่าย" :value="number_format($stats['pending_commissions'])" unit="รายการ" icon="fa-clock"
                     :note="'อนุมัติแล้ว '.number_format($stats['approved_commissions']).' รายการ'" :href="route('admin.mlm.commissions.index', ['status' => 'pending'])" />
    </div>

    {{-- งานที่ต้องทำ --}}
    <x-royal.card title="งานที่ต้องทำ" icon="fa-clipboard-list">
        <div class="grid sm:grid-cols-2 xl:grid-cols-5 gap-2 sm:gap-3">
            @foreach($queue as [$label, $icon, $count, $href])
                <a href="{{ $href }}" class="tr-option" style="text-decoration:none; color:inherit; align-items:center;">
                    <i class="fas {{ $icon }} text-tr-gold-ink text-xl w-7 text-center" aria-hidden="true"></i>
                    <span class="flex-1 min-w-0">{{ $label }}</span>
                    <span class="whitespace-nowrap"><b class="tr-num text-lg">{{ number_format($count) }}</b> <span class="tr-hint">รายการ</span></span>
                    <i class="fas fa-chevron-right text-xs text-tr-muted" aria-hidden="true"></i>
                </a>
            @endforeach
        </div>
    </x-royal.card>

    {{-- กราฟ --}}
    <div class="grid lg:grid-cols-5 gap-4 md:gap-5">
        <x-royal.card title="คอมมิชชันที่จ่ายรายเดือน" hint="(12 เดือน)" icon="fa-chart-column" class="lg:col-span-3">
            @if($peak > 0)
                <div class="pt-3" role="group" aria-label="กราฟแท่งคอมมิชชันที่จ่ายรายเดือน 12 เดือนล่าสุด">
                    <div class="tr-bars">
                        @foreach([4, 3, 2, 1] as $n)
                            <span class="grid-l" style="top:{{ 100 - $n * 25 }}%" aria-hidden="true"><span>{{ number_format($step * $n) }}</span></span>
                        @endforeach
                        @foreach($months as $m)
                            <div class="tr-bar" tabindex="0" aria-label="{{ $m['full'] }} ฿{{ number_format($m['total'], 2) }}">
                                <i style="height:{{ round($m['total'] / $axisMax * 100, 2) }}%"></i>
                                <span class="tip" aria-hidden="true">{{ $m['full'] }}<br><b class="tr-num">฿{{ number_format($m['total'], 2) }}</b></span>
                            </div>
                        @endforeach
                    </div>
                    <div class="tr-bars-x" aria-hidden="true">
                        @foreach($months as $i => $m)<span class="{{ $i % 2 ? '' : 'invisible sm:visible' }}">{{ $m['label'] }}</span>@endforeach
                    </div>
                    <p class="tr-hint mt-3 mb-0">รวม 12 เดือน <b class="tr-num text-tr-ink">฿{{ number_format($months->sum('total'), 2) }}</b></p>
                </div>
            @else
                <x-royal.empty icon="fa-chart-column" title="ยังไม่มีคอมมิชชันที่จ่ายแล้วใน 12 เดือนนี้" />
            @endif
        </x-royal.card>

        <x-royal.card title="สถานะคอมมิชชัน" icon="fa-chart-pie" class="lg:col-span-2">
            <div class="flex flex-wrap items-center justify-center gap-6">
                <div class="relative w-40 h-40 flex-none">
                    <svg viewBox="0 0 42 42" class="w-full h-full -rotate-90" aria-hidden="true">
                        <circle cx="21" cy="21" r="16" fill="none" stroke="var(--tr-line)" stroke-width="6" />
                        @php($offset = 0)
                        @foreach($segs as $s)
                            @continue($s['val'] === 0)
                            @php($pct = $s['val'] / $segTotal * 100)
                            <circle cx="21" cy="21" r="16" fill="none" stroke="{{ $s['color'] }}" stroke-width="6" pathLength="100"
                                    stroke-dasharray="{{ round(max($pct - ($pct < 100 ? 0.9 : 0), 0.4), 2) }} 100" stroke-dashoffset="{{ round(-$offset, 2) }}" />
                            @php($offset += $pct)
                        @endforeach
                    </svg>
                    <div class="absolute inset-0 flex flex-col items-center justify-center">
                        <span class="tr-hint">รวม</span>
                        <b class="tr-num text-xl leading-tight">{{ number_format($segTotal) }}</b>
                        <span class="tr-hint">รายการ</span>
                    </div>
                </div>
                <ul class="flex-1 min-w-[190px] space-y-2.5" style="list-style:none; margin:0; padding:0;">
                    @foreach($segs as $s)
                        <li class="flex items-center gap-2.5">
                            <i class="fas {{ $s['icon'] }} w-4 text-center" style="color:{{ $s['color'] }}" aria-hidden="true"></i>
                            <span class="flex-1">{{ $s['label'] }}</span>
                            <b class="tr-num">{{ number_format($s['val']) }}</b>
                            <span class="tr-num tr-hint w-14 text-right">{{ $segTotal ? number_format($s['val'] / $segTotal * 100, 1) : '0.0' }}%</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </x-royal.card>
    </div>

    {{-- รายการล่าสุด --}}
    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        <x-royal.card title="คอมมิชชันล่าสุด" icon="fa-coins" flush>
            <x-slot:actions><a class="tr-link" href="{{ route('admin.mlm.commissions.index') }}">ดูทั้งหมด</a></x-slot:actions>
            @if($recentCommissions->isEmpty())
                <x-royal.empty icon="fa-coins" title="ยังไม่มีคอมมิชชัน" />
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>สมาชิก</th><th>ประเภท</th><th class="num">จำนวนเงิน</th><th>สถานะ</th><th>วันที่</th></tr></thead>
                        <tbody>
                            @foreach($recentCommissions->take(6) as $c)
                                <tr>
                                    <td data-label="สมาชิก">{{ $c->member->user->name ?? '—' }}</td>
                                    <td data-label="ประเภท">{{ $typeLabels[$c->type] ?? $c->type }}</td>
                                    <td data-label="จำนวนเงิน" class="num"><b>฿{{ number_format($c->commission_amount, 2) }}</b></td>
                                    <td data-label="สถานะ"><x-royal.status :value="$c->status" :label="['pending' => 'รอจ่าย', 'paid' => 'จ่ายแล้ว'][$c->status] ?? null" /></td>
                                    <td data-label="วันที่" class="whitespace-nowrap">{{ $c->created_at?->format('d/m/Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-royal.card>

        <x-royal.card title="Ticket ล่าสุด" icon="fa-headset" flush>
            <x-slot:actions><a class="tr-link" href="{{ route('admin.tickets.index') }}">ดูทั้งหมด</a></x-slot:actions>
            @if($recentTickets->isEmpty())
                <x-royal.empty icon="fa-headset" title="ยังไม่มี Ticket" />
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>หัวข้อ</th><th>ผู้แจ้ง</th><th>ความสำคัญ</th><th>แจ้งเมื่อ</th></tr></thead>
                        <tbody>
                            @foreach($recentTickets as $t)
                                @php($pr = $priority[$t->priority] ?? ['neutral', 'fa-circle', $t->priority])
                                <tr>
                                    <td data-label="หัวข้อ">
                                        <a class="tr-link" href="{{ route('admin.tickets.show', $t->id) }}">{{ Str::limit($t->subject, 42) }}<span class="sub">#{{ $t->ticket_number }}</span></a>
                                    </td>
                                    <td data-label="ผู้แจ้ง">{{ $t->user->name ?? '—' }}</td>
                                    <td data-label="ความสำคัญ"><x-royal.status :tone="$pr[0]" :icon="$pr[1]" :label="$pr[2]" /></td>
                                    <td data-label="แจ้งเมื่อ" class="whitespace-nowrap">{{ $t->created_at->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-royal.card>
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        {{-- สมาชิกยอดสูงสุด (เรียงตาม PV) --}}
        <x-royal.card title="สมาชิกสายงานยอดสูงสุด" icon="fa-trophy" flush>
            @if($topAffiliates->isEmpty())
                <x-royal.empty icon="fa-trophy" />
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>อันดับ</th><th>สมาชิก</th><th class="num">แนะนำตรง</th><th class="num">รายได้รวม</th></tr></thead>
                        <tbody>
                            @foreach($topAffiliates as $i => $m)
                                <tr>
                                    <td data-label="อันดับ" class="tr-num"><b>{{ $i + 1 }}</b></td>
                                    <td data-label="สมาชิก">{{ $m->user->name ?? '—' }}</td>
                                    <td data-label="แนะนำตรง" class="num">{{ number_format($m->total_direct_referrals ?? 0) }} คน</td>
                                    <td data-label="รายได้รวม" class="num"><b>฿{{ number_format($m->total_earnings ?? 0, 2) }}</b></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-royal.card>

        {{-- เมนูลัด --}}
        <x-royal.card title="เมนูลัด" icon="fa-bolt">
            <div class="grid grid-cols-2 md:grid-cols-3 gap-2 sm:gap-3">
                @foreach([
                    ['fa-user-plus', 'เพิ่มผู้ใช้', route('admin.users.create')],
                    ['fa-circle-check', 'อนุมัติคอมมิชชัน', route('admin.mlm.commissions.index', ['status' => 'pending'])],
                    ['fa-bitcoin-sign', 'ถอนเงินคริปโต', route('admin.crypto.withdrawals')],
                    ['fa-headset', 'Tickets', route('admin.tickets.index')],
                    ['fa-shield-halved', 'ตรวจ KYC', route('admin.kyc.index')],
                    ['fa-sitemap', 'ผังสายงาน', route('admin.mlm.genealogy.index')],
                ] as [$icon, $label, $href])
                    <a href="{{ $href }}" class="tr-option" style="text-decoration:none; color:inherit; align-items:center;">
                        <i class="fas {{ $icon }} text-tr-gold-ink w-5 text-center" aria-hidden="true"></i><span class="min-w-0">{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        </x-royal.card>
    </div>

    {{-- ราคาคริปโต (เมื่อมีข้อมูล) --}}
    @if(! empty($cryptoRates))
        <x-royal.card title="ราคาคริปโตปัจจุบัน" icon="fa-bitcoin-sign">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3">
                @foreach($cryptoRates as $symbol => $rate)
                    @php($up = ($rate['change_24h'] ?? 0) >= 0)
                    <a href="{{ route('admin.crypto.currencies') }}" class="tr-option flex-col" style="text-decoration:none; color:inherit; gap:4px;">
                        <span class="flex w-full items-center justify-between gap-2"><b>{{ $symbol }}</b>
                            <x-royal.status :tone="$up ? 'success' : 'danger'" :icon="$up ? 'fa-arrow-up' : 'fa-arrow-down'" :label="number_format(abs($rate['change_24h'] ?? 0), 2).'%'" /></span>
                        <b class="tr-num text-lg">฿{{ number_format($rate['price'] ?? 0, 2) }}</b>
                        <span class="tr-hint">ปริมาณ 24 ชม. ฿{{ number_format($rate['volume_24h'] ?? 0, 0) }}</span>
                    </a>
                @endforeach
            </div>
        </x-royal.card>
    @endif
</div>
@endsection
