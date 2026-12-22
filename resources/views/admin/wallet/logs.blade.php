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
    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.wallet.logs')">
            <select name="action" class="tr-select" aria-label="การกระทำ">
                <option value="">ทุกการกระทำ</option>
                @foreach(['transaction_success' => 'ธุรกรรมสำเร็จ', 'transaction_failed' => 'ธุรกรรมล้มเหลว', 'pin_changed' => 'เปลี่ยน PIN', 'pin_failed' => 'PIN ไม่ถูกต้อง', 'wallet_locked' => 'ล็อกกระเป๋าเงิน', 'suspicious_activity' => 'กิจกรรมน่าสงสัย'] as $key => $label)
                    <option value="{{ $key }}" {{ request('action') == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <select name="severity" class="tr-select" aria-label="ระดับความสำคัญ">
                <option value="">ทุกระดับ</option>
                @foreach(['info' => 'ทั่วไป', 'warning' => 'คำเตือน', 'critical' => 'ร้ายแรง'] as $key => $label)
                    <option value="{{ $key }}" {{ request('severity') == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>
        <div class="px-4 md:px-[22px]">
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
        </div>
    </section>

    {{ $logs->links('components.royal.pagination') }}
</div>
@endsection
