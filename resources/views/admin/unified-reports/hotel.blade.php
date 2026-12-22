{{-- รายงานโรงแรม --}}
@extends('layouts.admin-v3')
@section('title', $pageTitle ?? 'รายงานโรงแรม')

@section('content')
<div class="">
    <div class="">
        <div class="mb-8 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <nav class="flex mb-3 text-sm">
                    <a href="{{ route('admin.unified-reports.index') }}" class="text-tr-muted hover:text-tr-info">ศูนย์รายงาน</a>
                    <span class="mx-2 text-tr-muted">/</span>
                    <span class="text-tr-ink font-medium">โรงแรม</span>
                </nav>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    {{ $pageTitle }}
                </h1>
            </div>
            <a href="{{ route('admin.unified-reports.export', ['type' => 'hotel', 'period' => $period]) }}"
               class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white font-medium rounded-lg shadow bg-tr-success-fill">Export Excel</a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">การจองทั้งหมด</p>
                <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($report['summary']['total_bookings'] ?? 0) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">การจองสำเร็จ</p>
                <p class="text-3xl font-bold text-tr-success mt-2">{{ number_format($report['summary']['completed_bookings'] ?? 0) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">รายได้รวม</p>
                <p class="text-3xl font-bold text-tr-ink mt-2">฿{{ number_format($report['summary']['total_revenue'] ?? 0, 2) }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">รายได้ตามโรงแรม</h3>
                <div class="space-y-3">
                    @forelse(($report['revenue_by_hotel'] ?? []) as $hotel)
                    <div class="flex items-center justify-between p-3 rounded-lg bg-tr-sunken">
                        <span class="text-tr-ink">{{ $hotel['hotel']['name'] ?? 'N/A' }}</span>
                        <span class="font-semibold text-tr-success">฿{{ number_format($hotel['total_revenue'] ?? 0, 2) }}</span>
                    </div>
                    @empty
                    <p class="text-tr-muted text-center py-4">ไม่มีข้อมูล</p>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">สถานะการจอง</h3>
                <div class="space-y-3">
                    @forelse(($report['booking_status'] ?? []) as $status)
                    <div class="flex items-center justify-between p-3 rounded-lg bg-tr-sunken">
                        <span class="text-tr-ink capitalize">{{ $status['status'] ?? 'N/A' }}</span>
                        <span class="font-semibold text-tr-ink">{{ number_format($status['count'] ?? 0) }} รายการ</span>
                    </div>
                    @empty
                    <p class="text-tr-muted text-center py-4">ไม่มีข้อมูล</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
