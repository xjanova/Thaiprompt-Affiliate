@extends('layouts.user-nova')
@section('title', 'จัดการห้องประชุมและรีเลย์')
@section('content')
@php
    $button = 'px-3 py-2 rounded-lg text-sm font-semibold ring-1 ring-slate-300 dark:ring-slate-600 hover:ring-amber-500';
    $input = 'block mt-1 w-full rounded-xl border-slate-300 dark:border-slate-600 dark:bg-slate-900';
@endphp
<div class="max-w-6xl mx-auto px-3 py-6 space-y-5 text-slate-900 dark:text-slate-100" x-data="{
    s: null, problem: '', busy: false, timer: null,
    init() { this.read(); this.timer = setInterval(() => { if(!document.hidden) this.read() }, 30000) },
    destroy() { clearInterval(this.timer) },
    async read() {
        if(this.busy) return
        this.busy = true
        try {
            const r = await fetch({{ Js::from(route('meeting.control.status', [], false)) }}, {headers: {Accept: 'application/json'}})
            if (!r.ok) throw new Error()
            this.s = await r.json()
            this.problem = this.s.problem
        } catch { this.s = null; this.problem = 'อ่านสถานะไม่ได้ ลองโหลดหน้าอีกครั้ง' }
        finally { this.busy = false }
    }
}">
    <header class="flex gap-3 items-center flex-wrap">
        <a href="{{ route('meeting.index') }}" class="{{ $button }}">‹ ห้องของฉัน</a>
        <h1 class="text-2xl font-bold">จัดการห้องประชุมและรีเลย์</h1>
    </header>
    @if (session('notice'))<p role="status" class="font-semibold text-emerald-700 dark:text-emerald-300">{{ session('notice') }}</p>@endif
    @if ($errors->any())<p role="alert" class="text-red-600">{{ $errors->first() }}</p>@endif
    <section class="bg-slate-950 text-white rounded-2xl p-5 sm:p-7 space-y-5">
        <div class="flex gap-3 justify-between items-center flex-wrap">
            <h2 class="font-bold text-lg !text-white">LiveKit <span class="text-amber-300" x-show="s?.paused" x-cloak>· พักการเข้าห้อง</span></h2>
            <button type="button" @click="read()" :disabled="busy" class="{{ $button }}" x-text="busy ? 'กำลังตรวจ…' : 'ตรวจอีกครั้ง ' + (s?.checked || '')"></button>
        </div>
        <p role="alert" x-show="problem" x-text="problem" class="text-red-300"></p>
        <div class="grid gap-6 md:grid-cols-2">
            <template x-if="s?.online">
                <div>
                    <p class="text-3xl font-bold" x-text="'เหลือ ' + s.available + ' เครื่อง'"></p>
                    <p class="my-2 text-sm" x-text="'ใช้อยู่ ' + s.devices + ' จาก ' + s.capacity + ' เครื่อง (' + s.load + '%)'"></p>
                    <div class="rounded-full overflow-hidden bg-slate-700 h-3">
                        <div class="h-full" :class="s.load >= 90 ? 'bg-red-400' : 'bg-teal-400'" :style="{width: Math.min(100, s.load) + '%'}"></div>
                    </div>
                    <p class="mt-3 text-sm text-slate-300" x-text="'ส่งสัญญาณ ' + s.publishers + ' เครื่อง · API ตอบใน ' + s.ms + ' ms'"></p>
                </div>
            </template>
            <template x-if="s">
                <div>
                    <p class="text-amber-300">คาดการณ์สูงสุดใน 24 ชั่วโมง</p>
                    <p class="text-xl font-semibold my-1" x-text="s.forecast.at ? s.forecast.at + ' น. · ' + s.forecast.peak + ' คน' : 'ไม่มีนัดในช่วงนี้'"></p>
                    <p x-show="s.forecast.peak > s.capacity" class="text-red-300" x-text="'เกินความจุที่ตั้งไว้ ' + (s.forecast.peak - s.capacity) + ' เครื่อง'"></p>
                    <p class="text-sm text-slate-300">รวมยอดที่ผู้จัดคาดไว้เมื่อนัดซ้อนกัน คิดคนละเครื่อง ห้องที่ไม่ระบุจำนวนใช้เพดานต่อห้อง</p>
                </div>
            </template>
        </div>
        <p class="text-xs text-slate-300">ตรวจทุก 30 วินาที · ความจุอิงจำนวนเครื่องที่ตั้งไว้ ไม่ใช่ค่า CPU หรือแบนด์วิดท์</p>
    </section>
    <form method="POST" action="{{ route('meeting.control.settings') }}" class="space-y-4">
        @csrf
        <div class="grid sm:grid-cols-3 gap-4">
            @foreach (['daily_rooms' => ['ห้องต่อวัน รวมทุกทีม', $limit->daily_rooms, 1000], 'room_people' => ['คนต่อห้อง รวมผู้จัด', $limit->people(), 10000], 'relay_devices' => ['ความจุเพื่อประเมินโหลด (เครื่อง)', $limit->relay_devices, 100000]] as $key => [$label, $value, $max])
                <label class="text-sm font-semibold">{{ $label }}<input class="{{ $input }}" type="number" name="{{ $key }}" required min="1" max="{{ $max }}" value="{{ old($key, $value) }}"></label>
            @endforeach
        </div>
        <div class="flex items-center flex-wrap gap-4 justify-between">
            <label><input type="checkbox" value="1" name="paused" @checked($limit->paused)> พักการเข้าห้องใหม่ทุกห้อง คนที่อยู่ในห้องยังประชุมต่อได้</label>
            <button class="px-4 py-3 bg-amber-300 text-slate-950 rounded-xl font-bold">บันทึกการตั้งค่า</button>
        </div>
    </form>
    <section>
        <header class="flex items-center justify-between border-b border-slate-300 py-3 gap-2">
            <h2 class="font-bold text-lg">ห้องที่ยังไม่ปิด ({{ $rooms->total() }})</h2>
            <a href="{{ route('meeting.control') }}" class="{{ $button }}">โหลดรายชื่อใหม่</a>
        </header>
        @forelse ($rooms as $room)
            <article class="flex flex-wrap gap-3 items-center py-4 border-b border-slate-300 dark:border-slate-700">
                <div class="flex-1 min-w-48">
                    <strong class="break-words">{{ $room->title }}</strong>
                    @if ($room->isClosing())<p class="text-red-600 dark:text-red-300">รอรีเลย์ยืนยันการปิดห้อง · ไม่รับคนเพิ่ม</p>@endif
                    <p class="text-sm opacity-80">{{ $room->host?->name }} · {{ ($room->starts_at ?? $room->created_at)->format('d/m/Y H:i') }} น.</p>
                </div>
                <div class="text-sm" x-data="{ code: {{ Js::from($room->code) }} }">
                    <strong x-text="s?.online ? (s.rooms[code] || 0) + ' เครื่องออนไลน์' : 'ไม่ทราบจำนวน'"></strong>
                    <template x-if="s?.quality?.[code]">
                        <p :class="s.quality[code].poor && 'text-red-500'" x-text="'สัญญาณดี ' + s.quality[code].good + ' · อ่อนหรือหลุด ' + s.quality[code].poor"></p>
                    </template>
                </div>
                <form class="flex flex-wrap gap-2" method="POST" action="{{ route('meeting.control.manage', $room) }}">
                    @csrf
                    <button name="action" class="{{ $button }}" value="{{ $room->locked ? 'unlock' : 'lock' }}">{{ $room->locked ? 'ปลดล็อก' : 'ล็อกห้อง' }}</button>
                    <button name="action" class="{{ $button }}" value="mute" onclick="return confirm('ปิดไมค์สมาชิกในห้องนี้?')">ปิดไมค์สมาชิก</button>
                    <button name="action" class="{{ $button }} text-red-600 dark:text-red-300" value="end" onclick="return confirm('จบการประชุมทุกเครื่องและยกเลิกลิงก์นี้?')">{{ $room->isClosing() ? 'ลองปิดห้องอีกครั้ง' : 'ปิดห้อง' }}</button>
                </form>
            </article>
        @empty
            <p class="py-6">ยังไม่มีห้องที่เปิดหรือจองไว้</p>
        @endforelse
        {{ $rooms->links() }}
    </section>
</div>
@endsection
