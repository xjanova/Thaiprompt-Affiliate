{{--
 | แผนที่ไรเดอร์สด (admin.riders.map) — ธีม V4 + OpenStreetMap/Leaflet (ไม่ใช้ Google Maps / CARTO แล้ว)
 | ตัวแปรจาก Admin\RiderController@map: $onlineRidersData, $busyRidersData (ข้อมูลเริ่มต้น), $staleAfterSeconds,
 |   $gpsDataUrl (admin.riders.gps-data JSON), $dispatchMonitorUrl, $pageTitle
 | JSON: {success, data{riders[{id,name,phone,vehicle_type,vehicle_plate,availability,latitude,longitude,last_location_update,is_stale,url,current_job|null}], stats{total,online,busy,offline,stale}, generated_at}}
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'แผนที่ไรเดอร์')

@section('content')
@include('admin.riders.partials.v4-kit')
@include('admin.riders.partials.leaflet')
<x-royal.page-header title="แผนที่ไรเดอร์" icon="fa-map-location-dot" sub="ตำแหน่งล่าสุดของไรเดอร์ที่เปิดรับงานและกำลังส่งงาน" :back="route('admin.riders.index')">
    <a href="{{ route('admin.riders.monitor') }}" class="tr-btn tr-btn-primary"><i class="fas fa-satellite-dish" aria-hidden="true"></i> มอนิเตอร์งาน</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="w1RiderMap()" x-init="boot()">
    {{-- ===== สรุปตัวเลข ===== --}}
    <div class="tr-card tr-stats">
        <template x-for="card in statCards" :key="card.key">
            <div class="tr-stat">
                <i class="fas" :class="card.icon" :style="{ color: 'var(' + card.v + ')' }" aria-hidden="true"></i>
                <span class="tr-stat-t">
                    <span class="tr-stat-l" x-text="card.label"></span>
                    <span class="tr-stat-v"><b x-text="stats[card.key] ?? 0"></b></span>
                </span>
            </div>
        </template>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_340px] gap-4 items-start">

        {{-- ===== แผนที่ ===== --}}
        <div class="tr-card tp-card !p-0 overflow-hidden min-w-0 xl:row-span-2"
             :style="fullscreen ? { position:'fixed', inset:'0', zIndex:'70', borderRadius:'0' } : {}">
            <div class="flex flex-wrap gap-2 items-center justify-between py-3 px-3.5">
                <div class="flex flex-wrap gap-1.5">
                    <label class="tr-btn tr-btn-sm cursor-pointer"><input class="tr-check" type="checkbox" x-model="filters.online" @change="refresh()"> <span class="bg-tr-success-fill text-white w-2 h-2 rounded-full"></span> พร้อมรับงาน</label>
                    <label class="tr-btn tr-btn-sm cursor-pointer"><input class="tr-check" type="checkbox" x-model="filters.busy" @change="refresh()"> <span class="bg-tr-info-fill text-white w-2 h-2 rounded-full"></span> กำลังส่งงาน</label>
                    <label class="tr-btn tr-btn-sm cursor-pointer"><input class="tr-check" type="checkbox" x-model="filters.offline" @change="refresh()"> <span class="w-2 h-2 rounded-full bg-tr-muted"></span> ออฟไลน์</label>
                    <select x-model="filters.vehicle" @change="refresh()" class="tr-select w-auto py-1.5 px-3 text-xs">
                        <option value="">ยานพาหนะทั้งหมด</option>
                        @foreach (\App\Services\RiderAccountService::VEHICLE_TYPES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <select x-model.number="filters.every" @change="schedule()" class="tr-select w-auto py-1.5 px-3 text-xs">
                        <option value="0">ไม่รีเฟรชอัตโนมัติ</option>
                        <option value="10">รีเฟรชทุก 10 วินาที</option>
                        <option value="15">รีเฟรชทุก 15 วินาที</option>
                        <option value="30">รีเฟรชทุก 30 วินาที</option>
                        <option value="60">รีเฟรชทุก 1 นาที</option>
                    </select>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-xs text-tr-muted">อัปเดต <b class="tr-num" x-text="lastRefresh">-</b></span>
                    <button type="button" class="tr-btn tr-btn-sm" @click="refresh()" :disabled="loading"><i class="fas fa-rotate" :class="loading ? 'fa-spin' : ''" aria-hidden="true"></i> รีเฟรช</button>
                    <button type="button" class="tr-btn tr-btn-sm w-9 h-9" @click="fitAll()" title="ซูมให้เห็นทุกคน"><i class="fas fa-expand"></i></button>
                    <button type="button" class="tr-btn tr-btn-sm w-9 h-9" @click="toggleFullscreen()" :title="fullscreen ? 'ออกจากเต็มจอ' : 'เต็มจอ'"><i class="fas" :class="fullscreen ? 'fa-compress' : 'fa-maximize'"></i></button>
                </div>
            </div>
            <div class="w-full min-h-[360px]" x-ref="map" :style="{ height: fullscreen ? 'calc(100vh - 64px)' : 'min(78vh, 860px)' }"></div>
            <div class="text-tr-danger py-2.5 px-3.5 text-xs" x-show="error" x-cloak><i class="fas fa-triangle-exclamation"></i> <span x-text="error"></span></div>
        </div>

        {{-- ===== รายชื่อ ===== --}}
        <div class="tr-card p-4">
            <div class="flex items-center justify-between gap-2 mb-2.5">
                <div class="text-base font-semibold"><i class="fas fa-list"></i> ไรเดอร์บนแผนที่ (<span class="tr-num" x-text="riders.length"></span>)</div>
                <input type="search" x-model="q" class="tr-input max-w-[190px] py-2 px-3 text-xs" placeholder="ค้นหาชื่อ/ทะเบียน">
            </div>
            <div class="flex flex-col gap-2 max-h-[420px] overflow-y-auto p-0.5">
                <template x-for="rider in filtered()" :key="rider.id">
                    <button type="button" @click="focus(rider)" class="tr-card py-2.5 px-3 text-left cursor-pointer text-tr-ink"
                            
                            :style="selected && selected.id === rider.id ? { borderColor: 'var(--tr-gold)' } : {}">
                        <div class="flex justify-between gap-2 items-center">
                            <span class="font-bold text-sm" x-text="rider.full_name || rider.name"></span>
                            <span class="tr-pill" :style="pillStyle(rider)" x-text="availabilityLabel(rider)"></span>
                        </div>
                        <div class="text-xs text-tr-muted mt-0.5">
                            <span x-text="vehicleLabel(rider.vehicle_type)"></span>
                            <span x-show="rider.vehicle_plate" x-text="' · ' + rider.vehicle_plate"></span>
                            · <span x-text="ago(rider.last_location_update)"></span>
                        </div>
                        <div class="text-tr-info text-xs mt-0.5" x-show="rider.current_job">
                            <i class="fas fa-truck-fast"></i> <span x-text="rider.current_job ? ('#' + rider.current_job.job_number + ' · ' + rider.current_job.status_text) : ''"></span>
                        </div>
                    </button>
                </template>
                <div class="text-center text-tr-muted text-sm py-6 px-2" x-show="filtered().length === 0">
                    <i class="fas fa-motorcycle text-xl opacity-50 block mb-1.5"></i>
                    ยังไม่มีไรเดอร์ที่ส่งตำแหน่งตามตัวกรองนี้
                </div>
            </div>
        </div>

        {{-- ===== รายละเอียดที่เลือก ===== --}}
        <div class="tr-card p-4">
            <div class="text-base font-semibold mb-2.5"><i class="fas fa-circle-info"></i> ไรเดอร์ที่เลือก</div>
            <template x-if="!selected">
                <p class="text-sm text-tr-muted m-0">กดหมุดบนแผนที่หรือรายชื่อด้านซ้ายเพื่อดูรายละเอียด</p>
            </template>
            <template x-if="selected">
                <div class="flex flex-col gap-2.5 text-sm">
                    <div class="flex items-center gap-2.5">
                        <span class="grid shrink-0 place-items-center border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[42px] h-[42px] rounded-full font-bold" x-text="(selected.full_name || 'R').substring(0, 1)"></span>
                        <div>
                            <div class="font-bold" x-text="selected.full_name"></div>
                            <a class="tr-link" :href="'tel:' + selected.phone" x-text="selected.phone"></a>
                        </div>
                    </div>
                    <div class="gap-x-3 gap-y-1.5 rounded-lg border border-tr-border bg-tr-sunken py-2.5 px-3 grid grid-cols-[auto_1fr]">
                        <span class="text-tr-muted">สถานะ</span><span x-text="availabilityLabel(selected)"></span>
                        <span class="text-tr-muted">ยานพาหนะ</span><span x-text="vehicleLabel(selected.vehicle_type) + (selected.vehicle_plate ? ' · ' + selected.vehicle_plate : '')"></span>
                        <span class="text-tr-muted">ตำแหน่งล่าสุด</span><span x-text="ago(selected.last_location_update)"></span>
                    </div>
                    <template x-if="selected.current_job">
                        <div class="tr-card border-l-4 border-l-tr-info py-2.5 px-3">
                            <div class="font-bold" x-text="'งาน #' + selected.current_job.job_number"></div>
                            <div class="text-xs text-tr-muted" x-text="selected.current_job.status_text"></div>
                            <div class="text-xs text-tr-muted mt-0.5" x-text="'ส่งที่: ' + (selected.current_job.delivery_address || '-')"></div>
                            <a :href="selected.current_job.url" class="tr-btn tr-btn-sm mt-2">ดูงานนี้</a>
                        </div>
                    </template>
                    <div class="flex gap-2">
                        <a :href="selected.url" class="tr-btn tr-btn-sm tr-btn-primary flex-1"><i class="fas fa-eye"></i> โปรไฟล์</a>
                        <a :href="selected.url + '/locations'" class="tr-btn tr-btn-sm flex-1"><i class="fas fa-route"></i> เส้นทาง</a>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    /* แผนที่ไรเดอร์สด: ดึง admin.riders.gps-data ตามรอบ แล้ววาดหมุดตามสถานะ */
    function w1RiderMap() {
        return {
            dataUrl: @js($gpsDataUrl),
            staleAfter: @js((int) $staleAfterSeconds),
            vehicles: @js(\App\Services\RiderAccountService::VEHICLE_TYPES),
            riders: @js(array_values(array_merge($onlineRidersData, $busyRidersData))),
            stats: { total: 0, online: 0, busy: 0, offline: 0, stale: 0 },
            statCards: [
                { key: 'online', label: 'พร้อมรับงาน', icon: 'fa-signal', v: '--w-ok' },
                { key: 'busy', label: 'กำลังส่งงาน', icon: 'fa-motorcycle', v: '--w-violet' },
                { key: 'offline', label: 'ออฟไลน์ (ที่แสดง)', icon: 'fa-power-off', v: '--ink2' },
                { key: 'stale', label: 'สัญญาณเงียบ', icon: 'fa-signal', v: '--w-warn' },
                { key: 'total', label: 'บนแผนที่', icon: 'fa-map-pin', v: '--accent1' },
            ],
            filters: { online: true, busy: true, offline: false, vehicle: '', every: 15 },
            q: '',
            selected: null,
            loading: false,
            error: '',
            lastRefresh: '-',
            fullscreen: false,
            map: null,
            layer: null,
            timer: null,
            fitted: false,
            boot() {
                this.$nextTick(() => {
                    this.map = W1Map.create(this.$refs.map, { zoom: 11 });
                    this.layer = L.layerGroup().addTo(this.map);
                    this.draw();
                    this.refresh();
                    this.schedule();
                });
                document.addEventListener('visibilitychange', () => { if (!document.hidden) this.refresh(); });
            },
            schedule() {
                clearInterval(this.timer);
                if (this.filters.every > 0) this.timer = setInterval(() => { if (!document.hidden) this.refresh(); }, this.filters.every * 1000);
            },
            async refresh() {
                if (this.loading) return;
                this.loading = true;
                try {
                    const params = new URLSearchParams({
                        show_online: this.filters.online ? '1' : '0',
                        show_busy: this.filters.busy ? '1' : '0',
                        show_offline: this.filters.offline ? '1' : '0',
                        vehicle_type: this.filters.vehicle,
                        limit: 'all',
                    });
                    const res = await fetch(this.dataUrl + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'โหลดข้อมูลไม่สำเร็จ');
                    this.riders = json.data.riders || [];
                    this.stats = json.data.stats || this.stats;
                    if (this.selected) this.selected = this.riders.find((r) => r.id === this.selected.id) || null;
                    this.error = '';
                    this.lastRefresh = new Date().toLocaleTimeString('th-TH');
                    this.draw();
                } catch (e) {
                    this.error = 'โหลดตำแหน่งไรเดอร์ไม่สำเร็จ จะลองใหม่รอบถัดไป';
                } finally {
                    this.loading = false;
                }
            },
            draw() {
                if (!this.layer) return;
                this.layer.clearLayers();
                const points = [];
                this.riders.forEach((rider) => {
                    const lat = Number(rider.latitude), lng = Number(rider.longitude);
                    if (!W1Map.validPoint(lat, lng)) return;
                    const marker = L.marker([lat, lng], {
                        icon: W1Map.pin(this.tone(rider), this.vehicleIcon(rider.vehicle_type), { symbol: rider.vehicle_symbol, pulse: rider.availability === 'online' && !rider.is_stale }),
                        title: rider.full_name || rider.name,
                    });
                    marker.bindPopup('<b>' + W1Map.esc(rider.full_name || rider.name) + '</b><br>' + W1Map.esc(this.availabilityLabel(rider)) + '<br>' + W1Map.esc(this.ago(rider.last_location_update)));
                    marker.on('click', () => { this.selected = rider; });
                    marker.addTo(this.layer);
                    points.push([lat, lng]);
                });
                if (!this.fitted && points.length) {
                    this.map.fitBounds(points, { padding: [40, 40], maxZoom: 15 });
                    this.fitted = true;
                }
            },
            fitAll() {
                const points = this.riders.map((r) => [Number(r.latitude), Number(r.longitude)]).filter((p) => W1Map.validPoint(p[0], p[1]));
                if (points.length) this.map.fitBounds(points, { padding: [40, 40], maxZoom: 15 });
            },
            focus(rider) {
                this.selected = rider;
                const lat = Number(rider.latitude), lng = Number(rider.longitude);
                if (W1Map.validPoint(lat, lng)) this.map.setView([lat, lng], 16);
            },
            toggleFullscreen() {
                this.fullscreen = !this.fullscreen;
                setTimeout(() => this.map && this.map.invalidateSize(), 200);
            },
            filtered() {
                const q = this.q.trim().toLowerCase();
                if (!q) return this.riders;
                return this.riders.filter((r) => ((r.full_name || '') + ' ' + (r.vehicle_plate || '') + ' ' + (r.phone || '')).toLowerCase().includes(q));
            },
            tone(rider) {
                if (rider.is_stale && rider.availability !== 'offline') return 'warn';
                return { online: 'ok', busy: 'violet' }[rider.availability] || 'mute';
            },
            pillStyle(rider) {
                const v = W1Map.toneVar(this.tone(rider));
                return { color: 'var(' + v + ')' };
            },
            availabilityLabel(rider) {
                const label = { online: 'พร้อมรับงาน', busy: 'กำลังส่งงาน', offline: 'ออฟไลน์' }[rider.availability] || 'ไม่ทราบ';
                return rider.is_stale && rider.availability !== 'offline' ? label + ' (สัญญาณเงียบ)' : label;
            },
            vehicleLabel(type) {
                return this.vehicles[type] || 'ไม่ระบุ';
            },
            vehicleIcon(type) {
                return { car: 'fa-car', bicycle: 'fa-bicycle', walk: 'fa-person-walking' }[type] || 'fa-motorcycle';
            },
            ago(iso) {
                if (!iso) return 'ไม่เคยส่งตำแหน่ง';
                const sec = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
                if (sec < 60) return sec + ' วินาทีที่แล้ว';
                if (sec < 3600) return Math.floor(sec / 60) + ' นาทีที่แล้ว';
                if (sec < 86400) return Math.floor(sec / 3600) + ' ชั่วโมงที่แล้ว';
                return Math.floor(sec / 86400) + ' วันที่แล้ว';
            },
            destroy() {
                clearInterval(this.timer);
            },
        };
    }
</script>
@endpush
