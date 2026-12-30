@extends('layouts.admin-royal')

@section('title', 'แดชบอร์ด')

@php
    use Illuminate\Support\Str;

    $thMonth = now()->locale('th')->translatedFormat('F');
    $thYear  = now()->year + 543;

    // ส่วนต่างของเดือนนี้เทียบเดือนก่อนถึงวันเดียวกัน (null = เดือนก่อนไม่มียอดให้เทียบ)
    $deltaNote = fn ($what, $pct) => $pct === null || (float) $pct === 0.0
        ? null
        : 'เดือนนี้'.$what.($pct > 0 ? 'มากขึ้น ' : 'น้อยลง ').number_format(abs($pct), 1).'% เทียบเดือนก่อนถึงวันเดียวกัน';

    // คิวงานที่รอแอดมิน (ลำดับ = ลำดับแท็บ)
    $queues = [
        'withdrawals'     => ['label' => 'ถอนเงิน', 'icon' => 'fa-money-bill-transfer', 'url' => route('admin.withdrawals.pending'), 'empty' => 'ไม่มีคำขอถอนเงินรออนุมัติ'],
        'topup_slips'     => ['label' => 'สลิปเติมเงิน', 'icon' => 'fa-receipt', 'url' => route('admin.wallet-topup-slips.index'), 'empty' => 'ไม่มีสลิปรอตรวจ'],
        'payout_accounts' => ['label' => 'บัญชีรับเงิน', 'icon' => 'fa-building-columns', 'url' => route('admin.payout-accounts.index'), 'empty' => 'ไม่มีบัญชีรอยืนยัน'],
        'store_vat_requests' => ['label' => 'คำขอ VAT ร้าน', 'icon' => 'fa-file-invoice', 'url' => route('admin.store-vat-requests.index'), 'empty' => 'ไม่มีคำขอ VAT รอตรวจ'],
        'kyc'             => ['label' => 'KYC', 'icon' => 'fa-id-card', 'url' => route('admin.kyc.index'), 'empty' => 'ไม่มี KYC รอตรวจ'],
        'tickets'         => ['label' => 'Ticket', 'icon' => 'fa-headset', 'url' => route('admin.tickets.index', ['status' => 'awaiting_staff']), 'empty' => 'ไม่มี Ticket ที่รอตอบ'],
        'shop_order_cases' => ['label' => 'ร้านปฏิเสธออเดอร์', 'icon' => 'fa-store-slash', 'url' => route('admin.shop-order-cases.index'), 'empty' => 'ไม่มีเรื่องร้านปฏิเสธออเดอร์รอพิจารณา'],
        'owner_payouts'   => ['label' => 'ถอนรายได้บอท', 'icon' => 'fa-robot', 'url' => route('admin.owner-payouts.index'), 'empty' => 'ไม่มีคำขอถอนรายได้บอทรอโอน'],
    ];
    $firstQueue = collect($queues)->keys()->first(fn ($k) => $workQueue[$k] > 0) ?? 'withdrawals';
    $waiting = array_sum($workQueue);

    // กราฟคอมมิชชันที่จ่าย: เรียงครบ 12 เดือนปฏิทิน เดือนที่ไม่มีรายการ = 0
    $paidByMonth = $monthlyRevenue->pluck('total', 'month');
    $months = collect(range(11, 0))->map(function ($ago) use ($paidByMonth) {
        $d = now()->startOfMonth()->subMonthsNoOverflow($ago)->locale('th');

        return ['label' => $d->translatedFormat('M'), 'full' => $d->translatedFormat('F').' '.($d->year + 543), 'total' => (float) ($paidByMonth[$d->format('Y-m')] ?? 0)];
    });

    // 30 วันล่าสุด: คอมมิชชันที่เกิดขึ้นรายวัน (ทุกสถานะ) วันที่ไม่มีรายการ = 0
    $byDay = $dailyCommissions->pluck('total', 'date');
    $days = collect(range(29, 0))->map(function ($ago) use ($byDay) {
        $d = now()->startOfDay()->subDays($ago)->locale('th');

        return ['label' => $d->format('j'), 'full' => $d->translatedFormat('j F').' '.($d->year + 543), 'total' => (float) ($byDay[$d->format('Y-m-d')] ?? 0)];
    });

    // ปัดเพดานแกนเป็นเลขกลม (1, 2, 5 × 10^n ต่อช่อง) แบ่ง 4 ช่อง
    $axis = function ($rows) {
        $rough = max((float) $rows->max('total'), 4) / 4;
        $mag = 10 ** floor(log10($rough));

        return collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $mag)->first(fn ($v) => $v >= $rough);
    };
    $charts = [
        '12m' => ['tab' => '12 เดือน', 'title' => 'คอมมิชชันที่จ่ายแล้ว รายเดือน', 'rows' => $months, 'step' => $axis($months), 'every' => 2, 'none' => 'ยังไม่มีคอมมิชชันที่จ่ายแล้วใน 12 เดือนนี้'],
        '30d' => ['tab' => '30 วัน', 'title' => 'คอมมิชชันที่เกิดขึ้น รายวัน', 'rows' => $days, 'step' => $axis($days), 'every' => 5, 'none' => 'ยังไม่มีคอมมิชชันใน 30 วันนี้'],
    ];

    // สัดส่วนสถานะคอมมิชชัน
    $segs = [
        ['label' => 'รอจ่าย',     'icon' => 'fa-clock',        'val' => (int) $commissionStatus['pending'],  'color' => 'var(--tr-gold-line)', 'status' => 'pending'],
        ['label' => 'อนุมัติแล้ว', 'icon' => 'fa-circle-check', 'val' => (int) $commissionStatus['approved'], 'color' => 'var(--tr-chart)', 'status' => 'approved'],
        ['label' => 'จ่ายแล้ว',    'icon' => 'fa-money-bill-transfer', 'val' => (int) $commissionStatus['paid'], 'color' => 'var(--tr-success)', 'status' => 'paid'],
        ['label' => 'ปฏิเสธ',      'icon' => 'fa-circle-xmark', 'val' => (int) $commissionStatus['rejected'], 'color' => 'var(--tr-danger)', 'status' => 'rejected'],
    ];
    $segTotal = array_sum(array_column($segs, 'val'));

    // ชื่อชุดเดียวกับหน้ารายการคอมมิชชัน
    $typeLabels = [
        'unilevel_direct' => 'ยูนิเลเวล (ชั้นตรง)', 'unilevel_indirect' => 'ยูนิเลเวล (ชั้นลึก)', 'unilevel_rollup' => 'ยูนิเลเวล (Roll-up)',
        'binary_pair' => 'ไบนารี (จับคู่)', 'binary_matching' => 'ไบนารี (Matching)', 'sponsor_bonus' => 'โบนัสผู้แนะนำ',
        'rank_bonus' => 'โบนัสตำแหน่ง', 'leadership_bonus' => 'โบนัสผู้นำ', 'matching_bonus' => 'Matching โบนัส',
        'pool_bonus' => 'โบนัสกองกลาง', 'direct_referral' => 'แนะนำตรง',
    ];
    $priority = [
        'critical' => ['danger', 'fa-triangle-exclamation', 'วิกฤต'], 'high' => ['warning', 'fa-arrow-up', 'สูง'],
        'medium' => ['info', 'fa-minus', 'ปานกลาง'], 'low' => ['neutral', 'fa-arrow-down', 'ต่ำ'],
    ];
