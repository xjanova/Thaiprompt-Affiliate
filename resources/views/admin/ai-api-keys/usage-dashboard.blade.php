@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<div x-data="aiUsageDashboard()">

    <x-royal.page-header :title="$pageTitle" icon="fa-chart-line" sub="การใช้ AI ของระบบดูดวง — token / requests / failed ตามจริงต่อคีย์" :back="route('admin.ai-api-keys.index')" />

    <div class="space-y-4 md:space-y-5">

    {{-- ===== ตัวกรอง ===== --}}
    <x-royal.card title="ตัวกรอง" icon="fa-filter">
        {{-- วันที่ + quick range --}}
        <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3.5">
            <div>
                <label class="tr-label">วันที่เริ่ม</label>
                <input type="date" x-model="start" class="tr-input">
            </div>
            <div>
                <label class="tr-label">วันที่สิ้นสุด</label>
                <input type="date" x-model="end" class="tr-input">
            </div>
            <div class="sm:col-span-2 min-w-0">
                <label class="tr-label">ช่วงเวลาด่วน</label>
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="setRange(1)" class="tr-btn tr-btn-sm">วันนี้</button>
                    <button type="button" @click="setRange(7)" class="tr-btn tr-btn-sm">7 วัน</button>
                    <button type="button" @click="setRange(30)" class="tr-btn tr-btn-sm">30 วัน</button>
                    <button type="button" @click="setRange(90)" class="tr-btn tr-btn-sm">90 วัน</button>
                </div>
            </div>
        </div>

        {{-- Provider + Purpose dropdowns (2026-05-19) --}}
        @php
            $uniqueProviders = collect($allKeys)->pluck('provider')->unique()->filter()->sort()->values();
            $uniquePurposes = collect($allKeys)->pluck('purpose')->map(fn ($p) => $p ?: 'null')->unique()->sort()->values();
        @endphp
        <div class="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(240px,1fr))] gap-3.5">
            <div>
                <label class="tr-label">
                    Provider
                </label>
                <select class="tr-select" x-model="filterProvider" @change="applyKeyFilters()">
                        <option value="">— ทุก provider —</option>
                        @foreach ($uniqueProviders as $p)
                            <option value="{{ $p }}">{{ $p }}</option>
                        @endforeach
                    </select>
            </div>
            <div>
                <label class="tr-label">
                    Purpose (จุดประสงค์การใช้)
                </label>
                <select class="tr-select" x-model="filterPurpose" @change="applyKeyFilters()">
                        <option value="">— ทุก purpose —</option>
                        @foreach ($uniquePurposes as $p)
                            <option value="{{ $p }}">{{ $p === 'null' ? '(ไม่กำหนด)' : $p }}</option>
                        @endforeach
                    </select>
            </div>
        </div>

        {{-- Keys filter --}}
        <div class="mt-4">
            <div class="flex items-center justify-between gap-2.5 mb-2">
                <label class="text-xs font-semibold text-tr-muted">
                    เลือกคีย์ที่จะแสดง (ไม่เลือก = ทั้งหมดที่ผ่านฟิลเตอร์)
                </label>
                <div class="flex gap-2">
                    <button type="button" @click="selectAllVisibleKeys()" class="tr-btn tr-btn-sm">เลือกทั้งหมดที่เห็น</button>
                    <button type="button" @click="clearKeys()" class="tr-btn tr-btn-sm">ล้าง</button>
                </div>
            </div>
            <div class="border border-tr-border bg-tr-sunken grid grid-cols-[repeat(auto-fit,minmax(240px,1fr))] gap-2.5 max-h-[264px] overflow-y-auto p-3 rounded-xl">
                @foreach ($allKeys as $key)
                    <label
                        x-show="keyMatchesFilter('{{ $key->provider }}', '{{ $key->purpose ?: 'null' }}')"
                        data-key-id="{{ $key->id }}"
                        data-provider="{{ $key->provider }}"
                        data-purpose="{{ $key->purpose ?: 'null' }}"
                        class="border border-tr-border bg-tr-sunken hover:border-tr-gold-line flex items-center gap-2.5 py-2.5 px-3 rounded-xl cursor-pointer">
                        <input class="tr-check flex-none" type="checkbox" :value="{{ $key->id }}" x-model="selectedKeyIds">
                        <span class="text-sm text-tr-ink min-w-0">
                            <span class="font-bold">{{ $key->provider }}</span>/{{ $key->name }}
                            @if ($key->model)
                                <span class="text-xs text-tr-muted block">{{ $key->model }}</span>
                            @endif
                            @if ($key->purpose && $key->purpose !== 'any')
                                <span class="tr-pill text-xs py-0 px-1.5">{{ $key->purpose }}</span>
                            @elseif ($key->purpose === 'any')
                                {{-- (2026-05-23) purpose='any' ถูก deprecate — Pool จะไม่ pick key นี้ --}}
                                <span class="tr-pill text-xs py-0 px-1.5 bg-tr-danger-soft text-tr-danger" title="purpose='any' ถูกห้ามใช้แล้ว — เปลี่ยนเป็น specific purpose">any (deprecated)</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
            <div class="text-xs text-tr-muted mt-2">
                แสดง: <span x-text="visibleKeyCount()"></span> คีย์ / ทั้งหมด {{ count($allKeys) }}
                — เลือก: <span x-text="selectedKeyIds.length"></span> คีย์
            </div>
        </div>

        {{-- ปุ่มโหลด + ช่วงวันที่ที่ดึงจริง --}}
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <button type="button" @click="fetchData()" :disabled="loading" class="tr-btn tr-btn-primary inline-flex items-center gap-2"
                   >
                <i class="fas fa-rotate" :class="{ 'fa-spin': loading }"></i>
                <span x-text="loading ? 'กำลังโหลด...' : 'โหลดข้อมูล'"></span>
            </button>
            <span class="tr-hint" x-show="summary">
                ช่วง: <span x-text="summary?.date_range?.start"></span> ถึง <span x-text="summary?.date_range?.end"></span>
                (<span x-text="summary?.date_range?.days"></span> วัน)
            </span>
        </div>
    </x-royal.card>

    {{-- ===== สรุป ===== --}}
    <div class="tr-card tr-stats" x-show="summary" x-cloak>
        <div class="tr-stat">
            <i class="fas fa-coins" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">Tokens ทั้งหมด (input + output)</span>
                <span class="tr-stat-v"><b><span x-text="formatNumber(summary?.total_tokens || 0)"></span></b></span>
            </span>
        </div>
        <div class="tr-stat is-info">
            <i class="fas fa-paper-plane" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">Requests ทั้งหมด</span>
                <span class="tr-stat-v"><b><span x-text="formatNumber(summary?.total_requests || 0)"></span></b></span>
            </span>
        </div>
        <div class="tr-stat is-success">
            <i class="fas fa-circle-check" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">อัตราสำเร็จ</span>
                <span class="tr-stat-v"><b><span x-text="summary?.success_rate ?? 100"></span>%</b></span>
            </span>
        </div>
        <div class="tr-stat is-danger">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">Requests ล้มเหลว</span>
                <span class="tr-stat-v"><b><span x-text="formatNumber(summary?.failed_count || 0)"></span></b></span>
            </span>
        </div>
        <div class="tr-stat is-warning" title="ประมาณจาก input/output tokens × ราคาทางการของโมเดล (ไม่รวมส่วนลด cache / batch)">
            <i class="fas fa-sack-dollar" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">ค่าใช้จ่ายโดยประมาณ (USD)</span>
                <span class="tr-stat-v"><b>≈ $<span x-text="formatUsd(summary?.total_cost_usd || 0)"></span></b><span class="tr-hint" x-show="summary?.cost_partial">+ บางโมเดลไม่ทราบราคา (ยอดจริงสูงกว่า)</span></span>
            </span>
        </div>
    </div>

    {{-- ===== กราฟ Token รายวัน ===== --}}
    <x-royal.card title="Token Usage รายวัน" icon="fa-chart-area">
        <x-slot:actions>
            <button type="button" @click="fetchData()" :disabled="loading" class="tr-btn tr-btn-sm"><i class="fas fa-rotate" :class="{ 'fa-spin': loading }" aria-hidden="true"></i> <span x-text="loading ? 'กำลังโหลด...' : 'รีเฟรชกราฟ'"></span></button>
        </x-slot:actions>
        {{-- กรอบ canvas: inset พื้นเรียบ, canvas เต็มกว้าง --}}
        <div class="border border-tr-border bg-tr-sunken relative h-[400px] p-3 rounded-xl">
            <canvas id="usageChart"></canvas>
            <div class="absolute inset-0 pointer-events-none flex items-center justify-center text-center py-0 px-4 text-tr-muted" x-show="!chartReady">
                <div class="pointer-events-auto">
                    <span x-show="loading">กำลังโหลด...</span>
                    <span x-show="!loading && !chartReady && !chartError">กดปุ่ม "โหลดข้อมูล" เพื่อแสดงกราฟ</span>
                    <span class="text-tr-danger" x-show="!loading && !chartReady && chartError" x-text="chartError"></span>
                    <div class="mt-2.5" x-show="!loading && !chartReady && chartError">
                        <button type="button" @click="fetchData()" class="tr-btn tr-btn-sm tr-btn-primary">ลองใหม่</button>
                    </div>
                </div>
            </div>
        </div>
        {{-- (2026-05-19) Diagnostic strip — แสดง state ของ render เพื่อ debug --}}
        <div class="mt-2 text-xs text-tr-muted font-mono" x-show="renderDiag && !chartReady">
            <span x-text="renderDiag"></span>
        </div>
    </x-royal.card>

    {{-- ===== แยกตามคีย์ ===== --}}
    <section class="tr-card" x-show="breakdown && breakdown.length > 0" x-cloak>
        <div class="tr-card-h pb-3"><i class="fas fa-table-list" aria-hidden="true"></i><h2>แยกตามคีย์ <span class="tr-hint">เรียงจากใช้มากสุด</span></h2></div>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>คีย์</th>
                        <th>Model</th>
                        <th>Purpose</th>
                        <th class="num">Total Tokens</th>
                        <th class="num">Input</th>
                        <th class="num">Output</th>
                        <th class="num">Requests</th>
                        <th class="num">Failed</th>
                        <th class="num" title="input/output tokens × ราคาโมเดล (USD)">ค่าใช้จ่าย (USD)</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="row in breakdown" :key="row.key_id + '|' + row.model">
                        <tr>
                            <td class="text-sm font-semibold text-tr-ink" data-label="คีย์" x-text="row.name"></td>
                            <td class="text-sm text-tr-muted" data-label="Model" x-text="row.model"></td>
                            <td class="text-sm" data-label="Purpose">
                                <span class="tr-pill" x-text="row.purpose"></span>
                            </td>
                            <td class="num" data-label="Total Tokens" x-text="formatNumber(row.total_tokens)"></td>
                            <td class="num" data-label="Input" x-text="formatNumber(row.input_tokens)"></td>
                            <td class="num" data-label="Output" x-text="formatNumber(row.output_tokens)"></td>
                            <td class="num" data-label="Requests" x-text="formatNumber(row.requests)"></td>
                            <td class="num" data-label="Failed" :class="row.failed > 0 ? 'text-tr-danger' : 'text-tr-muted'" x-text="formatNumber(row.failed)"></td>
                            {{-- null = โมเดลนี้ไม่อยู่ในตารางราคา --}}
                            <td class="num" data-label="ค่าใช้จ่าย (USD)"
                                x-text="row.cost_usd === null ? 'ไม่ทราบราคา' : '$' + formatUsd(row.cost_usd)"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </section>
    </div>
