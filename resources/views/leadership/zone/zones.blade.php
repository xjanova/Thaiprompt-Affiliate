{{-- ผังเขตของฉัน — Leadership\ZoneOfficeController::zones --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'zone'])
@section('title', 'ผังเขตของฉัน')

@section('content')
<div class="nvm-stack">
    @include('leadership.partials.viewing')
    <section class="ld-top"><div class="ld-top__head">
        <div><h1>ผังเขตของฉัน</h1><p>ร้าน บิล{{ $approved ? ' และส่วนแบ่ง' : '' }}เดือนนี้ แยกตามจังหวัดและอำเภอ กดอำเภอเพื่อดูร้าน</p></div>
        <div class="ld-acts"><a class="nvm-btn nvm-btn--ghost" href="{{ route('user.zone-map.index') }}">{{ $territory || $viewing ? 'เปิดแผนที่' : 'จองเขต' }}</a></div>
    </div></section>
    <section class="nvm-card ld-box" data-tour="network.zone-zones.tree">@include('leadership.partials.territory', ['showIncome' => $approved, 'shopLinks' => true])</section>
</div>
@endsection