@endphp

@section('content')
<x-royal.page-header title="งานที่รอดำเนินการ" icon="fa-inbox" :sub="'สวัสดี '.auth()->user()->name.' · '.$thMonth.' '.$thYear">
    <a href="{{ route('admin.mlm.commissions.index', ['status' => 'pending']) }}" class="tr-btn">
        <i class="fas fa-coins" aria-hidden="true"></i> ออกรอบจ่ายคอมมิชชัน
    </a>
    <span id="work-start" class="contents">
        @if($waiting)
            <a href="{{ $queues[$firstQueue]['url'] }}" class="tr-btn tr-btn-gold"><i class="fas fa-play" aria-hidden="true"></i> <span>เริ่มตรวจงาน (<span data-work-count="*">{{ number_format($waiting) }}</span>)</span></a>
        @endif
    </span>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    @if($todayMetrics)
        <section aria-labelledby="today-title">
            <div class="flex items-center justify-between gap-3 mb-2">
                <h2 id="today-title" class="font-semibold text-tr-ink">วันนี้ของไทยพร้อม <span class="tr-hint" style="font-weight:400;">เทียบเมื่อวานเวลาเดียวกัน</span></h2>
                <a href="{{ route('admin.unified-reports.executive') }}" class="tr-link inline-flex items-center gap-2 min-h-[44px] whitespace-nowrap">ดูภาพรวม <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </div>
            <div class="an-kpis is-four">
                @foreach(['sales', 'income', 'orders', 'members'] as $key)
                    <x-analytics.kpi :metric="$todayMetrics[$key]" />
                @endforeach
            </div>
        </section>
    @endif

    <x-royal.stats :items="[
        ['label' => 'ผู้ใช้', 'value' => number_format($stats['total_users']), 'icon' => 'fa-users', 'note' => $deltaNote('สมัคร', $userGrowth), 'href' => route('admin.users.index')],
        ['label' => 'สมาชิกสายงาน', 'value' => number_format($stats['total_affiliates']), 'icon' => 'fa-sitemap', 'note' => 'ผ่านคุณสมบัติ '.number_format($stats['active_affiliates']).' คน', 'href' => route('admin.mlm.members.index')],
        ['label' => 'จ่ายคอมมิชชันแล้ว', 'value' => '฿'.number_format($stats['paid_commissions'], 2), 'icon' => 'fa-coins', 'note' => $deltaNote('จ่าย', $revenueGrowth), 'href' => route('admin.mlm.commissions.index', ['status' => 'paid'])],
        ['label' => 'คอมมิชชันรอจ่าย', 'value' => number_format($stats['pending_commissions']), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'note' => 'อนุมัติแล้ว '.number_format($stats['approved_commissions']).' รายการ', 'href' => route('admin.mlm.commissions.index', ['status' => 'pending'])],
    ]" />

    {{-- คิวงาน: แท็บละเรื่อง เก่าสุดก่อน
     | กระดิ่งแจ้งจำนวนงานค้างใหม่ (tp-work-counts) แล้วไม่ตรงกับที่แสดงอยู่ → ดึงตารางชุดใหม่มาแทนที่เดิม ไม่ต้องโหลดทั้งหน้า
     --}}
    <section class="tr-card" id="work-queue" @tp-work-counts.window="sync($event.detail)" x-data="{
        tab: @js($firstQueue), seen: @js($workQueue), busy: false,
        async sync(counts) {
            if (this.busy || !Object.keys(this.seen).some(k => counts[k] !== undefined && Number(counts[k]) !== Number(this.seen[k]))) return;
            this.busy = true;
            try {
                const r = await fetch(location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
                if (!r.ok || r.redirected) return;
                const page = new DOMParser().parseFromString(await r.text(), 'text/html'), keep = this.tab;
                const fresh = page.getElementById('work-queue'), start = page.getElementById('work-start');
                if (!fresh || !start) return;
                document.getElementById('work-start').replaceWith(document.adoptNode(start));
                document.getElementById('work-queue').replaceWith(document.adoptNode(fresh));
                setTimeout(() => document.getElementById('tab-' + keep)?.click());
            } catch (e) { /* เน็ตหลุด: ตัวเลขยังถูก ตารางรอรอบหน้า */ } finally { this.busy = false; }
        } }">
        <div class="tr-tabs" role="tablist" aria-label="คิวงานที่รอตรวจ">
            @foreach($queues as $key => $q)
                <button type="button" role="tab" class="tr-tab" id="tab-{{ $key }}" aria-controls="queue-{{ $key }}" :aria-selected="tab === '{{ $key }}'" aria-selected="{{ $key === $firstQueue ? 'true' : 'false' }}" @click="tab = '{{ $key }}'">
                    <i class="fas {{ $q['icon'] }}" aria-hidden="true"></i> {{ $q['label'] }}
                    <span class="tr-count{{ $workQueue[$key] > 0 ? ' is-hot' : '' }}" data-work-count="{{ $key }}">{{ number_format($workQueue[$key]) }}</span>
                </button>
            @endforeach
        </div>
        @foreach($queues as $key => $q)
            @php($rows = $queueRows[$key])
            <div role="tabpanel" id="queue-{{ $key }}" aria-labelledby="tab-{{ $key }}" x-show="tab === '{{ $key }}'" @if($key !== $firstQueue) x-cloak @endif>
                @if($rows === null)
                    <x-royal.empty icon="fa-lock" title="ต้องมีสิทธิ์อนุมัติการเงินจึงจะเห็นรายการ" :text="'มีงานรออยู่ '.number_format($workQueue[$key]).' รายการ'" />
                @elseif($rows->isEmpty())
                    <x-royal.empty icon="fa-circle-check" :title="$q['empty']" text="ทำครบแล้ว" />
                @else
                    <div class="tr-table-wrap">
                        <table class="tr-table">
                            <thead>
                                <tr>
                                    @switch($key)
                                        @case('withdrawals')<th>เลขคำขอ</th><th>ผู้ขอ</th><th>บัญชีปลายทาง</th><th>การยืนยัน</th><th class="num">ยอดสุทธิ</th><th>เวลาที่ขอ</th>@break
                                        @case('topup_slips')<th>เลขรายการ</th><th>ผู้เติม</th><th>สถานะ</th><th class="num">ยอดเติม</th><th>เวลาที่ส่ง</th>@break
                                        @case('payout_accounts')<th>เจ้าของบัญชี</th><th>บัญชี</th><th>ชื่อบัญชี</th><th>เวลาที่ส่ง</th>@break
                                        @case('store_vat_requests')<th>ร้าน</th><th>ชื่อตามทะเบียน</th><th>เลขผู้เสียภาษี</th><th>เวลาที่ส่ง</th>@break
                                        @case('kyc')<th>ผู้ยื่น</th><th>วิธียืนยัน</th><th>เวลาที่ยื่น</th>@break
                                        @case('tickets')<th>หัวข้อ</th><th>ผู้แจ้ง</th><th>ความสำคัญ</th><th>เวลาที่แจ้ง</th>@break
                                        @case('shop_order_cases')<th>ออเดอร์</th><th>ร้าน</th><th>เหตุผล</th><th class="num">ยอดที่จ่าย</th><th>เข้าคิวเมื่อ</th>@break
                                        @case('owner_payouts')<th>คำขอ</th><th>เจ้าของบอท</th><th>บัญชีปลายทาง</th><th class="num">ยอดที่ต้องโอน</th><th>เวลาที่ขอ</th>@break
                                    @endswitch
                                    <th class="act">ดำเนินการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $r)
                                    @php($href = $q['url'])
                                    <tr>
                                        @switch($key)
                                            @case('withdrawals')
                                                @php($href = route('admin.withdrawals.pending', ['open' => $r->id]))
                                                <td data-label="เลขคำขอ"><b title="{{ $r->request_id }}">{{ Str::limit($r->request_id, 14) }}</b></td>
                                                <td data-label="ผู้ขอ">{{ $r->user->name ?? '—' }}</td>
                                                <td data-label="บัญชีปลายทาง">{{ $r->paymentMethod ? ($r->paymentMethod->bank_name ?: $r->paymentMethod->type_label) : '—' }} <span class="tr-num text-tr-muted">{{ $r->paymentMethod?->account_number ? $r->paymentMethod->masked_account_number : '' }}</span></td>
                                                <td data-label="การยืนยัน">@if($r->paymentMethod?->is_verified)<x-royal.status value="verified" />@else<x-royal.status tone="danger" icon="fa-circle-xmark" label="ยังไม่ยืนยัน" />@endif</td>
                                                <td data-label="ยอดสุทธิ" class="num"><b>฿{{ number_format($r->net_amount, 2) }}</b></td>
                                                <td data-label="เวลาที่ขอ" class="whitespace-nowrap">{{ $r->created_at?->format('d/m/Y H:i') }}</td>
                                                @break
                                            @case('topup_slips')
                                                @php($href = route('admin.wallet-topup-slips.index', ['open' => $r->id]))
                                                <td data-label="เลขรายการ"><b title="{{ $r->transaction_id }}">{{ Str::limit($r->transaction_id, 18) }}</b></td>
                                                <td data-label="ผู้เติม">{{ $r->user->name ?? '—' }}</td>
                                                <td data-label="สถานะ"><x-royal.status :value="$r->status" label="รอตรวจ" tone="warning" icon="fa-clock" /></td>
                                                <td data-label="ยอดเติม" class="num"><b>฿{{ number_format($r->amount, 2) }}</b></td>
                                                <td data-label="เวลาที่ส่ง" class="whitespace-nowrap">{{ $r->created_at?->format('d/m/Y H:i') }}</td>
                                                @break
                                            @case('payout_accounts')
                                                @php($href = route('admin.payout-accounts.index', ['open' => $r->id]))
                                                <td data-label="เจ้าของบัญชี"><b>{{ $r->user->name ?? '—' }}</b></td>
                                                <td data-label="บัญชี">{{ $r->bank_name ?: $r->type_label }} <span class="tr-num text-tr-muted">{{ $r->account_number ? $r->masked_account_number : '' }}</span></td>
                                                <td data-label="ชื่อบัญชี">{{ $r->account_name ?: '—' }}</td>
                                                <td data-label="เวลาที่ส่ง" class="whitespace-nowrap">{{ ($r->verification_submitted_at ?? $r->created_at)?->format('d/m/Y H:i') }}</td>
                                                @break
                                            @case('store_vat_requests')
                                                @php($href = route('admin.store-vat-requests.index', ['open' => $r->id]))
                                                <td data-label="ร้าน"><b>{{ $r->store->store_name ?? '—' }}</b></td>
                                                <td data-label="ชื่อตามทะเบียน">{{ $r->registered_name }}</td>
                                                <td data-label="เลขผู้เสียภาษี" class="tr-num">{{ $r->tax_id }}</td>
                                                <td data-label="เวลาที่ส่ง" class="whitespace-nowrap">{{ $r->created_at?->format('d/m/Y H:i') }}</td>
                                                @break
                                            @case('kyc')
                                                @php($href = route('admin.kyc.show', $r->id))
                                                <td data-label="ผู้ยื่น"><b>{{ $r->user->name ?? '—' }}</b></td>
                                                <td data-label="วิธียืนยัน">{{ $r->isEkyc() ? 'ถ่ายผ่านแอป (eKYC)' : 'ส่งเอกสาร' }}</td>
                                                <td data-label="เวลาที่ยื่น" class="whitespace-nowrap">{{ ($r->submitted_at ?? $r->created_at)?->format('d/m/Y H:i') }}</td>
                                                @break
                                            @case('tickets')
                                                @php($href = route('admin.tickets.show', $r->id))
                                                @php($pr = $priority[$r->priority] ?? ['neutral', 'fa-circle', $r->priority])
                                                <td data-label="หัวข้อ"><b>{{ Str::limit($r->subject, 60) }}</b></td>
                                                <td data-label="ผู้แจ้ง">{{ $r->user->name ?? '—' }}</td>
                                                <td data-label="ความสำคัญ"><x-royal.status :tone="$pr[0]" :icon="$pr[1]" :label="$pr[2]" /></td>
                                                <td data-label="เวลาที่แจ้ง" class="whitespace-nowrap">{{ $r->created_at?->format('d/m/Y H:i') }}</td>
                                                @break
                                            @case('shop_order_cases')
                                                @php($href = route('admin.shop-order-cases.show', $r->id))
                                                <td data-label="ออเดอร์"><b>#{{ $r->order_no }}</b></td>
                                                <td data-label="ร้าน">{{ $r->shopName() }}</td>
                                                <td data-label="เหตุผล">{{ $r->kindLabel() }} · {{ Str::limit($r->reasonLabel(), 60) }}</td>
                                                <td data-label="ยอดที่จ่าย" class="num"><b>฿{{ number_format((float) $r->amount, 2) }}</b></td>
                                                <td data-label="เข้าคิวเมื่อ" class="whitespace-nowrap">{{ $r->opened_at?->format('d/m/Y H:i') }}</td>
                                                @break
                                            @case('owner_payouts')
                                                @php($href = route('admin.owner-payouts.index', ['open' => $r->id]))
                                                <td data-label="คำขอ"><b>#{{ $r->id }}</b></td>
                                                <td data-label="เจ้าของบอท">{{ $r->owner->name ?? '—' }}</td>
                                                <td data-label="บัญชีปลายทาง">{{ $r->account_label }}</td>
                                                <td data-label="ยอดที่ต้องโอน" class="num"><b>฿{{ number_format($r->net_amount, 2) }}</b></td>
                                                <td data-label="เวลาที่ขอ" class="whitespace-nowrap">{{ $r->created_at?->format('d/m/Y H:i') }}</td>
                                                @break
                                        @endswitch
                                        <td class="act"><a href="{{ $href }}" class="tr-btn tr-btn-sm"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ตรวจ</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <div class="px-5 py-3 border-t border-tr-line text-right"><a class="tr-link" href="{{ $q['url'] }}">เปิดหน้า{{ $q['label'] }}ทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a></div>
            </div>
        @endforeach
    </section>

    {{-- กราฟ + สถานะคอมมิชชัน --}}
    <div class="grid lg:grid-cols-5 gap-4 md:gap-5">
        <section class="tr-card lg:col-span-3" x-data="{ range: '12m' }">
            <div class="tr-card-h">
                <i class="fas fa-chart-column" aria-hidden="true"></i>
                @foreach($charts as $k => $c)<h2 x-show="range === '{{ $k }}'" @if($k !== '12m') x-cloak @endif>{{ $c['title'] }}</h2>@endforeach
                <div class="tr-card-act" role="group" aria-label="ช่วงเวลา">
                    @foreach($charts as $k => $c)<button type="button" class="tr-btn tr-btn-sm" :class="{ 'tr-btn-primary': range === '{{ $k }}' }" :aria-pressed="range === '{{ $k }}'" @click="range = '{{ $k }}'">{{ $c['tab'] }}</button>@endforeach
                </div>
            </div>
            <div class="tr-card-body">
                @foreach($charts as $k => $c)
                    <div x-show="range === '{{ $k }}'" @if($k !== '12m') x-cloak @endif>
                        @if($c['rows']->sum('total') > 0)
                            <div class="pt-3" role="group" aria-label="กราฟแท่ง {{ $c['title'] }}">
                                <div class="tr-bars">
                                    @foreach([4, 3, 2, 1] as $n)
                                        <span class="grid-l" style="top:{{ 100 - $n * 25 }}%" aria-hidden="true"><span>{{ number_format($c['step'] * $n) }}</span></span>
                                    @endforeach
                                    @foreach($c['rows'] as $m)
                                        <div class="tr-bar" tabindex="0" aria-label="{{ $m['full'] }} ฿{{ number_format($m['total'], 2) }}">
                                            <i style="height:{{ round($m['total'] / ($c['step'] * 4) * 100, 2) }}%"></i>
                                            <span class="tip" aria-hidden="true">{{ $m['full'] }}<br><b class="tr-num">฿{{ number_format($m['total'], 2) }}</b></span>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="tr-bars-x" aria-hidden="true">
                                    @foreach($c['rows'] as $i => $m)<span class="{{ ($c['rows']->count() - 1 - $i) % $c['every'] === 0 ? '' : ($k === '12m' ? 'invisible sm:visible' : 'invisible') }}">{{ $m['label'] }}</span>@endforeach
                                </div>
                                <p class="tr-hint mt-3 mb-0">รวม {{ $c['tab'] }} <b class="tr-num text-tr-ink">฿{{ number_format($c['rows']->sum('total'), 2) }}</b></p>
                            </div>
                        @else
                            <x-royal.empty icon="fa-chart-column" :title="$c['none']" />
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <x-royal.card title="สถานะคอมมิชชัน" icon="fa-layer-group" class="lg:col-span-2">
            @if($segTotal)
                <div class="tr-share mt-2" aria-hidden="true">
                    @foreach($segs as $s)@if($s['val'])<i style="--c:{{ $s['color'] }}; flex:{{ $s['val'] }} 1 0"></i>@endif @endforeach
                </div>
            @endif
            <ul class="mt-4 space-y-1" style="list-style:none; margin-bottom:0; padding:0;">
                @foreach($segs as $s)
                    <li>
                        <a href="{{ route('admin.mlm.commissions.index', ['status' => $s['status']]) }}" class="flex items-center gap-2.5 min-h-[40px] px-2 rounded-lg hover:bg-tr-raised" style="color:inherit; text-decoration:none;">
                            <i class="fas {{ $s['icon'] }} w-4 text-center" style="color:{{ $s['color'] }}" aria-hidden="true"></i>
                            <span class="flex-1">{{ $s['label'] }}</span>
                            <b class="tr-num">{{ number_format($s['val']) }}</b>
                            <span class="tr-num tr-hint w-14 text-right">{{ $segTotal ? number_format($s['val'] / $segTotal * 100, 1) : '0.0' }}%</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <p class="tr-hint mt-3 mb-0">รวมทุกสถานะ <b class="tr-num text-tr-ink">{{ number_format($segTotal) }}</b> รายการ</p>
        </x-royal.card>
    </div>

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
                                    <td data-label="สมาชิก"><span class="block max-w-[11rem] truncate xl:max-w-[9rem] 2xl:max-w-[13rem]" title="{{ $c->member->user->name ?? '' }}">{{ $c->member->user->name ?? '—' }}</span></td>
                                    <td data-label="ประเภท">{{ $typeLabels[$c->type] ?? $c->type }}</td>
                                    <td data-label="จำนวนเงิน" class="num"><b>฿{{ number_format($c->commission_amount, 2) }}</b></td>
                                    <td data-label="สถานะ"><x-royal.status :value="$c->status" :label="['pending' => 'รอจ่าย', 'paid' => 'จ่ายแล้ว'][$c->status] ?? null" /></td>
                                    <td data-label="วันที่" class="whitespace-nowrap">{{ $c->created_at?->format('d/m/Y') }}<span class="sub">{{ $c->created_at?->format('H:i') }} น.</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-royal.card>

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
                                    <td data-label="สมาชิก">{{ $m->user->name ?? '—' }} <x-course-honours :user="$m->user_id" :size="20" /></td>
                                    <td data-label="แนะนำตรง" class="num">{{ number_format($m->total_direct_referrals ?? 0) }} คน</td>
                                    <td data-label="รายได้รวม" class="num"><b>฿{{ number_format($m->total_earnings ?? 0, 2) }}</b></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-royal.card>

    </div>

    <x-royal.card title="เมนูลัด" icon="fa-bolt">
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2 sm:gap-3">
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
