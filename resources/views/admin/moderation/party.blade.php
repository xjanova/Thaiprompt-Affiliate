{{--
    แอดมิน: โปรไฟล์คะแนนรายคนรายบทบาท (admin.moderation.party)
    ตัวแปร: role, subject (User), displayName, summary, hasRole, reportsAgainst, reportsBy, blocksBy, blockedBy, bans
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
@php
    $modCatalog = \App\Services\Moderation\PartyCatalog::class;
    $modActiveBan = $bans->first(fn ($b) => $b->isActive());
@endphp
<div class="">
    @include('admin.moderation.partials.nav', ['heading' => $displayName.' ('.$modCatalog::roleLabel($role).')', 'icon' => 'fa-user'])

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach($modCatalog::ROLE_LABELS as $modRole => $modLabel)
            <a href="{{ route('admin.moderation.party', [$modRole, $subject->id]) }}"
               class="rounded-lg px-3 py-1.5 text-sm {{ $role === $modRole ? 'font-semibold text-white bg-tr-navy' : 'text-tr-ink ring-1 ring-tr-border bg-tr-surface' }}">ในฐานะ{{ $modLabel }}</a>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <section class="tr-card p-4 md:p-6">
                <p class="text-sm text-tr-muted">ผู้ใช้ ID {{ $subject->id }} · {{ $subject->email }}</p>
                @unless($hasRole)
                    <p class="mt-2 rounded-lg p-2 text-xs text-tr-warning bg-tr-warning-soft">ผู้ใช้นี้ยังไม่มีบทบาท{{ $modCatalog::roleLabel($role) }}บนแพลตฟอร์ม</p>
                @endunless
                <p class="mb-2 mt-4 text-4xl font-bold text-tr-ink">{{ $summary['score'] }}<span class="text-base font-normal text-tr-muted">/100</span></p>
                <x-moderation.reputation-badge :summary="$summary" :detail="true" />
                <p class="mt-3 text-xs text-tr-muted">ยืนยันแล้ว {{ $summary['upheld_total'] }} · รอตรวจ {{ $summary['open_total'] }} (นับครึ่ง สูงสุด -{{ \App\Services\Moderation\PartyReputationService::OPEN_DEDUCTION_CAP }})</p>
            </section>

            @include('admin.moderation.partials.ban-form', [
                'banUserId' => $subject->id,
                'banRole' => $role,
                'banName' => $displayName,
                'isBanned' => (bool) $modActiveBan,
                'banReason' => '',
            ])

            <section class="tr-card p-4 md:p-6">
                <h2 class="mb-3 text-base font-bold text-tr-ink"><i class="fas fa-ban mr-2 text-tr-gold-ink" aria-hidden="true"></i>ประวัติแบน</h2>
                @forelse($bans as $modBan)
                    <div class="border-b border-tr-border py-2 text-sm last:border-0">
                        <p class="text-tr-ink">{{ $modBan->reason }}</p>
                        <p class="text-xs text-tr-muted">
                            {{ $modBan->created_at?->format('d/m/Y') }} โดย {{ $modBan->admin?->name ?? '-' }} · ถึง {{ $modBan->banned_until?->format('d/m/Y H:i') ?? 'ถาวร' }}
                            @if($modBan->lifted_at) · ปลด {{ $modBan->lifted_at->format('d/m/Y') }} @endif
                        </p>
                    </div>
                @empty
                    <p class="text-sm text-tr-muted">ไม่เคยถูกแบน</p>
                @endforelse
            </section>
        </div>

        <div class="space-y-6 lg:col-span-2">
            <section class="tr-card p-4 md:p-6">
                <h2 class="mb-3 text-base font-bold text-tr-ink"><i class="fas fa-flag mr-2 text-tr-gold-ink" aria-hidden="true"></i>รายงานถึงคนนี้ ({{ $reportsAgainst->count() }})</h2>
                @forelse($reportsAgainst as $modReport)
                    <a href="{{ route('admin.moderation.reports.show', $modReport) }}" class="flex items-center justify-between gap-2 border-b border-tr-border py-2 text-sm last:border-0 hover:bg-tr-sunken">
                        <span class="text-tr-ink">#{{ $modReport->id }} · {{ $modReport->category_label }} · -{{ $modReport->penalty_points }} · จาก{{ $modCatalog::roleLabel($modReport->reporter_role) }} {{ $modReport->reporter?->name }} · {{ $modReport->created_at?->format('d/m/Y') }}</span>
                        @include('admin.moderation.partials.status-pill', ['status' => $modReport->status])
                    </a>
                @empty
                    <p class="text-sm text-tr-muted">ไม่มี</p>
                @endforelse
            </section>

            <section class="tr-card p-4 md:p-6">
                <h2 class="mb-3 text-base font-bold text-tr-ink"><i class="fas fa-paper-plane mr-2 text-tr-gold-ink" aria-hidden="true"></i>รายงานที่คนนี้ส่ง ({{ $reportsBy->count() }})</h2>
                @forelse($reportsBy as $modReport)
                    <a href="{{ route('admin.moderation.reports.show', $modReport) }}" class="flex items-center justify-between gap-2 border-b border-tr-border py-2 text-sm last:border-0 hover:bg-tr-sunken">
                        <span class="text-tr-ink">#{{ $modReport->id }} · {{ $modCatalog::roleLabel($modReport->target_role) }} {{ $modReport->target?->name }} · {{ $modReport->category_label }}</span>
                        @include('admin.moderation.partials.status-pill', ['status' => $modReport->status])
                    </a>
                @empty
                    <p class="text-sm text-tr-muted">ไม่มี</p>
                @endforelse
            </section>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <section class="tr-card p-4 md:p-6">
                    <h2 class="mb-3 text-base font-bold text-tr-ink"><i class="fas fa-user-slash mr-2 text-tr-gold-ink" aria-hidden="true"></i>คนนี้บล็อก ({{ $blocksBy->count() }})</h2>
                    @forelse($blocksBy as $modBlock)
                        <p class="border-b border-tr-border py-1.5 text-sm text-tr-ink last:border-0">{{ $modCatalog::roleLabel($modBlock->blocked_role) }} {{ $modBlock->blocked?->name ?? '#'.$modBlock->blocked_user_id }}</p>
                    @empty
                        <p class="text-sm text-tr-muted">ไม่มี</p>
                    @endforelse
                </section>
                <section class="tr-card p-4 md:p-6">
                    <h2 class="mb-3 text-base font-bold text-tr-ink"><i class="fas fa-user-lock mr-2 text-tr-gold-ink" aria-hidden="true"></i>ถูกบล็อกโดย ({{ $blockedBy->count() }})</h2>
                    @forelse($blockedBy as $modBlock)
                        <p class="border-b border-tr-border py-1.5 text-sm text-tr-ink last:border-0">{{ $modCatalog::roleLabel($modBlock->blocker_role) }} {{ $modBlock->blocker?->name ?? '#'.$modBlock->blocker_user_id }} @if($modBlock->reason)<span class="text-xs text-tr-muted">— {{ $modBlock->reason }}</span>@endif</p>
                    @empty
                        <p class="text-sm text-tr-muted">ไม่มี</p>
                    @endforelse
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
