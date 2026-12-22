@extends('layouts.admin-royal')

@section('title', 'สถิติไพ่ทาโร่ต์')

@section('content')
<x-royal.page-header title="สถิติไพ่ทาโร่ต์" icon="fa-chart-line" sub="สรุปการทำนายทั้งหมด" />

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<x-royal.stats :items="[
    ['label' => 'การทำนายทั้งหมด', 'value' => number_format($stats['total_readings']), 'unit' => 'ครั้ง', 'icon' => 'fa-eye'],
    ['label' => 'ฟรี', 'value' => number_format($stats['free_readings']), 'unit' => 'ครั้ง', 'icon' => 'fa-gift', 'tone' => 'success'],
    ['label' => 'เสียเงิน', 'value' => number_format($stats['paid_readings']), 'unit' => 'ครั้ง', 'icon' => 'fa-coins', 'tone' => 'info'],
]" />

<div class="tr-report">
    <x-royal.card title="แยกตามหมวดหมู่" icon="fa-folder-open">
        @forelse($readingsByCategory as $item)
            <div class="mb-3 last:mb-0">
                <div class="flex justify-between gap-3 mb-1 text-sm">
                    <span class="font-medium text-tr-ink">{{ $item->category->name_th ?? 'หมวดที่ถูกลบ' }}</span>
                    <span class="text-tr-muted whitespace-nowrap">{{ number_format($item->count) }} ครั้ง (฿{{ number_format($item->revenue ?? 0) }})</span>
                </div>
                <div class="w-full h-2 rounded-full bg-tr-sunken" aria-hidden="true">
                    <div class="h-2 rounded-full bg-tr-info-fill" style="width: {{ $stats['total_readings'] > 0 ? ($item->count / $stats['total_readings']) * 100 : 0 }}%"></div>
                </div>
            </div>
        @empty
            <x-royal.empty title="ยังไม่มีการทำนาย" />
        @endforelse
    </x-royal.card>

    <x-royal.card title="สรุปรายได้" icon="fa-sack-dollar">
        <p class="tr-hero"><span>รายได้รวม</span><b>฿{{ number_format($stats['total_revenue'], 2) }}</b></p>
        <dl class="tr-dl">
            <div><dt>การทำนายแบบเสียเงิน</dt><dd class="tr-num">{{ number_format($stats['paid_readings']) }} ครั้ง</dd></div>
            <div><dt>ค่าบริการเฉลี่ย</dt><dd class="tr-num">฿{{ number_format($stats['avg_reading_price'] ?? 0, 2) }}</dd></div>
        </dl>
    </x-royal.card>
</div>

<x-royal.card title="แยกตามรูปแบบเปิดไพ่" icon="fa-table-cells-large">
    @forelse($readingsBySpread as $item)
        <div class="mb-3 last:mb-0">
            <div class="flex justify-between gap-3 mb-1 text-sm">
                <span class="font-medium text-tr-ink">{{ $item->spreadType->name_th ?? 'รูปแบบที่ถูกลบ' }}</span>
                <span class="text-tr-muted whitespace-nowrap">{{ number_format($item->count) }} ครั้ง</span>
            </div>
            <div class="w-full h-2 rounded-full bg-tr-sunken" aria-hidden="true">
                <div class="h-2 rounded-full bg-tr-navy" style="width: {{ $stats['total_readings'] > 0 ? ($item->count / $stats['total_readings']) * 100 : 0 }}%"></div>
            </div>
        </div>
    @empty
        <x-royal.empty title="ยังไม่มีการทำนาย" />
    @endforelse
</x-royal.card>
</div>
@endsection
