{{--
    GPS Playback View
    แสดงการเล่นย้อนหลังประวัติ GPS ของ booking
--}}
@extends('layouts.admin-royal')

@section('title', 'เล่นย้อนเส้นทาง #'.$booking->booking_number)

@push('styles')
<style>
    #playback-map { height: calc(100vh - 360px); min-height: 420px; }
</style>
@endpush

@section('content')
<div x-data="gpsPlayback()">
    <x-royal.page-header :title="'เล่นย้อนเส้นทาง #'.$booking->booking_number" icon="fa-clock-rotate-left" :sub="$booking->service->name ?? 'ไม่ระบุบริการ'" :back="route('admin.gps-monitoring.index')">
        <span class="tr-pill"><i class="fas fa-location-dot" aria-hidden="true"></i>{{ number_format($logs->count()) }} จุด</span>
        <span class="tr-pill"><i class="fas fa-clock" aria-hidden="true"></i><span x-text="formatDuration(totalDuration)">-</span></span>
    </x-royal.page-header>

    <div class="tr-card tr-stats mb-4 md:mb-5">
            <div class="tr-stat">
                <i class="fas fa-user" aria-hidden="true"></i>
                <span class="tr-stat-t"><span class="tr-stat-l">ผู้ใช้บริการ</span><span class="tr-stat-v"><b>{{ $booking->user->name ?? 'ไม่ระบุ' }}</b></span></span>
            </div>
            <div class="tr-stat">
                <i class="fas fa-motorcycle" aria-hidden="true"></i>
                <span class="tr-stat-t"><span class="tr-stat-l">ผู้ให้บริการ</span><span class="tr-stat-v"><b>{{ $booking->provider->display_name ?? 'ไม่ระบุ' }}</b></span></span>
            </div>
            <div class="tr-stat">
                <i class="fas fa-circle-info" aria-hidden="true"></i>
                <span class="tr-stat-t"><span class="tr-stat-l">สถานะ</span><span class="tr-stat-v"><b>{{ $booking->status_text ?? $booking->status }}</b></span></span>
            </div>
            <div class="tr-stat">
                <i class="fas fa-route" aria-hidden="true"></i>
                <span class="tr-stat-t"><span class="tr-stat-l">ระยะทางรวม</span><span class="tr-stat-v"><b x-text="formatDistance(totalDistance)">-</b></span></span>
            </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_320px] gap-4 md:gap-5 items-start">
        <section class="tr-card overflow-hidden min-w-0">
            <div id="playback-map" class="w-full"></div>

            <div class="p-4 border-t border-tr-border">
                @if($logs->isEmpty())
                    <x-royal.empty icon="fa-location-dot" title="ยังไม่มีประวัติตำแหน่งของการจองนี้" />
                @else
                    <div class="flex items-center justify-between tr-hint mb-1">
                        <span x-text="formatTime(startTime)">-</span>
                        <b x-text="formatTime(currentTime)">-</b>
                        <span x-text="formatTime(endTime)">-</span>
                    </div>
                    <input type="range" x-model="currentIndex" min="0" :max="points.length - 1" @input="seekTo($event.target.value)" class="w-full" aria-label="เลื่อนตำแหน่งเวลา">

                    <div class="flex flex-wrap items-center justify-center gap-2 mt-3">
                        <button type="button" @click="seekTo(0)" class="tr-btn" aria-label="ไปจุดแรก" title="ไปจุดแรก"><i class="fas fa-backward-fast" aria-hidden="true"></i></button>
                        <button type="button" @click="stepBackward()" class="tr-btn" aria-label="ถอยหนึ่งจุด" title="ถอยหนึ่งจุด"><i class="fas fa-backward-step" aria-hidden="true"></i></button>
                        <button type="button" @click="togglePlay()" class="tr-btn tr-btn-primary">
                            <i class="fas" :class="isPlaying ? 'fa-pause' : 'fa-play'" aria-hidden="true"></i>
                            <span x-text="isPlaying ? 'หยุด' : 'เล่น'">เล่น</span>
                        </button>
                        <button type="button" @click="stepForward()" class="tr-btn" aria-label="เดินหน้าหนึ่งจุด" title="เดินหน้าหนึ่งจุด"><i class="fas fa-forward-step" aria-hidden="true"></i></button>
                        <button type="button" @click="seekTo(points.length - 1)" class="tr-btn" aria-label="ไปจุดสุดท้าย" title="ไปจุดสุดท้าย"><i class="fas fa-forward-fast" aria-hidden="true"></i></button>
                        <label class="flex items-center gap-2 tr-hint"><i class="fas fa-gauge" aria-hidden="true"></i> ความเร็ว
                            <select x-model="playbackSpeed" @change="restartIfPlaying()" class="tr-select w-24">
                                <option value="0.5">0.5x</option>
                                <option value="1">1x</option>
                                <option value="2">2x</option>
                                <option value="5">5x</option>
                                <option value="10">10x</option>
                            </select>
                        </label>
                    </div>
                @endif
            </div>
        </section>

        <x-royal.card title="รายละเอียดจุด" icon="fa-circle-info">
            <template x-if="currentPoint">
                <dl class="tr-dl">
                    <div><dt>ประเภท</dt><dd x-text="currentPoint.actor_type === 'user' ? 'ผู้ใช้' : 'ผู้ให้บริการ'"></dd></div>
                    <div><dt>แหล่งที่มา</dt><dd x-text="currentPoint.source || '-'"></dd></div>
                    <div><dt>พิกัด</dt><dd class="tr-num" x-text="currentPoint.latitude.toFixed(6) + ', ' + currentPoint.longitude.toFixed(6)"></dd></div>
                    {{-- คอลัมน์ decimal ถูกส่งมาเป็นข้อความ ต้องแปลงเป็นตัวเลขก่อน toFixed --}}
                    <div><dt>ความแม่นยำ</dt><dd x-text="currentPoint.accuracy ? Number(currentPoint.accuracy).toFixed(0) + ' ม.' : '-'"></dd></div>
                    <div><dt>ความเร็ว</dt><dd x-text="currentPoint.speed ? Number(currentPoint.speed).toFixed(1) + ' กม./ชม.' : '-'"></dd></div>
                    <div><dt>เวลา</dt><dd x-text="formatDateTime(currentPoint.recorded_at)"></dd></div>
                    <div x-show="currentPoint.battery_level !== null"><dt>แบตเตอรี่</dt><dd><span x-text="(currentPoint.battery_level || 0) + '%'"></span> <i x-show="currentPoint.is_charging" class="fas fa-bolt text-tr-gold-ink" title="กำลังชาร์จ"></i></dd></div>
                </dl>
            </template>
            <template x-if="!currentPoint">
                <p class="tr-hint text-center py-6">ไม่มีจุดให้แสดง</p>
            </template>

            <div class="mt-4 pt-3 border-t border-tr-border space-y-2 text-sm">
                <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-tr-success"></span>ผู้ให้บริการ</div>
                <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-tr-info"></span>ผู้ใช้บริการ</div>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
{{-- เตรียมข้อมูลในบล็อก PHP ก่อน: ส่งนิพจน์หลายบรรทัดที่มี comma เข้า json directive จะคอมไพล์ผิด (หน้านี้เคย 500) --}}
@php
    $points = $logs->map(fn ($log) => [
        'id' => $log->id,
        'latitude' => (float) $log->latitude,
        'longitude' => (float) $log->longitude,
        'accuracy' => $log->accuracy,
        'speed' => $log->speed,
        'heading' => $log->heading,
        'altitude' => $log->altitude,
        'source' => $log->source,
        'battery_level' => $log->battery_level,
        'is_charging' => $log->is_charging,
        'actor_type' => $log->actor_type,
        'recorded_at' => $log->recorded_at?->toISOString(),
    ])->values();
