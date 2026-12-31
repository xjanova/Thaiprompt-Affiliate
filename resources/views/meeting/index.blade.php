{{--
 | ห้องประชุมของฉัน (2026-12-30) — ผู้ดูแลระบบสูงสุด · CEO · ผู้จัดการเขตที่อนุมัติแล้ว สร้างห้องแล้วได้ลิงก์ส่งให้ทีมงาน เปิดพร้อมกันได้หลายห้อง
--}}
@extends('layouts.user-nova')

@section('title', 'ห้องประชุม')

@section('content')
@php
    $card = 'rounded-2xl bg-white dark:bg-gray-800 ring-1 ring-gray-200 dark:ring-gray-700 shadow-sm';
    $input = 'w-full rounded-xl border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-base focus:border-amber-500 focus:ring-amber-500';
    $gold = 'inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 py-3 text-base font-bold text-slate-900 shadow hover:from-amber-200 hover:to-amber-400 transition';
    $ghost = 'inline-flex items-center justify-center gap-2 rounded-xl px-4 py-3 text-sm font-semibold ring-1 ring-gray-300 dark:ring-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition';
    $thumb = fn (string $theme) => asset('images/meeting/'.(isset(\App\Models\MeetingRoom::THEMES[$theme]) ? $theme : 'royal').'-thumb.webp');
@endphp

