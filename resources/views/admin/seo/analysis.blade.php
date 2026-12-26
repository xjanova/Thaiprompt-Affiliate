@extends('layouts.admin-v4')

@section('title', 'วิเคราะห์ SEO')

@php
    // ── เตรียมข้อมูลสำหรับกราฟ (คำนวณเปอร์เซ็นต์ความสมบูรณ์) ──
    $t = max(1, $analysis['total']);
    $compLabels = ['Meta Title', 'Description', 'OG Image', 'Twitter', 'Canonical', 'JSON-LD'];
    $compData = [
        (int) round($analysis['completeness']['meta_title'] / $t * 100),
        (int) round($analysis['completeness']['meta_description'] / $t * 100),
        (int) round($analysis['completeness']['og_image'] / $t * 100),
        (int) round($analysis['completeness']['twitter'] / $t * 100),
        (int) round($analysis['completeness']['canonical_url'] / $t * 100),
        (int) round($analysis['completeness']['structured_data'] / $t * 100),
    ];
    $langLabels = array_map(fn ($k) => strtoupper($k), array_keys($analysis['by_language']));
    $langData = array_values($analysis['by_language']);
    $scoreColor = $analysis['score'] >= 80 ? 'var(--tr-success)' : ($analysis['score'] >= 50 ? 'var(--tr-warning)' : 'var(--tr-danger)');
@endphp

@section('content')
<div class="flex flex-col gap-4">

    <x-royal.page-header title="วิเคราะห์ SEO" icon="fa-chart-pie" :back="route('admin.seo.index')" sub="ความครบถ้วนของ Meta Tags และภาษาที่ตั้งไว้">
        <a href="{{ route('admin.seo.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม SEO Meta</a>
    </x-royal.page-header>

    @if($analysis['total'] === 0)
        {{-- ── Empty state ── --}}
        <div class="tr-card text-center py-12 px-4">
            <i class="fas fa-chart-line text-3xl text-tr-muted opacity-40 block mb-3"></i>
            <div class="text-base font-bold text-tr-ink">ยังไม่มีข้อมูล SEO ให้วิเคราะห์</div>
            <p class="text-tr-muted text-sm mt-2 mb-4">เพิ่ม SEO Meta อย่างน้อย 1 หน้าเพื่อเริ่มดูสถิติและกราฟ</p>
            <a href="{{ route('admin.seo.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> เพิ่ม SEO Meta แรก</a>
        </div>
    @else
    <div class="flex flex-col gap-4" x-data="seoAnalysis()">

        {{-- ── แถวบน: คะแนนสุขภาพ + KPI ── --}}
        <div class="grid lg:grid-cols-[minmax(240px,1fr)_2fr] gap-4 items-stretch">
            {{-- Health score gauge (CSS conic) --}}
            <div class="tr-card flex flex-col items-center justify-center gap-2.5 text-center p-5">
                <div class="text-sm font-bold text-tr-muted self-start">คะแนนสุขภาพ SEO</div>
                <div class="relative w-[150px] h-[150px] rounded-full flex items-center justify-center" style="background:conic-gradient({{ $scoreColor }} {{ $analysis['score'] * 3.6 }}deg, var(--tr-line) 0deg)">
                    <div class="w-[112px] h-[112px] rounded-full bg-tr-surface flex flex-col items-center justify-center">
                        <span class="tr-num text-4xl font-bold leading-none" style="color:{{ $scoreColor }}">{{ $analysis['score'] }}</span>
                        <span class="text-tr-muted text-xs">/ 100</span>
                    </div>
                </div>
                <span class="tr-pill text-xs py-0.5 px-3" style="color:{{ $scoreColor }}">
                    {{ $analysis['score'] >= 80 ? 'ดีเยี่ยม' : ($analysis['score'] >= 50 ? 'ปานกลาง — ปรับปรุงได้' : 'ต้องปรับปรุง') }}
                </span>
            </div>

            {{-- KPI grid --}}
            <div class="grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-4">
                <div class="tr-card flex flex-col justify-center gap-1 p-5">
                    <div class="tr-num text-2xl font-bold text-tr-ink">{{ $analysis['total'] }}</div>
                    <div class="text-tr-muted text-xs">หน้าที่ตั้งค่า SEO</div>
                </div>
                <div class="tr-card flex flex-col justify-center gap-1 p-5">
                    <div class="tr-num text-2xl font-bold text-tr-success">{{ $analysis['indexed'] }}</div>
                    <div class="text-tr-muted text-xs">อนุญาต index</div>
                </div>
                <div class="tr-card flex flex-col justify-center gap-1 p-5">
                    <div class="tr-num text-2xl font-bold text-tr-info">{{ $analysis['structured_pct'] }}%</div>
                    <div class="text-tr-muted text-xs">มี Structured Data</div>
                </div>
                <div class="tr-card flex flex-col justify-center gap-1 p-5">
                    <div class="tr-num text-2xl font-bold text-tr-ink">{{ $analysis['configured_count'] }}/{{ $analysis['page_type_total'] }}</div>
                    <div class="text-tr-muted text-xs">หน้าสำคัญที่ครอบคลุม</div>
                </div>
            </div>
        </div>

        {{-- ── แถวกราฟ ── --}}
        <div class="grid grid-cols-[repeat(auto-fit,minmax(300px,1fr))] gap-4">
            {{-- Doughnut: index status --}}
            <div class="tr-card p-5">
                <div class="flex items-center gap-2 text-base font-semibold mb-3">
                    <i class="fas fa-eye text-tr-gold-ink"></i> สถานะการ Index
                </div>
                <div class="relative h-[240px]"><canvas id="chartIndex"></canvas></div>
            </div>
            {{-- Doughnut: by language --}}
            <div class="tr-card p-5">
                <div class="flex items-center gap-2 text-base font-semibold mb-3">
                    <i class="fas fa-language text-tr-gold-ink"></i> จำแนกตามภาษา
                </div>
                <div class="relative h-[240px]"><canvas id="chartLang"></canvas></div>
            </div>
        </div>

        {{-- Bar: completeness --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-semibold mb-3">
                <i class="fas fa-list-check text-tr-gold-ink"></i> ความสมบูรณ์ของแต่ละองค์ประกอบ (% ของหน้าที่กรอกครบ)
            </div>
            <div class="relative h-[300px]"><canvas id="chartComp"></canvas></div>
        </div>

        {{-- ── ตารางความครอบคลุมหน้าสำคัญ ── --}}
        <div class="tr-card p-0 overflow-hidden">
            <div class="py-4 px-4">
                <div class="flex items-center gap-2 text-sm font-bold">
                    <i class="fas fa-table-cells text-tr-gold-ink"></i> ความครอบคลุมหน้าสำคัญ
                </div>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>หน้า</th>
                            <th class="text-center">ไทย</th>
                            <th class="text-center">English</th>
                            <th class="text-center">Index</th>
                            <th class="num">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($analysis['coverage'] as $c)
                            <tr>
                                <td data-label="หน้า">
                                    <span class="font-bold">{{ $c['label'] }}</span>
                                    <span class="text-tr-muted text-xs"> · {{ $c['page_type'] }}</span>
                                </td>
                                <td data-label="ไทย" class="text-center">
                                    @if($c['has_th'])<i class="fas fa-circle-check text-tr-success"></i>@else<i class="fas fa-circle-xmark text-tr-muted opacity-40"></i>@endif
                                </td>
                                <td data-label="English" class="text-center">
                                    @if($c['has_en'])<i class="fas fa-circle-check text-tr-success"></i>@else<i class="fas fa-circle-xmark text-tr-muted opacity-40"></i>@endif
                                </td>
                                <td data-label="Index" class="text-center">
                                    @if($c['indexed'] === true)
                                        <span class="tr-pill text-xs py-0.5 px-2 bg-tr-success-soft text-tr-success">index</span>
                                    @elseif($c['indexed'] === false)
                                        <span class="tr-pill text-xs py-0.5 px-2 bg-tr-danger-soft text-tr-danger">noindex</span>
                                    @else
                                        <span class="text-tr-muted text-xs">—</span>
                                    @endif
                                </td>
                                <td data-label="จัดการ" class="act">
                                    @if($c['configured'])
                                        <span class="tr-pill text-xs py-0.5 px-2">ตั้งค่าแล้ว</span>
                                    @else
                                        <a href="{{ route('admin.seo.create') }}" class="tr-btn tr-btn-sm"><i class="fas fa-plus"></i> เพิ่ม</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

@if($analysis['total'] > 0)
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
function seoAnalysis() {
    const GOLD = ['var(--tr-warning)', '#d98e3f', '#5689b8', '#b79ae8', 'var(--tr-success)', '#e0a52e'];
    return {
        async init() {
            // รอ Chart.js (กัน CDN ช้า / re-skin ธีมนวลทองคำ)
            let waited = 0;
            while (typeof window.Chart === 'undefined' && waited < 12000) {
                await new Promise(r => setTimeout(r, 100)); waited += 100;
            }
            if (typeof window.Chart === 'undefined') return;

            const isDark = document.documentElement.classList.contains('dark');
            const textColor = isDark ? '#e8ddc8' : '#5b5142';
            const gridColor = isDark ? 'rgba(230,179,71,0.14)' : 'rgba(154,143,124,0.18)';
            Chart.defaults.font.family = 'Anuphan, sans-serif';
            Chart.defaults.color = textColor;

            // 1) Doughnut — สถานะ index
            new Chart(document.getElementById('chartIndex'), {
                type: 'doughnut',
                data: {
                    labels: ['Indexed', 'Noindex'],
                    datasets: [{ data: [{{ $analysis['indexed'] }}, {{ $analysis['noindex'] }}], backgroundColor: ['var(--tr-success)', 'var(--tr-danger)'], borderWidth: 0 }],
                },
                options: { responsive: true, maintainAspectRatio: false, cutout: '62%',
                    plugins: { legend: { position: 'bottom', labels: { padding: 14, font: { size: 12 } } } } },
            });

            // 2) Doughnut — ตามภาษา
            new Chart(document.getElementById('chartLang'), {
                type: 'doughnut',
                data: {
                    labels: @js($langLabels),
                    datasets: [{ data: @js($langData), backgroundColor: GOLD, borderWidth: 0 }],
                },
                options: { responsive: true, maintainAspectRatio: false, cutout: '62%',
                    plugins: { legend: { position: 'bottom', labels: { padding: 14, font: { size: 12 } } } } },
            });

            // 3) Bar — ความสมบูรณ์แต่ละองค์ประกอบ (%)
            new Chart(document.getElementById('chartComp'), {
                type: 'bar',
                data: {
                    labels: @js($compLabels),
                    datasets: [{
                        label: '% ของหน้าที่กรอกครบ',
                        data: @js($compData),
                        backgroundColor: @js($compData).map(v => v >= 80 ? 'var(--tr-success)' : (v >= 40 ? 'var(--tr-warning)' : 'var(--tr-danger)')),
                        borderRadius: 8, borderSkipped: false,
                    }],
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => c.parsed.y + '%' } } },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: textColor, font: { size: 12 } } },
                        y: { beginAtZero: true, max: 100, grid: { color: gridColor }, ticks: { color: textColor, callback: v => v + '%' } },
                    },
                },
            });
        },
    };
}
</script>
@endpush
@endif
