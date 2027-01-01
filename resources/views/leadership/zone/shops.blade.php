{{-- ร้านในเขต — Leadership\ZoneOfficeController::shops · บอกจำนวนบิล ไม่บอกยอดขายและเบอร์ของร้าน --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'zone'])
@section('title', 'ร้านในเขต')

@section('content')
@php $th = fn ($d) => \App\Services\ZoneReportService::thaiDate($d); @endphp
<div class="nvm-stack">
    @include('leadership.partials.viewing')
    <section class="ld-top"><div class="ld-top__head"><div><h1>ร้านในเขต</h1><p>ร้านที่เปิดขายอยู่ในอำเภอที่คุณดูแล</p></div></div></section>
    <nav class="nvm-tabs ld-tabs" aria-label="กรองร้าน" data-tour="network.zone-shops.filter">
        @foreach($filters as $f => $label)<a class="{{ $f === $filter ? 'is-on' : '' }}" @if($f === $filter) aria-current="true" @endif href="{{ route('user.zone-office.shops', array_filter(['filter' => $f, 'district' => $district, 'q' => $q])) }}">{{ $label }} <span class="nvm-chip">{{ number_format($counts[$f]) }}</span></a>@endforeach
    </nav>
    <form class="ld-filter" method="GET" role="search">
        <input type="hidden" name="filter" value="{{ $filter }}">
        <input class="nvm-input" type="search" name="q" value="{{ $q }}" maxlength="60" placeholder="ชื่อร้าน" aria-label="ค้นหาชื่อร้าน">
        <select class="nvm-input" name="district" aria-label="อำเภอ" onchange="this.form.submit()"><option value="">ทุกอำเภอ</option>@foreach($districts as $c => $l)<option value="{{ $c }}" @selected((string) $c === $district)>{{ $l }}</option>@endforeach</select>
        <button class="nvm-btn nvm-btn--line">ค้นหา</button>
    </form>
    <section class="nvm-card ld-box" data-tour="network.zone-shops.list">
        @forelse($shops as $s)
            @if($loop->first)<ul class="ld-list">@endif
            <li><div class="ld-row {{ $s['bills'] ? 'is-ok' : 'is-warn' }}">
                <span class="ld-row__ic"><svg class="nvm-ico"><use href="#nvm-i-{{ $s['type'] === 'market' ? 'basket' : 'store' }}"/></svg></span>
                <span class="ld-row__t"><b>{{ $s['name'] }}</b><small>{{ $s['type_label'] }} · {{ $districts[$s['code']] ?? '' }} · {{ $s['last'] ? 'บิลล่าสุด '.$th($s['last']) : 'ไม่มีบิลใน 90 วัน' }} · เปิดร้าน {{ $th($s['since']) }}</small></span>
                <span class="ld-row__n nvm-num">{{ number_format($s['bills']) }} <small>บิล</small></span>
            </div></li>
            @if($loop->last)</ul>@endif
        @empty
            <div class="nvm-empty"><b>ไม่พบร้าน</b>{{ $q !== '' || $district !== '' || $filter !== 'all' ? 'ลองเปลี่ยนตัวกรอง' : 'ชวนร้านแรกในเขตมาเปิดขายได้เลย' }}</div>
        @endforelse
        {{ $shops->links() }}
    </section>
    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>จำนวนบิลนับ 30 วันล่าสุด เฉพาะบิลที่ลูกค้าจ่ายแล้วและไม่ถูกยกเลิก</p>
</div>
@endsection