<div class="max-w-5xl mx-auto px-4 py-6 space-y-6" x-data="{
    copied: '',
    async copy(code, text) {
        try { await navigator.clipboard.writeText(text); this.copied = code; setTimeout(() => this.copied = '', 2500); }
        catch (e) { window.prompt('คัดลอกลิงก์นี้', text); }
    },
}">
    <header class="relative overflow-hidden rounded-2xl shadow-sm">
        <img src="{{ asset('images/meeting/hero.webp') }}" alt="" class="block w-full h-40 sm:h-56 object-cover">
        <h1 class="absolute left-4 bottom-4 rounded-xl bg-slate-950/70 px-4 py-2 text-2xl font-bold !text-white">ห้องประชุม</h1>
    </header>
    <nav class="flex gap-2 flex-wrap">
        <a href="{{ route('meeting.calendar') }}" class="{{ $ghost }}">เปิดปฏิทินห้องประชุม</a>
        <a href="#book" class="{{ $gold }}">จองหรือเปิดห้อง</a>
        @if ($admin)<a href="{{ route('meeting.control') }}" class="{{ $ghost }}">จัดการทุกห้องและรีเลย์</a>@endif
    </nav>
    @if (session('notice'))<p role="status" class="text-emerald-700 dark:text-emerald-300">{{ session('notice') }}</p>@endif
    @if ($errors->any())<p role="alert" class="text-red-700 dark:text-red-300">{{ $errors->first() }}</p>@endif

    @unless ($ready)
        <p class="rounded-xl bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-200 px-4 py-3">ระบบประชุมยังไม่พร้อมใช้งาน สร้างห้องไว้ก่อนได้ แต่ยังเข้าห้องไม่ได้</p>
    @endunless

    @foreach ($open as $room)
        @php
            $unverified = $room->status === 'live' && $room->pastBookingDay() && $relayRooms === null;
            $occupied = ($relayRooms[$room->relayName()]['devices'] ?? 0) > 0;
            $available = ! $room->isClosing() && ! $room->bookingExpired($occupied);
        @endphp
        <article class="{{ $card }} p-5 {{ session('created') === $room->code ? 'ring-2 ring-amber-500' : '' }}">
            @if (session('created') === $room->code)
                <p class="mb-3 font-semibold text-green-700 dark:text-green-300">สร้างห้องแล้ว คัดลอกลิงก์ส่งให้ทีมงานได้เลย</p>
            @endif
            <div class="flex flex-wrap items-center gap-3">
                <img src="{{ $thumb($room->theme) }}" alt="" class="w-24 h-14 rounded-xl object-cover shrink-0">
                <div class="min-w-0 flex-1">
                    <h3 class="font-bold text-gray-900 dark:text-white truncate">{{ $room->title }}</h3>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        @if ($available)
                            {{ $room->starts_at ? 'นัด '.$room->starts_at->locale('th')->translatedFormat('j M').' '.$room->starts_at->format('H:i').' น.' : 'เปิดเข้าได้ทันที' }}{{ $room->status === 'live' ? ' · กำลังประชุม' : '' }}
                        @elseif ($unverified)
                            ยังตรวจสถานะห้องข้ามวันไม่ได้ ลองโหลดหน้าใหม่อีกครั้ง
                        @else
                            {{ $room->isClosing() ? 'รีเลย์ยังไม่ยืนยันการปิดห้อง' : 'เลยวันจองแล้ว กรุณาจองห้องใหม่' }}
                        @endif
                    </p>
                </div>
            </div>
            @if ($available)
                <p class="mt-3 px-3 py-2 rounded-lg bg-gray-100 dark:bg-gray-900 text-sm text-gray-700 dark:text-gray-300 break-all select-all">{{ $room->inviteUrl() }}</p>
            @endif
            <div class="mt-3 flex flex-wrap gap-2" @if ($loop->first) data-tour="network.meeting-rooms.room" @endif>
                @if ($available)
                <a href="{{ route('meeting.show', $room) }}" class="{{ $gold }} flex-1 sm:flex-none">เข้าห้อง</a>
                <button type="button" class="{{ $ghost }} flex-1 sm:flex-none" @click="copy({{ Js::from($room->code) }}, {{ Js::from('ห้องประชุม '.$room->title."\n".($room->starts_at ? $room->starts_at->locale('th')->translatedFormat('j M').' '.$room->starts_at->format('H:i')." น.\n" : '').$room->inviteUrl()) }})"><span x-text="copied === {{ Js::from($room->code) }} ? 'คัดลอกแล้ว' : 'คัดลอกลิงก์เชิญ'">คัดลอกลิงก์เชิญ</span></button>
                <a href="https://line.me/R/msg/text/?{{ rawurlencode('ห้องประชุม '.$room->title."\n".$room->inviteUrl()) }}" target="_blank" rel="noopener" class="{{ $ghost }} flex-1 sm:flex-none">ส่งใน LINE</a>
                @endif
                <form method="POST" action="{{ route('meeting.end', $room) }}" onsubmit="return confirm('จบและปิดห้องนี้? ลิงก์เดิมจะใช้ไม่ได้อีก')" class="flex-1 sm:flex-none">@csrf<button class="{{ $ghost }} w-full text-red-600 dark:text-red-300">{{ $room->isClosing() ? 'ลองปิดห้องอีกครั้ง' : 'ปิดห้อง' }}</button></form>
            </div>
            @includeWhen($available, 'meeting._team')
        </article>
    @endforeach
    {{ $open->links() }}

    <form id="book" method="POST" action="{{ route('meeting.store') }}" class="{{ $card }} p-5 space-y-5 scroll-mt-20" x-data="{ sending: false }" @submit="sending = true">
        @csrf
        <h2 class="text-lg font-bold text-gray-900 dark:text-white">สร้างห้องใหม่</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300">วันละ {{ $limit->daily_rooms }} ห้อง รวมทุกทีม · ห้องละ {{ $limit->people() }} คน รวมผู้จัด · ปฏิทินจะแสดงชื่อผู้จัดและเวลา</p>
        <div class="grid gap-4 md:grid-cols-[2fr_1fr]" data-tour="network.meeting-rooms.name">
            <label class="block"><span class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">ชื่อห้อง</span>
                <input type="text" name="title" maxlength="120" required value="{{ old('title') }}" placeholder="เช่น ประชุมทีมประจำสัปดาห์" class="{{ $input }}">
                @error('title')<span class="text-sm text-red-600 dark:text-red-300">{{ $message }}</span>@enderror
            </label>
            <label class="block"><span class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">วันเวลานัด (ไทย) · เว้นว่างเพื่อเปิดทันที</span>
                <input type="datetime-local" name="starts_at" min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('starts_at', $booking ? $booking.'T'.($booking === today()->toDateString() ? min(now()->addMinutes(15), today()->endOfDay())->format('H:i') : '09:00') : '') }}" class="{{ $input }}">
                @error('starts_at')<span class="text-sm text-red-600 dark:text-red-300">{{ $message }}</span>@enderror
            </label>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 text-sm text-gray-700 dark:text-gray-300">
            <label>ระยะเวลาที่คาดไว้ (นาที)
                <input class="{{ $input }}" type="number" name="duration_minutes" min="15" max="720" required value="{{ old('duration_minutes', 60) }}">
            </label>
            <label>คาดว่าจะเข้าร่วมกี่คน รวมผู้จัด
                <input class="{{ $input }}" type="number" name="expected_people" min="1" max="{{ $limit->people() }}" required value="{{ old('expected_people', min(10, $limit->people())) }}">
            </label>
        </div>
        <fieldset data-tour="network.meeting-rooms.theme">
            <legend class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">ธีมห้อง เปลี่ยนได้ตลอดระหว่างประชุม</legend>
            <div class="grid grid-cols-3 gap-3">
                @foreach (\App\Models\MeetingRoom::THEMES as $key => $label)
                    <label class="cursor-pointer rounded-xl ring-1 ring-gray-200 dark:ring-gray-700 overflow-hidden has-[:checked]:ring-2 has-[:checked]:ring-amber-500">
                        <img src="{{ $thumb($key) }}" alt="" loading="lazy" class="block w-full aspect-video object-cover">
                        <span class="flex items-center gap-2 px-3 py-2 text-sm text-gray-800 dark:text-gray-100"><input type="radio" name="theme" value="{{ $key }}" @checked(old('theme', 'royal') === $key) class="text-amber-500 focus:ring-amber-500">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="grid gap-x-6 gap-y-3 sm:grid-cols-2" data-tour="network.meeting-rooms.rules">
            @foreach (['mute_on_join' => ['ปิดไมค์ทุกคนตอนเข้าห้อง', true], 'allow_unmute' => ['สมาชิกเปิดไมค์เองได้', true], 'allow_share' => ['สมาชิกแชร์หน้าจอได้', false], 'waiting_room' => ['ต้องรออนุมัติก่อนเข้าห้อง', false], 'multi_device' => ['ไอดีเดียวเข้าได้หลายเครื่อง', true]] as $key => [$label, $default])
                <label class="flex items-center gap-3 text-gray-800 dark:text-gray-100"><input type="checkbox" name="{{ $key }}" value="1" @checked(old('_token') ? old($key) : $default) class="w-5 h-5 rounded text-amber-500 focus:ring-amber-500">{{ $label }}</label>
            @endforeach
        </div>
        <button class="{{ $gold }} w-full sm:w-auto" data-tour="network.meeting-rooms.create" :disabled="sending"><span x-text="sending ? 'กำลังสร้าง…' : 'สร้างห้อง'">สร้างห้อง</span></button>
    </form>

    @if ($ended->isNotEmpty())
        <section class="{{ $card }} p-5">
            <h2 class="font-bold text-gray-900 dark:text-white mb-2">ประชุมที่จบแล้ว</h2>
            <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                @foreach ($ended as $room)
                    <li class="py-2 flex justify-between gap-3 text-sm text-gray-700 dark:text-gray-300"><span class="truncate">{{ $room->title }}</span><span class="whitespace-nowrap">{{ $room->ended_at?->locale('th')->translatedFormat('j M H:i') }} · เข้า {{ $room->joined_count }} คน</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
