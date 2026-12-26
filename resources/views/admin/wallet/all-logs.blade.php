@extends('layouts.admin-royal')

@section('title', 'Activity Logs ทั้งหมด')

@section('content')
<x-royal.page-header title="Activity Logs ทั้งหมด" icon="fa-clipboard-list" sub="ติดตามกิจกรรมและความปลอดภัยของกระเป๋าเงิน" :back="route('admin.wallet.all')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'Logs วันนี้', 'value' => number_format($stats['total_today']), 'icon' => 'fa-clipboard-list', 'tone' => 'info'],
        ['label' => 'Critical วันนี้', 'value' => number_format($stats['critical_today']), 'icon' => 'fa-circle-exclamation', 'tone' => 'danger'],
        ['label' => 'Warning วันนี้', 'value' => number_format($stats['warning_today']), 'icon' => 'fa-triangle-exclamation', 'tone' => 'warning'],
    ]" />

    @php
        $severity = (string) ($filters['severity'] ?? '');
        $keepQuery = request()->except(['severity', 'page']);
        $tabs = [['label' => 'ทั้งหมด', 'href' => route('admin.wallet.all-logs', $keepQuery), 'active' => $severity === '', 'count' => $severityCounts->sum(), 'icon' => 'fa-list']];
        foreach (['info' => ['Info', 'fa-circle-info'], 'warning' => ['Warning', 'fa-triangle-exclamation'], 'critical' => ['Critical', 'fa-circle-exclamation']] as $key => $meta) {
            $tabs[] = ['label' => $meta[0], 'href' => route('admin.wallet.all-logs', $keepQuery + ['severity' => $key]), 'active' => $severity === $key, 'count' => (int) ($severityCounts[$key] ?? 0), 'icon' => $meta[1]];
        }
    @endphp

    <section class="tr-card">
        <x-royal.tabs label="ระดับความสำคัญ" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.wallet.all-logs')" search="search" placeholder="ค้นหา..." :keep="['severity']">
            {{-- มาจากหน้ากระเป๋าใบเดียว: กรองซ้ำแล้วยังอยู่ที่ใบเดิม --}}
            @if(request('wallet_id'))<input type="hidden" name="wallet_id" value="{{ request('wallet_id') }}">@endif
            <select name="action" class="tr-select" aria-label="ประเภท Action">
                <option value="">ทุก Action</option>
                @foreach($actionTypes as $key => $label)
                    <option value="{{ $key }}" {{ ($filters['action'] ?? '') == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input" aria-label="จากวันที่" title="จากวันที่">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ระดับ</th><th>ผู้ใช้</th><th>Action</th><th>รายละเอียด</th><th>IP Address</th><th>วันที่</th><th class="act">การจัดการ</th></tr></thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td data-label="ระดับ">
                                <x-royal.status :tone="$log->severity == 'critical' ? 'danger' : ($log->severity == 'warning' ? 'warning' : 'info')"
                                                :icon="$log->severity == 'critical' ? 'fa-circle-exclamation' : ($log->severity == 'warning' ? 'fa-triangle-exclamation' : 'fa-circle-info')"
                                                :label="ucfirst($log->severity)" />
                            </td>
                            <td data-label="ผู้ใช้">
                                <span>{{ $log->wallet->user->name ?? 'N/A' }}<span class="sub">{{ $log->wallet->user->email ?? 'N/A' }}</span></span>
                            </td>
                            <td data-label="Action">{{ $actionTypes[$log->action] ?? $log->action }}</td>
                            <td data-label="รายละเอียด">{{ Str::limit($log->description, 50) }}</td>
                            <td data-label="IP Address"><span class="tr-code">{{ $log->ip_address ?? 'N/A' }}</span></td>
                            <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $log->created_at->format('d/m/Y') }}<span class="sub">{{ $log->created_at->format('H:i') }} น.</span></span></td>
                            <td class="act"><a href="{{ route('admin.wallet.show', $log->wallet_id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-wallet" aria-hidden="true"></i> ดูกระเป๋า</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty icon="fa-inbox" title="ไม่พบ logs" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $logs->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
