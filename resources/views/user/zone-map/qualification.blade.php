{{--
 | เข้ารับการสอบเป็นผู้จัดการเขต + เกจความคืบหน้า (เจ้าของสั่ง 2026-12-30)
 | กดเข้ารับการสอบ → เรียนและสอบครบ → จองเขต (เริ่มจับเวลา) → บิลครบทันเวลา → ทีมงานอนุมัติ
 | ข้อมูลและกติกาทั้งหมดมาจาก ZoneManagerQualification
 --}}
@extends('layouts.user-nova')

@section('title', 'คุณสมบัติผู้จัดการเขต')

@php
    $card = 'rounded-3xl bg-white ring-1 ring-slate-200 shadow-sm dark:bg-[#101b3b] dark:ring-white/10';
    $soft = 'inline-flex min-h-[48px] items-center justify-center gap-2 rounded-2xl px-4 font-semibold text-slate-700 ring-1 ring-slate-300 transition hover:bg-slate-50 dark:text-slate-100 dark:ring-white/20 dark:hover:bg-white/5';
    $gold = 'inline-flex min-h-[48px] items-center justify-center gap-2 rounded-2xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 font-bold text-slate-900 shadow-sm transition hover:brightness-105 disabled:opacity-60';
    $ok = 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200';
    $wait = 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300';

    $status = $check['status'];
    $applied = $status !== 'not_applied';
    $total = count($check['courses']);
    $minBills = $check['min_bills'];
    $daysLeft = $check['ends_at'] && $check['ends_at']->isFuture() ? max(1, (int) ceil(now()->diffInDays($check['ends_at']))) : 0;

    $endsText = $check['ends_at'] ? $check['ends_at']->format('d/m/').($check['ends_at']->year + 543).$check['ends_at']->format(' H:i') : '';

    // เกจ: [ชื่อ, ทำได้, เป้า, หน่วย]
    $gauges = array_values(array_filter([
        $total > 0 ? ['เรียนจบ', $check['learned'], $total, 'หลักสูตร'] : null,
        $total > 0 ? ['สอบผ่าน', $check['examined'], $total, 'หลักสูตร'] : null,
        $minBills > 0 ? ['บิลในเขต', min($check['bills'], $minBills), $minBills, 'บิล'] : null,
    ]));
    $percent = $check['passed'] ? 100 : ($gauges === [] ? 0 : min(99, (int) floor(array_sum(array_map(fn ($g) => $g[1] / $g[2], $gauges)) / count($gauges) * 100)));

    $left = array_values(array_filter([
        $total > $check['learned'] ? 'เรียนให้จบอีก '.($total - $check['learned']).' หลักสูตร' : null,
        $total > $check['examined'] ? 'สอบให้ผ่านอีก '.($total - $check['examined']).' หลักสูตร' : null,
        ! $check['passed'] && $minBills > 0 && $claimCount === 0 ? 'จองเขตที่จะดูแล (ได้สิทธิ์จองเมื่อสอบผ่านครบ)' : null,
        $minBills > $check['bills'] ? 'ทำบิลในเขตอีก '.number_format($minBills - $check['bills']).' บิล'.($daysLeft > 0 ? ' ภายใน '.$daysLeft.' วัน' : '') : null,
    ]));
    [$headline, $detail] = match ($status) {
        'studying' => ['ยังไม่ผ่าน: กำลังเรียนและสอบ', 'เรียนจบและสอบผ่านครบทุกหลักสูตรแล้ว คุณจะได้สิทธิ์จองเขต'],
        'booking' => ['ยังไม่ผ่าน: สอบครบแล้ว จองเขตได้เลย', 'จองเขตแรกแล้วเริ่มทำผลงานได้ทันที ต้องครบ '.$periodText],
        'trial' => ['ยังไม่ผ่าน: กำลังทำผลงาน', 'เหลือเวลา '.$daysLeft.' วัน ครบกำหนด '.$endsText],
        'expired' => ['ไม่ผ่านรอบนี้: หมดเวลาแล้ว', 'ครบกำหนดเมื่อ '.$endsText.' ระบบปล่อยเขตคืนให้คนอื่นจองได้ คุณจองอำเภอเดิมซ้ำได้หลังถูกปล่อย '.\App\Services\ZoneMapService::REBOOK_HOURS.' ชั่วโมง ผลเรียนและผลสอบของคุณยังอยู่'],
        'passed' => ['ผ่านครบทุกข้อแล้ว', $approved ? 'คุณเป็นผู้จัดการเขตที่ได้รับอนุมัติแล้ว' : 'รอทีมงานพิจารณาอนุมัติเป็นผู้จัดการเขต'],
        default => ['', ''],
    };
@endphp

