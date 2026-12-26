{{-- แท็บสลับรายงาน (คงช่วงเวลาที่เลือกไว้) --}}
@php
    $trTabs = collect([
        'index' => 'ทั้งหมด', 'executive' => 'ผู้บริหาร', 'business-intelligence' => 'BI', 'mlm' => 'สายงาน', 'ecommerce' => 'E-commerce',
        'finance' => 'การเงิน', 'ai_bot' => 'AI Bot', 'hotel' => 'โรงแรม', 'pos' => 'POS', 'crypto' => 'Crypto', 'hrm' => 'บุคลากร', 'learning' => 'การเรียน',
    ])->map(fn ($label, $k) => [
        'label' => $label, 'active' => request()->routeIs('admin.unified-reports.'.$k),
        'href' => route('admin.unified-reports.'.$k, in_array($k, ['index', 'business-intelligence'], true) || ! isset($period) ? [] : ['period' => $period]),
    ])->values()->all();
@endphp
<x-royal.tabs label="รายงานรวมทุกฝ่าย" :items="$trTabs" class="tr-card mb-4 md:mb-5" />
