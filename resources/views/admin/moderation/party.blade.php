{{--
    แอดมิน: โปรไฟล์คะแนนรายคนรายบทบาท (admin.moderation.party)
    ตัวแปร: role, subject (User), displayName, summary, hasRole, reportsAgainst, reportsBy, blocksBy, blockedBy, bans
--}}
@extends('layouts.admin-v3')

@section('title', $pageTitle)

@section('content')
@php
    $modCatalog = \App\Services\Moderation\PartyCatalog::class;
    $modActiveBan = $bans->first(fn ($b) => $b->isActive());
@endphp
<div class="container mx-auto px-4 py-8">
    @include('admin.moderation.partials.nav', ['heading' => '👤 '.$displayName.' ('.$modCatalog::roleLabel($role).')'])

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach($modCatalog::ROLE_LABELS as $modRole => $modLabel)
            <a href="{{ route('admin.moderation.party', [$modRole, $subject->id]) }}"
               class="rounded-lg px-3 py-1.5 text-sm {{ $role === $modRole ? 'bg-purple-600 font-semibold text-white' : 'bg-white text-gray-700 ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700' }}">ในฐานะ{{ $modLabel }}</a>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                <p class="text-sm text-gray-500 dark:text-gray-400">ผู้ใช้ ID {{ $subject->id }} · {{ $subject->email }}</p>
                @unless($hasRole)
                    <p class="mt-2 rounded-lg bg-amber-50 p-2 text-xs text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">ผู้ใช้นี้ยังไม่มีบทบาท{{ $modCatalog::roleLabel($role) }}บนแพลตฟอร์ม</p>
                @endunless
                <p class="mb-2 mt-4 text-4xl font-bold text-gray-900 dark:text-white">{{ $summary['score'] }}<span class="text-base font-normal text-gray-500">/100</span></p>
                <x-moderation.reputation-badge :summary="$summary" :detail="true" />
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">ยืนยันแล้ว {{ $summary['upheld_total'] }} · รอตรวจ {{ $summary['open_total'] }} (นับครึ่ง สูงสุด -{{ \App\Services\Moderation\PartyReputationService::OPEN_DEDUCTION_CAP }})</p>
            </section>

            @include('admin.moderation.partials.ban-form', [
                'banUserId' => $subject->id,
                'banRole' => $role,
                'banName' => $displayName,
                'isBanned' => (bool) $modActiveBan,
                'banReason' => '',
            ])

            <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                <h2 class="mb-3 text-base font-bold text-gray-900 dark:text-white">ประวัติแบน</h2>
                @forelse($bans as $modBan)
                    <div class="border-b border-gray-100 py-2 text-sm last:border-0 dark:border-gray-700">
                        <p class="text-gray-800 dark:text-gray-100">{{ $modBan->reason }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $modBan->created_at?->format('d/m/Y') }} โดย {{ $modBan->admin?->name ?? '-' }} · ถึง {{ $modBan->banned_until?->format('d/m/Y H:i') ?? 'ถาวร' }}
                            @if($modBan->lifted_at) · ปลด {{ $modBan->lifted_at->format('d/m/Y') }} @endif
                        </p>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">ไม่เคยถูกแบน</p>
                @endforelse
            </section>
        </div>

        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                <h2 class="mb-3 text-base font-bold text-gray-900 dark:text-white">รายงานถึงคนนี้ ({{ $reportsAgainst->count() }})</h2>
                @forelse($reportsAgainst as $modReport)
                    <a href="{{ route('admin.moderation.reports.show', $modReport) }}" class="flex items-center justify-between gap-2 border-b border-gray-100 py-2 text-sm last:border-0 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/50">
                        <span class="text-gray-800 dark:text-gray-100">#{{ $modReport->id }} · {{ $modReport->category_label }} · -{{ $modReport->penalty_points }} · จาก{{ $modCatalog::roleLabel($modReport->reporter_role) }} {{ $modReport->reporter?->name }} · {{ $modReport->created_at?->format('d/m/Y') }}</span>
                        @include('admin.moderation.partials.status-pill', ['status' => $modReport->status])
                    </a>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">ไม่มี</p>
                @endforelse
            </section>

            <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                <h2 class="mb-3 text-base font-bold text-gray-900 dark:text-white">รายงานที่คนนี้ส่ง ({{ $reportsBy->count() }})</h2>
                @forelse($reportsBy as $modReport)
                    <a href="{{ route('admin.moderation.reports.show', $modReport) }}" class="flex items-center justify-between gap-2 border-b border-gray-100 py-2 text-sm last:border-0 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/50">
                        <span class="text-gray-800 dark:text-gray-100">#{{ $modReport->id }} · {{ $modCatalog::roleLabel($modReport->target_role) }} {{ $modReport->target?->name }} · {{ $modReport->category_label }}</span>
                        @include('admin.moderation.partials.status-pill', ['status' => $modReport->status])
                    </a>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">ไม่มี</p>
                @endforelse
            </section>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                    <h2 class="mb-3 text-base font-bold text-gray-900 dark:text-white">คนนี้บล็อก ({{ $blocksBy->count() }})</h2>
                    @forelse($blocksBy as $modBlock)
                        <p class="border-b border-gray-100 py-1.5 text-sm text-gray-800 last:border-0 dark:border-gray-700 dark:text-gray-100">{{ $modCatalog::roleLabel($modBlock->blocked_role) }} {{ $modBlock->blocked?->name ?? '#'.$modBlock->blocked_user_id }}</p>
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">ไม่มี</p>
                    @endforelse
                </section>
                <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                    <h2 class="mb-3 text-base font-bold text-gray-900 dark:text-white">ถูกบล็อกโดย ({{ $blockedBy->count() }})</h2>
                    @forelse($blockedBy as $modBlock)
                        <p class="border-b border-gray-100 py-1.5 text-sm text-gray-800 last:border-0 dark:border-gray-700 dark:text-gray-100">{{ $modCatalog::roleLabel($modBlock->blocker_role) }} {{ $modBlock->blocker?->name ?? '#'.$modBlock->blocker_user_id }} @if($modBlock->reason)<span class="text-xs text-gray-500">— {{ $modBlock->reason }}</span>@endif</p>
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">ไม่มี</p>
                    @endforelse
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
