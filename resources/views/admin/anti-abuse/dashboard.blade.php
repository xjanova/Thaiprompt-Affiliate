{{--
    Admin Dashboard - ศูนย์ป้องกันการกลั่นแกล้ง
    แสดงสถิติและข้อมูลสำคัญของระบบ Anti-Abuse
--}}
@extends('layouts.admin-v3')

@section('title', 'ศูนย์ป้องกันการกลั่นแกล้ง')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">
                <i class="fas fa-shield-alt text-tr-danger mr-3"></i>
                ศูนย์ป้องกันการกลั่นแกล้ง
            </h1>
            <p class="mt-1 text-sm text-tr-muted">
                จัดการข้อร้องเรียน, คะแนนความน่าเชื่อถือ, และค่าปรับ
            </p>
        </div>

        <div class="flex gap-3">
            <a href="{{ route('admin.anti-abuse.disputes') }}"
               class="inline-flex items-center gap-2 px-4 py-2 hover:opacity-90 text-white rounded-lg font-medium transition-colors bg-tr-danger-fill">
                <i class="fas fa-exclamation-triangle"></i>
                ข้อร้องเรียน
                @if($stats['pending_disputes'] > 0)
                    <span class="text-tr-danger text-xs font-bold px-2 py-0.5 rounded-full bg-tr-surface">{{ $stats['pending_disputes'] }}</span>
                @endif
            </a>
            <a href="{{ route('admin.anti-abuse.penalties') }}"
               class="inline-flex items-center gap-2 px-4 py-2 hover:opacity-90 text-white rounded-lg font-medium transition-colors bg-tr-warning-fill">
                <i class="fas fa-coins"></i>
                ค่าปรับ
            </a>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        {{-- Pending Disputes --}}
        <div class="rounded-xl p-6 border-l-4 border-tr-danger bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ข้อร้องเรียนรอดำเนินการ</p>
                    <p class="text-3xl font-bold text-tr-ink">{{ $stats['pending_disputes'] }}</p>
                </div>
                <div class="p-3 rounded-full bg-tr-danger-soft">
                    <i class="fas fa-exclamation-circle text-2xl text-tr-danger"></i>
                </div>
            </div>
            @if($stats['high_priority_disputes'] > 0)
                <p class="mt-2 text-xs text-tr-danger font-medium">
                    <i class="fas fa-fire mr-1"></i>
                    {{ $stats['high_priority_disputes'] }} รายการด่วน
                </p>
            @endif
        </div>

        {{-- Pending Penalties --}}
        <div class="rounded-xl p-6 border-l-4 border-tr-warning bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ค่าปรับรอเรียกเก็บ</p>
                    <p class="text-3xl font-bold text-tr-ink">฿{{ number_format($stats['total_penalty_amount'], 0) }}</p>
                </div>
                <div class="p-3 rounded-full bg-tr-warning-soft">
                    <i class="fas fa-coins text-2xl text-tr-warning"></i>
                </div>
            </div>
            <p class="mt-2 text-xs text-tr-muted">
                {{ $stats['pending_penalties'] }} รายการ
            </p>
        </div>

        {{-- Problem Users --}}
        <div class="rounded-xl p-6 border-l-4 border-tr-warning bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ผู้ใช้ที่ต้องจับตา</p>
                    <p class="text-3xl font-bold text-tr-ink">{{ $stats['warning_users'] }}</p>
                </div>
                <div class="p-3 rounded-full bg-tr-warning-soft">
                    <i class="fas fa-user-exclamation text-2xl text-tr-warning"></i>
                </div>
            </div>
            <p class="mt-2 text-xs text-tr-muted">
                ระดับ Warning
            </p>
        </div>

        {{-- Banned Users --}}
        <div class="rounded-xl p-6 border-l-4 border-tr-border bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ถูกระงับ/แบน</p>
                    <p class="text-3xl font-bold text-tr-ink">{{ $stats['suspended_users'] + $stats['banned_users'] }}</p>
                </div>
                <div class="p-3 rounded-full bg-tr-sunken">
                    <i class="fas fa-user-slash text-2xl text-tr-muted"></i>
                </div>
            </div>
            <p class="mt-2 text-xs text-tr-muted">
                {{ $stats['suspended_users'] }} ระงับ / {{ $stats['banned_users'] }} แบน
            </p>
        </div>
    </div>

    {{-- Quick Actions --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <a href="{{ route('admin.anti-abuse.disputes', ['status' => 'pending']) }}"
           class="flex items-center gap-3 p-4 rounded-xl shadow transition-shadow bg-tr-surface">
            <div class="p-2 rounded-lg bg-tr-danger-soft">
                <i class="fas fa-clock text-tr-danger"></i>
            </div>
            <div>
                <p class="font-medium text-tr-ink">รอตรวจสอบ</p>
                <p class="text-sm text-tr-muted">{{ $stats['pending_disputes'] }} รายการ</p>
            </div>
        </a>

        <a href="{{ route('admin.anti-abuse.disputes', ['status' => 'investigating']) }}"
           class="flex items-center gap-3 p-4 rounded-xl shadow transition-shadow bg-tr-surface">
            <div class="p-2 rounded-lg bg-tr-info-soft">
                <i class="fas fa-search text-tr-info"></i>
            </div>
            <div>
                <p class="font-medium text-tr-ink">กำลังสอบสวน</p>
                <p class="text-sm text-tr-muted">{{ $stats['investigating_disputes'] }} รายการ</p>
            </div>
        </a>

        <a href="{{ route('admin.anti-abuse.trust-scores', ['trust_level' => 'warning']) }}"
           class="flex items-center gap-3 p-4 rounded-xl shadow transition-shadow bg-tr-surface">
            <div class="p-2 rounded-lg bg-tr-warning-soft">
                <i class="fas fa-exclamation-triangle text-tr-warning"></i>
            </div>
            <div>
                <p class="font-medium text-tr-ink">Warning Level</p>
                <p class="text-sm text-tr-muted">{{ $stats['warning_users'] }} คน</p>
            </div>
        </a>

        <a href="{{ route('admin.anti-abuse.blocks') }}"
           class="flex items-center gap-3 p-4 rounded-xl shadow transition-shadow bg-tr-surface">
            <div class="p-2 rounded-lg bg-tr-raised">
                <i class="fas fa-ban text-tr-gold-ink"></i>
            </div>
            <div>
                <p class="font-medium text-tr-ink">Block ที่ใช้งาน</p>
                <p class="text-sm text-tr-muted">{{ $stats['active_blocks'] }} รายการ</p>
            </div>
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Recent Disputes --}}
        <div class="rounded-xl overflow-hidden bg-tr-surface">
            <div class="p-6 border-b border-tr-border">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-tr-ink">
                        <i class="fas fa-exclamation-triangle text-tr-danger mr-2"></i>
                        ข้อร้องเรียนล่าสุด
                    </h2>
                    <a href="{{ route('admin.anti-abuse.disputes') }}" class="text-sm text-tr-gold-ink hover:text-tr-gold-ink">
                        ดูทั้งหมด <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
            </div>
            <div class="divide-y divide-tr-line">
                @forelse($recentDisputes as $dispute)
                    <a href="{{ route('admin.anti-abuse.disputes.show', $dispute) }}"
                       class="block p-4 hover:bg-tr-sunken transition-colors">
                        <div class="flex items-start gap-4">
                            <div class="flex-shrink-0">
                                @switch($dispute->priority)
                                    @case('critical')
                                        <div class="p-2 rounded-full bg-tr-danger-soft">
                                            <i class="fas fa-fire text-tr-danger"></i>
                                        </div>
                                        @break
                                    @case('high')
                                        <div class="p-2 rounded-full bg-tr-warning-soft">
                                            <i class="fas fa-exclamation text-tr-warning"></i>
                                        </div>
                                        @break
                                    @default
                                        <div class="p-2 rounded-full bg-tr-sunken">
                                            <i class="fas fa-flag text-tr-muted"></i>
                                        </div>
                                @endswitch
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-tr-ink truncate">
                                        {{ $dispute->title }}
                                    </span>
                                    <span class="flex-shrink-0 px-2 py-0.5 text-xs rounded-full @if($dispute->status === 'pending') text-tr-warning bg-tr-warning-soft @elseif($dispute->status === 'investigating') text-tr-info bg-tr-info-soft @else text-tr-ink bg-tr-sunken @endif">
                                        {{ $dispute->getStatusLabel() }}
                                    </span>
                                </div>
                                <p class="text-sm text-tr-muted">
                                    {{ $dispute->dispute_number }} - {{ $dispute->getDisputeTypeLabel() }}
                                </p>
                                <p class="text-xs text-tr-muted mt-1">
                                    {{ $dispute->created_at->diffForHumans() }}
                                </p>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="p-8 text-center text-tr-muted">
                        <i class="fas fa-check-circle text-4xl text-tr-success mb-2"></i>
                        <p>ไม่มีข้อร้องเรียนใหม่</p>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Problem Users --}}
        <div class="rounded-xl overflow-hidden bg-tr-surface">
            <div class="p-6 border-b border-tr-border">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-tr-ink">
                        <i class="fas fa-user-exclamation text-tr-warning mr-2"></i>
                        ผู้ใช้ที่ต้องจับตา
                    </h2>
                    <a href="{{ route('admin.anti-abuse.trust-scores', ['low_score' => 1]) }}" class="text-sm text-tr-gold-ink hover:text-tr-gold-ink">
                        ดูทั้งหมด <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
            </div>
            <div class="divide-y divide-tr-line">
                @forelse($problemUsers as $ts)
                    <a href="{{ route('admin.anti-abuse.trust-scores.show', $ts) }}"
                       class="block p-4 hover:bg-tr-sunken transition-colors">
                        <div class="flex items-center gap-4">
                            <div class="flex-shrink-0">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                    {{ substr($ts->user?->name ?? $ts->provider?->display_name ?? '?', 0, 1) }}
                                </div>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-medium text-tr-ink truncate">
                                    {{ $ts->user?->name ?? $ts->provider?->display_name ?? 'N/A' }}
                                </p>
                                <p class="text-sm text-tr-muted">
                                    {{ $ts->entity_type === 'user' ? 'ลูกค้า' : 'ผู้ให้บริการ' }}
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="text-lg font-bold @if($ts->trust_score >= 60) text-tr-success @elseif($ts->trust_score >= 40) text-tr-warning @else text-tr-danger @endif">
                                    {{ number_format($ts->trust_score, 0) }}
                                </p>
                                <span class="text-xs px-2 py-0.5 rounded-full @if($ts->trust_level === 'warning') text-tr-warning bg-tr-warning-soft @elseif($ts->trust_level === 'restricted') text-tr-warning bg-tr-warning-soft @elseif($ts->trust_level === 'suspended') text-tr-danger bg-tr-danger-soft @else text-tr-ink bg-tr-sunken @endif">
                                    {{ $ts->getTrustLevelLabel() }}
                                </span>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="p-8 text-center text-tr-muted">
                        <i class="fas fa-check-circle text-4xl text-tr-success mb-2"></i>
                        <p>ไม่มีผู้ใช้ที่มีปัญหา</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Pending Penalties --}}
    @if($pendingPenalties->count() > 0)
        <div class="rounded-xl overflow-hidden bg-tr-surface">
            <div class="p-6 border-b border-tr-border">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-tr-ink">
                        <i class="fas fa-coins text-tr-warning mr-2"></i>
                        ค่าปรับรอดำเนินการ
                    </h2>
                    <a href="{{ route('admin.anti-abuse.penalties', ['status' => 'pending']) }}" class="text-sm text-tr-gold-ink hover:text-tr-gold-ink">
                        ดูทั้งหมด <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-tr-line">
                    <thead class="bg-tr-sunken">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Booking</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ถูกปรับ</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ประเภท</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">จำนวน</th>
                            <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line">
                        @foreach($pendingPenalties as $penalty)
                            <tr class="hover:bg-tr-sunken">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="font-mono text-sm text-tr-ink">
                                        {{ $penalty->booking?->booking_number ?? '-' }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="text-sm text-tr-ink">
                                        {{ $penalty->user?->name ?? $penalty->provider?->display_name ?? '-' }}
                                    </span>
                                    <span class="text-xs text-tr-muted ml-1">
                                        ({{ $penalty->penalized_type === 'user' ? 'ลูกค้า' : 'ผู้ให้บริการ' }})
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="text-sm text-tr-muted">
                                        {{ $penalty->getPenaltyTypeLabel() }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <span class="text-lg font-bold text-tr-warning">
                                        ฿{{ number_format($penalty->penalty_amount, 2) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                    <div class="flex items-center justify-center gap-2">
                                        <form action="{{ route('admin.anti-abuse.penalties.charge', $penalty) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    onclick="return confirm('ยืนยันการหักเงินค่าปรับ ฿{{ number_format($penalty->penalty_amount) }}?')"
                                                    class="px-3 py-1 hover:opacity-90 text-white text-xs rounded-lg bg-tr-success-fill">
                                                <i class="fas fa-check mr-1"></i>เรียกเก็บ
                                            </button>
                                        </form>
                                        {{-- การยกเว้นต้องระบุเหตุผล จึงพาไปหน้ารายการค่าปรับที่มีฟอร์มกรอกเหตุผล --}}
                                        <a href="{{ route('admin.anti-abuse.penalties', ['status' => 'pending']) }}"
                                           class="px-3 py-1 hover:bg-tr-sunken text-xs rounded-lg bg-tr-surface border border-tr-border text-tr-ink">
                                            <i class="fas fa-times mr-1"></i>ยกเว้น
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