@section('content')
<div class="mx-auto max-w-4xl space-y-5 pb-10">
    <section data-tour="network.zone-qualification.status" class="rounded-3xl bg-gradient-to-br from-[#0b1533] via-[#14224d] to-[#2a1b5c] p-5 text-white shadow-lg ring-1 ring-amber-300/30 sm:p-7">
        @if (! $enabled)
            <h1 class="text-2xl font-bold sm:text-3xl">คุณสมบัติผู้จัดการเขต</h1>
            <p class="mt-2 text-base text-indigo-100/80">ตอนนี้ทีมงานพิจารณาผู้จัดการเขตเป็นรายคน</p>
        @elseif (! $applied)
            <h1 class="text-2xl font-bold sm:text-3xl">อยากเป็นผู้จัดการเขต?</h1>
            <p class="mt-2 text-base text-indigo-100/80">
                {{ $approved ? 'คุณเป็นผู้จัดการเขตอยู่แล้ว กดเข้ารับการสอบเมื่อต้องการหนังสือแต่งตั้งฉบับใหม่' : 'กดเข้ารับการสอบก่อน ระบบจึงเริ่มบันทึกความคืบหน้าของคุณ' }}
            </p>
            <form method="POST" action="{{ route('user.zone-map.qualification.apply') }}" class="mt-5" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <button type="submit" :disabled="busy" class="{{ $gold }} w-full sm:w-auto"><i class="fa-solid fa-pen" aria-hidden="true"></i> เข้ารับการสอบเป็นผู้จัดการเขต</button>
            </form>
        @else
            <p class="text-sm text-indigo-100/80">คุณสมบัติผู้จัดการเขต{{ $check['round'] > 1 ? ' · รอบที่ '.$check['round'] : '' }}</p>
            <h1 class="mt-1 text-2xl font-bold sm:text-3xl">{{ $headline }}</h1>
            <p class="mt-2 text-base text-indigo-100/80">{{ $detail }}</p>
            <div class="mt-5 flex items-center gap-3">
                <svg viewBox="0 0 100 6" preserveAspectRatio="none" class="h-4 w-full rounded-full" role="img" aria-label="ความคืบหน้ารวม {{ $percent }}%">
                    <rect width="100" height="6" fill="#ffffff" fill-opacity="0.2"></rect>
                    <rect width="{{ $percent }}" height="6" fill="currentColor" class="{{ $check['passed'] ? 'text-emerald-400' : 'text-amber-300' }}"></rect>
                </svg>
                <span class="shrink-0 text-2xl font-bold text-amber-200">{{ $percent }}%</span>
            </div>
            @if ($status === 'expired')
                <div class="mt-5" x-data="{ sure: false, busy: false }">
                    <button type="button" x-show="!sure" @click="sure = true" class="{{ $gold }} w-full sm:w-auto">เริ่มทำผลงานรอบใหม่</button>
                    <form x-show="sure" x-cloak method="POST" action="{{ route('user.zone-map.qualification.restart') }}" @submit="busy = true">
                        @csrf
                        <p class="mb-3 text-base font-semibold text-amber-200">เริ่มรอบใหม่แล้วต้องจองเขตใหม่และเริ่มนับบิลใหม่ ผลเรียนและผลสอบยังอยู่</p>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <button type="submit" :disabled="busy" class="{{ $gold }}">ยืนยันเริ่มรอบใหม่</button>
                            <button type="button" @click="sure = false" class="inline-flex min-h-[48px] items-center justify-center rounded-2xl px-5 font-semibold text-white ring-1 ring-white/30 transition hover:bg-white/10">ยังก่อน</button>
                        </div>
                    </form>
                </div>
            @elseif ($status === 'booking' && $canBook)
                <a href="{{ route('user.zone-map.index', ['view' => 'book']) }}" class="{{ $gold }} mt-5 w-full sm:w-auto"><i class="fa-solid fa-map" aria-hidden="true"></i> ไปจองเขต</a>
            @endif
        @endif
    </section>

    @if ($enabled && ! $keepsZones && ! $check['passed'] && $deadlineText)
        <section class="rounded-3xl bg-amber-50 p-5 text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">
            <h2 class="text-lg font-bold"><i class="fa-solid fa-clock" aria-hidden="true"></i> ต้องผ่านครบทุกข้อก่อนวันที่ {{ $deadlineText }}</h2>
            <p class="mt-1 text-base leading-relaxed">{{ $claimCount > 0 ? 'คุณถือเขตอยู่ '.number_format($claimCount).' อำเภอ ถ้าไม่ทัน ระบบจะปล่อยเขตและหมุดออฟฟิศของคุณคืนเอง' : 'ถ้าไม่ทัน เขตที่จองไว้จะถูกปล่อยคืนเอง' }}</p>
        </section>
    @endif

    @if ($enabled && ! $applied)
        <section class="{{ $card }} p-5">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white">ขั้นตอน</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5 text-base leading-relaxed text-slate-700 dark:text-slate-200">
                <li>กดเข้ารับการสอบเป็นผู้จัดการเขต</li>
                @if ($total > 0)
                    <li>เรียนจบและสอบผ่าน {{ $total }} หลักสูตร: {{ implode(', ', array_column($check['courses'], 'title')) }} หลักสูตรที่เคยผ่านแล้วไม่ต้องสอบใหม่</li>
                @endif
                <li>สอบผ่านครบแล้วได้สิทธิ์จองเขต</li>
                @if ($minBills > 0)
                    <li>มีบิลที่ไรเดอร์ส่งเสร็จในเขตครบ {{ number_format($minBills) }} บิล {{ $periodText }} บิลเริ่มนับทันทีตั้งแต่จองอำเภอนั้น</li>
                    <li>ยกเลิกเขตเอง หรือไม่ครบตามเวลาแล้วระบบปล่อยเขตคืน คนอื่นจองได้ทันที ส่วนคุณจองอำเภอเดิมซ้ำไม่ได้ {{ \App\Services\ZoneMapService::REBOOK_HOURS }} ชั่วโมง</li>
                @endif
                <li>ครบทุกข้อแล้วทีมงานพิจารณาอนุมัติ</li>
            </ol>
        </section>
    @elseif ($enabled)
        <section data-tour="network.zone-qualification.gauges" class="{{ $card }} p-5">
            <div class="grid grid-cols-3 gap-3">
                @foreach ($gauges as [$label, $done, $goal, $unit])
                    <div class="flex flex-col items-center text-center">
                        <div class="relative h-20 w-20">
                            <svg viewBox="0 0 36 36" class="h-full w-full" role="img" aria-label="{{ $label }} {{ $done }} จาก {{ $goal }} {{ $unit }}">
                                <circle cx="18" cy="18" r="15.9155" fill="none" stroke="#94a3b8" stroke-opacity="0.35" stroke-width="3.5"></circle>
                                @if ($done > 0)
                                    <circle cx="18" cy="18" r="15.9155" fill="none" stroke="currentColor" stroke-width="3.5" stroke-dasharray="{{ round($done / $goal * 100, 1) }} 100" transform="rotate(-90 18 18)" class="{{ $done >= $goal ? 'text-emerald-500' : 'text-amber-500' }}"></circle>
                                @endif
                            </svg>
                            <span class="absolute inset-0 flex items-center justify-center text-lg font-bold text-slate-900 dark:text-white">{{ number_format($done) }}/{{ number_format($goal) }}</span>
                        </div>
                        <p class="mt-2 font-semibold text-slate-900 dark:text-white">{{ $label }}</p>
                        <p class="text-sm {{ $done >= $goal ? 'text-emerald-700 dark:text-emerald-200' : 'text-slate-600 dark:text-slate-300' }}">{{ $done >= $goal ? 'ผ่าน' : 'เหลืออีก '.number_format($goal - $done).' '.$unit }}</p>
                    </div>
                @endforeach
            </div>

            @if (! $check['passed'] && $left !== [])
                <div class="mt-5 rounded-2xl bg-amber-50 p-4 dark:bg-amber-900/30">
                    <h2 class="font-bold text-amber-800 dark:text-amber-200">เหลืออะไรบ้าง</h2>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-base text-amber-800 dark:text-amber-200">
                        @foreach ($left as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

        @if ($total > 0)
            <section data-tour="network.zone-qualification.courses" class="{{ $card }} p-5">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">หลักสูตรที่ต้องเรียนจบและสอบผ่าน</h2>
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

        @if ($minBills > 0)
            <section data-tour="network.zone-qualification.bills" class="{{ $card }} p-5">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">บิลแบบไหนที่นับ</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-base leading-relaxed text-slate-700 dark:text-slate-200">
                    <li>ลูกค้าสั่งของจากร้านในอำเภอที่คุณจองอยู่ แล้วไรเดอร์ของไทยพร้อมนำไปส่งถึงมือลูกค้า</li>
                    <li>สั่งหลังจากคุณจองอำเภอนั้น และไรเดอร์ส่งเสร็จก่อนหมดเวลา</li>
                    <li>นับตามอำเภอ ไม่ใช่ตามสายงาน บิลของลูกทีมนับเมื่อเข้าเงื่อนไขเดียวกันเท่านั้น</li>
                    <li>ถ้าไม่มีไรเดอร์ไปส่ง จะไม่นับ แม้ลูกค้าจ่ายเงินและได้ของแล้ว เช่น ลูกค้ามารับเอง ส่งพัสดุ ส่งของด่วน หรืองานบริการ</li>
                    <li>บิลที่ยกเลิกหรือคืนเงินไม่นับ</li>
                    <li>ถ้ายกเลิกหรือถูกปล่อยอำเภอ บิลของอำเภอนั้นจะไม่นับ และคุณจองอำเภอเดิมซ้ำไม่ได้ {{ \App\Services\ZoneMapService::REBOOK_HOURS }} ชั่วโมง</li>
                </ul>
                @if ($claimCount > 0 && $status === 'studying')
                    <p class="mt-3 rounded-2xl bg-amber-50 p-4 font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">คุณมีเขตที่จองไว้แล้ว {{ number_format($claimCount) }} อำเภอ บิลในเขตเริ่มนับแล้ว ไม่ต้องรอสอบผ่าน</p>
                @endif
                @if ($canOpenMap)
                    <a href="{{ route('user.zone-map.index', ['view' => 'book']) }}" class="{{ $soft }} mt-4 w-full sm:w-auto"><i class="fa-solid fa-map text-amber-600 dark:text-amber-300" aria-hidden="true"></i> เปิดแผนที่เขต</a>
                @endif
            </section>
        @endif
    @endif
</div>
@endsection
