{{--
 | เล่นย้อนหลังเส้นทาง GPS 24 ชม. (admin.riders.playback) — ธีม V4 + OpenStreetMap/Leaflet
 | ตัวแปรจาก Admin\RiderController@locationPlayback: $rider, $logs (RiderLocation เก่า → ใหม่), $pageTitle
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'เล่นย้อนหลัง GPS')

@section('content')
@include('admin.riders.partials.v4-kit')
@include('admin.riders.partials.leaflet')
@include('admin.riders.partials.track-js')
@php
    $trackPoints = $logs->map(fn ($log) => [
        'lat' => (float) $log->latitude,
        'lng' => (float) $log->longitude,
        't' => ($log->recorded_at ?? $log->created_at)?->toIso8601String(),
        'speed' => $log->speed !== null ? (float) $log->speed : null,
        'heading' => $log->heading !== null ? (float) $log->heading : null,
        'accuracy' => $log->accuracy !== null ? (float) $log->accuracy : null,
        'battery' => $log->battery_level !== null ? (int) $log->battery_level : null,
        'job_id' => $log->job_id !== null ? (int) $log->job_id : null,
    ])->values()->all();
@endphp
<x-royal.page-header :title="'เล่นย้อนหลัง: '.$rider->full_name" icon="fa-circle-play" :sub="number_format($logs->count()).' จุด · ข้อมูล 24 ชั่วโมงล่าสุด'" :back="route('admin.riders.locations', $rider)">
    <a href="{{ route('admin.riders.show', $rider) }}" class="tr-btn"><i class="fas fa-user" aria-hidden="true"></i> โปรไฟล์ไรเดอร์</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="w1Track(@js($trackPoints), {})" x-init="boot()">
    @if ($logs->isEmpty())
        <div class="tr-card tp-card py-10 px-5 text-center text-tr-muted">
            <i class="fas fa-map-location-dot text-3xl opacity-50 block mb-2.5"></i>
            ไม่มีข้อมูลตำแหน่งใน 24 ชั่วโมงล่าสุด — ระบบบันทึกเส้นทางเฉพาะตอนที่ไรเดอร์มีงาน
        </div>
    @else
        <div class="flex flex-wrap gap-4 items-start">
            <div class="tr-card tp-card !p-0 overflow-hidden min-w-0" style="flex:3 1 520px">
                <div class="h-[min(72vh,820px)] w-full min-h-[320px]" x-ref="map"></div>
                <div class="py-3.5 px-4 flex flex-col gap-2.5">
                    <input type="range" class="w-full accent-tr-gold" min="0" :max="points.length - 1" :value="index" @input="seek($event.target.value)">
                    <div class="flex flex-wrap items-center justify-between gap-2.5">
                        <div class="flex gap-1.5 items-center">
                            <button type="button" class="tr-btn tr-btn-primary w-[54px]" @click="toggle()" :title="playing ? 'หยุด' : 'เล่น'"><i class="fas" :class="playing ? 'fa-pause' : 'fa-play'"></i></button>
                            <button type="button" class="tr-btn tr-btn-sm w-[38px] h-[38px]" @click="seek(index - 1)" title="ถอยหนึ่งจุด"><i class="fas fa-backward-step"></i></button>
                            <button type="button" class="tr-btn tr-btn-sm w-[38px] h-[38px]" @click="seek(index + 1)" title="เดินหน้าหนึ่งจุด"><i class="fas fa-forward-step"></i></button>
                            <select class="tr-select w-auto py-1.5 px-2.5 text-xs" @change="setSpeed($event.target.value)">
                                <option value="0.5">0.5x</option>
                                <option value="1" selected>1x</option>
                                <option value="2">2x</option>
                                <option value="5">5x</option>
                                <option value="10">10x</option>
                            </select>
                        </div>
                        <div class="text-xs text-tr-muted flex flex-wrap gap-3">
                            <span><i class="fas fa-clock"></i> <b class="tr-num text-tr-ink" x-text="time(current() && current().t)"></b></span>
                            <span><i class="fas fa-gauge-high"></i> <b class="tr-num text-tr-ink" x-text="num(current() && current().speed, 1)"></b> กม./ชม.</span>
                            <span><i class="fas fa-route"></i> <b class="tr-num text-tr-ink" x-text="distanceUntil(index).toFixed(2)"></b> กม.</span>
                            <span><i class="fas fa-map-pin"></i> <b class="tr-num text-tr-ink" x-text="(index + 1) + '/' + points.length"></b></span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ===== ไทม์ไลน์ ===== --}}
            <div class="tr-card p-4 min-w-0" style="flex:1 1 280px">
                <div class="text-base font-semibold mb-2.5"><i class="fas fa-clock-rotate-left"></i> ไทม์ไลน์ตำแหน่ง</div>
                <div class="flex flex-col gap-1.5 max-h-[560px] overflow-y-auto p-0.5">
                    <template x-for="(p, i) in points" :key="i">
                        <button class="flex items-center gap-2.5 py-2 px-2.5 rounded-xl border border-tr-line bg-tr-surface cursor-pointer text-left text-tr-ink" type="button" @click="seek(i)"
                                :class="i === index ? '!border-tr-gold !bg-tr-sunken' : ''">
                            <span class="tr-num w-[30px] text-xs text-tr-muted" x-text="i + 1"></span>
                            <span class="flex-1 min-w-0">
                                <span class="tr-num block text-xs font-bold" x-text="time(p.t)"></span>
                                <span class="block text-xs text-tr-muted" x-text="p.speed ? num(p.speed, 1) + ' กม./ชม.' : 'หยุดนิ่ง/ไม่ทราบความเร็ว'"></span>
                            </span>
                            <span class="text-xs" x-show="p.battery !== null" :style="{ color: p.battery !== null && p.battery < 20 ? 'var(--tr-danger)' : 'var(--tr-muted)' }">
                                <i class="fas fa-battery-half"></i> <span x-text="p.battery + '%'"></span>
                            </span>
                        </button>
                    </template>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
