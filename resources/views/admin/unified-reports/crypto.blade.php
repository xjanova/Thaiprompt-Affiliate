{{-- รายงาน Crypto/TPIX --}}
@extends('layouts.admin-v3')
@section('title', $pageTitle ?? 'รายงาน Crypto/TPIX')

@section('content')
<div class="">
    <div class="">
        <div class="mb-8 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <nav class="flex mb-3 text-sm">
                    <a href="{{ route('admin.unified-reports.index') }}" class="text-tr-muted hover:text-tr-info">ศูนย์รายงาน</a>
                    <span class="mx-2 text-tr-muted">/</span>
                    <span class="text-tr-ink font-medium">Crypto/TPIX</span>
                </nav>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    {{ $pageTitle }}
                </h1>
            </div>
            <a href="{{ route('admin.unified-reports.export', ['type' => 'crypto', 'period' => $period]) }}"
               class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white font-medium rounded-lg shadow bg-tr-success-fill">Export Excel</a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-8">
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">Transaction ทั้งหมด</p>
                <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($report['summary']['total_transactions'] ?? 0) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">Volume รวม</p>
                <p class="text-3xl font-bold text-tr-warning mt-2">{{ number_format($report['summary']['total_volume'] ?? 0, 8) }}</p>
            </div>
        </div>

        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <h3 class="text-lg font-semibold text-tr-ink mb-4">ประเภท Transaction</h3>
            <div class="space-y-3">
                @forelse(($report['transaction_types'] ?? []) as $type)
                <div class="flex items-center justify-between p-3 rounded-lg bg-tr-sunken">
                    <span class="text-tr-ink capitalize">{{ $type['type'] ?? 'N/A' }}</span>
                    <div class="text-right">
                        <span class="font-semibold text-tr-ink">{{ number_format($type['total'] ?? 0, 8) }}</span>
                        <span class="text-tr-muted text-sm ml-2">({{ $type['count'] ?? 0 }} tx)</span>
                    </div>
                </div>
                @empty
                <p class="text-tr-muted text-center py-4">ไม่มีข้อมูล</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
