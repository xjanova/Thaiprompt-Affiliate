{{-- ประกาศจาก CEO — Leadership\ZoneOfficeController::announcements (เปิดหน้า = อ่านแล้ว) --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'zone'])
@section('title', 'ประกาศจาก CEO')

@section('content')
<div class="nvm-stack">
    @include('leadership.partials.viewing')
    <section class="ld-top"><div class="ld-top__head"><div><h1>ประกาศจาก CEO</h1><p>ประกาศที่ปักหมุดอยู่บนสุด</p></div></div></section>
    <div class="nvm-stack" data-tour="network.zone-news.list">
    @forelse($items as $a)
        <article class="nvm-card ld-task">
            <h3>{{ $a->title }}</h3>
            <div class="ld-task__m">@if(! $a->seen)<span class="nvm-chip nvm-chip--bad">ใหม่</span>@endif @if($a->pinned)<span class="nvm-chip nvm-chip--gold">ปักหมุด</span>@endif<span>{{ \App\Services\ZoneReportService::thaiDate($a->created_at) }}</span><span>โดย {{ $a->author?->name ?? 'ผู้บริหาร' }}</span></div>
            <p class="ld-text">{{ $a->body }}</p>
        </article>
    @empty<div class="nvm-card nvm-empty"><b>ยังไม่มีประกาศ</b></div>@endforelse
    </div>
    {{ $items->links() }}
</div>
@endsection
