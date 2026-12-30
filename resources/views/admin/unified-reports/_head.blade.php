{{-- หัวรายงาน: ปุ่มส่งออก + แท็บ + แถวช่วงเวลา · ต้องส่ง $title $icon $type และ $period (App\Support\Analytics\Period) --}}
<x-royal.page-header :title="$title" :icon="$icon" :sub="$sub ?? null">
    <a href="{{ route('admin.unified-reports.export', ['type' => $type] + $period->query()) }}" class="tr-btn tr-btn-primary">
        <i class="fas fa-file-excel" aria-hidden="true"></i> Excel
    </a>
    @if($csv ?? false)
        <a href="{{ route('admin.unified-reports.export-csv', ['type' => $type] + $period->query()) }}" class="tr-btn">
            <i class="fas fa-file-csv" aria-hidden="true"></i> CSV
        </a>
    @endif
</x-royal.page-header>
@include('admin.unified-reports._tabs')
<x-analytics.period :period="$period" class="mb-4 md:mb-5" />
