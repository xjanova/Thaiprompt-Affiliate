{{--
    รายได้จากการแนะนำและดูแลทีม รวมทุกแหล่ง (ตัวเลขทั้งหมดมาจาก App\Services\Analytics\MemberIncome)
--}}
@extends('layouts.user-nova')

@section('title', 'คอมมิชชั่น')

@php
    $nvR = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
    $typeLabels = [
        'direct' => 'แนะนำตรง', 'direct_referral' => 'แนะนำตรง', 'unilevel_rollup' => 'Unilevel ส่งต่อ', 'unilevel_direct' => 'Unilevel ตรง', 'unilevel_indirect' => 'Unilevel ทางอ้อม',
        'binary_pair' => 'Binary จับคู่', 'binary_matching' => 'Binary Matching', 'sponsor_bonus' => 'โบนัสผู้แนะนำ',
        'rank_bonus' => 'โบนัสตำแหน่ง', 'leadership_bonus' => 'โบนัสผู้นำ', 'matching_bonus' => 'Matching Bonus',
        'pool_bonus' => 'โบนัสกองกลาง', 'mlm_unilevel' => 'สายงาน Unilevel', 'mlm_binary' => 'สายงาน Binary', 'bonus' => 'โบนัส',
        'fortune_1' => 'ค่าแนะนำดูดวง ชั้นที่ 1', 'fortune_2' => 'ค่าแนะนำดูดวง ชั้นที่ 2',
        'gp_shop' => 'ค่าบริหารทีม จากร้านค้า', 'gp_food' => 'ค่าบริหารทีม จากอาหาร', 'gp_trip' => 'ค่าบริหารทีม จากค่าเที่ยวไรเดอร์', 'gp_errand' => 'ค่าบริหารทีม จากค่าหิ้ว', 'gp_service' => 'ค่าบริหารทีม จากงานบริการ',
    ];
    $statusMeta = [
        'pending' => ['รอดำเนินการ', 'warn'],
        'approved' => ['อนุมัติแล้ว', 'ok'],
        'paid' => ['จ่ายแล้ว', 'gold'],
        'cancelled' => ['ยกเลิก', 'bad'],
        'rejected' => ['ปฏิเสธ', 'bad'],
        'clawback' => ['เรียกคืน', 'bad'],
        'reversed' => ['เรียกคืน', 'bad'],
        'pooled' => ['เข้ากองกลาง', 'info'],
        'retained' => ['ยังไม่ได้รับ', 'info'],
        'central' => ['เข้าส่วนกลาง', 'info'],
    ];
    $earned = $lifetime['earned'];
    $baht = fn ($v) => '฿'.number_format((float) $v, 2);
    $change = $month['change'];
    [$eInt, $eDec] = explode('.', number_format($earned, 2));
@endphp

@section('content')

<section class="nvm-ph" aria-labelledby="nvm-cm-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            @if($nvR('user.home'))
                <a class="nvm-ph__back" href="{{ route('user.home') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>หน้าหลัก</a>
            @endif
            <div class="nvm-eyebrow nvm-latin">Commissions</div>
            <h1 id="nvm-cm-h">คอมมิชชั่นของฉัน</h1>
            <p class="nvm-ph__lead">รายได้จากการแนะนำและดูแลทีม รวมทุกแหล่ง หักส่วนที่ถูกเรียกคืนแล้ว</p>
            <div class="nvm-bal" data-tour="network.commissions.earned">
                <small>ได้แล้วทั้งหมด (อนุมัติและจ่ายแล้ว)</small>
                <b class="nvm-foil nvm-num">฿{{ $eInt }}<span>.{{ $eDec }}</span></b>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/coins.webp') }}" alt="" width="200" height="200">
    </div>
</section>

<div class="nvm-kpis nvm-kpis--3" data-tour="network.commissions.kpis">
    <div class="nvm-card nvm-kpi">
        <img class="nvm-kpi__img" src="{{ asset('images/nova/deco/lotus.webp') }}" alt="" width="48" height="48" loading="lazy">
        <div class="nvm-kpi__lbl">รายได้เดือนนี้</div>
        <div class="nvm-kpi__val nvm-num">{{ $baht($month['now']['earned']) }}</div>
        <div class="nvm-kpi__foot">
            @if($change !== null && $change != 0)
                <span class="nvm-delta {{ $change > 0 ? 'nvm-delta--up' : 'nvm-delta--down' }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $change > 0 ? 'up' : 'down' }}"/></svg>{{ $change > 0 ? 'เพิ่ม' : 'ลด' }} {{ number_format(abs($change), 1) }}%</span><small style="display:inline">เทียบเดือนก่อนถึงวันเดียวกัน</small>
            @else
                <small>{{ $month['before'] > 0 ? 'เท่ากับเดือนก่อนถึงวันเดียวกัน' : 'เดือนก่อนยังไม่มีรายได้' }}</small>
            @endif
        </div>
    </div>
    <div class="nvm-card nvm-kpi">
        <img class="nvm-kpi__img" src="{{ asset('images/nova/wallet/hourglass.webp') }}" alt="" width="48" height="48" loading="lazy">
        <div class="nvm-kpi__lbl">รออนุมัติ</div>
        <div class="nvm-kpi__val nvm-num">{{ $baht($lifetime['pending']) }}</div>
        <div class="nvm-kpi__foot"><small style="display:inline">ยังไม่นับเป็นรายได้</small></div>
    </div>
    <div class="nvm-card nvm-kpi">
        <img class="nvm-kpi__img" src="{{ asset('images/nova/deco/coins.webp') }}" alt="" width="48" height="48" loading="lazy">
        <div class="nvm-kpi__lbl">ได้มากสุดจาก</div>
        @php $top = collect($lifetime['sources'])->sortByDesc('earned')->first(); @endphp
        <div class="nvm-kpi__val">{{ $top['earned'] > 0 ? $top['label'] : 'ยังไม่มี' }}</div>
        <div class="nvm-kpi__foot"><small>{{ $top['earned'] > 0 ? number_format($top['earned'] / max(0.01, $lifetime['earned']) * 100, 0).'% ของรายได้ทั้งหมด' : 'รายได้แรกจะขึ้นที่นี่' }}</small></div>
    </div>
