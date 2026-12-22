{{-- โหราศาสตร์ไทย (เจ้าชนะ) — ตารางอ้างอิง + ทดสอบคำนวณ / พรีวิว Birth Chart --}}
@extends('layouts.admin-royal')

@section('title', 'โหราศาสตร์')

@section('content')
<x-royal.page-header title="โหราศาสตร์" icon="fa-star-and-crescent" sub="ตารางเจ้าชนะ ดาวเคราะห์ ภพ และทดสอบ Birth Chart">
    @if(Route::has('admin.fortune.dashboard'))
        <a href="{{ route('admin.fortune.dashboard') }}" class="tr-btn"><i class="fas fa-gauge-high" aria-hidden="true"></i> แดชบอร์ด</a>
    @endif
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="astrologySettings()">
    <x-royal.stats :items="[
        ['label' => 'ดาวเคราะห์', 'value' => count($planets), 'icon' => 'fa-circle-nodes'],
        ['label' => 'ภพ (เรือนชะตา)', 'value' => count($houses), 'icon' => 'fa-house-chimney-window'],
        ['label' => 'วันเจ้าชนะ', 'value' => count($chaochana), 'icon' => 'fa-shield-halved'],
    ]" />

    {{-- ส่วนทดสอบ + พรีวิว --}}
    <div class="grid lg:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="ทดสอบคำนวณดาว" icon="fa-calculator" class="min-w-0">
            <div class="space-y-3">
                <div>
                    <label class="tr-label" for="as-test-date">วันเกิด</label>
                    <input id="as-test-date" type="date" x-model="testDate" class="tr-input">
                </div>
                <button type="button" @click="testCalc()" :disabled="!testDate || testLoading" class="tr-btn tr-btn-primary tr-btn-block">
                    <span x-show="!testLoading"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> คำนวณ</span>
                    <span x-show="testLoading" x-cloak><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังคำนวณ...</span>
                </button>

                {{-- ผลลัพธ์การคำนวณ --}}
                <div x-show="testResult" x-cloak x-transition class="space-y-2 pt-3" style="border-top:1px solid var(--tr-line);">
                    <p><i class="fas fa-calendar-day" aria-hidden="true"></i> <span x-text="testResult?.birth_date"></span> — วัน<span x-text="testResult?.day_of_week"></span></p>
                    <p>
                        <i class="fas fa-star" aria-hidden="true"></i> ดาวเจ้าชนะ:
                        <span x-text="testResult?.ruling_planet?.symbol"></span>
                        <b x-text="testResult?.ruling_planet?.name"></b>
                        (<span x-text="testResult?.ruling_planet?.element"></span>)
                    </p>
                    <p><i class="fas fa-palette" aria-hidden="true"></i> สีมงคล: <span x-text="testResult?.lucky_color"></span></p>
                    <div class="flex flex-wrap items-center gap-1">
                        <span><i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> ดาวมิตร:</span>
                        <template x-for="f in (testResult?.friends || [])" :key="f"><span class="tr-pill is-success" x-text="f"></span></template>
                    </div>
                    <div class="flex flex-wrap items-center gap-1">
                        <span><i class="fas fa-circle-xmark text-tr-danger" aria-hidden="true"></i> ดาวศัตรู:</span>
                        <template x-for="e in (testResult?.enemies || [])" :key="e"><span class="tr-pill is-danger" x-text="e"></span></template>
                    </div>

                    {{-- ตำแหน่งดาวในภพ --}}
                    <template x-if="testResult?.planet_positions?.length > 0">
                        <div>
                            <p class="font-semibold mb-2"><i class="fas fa-landmark-dome" aria-hidden="true"></i> ตำแหน่งดาวในภพ:</p>
                            <div class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                                <template x-for="pos in testResult.planet_positions" :key="pos.house_number">
                                    <div class="rounded-lg p-2 text-center" style="border:1px solid var(--tr-line);">
                                        <div class="tr-hint" x-text="pos.house_name"></div>
                                        <template x-if="pos.planets.length > 0">
                                            <div>
                                                <template x-for="pl in pos.planets" :key="pl.key">
                                                    {{-- สีประจำดาว (ข้อมูลโหราศาสตร์จริง) --}}
                                                    <span :style="'color:' + pl.color" x-text="pl.symbol" :title="pl.name"></span>
                                                </template>
                                                <div class="tr-hint">
                                                    <template x-for="pl in pos.planets" :key="pl.key + '_name'">
                                                        <span class="inline-block mr-1" x-text="pl.name"></span>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="pos.planets.length === 0"><div class="tr-hint">—</div></template>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="พรีวิว Birth Chart" icon="fa-image" class="min-w-0">
            <div class="space-y-3">
                <div>
                    <label class="tr-label" for="as-chart-name">ชื่อ</label>
                    <input id="as-chart-name" type="text" x-model="chartName" placeholder="ชื่อตัวอย่าง" class="tr-input">
                </div>
                <div>
                    <label class="tr-label" for="as-chart-date">วันเกิด</label>
                    <input id="as-chart-date" type="date" x-model="chartDate" class="tr-input">
                </div>
                <div>
                    <label class="tr-label" for="as-chart-gender">เพศ</label>
                    <select id="as-chart-gender" x-model="chartGender" class="tr-select">
                        <option value="">ไม่ระบุ</option>
                        <option value="male">ชาย</option>
                        <option value="female">หญิง</option>
                    </select>
                </div>
                <button type="button" @click="previewChart()" :disabled="!chartName || !chartDate || chartLoading" class="tr-btn tr-btn-primary tr-btn-block">
                    <span x-show="!chartLoading"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> สร้าง Birth Chart</span>
                    <span x-show="chartLoading" x-cloak><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังสร้าง...</span>
                </button>

                {{-- พรีวิวภาพ Chart --}}
                <div x-show="chartUrl" x-cloak x-transition>
                    <img :src="chartUrl" alt="Birth Chart Preview" class="max-w-full mx-auto rounded-lg">
                    <p class="tr-help text-center">ภาพ Birth Chart ที่จะส่งให้ผู้ใช้ก่อนคำทำนาย</p>
                </div>
                {{-- ข้อความข้อผิดพลาด --}}
                <div x-show="chartError" x-cloak x-transition class="tr-alert is-danger">
                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <span x-text="chartError"></span>
                </div>
            </div>
        </x-royal.card>
    </div>

    {{-- ตารางอ้างอิง แบ่งแท็บ --}}
    <section class="tr-card" x-data="{ tab: 'chaochana' }">
        <div class="tr-tabs" role="tablist" aria-label="ตารางอ้างอิงโหราศาสตร์">
            @foreach(['chaochana' => ['fa-shield-halved', 'ตารางเจ้าชนะ'], 'planets' => ['fa-circle-nodes', 'ดาวเคราะห์ 9 ดวง'], 'houses' => ['fa-house-chimney-window', 'ภพ 12 ภพ']] as $key => [$icon, $label])
                <button type="button" role="tab" class="tr-tab" :aria-selected="tab === '{{ $key }}' ? 'true' : 'false'" @click="tab = '{{ $key }}'"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</button>
            @endforeach
        </div>

        {{-- ตารางเจ้าชนะ (ดาวมิตร / ดาวศัตรู) --}}
        <div x-show="tab === 'chaochana'" class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>วัน</th><th>ดาวเจ้าชนะ</th><th>ธาตุ</th><th>สีมงคล</th><th>ดาวมิตร</th><th>ดาวศัตรู</th></tr></thead>
                <tbody>
                    @foreach($chaochana as $dayNum => $data)
                        @php
                            $rulingPlanet = $planets[$data['planet']] ?? null;
                        @endphp
                        <tr>
                            <td data-label="วัน"><b>วัน{{ $dayNames[$dayNum] ?? '?' }}</b></td>
                            <td data-label="ดาวเจ้าชนะ">
                                @if($rulingPlanet)
                                    <span aria-hidden="true">{{ $rulingPlanet['symbol'] }}</span> {{ $rulingPlanet['name'] }}
                                @endif
                            </td>
                            <td data-label="ธาตุ">{{ $data['element'] ?? '-' }}</td>
                            <td data-label="สีมงคล">{{ $data['lucky_color'] ?? '-' }}</td>
                            <td data-label="ดาวมิตร">
                                <span class="inline-flex flex-wrap gap-1">
                                    @foreach(($data['friends'] ?? []) as $friend)
                                        @php $fp = $planets[$friend] ?? null; @endphp
                                        @if($fp)<span class="tr-pill is-success"><span aria-hidden="true">{{ $fp['symbol'] }}</span> {{ $fp['name'] }}</span>@endif
                                    @endforeach
                                </span>
                            </td>
                            <td data-label="ดาวศัตรู">
                                <span class="inline-flex flex-wrap gap-1">
                                    @foreach(($data['enemies'] ?? []) as $enemy)
                                        @php $ep = $planets[$enemy] ?? null; @endphp
                                        @if($ep)<span class="tr-pill is-danger"><span aria-hidden="true">{{ $ep['symbol'] }}</span> {{ $ep['name'] }}</span>@endif
                                    @endforeach
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- ดาวเคราะห์ 9 ดวง --}}
        <div x-show="tab === 'planets'" x-cloak class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>สัญลักษณ์</th><th>ชื่อ</th><th>วัน</th><th>สี</th><th>รหัส</th></tr></thead>
                <tbody>
                    @foreach($planets as $key => $planet)
                        <tr>
                            <td data-label="สัญลักษณ์"><span style="font-size:1.25rem;">{{ $planet['symbol'] }}</span></td>
                            <td data-label="ชื่อ"><b>{{ $planet['name'] }}</b></td>
                            <td data-label="วัน">
                                @if(isset($planet['day']))
                                    {{ $dayNames[$planet['day']] ?? '-' }}
                                @else
                                    -
                                @endif
                            </td>
                            {{-- สีประจำดาว (ข้อมูลโหราศาสตร์จริง) --}}
                            <td data-label="สี"><span class="inline-block w-5 h-5 rounded-full align-middle" style="background:{{ $planet['color'] }}; border:1px solid var(--tr-border);" title="{{ $planet['color'] }}"></span></td>
                            <td data-label="รหัส"><span class="tr-code">{{ $key }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- ภพ 12 ภพ (เรือนชะตา) --}}
        <div x-show="tab === 'houses'" x-cloak class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th class="num">ภพที่</th><th>ชื่อภพ</th><th>ความหมาย</th></tr></thead>
                <tbody>
                    @foreach($houses as $key => $house)
                        <tr>
                            <td class="num" data-label="ภพที่">{{ $key }}</td>
                            <td data-label="ชื่อภพ"><b>{{ $house['name'] }}</b></td>
                            <td data-label="ความหมาย">{{ $house['meaning'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection

{{-- scripts stack: Alpine component + AJAX (test-calculation / preview-chart) คง endpoint/payload เดิม --}}
@push('scripts')
<script>
function astrologySettings() {
    return {
        // ทดสอบคำนวณดาว
        testDate: '',
        testLoading: false,
        testResult: null,

        // พรีวิว birth chart
        chartName: 'ทดสอบ',
        chartDate: '',
        chartGender: '',
        chartLoading: false,
        chartUrl: null,
        chartError: null,

        async testCalc() {
            if (!this.testDate) return;
            this.testLoading = true;
            this.testResult = null;
            try {
                const res = await fetch('{{ route("admin.fortune.astrology.test-calculation") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                    },
                    body: JSON.stringify({ birth_date: this.testDate }),
                });
                const data = await res.json();
                if (data.success) {
                    this.testResult = data;
                } else {
                    this.$dispatch('notify', { type: 'error', message: data.error || 'เกิดข้อผิดพลาด' });
                }
            } catch (e) {
                this.$dispatch('notify', { type: 'error', message: 'ไม่สามารถเชื่อมต่อได้: ' + e.message });
            } finally {
                this.testLoading = false;
            }
        },

        async previewChart() {
            if (!this.chartName || !this.chartDate) return;
            this.chartLoading = true;
            this.chartUrl = null;
            this.chartError = null;
            try {
                const res = await fetch('{{ route("admin.fortune.astrology.preview-chart") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                    },
                    body: JSON.stringify({
                        birth_date: this.chartDate,
                        name: this.chartName,
                        gender: this.chartGender || null,
                    }),
                });
                const data = await res.json();
                if (data.success) {
                    this.chartUrl = data.chart_url;
                } else {
                    this.chartError = data.error || 'ไม่สามารถสร้าง chart ได้';
                }
            } catch (e) {
                this.chartError = 'ไม่สามารถเชื่อมต่อได้: ' + e.message;
            } finally {
                this.chartLoading = false;
            }
        },
    };
}
</script>
@endpush
