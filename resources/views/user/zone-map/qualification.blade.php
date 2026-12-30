{{--
 | คุณสมบัติผู้จัดการเขตของฉัน (เจ้าของสั่ง 2026-12-30)
 | เรียนจบ + สอบผ่านหลักสูตรที่ต้องรู้ + บิลที่แบ่งปันผลแล้วในเขตที่จอง · ข้อมูลจาก ZoneManagerQualification
 --}}
@extends('layouts.user-nova')

@section('title', 'คุณสมบัติผู้จัดการเขต')

@php
    $card = 'rounded-3xl bg-white ring-1 ring-slate-200 shadow-sm dark:bg-[#101b3b] dark:ring-white/10';
    $soft = 'inline-flex min-h-[48px] items-center justify-center gap-2 rounded-2xl px-4 font-semibold text-slate-700 ring-1 ring-slate-300 transition hover:bg-slate-50 dark:text-slate-100 dark:ring-white/20 dark:hover:bg-white/5';
    $ok = 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200';
    $wait = 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300';
    $total = count($check['courses']);
    $billsOk = $check['bills'] >= $check['min_bills'];
@endphp

@section('content')
<div class="mx-auto max-w-4xl space-y-5 pb-10">
    <section class="rounded-3xl bg-gradient-to-br from-[#0b1533] via-[#14224d] to-[#2a1b5c] p-5 text-white shadow-lg ring-1 ring-amber-300/30 sm:p-7">
        <h1 class="text-2xl font-bold sm:text-3xl">คุณสมบัติผู้จัดการเขต</h1>
        <p class="mt-2 text-base text-indigo-100/80">
            @if ($approved)
                คุณเป็นผู้จัดการเขตที่ได้รับอนุมัติแล้ว
                @if ($enabled && ! $check['passed'])
                    แต่ต้องครบทุกข้อด้านล่างก่อน จึงจะออกหนังสือแต่งตั้งฉบับใหม่ได้
                @endif
            @elseif (! $enabled)
                ตอนนี้ทีมงานพิจารณาผู้จัดการเขตเป็นรายคน
            @elseif ($check['passed'])
                คุณสมบัติของคุณครบแล้ว แจ้งทีมงานให้พิจารณาอนุมัติได้เลย
            @else
                ทำให้ครบทุกข้อด้านล่าง แล้วแจ้งทีมงานให้พิจารณาอนุมัติ
            @endif
        </p>
    </section>

    @if ($enabled)
        @if ($total > 0)
            <section data-tour="network.zone-qualification.courses" class="{{ $card }} p-5">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">เรียนจบและสอบผ่านหลักสูตรที่ต้องรู้</h2>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">เรียนจบ {{ $check['learned'] }} จาก {{ $total }} หลักสูตร · สอบผ่าน {{ $check['examined'] }} จาก {{ $total }} หลักสูตร</p>
                <ul class="mt-3 divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach ($check['courses'] as $course)
                        <li class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="break-words font-semibold text-slate-900 dark:text-white">{{ $course['title'] }}</p>
                                <div class="mt-1.5 flex flex-wrap gap-2 text-xs font-semibold">
                                    <span class="rounded-full px-2.5 py-1 {{ $course['learned'] ? $ok : $wait }}"><i class="fa-solid {{ $course['learned'] ? 'fa-check' : 'fa-book-open' }}" aria-hidden="true"></i> {{ $course['learned'] ? 'เรียนจบแล้ว' : 'ยังเรียนไม่จบ' }}</span>
                                    <span class="rounded-full px-2.5 py-1 {{ $course['examined'] ? $ok : $wait }}"><i class="fa-solid {{ $course['examined'] ? 'fa-check' : 'fa-pen' }}" aria-hidden="true"></i> {{ $course['examined'] ? 'สอบผ่านแล้ว' : 'ยังสอบไม่ผ่าน' }}</span>
                                </div>
                            </div>
                            @unless ($course['learned'] && $course['examined'])
                                <a href="{{ route('user.classroom.course', $course['id']) }}" class="{{ $soft }} shrink-0">{{ $course['learned'] ? 'ไปสอบ' : 'ไปเรียน' }}</a>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($check['min_bills'] > 0)
            <section data-tour="network.zone-qualification.bills" class="{{ $card }} p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">บิลที่แบ่งปันผลแล้วในเขตที่จอง</h2>
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $billsOk ? $ok : $wait }}">{{ $billsOk ? 'ครบแล้ว' : 'ยังไม่ครบ' }}</span>
                </div>
                <p class="mt-2 text-3xl font-bold text-slate-900 dark:text-white">{{ number_format($check['bills']) }} <span class="text-base font-semibold text-slate-600 dark:text-slate-300">จาก {{ number_format($check['min_bills']) }} บิล</span></p>
                <progress class="mt-3 h-3 w-full" max="{{ $check['min_bills'] }}" value="{{ min($check['bills'], $check['min_bills']) }}" aria-label="จำนวนบิลที่ทำได้"></progress>
                <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-300">นับบิลของร้านหรืองานในอำเภอที่คุณจองอยู่ สั่งตั้งแต่วันที่คุณจองอำเภอนั้น และเสร็จสิ้นจนระบบแบ่งปันผลแล้ว บิลที่คืนเงินไม่นับ ถ้าปล่อยอำเภอ บิลของอำเภอนั้นจะไม่ถูกนับ</p>
                @if ($claimCount === 0)
                    <p class="mt-3 rounded-2xl bg-amber-50 p-4 text-sm font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">
                        คุณยังไม่ได้จองอำเภอ จึงยังไม่มีบิลให้นับ{{ $canBook ? '' : ' และตอนนี้ยังไม่เปิดให้สมาชิกทั่วไปจองเอง กรุณาติดต่อทีมงาน' }}
                    </p>
                @endif
                @if ($canBook)
                    <a href="{{ route('user.zone-map.index', ['view' => 'book']) }}" class="{{ $soft }} mt-4 w-full sm:w-auto"><i class="fa-solid fa-map text-amber-600 dark:text-amber-300" aria-hidden="true"></i> เปิดแผนที่เขต</a>
                @endif
            </section>
        @endif
    @endif
</div>
@endsection
