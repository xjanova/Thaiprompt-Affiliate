{{-- แดชบอร์ดผู้จัดการเขต — Leadership\ZoneOfficeController::dashboard · เห็นเฉพาะเขตและรายได้ของตัวเอง --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'zone'])
@section('title', 'ภาพรวมเขตของฉัน')

@section('content')
@php $n = fn ($v) => number_format((float) $v); @endphp
<div class="nvm-stack">
    @include('leadership.partials.viewing')
    <section class="ld-top">
        <div class="ld-top__head">
            <div><h1>{{ $name }}</h1><p>{{ $codes ? 'ดูแล '.$n(count($codes)).' อำเภอ' : 'ยังไม่ได้จองเขต' }}{{ $letter ? ' · หนังสือแต่งตั้ง '.$letter->appointment_no : '' }}</p></div>
            <div class="ld-acts">
                @if($letter)<a class="nvm-btn nvm-btn--ghost" href="{{ $letter->publicUrl() }}" target="_blank" rel="noopener">ใบประกาศ</a>@endif
                <a class="nvm-btn nvm-btn--{{ $codes || $viewing ? 'ghost' : 'gold' }}" href="{{ route('user.zone-map.index') }}">{{ $codes || $viewing ? 'เปิดแผนที่' : 'จองเขตแรก' }}</a>
            </div>
        </div>
        <div class="ld-pulse" data-tour="network.zone-office.bills">
            <div class="ld-pulse__n">
                <small>บิลในเขต 30 วัน</small><b class="nvm-num">{{ $n($bills['bills']) }}</b>
                <small>@include('leadership.partials.delta', ['now' => $bills['bills'], 'before' => $bills['prev_bills']])</small>
                <ul><li>วันนี้ <b class="nvm-num">{{ $n($bills['today']['bills']) }}</b> บิล</li></ul>
            </div>
            @include('leadership.partials.chart', ['series' => $bills['series'], 'field' => 'bills', 'label' => 'บิลในเขตรายวัน'])
        </div>
    </section>

    @if(! $approved && $picker !== [])
        <section class="nvm-card nvm-alert">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg></span>
            <div class="nvm-alert__txt"><b>บริษัทยังไม่ได้อนุมัติเป็นผู้จัดการเขต</b>
                <p>@if($check) เรียนจบ {{ $check['learned'] }}/{{ count($check['courses']) }} · สอบผ่าน {{ $check['examined'] }}/{{ count($check['courses']) }} · บิล {{ $n($check['bills']) }}/{{ $n($check['min_bills']) }}@if($deadline) · ต้องครบก่อน {{ $deadline }}@endif @else ยังไม่ได้รับส่วนแบ่งจากเขตจนกว่าจะอนุมัติ @endif</p></div>
            @if($check && ! $viewing)<a class="nvm-btn nvm-btn--gold" href="{{ route('user.zone-map.qualification') }}">ดูว่าขาดข้อไหน</a>@endif
        </section>
    @endif

    <section class="ld-nums" data-tour="network.zone-office.numbers">
        <a class="nvm-card ld-num" @if(! $viewing) href="{{ route('user.zone-map.index') }}#zone-income" @endif><small>ส่วนแบ่งเดือนนี้</small><b class="nvm-num">฿{{ number_format($income['paid'], 2) }}</b><span>{{ $n($income['orders']) }} ออเดอร์ · {{ $n($income['jobs']) }} งานส่งและบริการ</span></a>
        <a class="nvm-card ld-num" href="{{ route('user.zone-office.shops') }}"><small>ร้านในเขต</small><b class="nvm-num">{{ $n($shops->count()) }}</b><span>ไม่มีบิล 30 วัน {{ $n($quiet) }} ร้าน</span></a>
        <a class="nvm-card ld-num" href="{{ route('user.zone-office.tasks') }}"><small>งานที่ต้องทำ</small><b class="nvm-num">{{ $n($taskCount) }}</b><span>{{ $lateCount ? 'เลยกำหนด '.$n($lateCount).' งาน' : 'ไม่มีงานเลยกำหนด' }}</span></a>
        <a class="nvm-card ld-num" @if(! $viewing) href="{{ route('user.zone-map.index') }}" @endif><small>แชทยังไม่อ่าน</small><b class="nvm-num">{{ $n($unread) }}</b><span>{{ $viewing ? 'เจ้าตัวเป็นผู้ตอบ' : 'เปิดแผนที่เพื่อตอบ' }}</span></a>
    </section>

    <div class="ld-cols">
        <div class="ld-col">
            <section class="nvm-card ld-box">
                <div class="nvm-sec-h"><h2>งานที่ต้องทำ</h2><a href="{{ route('user.zone-office.tasks') }}">ดูทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a></div>
                @forelse($tasks as $task)
                    @if($loop->first)<ul class="ld-list">@endif
                    <li><a class="ld-row" href="{{ route('user.zone-office.tasks') }}#task-{{ $task->id }}"><span class="ld-row__t"><b>{{ $task->title }}</b><span class="ld-task__m">@include('leadership.partials.task-meta')</span></span></a></li>
                    @if($loop->last)</ul>@endif
                @empty<p class="ld-none">ไม่มีงานค้าง</p>@endforelse
            </section>
            <section class="nvm-card ld-box">
                <div class="nvm-sec-h"><h2>ร้านที่ควรแวะคุย</h2><a href="{{ route('user.zone-office.shops', ['filter' => 'quiet']) }}">ดูทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a></div>
                @forelse($shops->where('bills', 0)->sortByDesc('since')->take(5) as $s)
                    @if($loop->first)<ul class="ld-list">@endif
                    <li><div class="ld-row is-warn"><span class="ld-row__ic"><svg class="nvm-ico"><use href="#nvm-i-store"/></svg></span><span class="ld-row__t"><b>{{ $s['name'] }}</b><small>{{ $s['type_label'] }} · {{ $s['last'] ? 'บิลล่าสุด '.\App\Services\ZoneReportService::thaiDate($s['last']) : 'ไม่มีบิลใน 90 วัน' }}</small></span></div></li>
                    @if($loop->last)</ul>@endif
                @empty<p class="ld-none">{{ $shops->isEmpty() ? 'ยังไม่มีร้านเปิดขายในเขต' : 'ทุกร้านมีบิลใน 30 วัน' }}</p>@endforelse
            </section>
            <section class="nvm-card ld-box">
                <div class="nvm-sec-h"><h2>เรื่องร้องเรียนที่ส่งถึง{{ $viewing ? 'ผู้จัดการเขตคนนี้' : 'คุณ' }}</h2></div>
                @forelse($complaints as $c)
                    @if($loop->first)<ul class="ld-list">@endif
                    <li><a class="ld-row is-bad" @if(! $viewing) href="{{ route('user.zone-map.index', ['chat' => $c->sender_id]) }}" @endif><span class="ld-row__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span><span class="ld-row__t"><b>{{ \Illuminate\Support\Str::limit(trim(str_replace('📣', '', $c->body)), 90) }}</b><small>{{ $c->sender?->name ?? 'สมาชิก' }} · {{ \App\Services\ZoneReportService::thaiDate($c->created_at) }}{{ $c->read_at ? '' : ' · ยังไม่อ่าน' }}</small></span></a></li>
                    @if($loop->last)</ul>@endif
                @empty<p class="ld-none">ยังไม่มีเรื่องร้องเรียน</p>@endforelse
            </section>
        </div>
        <div class="ld-col">
            <section class="nvm-card ld-box" data-tour="network.zone-office.news">
                <div class="nvm-sec-h"><h2>ประกาศจาก CEO @if($unreadNews)<span class="nvm-chip nvm-chip--bad">ใหม่ {{ $unreadNews }}</span>@endif</h2><a href="{{ route('user.zone-office.announcements') }}">อ่าน<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a></div>
                @forelse($announcements as $a)
                    @if($loop->first)<ul class="ld-list">@endif
                    <li><a class="ld-row" href="{{ route('user.zone-office.announcements') }}"><span class="ld-row__t"><b>{{ $a->title }}</b><small>{{ \App\Services\ZoneReportService::thaiDate($a->created_at) }} · {{ \Illuminate\Support\Str::limit($a->body, 80) }}</small></span></a></li>
                    @if($loop->last)</ul>@endif
                @empty<p class="ld-none">ยังไม่มีประกาศ</p>@endforelse
            </section>
            @include('leadership.partials.meetings', ['canHost' => $approved || $picker !== null])
            <section class="nvm-card ld-box" data-tour="network.zone-office.tools">
                <div class="nvm-sec-h"><h2>เครื่องมือ</h2></div>
                <div class="ld-tools">
                    @foreach([['user.zone-office.zones', 'pin', 'ผังเขต'], ['user.mlm.management', 'crown', 'ผังผู้บริหาร'], ['user.mlm.genealogy', 'leaf', 'ผังผู้บริโภค'], ['user.mlm.team', 'users', 'ทีมของฉัน'], ['user.marketing.library.index', 'load', 'คลังเอกสาร'], ['user.business-card.index', 'card', 'บัตรแนะนำตัว']] as [$r, $i, $l])
                        <a class="ld-tool" href="{{ route($r) }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $i }}"/></svg>{{ $l }}</a>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
