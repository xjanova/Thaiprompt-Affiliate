{{-- แดชบอร์ด CEO — Leadership\CeoController::dashboard · ตัวเลขทุกช่องนับจากรายการจริง --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'ceo'])
@section('title', 'ภาพรวมแพลตฟอร์ม')

@section('content')
@php
    $n = fn ($v) => number_format((float) $v);
    $baht = fn ($v) => '฿'.number_format((float) $v, 2);
    $cards = [
        ['สมาชิก', $growth['members'], null],
        ['นักธุรกิจ', $growth['business'], route('user.ceo.org', ['tab' => 'business'])],
        ['ร้านที่เปิดขาย', $growth['shops'], null],
        ['ไรเดอร์ที่อนุมัติ', $growth['riders'], null],
    ];
@endphp
<div class="nvm-stack">
    <section class="ld-top">
        <div class="ld-top__head">
            <div><h1>ภาพรวมแพลตฟอร์ม</h1><p>บิลที่ลูกค้าจ่ายแล้วจากร้าน e-commerce และตลาดไทยพร้อม</p></div>
            <nav class="ld-seg" aria-label="ช่วงเวลา" data-tour="network.ceo.period">
                @foreach($periods as $d => $label)<a href="{{ route('user.ceo.dashboard', ['days' => $d]) }}" @if($d === $days) aria-current="true" @endif>{{ $label }}</a>@endforeach
            </nav>
        </div>
        <div class="ld-pulse" data-tour="network.ceo.sales">
            <div class="ld-pulse__n">
                <small>ยอดขาย {{ $periods[$days] }}</small>
                <b class="nvm-num">{{ $baht($sales['amount']) }}</b>
                <small>@include('leadership.partials.delta', ['now' => $sales['amount'], 'before' => $sales['prev_amount']])</small>
                <ul>
                    <li><b class="nvm-num">{{ $n($sales['bills']) }}</b> บิลในช่วงนี้</li>
                    <li>วันนี้ <b class="nvm-num">{{ $n($sales['today']['bills']) }}</b> บิล ยอด <b class="nvm-num">{{ $baht($sales['today']['amount']) }}</b></li>
                </ul>
            </div>
            @include('leadership.partials.chart', ['series' => $sales['series'], 'field' => 'amount', 'label' => 'ยอดขายรายวัน'])
        </div>
    </section>

    <section class="ld-nums" aria-label="การเติบโต">
        @foreach($cards as [$label, $g, $url])
            <{{ $url ? 'a' : 'div' }} class="nvm-card ld-num" @if($url) href="{{ $url }}" @endif>
                <small>{{ $label }}</small><b class="nvm-num">{{ $n($g['total']) }}</b>
                <span>ใหม่ {{ $n($g['now']) }} · @include('leadership.partials.delta', ['now' => $g['now'], 'before' => $g['before']])</span>
            </{{ $url ? 'a' : 'div' }}>
        @endforeach
    </section>

    <div class="ld-cols">
        <div class="ld-col">
            <section class="nvm-card ld-box" data-tour="network.ceo.attention">
                <div class="nvm-sec-h"><h2>เรื่องที่ต้องดูแล</h2></div>
                @if($attention === [])
                    <p class="ld-none">ไม่มีเรื่องค้าง</p>
                @else
                    <ul class="ld-list">
                        @foreach($attention as $a)
                            <li><a class="ld-row is-{{ $a['tone'] }}" href="{{ $a['url'] }}">
                                <span class="ld-row__ic"><svg class="nvm-ico"><use href="#nvm-i-{{ $a['icon'] }}"/></svg></span>
                                <span class="ld-row__t"><b>{{ $a['title'] }}</b><small>{{ $a['text'] }}</small></span>
                                <span class="ld-row__n nvm-num">{{ $n($a['count']) }}</span>
                            </a></li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="nvm-card ld-box">
                <div class="nvm-sec-h"><h2>งานที่ต้องติดตาม</h2><a href="{{ route('user.ceo.tasks') }}">ดูทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a></div>
                @forelse($tasks as $task)
                    @if($loop->first)<ul class="ld-list">@endif
                    <li><a class="ld-row" href="{{ route('user.ceo.tasks') }}#task-{{ $task->id }}"><span class="ld-row__t"><b>{{ $task->title }}</b><span class="ld-task__m"><span>{{ $names[$task->assigned_to] ?? $task->assignee?->name ?? 'สมาชิก' }}</span>@include('leadership.partials.task-meta')</span></span></a></li>
                    @if($loop->last)</ul>@endif
                @empty
                    <p class="ld-none">ยังไม่มีงานค้าง</p>
                @endforelse
                <a class="nvm-btn nvm-btn--line nvm-gap-t" href="{{ route('user.ceo.tasks') }}#new-task"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>มอบงานใหม่</a>
            </section>

            <section class="nvm-card ld-box">
                <div class="nvm-sec-h"><h2>เขตที่มีบิลมากที่สุดเดือนนี้</h2><a href="{{ route('user.ceo.team') }}">ทีมทั้งหมด {{ $n($teamCount) }} คน<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a></div>
                @forelse($leaders as $m)
                    @if($loop->first)<ul class="ld-list">@endif
                    <li><a class="ld-row" href="{{ route('user.ceo.team.show', $m['id']) }}">
                        <img class="ld-av" src="{{ $m['photo'] }}" alt="" loading="lazy" width="44" height="44">
                        <span class="ld-row__t"><b>{{ $m['name'] }}</b><small>{{ $n($m['zones']) }} อำเภอ · {{ $n($m['shops']) }} ร้าน</small></span>
                        <span class="ld-row__n nvm-num">{{ $n($m['bills']) }} <small>บิล</small></span>
                    </a></li>
                    @if($loop->last)</ul>@endif
                @empty
                    <p class="ld-none">เดือนนี้ยังไม่มีบิลในเขตที่มีผู้ดูแล</p>
                @endforelse
            </section>

            <section class="nvm-card ld-box" data-tour="network.ceo.tools">
                <div class="nvm-sec-h"><h2>เครื่องมือ</h2></div>
                <div class="ld-tools">
                    @foreach([['user.ceo.org', 'crown', 'ผังองค์กร'], ['user.ceo.announcements', 'bell', 'ส่งประกาศ'], ['user.zone-map.index', 'pin', 'แผนที่และแชท'], ['user.zone-appointments.index', 'award', 'แต่งตั้ง'], ['user.zone-map.report.index', 'load', 'รายงานเขต'], ['user.mlm.dividend-simulator', 'cash', 'จำลองปันผล']] as [$r, $i, $l])
                        <a class="ld-tool" href="{{ route($r) }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $i }}"/></svg>{{ $l }}</a>
                    @endforeach
                </div>
            </section>

            <section class="nvm-card ld-box" id="ceo-complaints">
                <div class="nvm-sec-h"><h2>ร้องเรียนในพื้นที่ล่าสุด</h2></div>
                @forelse($complaints as $t)
                    @if($loop->first)<ul class="ld-list">@endif
                    <li><div class="ld-row is-bad"><span class="ld-row__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span><span class="ld-row__t"><b>{{ $t->subject }}</b><small>{{ $t->ticket_number }} · แจ้งเมื่อ {{ \App\Services\ZoneReportService::thaiDate($t->created_at) }} · {{ $t->status === 'open' ? 'รอทีมงานรับเรื่อง' : 'ทีมงานกำลังดูแล' }}</small></span></div></li>
                    @if($loop->last)</ul>@endif
                @empty
                    <p class="ld-none">ไม่มีเรื่องร้องเรียนค้าง</p>
                @endforelse
            </section>
        </div>

        <div class="ld-col">
            @include('leadership.partials.meetings', ['canInvite' => true, 'canHost' => true])

            <section class="nvm-card ld-box" data-tour="network.ceo.coverage">
                <div class="nvm-sec-h"><h2>การดูแลเขต</h2><a href="{{ route('user.zone-map.report.index') }}">รายงาน<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a></div>
                <div class="ld-reg">
                    @foreach($regionNames as $key => $name)
                        @continue(! isset($regions[$key]))
                        @php $r = $regions[$key]; @endphp
                        <div>
                            <div class="ld-reg__h"><b>{{ $name }}</b><span class="nvm-num">ดูแล {{ $n($r['booked']) }} · รอ {{ $n($r['pending']) }} · ว่าง {{ $n($r['free']) }}</span></div>
                            <div class="ld-stack" aria-hidden="true">@if($r['booked'])<i class="is-booked" style="--w: {{ round($r['booked'] / $r['total'] * 100, 2) }}%"></i>@endif @if($r['pending'])<i class="is-pending" style="--w: {{ round($r['pending'] / $r['total'] * 100, 2) }}%"></i>@endif</div>
                        </div>
                    @endforeach
                </div>
                <p class="ld-key"><span><i class="is-booked"></i>มีผู้ดูแล {{ $n($zoneTotals['booked']) }}</span><span><i class="is-pending"></i>รออนุมัติ {{ $n($zoneTotals['pending']) }}</span><span><i></i>ว่าง {{ $n($zoneTotals['free']) }}</span></p>
            </section>

            <section class="nvm-card ld-box">
                <div class="nvm-sec-h"><h2>ส่วนแบ่งเดือนนี้</h2></div>
                <dl class="nvm-kv">
                    <dt>ส่วนของ CEO</dt><dd class="nvm-num">{{ $baht($ceoShare) }}</dd>
                    <dt>จ่ายผู้จัดการเขตแล้ว</dt><dd class="nvm-num">{{ $baht($pool['paid']) }}</dd>
                    <dt>เขตไม่มีผู้ดูแล เข้าส่วนกลาง</dt><dd class="nvm-num">{{ $baht($pool['central']) }}</dd>
                </dl>
                <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>นับวันที่เงินเข้ากระเป๋า ไม่ใช่วันที่สั่งซื้อ จึงช้ากว่ายอดขายด้านบน</p>
            </section>
        </div>
    </div>
</div>
@endsection
