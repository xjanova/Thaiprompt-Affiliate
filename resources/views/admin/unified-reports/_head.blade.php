{{-- หัวรายงาน: ปุ่มกลับ + ตัวเลือกช่วงเวลา (?period=) + ส่งออก · ต้องส่ง $title $icon $type $period --}}
<x-royal.page-header :title="$title" :icon="$icon" :sub="$sub ?? null" :back="route('admin.unified-reports.index')">
    <form method="GET" action="{{ url()->current() }}">
        <select name="period" class="tr-select" style="width:auto;" aria-label="ช่วงเวลา" onchange="this.form.submit()">
            @foreach(['today' => 'วันนี้', 'week' => '7 วันที่ผ่านมา', 'month' => '30 วันที่ผ่านมา', 'quarter' => '3 เดือนที่ผ่านมา', 'year' => '1 ปีที่ผ่านมา'] as $val => $label)
                <option value="{{ $val }}" @selected($period === $val)>{{ $label }}</option>
            @endforeach
        </select>
    </form>
    <a href="{{ route('admin.unified-reports.export', ['type' => $type, 'period' => $period]) }}" class="tr-btn tr-btn-primary">
        <i class="fas fa-file-excel" aria-hidden="true"></i> Excel
    </a>
    @if($csv ?? false)
        <a href="{{ route('admin.unified-reports.export-csv', ['type' => $type, 'period' => $period]) }}" class="tr-btn">
            <i class="fas fa-file-csv" aria-hidden="true"></i> CSV
        </a>
    @endif
</x-royal.page-header>
