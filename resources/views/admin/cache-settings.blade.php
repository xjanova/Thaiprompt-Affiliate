{{--
/**
 * Admin Cache Settings V3 - หน้าการตั้งค่าระบบแคช (V3 Design)
 *
 * @uses layouts/admin-v3.blade.php - Layout หลัก
 * @uses arrow-x/stats/card-3d.blade.php - 3D Stat Cards
 * @uses arrow-x/charts/line.blade.php - Performance Charts
 * @tip UI ที่สวยงาม ใช้งานง่าย พร้อมกราฟและปุ่ม V3 Design
 */
--}}

@extends('layouts.admin-v3')

@section('title', 'ตั้งค่าระบบแคช')
@section('page-title', 'ระบบแคช')

@section('content')
<div class="space-y-6" x-data="cacheManager()">
    {{-- Header with Quick Actions --}}
    <div class="p-6 tr-card">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-tr-ink drop-shadow-lg mb-2">
                    <i class="fas fa-rocket mr-3"></i>ระบบจัดการแคช
                </h1>
                <p class="text-tr-muted drop-shadow">เลือกและจัดการ Cache Driver สำหรับเพิ่มประสิทธิภาพระบบ</p>
            </div>

            {{-- Quick Action Buttons --}}
            <div class="flex flex-wrap gap-3">
                <button @click="clearCache('all')"
                    class="px-6 py-3 text-white font-semibold rounded-xl transition-all transform active:scale-95 bg-tr-danger-fill"
                    :disabled="clearing">
                    <i class="fas fa-trash-alt mr-2"></i>ล้างแคชทั้งหมด
                </button>

                <button @click="optimizeCache()"
                    class="px-6 py-3 text-white font-semibold rounded-xl transition-all transform active:scale-95 bg-tr-success-fill"
                    :disabled="optimizing">
                    <i class="fas fa-rocket mr-2"></i>ปรับแต่งแคช
                </button>

                <button @click="refreshStatus()"
                    class="px-6 py-3 font-semibold rounded-xl transition-all transform active:scale-95 bg-tr-primary text-tr-on-primary"
                    :disabled="refreshing">
                    <i class="fas fa-sync-alt mr-2" :class="{ 'fa-spin': refreshing }"></i>รีเฟรช
                </button>
            </div>
        </div>
    </div>

    {{-- Current Cache Stats Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 md:gap-6">
        {{-- Current Driver --}}
        <x-arrow-x.stats.card-3d
            :value="strtoupper($currentDriver)"
            label="Driver ที่ใช้งาน"
            icon="fas fa-server"
            gradient="from-blue-500 to-cyan-600"
        />

        {{-- Cache Size --}}
        <x-arrow-x.stats.card-3d
            :value="$currentStats['size'] ?? 'N/A'"
            label="ขนาด Cache"
            icon="fas fa-database"
            gradient="from-purple-500 to-pink-600"
        />

        {{-- Cache Hits (if available) --}}
        <x-arrow-x.stats.card-3d
            :value="isset($currentStats['hits']) ? number_format($currentStats['hits']) : 'N/A'"
            label="Cache Hits"
            icon="fas fa-check-circle"
            gradient="from-green-500 to-emerald-600"
        />

        {{-- Memory Usage or Entries --}}
        <x-arrow-x.stats.card-3d
            :value="$currentStats['memory'] ?? $currentStats['entries_count'] ?? 'N/A'"
            label="{{ isset($currentStats['memory']) ? 'หน่วยความจำ' : 'จำนวน Entries' }}"
            icon="fas fa-memory"
            gradient="from-orange-500 to-red-600"
        />
    </div>

    {{-- Performance Chart & Quick Actions --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 md:gap-6">
        {{-- Chart (2/3 width) --}}
        <div class="lg:col-span-2">
            <x-arrow-x.charts.line
                id="cache-performance-chart"
                title="ประสิทธิภาพแคช (24 ชั่วโมงล่าสุด)"
                icon="fas fa-chart-area"
                gradient="from-blue-500 to-purple-600"
                :height="350"
            />
        </div>

        {{-- Quick Cache Actions (1/3 width) --}}
        <div class="overflow-hidden tr-card">
            <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                <h3 class="text-xl font-bold text-tr-ink drop-shadow flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                        <i class="fas fa-bolt text-tr-gold-ink drop-shadow"></i>
                    </div>
                    จัดการแคช
                </h3>
            </div>

            <div class="p-6 space-y-3">
                {{-- Clear Config Cache --}}
                <button @click="clearCache('config')"
                    class="w-full px-4 py-3 hover:bg-tr-sunken text-tr-ink font-medium rounded-xl transition-all transform border border-tr-border text-left flex items-center gap-3 bg-tr-sunken"
                    :disabled="clearing">
                    <i class="fas fa-cog w-8 text-tr-info text-xl"></i>
                    <span>ล้าง Config Cache</span>
                </button>

                {{-- Clear Route Cache --}}
                <button @click="clearCache('route')"
                    class="w-full px-4 py-3 hover:bg-tr-sunken text-tr-ink font-medium rounded-xl transition-all transform border border-tr-border text-left flex items-center gap-3 bg-tr-sunken"
                    :disabled="clearing">
                    <i class="fas fa-route w-8 text-tr-success text-xl"></i>
                    <span>ล้าง Route Cache</span>
                </button>

                {{-- Clear View Cache --}}
                <button @click="clearCache('view')"
                    class="w-full px-4 py-3 hover:bg-tr-sunken text-tr-ink font-medium rounded-xl transition-all transform border border-tr-border text-left flex items-center gap-3 bg-tr-sunken"
                    :disabled="clearing">
                    <i class="fas fa-eye w-8 text-tr-gold-ink text-xl"></i>
                    <span>ล้าง View Cache</span>
                </button>

                {{-- Cache Stats --}}
                <div class="mt-6 p-4 rounded-xl border border-tr-border bg-tr-sunken">
                    <p class="text-xs text-tr-muted mb-3 font-semibold">สถิติแคช</p>
                    <div class="space-y-2">
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-tr-muted">Hit Rate:</span>
                            <span class="text-sm font-bold text-tr-success" x-text="hitRate + '%'">0%</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-tr-muted">Memory:</span>
                            <span class="text-sm font-bold text-tr-info" x-text="memoryUsage">N/A</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Cache Drivers Selection --}}
    <div class="overflow-hidden tr-card">
        <div class="px-6 py-4 border-b border-tr-border bg-tr-info-soft">
            <h3 class="text-xl font-bold text-tr-ink drop-shadow flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-server text-tr-gold-ink drop-shadow"></i>
                </div>
                เลือก Cache Driver
            </h3>
        </div>

        <div class="p-6">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6">
                @foreach(['file' => ['name' => 'File Cache', 'icon' => 'fa-file', 'gradient' => 'from-blue-500 to-cyan-600', 'desc' => 'เก็บแคชในไฟล์ - เหมาะสำหรับเริ่มต้น'],
                          'database' => ['name' => 'Database Cache', 'icon' => 'fa-database', 'gradient' => 'from-green-500 to-emerald-600', 'desc' => 'เก็บแคชใน Database - ใช้งานง่าย'],
                          'redis' => ['name' => 'Redis Cache', 'icon' => 'fa-bolt', 'gradient' => 'from-red-500 to-orange-600', 'desc' => 'เร็วมาก - แนะนำสำหรับ Production'],
                          'memcached' => ['name' => 'Memcached', 'icon' => 'fa-memory', 'gradient' => 'from-purple-500 to-pink-600', 'desc' => 'เร็วและมีประสิทธิภาพสูง']] as $driverKey => $driver)
                    <div class="p-6 transition-all transform tr-card">
                        {{-- Driver Icon & Status --}}
                        <div class="flex items-start justify-between mb-4">
                            <div class="w-14 h-14 {{ $driver['gradient'] }} rounded-xl flex items-center justify-center">
                                <i class="fas {{ $driver['icon'] }} text-2xl text-tr-ink drop-shadow"></i>
                            </div>

                            {{-- Status Badge --}}
                            @php
                                $status = $driversStatus[$driverKey] ?? ['status' => false];
                                $isActive = $currentDriver === $driverKey;
                            @endphp

                            <div class="flex flex-col items-end gap-2">
                                @if($isActive)
                                    <span class="px-3 py-1 text-white text-xs font-bold rounded-full animate-pulse bg-tr-navy">
                                        <i class="fas fa-check-circle mr-1"></i>กำลังใช้งาน
                                    </span>
                                @endif

                                <span class="px-3 py-1 {{ $status['status'] ? 'bg-tr-success-fill' : 'bg-tr-danger-fill' }} text-white text-xs font-bold rounded-full">
                                    <i class="fas fa-circle mr-1 {{ $status['status'] ? 'animate-pulse' : '' }}"></i>
                                    {{ $status['status'] ? 'พร้อมใช้งาน' : 'ไม่พร้อม' }}
                                </span>
                            </div>
                        </div>

                        {{-- Driver Name --}}
                        <h4 class="text-lg font-bold text-tr-ink mb-2 drop-shadow">{{ $driver['name'] }}</h4>

                        {{-- Description --}}
                        <p class="text-sm text-tr-muted mb-4 drop-shadow">{{ $driver['desc'] }}</p>

                        {{-- Status Message --}}
                        @if(!$status['status'])
                            <div class="mb-4 p-3 border border-tr-danger rounded-lg bg-tr-danger-soft">
                                <p class="text-xs text-tr-danger">
                                    <i class="fas fa-exclamation-triangle mr-1"></i>
                                    {{ $status['message'] ?? 'ไม่สามารถใช้งานได้' }}
                                </p>
                            </div>
                        @endif

                        {{-- Action Buttons --}}
                        <div class="flex gap-2">
                            {{-- Test Connection --}}
                            <button @click="testConnection('{{ $driverKey }}')"
                                class="flex-1 px-4 py-2 hover:bg-tr-sunken text-tr-ink text-sm font-medium rounded-lg transition-all border border-tr-border bg-tr-sunken"
                                :disabled="testing['{{ $driverKey }}']">
                                <i class="fas fa-vial mr-1" :class="{ 'fa-spin': testing['{{ $driverKey }}'] }"></i>
                                <span x-text="testing['{{ $driverKey }}'] ? 'ทดสอบ...' : 'ทดสอบ'">ทดสอบ</span>
                            </button>

                            {{-- Select Driver --}}
                            @if($status['status'])
                                <button @click="changeDriver('{{ $driverKey }}')"
                                    :disabled="currentDriver === '{{ $driverKey }}' || switching"
                                    class="flex-1 px-4 py-2 {{ $driver['gradient'] }} hover:opacity-90 text-tr-ink text-sm font-bold rounded-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                                    <i class="fas {{ $isActive ? 'fa-check' : 'fa-hand-pointer' }} mr-1"></i>
                                    {{ $isActive ? 'กำลังใช้' : 'เลือก' }}
                                </button>
                            @else
                                <button @click="showInstallGuide('{{ $driverKey }}')"
                                    class="flex-1 px-4 py-2 hover:opacity-90 text-white text-sm font-bold rounded-lg transition-all bg-tr-warning-fill">
                                    <i class="fas fa-book mr-1"></i>คู่มือติดตั้ง
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Recommendations --}}
    <div class="p-6 tr-card">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-xl flex items-center justify-center flex-shrink-0 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-lightbulb text-tr-gold-ink text-xl drop-shadow"></i>
            </div>

            <div>
                <h3 class="text-xl font-bold text-tr-ink mb-3 drop-shadow">💡 คำแนะนำ</h3>
                <div class="space-y-2">
                    <p class="text-tr-muted drop-shadow">
                        <i class="fas fa-check text-tr-success mr-2"></i>
                        <strong>สำหรับเว็บขนาดเล็ก:</strong> ใช้ File Cache หรือ Database Cache
                    </p>
                    <p class="text-tr-muted drop-shadow">
                        <i class="fas fa-check text-tr-success mr-2"></i>
                        <strong>สำหรับ Production:</strong> ใช้ Redis Cache (แนะนำ) หรือ Memcached
                    </p>
                    <p class="text-tr-muted drop-shadow">
                        <i class="fas fa-check text-tr-success mr-2"></i>
                        <strong>ประสิทธิภาพสูงสุด:</strong> Redis Cache พร้อม persistent storage
                    </p>
                    <p class="text-tr-muted drop-shadow">
                        <i class="fas fa-info-circle text-tr-info mr-2"></i>
                        ควรล้างแคชทุกครั้งหลังจากเปลี่ยน Cache Driver
                    </p>
                </div>
            </div>
        </div>
    </div>

    {{-- Installation Guide Modal --}}
    <div x-show="showGuide"
         x-cloak
         @click.self="showGuide = false"
         class="bg-black/70 fixed inset-0 backdrop-blur-sm flex items-center justify-center z-50 p-4"
         x-transition>
        <div class="max-w-4xl w-full max-h-[90vh] overflow-y-auto tr-card" @click.stop>
            <div class="p-6">
                {{-- Header --}}
                <div class="flex justify-between items-start mb-6">
                    <div>
                        <h3 class="text-2xl font-bold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-book text-tr-gold-ink"></i>
                            คู่มือติดตั้ง <span class="text-tr-gold-ink" x-text="guideData.title"></span>
                        </h3>
                        <p class="text-tr-muted text-sm mt-1">ทำตามขั้นตอนเหล่านี้เพื่อเริ่มใช้งาน</p>
                    </div>
                    <button @click="showGuide = false" class="text-tr-muted hover:text-tr-ink transition">
                        <i class="fas fa-times text-2xl"></i>
                    </button>
                </div>

                {{-- Requirements --}}
                <div class="mb-6 p-4 tr-card">
                    <h4 class="text-lg font-semibold text-tr-ink mb-3 flex items-center gap-2">
                        <i class="fas fa-list-check text-tr-success"></i>
                        สิ่งที่ต้องมี
                    </h4>
                    <ul class="space-y-2">
                        <template x-for="(req, index) in guideData.requirements" :key="index">
                            <li class="text-tr-muted flex items-start gap-2">
                                <i class="fas fa-check-circle text-tr-success mt-1"></i>
                                <span x-text="req"></span>
                            </li>
                        </template>
                    </ul>
                </div>

                {{-- Installation Steps --}}
                <div class="mb-6 p-4 tr-card">
                    <h4 class="text-lg font-semibold text-tr-ink mb-3 flex items-center gap-2">
                        <i class="fas fa-terminal text-tr-info"></i>
                        ขั้นตอนการติดตั้ง
                    </h4>
                    <div class="rounded-lg p-4 font-mono text-sm overflow-x-auto bg-tr-surface">
                        <pre class="text-tr-success" x-text="guideData.installation_steps.join('\n')"></pre>
                    </div>
                </div>

                {{-- .env Example --}}
                <div class="mb-6 p-4 tr-card">
                    <h4 class="text-lg font-semibold text-tr-ink mb-3 flex items-center gap-2">
                        <i class="fas fa-code text-tr-warning"></i>
                        ตัวอย่างการตั้งค่าใน .env
                    </h4>
                    <div class="rounded-lg p-4 font-mono text-sm overflow-x-auto bg-tr-surface">
                        <pre class="text-tr-info" x-text="guideData.env_example"></pre>
                    </div>
                </div>

                <button @click="showGuide = false" class="btn-primary w-full">
                    <i class="fas fa-check mr-2"></i>
                    เข้าใจแล้ว
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
{{-- ApexCharts Library --}}
<script src="https://cdn.jsdelivr.net/npm/apexcharts@3.45.1/dist/apexcharts.min.js"></script>

