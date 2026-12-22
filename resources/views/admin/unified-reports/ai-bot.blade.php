{{-- รายงาน AI Bot --}}
@extends('layouts.admin-v3')
@section('title', $pageTitle ?? 'รายงาน AI Bot')

@section('content')
<div class="">
    <div class="">
        <div class="mb-8 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <nav class="flex mb-3 text-sm">
                    <a href="{{ route('admin.unified-reports.index') }}" class="text-tr-muted hover:text-tr-info">ศูนย์รายงาน</a>
                    <span class="mx-2 text-tr-muted">/</span>
                    <span class="text-tr-ink font-medium">AI Bot</span>
                </nav>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <div class="p-2 rounded-xl bg-tr-navy">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    {{ $pageTitle }}
                </h1>
            </div>
            <a href="{{ route('admin.unified-reports.export', ['type' => 'ai_bot', 'period' => $period]) }}"
               class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white font-medium rounded-lg shadow bg-tr-success-fill">Export Excel</a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">Bot ทั้งหมด</p>
                <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($report['summary']['total_bots'] ?? 0) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">Bot Active</p>
                <p class="text-3xl font-bold text-tr-success mt-2">{{ number_format($report['summary']['active_bots'] ?? 0) }}</p>
            </div>
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <p class="text-sm font-medium text-tr-muted">ข้อความทั้งหมด</p>
                <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($report['summary']['total_messages'] ?? 0) }}</p>
            </div>
        </div>

        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <h3 class="text-lg font-semibold text-tr-ink mb-4">Bot ยอดนิยม</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-tr-line">
                    <thead><tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase">#</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase">ชื่อ Bot</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-tr-muted uppercase">ข้อความ</th>
                    </tr></thead>
                    <tbody class="divide-y divide-tr-line">
                        @forelse(($report['popular_bots'] ?? []) as $i => $bot)
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-4 py-3 text-sm text-tr-muted">{{ $i + 1 }}</td>
                            <td class="px-4 py-3 text-sm text-tr-ink">{{ $bot['name'] ?? 'N/A' }}</td>
                            <td class="px-4 py-3 text-sm text-right text-tr-info font-semibold">{{ number_format($bot['messages_count'] ?? 0) }}</td>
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
@endsection
