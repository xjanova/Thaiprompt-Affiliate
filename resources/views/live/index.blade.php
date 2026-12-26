{{--
 | หน้ารวมไลฟ์สด (ธีม V4 · frontend-v4)
 | ข้อมูลจาก LiveController@index:
 |   $listing      ['live' => [...], 'upcoming' => [...], 'replays' => [...]] (LivePresenter::card)
 |   $liveEnabled  ระบบไลฟ์เปิดอยู่หรือไม่
 --}}
@extends('layouts.frontend-v4')

@section('title', 'ไลฟ์สดขายของ')
@section('meta_description', 'ดูไลฟ์สดจากร้านค้าบนไทยพร้อม ซื้อสินค้าราคาพิเศษเฉพาะตอนไลฟ์ได้ทันที')

@section('content')
<x-theme-v4.shop-kit />
<x-theme-v4.public-header active="shop" :search="false" />

<main class="flex-1 pb-12">
    <section class="sf-wrap pt-6">
        <div data-tour="order.live.header" class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold text-[var(--ink)] sm:text-3xl">🔴 ไลฟ์สดขายของ</h1>
                <p class="mt-1 text-sm text-[var(--ink2)]">ดูสด คุยกับร้าน แล้วกดใส่ตะกร้าได้เลย ราคาไลฟ์ใช้ได้เฉพาะตอนร้านกำลังไลฟ์</p>
            </div>
            <a href="{{ route('storefront.index') }}" class="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[var(--surf)] px-4 text-sm font-bold text-[var(--deep1)] shadow-[var(--raise)]">
                <i class="fas fa-store" aria-hidden="true"></i> ไปหน้าร้านค้า
            </a>
        </div>
    </section>

    @if(! $liveEnabled)
        <section class="sf-wrap pt-8">
            <div data-tour="order.live.closed" class="rounded-[22px] bg-[var(--surf)] p-8 text-center shadow-[var(--card-shadow-sm)]">
                <div class="text-4xl" aria-hidden="true">🎥</div>
                <div class="mt-3 text-base font-bold text-[var(--ink)]">ระบบไลฟ์สดยังไม่เปิดให้ใช้งาน</div>
                <div class="mt-1 text-sm text-[var(--ink2)]">เร็วๆ นี้คุณจะดูไลฟ์จากร้านค้าได้ที่หน้านี้</div>
            </div>
        </section>
    @else
        <section class="sf-wrap pt-8">
            <h2 class="mb-3 text-lg font-extrabold text-[var(--ink)]">กำลังไลฟ์ตอนนี้</h2>
            @if(count($listing['live']) > 0)
                <div data-tour="order.live.now" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 lg:gap-4">
                    @foreach($listing['live'] as $card)
                        @include('live._card', ['card' => $card, 'badge' => 'live'])
                    @endforeach
                </div>
            @else
                <div data-tour="order.live.now" class="rounded-[22px] bg-[var(--surf)] p-8 text-center shadow-[var(--card-shadow-sm)]">
                    <div class="text-4xl" aria-hidden="true">😴</div>
                    <div class="mt-3 text-base font-bold text-[var(--ink)]">ตอนนี้ยังไม่มีร้านไหนไลฟ์</div>
                    <div class="mt-1 text-sm text-[var(--ink2)]">กดติดตามร้านที่ชอบแล้วเปิดแจ้งเตือนไลฟ์ไว้ ร้านเริ่มไลฟ์เมื่อไรเราจะบอกคุณ</div>
                </div>
            @endif
        </section>

        @if(count($listing['upcoming']) > 0)
            <section class="sf-wrap pt-10">
                <h2 class="mb-3 text-lg font-extrabold text-[var(--ink)]">กำลังจะไลฟ์</h2>
                <div data-tour="order.live.upcoming" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 lg:gap-4">
                    @foreach($listing['upcoming'] as $card)
                        @include('live._card', ['card' => $card, 'badge' => 'upcoming'])
                    @endforeach
                </div>
            </section>
        @endif

        @if(count($listing['replays']) > 0)
            <section class="sf-wrap pt-10">
                <h2 class="mb-3 text-lg font-extrabold text-[var(--ink)]">ไลฟ์ย้อนหลัง</h2>
                <div data-tour="order.live.replays" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 lg:gap-4">
                    @foreach($listing['replays'] as $card)
                        @include('live._card', ['card' => $card, 'badge' => 'replay'])
                    @endforeach
                </div>
            </section>
        @endif
    @endif
</main>
@endsection