<script>
/**
 * Cache Manager Alpine Component (V3 Design)
 *
 * จัดการ cache settings พร้อมกราฟ performance
 */
function cacheManager() {
    return {
        drivers: @json($driversStatus),
        stats: @json($currentStats),
        currentDriver: '{{ $currentDriver }}',
        testing: {},
        switching: false,
        clearing: false,
        optimizing: false,
        refreshing: false,
        showGuide: false,
        guideData: {},
        hitRate: {{ round((($currentStats['hits'] ?? 0) / max(($currentStats['hits'] ?? 0) + ($currentStats['misses'] ?? 0), 1)) * 100, 2) }},
        memoryUsage: '{{ $currentStats['memory'] ?? 'N/A' }}',

        /**
         * เริ่มต้น component
         */
        init() {
            this.initPerformanceChart();
            this.startAutoRefresh();
        },

        /**
         * เริ่มต้นกราฟ performance
         */
        initPerformanceChart() {
            const options = {
                series: [
                    {
                        name: 'Cache Hits',
                        data: [30, 40, 45, 50, 49, 60, 70, 91, 85, 95, 100, 110]
                    },
                    {
                        name: 'Cache Misses',
                        data: [10, 15, 12, 8, 10, 5, 8, 4, 6, 3, 5, 4]
                    }
                ],
                chart: {
                    type: 'area',
                    height: 350,
                    background: 'transparent',
                    toolbar: {
                        show: true,
                        tools: {
                            download: true,
                            selection: false,
                            zoom: false,
                            zoomin: false,
                            zoomout: false,
                            pan: false,
                            reset: false
                        }
                    }
                },
                colors: ['#10b981', '#ef4444'],
                dataLabels: {
                    enabled: false
                },
                stroke: {
                    curve: 'smooth',
                    width: 3
                },
                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 1,
                        opacityFrom: 0.7,
                        opacityTo: 0.2,
                    }
                },
                xaxis: {
                    categories: ['00:00', '02:00', '04:00', '06:00', '08:00', '10:00', '12:00', '14:00', '16:00', '18:00', '20:00', '22:00'],
                    labels: {
                        style: {
                            colors: '#ffffff90'
                        }
                    }
                },
                yaxis: {
                    labels: {
                        style: {
                            colors: '#ffffff90'
                        }
                    }
                },
                legend: {
                    labels: {
                        colors: '#ffffff'
                    }
                },
                grid: {
                    borderColor: '#ffffff20'
                },
                tooltip: {
                    theme: 'dark',
                    x: {
                        show: true
                    }
                }
            };

            const chart = new ApexCharts(document.querySelector('#cache-performance-chart'), options);
            chart.render();
        },

        async refreshStatus() {
            this.refreshing = true;
            try {
                const [statusRes, statsRes] = await Promise.all([
                    fetch('{{ route("admin.cache.status") }}'),
                    fetch('{{ route("admin.cache.stats") }}')
                ]);

                const statusData = await statusRes.json();
                const statsData = await statsRes.json();

                if (statusData.success) {
                    this.drivers = statusData.data;
                }
                if (statsData.success) {
                    this.stats = statsData.data;
                }

                this.showNotification('✅ รีเฟรชสถานะสำเร็จ', 'success');
            } catch (error) {
                this.showNotification('❌ เกิดข้อผิดพลาด: ' + error.message, 'error');
            } finally {
                this.refreshing = false;
            }
        },

        async testConnection(driver) {
            this.testing[driver] = true;
            try {
                const response = await fetch('{{ route("admin.cache.test") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ driver })
                });

                const data = await response.json();

                if (data.status) {
                    this.showNotification(data.message, 'success');
                    if (this.drivers[driver]) {
                        this.drivers[driver].status = true;
                        this.drivers[driver].message = data.message;
                    }
                } else {
                    this.showNotification(data.message, 'error');
                    if (this.drivers[driver]) {
                        this.drivers[driver].status = false;
                        this.drivers[driver].message = data.message;
                    }
                }
            } catch (error) {
                this.showNotification('❌ เกิดข้อผิดพลาด: ' + error.message, 'error');
            } finally {
                this.testing[driver] = false;
            }
        },

        async changeDriver(driver) {
            const driverName = this.drivers[driver].name;

            if (!confirm(`ต้องการเปลี่ยน Cache Driver เป็น ${driverName} หรือไม่?\n\n⚠️ ระบบจะล้างแคชเดิมและอัพเดท .env อัตโนมัติ`)) {
                return;
            }

            this.switching = true;
            try {
                const response = await fetch('{{ route("admin.cache.change-driver") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ driver })
                });

                const data = await response.json();

                if (data.success) {
                    this.showNotification('✅ ' + data.message, 'success');
                    setTimeout(() => window.location.reload(), 1500);
                } else {
                    this.showNotification('❌ ' + data.message, 'error');
                }
            } catch (error) {
                this.showNotification('❌ เกิดข้อผิดพลาด: ' + error.message, 'error');
            } finally {
                this.switching = false;
            }
        },

        async clearCache(type) {
            const messages = {
                config: 'Config Cache',
                route: 'Route Cache',
                view: 'View Cache',
                all: 'Cache ทั้งหมด'
            };

            if (type === 'all' && !confirm(`⚠️ ต้องการล้าง ${messages[type]} หรือไม่?`)) {
                return;
            }

            this.clearing = true;
            try {
                const response = await fetch('{{ route("admin.cache.clear-specific") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ type })
                });

                const data = await response.json();

                if (data.success) {
                    this.showNotification('✅ ' + data.message, 'success');
                    await this.refreshStatus();
                } else {
                    this.showNotification('❌ ' + data.message, 'error');
                }
            } catch (error) {
                this.showNotification('❌ เกิดข้อผิดพลาด: ' + error.message, 'error');
            } finally {
                this.clearing = false;
            }
        },

        async optimizeCache() {
            if (!confirm('🚀 ต้องการปรับแต่งแคชหรือไม่?\n\nระบบจะ cache config, routes และ views เพื่อเพิ่มความเร็ว')) {
                return;
            }

            this.optimizing = true;
            try {
                const response = await fetch('{{ route("admin.cache.optimize") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                const data = await response.json();

                if (data.success) {
                    this.showNotification('✅ ' + data.message, 'success');
                } else {
                    this.showNotification('❌ ' + data.message, 'error');
                }
            } catch (error) {
                this.showNotification('❌ เกิดข้อผิดพลาด: ' + error.message, 'error');
            } finally {
                this.optimizing = false;
            }
        },

        async showInstallGuide(driver) {
            try {
                const response = await fetch(`{{ route("admin.cache.guide") }}?driver=${driver}`);
                const data = await response.json();

                if (data.success) {
                    this.guideData = data.data;
                    this.showGuide = true;
                } else {
                    this.showNotification('❌ ไม่สามารถโหลดคู่มือได้', 'error');
                }
            } catch (error) {
                this.showNotification('❌ เกิดข้อผิดพลาด: ' + error.message, 'error');
            }
        },

        /**
         * Auto refresh สถิติทุก 30 วินาที
         */
        startAutoRefresh() {
            setInterval(async () => {
                try {
                    const response = await fetch('{{ route("admin.cache.stats") }}');
                    const result = await response.json();

                    if (result.success) {
                        const stats = result.data;
                        this.hitRate = Math.round((stats.hits / Math.max(stats.hits + stats.misses, 1)) * 100);
                        this.memoryUsage = stats.memory || 'N/A';
                    }
                } catch (error) {
                    // Silent fail for auto-refresh
                }
            }, 30000); // 30 seconds
        },

        showNotification(message, type = 'info') {
            if (window.showToast) {
                window.showToast(message, type);
            } else {
                alert(message);
            }
        }
    };
}
</script>
@endpush

@push('styles')
<style>
/**
 * Glass Fusion Effect - V3 Design
 */
.glass-fusion {
    background: rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
}

.glass-neu {
    background: rgba(255, 255, 255, 0.1);
}

[x-cloak] {
    display: none !important;
}
</style>
@endpush
@endsection
