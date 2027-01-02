{{-- ผลงานของผู้จัดการเขตหนึ่งคน — Leadership\CeoController::member --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'ceo'])
@section('title', $m['name'])

@section('content')
<div class="nvm-stack">
    <section class="ld-top" data-tour="network.ceo-member.head"><div class="ld-top__head">
        <div class="ld-man__h"><img class="ld-av ld-av--lg" src="{{ $m['photo'] }}" alt="" width="76" height="76">
            <span><a class="nvm-ph__back" href="{{ route('user.ceo.team') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ทีมผู้จัดการเขต</a><h1>{{ $m['name'] }}</h1><p>{{ $m['approved'] ? 'อนุมัติแล้ว' : 'รออนุมัติ' }}{{ $m['since'] ? ' · ดูแลเขตตั้งแต่ '.\App\Services\ZoneReportService::thaiDate($m['since']) : '' }}</p></span></div>
        <div class="ld-acts">
            <a class="nvm-btn nvm-btn--gold" href="{{ route('user.ceo.tasks', ['to' => $m['id']]) }}#new-task">มอบงาน</a>
            @if(auth()->user()->isSuperAdmin())<a class="nvm-btn nvm-btn--ghost" href="{{ route('user.zone-office.dashboard', ['manager' => $m['id']]) }}">เปิดแผงของคนนี้</a>@endif
            @if($m['registered'] && $m['id'] !== (int) auth()->id())<a class="nvm-btn nvm-btn--ghost" href="{{ route('user.zone-map.index', ['chat' => $m['id']]) }}">แชท</a>@endif
            @if($m['phone'])<a class="nvm-btn nvm-btn--ghost" href="tel:{{ preg_replace('/[^\d+]/', '', $m['phone']) }}">โทร {{ $m['phone'] }}</a>@endif
        </div>
    </div></section>

    <section class="ld-nums">
        @foreach([['อำเภอที่ดูแล', number_format($m['zones'])], ['ร้านในเขต', number_format($m['shops'])], ['บิลเดือนนี้', number_format($m['bills'])], ['ส่วนแบ่งเดือนนี้', '฿'.number_format($m['income'], 2)]] as [$l, $v])
            <div class="nvm-card ld-num"><small>{{ $l }}</small><b class="nvm-num">{{ $v }}</b></div>
        @endforeach
    </section>

    <div class="ld-cols">
        <section class="nvm-card ld-box"><div class="nvm-sec-h"><h2>เขตที่ดูแล</h2></div>@include('leadership.partials.territory', ['showIncome' => true])</section>
        <div class="ld-col">
            <section class="nvm-card ld-box">
                <div class="nvm-sec-h"><h2>สถานะ</h2></div>
                <dl class="nvm-kv">
                    <dt>รหัสสมาชิก</dt><dd>{{ $m['code'] ?: 'ไม่มี' }}</dd>
                    <dt>ออฟฟิศ</dt><dd>{{ $m['office'] ?: 'ยังไม่ได้ปักหมุด' }}</dd>
                    <dt>หนังสือแต่งตั้ง</dt><dd>@if($m['letter'])<a class="nvm-link" href="{{ $m['letter']->publicUrl() }}" target="_blank" rel="noopener">{{ $m['letter']->appointment_no }}</a>@else ยังไม่ได้ออก @endif</dd>
                    @if($m['check'])
                        <dt>เรียนจบ</dt><dd>{{ $m['check']['learned'] }} จาก {{ count($m['check']['courses']) }} หลักสูตร</dd>
                        <dt>สอบผ่าน</dt><dd>{{ $m['check']['examined'] }} จาก {{ count($m['check']['courses']) }} หลักสูตร</dd>
                        <dt>บิลช่วงทำผลงาน</dt><dd>{{ number_format($m['check']['bills']) }} จาก {{ number_format($m['check']['min_bills']) }}</dd>
                    @endif
                </dl>
                @if(! $m['approved'] && ! empty($m['check']['missing']))<p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>{!! implode('<br>', array_map('e', $m['check']['missing'])) !!}</span></p>@endif
            </section>
            <section class="nvm-card ld-box">
                <div class="nvm-sec-h"><h2>งานล่าสุด</h2></div>
                @forelse($tasks as $task)
                    @if($loop->first)<ul class="ld-list">@endif
                    <li><div class="ld-row"><span class="ld-row__t"><b>{{ $task->title }}</b><span class="ld-task__m">@include('leadership.partials.task-meta')</span></span></div></li>
                    @if($loop->last)</ul>@endif
                @empty<p class="ld-none">ยังไม่เคยมอบงานให้คนนี้</p>@endforelse
            </section>
        </div>
    </div>
</div>
@endsection