</div>

@if($lifetime['earned'] + $lifetime['pending'] > 0)
<section class="nvm-card nvm-box" aria-labelledby="nvm-cms-h">
    <div class="nvm-sec-h"><div><h2 id="nvm-cms-h">รายได้มาจากไหน</h2></div></div>
    <p class="nvm-help">ตั้งแต่สมัครจนถึงวันนี้ กดเพื่อดูเฉพาะรายการของแหล่งนั้น</p>
    @foreach(collect($lifetime['sources'])->filter(fn ($s) => $s['earned'] + $s['pending'] > 0)->sortByDesc('earned') as $key => $s)
        @php $share = $lifetime['earned'] > 0 ? $s['earned'] / $lifetime['earned'] * 100 : 0; @endphp
        <a class="nvm-meter" style="display:block; min-height:44px; margin-top:14px; color:inherit; text-decoration:none" href="{{ route('user.commissions', ['source' => $key]) }}#nvm-cml-h">
            <div class="nvm-meter__row"><span>{{ $s['label'] }}@if($s['pending'] > 0) <small>รออนุมัติอีก {{ $baht($s['pending']) }}</small>@endif</span><b class="nvm-num">{{ $baht($s['earned']) }} · {{ number_format($share, 0) }}%</b></div>
            <div class="nvm-meter__bar" aria-hidden="true"><i style="width: {{ round($share, 1) }}%"></i></div>
        </a>
    @endforeach
</section>
@endif

<section class="nvm-card nvm-box" aria-labelledby="nvm-cml-h">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">History</small><h2 id="nvm-cml-h">ประวัติคอมมิชชั่น</h2></div>
        @if($nvR('user.wallet.index'))
            <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.wallet.index') }}" data-tour="network.commissions.wallet"><svg class="nvm-ico"><use href="#nvm-i-wallet"/></svg>กระเป๋าเงิน</a>
        @endif
    </div>
    @if($source)
        <p class="nvm-help">กำลังดูเฉพาะ{{ \App\Services\Analytics\MemberIncome::SOURCES[$source] }} <a href="{{ route('user.commissions') }}#nvm-cml-h">ดูทุกแหล่ง</a></p>
    @endif
    @if($commissions->count())
        <ul class="nvm-txs">
            @foreach($commissions as $commission)
                @php
                    [$stText, $stTone] = $statusMeta[$commission->status] ?? [$commission->status, 'info'];
                    $takenBack = (float) $commission->taken_back;
                    $type = $typeLabels[$commission->type] ?? ucfirst(str_replace('_', ' ', (string) $commission->type));
                    $void = in_array($commission->status, ['cancelled', 'rejected', 'clawback', 'reversed', 'pooled', 'retained', 'central'], true);
                @endphp
                <li class="nvm-tx" data-tour="network.commissions.row">
                    <span class="nvm-tx__ic {{ $void ? '' : 'is-in' }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $commission->source === 'marketplace' ? 'store' : ($commission->source === 'fortune' ? 'moonstar' : 'users') }}"/></svg></span>
                    <div class="nvm-tx__t">
                        <b>{{ $type }}</b>
                        <small class="nvm-num">{{ \Carbon\Carbon::parse($commission->created_at)->format('d/m/Y H:i') }} · {{ \App\Services\Analytics\MemberIncome::SOURCES[$commission->source] }}@if($commission->percentage) · {{ rtrim(rtrim(number_format((float) $commission->percentage, 2), '0'), '.') }}%@endif</small>
                        @if(! $void && $takenBack > 0)<small>เดิม ฿{{ number_format((float) $commission->amount, 2) }} ถูกเรียกคืน ฿{{ number_format($takenBack, 2) }} เพราะลูกค้าขอคืนเงิน</small>@endif
                        @if($commission->notes)<small>{{ \Illuminate\Support\Str::limit($commission->notes, 90) }}</small>@endif
                    </div>
                    <div class="nvm-tx__r">
                        <span class="nvm-tx__amt nvm-num {{ $void ? 'is-void' : 'is-in' }}">{{ $void ? '' : '+' }}฿{{ number_format(max(0, (float) $commission->amount - ($void ? 0 : $takenBack)), 2) }}</span>
                        <span class="nvm-chip nvm-chip--{{ $stTone }}">{{ $stText }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
        @if($commissions->hasPages())
            <div class="nvm-pager nvm-gap-t">{{ $commissions->links() }}</div>
        @endif
    @else
        <div class="nvm-empty" data-tour="network.commissions.empty">
            <img src="{{ asset('images/nova/deco/coins.webp') }}" alt="" width="86" height="86" loading="lazy">
            <b>ยังไม่มีคอมมิชชั่น</b>
            แนะนำเพื่อนหรือขายสินค้า รายได้จะแสดงที่นี่
            @if($nvR('user.mlm.team'))
                <br><a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.mlm.team') }}"><svg class="nvm-ico"><use href="#nvm-i-users"/></svg>ดูทีมของฉัน</a>
            @endif
        </div>
    @endif
</section>
@endsection
