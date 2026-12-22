{{-- รายงาน POS --}}
@extends('layouts.admin-v3')
@section('title', $pageTitle ?? 'รายงาน POS')

@section('content')
<div class="">
    <div class="">
        <div class="mb-8 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <nav class="flex mb-3 text-sm">
                    <a href="{{ route('admin.unified-reports.index') }}" class="text-tr-muted hover:text-tr-info">ศูนย์รายงาน</a>
                    <span class="mx-2 text-tr-muted">/</span>
                    <span class="text-tr-ink font-medium">POS</span>
                </nav>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                    </div>
                    {{ $pageTitle }}
                </h1>
            </div>
            <a href="{{ route('admin.unified-reports.export', ['type' => 'pos', 'period' => $period]) }}"
               class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white font-medium rounded-lg shadow bg-tr-success-fill">Export Excel</a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">Transaction ทั้งหมด</p>
                <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($report['summary']['total_transactions'] ?? 0) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">รายได้รวม</p>
                <p class="text-3xl font-bold text-tr-success mt-2">฿{{ number_format($report['summary']['total_revenue'] ?? 0, 2) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">เฉลี่ย/Transaction</p>
                <p class="text-3xl font-bold text-tr-ink mt-2">฿{{ number_format($report['summary']['average_transaction'] ?? 0, 2) }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">ชั่วโมงขายดี</h3>
                <div class="space-y-2 max-h-80 overflow-y-auto">
                    @forelse(($report['peak_hours'] ?? []) as $hour)
                    <div class="flex items-center justify-between p-3 rounded-lg bg-tr-sunken">
                        <span class="text-tr-ink">{{ sprintf('%02d:00', $hour['hour'] ?? 0) }}</span>
                        <div class="text-right">
                            <span class="font-semibold text-tr-ink">{{ $hour['transactions'] ?? 0 }} tx</span>
                            <span class="text-tr-success text-sm ml-2">฿{{ number_format($hour['revenue'] ?? 0, 0) }}</span>
                        </div>
                    </div>
                    @empty
                    <p class="text-tr-muted text-center py-4">ไม่มีข้อมูล</p>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">วิธีชำระเงิน</h3>
                <div class="space-y-3">
                    @forelse(($report['payment_methods'] ?? []) as $method)
                    <div class="flex items-center justify-between p-3 rounded-lg bg-tr-sunken">
                        <span class="text-tr-ink capitalize">{{ $method['payment_method'] ?? 'N/A' }}</span>
                        <div class="text-right">
                            <span class="font-semibold text-tr-ink">฿{{ number_format($method['total'] ?? 0, 2) }}</span>
                            <span class="text-tr-muted text-sm ml-2">({{ $method['count'] ?? 0 }})</span>
                        </div>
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
