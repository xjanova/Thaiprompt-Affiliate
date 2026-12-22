@extends('layouts.admin-royal')

@section('title', 'ประวัติความปลอดภัย')

@php
    // ไอคอนตามการกระทำ (แทนอีโมจิของโมเดล)
    $actionIcons = [
        'login' => 'fa-right-to-bracket', 'logout' => 'fa-right-from-bracket', 'transaction_attempt' => 'fa-hourglass-half',
        'transaction_success' => 'fa-circle-check', 'transaction_failed' => 'fa-circle-xmark', 'pin_changed' => 'fa-key',
        'pin_failed' => 'fa-ban', 'two_factor_enabled' => 'fa-shield-halved', 'two_factor_disabled' => 'fa-shield',
        'wallet_locked' => 'fa-lock', 'wallet_unlocked' => 'fa-lock-open', 'suspicious_activity' => 'fa-triangle-exclamation', 'settings_changed' => 'fa-gear',
    ];
@endphp

@section('content')
<x-royal.page-header title="ประวัติความปลอดภัย" icon="fa-shield-halved" sub="บันทึกกิจกรรมและการแจ้งเตือนด้านความปลอดภัย" :back="route('admin.wallet.index')" />

<div class="space-y-4 md:space-y-5">
    <form method="GET" class="tr-card tr-filter grid-cols-1 sm:grid-cols-3">
        <div>
            <label for="f_action" class="tr-label">การกระทำ</label>
            <select id="f_action" name="action" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="transaction_success" {{ request('action') == 'transaction_success' ? 'selected' : '' }}>ธุรกรรมสำเร็จ</option>
                <option value="transaction_failed" {{ request('action') == 'transaction_failed' ? 'selected' : '' }}>ธุรกรรมล้มเหลว</option>
                <option value="pin_changed" {{ request('action') == 'pin_changed' ? 'selected' : '' }}>เปลี่ยน PIN</option>
                <option value="pin_failed" {{ request('action') == 'pin_failed' ? 'selected' : '' }}>PIN ไม่ถูกต้อง</option>
                <option value="wallet_locked" {{ request('action') == 'wallet_locked' ? 'selected' : '' }}>ล็อกกระเป๋าเงิน</option>
                <option value="suspicious_activity" {{ request('action') == 'suspicious_activity' ? 'selected' : '' }}>กิจกรรมน่าสงสัย</option>
            </select>
        </div>
        <div>
            <label for="f_severity" class="tr-label">ระดับความสำคัญ</label>
            <select id="f_severity" name="severity" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="info" {{ request('severity') == 'info' ? 'selected' : '' }}>ทั่วไป</option>
                <option value="warning" {{ request('severity') == 'warning' ? 'selected' : '' }}>คำเตือน</option>
                <option value="critical" {{ request('severity') == 'critical' ? 'selected' : '' }}>ร้ายแรง</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
            <a href="{{ route('admin.wallet.logs') }}" class="tr-btn">ล้างตัวกรอง</a>
        </div>
    </form>

    <x-royal.card>
        @forelse($logs as $log)
            <div class="flex items-start gap-3 py-4 {{ $loop->first ? '' : 'border-t border-tr-border' }}">
                <i class="fas {{ $actionIcons[$log->action] ?? 'fa-circle-info' }} mt-1 w-5 text-center text-tr-gold-ink" aria-hidden="true"></i>
                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <b>{{ $log->action_label }}</b>
                        <x-royal.status :tone="['critical' => 'danger', 'warning' => 'warning', 'info' => 'info'][$log->severity] ?? 'neutral'"
                                        :icon="['critical' => 'fa-circle-exclamation', 'warning' => 'fa-triangle-exclamation'][$log->severity] ?? 'fa-circle-info'"
                                        :label="$log->severity_label" />
                    </div>
                    <p class="m-0 mt-1 text-tr-muted break-words">{{ $log->description }}</p>
                    <p class="m-0 mt-2 tr-hint flex flex-wrap gap-4">
                        <span><i class="fas fa-clock" aria-hidden="true"></i> {{ $log->created_at->format('d/m/Y H:i:s') }}</span>
                        <span><i class="fas fa-globe" aria-hidden="true"></i> {{ $log->ip_address }}</span>
                    </p>
                    @if($log->metadata)
                        <details class="mt-2">
                            <summary class="tr-link cursor-pointer">ดูรายละเอียด</summary>
                            <pre class="tr-code mt-2 p-3 rounded-lg bg-tr-sunken overflow-auto">{{ json_encode($log->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                        </details>
                    @endif
                </div>
            </div>
        @empty
            <x-royal.empty icon="fa-clipboard-list" title="ไม่พบบันทึก" />
        @endforelse
    </x-royal.card>

    {{ $logs->links('components.royal.pagination') }}
</div>
@endsection
