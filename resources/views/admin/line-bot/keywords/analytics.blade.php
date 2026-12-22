@extends('layouts.admin-royal')

@section('title', 'วิเคราะห์ Keywords')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="วิเคราะห์ Keywords" icon="fa-chart-line" sub="ภาพรวม Keyword ของ Hybrid Bot และนำเข้า/ส่งออก" :back="route('admin.line-bot.keywords.index')" />

    <div class="grid grid-cols-2 xl:grid-cols-5 gap-3 md:gap-4">
        <x-royal.kpi label="Keywords ทั้งหมด" :value="number_format($stats['total_keywords'])" icon="fa-tags" />
        <x-royal.kpi label="ใช้งานอยู่" :value="number_format($stats['active_keywords'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ลำดับเฉลี่ย" :value="number_format((float) $stats['avg_priority'], 1)" icon="fa-arrow-up-wide-short" tone="warning" />
        <x-royal.kpi label="หมวดหมู่" :value="$stats['by_category']->count()" icon="fa-folder" tone="info" />
        <x-royal.kpi label="ประเภทการตอบ" :value="$stats['by_response_type']->count()" icon="fa-comment-dots" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 md:gap-5">
        @foreach([['categoryChart', 'ตามหมวดหมู่', 'fa-folder', $categoryData], ['responseTypeChart', 'ตามประเภทการตอบ', 'fa-comment-dots', $responseTypeData], ['priorityChart', 'ตามลำดับความสำคัญ', 'fa-arrow-up-wide-short', $priorityData]] as [$id, $title, $icon, $data])
            <x-royal.card :title="$title" :icon="$icon">
                <div class="h-52"><canvas id="{{ $id }}" role="img" aria-label="กราฟ Keyword {{ $title }}"></canvas></div>
                <dl class="tr-dl mt-3">
                    @forelse($data['labels'] as $i => $label)
                        <div><dt>{{ $label }}</dt><dd class="tr-num">{{ $data['data'][$i] }}</dd></div>
                    @empty
                        <div><dt>ยังไม่มีข้อมูล</dt><dd></dd></div>
                    @endforelse
                </dl>
            </x-royal.card>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5">
        <x-royal.card title="ส่งออก" icon="fa-file-export">
            <p class="text-tr-muted">ดาวน์โหลด Keyword ทั้งหมดเป็นไฟล์ JSON</p>
            <a href="{{ route('admin.line-bot.keywords.export') }}" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i> ส่งออก JSON</a>
        </x-royal.card>
        <x-royal.card title="นำเข้า" icon="fa-file-import">
            <form method="POST" action="{{ route('admin.line-bot.keywords.import') }}" enctype="multipart/form-data" class="space-y-3"
                  data-confirm="นำเข้าไฟล์นี้? ถ้าไม่ได้เลือก “ข้าม” Keyword ชื่อซ้ำจะถูกเขียนทับ" data-confirm-ok="นำเข้า">
                @csrf
                <input type="file" name="file" accept=".json" required class="tr-input" aria-label="ไฟล์ JSON">
                <label class="flex items-center gap-3"><input type="checkbox" class="tr-check" name="skip_existing" value="1" checked> ข้ามถ้า Keyword มีอยู่แล้ว</label>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-file-import" aria-hidden="true"></i> นำเข้า JSON</button>
            </form>
        </x-royal.card>
    </div>

    <x-royal.card title="รายการ Keyword (ทำสำเนา)" icon="fa-clone" flush>
        @if($keywords->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>Keyword</th><th>หมวดหมู่</th><th class="num">ลำดับ</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($keywords as $keyword)
                            <tr>
                                <td data-label="Keyword"><b class="break-all">{{ $keyword->keyword }}</b></td>
                                <td data-label="หมวดหมู่">{{ ucfirst($keyword->category) }}</td>
                                <td data-label="ลำดับ" class="num">{{ $keyword->priority }}</td>
                                <td data-label="สถานะ">@if($keyword->is_active)<x-royal.status value="active" label="ใช้งาน" />@else<x-royal.status value="inactive" label="ปิด" />@endif</td>
                                <td class="act">
                                    {{-- route clone เป็น POST (เดิมเป็นลิงก์ GET กดแล้ว error) --}}
                                    <form method="POST" action="{{ route('admin.line-bot.keywords.clone', $keyword) }}" class="inline" data-once>
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-clone" aria-hidden="true"></i> ทำสำเนา</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-tags" title="ยังไม่มี Keyword" />
        @endif
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function () {
    const css = getComputedStyle(document.documentElement);
    const c = (n) => css.getPropertyValue(n).trim();
    const colors = [c('--tr-chart'), c('--tr-gold'), c('--tr-success'), c('--tr-danger'), c('--tr-muted')];
    const draw = (id, type, data, extra = {}) => new Chart(document.getElementById(id), {
        type,
        data: { labels: data.labels, datasets: [{ data: data.data, backgroundColor: type === 'bar' ? colors[0] : colors, borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, ...extra },
    });
    draw('categoryChart', 'doughnut', @js($categoryData));
    draw('responseTypeChart', 'bar', @js($responseTypeData), { indexAxis: 'y', scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } });
    draw('priorityChart', 'doughnut', @js($priorityData));
})();
</script>
@endpush
