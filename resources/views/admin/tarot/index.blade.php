@extends('layouts.admin-royal')

@section('title', 'ไพ่ทาโรต์')

@section('content')
<x-royal.page-header title="ไพ่ทาโรต์" icon="fa-hand-sparkles" sub="ไพ่ คำทำนาย หมวดหมู่ และประวัติการดูดวง">
    <a href="{{ route('admin.tarot.analytics') }}" class="tr-btn tr-btn-primary"><i class="fas fa-chart-line" aria-hidden="true"></i> สถิติ</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<x-royal.stats :items="[
    ['label' => 'การทำนายทั้งหมด', 'value' => number_format($stats['total_readings']), 'unit' => 'ครั้ง', 'icon' => 'fa-eye', 'href' => route('admin.tarot.readings.index')],
    ['label' => 'วันนี้', 'value' => number_format($stats['today_readings']), 'unit' => 'ครั้ง', 'icon' => 'fa-calendar-day', 'tone' => 'info'],
    ['label' => 'ฟรี / เสียเงิน', 'value' => number_format($stats['free_readings']).' / '.number_format($stats['paid_readings']), 'icon' => 'fa-gift', 'tone' => 'success'],
    ['label' => 'รายได้รวม', 'value' => '฿'.number_format($stats['total_revenue'], 0), 'icon' => 'fa-coins'],
    ['label' => 'ไพ่ที่เปิดใช้', 'value' => $stats['active_cards'].'/'.$stats['total_cards'], 'unit' => 'ใบ', 'icon' => 'fa-clone', 'href' => route('admin.tarot.cards.index')],
]" />

<x-royal.card title="การทำนายล่าสุด" icon="fa-clock-rotate-left" flush>
    <x-slot:actions>
        <a href="{{ route('admin.tarot.readings.index') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    </x-slot:actions>
    @if($recent_readings->isEmpty())
        <x-royal.empty title="ยังไม่มีการทำนาย" />
    @else
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>ผู้ใช้</th><th>หมวดหมู่</th><th>รูปแบบ</th><th>ค่าบริการ</th><th>เมื่อ</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @foreach($recent_readings as $reading)
                        <tr>
                            <td data-label="ผู้ใช้">{{ $reading->user->name ?? 'ผู้เยี่ยมชม' }}</td>
                            <td data-label="หมวดหมู่">{{ $reading->category->name_th ?? '-' }}</td>
                            <td data-label="รูปแบบ">{{ $reading->spreadType->name_th ?? '-' }}</td>
                            <td data-label="ค่าบริการ">
                                @if($reading->is_free)
                                    <x-royal.status tone="success" icon="fa-gift" label="ฟรี" />
                                @else
                                    <x-royal.status tone="warning" icon="fa-coins" :label="'฿'.number_format($reading->amount_paid)" />
                                @endif
                            </td>
                            <td data-label="เมื่อ">{{ $reading->created_at->diffForHumans() }}</td>
                            <td data-label="จัดการ" class="act">
                                <a href="{{ route('admin.tarot.readings.show', $reading->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-royal.card>
</div>
@endsection
