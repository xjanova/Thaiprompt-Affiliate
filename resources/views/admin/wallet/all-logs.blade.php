@extends('layouts.admin-royal')

@section('title', 'Activity Logs ทั้งหมด')

@section('content')
<x-royal.page-header title="Activity Logs ทั้งหมด" icon="fa-clipboard-list" sub="ติดตามกิจกรรมและความปลอดภัยของกระเป๋าเงิน" :back="route('admin.wallet.all')" />

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="Logs วันนี้" :value="number_format($stats['total_today'])" icon="fa-clipboard-list" tone="info" class="col-span-2 lg:col-span-1" />
        <x-royal.kpi label="Critical วันนี้" :value="number_format($stats['critical_today'])" icon="fa-circle-exclamation" tone="danger" />
        <x-royal.kpi label="Warning วันนี้" :value="number_format($stats['warning_today'])" icon="fa-triangle-exclamation" tone="warning" />
    </div>

    <form method="GET" action="{{ route('admin.wallet.all-logs') }}" class="tr-card tr-filter grid-cols-1 sm:grid-cols-2 lg:grid-cols-5" aria-label="กรองข้อมูล">
        @if(request('wallet_id')){{-- มาจากหน้ากระเป๋าใบเดียว: กรองซ้ำแล้วยังอยู่ที่ใบเดิม --}}
            <input type="hidden" name="wallet_id" value="{{ request('wallet_id') }}">
        @endif
        <div>
            <label for="f_search" class="tr-label">ค้นหา</label>
            <input id="f_search" type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="ค้นหา..." class="tr-input">
        </div>
        <div>
            <label for="f_action" class="tr-label">ประเภท Action</label>
            <select id="f_action" name="action" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach($actionTypes as $key => $label)
                    <option value="{{ $key }}" {{ ($filters['action'] ?? '') == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="f_severity" class="tr-label">ระดับ</label>
            <select id="f_severity" name="severity" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="info" {{ ($filters['severity'] ?? '') == 'info' ? 'selected' : '' }}>Info</option>
                <option value="warning" {{ ($filters['severity'] ?? '') == 'warning' ? 'selected' : '' }}>Warning</option>
                <option value="critical" {{ ($filters['severity'] ?? '') == 'critical' ? 'selected' : '' }}>Critical</option>
            </select>
        </div>
        <div>
            <label for="f_from" class="tr-label">จากวันที่</label>
            <input id="f_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
            <a href="{{ route('admin.wallet.all-logs') }}" class="tr-btn">ล้าง</a>
        </div>
    </form>

    <section class="tr-card">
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
                            <td data-label="วันที่" class="whitespace-nowrap">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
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
