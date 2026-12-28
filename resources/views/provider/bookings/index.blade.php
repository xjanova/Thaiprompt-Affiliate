{{-- งานของฉัน (provider.bookings.index) — ตัวแปร: bookings (paginator), tab active|history, filter, counts{new, active}, provider, pageTitle --}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@section('content')
<div class="nvm-stack">
    <section class="nvm-ph" aria-labelledby="pv-jobs-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">My jobs</div>
                <h1 id="pv-jobs-h">งานของฉัน</h1>
                <p class="nvm-ph__lead">งานที่รับไว้เรียงตามเวลานัด และประวัติงานทั้งหมด</p>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    @if($counts['new'] > 0)
        <a class="nvm-card nvm-alert" href="{{ route('provider.bookings.pending') }}">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-bell"/></svg></span>
            <div class="nvm-alert__txt"><b>มีงานใหม่ {{ number_format($counts['new']) }} งาน รอคุณตอบ</b><p>แตะเพื่อดูและตอบก่อนหมดเวลา</p></div>
        </a>
    @endif

    <nav class="nvm-tabs" aria-label="ประเภทงาน" data-tour="provider.jobs.tabs">
        @foreach(['active' => ['งานที่รับไว้', 'clock', $counts['active']], 'history' => ['ประวัติ', 'history', 0]] as $key => [$label, $icon, $count])
            <a href="{{ route('provider.bookings.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'is-on' : '' }}" @if($tab === $key) aria-current="page" @endif>
                <svg class="nvm-ico"><use href="#nvm-i-{{ $icon }}"/></svg>{{ $label }}@if($count)<span class="nvm-chip nvm-chip--gold nvm-num">{{ $count }}</span>@endif
            </a>
        @endforeach
    </nav>

    <section class="nvm-card nvm-box" aria-label="รายการงาน" data-tour="provider.jobs.list">
        @if($tab === 'history')
            <nav class="nvm-tabs" aria-label="กรองสถานะ">
                @foreach(['' => 'ทั้งหมด', 'completed' => 'จบงานแล้ว', 'cancelled' => 'ยกเลิก'] as $value => $label)
                    <a href="{{ route('provider.bookings.index', array_filter(['tab' => 'history', 'status' => $value])) }}" class="{{ ($filter ?? '') === $value ? 'is-on' : '' }}" @if(($filter ?? '') === $value) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        @if($bookings->isEmpty())
            <div class="nvm-empty">
                <img src="{{ asset('images/nova/deco/'.($tab === 'history' ? 'scroll' : 'lantern').'.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>{{ $tab === 'history' ? 'ยังไม่มีประวัติงาน' : 'ยังไม่มีงานที่รับไว้' }}</b>
                {{ $tab === 'history' ? 'งานที่จบแล้วหรือถูกยกเลิกจะแสดงที่นี่' : 'รับงานใหม่แล้วงานจะมาอยู่ที่นี่จนกว่าจะจบ' }}
            </div>
        @else
            <div class="nvm-txs nvm-tks">
                @foreach($bookings as $booking)
                    @include('provider.partials.job-row', ['booking' => $booking])
                @endforeach
            </div>
            @if($bookings->hasPages())<div class="nvm-pager nvm-gap-t">{{ $bookings->links() }}</div>@endif
        @endif
    </section>

    <x-nova.learn-banner :user="$provider->user" />
    <x-nova.tools-banner area="provider" />
</div>
@endsection
