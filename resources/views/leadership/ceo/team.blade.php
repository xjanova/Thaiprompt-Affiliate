{{-- ทีมผู้จัดการเขต — Leadership\CeoController::team --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'ceo'])
@section('title', 'ทีมผู้จัดการเขต')

@section('content')
<div class="nvm-stack">
    <section class="ld-top"><div class="ld-top__head">
        <div><h1>ทีมผู้จัดการเขต</h1><p>เขต ร้าน และบิลเดือนนี้ของแต่ละคน</p></div>
        <div class="ld-acts"><a class="nvm-btn nvm-btn--gold" href="{{ route('user.ceo.tasks') }}#new-task">มอบงาน</a><a class="nvm-btn nvm-btn--ghost" href="{{ route('user.ceo.announcements') }}">ส่งประกาศ</a></div>
    </div></section>

    <nav class="nvm-tabs ld-tabs" aria-label="กรองทีม" data-tour="network.ceo-team.filter">
        @foreach($filters as $f => $label)<a class="{{ $f === $filter ? 'is-on' : '' }}" @if($f === $filter) aria-current="true" @endif href="{{ route('user.ceo.team', array_filter(['filter' => $f, 'q' => $q])) }}">{{ $label }} <span class="nvm-chip">{{ number_format($counts[$f]) }}</span></a>@endforeach
    </nav>
    <form class="ld-filter" method="GET" role="search">
        <input type="hidden" name="filter" value="{{ $filter }}">
        <label class="nvm-sr" for="ld-q">ค้นหาทีม</label>
        <input id="ld-q" class="nvm-input" type="search" name="q" value="{{ $q }}" maxlength="60" placeholder="ชื่อ เบอร์ รหัสสมาชิก หรือจังหวัด">
        <button class="nvm-btn nvm-btn--line">ค้นหา</button>
    </form>

    @if($rows->isEmpty())
        <div class="nvm-card nvm-empty"><b>ไม่พบใครในกลุ่มนี้</b>@if($q !== '')<a class="nvm-btn nvm-btn--line" href="{{ route('user.ceo.team', ['filter' => $filter]) }}">ล้างคำค้นหา</a>@endif</div>
    @endif
    <div class="ld-people" data-tour="network.ceo-team.people">
        @foreach($rows as $m)
            <article class="nvm-card ld-man">
                <a class="ld-man__h" href="{{ route('user.ceo.team.show', $m['id']) }}">
                    <img class="ld-av" src="{{ $m['photo'] }}" alt="" loading="lazy" width="44" height="44">
                    <span><b>{{ $m['name'] }}</b><small>{{ $m['provinces'] ? implode(' · ', array_slice(array_keys($m['provinces']), 0, 2)).(count($m['provinces']) > 2 ? ' และอีก '.(count($m['provinces']) - 2).' จังหวัด' : '') : 'ยังไม่ได้จองเขต' }}</small></span>
                </a>
                <dl class="ld-man__n">
                    <div><dt>อำเภอ</dt><dd class="nvm-num">{{ number_format($m['zones']) }}</dd></div>
                    <div><dt>ร้าน</dt><dd class="nvm-num">{{ number_format($m['shops']) }}</dd></div>
                    <div><dt>บิลเดือนนี้</dt><dd class="nvm-num">{{ number_format($m['bills']) }}</dd></div>
                </dl>
                <div class="ld-chips">
                    <span class="nvm-chip nvm-chip--{{ $m['approved'] ? 'ok' : 'warn' }}">{{ $m['approved'] ? 'อนุมัติแล้ว' : (($m['check']['passed'] ?? false) ? 'ผ่านครบ รออนุมัติ' : 'รออนุมัติ') }}</span>
                    @if($m['tasks'])<span class="nvm-chip nvm-chip--{{ $m['late'] ? 'bad' : 'info' }}">งานค้าง {{ $m['tasks'] }}{{ $m['late'] ? ' เลยกำหนด '.$m['late'] : '' }}</span>@endif
                </div>
                <div class="ld-man__f">
                    <a class="nvm-btn nvm-btn--line" href="{{ route('user.ceo.team.show', $m['id']) }}">ดูผลงาน</a>
                    <a class="nvm-btn nvm-btn--line" href="{{ route('user.ceo.tasks', ['to' => $m['id']]) }}#new-task">มอบงาน</a>
                </div>
            </article>
        @endforeach
    </div>
</div>
@endsection
