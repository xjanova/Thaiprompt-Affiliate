{{--
    Location History Viewer - ดูประวัติตำแหน่ง GPS
    แสดงแผนที่และเส้นทางการเดินทางของผู้ใช้และผู้ให้บริการ
--}}
@extends('layouts.admin-royal')

@section('title', 'ประวัติตำแหน่ง GPS')

@section('content')
<div class="" x-data="locationHistoryViewer()">
    <x-royal.page-header title="ประวัติตำแหน่ง GPS" icon="fa-map-location-dot" sub="ดูเส้นทางการเดินทางและตำแหน่งของผู้ใช้และผู้ให้บริการ" :back="route('admin.anti-abuse.dashboard')" />

    {{-- Search & Filters --}}
    <div class="tr-card tr-card-body mb-5">
        <form method="GET" action="{{ route('admin.anti-abuse.location-history') }}" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                {{-- Booking ID --}}
                <div>
                    <label class="tr-label">
                        รหัสการจอง
                    </label>
                    <input class="tr-input" type="number" name="booking_id" value="{{ request('booking_id') }}"
                          
                           placeholder="เช่น 12345">
                </div>

                {{-- User ID --}}
                <div>
                    <label class="tr-label">
                        User ID
                    </label>
                    <input class="tr-input" type="number" name="user_id" value="{{ request('user_id') }}"
                          
                           placeholder="เช่น 123">
                </div>

                {{-- Provider ID --}}
                <div>
                    <label class="tr-label">
                        Provider ID
                    </label>
                    <input class="tr-input" type="number" name="provider_id" value="{{ request('provider_id') }}"
                          
                           placeholder="เช่น 456">
                </div>

                {{-- Date Range --}}
                <div>
                    <label class="tr-label">
                        วันที่
                    </label>
                    <input class="tr-input" type="date" name="date" value="{{ request('date', now()->format('Y-m-d')) }}"
                          >
                </div>
            </div>

            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <label class="inline-flex items-center">
                        <input class="tr-check" type="checkbox" name="show_suspected" value="1" {{ request('show_suspected') ? 'checked' : '' }}
                              >
                        <span class="ml-2 text-sm text-tr-ink">แสดงเฉพาะที่สงสัย GPS Spoofing</span>
                    </label>
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit"
                            class="px-6 py-2 text-white rounded-lg hover:opacity-90 transition bg-tr-success-fill">
                        <i class="fas fa-search mr-2"></i>
                        ค้นหา
                    </button>
                    <a href="{{ route('admin.anti-abuse.location-history') }}"
                       class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                        <i class="fas fa-times"></i>
                    </a>
                </div>
            </div>
        </form>
    </div>

    @if($locationLogs->count() > 0)
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            {{-- Map View --}}
            <div class="lg:col-span-2">
                <div class="tr-card overflow-hidden">
                    <div class="p-4 border-b border-tr-border">
                        <h3 class="text-lg font-bold text-tr-ink">
                            <i class="fas fa-map text-tr-success mr-2"></i>
                            แผนที่เส้นทาง
                        </h3>
                    </div>
                    <div id="location-map" class="h-[500px] w-full"></div>
                </div>

                {{-- Map Legend --}}
                <div class="mt-4 tr-card p-4">
                    <h4 class="text-sm font-medium text-tr-ink mb-3">สัญลักษณ์</h4>
                    <div class="flex flex-wrap gap-4">
                        <div class="flex items-center">
                            <div class="w-4 h-4 rounded-full mr-2 bg-tr-info-fill"></div>
                            <span class="text-sm text-tr-muted">ผู้ใช้บริการ</span>
                        </div>
                        <div class="flex items-center">
                            <div class="w-4 h-4 rounded-full mr-2 bg-tr-success-fill"></div>
                            <span class="text-sm text-tr-muted">ผู้ให้บริการ</span>
                        </div>
                        <div class="flex items-center">
                            <div class="w-4 h-4 rounded-full mr-2 bg-tr-danger-fill"></div>
                            <span class="text-sm text-tr-muted">สงสัย GPS Spoofing</span>
                        </div>
                        <div class="flex items-center">
                            <div class="w-4 h-1 mr-2 bg-tr-info-fill"></div>
                            <span class="text-sm text-tr-muted">เส้นทางผู้ใช้</span>
                        </div>
                        <div class="flex items-center">
                            <div class="w-4 h-1 mr-2 bg-tr-success-fill"></div>
                            <span class="text-sm text-tr-muted">เส้นทางผู้ให้บริการ</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Location Log List --}}
            <div class="lg:col-span-1">
                <div class="tr-card overflow-hidden">
                    <div class="p-4 border-b border-tr-border">
                        <h3 class="text-lg font-bold text-tr-ink">
                            <i class="fas fa-history text-tr-info mr-2"></i>
                            ประวัติตำแหน่ง ({{ $locationLogs->count() }} รายการ)
                        </h3>
                    </div>
                    <div class="max-h-[600px] overflow-y-auto">
                        @foreach($locationLogs as $index => $log)
                            <div class="p-4 border-b border-tr-border hover:bg-tr-sunken transition cursor-pointer"
                                 @click="focusLocation({{ $log->latitude }}, {{ $log->longitude }}, {{ $index }})">
                                <div class="flex items-start justify-between">
                                    <div class="flex items-start space-x-3">
                                        {{-- Entity Icon --}}
                                        <div class="flex-shrink-0">
                                            @if($log->actor_type === 'user')
                                                <div class="h-8 w-8 rounded-full flex items-center justify-center bg-tr-info-soft">
                                                    <i class="fas fa-user text-tr-info text-sm"></i>
                                                </div>
                                            @else
                                                <div class="h-8 w-8 rounded-full flex items-center justify-center bg-tr-success-soft">
                                                    <i class="fas fa-store text-tr-success text-sm"></i>
                                                </div>
                                            @endif
                                        </div>

                                        {{-- Info --}}
                                        <div>
                                            <div class="text-sm font-medium text-tr-ink">
                                                {{ $log->actor_type === 'user' ? 'ผู้ใช้' : 'ผู้ให้บริการ' }}
                                                #{{ $log->actor_type === 'user' ? $log->user_id : $log->provider_id }}
                                            </div>
                                            <div class="text-xs text-tr-muted mt-1">
                                                <i class="fas fa-map-marker-alt mr-1"></i>
                                                {{ number_format($log->latitude, 6) }}, {{ number_format($log->longitude, 6) }}
                                            </div>
                                            @if($log->accuracy)
                                                <div class="text-xs text-tr-muted">
                                                    ความแม่นยำ: ±{{ number_format($log->accuracy, 0) }}m
                                                </div>
                                            @endif
                                            @if($log->speed)
                                                <div class="text-xs text-tr-muted">
                                                    ความเร็ว: {{ number_format($log->speed, 1) }} km/h
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Time & Flags --}}
                                    <div class="text-right">
                                        <div class="text-xs text-tr-muted">
                                            {{ $log->recorded_at?->format('H:i:s') }}
                                        </div>
                                        @if($log->suspected_spoofing)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium text-tr-warning mt-1 bg-tr-warning-soft">
                                                <i class="fas fa-question-circle mr-1"></i>
                                                Spoofing?
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Stats Summary --}}
                @if($locationLogs->count() > 0)
                    <div class="mt-4 tr-card p-4">
                        <h4 class="text-sm font-medium text-tr-ink mb-3">สรุป</h4>
                        <div class="grid grid-cols-3 gap-4 text-center">
                            <div>
                                <p class="text-2xl font-bold text-tr-info">
                                    {{ $locationLogs->where('actor_type', 'user')->count() }}
                                </p>
                                <p class="text-xs text-tr-muted">จุดตำแหน่งผู้ใช้</p>
                            </div>
                            <div>
                                <p class="text-2xl font-bold text-tr-success">
                                    {{ $locationLogs->where('actor_type', 'provider')->count() }}
                                </p>
                                <p class="text-xs text-tr-muted">จุดตำแหน่งผู้ให้บริการ</p>
                            </div>
                            <div>
                                <p class="text-2xl font-bold text-tr-danger">
                                    {{ $locationLogs->where('suspected_spoofing', true)->count() }}
                                </p>
                                <p class="text-xs text-tr-muted">สงสัย Spoofing</p>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @else
        {{-- Empty State --}}
        <div class="rounded-xl p-12 text-center bg-tr-surface">
            <i class="fas fa-map-marked-alt text-6xl text-tr-muted mb-4"></i>
            <h3 class="text-xl font-medium text-tr-ink mb-2">ไม่พบข้อมูลตำแหน่ง</h3>
            <p class="text-tr-muted">กรุณาระบุรหัสการจอง, User ID หรือ Provider ID เพื่อค้นหา</p>
        </div>
    @endif
