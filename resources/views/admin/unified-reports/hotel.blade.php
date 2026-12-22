{{-- รายงานโรงแรม --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงานโรงแรม')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงานโรงแรม', 'icon' => 'fa-hotel', 'sub' => 'การจองและรายได้', 'type' => 'hotel'])

@php
    $s = $report['summary'] ?? [];
    $statusLabels = ['pending' => 'รอดำเนินการ', 'confirmed' => 'ยืนยันแล้ว', 'checked_in' => 'เช็คอินแล้ว', 'checked_out' => 'เช็คเอาท์แล้ว', 'completed' => 'สำเร็จ', 'cancelled' => 'ยกเลิก', 'no_show' => 'ไม่มาเข้าพัก', 'refunded' => 'คืนเงิน'];
@endphp

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="การจองทั้งหมด" icon="fa-calendar-days" :value="number_format($s['total_bookings'] ?? 0)" />
        <x-royal.kpi label="การจองสำเร็จ" icon="fa-circle-check" tone="success" :value="number_format($s['completed_bookings'] ?? 0)" />
        <x-royal.kpi label="รายได้รวม" icon="fa-baht-sign" class="col-span-2 xl:col-span-1" :value="'฿'.number_format($s['total_revenue'] ?? 0, 2)" />
    </div>

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5">
        <x-royal.card title="รายได้ตามโรงแรม" icon="fa-building" class="xl:col-span-2" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>โรงแรม</th><th class="num">รายได้</th></tr></thead>
                    <tbody>
                        @forelse(($report['revenue_by_hotel'] ?? []) as $i => $row)
                            <tr>
                                <td data-label="#">{{ $i + 1 }}</td>
                                <td data-label="โรงแรม">{{ data_get($row, 'hotel.name') ?? '—' }}</td>
                                <td data-label="รายได้" class="num">฿{{ number_format(data_get($row, 'total_revenue', 0), 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="สถานะการจอง" icon="fa-list-check" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สถานะ</th><th class="num">รายการ</th></tr></thead>
                    <tbody>
                        @forelse(($report['booking_status'] ?? []) as $row)
                            <tr>
                                <td data-label="สถานะ">{{ $statusLabels[data_get($row, 'status')] ?? data_get($row, 'status', '—') }}</td>
                                <td data-label="รายการ" class="num">{{ number_format(data_get($row, 'count', 0)) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection
