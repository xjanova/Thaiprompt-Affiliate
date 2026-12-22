{{--
 | ตำแหน่ง GPS ของไรเดอร์ (admin.riders.locations) — ธีม V4 + OpenStreetMap/Leaflet
 | ตัวแปรจาก Admin\RiderController@locations: $rider, $latestLocation (RiderLocation|null), $locationHistory (24 ชม. ล่าสุด 100 จุด ใหม่→เก่า),
 |   $lastLocation (พิกัดล่าสุดจากตาราง riders + is_stale), $pageTitle
 | ปุ่ม "ตำแหน่งตอนนี้" เรียก admin.riders.latest-location (JSON)
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'ตำแหน่ง GPS')

@section('content')
@include('admin.riders.partials.v4-kit')
@include('admin.riders.partials.leaflet')
@include('admin.riders.partials.track-js')
@php
    $trackPoints = $locationHistory->sortBy(fn ($log) => ($log->recorded_at ?? $log->created_at)?->getTimestamp() ?? 0)
        ->map(fn ($log) => [
            'lat' => (float) $log->latitude,
            'lng' => (float) $log->longitude,
            't' => ($log->recorded_at ?? $log->created_at)?->toIso8601String(),
            'speed' => $log->speed !== null ? (float) $log->speed : null,
            'heading' => $log->heading !== null ? (float) $log->heading : null,
            'accuracy' => $log->accuracy !== null ? (float) $log->accuracy : null,
            'battery' => $log->battery_level !== null ? (int) $log->battery_level : null,
            'job_id' => $log->job_id !== null ? (int) $log->job_id : null,
        ])->values()->all();
    $latestAt = $latestLocation ? ($latestLocation->recorded_at ?? $latestLocation->created_at) : null;
@endphp
<x-royal.page-header :title="'ตำแหน่ง GPS: '.$rider->full_name" icon="fa-location-crosshairs" sub="เส้นทาง 24 ชั่วโมงล่าสุด (บันทึกเฉพาะช่วงที่มีงาน) และตำแหน่งปัจจุบัน" :back="route('admin.riders.show', $rider)">
    <a href="{{ route('admin.riders.playback', $rider) }}" class="tr-btn"><i class="fas fa-circle-play" aria-hidden="true"></i> เล่นย้อนหลัง</a>
    <a href="{{ route('admin.riders.map') }}" class="tr-btn"><i class="fas fa-map" aria-hidden="true"></i> แผนที่รวม</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="w1Track(@js($trackPoints), { latestUrl: @js(route('admin.riders.latest-location', $rider)) })" x-init="boot()">
    <div class="flex flex-wrap items-center gap-2">
        @include('admin.riders.partials.status', ['statusKind' => 'availability', 'statusValue' => $rider->availability, 'statusLabel' => null])
        @if ($lastLocation)
            @include('admin.riders.partials.pill', ['pillTone' => $lastLocation['is_stale'] ? 'warn' : 'ok', 'pillText' => $lastLocation['is_stale'] ? 'สัญญาณเงียบ' : 'สัญญาณสด', 'pillIcon' => 'fa-satellite-dish', 'pillTitle' => null])
        @endif
        <button type="button" class="tr-btn tr-btn-sm tr-btn-primary ml-auto" @click="refreshLatest()" :disabled="loading">
            <i class="fas fa-location-crosshairs" :class="loading ? 'fa-spin' : ''" aria-hidden="true"></i> ตำแหน่งตอนนี้
        </button>
    </div>

    <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,280px),1fr))] gap-4 items-start">

        {{-- ===== แผนที่ + ตัวเล่น ===== --}}
        <div class="tr-card tp-card !p-0 overflow-hidden col-span-full">
            <div class="h-[min(60vh,520px)] w-full min-h-[320px]" x-ref="map"></div>
            @if (count($trackPoints) > 1)
                <div class="py-3.5 px-4 flex flex-col gap-2.5">
                    <input type="range" class="w-full accent-tr-gold" min="0" :max="points.length - 1" :value="index" @input="seek($event.target.value)">
                    <div class="flex flex-wrap items-center justify-between gap-2.5">
                        <div class="flex gap-1.5 items-center">
                            <button type="button" class="tr-btn tr-btn-sm w-[38px] h-[38px]" @click="seek(0)" title="ไปจุดแรก"><i class="fas fa-backward-fast"></i></button>
                            <button type="button" class="tr-btn tr-btn-sm w-[38px] h-[38px]" @click="seek(index - 1)" title="ถอยหนึ่งจุด"><i class="fas fa-backward-step"></i></button>
                            <button type="button" class="tr-btn tr-btn-primary w-[54px]" @click="toggle()" :title="playing ? 'หยุด' : 'เล่น'"><i class="fas" :class="playing ? 'fa-pause' : 'fa-play'"></i></button>
                            <button type="button" class="tr-btn tr-btn-sm w-[38px] h-[38px]" @click="seek(index + 1)" title="เดินหน้าหนึ่งจุด"><i class="fas fa-forward-step"></i></button>
                            <button type="button" class="tr-btn tr-btn-sm w-[38px] h-[38px]" @click="seek(points.length - 1)" title="ไปจุดล่าสุด"><i class="fas fa-forward-fast"></i></button>
                            <select class="tr-select w-auto py-1.5 px-2.5 text-xs" @change="setSpeed($event.target.value)">
                                <option value="1">1x</option>
                                <option value="2">2x</option>
                                <option value="5">5x</option>
                                <option value="10">10x</option>
                            </select>
                        </div>
                        <div class="text-xs text-tr-muted flex flex-wrap gap-3">
                            <span><i class="fas fa-clock"></i> <b class="tr-num text-tr-ink" x-text="time(current() && current().t)"></b></span>
                            <span><i class="fas fa-route"></i> <b class="tr-num text-tr-ink" x-text="distanceUntil(index).toFixed(2)"></b> กม.</span>
                            <span><i class="fas fa-map-pin"></i> จุด <b class="tr-num text-tr-ink" x-text="(index + 1) + '/' + points.length"></b></span>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- ===== ตำแหน่งล่าสุด ===== --}}
        <div class="tr-card p-4">
            <div class="text-base font-semibold mb-3"><i class="fas fa-location-dot"></i> ตำแหน่งล่าสุด</div>
            @if ($lastLocation)
                <div class="gap-x-3 gap-y-1.5 grid grid-cols-[auto_1fr] text-sm">
                    <span class="text-tr-muted">พิกัด</span>
                    <span class="tr-num">{{ number_format($lastLocation['latitude'], 6) }}, {{ number_format($lastLocation['longitude'], 6) }}</span>
                    <span class="text-tr-muted">อัปเดต</span>
                    <span>{{ $lastLocation['updated_ago'] ?? '-' }}</span>
                    @if ($latestLocation)
                        <span class="text-tr-muted">ความเร็ว</span>
                        <span class="tr-num">{{ $latestLocation->speed !== null ? number_format((float) $latestLocation->speed, 1).' กม./ชม.' : '-' }}</span>
                        <span class="text-tr-muted">ความแม่นยำ</span>
                        <span class="tr-num">{{ $latestLocation->accuracy !== null ? '±'.number_format((float) $latestLocation->accuracy, 0).' ม.' : '-' }}</span>
                        <span class="text-tr-muted">แบตเตอรี่</span>
                        <span>
                            @if ($latestLocation->battery_level !== null)
                                <span class="inline-flex items-center gap-2 w-full">
                                    <span class="border border-tr-border bg-tr-sunken flex-1 h-2 rounded-lg overflow-hidden block">
                                        <span class="block h-full {{ (int) $latestLocation->battery_level <= 20 ? 'bg-tr-danger-fill' : 'bg-tr-success-fill' }}" style="width:{{ max(0, min(100, (int) $latestLocation->battery_level)) }}%"></span>
                                    </span>
                                    <b class="tr-num">{{ (int) $latestLocation->battery_level }}%</b>
                                </span>
                            @else
                                -
                            @endif
                        </span>
                        <span class="text-tr-muted">บันทึกเมื่อ</span>
                        <span>{{ $latestAt?->thaidate('j M Y H:i:s') ?? '-' }}</span>
                    @endif
                </div>
                <a href="https://www.openstreetmap.org/?mlat={{ $lastLocation['latitude'] }}&mlon={{ $lastLocation['longitude'] }}#map=17/{{ $lastLocation['latitude'] }}/{{ $lastLocation['longitude'] }}"
                   target="_blank" rel="noopener" class="tr-btn tr-btn-sm mt-3 w-full"><i class="fas fa-up-right-from-square"></i> เปิดใน OpenStreetMap</a>
            @else
                <p class="text-sm text-tr-muted m-0">ไรเดอร์ยังไม่เคยส่งตำแหน่ง GPS</p>
            @endif
            <template x-if="liveInfo">
                <div class="rounded-lg border border-tr-border bg-tr-sunken mt-3 py-2.5 px-3 text-xs">
                    <b>ตอนนี้:</b> <span class="tr-num" x-text="num(liveInfo.latitude, 5) + ', ' + num(liveInfo.longitude, 5)"></span>
                    <span x-show="liveInfo.battery !== null" x-text="' · แบต ' + liveInfo.battery + '%'"></span>
                    <span x-text="' · ' + dateTime(liveInfo.updated_at)"></span>
                </div>
            </template>
            <p class="text-tr-danger text-xs mt-2.5" x-show="liveError" x-cloak x-text="liveError"></p>
        </div>

        {{-- ===== สรุป 24 ชม. ===== --}}
        <div class="tr-card p-4">
            <div class="text-base font-semibold mb-3"><i class="fas fa-chart-line"></i> สรุป 24 ชั่วโมง</div>
            <div class="grid grid-cols-2 gap-2.5">
                <div class="rounded-lg border border-tr-border bg-tr-sunken p-3 text-center">
                    <div class="tr-num text-xl font-bold">{{ number_format(count($trackPoints)) }}</div>
                    <div class="text-xs text-tr-muted">จุด GPS</div>
                </div>
                <div class="rounded-lg border border-tr-border bg-tr-sunken p-3 text-center">
                    <div class="tr-num text-xl font-bold" x-text="distanceUntil(points.length - 1).toFixed(2)">0</div>
                    <div class="text-xs text-tr-muted">กม. โดยประมาณ</div>
                </div>
            </div>
            @if (count($trackPoints) === 0)
                <p class="text-xs text-tr-muted mt-3">ยังไม่มีเส้นทางใน 24 ชม. — ระบบบันทึกเส้นทางเฉพาะตอนที่ไรเดอร์มีงาน</p>
            @endif
        </div>
    </div>
</div>
@endsection