</div>

@push('scripts')
{{-- เตรียมข้อมูลสำหรับ Map --}}
@php
$mapLocations = $locationLogs->map(function($log) {
    return [
        'lat' => $log->latitude,
        'lng' => $log->longitude,
        'type' => $log->actor_type,
        'time' => $log->recorded_at?->format('H:i:s'),
        'suspected' => $log->suspected_spoofing,
        'accuracy' => $log->accuracy,
        'speed' => $log->speed,
    ];
})->values();
@endphp

{{-- Google Maps API --}}
<script>
let map;
let markers = [];
let userPath = [];
let providerPath = [];

function initMap() {
    // ตำแหน่งเริ่มต้น (กรุงเทพฯ)
    const defaultCenter = { lat: 13.7563, lng: 100.5018 };

    map = new google.maps.Map(document.getElementById('location-map'), {
        zoom: 14,
        center: defaultCenter,
        styles: [
            { featureType: 'poi', stylers: [{ visibility: 'simplified' }] }
        ]
    });

    // โหลดข้อมูลตำแหน่ง
    const locations = @json($mapLocations);

    if (locations.length === 0) return;

    // แยกตำแหน่ง User และ Provider
    const userLocations = locations.filter(l => l.type === 'user');
    const providerLocations = locations.filter(l => l.type === 'provider');

    // สร้าง markers และ paths
    const bounds = new google.maps.LatLngBounds();

    // User markers และ path
    userLocations.forEach((loc, index) => {
        const position = { lat: loc.lat, lng: loc.lng };
        bounds.extend(position);

        let iconColor = '#3B82F6'; // blue
        if (loc.suspected) {
            iconColor = '#EF4444'; // red
        }

        const marker = new google.maps.Marker({
            position: position,
            map: map,
            icon: {
                path: google.maps.SymbolPath.CIRCLE,
                scale: 8,
                fillColor: iconColor,
                fillOpacity: 0.8,
                strokeColor: '#ffffff',
                strokeWeight: 2
            },
            title: `ผู้ใช้ - ${loc.time}`
        });

        // Info window
        const infoWindow = new google.maps.InfoWindow({
            content: `
                <div class="p-2">
                    <strong>ผู้ใช้บริการ</strong><br>
                    <small>เวลา: ${loc.time}</small><br>
                    <small>ความแม่นยำ: ±${loc.accuracy || 'N/A'}m</small><br>
                    ${loc.speed ? `<small>ความเร็ว: ${Number(loc.speed).toFixed(1)} km/h</small><br>` : ''}
                    ${loc.suspected ? '<span style="color:red">สงสัย Spoofing</span><br>' : ''}
                </div>
            `
        });

        marker.addListener('click', () => {
            infoWindow.open(map, marker);
        });

        markers.push(marker);
        userPath.push(position);
    });

    // Provider markers และ path
    providerLocations.forEach((loc, index) => {
        const position = { lat: loc.lat, lng: loc.lng };
        bounds.extend(position);

        let iconColor = '#10B981'; // green
        if (loc.suspected) {
            iconColor = '#EF4444'; // red
        }

        const marker = new google.maps.Marker({
            position: position,
            map: map,
            icon: {
                path: google.maps.SymbolPath.CIRCLE,
                scale: 8,
                fillColor: iconColor,
                fillOpacity: 0.8,
                strokeColor: '#ffffff',
                strokeWeight: 2
            },
            title: `ผู้ให้บริการ - ${loc.time}`
        });

        // Info window
        const infoWindow = new google.maps.InfoWindow({
            content: `
                <div class="p-2">
                    <strong>ผู้ให้บริการ</strong><br>
                    <small>เวลา: ${loc.time}</small><br>
                    <small>ความแม่นยำ: ±${loc.accuracy || 'N/A'}m</small><br>
                    ${loc.speed ? `<small>ความเร็ว: ${Number(loc.speed).toFixed(1)} km/h</small><br>` : ''}
                    ${loc.suspected ? '<span style="color:red">สงสัย Spoofing</span><br>' : ''}
                </div>
            `
        });

        marker.addListener('click', () => {
            infoWindow.open(map, marker);
        });

        markers.push(marker);
        providerPath.push(position);
    });

    // วาดเส้นทาง User
    if (userPath.length > 1) {
        new google.maps.Polyline({
            path: userPath,
            geodesic: true,
            strokeColor: '#3B82F6',
            strokeOpacity: 0.8,
            strokeWeight: 3,
            map: map
        });
    }

    // วาดเส้นทาง Provider
    if (providerPath.length > 1) {
        new google.maps.Polyline({
            path: providerPath,
            geodesic: true,
            strokeColor: '#10B981',
            strokeOpacity: 0.8,
            strokeWeight: 3,
            map: map
        });
    }

    // Fit bounds
    if (locations.length > 0) {
        map.fitBounds(bounds);
    }
}

function locationHistoryViewer() {
    return {
        focusLocation(lat, lng, index) {
            if (map && markers[index]) {
                map.setCenter({ lat: lat, lng: lng });
                map.setZoom(16);
                google.maps.event.trigger(markers[index], 'click');
            }
        }
    }
}

// โหลด Google Maps
document.addEventListener('DOMContentLoaded', function() {
    if (!document.getElementById('location-map')) return;
    const script = document.createElement('script');
    script.src = `https://maps.googleapis.com/maps/api/js?key={{ config('services.google.maps_api_key', '') }}&callback=initMap`;
    script.async = true;
    script.defer = true;
    document.head.appendChild(script);
});
</script>
@endpush
@endsection
