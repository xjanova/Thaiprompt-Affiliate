{{-- สถิติระบบดูดวงสาธารณะ — โครง "รายงาน" --}}
@extends('layouts.admin-royal')

@section('title', 'สถิติผู้เข้าดูดวง')

@section('content')
@php
    // ป้ายชื่อประเภทเลขศาสตร์
    $typeLabels = [
        'name' => 'วิเคราะห์ชื่อ',
        'phone' => 'วิเคราะห์เบอร์โทร',
        'license_plate' => 'ทะเบียนรถ',
        'id_card' => 'เลขบัตรประชาชน',
        'birthday' => 'วันเกิด',
    ];
    // ค่าสูงสุดของสัญลักษณ์ฝัน เพื่อทำแถบสัดส่วน
    $maxSymbolCount = $topDreamSymbols->max('search_count') ?: 1;
    $initialChart = $chartData;
@endphp

<x-royal.page-header title="สถิติผู้เข้าดูดวง" icon="fa-chart-line" sub="ภาพรวมการใช้ดวงรายวัน ทำนายฝัน และเลขศาสตร์บนหน้าเว็บ" />

<div class="space-y-4 md:space-y-5" x-data="horoscopeAnalytics()">
    <x-royal.stats :items="[
        ['label' => 'ดวงวันเกิดวันนี้', 'value' => $dailyStats['ready_today'].'/'.$dailyStats['expected_today'], 'icon' => 'fa-sun', 'tone' => $dailyStats['ready_today'] >= $dailyStats['expected_today'] ? 'success' : 'warning', 'href' => route('admin.fortune.horoscope-public.daily.index')],
        ['label' => 'ทำนายฝันวันนี้', 'value' => number_format($dreamStats['today_readings']), 'icon' => 'fa-cloud-moon'],
        ['label' => 'เลขศาสตร์วันนี้', 'value' => number_format($numerologyStats['today_readings']), 'icon' => 'fa-hashtag'],
        ['label' => 'ยอดเข้าชมรวม', 'value' => number_format($dailyStats['total_views'] + $dreamStats['total_views'] + $numerologyStats['total_views']), 'icon' => 'fa-eye'],
    ]" />

    <div class="tr-report">
        <x-royal.card title="การใช้งานรายวัน" icon="fa-chart-column" class="min-w-0">
            <x-slot:actions>
                <button type="button" class="tr-btn tr-btn-sm" @click="loadChart(7)" :class="chartDays === 7 && 'tr-btn-primary'">7 วัน</button>
                <button type="button" class="tr-btn tr-btn-sm" @click="loadChart(30)" :class="chartDays === 30 && 'tr-btn-primary'">30 วัน</button>
            </x-slot:actions>
            <div class="flex flex-wrap gap-4 text-xs text-tr-muted mb-3">
                <span class="inline-flex items-center gap-2"><i class="inline-block w-3 h-3 rounded-sm" style="background:var(--tr-chart)" aria-hidden="true"></i> ทำนายฝัน</span>
                <span class="inline-flex items-center gap-2"><i class="inline-block w-3 h-3 rounded-sm" style="background:var(--tr-gold-line)" aria-hidden="true"></i> เลขศาสตร์</span>
                <span class="inline-flex items-center gap-2"><i class="inline-block w-3 h-3 rounded-sm" style="background:var(--tr-success)" aria-hidden="true"></i> ดวงรายวัน (เข้าชม)</span>
            </div>
            <div class="overflow-x-auto">
                <div class="flex items-stretch gap-1" style="height:240px; min-width:520px;">
                    <template x-for="(col, i) in columns" :key="i">
                        <div class="flex-1 min-w-0 flex flex-col">
                            <div class="flex-1 flex items-end justify-center gap-px border-b border-tr-border">
                                <i class="block rounded-t" style="width:28%;background:var(--tr-chart)" :style="{height: col.h0 + '%'}" :title="col.label + ' ทำนายฝัน: ' + col.v0"></i>
                                <i class="block rounded-t" style="width:28%;background:var(--tr-gold-line)" :style="{height: col.h1 + '%'}" :title="col.label + ' เลขศาสตร์: ' + col.v1"></i>
                                <i class="block rounded-t" style="width:28%;background:var(--tr-success)" :style="{height: col.h2 + '%'}" :title="col.label + ' ดวงรายวัน: ' + col.v2"></i>
                            </div>
                            <span class="block text-center text-[11px] text-tr-muted whitespace-nowrap overflow-hidden" x-text="chartDays > 10 && i % 5 ? '' : col.label"></span>
                        </div>
                    </template>
                </div>
            </div>
            <p x-show="columns.length === 0" class="tr-hint text-center mt-3">ยังไม่มีข้อมูลกราฟ</p>
        </x-royal.card>

        <x-royal.card title="สรุปสะสม" icon="fa-layer-group">
            <dl class="tr-dl">
                <div><dt>ดวงรายวันทั้งหมด</dt><dd class="tr-num">{{ number_format($dailyStats['total_predictions']) }}</dd></div>
                <div><dt>ดวงรายวัน เข้าชม</dt><dd class="tr-num">{{ number_format($dailyStats['total_views']) }}</dd></div>
                <div><dt>ทำนายฝันทั้งหมด</dt><dd class="tr-num">{{ number_format($dreamStats['total_readings']) }}</dd></div>
                <div><dt>ทำนายฝันสัปดาห์นี้</dt><dd class="tr-num">{{ number_format($dreamStats['week_readings']) }}</dd></div>
                <div><dt>ทำนายฝัน เข้าชม</dt><dd class="tr-num">{{ number_format($dreamStats['total_views']) }}</dd></div>
                <div><dt>สัญลักษณ์ฝันที่เปิดใช้</dt><dd class="tr-num">{{ number_format($dreamStats['total_symbols']) }}</dd></div>
                <div><dt>เลขศาสตร์ทั้งหมด</dt><dd class="tr-num">{{ number_format($numerologyStats['total_readings']) }}</dd></div>
                <div><dt>เลขศาสตร์สัปดาห์นี้</dt><dd class="tr-num">{{ number_format($numerologyStats['week_readings']) }}</dd></div>
                <div><dt>เลขศาสตร์ เข้าชม</dt><dd class="tr-num">{{ number_format($numerologyStats['total_views']) }}</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="สัญลักษณ์ฝันยอดนิยม" icon="fa-cloud-moon">
            @forelse($topDreamSymbols as $idx => $symbol)
                <div class="flex items-center gap-3 py-2">
                    <span class="tr-num text-tr-muted w-6 text-center">{{ $idx + 1 }}</span>
                    <div class="flex-1 min-w-0">
                        <span class="block font-medium">ฝันเห็น{{ $symbol->keyword_th }}</span>
                        <span class="block h-2 rounded-full bg-tr-sunken overflow-hidden mt-1"><span class="block h-full rounded-full" style="width:{{ $symbol->search_count / $maxSymbolCount * 100 }}%;background:var(--tr-chart)"></span></span>
                    </div>
                    <span class="tr-num text-tr-muted text-sm whitespace-nowrap">{{ number_format($symbol->search_count) }} ครั้ง</span>
                </div>
            @empty
                <x-royal.empty title="ยังไม่มีข้อมูล" />
            @endforelse
        </x-royal.card>

        <x-royal.card title="ประเภทเลขศาสตร์" icon="fa-hashtag">
            @forelse($numerologyTypes as $type)
                <div class="flex items-center gap-3 py-2">
                    <div class="flex-1 min-w-0">
                        <span class="block font-medium">{{ $typeLabels[$type->reading_type] ?? $type->reading_type }}</span>
                        <span class="block h-2 rounded-full bg-tr-sunken overflow-hidden mt-1"><span class="block h-full rounded-full" style="width:{{ $numerologyStats['total_readings'] > 0 ? $type->count / $numerologyStats['total_readings'] * 100 : 0 }}%;background:var(--tr-gold-line)"></span></span>
                    </div>
                    <span class="tr-num text-tr-muted text-sm whitespace-nowrap">{{ number_format($type->count) }} ครั้ง</span>
                </div>
            @empty
                <x-royal.empty title="ยังไม่มีข้อมูล" />
            @endforelse
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
<script>
function horoscopeAnalytics() {
    return {
        chartDays: 7,
        columns: [],

        init() {
            // วาดกราฟครั้งแรกจากข้อมูลที่ controller ส่งมา
            this.buildColumns(@json($initialChart));
        },

        // โหลดข้อมูลกราฟจาก API
        async loadChart(days) {
            this.chartDays = days;
            try {
                const res = await fetch(`{{ route('admin.fortune.horoscope-public.analytics.data') }}?days=${days}`);
                const json = await res.json();
                if (json.success) {
                    this.buildColumns(json.data);
                }
            } catch (e) {
                console.error('โหลดข้อมูลกราฟผิดพลาด:', e);
                this.$dispatch('notify', { type: 'error', message: 'โหลดข้อมูลกราฟผิดพลาด' });
            }
        },

        // แปลง datasets เป็นคอลัมน์แท่งกราฟ (สเกลตามค่าสูงสุดทั้งกราฟ)
        buildColumns(data) {
            const labels = data?.labels ?? [];
            const sets = [0, 1, 2].map(n => data?.datasets?.[n]?.data ?? []);
            const max = Math.max(1, ...sets.flat());
            const h = v => v > 0 ? Math.max(v / max * 100, 4) : 0;

            this.columns = labels.map((label, i) => {
                const [v0, v1, v2] = sets.map(s => s[i] || 0);
                return { label, v0, v1, v2, h0: h(v0), h1: h(v1), h2: h(v2) };
            });
        },
    };
}
</script>
@endpush
