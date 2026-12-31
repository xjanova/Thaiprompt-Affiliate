@extends('layouts.user-nova')
@section('title', 'ปฏิทินห้องประชุม')
@section('content')
@php
    $url = fn ($date) => route('meeting.calendar', ['day' => $date->toDateString()]);
    $remaining = max(0, $daily - $agenda->count());
    $nav = 'inline-flex items-center justify-center rounded-xl border border-slate-300 dark:border-slate-600 min-w-10 min-h-10 px-3 hover:border-amber-500';
@endphp
<div class="max-w-5xl mx-auto px-3 py-6 text-slate-900 dark:text-slate-100">
    <header class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div><h1 class="text-2xl font-bold">ปฏิทินห้องประชุม</h1>
            <p class="text-sm opacity-75">เวลาไทย · จองได้วันละ {{ $daily }} ห้อง รวมทุกทีม</p>
        </div>
        @if ($canHost)<a class="{{ $nav }}" href="{{ route('meeting.index') }}">ห้องของฉัน</a>@endif
    </header>
    <div class="grid lg:grid-cols-[1.8fr_1fr] overflow-hidden rounded-2xl shadow-sm ring-1 ring-slate-200 dark:ring-slate-700">
        <section class="bg-white dark:bg-slate-800 p-3 sm:p-6" data-tour="network.meeting-calendar.month">
            <div class="flex items-center justify-between gap-2 flex-wrap mb-5">
                <h2 class="text-xl font-semibold">{{ $first->locale('th')->translatedFormat('F') }} {{ $first->year + 543 }}</h2>
                <nav class="flex gap-1" aria-label="เลือกเดือน">
                    @if ($first->year > 2020 || $first->month > 1)
                        <a class="{{ $nav }}" aria-label="เดือนก่อน" href="{{ $url($first->subMonth()) }}">‹</a>
                    @endif
                    <a class="{{ $nav }} text-sm" href="{{ route('meeting.calendar') }}">วันนี้</a>
                    @if ($first->year < 2037 || $first->month < 12)
                        <a class="{{ $nav }}" aria-label="เดือนถัดไป" href="{{ $url($first->addMonth()) }}">›</a>
                    @endif
                </nav>
            </div>
            <div class="grid grid-cols-7 gap-1 text-center tabular-nums">
                @foreach (['อา','จ','อ','พ','พฤ','ศ','ส'] as $weekday)
                    <span class="text-xs opacity-70 py-2">{{ $weekday }}</span>
                @endforeach
                @for ($i = 0; $i < $first->dayOfWeek; $i++)<span></span>@endfor
                @for ($i = 0; $i < $first->daysInMonth; $i++)
                    @php
                        $date = $first->addDays($i);
                        $used = $counts->get($date->toDateString(), 0);
                        $selected = $date->isSameDay($day);
                    @endphp
                    <a href="{{ $url($date) }}#agenda" aria-label="{{ $date->day }} ใช้ {{ $used }} จาก {{ $daily }} ห้อง"
                       @if ($selected) aria-current="date" @endif
                       @class(['relative grid place-items-center rounded-xl py-2 min-h-14 sm:min-h-20 hover:ring-2 hover:ring-amber-400',
                            'bg-amber-300 !text-slate-950' => $selected,
                            'ring-1 ring-amber-500' => ! $selected && $date->isToday(),
                            'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-200' => ! $selected && $used >= $daily,
                            'bg-slate-50 dark:bg-slate-900' => ! $selected && $used < $daily])>
                        <strong>{{ $date->day }}</strong>
                        <span class="text-[10px] sm:text-xs leading-5">{{ $used >= $daily ? 'เต็ม' : ($used ? $used.'/'.$daily : '–') }}</span>
                        <span class="w-3/4 h-1 rounded-full bg-slate-400/20 overflow-hidden">
                            <span class="block h-full {{ $used >= $daily ? 'bg-red-500' : 'bg-teal-500' }}" style="width:{{ min(100, 100*$used/$daily) }}%"></span>
                        </span>
                    </a>
                @endfor
            </div>
            <p class="mt-4 text-xs opacity-75">ตัวเลขใต้วันที่แสดงห้องที่ใช้ไป / โควตา · ขีดหมายถึงยังไม่มีการจอง</p>
        </section>
        <section id="agenda" class="p-5 sm:p-6 bg-slate-950 !text-white scroll-mt-20" data-tour="network.meeting-calendar.day">
            <h2 class="text-xl font-bold !text-white">{{ $day->locale('th')->translatedFormat('lที่ j F') }}</h2>
            <p class="text-amber-300 mt-1 mb-4">{{ $agenda->count() }} รายการ · {{ $remaining ? 'เหลือ '.$remaining.' ห้อง' : 'เต็มแล้ว' }}</p>
            @if ($canHost && $remaining && ! $day->isBefore(today()))
                <a class="block text-center py-3 bg-amber-300 !text-slate-950 font-bold rounded-xl mb-5" href="{{ route('meeting.index', ['day' => $day->toDateString()]) }}#book">จองห้องวันที่ {{ $day->locale('th')->translatedFormat('j M') }}</a>
            @elseif (! $canHost)
                <p class="text-sm text-slate-300 mb-4">ขอจองผ่านผู้จัดการเขตที่อนุมัติแล้ว CEO หรือผู้ดูแลระบบสูงสุด เข้าประชุมด้วยลิงก์จากผู้จัด</p>
            @endif
            <ol class="divide-y divide-slate-700">
                @forelse ($agenda as $item)
                    <li class="py-3">
                        <div class="flex justify-between gap-2 text-sm text-slate-300"><time>{{ $item['time'] }}</time><span>{{ $item['status'] }}</span></div>
                        <p class="font-semibold break-words mt-1">{{ $item['host'] }}</p>
                    </li>
                @empty
                    <li class="py-5 text-slate-300">ยังไม่มีนัดในวันนี้</li>
                @endforelse
            </ol>
        </section>
    </div>
</div>
@endsection
