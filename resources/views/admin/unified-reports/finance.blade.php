{{-- รายงานการเงิน/กระเป๋าเงิน --}}
@extends('layouts.admin-v3')
@section('title', $pageTitle ?? 'รายงานการเงิน')

@section('content')
<div class="">
    <div class="">
        <div class="mb-8 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <nav class="flex mb-3 text-sm">
                    <a href="{{ route('admin.unified-reports.index') }}" class="text-tr-muted hover:text-tr-info">ศูนย์รายงาน</a>
                    <span class="mx-2 text-tr-muted">/</span>
                    <span class="text-tr-ink font-medium">การเงิน</span>
                </nav>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                        </svg>
                    </div>
                    {{ $pageTitle }}
                </h1>
            </div>
            <a href="{{ route('admin.unified-reports.export', ['type' => 'finance', 'period' => $period]) }}"
               class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white font-medium rounded-lg shadow bg-tr-success-fill">
                Export Excel
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">ยอดคงเหลือรวม</p>
                <p class="text-3xl font-bold text-tr-ink mt-2">฿{{ number_format($report['summary']['total_balance'] ?? 0, 2) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">ฝากรวม</p>
                <p class="text-3xl font-bold text-tr-info mt-2">฿{{ number_format($report['summary']['total_deposits'] ?? 0, 2) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">ถอนรวม</p>
                <p class="text-3xl font-bold text-tr-danger mt-2">฿{{ number_format($report['summary']['total_withdrawals'] ?? 0, 2) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">Net Flow</p>
                <p class="text-3xl font-bold {{ ($report['summary']['net_flow'] ?? 0) >= 0 ? 'text-tr-success' : 'text-tr-danger' }} mt-2">
                    ฿{{ number_format($report['summary']['net_flow'] ?? 0, 2) }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">ประเภท Transaction</h3>
                <div class="space-y-3">
                    @forelse(($report['transaction_types'] ?? []) as $type)
                    <div class="flex items-center justify-between p-3 rounded-lg bg-tr-sunken">
                        <span class="text-tr-ink capitalize">{{ $type['type'] ?? 'N/A' }}</span>
                        <div class="text-right">
                            <span class="font-semibold text-tr-ink">฿{{ number_format($type['total'] ?? 0, 2) }}</span>
                            <span class="text-tr-muted text-sm ml-2">({{ $type['count'] ?? 0 }})</span>
                        </div>
                    </div>
                    @empty
                    <p class="text-tr-muted text-center py-4">ไม่มีข้อมูล</p>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">กระเป๋าเงินยอดสูงสุด</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead><tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase">#</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ใช้</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-tr-muted uppercase">ยอดคงเหลือ</th>
                        </tr></thead>
                        <tbody class="divide-y divide-tr-line">
                            @forelse(($report['top_wallets'] ?? []) as $i => $wallet)
                            <tr class="hover:bg-tr-sunken">
                                <td class="px-4 py-3 text-sm text-tr-muted">{{ $i + 1 }}</td>
                                <td class="px-4 py-3 text-sm text-tr-ink">{{ $wallet['user']['name'] ?? 'N/A' }}</td>
                                <td class="px-4 py-3 text-sm text-right text-tr-success font-semibold">฿{{ number_format($wallet['balance'] ?? 0, 2) }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="3" class="px-4 py-8 text-center text-tr-muted">ไม่มีข้อมูล</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
