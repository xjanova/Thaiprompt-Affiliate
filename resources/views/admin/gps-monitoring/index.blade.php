{{--
    Admin GPS Monitoring Dashboard
    แสดงตำแหน่ง GPS ทั้งหมดบนแผนที่แบบ Real-time รองรับการกรองตามเงื่อนไขต่างๆ
--}}
@extends('layouts.admin-royal')

@section('title', 'ศูนย์ติดตาม GPS')

@push('styles')
<style>
    #gps-monitor-map { height: calc(100vh - 340px); min-height: 480px; }
    /* โหมดเต็มจอ: ใช้ได้ทั้ง Fullscreen API และ fallback แบบ CSS */
    .gps-fullscreen-mode { position: fixed; inset: 0; z-index: 9999; background: var(--tr-page); overflow: auto; padding: 12px; }
    .gps-fullscreen-mode .gps-header-section { display: none; }
    .gps-fullscreen-mode #gps-monitor-map { height: calc(100vh - 24px); min-height: 0; }
    .gps-fullscreen-mode .sidebar-hidden { display: none; }
</style>
@endpush

@section('content')
<div x-data="gpsMonitoringCenter()" :class="{ 'gps-fullscreen-mode': isFullscreen }">
    <div class="gps-header-section">
        <x-royal.page-header title="ศูนย์ติดตาม GPS" icon="fa-location-dot" sub="ตำแหน่งผู้ให้บริการและผู้ใช้ระหว่างงาน อัปเดตแบบเรียลไทม์">
            <span class="tr-hint">อัปเดตล่าสุด <span x-text="lastRefresh">-</span></span>
            <button type="button" class="tr-btn" @click="refreshData()" :disabled="loading"><i class="fas fa-rotate" :class="loading && 'fa-spin'" aria-hidden="true"></i> รีเฟรช</button>
        </x-royal.page-header>

        <div class="tr-card tr-stats mb-4 md:mb-5">
            <div class="tr-stat">
                <i class="fas fa-motorcycle" aria-hidden="true"></i>
                <span class="tr-stat-t"><span class="tr-stat-l">ผู้ให้บริการออนไลน์</span><span class="tr-stat-v"><b x-text="stats.activeProviders">0</b></span></span>
            </div>
            <div class="tr-stat">
                <i class="fas fa-users" aria-hidden="true"></i>
                <span class="tr-stat-t"><span class="tr-stat-l">ผู้ใช้ที่แชร์ตำแหน่ง</span><span class="tr-stat-v"><b x-text="stats.activeUsers">0</b></span></span>
            </div>
            <div class="tr-stat">
                <i class="fas fa-calendar-check" aria-hidden="true"></i>
                <span class="tr-stat-t"><span class="tr-stat-l">งานที่กำลังดำเนินการ</span><span class="tr-stat-v"><b x-text="stats.activeBookings">0</b></span></span>
            </div>
            <div class="tr-stat">
                <i class="fas fa-satellite-dish" aria-hidden="true"></i>
                <span class="tr-stat-t"><span class="tr-stat-l">อัปเดตตำแหน่ง/นาที</span><span class="tr-stat-v"><b x-text="stats.totalUpdates">0</b></span></span>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-[300px_minmax(0,1fr)] gap-4 md:gap-5 items-start">
        {{-- ตัวกรอง + รายการจอง --}}
        <div class="space-y-4 order-2 lg:order-1 min-w-0" :class="{ 'sidebar-hidden': isFullscreen && sidebarHidden }">
            <x-royal.card title="ประเภทที่แสดง" icon="fa-filter">
                <div class="space-y-2">
                    <label class="tr-option"><input type="checkbox" class="tr-check" x-model="filters.showProviders"><span class="w-3 h-3 rounded-full bg-tr-success"></span><span class="flex-1">ผู้ให้บริการ</span><span class="tr-hint" x-text="'(' + providerMarkers.length + ')'"></span></label>
                    <label class="tr-option"><input type="checkbox" class="tr-check" x-model="filters.showUsers"><span class="w-3 h-3 rounded-full bg-tr-info"></span><span class="flex-1">ผู้ใช้บริการ</span><span class="tr-hint" x-text="'(' + userMarkers.length + ')'"></span></label>
                    <label class="tr-option"><input type="checkbox" class="tr-check" x-model="filters.showServiceLocations"><span class="w-3 h-3 rounded-full bg-tr-danger"></span><span class="flex-1">สถานที่ให้บริการ</span></label>
                    <label class="tr-option"><input type="checkbox" class="tr-check" x-model="filters.showRoutes"><span class="w-3 h-1 rounded-full bg-tr-navy"></span><span class="flex-1">เส้นทางเดินทาง</span></label>
                </div>
            </x-royal.card>

            <x-royal.card title="สถานะการจอง" icon="fa-list-check">
                <div class="space-y-2">
                    <template x-for="status in bookingStatuses" :key="status.value">
                        <label class="tr-option">
                            <input type="checkbox" class="tr-check" :value="status.value" x-model="filters.statuses">
                            <span class="w-3 h-3 rounded-full" :class="status.dot"></span>
                            <span x-text="status.label"></span>
                        </label>
                    </template>
                </div>
            </x-royal.card>

            <x-royal.card title="ตัวกรองเพิ่มเติม" icon="fa-sliders">
                <div class="space-y-3">
                    <div>
                        <label class="tr-label" for="gps-limit">จำนวนที่แสดง</label>
                        <select id="gps-limit" x-model="filters.limit" class="tr-select">
                            <option value="10">10 รายการ</option>
                            <option value="25">25 รายการ</option>
                            <option value="50">50 รายการ</option>
                            <option value="100">100 รายการ</option>
                            <option value="all">ทั้งหมด</option>
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="gps-range">ช่วงเวลา</label>
                        <select id="gps-range" x-model="filters.timeRange" class="tr-select">
                            <option value="live">สด (2 ชั่วโมงล่าสุด)</option>
                            <option value="1h">1 ชั่วโมงที่ผ่านมา</option>
                            <option value="3h">3 ชั่วโมงที่ผ่านมา</option>
                            <option value="today">วันนี้</option>
                            <option value="yesterday">ตั้งแต่เมื่อวาน</option>
                            <option value="week">7 วันที่ผ่านมา</option>
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="gps-refresh">รีเฟรชอัตโนมัติ</label>
                        <select id="gps-refresh" x-model="filters.refreshInterval" @change="setupAutoRefresh()" class="tr-select">
                            <option value="0">ปิด</option>
                            <option value="5">ทุก 5 วินาที</option>
                            <option value="10">ทุก 10 วินาที</option>
                            <option value="30">ทุก 30 วินาที</option>
                            <option value="60">ทุก 1 นาที</option>
                        </select>
                    </div>
                    <button type="button" @click="applyFilters()" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-check" aria-hidden="true"></i> ใช้ตัวกรอง</button>
                </div>
            </x-royal.card>

            <x-royal.card title="การจองที่กำลังดำเนินการ" icon="fa-list">
                <div class="space-y-2 max-h-72 overflow-y-auto">
                    <template x-for="booking in activeBookings" :key="booking.id">
                        <button type="button" @click="focusOnBooking(booking)" class="block w-full text-left p-3 rounded-xl bg-tr-sunken border border-transparent hover:border-tr-gold-line">
                            <span class="flex items-center justify-between gap-2">
                                <b class="text-sm" x-text="'#' + booking.booking_number"></b>
                                <span class="tr-pill" :class="getStatusBadgeClass(booking.status)" x-text="booking.status_label"></span>
                            </span>
                            <span class="block tr-hint" x-text="booking.service_name"></span>
                            <span class="block tr-hint"><i class="fas fa-user" aria-hidden="true"></i> <span x-text="booking.user_name"></span></span>
                            <span class="block tr-hint"><i class="fas fa-motorcycle" aria-hidden="true"></i> <span x-text="booking.provider_name || 'รอผู้ให้บริการ'"></span></span>
                        </button>
                    </template>
                    <div x-show="activeBookings.length === 0">
                        <x-royal.empty icon="fa-inbox" title="ไม่มีการจองที่กำลังดำเนินการ" />
                    </div>
                </div>
            </x-royal.card>
        </div>

        {{-- แผนที่ --}}
        <div class="relative order-1 lg:order-2 min-w-0">
            <div id="gps-monitor-map" class="tr-card w-full overflow-hidden"></div>

            <div class="absolute top-3 right-3 flex flex-wrap justify-end gap-2">
                <button type="button" class="tr-btn tr-btn-sm" @click="toggleFullscreen()" :aria-pressed="isFullscreen.toString()">
                    <i class="fas" :class="isFullscreen ? 'fa-compress' : 'fa-expand'" aria-hidden="true"></i>
                    <span x-text="isFullscreen ? 'ออกจากเต็มจอ (ESC)' : 'เต็มจอ'">เต็มจอ</span>
                </button>
                <button type="button" x-show="isFullscreen" x-cloak class="tr-btn tr-btn-sm" @click="sidebarHidden = !sidebarHidden; resizeMapAfterFullscreen()"><i class="fas fa-filter" aria-hidden="true"></i> ตัวกรอง</button>
                <button type="button" class="tr-btn tr-btn-sm" @click="fitAllMarkers()"><i class="fas fa-up-down-left-right" aria-hidden="true"></i> ทั้งหมด</button>
                <button type="button" class="tr-btn tr-btn-sm" @click="centerOnBangkok()"><i class="fas fa-crosshairs" aria-hidden="true"></i> กรุงเทพฯ</button>
                <button type="button" class="tr-btn tr-btn-sm" :class="showHeatmap && 'tr-btn-primary'" @click="toggleHeatmap()" :aria-pressed="showHeatmap.toString()"><i class="fas fa-fire" aria-hidden="true"></i> ความหนาแน่น</button>
            </div>

            {{-- รายละเอียดการจองที่เลือก --}}
            <div x-show="selectedBooking" x-cloak class="absolute bottom-3 left-3 w-80 max-w-[calc(100%-24px)] p-4 tr-card">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="font-bold">รายละเอียดการจอง</h2>
                    <button type="button" @click="selectedBooking = null" class="tr-btn tr-btn-sm" aria-label="ปิดรายละเอียด" title="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                </div>
                <template x-if="selectedBooking">
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between gap-2"><span class="text-tr-muted">หมายเลข</span><b x-text="'#' + selectedBooking.booking_number"></b></div>
                        <div class="flex justify-between gap-2"><span class="text-tr-muted">สถานะ</span><span class="tr-pill" :class="getStatusBadgeClass(selectedBooking.status)" x-text="selectedBooking.status_label"></span></div>
                        <div class="flex justify-between gap-2"><span class="text-tr-muted">บริการ</span><span x-text="selectedBooking.service_name"></span></div>
                        <div class="flex justify-between gap-2"><span class="text-tr-muted"><i class="fas fa-user" aria-hidden="true"></i> ผู้ใช้บริการ</span><span x-text="selectedBooking.user_name"></span></div>
                        <div class="flex justify-between gap-2"><span class="text-tr-muted"><i class="fas fa-motorcycle" aria-hidden="true"></i> ผู้ให้บริการ</span><span x-text="selectedBooking.provider_name || 'รอผู้ให้บริการ'"></span></div>
                        <div class="flex gap-2 pt-2">
                            <a :href="'/admin/service-bookings/' + selectedBooking.id" class="tr-btn tr-btn-primary tr-btn-sm flex-1"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a>
                            <button type="button" @click="focusOnBooking(selectedBooking)" class="tr-btn tr-btn-sm" aria-label="เลื่อนแผนที่ไปยังงานนี้" title="ไปยังตำแหน่ง"><i class="fas fa-crosshairs" aria-hidden="true"></i></button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function gpsMonitoringCenter() {
    return {
        // State
        loading: false,
        lastRefresh: '-',
        map: null,
        heatmap: null,
        showHeatmap: false,
        isFullscreen: false,
        sidebarHidden: false,
        wrapper: null,

        // Data
        providerMarkers: [],
        userMarkers: [],
        serviceMarkers: [],
        routePolylines: [],
        activeBookings: [],
        selectedBooking: null,

        // Stats
        stats: {
            activeProviders: 0,
            activeUsers: 0,
            activeBookings: 0,
            totalUpdates: 0,
        },

        // Filters
        filters: {
            showProviders: true,
            showUsers: true,
            showServiceLocations: true,
            showRoutes: false,
            statuses: ['provider_accepted', 'provider_on_way', 'in_progress'],
            limit: '50',
            timeRange: 'live',
            refreshInterval: '10',
        },

        // Booking Statuses
        bookingStatuses: [
            { value: 'pending', label: 'รอยืนยัน', dot: 'bg-tr-warning' },
            { value: 'confirmed', label: 'ยืนยันแล้ว', dot: 'bg-tr-info' },
            { value: 'provider_accepted', label: 'ผู้ให้บริการรับงาน', dot: 'bg-tr-gold' },
            { value: 'provider_on_way', label: 'กำลังเดินทาง', dot: 'bg-tr-navy' },
            { value: 'in_progress', label: 'กำลังดำเนินการ', dot: 'bg-tr-success' },
            { value: 'completed', label: 'เสร็จสิ้น', dot: 'bg-tr-border' },
        ],

        // Refresh interval ID
        refreshIntervalId: null,

        init() {
            // เก็บ reference ของ wrapper element
            this.wrapper = this.$el;

            // โหลด Google Maps และตั้งค่าการ refresh อัตโนมัติ
            this.loadGoogleMaps();
            this.setupAutoRefresh();

            // ตั้งค่า event listeners สำหรับ fullscreen
            this.setupFullscreenListeners();
        },

        /**
         * ตั้งค่า event listeners สำหรับการเปลี่ยนแปลง fullscreen
         */
        setupFullscreenListeners() {
            // รองรับ vendor prefixes
            document.addEventListener('fullscreenchange', () => this.handleFullscreenChange());
            document.addEventListener('webkitfullscreenchange', () => this.handleFullscreenChange());
            document.addEventListener('mozfullscreenchange', () => this.handleFullscreenChange());
            document.addEventListener('MSFullscreenChange', () => this.handleFullscreenChange());

            // รองรับการกด ESC เพื่อออกจาก fullscreen (สำหรับ CSS fallback)
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && this.isFullscreen) {
                    this.exitFullscreen();
                }
            });
        },

        /**
         * Toggle fullscreen mode
         */
        toggleFullscreen() {
            if (this.isFullscreen) {
                this.exitFullscreen();
            } else {
                this.enterFullscreen();
            }
        },

        /**
         * เข้าสู่โหมด fullscreen
         */
        enterFullscreen() {
            const element = this.wrapper;

            // ฟังก์ชันสำหรับ CSS fallback
            const useCSSFullscreen = () => {
                this.isFullscreen = true;
                this.sidebarHidden = true; // ซ่อน sidebar โดย default
                this.resizeMapAfterFullscreen();
            };

            // ลองใช้ Browser Fullscreen API
            if (element.requestFullscreen) {
                element.requestFullscreen().catch(() => useCSSFullscreen());
            } else if (element.webkitRequestFullscreen) {
                element.webkitRequestFullscreen();
                useCSSFullscreen();
            } else if (element.mozRequestFullScreen) {
                element.mozRequestFullScreen();
            } else if (element.msRequestFullscreen) {
                element.msRequestFullscreen();
            } else {
                // Fallback: ใช้ CSS fullscreen
                useCSSFullscreen();
            }
        },

        /**
         * ออกจากโหมด fullscreen
         */
        exitFullscreen() {
            // ตรวจสอบว่าอยู่ใน Browser fullscreen หรือไม่
            const fullscreenElement = document.fullscreenElement ||
                                      document.webkitFullscreenElement ||
                                      document.mozFullScreenElement ||
                                      document.msFullscreenElement;

            if (fullscreenElement) {
                if (document.exitFullscreen) {
                    document.exitFullscreen();
                } else if (document.webkitExitFullscreen) {
                    document.webkitExitFullscreen();
                } else if (document.mozCancelFullScreen) {
                    document.mozCancelFullScreen();
                } else if (document.msExitFullscreen) {
                    document.msExitFullscreen();
                }
            } else {
                // CSS fallback - ออกจาก fullscreen โดยตรง
                this.isFullscreen = false;
                this.sidebarHidden = false;
                this.resizeMapAfterFullscreen();
            }
        },

        /**
         * จัดการเมื่อ fullscreen state เปลี่ยนแปลง
         */
        handleFullscreenChange() {
            const fullscreenElement = document.fullscreenElement ||
                                      document.webkitFullscreenElement ||
                                      document.mozFullScreenElement ||
                                      document.msFullscreenElement;

            const wasFullscreen = this.isFullscreen;
            this.isFullscreen = (fullscreenElement === this.wrapper);

            // ถ้าเพิ่งเข้า fullscreen - ซ่อน sidebar โดย default
            if (this.isFullscreen && !wasFullscreen) {
                this.sidebarHidden = true;
            }

            // ถ้าออกจาก fullscreen - แสดง sidebar
            if (!this.isFullscreen && wasFullscreen) {
                this.sidebarHidden = false;
            }

            // ปรับขนาด map หลังจาก fullscreen เปลี่ยนแปลง
            this.resizeMapAfterFullscreen();
        },

        /**
         * ปรับขนาด map หลัง fullscreen เปลี่ยนแปลง
         */
        resizeMapAfterFullscreen() {
            // รอให้ DOM อัปเดตก่อน
            setTimeout(() => {
                if (this.map) {
                    google.maps.event.trigger(this.map, 'resize');

                    // ถ้ามี markers - fit bounds
                    const allMarkers = [...this.providerMarkers, ...this.userMarkers, ...this.serviceMarkers];
                    if (allMarkers.length > 0) {
                        // เก็บ center และ zoom เดิม
                        const currentCenter = this.map.getCenter();
                        const currentZoom = this.map.getZoom();

                        // รีเซ็ตกลับไปที่เดิม
                        setTimeout(() => {
                            this.map.setCenter(currentCenter);
                            this.map.setZoom(currentZoom);
                        }, 100);
                    }
                }
            }, 150);
        },

        loadGoogleMaps() {
            if (typeof google !== 'undefined') {
                this.initMap();
            } else {
                const script = document.createElement('script');
                script.src = `https://maps.googleapis.com/maps/api/js?key={{ config('services.google.maps_api_key') }}&libraries=visualization&callback=initGpsMonitorMap`;
                script.async = true;
                script.defer = true;
                document.head.appendChild(script);
                window.initGpsMonitorMap = () => this.initMap();
            }
        },

        initMap() {
            this.map = new google.maps.Map(document.getElementById('gps-monitor-map'), {
                center: { lat: 13.7563, lng: 100.5018 }, // Bangkok
                zoom: 11,
                disableDefaultUI: true,
                zoomControl: true,
                gestureHandling: 'greedy',
            });

            // Load initial data
            this.refreshData();
        },

        async refreshData() {
            if (this.loading || !this.map) return;
            this.loading = true;

            try {
                const params = new URLSearchParams({
                    show_providers: this.filters.showProviders ? '1' : '0',
                    show_users: this.filters.showUsers ? '1' : '0',
                    statuses: this.filters.statuses.join(','),
                    limit: this.filters.limit,
                    time_range: this.filters.timeRange,
                });

                const response = await fetch(`/admin/gps-monitoring/data?${params}`, {
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });

                const data = await response.json();

                if (data.success) {
                    this.updateMarkers(data.data);
                    this.activeBookings = data.data.bookings || [];
                    this.stats = data.data.stats || this.stats;
                }

                this.lastRefresh = new Date().toLocaleTimeString('th-TH');
            } catch (error) {
                console.error('Failed to refresh GPS data:', error);
            } finally {
                this.loading = false;
            }
        },

        updateMarkers(data) {
            // Clear existing markers
            this.clearMarkers();

            // Add provider markers
            if (this.filters.showProviders && data.providers) {
                data.providers.forEach(provider => {
                    if (provider.latitude && provider.longitude) {
                        const marker = this.createProviderMarker(provider);
                        this.providerMarkers.push(marker);
                    }
                });
            }

            // Add user markers
            if (this.filters.showUsers && data.users) {
                data.users.forEach(user => {
                    if (user.latitude && user.longitude) {
                        const marker = this.createUserMarker(user);
                        this.userMarkers.push(marker);
                    }
                });
            }

            // Add service location markers
            if (this.filters.showServiceLocations && data.serviceLocations) {
                data.serviceLocations.forEach(location => {
                    if (location.latitude && location.longitude) {
                        const marker = this.createServiceMarker(location);
                        this.serviceMarkers.push(marker);
                    }
                });
            }

            // Add routes
            if (this.filters.showRoutes && data.routes) {
                data.routes.forEach(route => {
                    const polyline = this.createRoutePolyline(route);
                    this.routePolylines.push(polyline);
                });
            }

            // Update heatmap if active
            if (this.showHeatmap) {
                this.updateHeatmap(data);
            }
        },

        createProviderMarker(provider) {
            const marker = new google.maps.Marker({
                position: { lat: parseFloat(provider.latitude), lng: parseFloat(provider.longitude) },
                map: this.map,
                icon: {
                    url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(`
                        <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 40 40">
                            <circle cx="20" cy="20" r="18" fill="#10B981" stroke="#fff" stroke-width="3"/>
                            <circle cx="20" cy="20" r="8" fill="white"/>
                            <circle cx="20" cy="20" r="4" fill="#10B981"/>
                        </svg>
                    `),
                    anchor: new google.maps.Point(20, 20),
                    scaledSize: new google.maps.Size(40, 40),
                },
                title: provider.name,
            });

            marker.addListener('click', () => {
                this.showProviderInfo(provider);
            });

            return marker;
        },

        createUserMarker(user) {
            const marker = new google.maps.Marker({
                position: { lat: parseFloat(user.latitude), lng: parseFloat(user.longitude) },
                map: this.map,
                icon: {
                    url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(`
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" viewBox="0 0 36 36">
                            <circle cx="18" cy="18" r="16" fill="#3B82F6" stroke="#fff" stroke-width="2"/>
                            <circle cx="18" cy="18" r="6" fill="white"/>
                        </svg>
                    `),
                    anchor: new google.maps.Point(18, 18),
                    scaledSize: new google.maps.Size(36, 36),
                },
                title: user.name,
            });

            marker.addListener('click', () => {
                this.showUserInfo(user);
            });

            return marker;
        },

        createServiceMarker(location) {
            const marker = new google.maps.Marker({
                position: { lat: parseFloat(location.latitude), lng: parseFloat(location.longitude) },
                map: this.map,
                icon: {
                    url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(`
                        <svg xmlns="http://www.w3.org/2000/svg" width="30" height="40" viewBox="0 0 30 40">
                            <path d="M15 0 C6.716 0 0 6.716 0 15 C0 26.25 15 40 15 40 S30 26.25 30 15 C30 6.716 23.284 0 15 0 Z" fill="#EF4444"/>
                            <circle cx="15" cy="15" r="7" fill="white"/>
                        </svg>
                    `),
                    anchor: new google.maps.Point(15, 40),
                    scaledSize: new google.maps.Size(30, 40),
                },
                title: location.address,
            });

            return marker;
        },

        createRoutePolyline(route) {
            const polyline = new google.maps.Polyline({
                path: route.path,
                geodesic: true,
                strokeColor: '#8B5CF6',
                strokeOpacity: 0.8,
                strokeWeight: 4,
                map: this.map,
            });

            return polyline;
        },

        clearMarkers() {
            this.providerMarkers.forEach(m => m.setMap(null));
            this.userMarkers.forEach(m => m.setMap(null));
            this.serviceMarkers.forEach(m => m.setMap(null));
            this.routePolylines.forEach(p => p.setMap(null));

            this.providerMarkers = [];
            this.userMarkers = [];
            this.serviceMarkers = [];
            this.routePolylines = [];
        },

        setupAutoRefresh() {
            if (this.refreshIntervalId) {
                clearInterval(this.refreshIntervalId);
            }

            const interval = parseInt(this.filters.refreshInterval) * 1000;
            if (interval > 0) {
                this.refreshIntervalId = setInterval(() => this.refreshData(), interval);
            }
        },

        applyFilters() {
            this.refreshData();
        },

        focusOnBooking(booking) {
            this.selectedBooking = booking;
            if (!this.map) return;

            if (booking.provider_latitude && booking.provider_longitude) {
                this.map.panTo({
                    lat: parseFloat(booking.provider_latitude),
                    lng: parseFloat(booking.provider_longitude)
                });
                this.map.setZoom(16);
            } else if (booking.service_latitude && booking.service_longitude) {
                this.map.panTo({
                    lat: parseFloat(booking.service_latitude),
                    lng: parseFloat(booking.service_longitude)
                });
                this.map.setZoom(16);
            }
        },

        showProviderInfo(provider) {
            // Find booking for this provider
            const booking = this.activeBookings.find(b => b.provider_id === provider.id);
            if (booking) {
                this.selectedBooking = booking;
            }
        },

        showUserInfo(user) {
            const booking = this.activeBookings.find(b => b.user_id === user.id);
            if (booking) {
                this.selectedBooking = booking;
            }
        },

        fitAllMarkers() {
            if (!this.map) return;
            const bounds = new google.maps.LatLngBounds();
            let hasMarkers = false;

            [...this.providerMarkers, ...this.userMarkers, ...this.serviceMarkers].forEach(marker => {
                bounds.extend(marker.getPosition());
                hasMarkers = true;
            });

            if (hasMarkers) {
                this.map.fitBounds(bounds);
            }
        },

        centerOnBangkok() {
            if (!this.map) return;
            this.map.panTo({ lat: 13.7563, lng: 100.5018 });
            this.map.setZoom(11);
        },

        toggleHeatmap() {
            if (!this.map) return;
            this.showHeatmap = !this.showHeatmap;

            if (this.showHeatmap) {
                this.createHeatmap();
            } else if (this.heatmap) {
                this.heatmap.setMap(null);
                this.heatmap = null;
            }
        },

        createHeatmap() {
            const heatmapData = [
                ...this.providerMarkers.map(m => ({
                    location: m.getPosition(),
                    weight: 2
                })),
                ...this.userMarkers.map(m => ({
                    location: m.getPosition(),
                    weight: 1
                })),
            ];

            this.heatmap = new google.maps.visualization.HeatmapLayer({
                data: heatmapData,
                map: this.map,
                radius: 50,
                gradient: [
                    'rgba(0, 0, 0, 0)',
                    'rgba(139, 92, 246, 0.2)',
                    'rgba(139, 92, 246, 0.4)',
                    'rgba(59, 130, 246, 0.6)',
                    'rgba(16, 185, 129, 0.8)',
                    'rgba(16, 185, 129, 1)',
                ],
            });
        },

        updateHeatmap(data) {
            if (this.heatmap) {
                this.heatmap.setMap(null);
                this.createHeatmap();
            }
        },

        getStatusBadgeClass(status) {
            const classes = {
                pending: 'is-warning',
                confirmed: 'is-info',
                provider_accepted: '',
                provider_on_way: 'is-info',
                in_progress: 'is-success',
                completed: '',
                cancelled: 'is-danger',
            };
            return classes[status] ?? 'is-warning';
        },

        destroy() {
            // ออกจาก fullscreen ถ้ายังอยู่
            if (this.isFullscreen) {
                this.exitFullscreen();
            }

            // ยกเลิก auto refresh
            if (this.refreshIntervalId) {
                clearInterval(this.refreshIntervalId);
            }
        },
    }
}
</script>
@endpush