</div>

@push('scripts')
{{-- Chart.js CDN --}}
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
function aiUsageDashboard() {
    // สีเส้นกราฟอ่านจากตัวแปรธีม
    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    const palette = () => ['--tr-chart', '--tr-gold-line', '--tr-success', '--tr-danger', '--tr-info', '--tr-warning'].map(css);
    const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

    return {
        loading: false,
        chartReady: false,
        chartError: '',
        chart: null,
        start: '',
        end: '',
        selectedKeyIds: [],
        // (2026-05-19) Filter ตาม provider + purpose
        filterProvider: '',
        filterPurpose: '',
        summary: null,
        breakdown: [],
        // (2026-05-19) Re-entrance guard + diagnostics — กัน "เห็นบ้างไม่เห็นบ้าง"
        _rendering: false,
        _fetching: false,
        renderDiag: '',

        init() {
            // ค่าเริ่มต้น: 7 วันย้อนหลัง
            const today = new Date();
            const sevenAgo = new Date();
            sevenAgo.setDate(today.getDate() - 6);
            this.end = ymd(today);
            this.start = ymd(sevenAgo);

            // load ครั้งแรก
            this.fetchData();
        },

        setRange(days) {
            const today = new Date();
            const start = new Date();
            start.setDate(today.getDate() - (days - 1));
            this.end = ymd(today);
            this.start = ymd(start);
            this.fetchData();
        },

        // (2026-05-19) เช็คว่า key ตรงกับ filter ที่เลือกหรือไม่
        keyMatchesFilter(provider, purpose) {
            if (this.filterProvider && this.filterProvider !== provider) return false;
            if (this.filterPurpose && this.filterPurpose !== purpose) return false;
            return true;
        },

        // (2026-05-19) ตอนเปลี่ยน filter — ลบ key ที่เลือกอยู่ออกถ้าไม่ match แล้ว
        applyKeyFilters() {
            const visibleKeyIds = this.getVisibleKeyIds();
            this.selectedKeyIds = this.selectedKeyIds.filter(id => visibleKeyIds.includes(id));
        },

        // ดึง key IDs ของ checkbox ที่ visible ตาม filter
        getVisibleKeyIds() {
            const labels = document.querySelectorAll('label[data-key-id]');
            const visible = [];
            labels.forEach(lbl => {
                const p = lbl.dataset.provider;
                const pp = lbl.dataset.purpose;
                if (this.keyMatchesFilter(p, pp)) {
                    visible.push(parseInt(lbl.dataset.keyId));
                }
            });
            return visible;
        },

        visibleKeyCount() {
            return this.getVisibleKeyIds().length;
        },

        // เลือกทั้งหมด เฉพาะที่ visible (รองรับ filter)
        selectAllVisibleKeys() {
            this.selectedKeyIds = this.getVisibleKeyIds();
        },

        clearKeys() {
            this.selectedKeyIds = [];
        },

        async fetchData() {
            // (2026-05-19) Re-entrance guard — ถ้า fetch อยู่แล้ว ข้าม
            if (this._fetching) {
                this.renderDiag = `[skip] fetch กำลังทำงานอยู่`;
                return;
            }
            this._fetching = true;
            this.loading = true;
            this.chartError = '';
            try {
                const params = new URLSearchParams();
                params.append('start', this.start);
                params.append('end', this.end);

                // (2026-05-19) ถ้า user ตั้ง filter (provider/purpose) แต่ยังไม่กดเลือก
                //   → ใช้ visible keys ทั้งหมดที่ผ่าน filter
                //   ไม่มี filter + ไม่เลือก = ทั้งหมด (เดิม)
                let keyIds = this.selectedKeyIds;
                if (keyIds.length === 0 && (this.filterProvider || this.filterPurpose)) {
                    keyIds = this.getVisibleKeyIds();
                }
                keyIds.forEach(id => params.append('key_ids[]', id));

                const url = `{{ route('admin.ai-api-keys.usage-dashboard.data') }}?${params.toString()}`;
                const resp = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await resp.json();

                if (!data.success) {
                    this.chartError = 'API ตอบกลับ success=false';
                    return;
                }

                this.summary = data.summary;
                this.breakdown = data.breakdown;
                await this.renderChart(data.chart);
            } catch (e) {
                console.error('fetchData error', e);
                this.chartError = 'โหลดข้อมูลล้มเหลว: ' + e.message;
            } finally {
                this.loading = false;
                this._fetching = false;
            }
        },

        // (2026-05-19 v2) Wait for Chart.js — เพิ่ม timeout เป็น 15s (CDN ช้าบ่อยกว่า 5s)
        //   ถ้า AdBlock บล็อค → 15s ก็ไม่ช่วย แต่ user มีเวลาเห็น diag
        async waitForChartJs(timeoutMs = 15000) {
            if (typeof window.Chart !== 'undefined') return true;
            const start = Date.now();
            while (Date.now() - start < timeoutMs) {
                await new Promise(r => setTimeout(r, 100));
                if (typeof window.Chart !== 'undefined') return true;
            }
            return false;
        },

        // (2026-05-19) Wait for canvas to have non-zero dimensions
        //   Chart.js v4 ถ้า canvas width/height = 0 จะวาดเปล่า — กราฟไม่ขึ้น
        //   เกิดตอน parent layout ยังไม่ stable (CSS เพิ่งโหลด, transition active)
        async waitForCanvasLayout(canvas, timeoutMs = 3000) {
            const start = Date.now();
            while (Date.now() - start < timeoutMs) {
                const rect = canvas.getBoundingClientRect();
                if (rect.width > 0 && rect.height > 0) return true;
                await new Promise(r => setTimeout(r, 100));
            }
            return false;
        },

        // (V4) ทาสีทองนวลให้ dataset ทุกเส้น — re-skin เฉพาะสี ไม่แตะ label/data จาก server
        applyGoldPalette(datasets) {
            if (!Array.isArray(datasets)) return datasets;
            const colors = palette();
            datasets.forEach((ds, i) => {
                const color = colors[i % colors.length];
                ds.borderColor = color;
                ds.backgroundColor = color + '22'; // โปร่งใสเล็กน้อยสำหรับ fill/จุด
                ds.pointBackgroundColor = color;
                ds.tension = ds.tension ?? 0.3;
            });
            return datasets;
        },

        async renderChart(chartData) {
            // (2026-05-19) Re-entrance guard
            if (this._rendering) {
                this.renderDiag = `[skip] render กำลังทำงานอยู่`;
                return;
            }
            this._rendering = true;

            try {
                const ctx = document.getElementById('usageChart');
                if (!ctx) {
                    this.chartError = 'ไม่พบ canvas element (DOM ไม่พร้อม)';
                    this.renderDiag = '[fail] canvas not found';
                    return;
                }

                // 1) กัน race: รอ Chart.js ให้พร้อมก่อน (15s)
                this.renderDiag = '[step 1/4] รอ Chart.js โหลด...';
                const ready = await this.waitForChartJs();
                if (!ready) {
                    this.chartError = 'Chart.js โหลดไม่สำเร็จใน 15 วินาที (อาจถูก AdBlocker บล็อค) — refresh หน้า / ปิด AdBlocker';
                    this.renderDiag = '[fail] Chart.js timeout';
                    return;
                }

                // 2) รอ canvas ให้มีขนาด (กัน width=0 เพราะ layout ยังไม่ stable)
                this.renderDiag = '[step 2/4] รอ canvas layout...';
                const layoutOk = await this.waitForCanvasLayout(ctx);
                if (!layoutOk) {
                    this.chartError = 'Canvas ไม่มีขนาด (layout ผิดปกติ) — refresh หน้าใหม่';
                    this.renderDiag = '[fail] canvas dimensions = 0';
                    return;
                }

                // 3) กันข้อมูลเปล่า
                const hasData = chartData?.datasets?.some(ds => ds.data?.some(v => v > 0));
                if (!hasData) {
                    this.chartError = 'ไม่มีข้อมูล token usage ในช่วงเวลาที่เลือก';
                    this.renderDiag = '[done] empty data';
                    if (this.chart) { try { this.chart.destroy(); } catch (e) {} this.chart = null; }
                    const stale = window.Chart?.getChart?.(ctx);
                    if (stale) { try { stale.destroy(); } catch (e) {} }
                    return;
                }

                // (V4) ทาสีทองนวลให้ทุกเส้นก่อนวาด
                this.applyGoldPalette(chartData.datasets);

                // 4) Destroy chart เก่า — รวม "stale instance" ที่ Chart.js attach กับ canvas
                //    เคสที่ทำให้ "เห็นบ้างไม่เห็นบ้าง": new Chart() throws ถ้า canvas ถูกใช้แล้ว
                this.renderDiag = '[step 3/4] cleanup chart เก่า...';
                if (this.chart) { try { this.chart.destroy(); } catch (e) {} this.chart = null; }
                const stale = window.Chart.getChart?.(ctx);
                if (stale) { try { stale.destroy(); } catch (e) {} }

                // สีเส้น grid + ตัวอักษรตามธีม (สว่าง/มืด)
                const gridColor = css('--tr-line');
                const textColor = css('--tr-muted');

                this.renderDiag = '[step 4/4] วาดกราฟ...';

            try {
                this.chart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: chartData.labels,
                        datasets: chartData.datasets,
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { color: textColor, padding: 15, font: { size: 11 } },
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.y.toLocaleString()} tokens`,
                                },
                            },
                        },
                        scales: {
                            x: {
                                grid: { color: gridColor },
                                ticks: { color: textColor },
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: gridColor },
                                ticks: {
                                    color: textColor,
                                    callback: (value) => value.toLocaleString(),
                                },
                                title: {
                                    display: true,
                                    text: 'Tokens',
                                    color: textColor,
                                },
                            },
                        },
                    },
                });
                this.chartReady = true;
                this.renderDiag = `[done] วาดกราฟสำเร็จ (${chartData.datasets?.length || 0} datasets)`;
            } catch (e) {
                console.error('Chart render error:', e);
                this.chartError = 'สร้างกราฟล้มเหลว: ' + e.message;
                this.renderDiag = `[fail] new Chart error: ${e.message}`;
            }
            } finally {
                this._rendering = false;
            }
        },

        formatNumber(n) {
            return Number(n || 0).toLocaleString();
        },

        // USD — ยอดเล็กกว่า $1 แสดง 4 ตำแหน่ง (ค่าใช้จ่ายต่อคีย์มักเป็นเศษเซนต์)
        formatUsd(n) {
            const v = Number(n || 0);
            return v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: v < 1 ? 4 : 2 });
        },
    };
}
</script>
@endpush
@endsection