@endphp
<script>
function gpsPlayback() {
    return {
        // Data
        points: @json($points),

        // Map
        map: null,
        currentMarker: null,
        pathPolyline: null,
        userPath: [],
        providerPath: [],

        // Playback state
        isPlaying: false,
        currentIndex: 0,
        playbackSpeed: 1,
        playIntervalId: null,

        // Computed
        get currentPoint() {
            return this.points[this.currentIndex] || null;
        },

        get totalPoints() {
            return this.points.length;
        },

        get startTime() {
            return this.points[0]?.recorded_at || null;
        },

        get endTime() {
            return this.points[this.points.length - 1]?.recorded_at || null;
        },

        get currentTime() {
            return this.currentPoint?.recorded_at || null;
        },

        get totalDuration() {
            if (!this.startTime || !this.endTime) return 0;
            return new Date(this.endTime) - new Date(this.startTime);
        },

        get totalDistance() {
            let distance = 0;
            for (let i = 1; i < this.points.length; i++) {
                distance += this.calculateDistance(
                    this.points[i-1].latitude, this.points[i-1].longitude,
                    this.points[i].latitude, this.points[i].longitude
                );
            }
            return distance;
        },

        init() {
            this.loadGoogleMaps();
        },

        loadGoogleMaps() {
            if (typeof google !== 'undefined') {
                this.initMap();
            } else {
                const script = document.createElement('script');
                script.src = `https://maps.googleapis.com/maps/api/js?key={{ config('services.google.maps_api_key') }}&callback=initPlaybackMap`;
                script.async = true;
                script.defer = true;
                document.head.appendChild(script);
                window.initPlaybackMap = () => this.initMap();
            }
        },

        initMap() {
            // Calculate center
            let centerLat = 13.7563, centerLng = 100.5018;
            if (this.points.length > 0) {
                centerLat = this.points[0].latitude;
                centerLng = this.points[0].longitude;
            }

            this.map = new google.maps.Map(document.getElementById('playback-map'), {
                center: { lat: centerLat, lng: centerLng },
                zoom: 15,
                disableDefaultUI: true,
                zoomControl: true,
            });

            // Draw paths
            this.drawPaths();

            // Set initial marker
            if (this.points.length > 0) {
                this.updateCurrentPosition();
            }
        },

        drawPaths() {
            // Separate paths by actor type
            const userPoints = this.points.filter(p => p.actor_type === 'user');
            const providerPoints = this.points.filter(p => p.actor_type === 'provider');

            // Draw user path
            if (userPoints.length > 1) {
                new google.maps.Polyline({
                    path: userPoints.map(p => ({ lat: p.latitude, lng: p.longitude })),
                    geodesic: true,
                    strokeColor: '#3B82F6',
                    strokeOpacity: 0.8,
                    strokeWeight: 4,
                    map: this.map,
                });
            }

            // Draw provider path
            if (providerPoints.length > 1) {
                new google.maps.Polyline({
                    path: providerPoints.map(p => ({ lat: p.latitude, lng: p.longitude })),
                    geodesic: true,
                    strokeColor: '#10B981',
                    strokeOpacity: 0.8,
                    strokeWeight: 4,
                    map: this.map,
                });
            }

            // Draw markers at start/end
            if (this.points.length > 0) {
                // Start marker
                new google.maps.Marker({
                    position: { lat: this.points[0].latitude, lng: this.points[0].longitude },
                    map: this.map,
                    icon: {
                        path: google.maps.SymbolPath.CIRCLE,
                        scale: 8,
                        fillColor: '#22C55E',
                        fillOpacity: 1,
                        strokeColor: '#fff',
                        strokeWeight: 2,
                    },
                    title: 'จุดเริ่มต้น',
                });

                // End marker
                const lastPoint = this.points[this.points.length - 1];
                new google.maps.Marker({
                    position: { lat: lastPoint.latitude, lng: lastPoint.longitude },
                    map: this.map,
                    icon: {
                        path: google.maps.SymbolPath.CIRCLE,
                        scale: 8,
                        fillColor: '#EF4444',
                        fillOpacity: 1,
                        strokeColor: '#fff',
                        strokeWeight: 2,
                    },
                    title: 'จุดสิ้นสุด',
                });
            }
        },

        updateCurrentPosition() {
            const point = this.currentPoint;
            if (!point || !this.map) return;

            const position = { lat: point.latitude, lng: point.longitude };
            const color = point.actor_type === 'user' ? '#3B82F6' : '#10B981';

            if (this.currentMarker) {
                this.currentMarker.setPosition(position);
                this.currentMarker.setIcon({
                    path: google.maps.SymbolPath.FORWARD_CLOSED_ARROW,
                    scale: 6,
                    fillColor: color,
                    fillOpacity: 1,
                    strokeColor: '#fff',
                    strokeWeight: 2,
                    rotation: point.heading || 0,
                });
            } else {
                this.currentMarker = new google.maps.Marker({
                    position: position,
                    map: this.map,
                    icon: {
                        path: google.maps.SymbolPath.FORWARD_CLOSED_ARROW,
                        scale: 6,
                        fillColor: color,
                        fillOpacity: 1,
                        strokeColor: '#fff',
                        strokeWeight: 2,
                        rotation: point.heading || 0,
                    },
                });
            }

            // Pan to current position
            this.map.panTo(position);
        },

        togglePlay() {
            this.isPlaying = !this.isPlaying;

            if (this.isPlaying) {
                this.play();
            } else {
                this.pause();
            }
        },

        play() {
            const interval = 1000 / this.playbackSpeed;

            this.playIntervalId = setInterval(() => {
                if (this.currentIndex < this.points.length - 1) {
                    this.currentIndex++;
                    this.updateCurrentPosition();
                } else {
                    this.pause();
                }
            }, interval);
        },

        pause() {
            this.isPlaying = false;
            if (this.playIntervalId) {
                clearInterval(this.playIntervalId);
                this.playIntervalId = null;
            }
        },

        restartIfPlaying() {
            if (!this.isPlaying) return;
            clearInterval(this.playIntervalId);
            this.play();
        },

        seekTo(index) {
            this.currentIndex = parseInt(index);
            this.updateCurrentPosition();
        },

        stepForward() {
            if (this.currentIndex < this.points.length - 1) {
                this.currentIndex++;
                this.updateCurrentPosition();
            }
        },

        stepBackward() {
            if (this.currentIndex > 0) {
                this.currentIndex--;
                this.updateCurrentPosition();
            }
        },

        // Helpers
        formatTime(isoString) {
            if (!isoString) return '-';
            return new Date(isoString).toLocaleTimeString('th-TH');
        },

        formatDateTime(isoString) {
            if (!isoString) return '-';
            return new Date(isoString).toLocaleString('th-TH');
        },

        formatDuration(ms) {
            if (!ms) return '-';
            const seconds = Math.floor(ms / 1000);
            const minutes = Math.floor(seconds / 60);
            const hours = Math.floor(minutes / 60);

            if (hours > 0) {
                return `${hours}ชม. ${minutes % 60}น.`;
            }
            return `${minutes}น. ${seconds % 60}วิ.`;
        },

        formatDistance(km) {
            if (km < 1) {
                return (km * 1000).toFixed(0) + ' m';
            }
            return km.toFixed(2) + ' km';
        },

        calculateDistance(lat1, lon1, lat2, lon2) {
            const R = 6371; // km
            const dLat = this.deg2rad(lat2 - lat1);
            const dLon = this.deg2rad(lon2 - lon1);
            const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
                      Math.cos(this.deg2rad(lat1)) * Math.cos(this.deg2rad(lat2)) *
                      Math.sin(dLon/2) * Math.sin(dLon/2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
            return R * c;
        },

        deg2rad(deg) {
            return deg * (Math.PI/180);
        },

        destroy() {
            this.pause();
        },
    }
}
</script>
@endpush
