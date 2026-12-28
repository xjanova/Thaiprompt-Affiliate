{{-- งานใหม่ที่รอตอบ (provider.bookings.pending) — ตัวแปร: bookings, jobs, provider, pageTitle --}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@php $lamp = \App\Support\ProviderPanel::lampOf($provider); @endphp

@section('content')
<div class="nvm-stack">
    <section class="nvm-ph" aria-labelledby="pv-pend-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">New jobs</div>
                <h1 id="pv-pend-h">งานใหม่</h1>
                <p class="nvm-ph__lead">{{ $bookings->isEmpty() ? 'งานที่ระบบส่งมาให้คุณจะขึ้นที่นี่' : 'ตอบก่อนหมดเวลา ไม่อย่างนั้นระบบจะส่งต่อให้คนอื่น' }}</p>
                <div class="nvm-pills"><span class="nvm-pill {{ ['online' => 'nvm-pill--ok', 'busy' => 'nvm-pill--gold'][$lamp] ?? 'nvm-pill--glass' }}">{{ \App\Support\ProviderPanel::statusText($provider) }}</span></div>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/deco/bell.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    <div data-tour="provider.pending.list">
        @if($bookings->isEmpty())
            <div class="nvm-card nvm-empty">
                <img src="{{ asset('images/nova/deco/'.($lamp === 'online' ? 'lamp' : 'lantern').'.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>ยังไม่มีงานใหม่</b>
                {{ match ($lamp) { 'online' => 'คุณเปิดรับงานอยู่ มีงานตรงกับที่ตั้งไว้เมื่อไรจะแจ้งเตือนทันที', 'busy' => 'จบงานที่ทำอยู่ก่อน แล้วระบบจะส่งงานใหม่ให้', default => 'ตอนนี้ปิดรับงานอยู่ เปิดได้ที่แดชบอร์ด' } }}
                <div><a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route($lamp === 'busy' ? 'provider.bookings.index' : 'provider.dashboard') }}">{{ $lamp === 'busy' ? 'ดูงานที่รับไว้' : 'ไปแดชบอร์ด' }}</a></div>
            </div>
        @else
            <div class="nvm-rd-jobs">
                @foreach($bookings as $booking)
                    @include('provider.partials.job-card', ['booking' => $booking, 'job' => $jobs[$booking->id] ?? null])
                @endforeach
            </div>
        @endif
    </div>
</div>
@include('provider.partials.reject-modal')
@endsection

@push('scripts')
    @include('provider.partials.scripts')
@endpush
