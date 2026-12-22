{{--
    แอดมิน: รายงานข้ามฝ่ายทั้งหมด (admin.moderation.reports.index) — โต๊ะอนุมัติ
    ตัวแปร: reports (paginator), filters, counts (status => จำนวน), activeBans, blocksTotal
    การตัดสิน/แบนทำในหน้ารายละเอียด (รายละเอียดมากเกินแผง)
--}}
@extends('layouts.admin-royal')

@section('title', 'รายงานข้ามฝ่าย')

@php
    $modCatalog = \App\Services\Moderation\PartyCatalog::class;
    $modAllCategories = collect($modCatalog::CATEGORIES)
        ->flatMap(fn ($cats, $role) => collect($cats)->map(fn ($c, $key) => ['key' => $key, 'label' => $c[0]]))
        ->unique('key')->values();
    $statusTone = [
        'open' => ['warning', 'fa-clock'],
        'upheld' => ['danger', 'fa-circle-check'],
        'dismissed' => ['neutral', 'fa-circle-xmark'],
        'voided' => ['success', 'fa-rotate-left'],
    ];
    $keep = array_filter(\Illuminate\Support\Arr::only($filters, ['role', 'category', 'user_id']));
    $tabs = [['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => route('admin.moderation.reports.index', $keep), 'active' => ! $filters['status'], 'count' => array_sum($counts)]];
    foreach ($modCatalog::STATUS_LABELS as $modStatus => $modLabel) {
        $tabs[] = [
            'label' => $modLabel, 'icon' => $statusTone[$modStatus][1] ?? 'fa-circle-info',
            'href' => route('admin.moderation.reports.index', $keep + ['status' => $modStatus]),
            'active' => $filters['status'] === $modStatus, 'count' => $counts[$modStatus] ?? 0, 'hot' => $modStatus === 'open',
        ];
    }
@endphp

@section('content')
<x-royal.page-header title="รายงานข้ามฝ่าย" icon="fa-flag" sub="ผู้ซื้อ · ร้าน · ไรเดอร์ รายงาน/บล็อกกันได้ แอดมินตัดสิน ปลดคะแนน และแบนรายบทบาท">
    <a href="{{ route('admin.moderation.bans.index') }}" class="tr-btn"><i class="fas fa-ban" aria-hidden="true"></i> แบน</a>
    <a href="{{ route('admin.moderation.blocks.index') }}" class="tr-btn"><i class="fas fa-user-slash" aria-hidden="true"></i> การบล็อก</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => $modCatalog::STATUS_LABELS['open'] ?? 'รอตัดสิน', 'value' => number_format($counts['open'] ?? 0), 'unit' => 'รายงาน', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'แบนที่มีผล', 'value' => number_format($activeBans), 'unit' => 'ราย', 'icon' => 'fa-ban', 'tone' => 'danger', 'href' => route('admin.moderation.bans.index')],
        ['label' => 'การบล็อก', 'value' => number_format($blocksTotal), 'unit' => 'รายการ', 'icon' => 'fa-user-slash', 'href' => route('admin.moderation.blocks.index')],
    ]" />

    @if($reports->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะรายงาน" :items="$tabs" />
            @include('admin.moderation.reports._filters')
            <x-royal.empty icon="fa-flag" title="ไม่มีรายงาน" />
        </section>
        {{ $reports->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$reports->pluck('id')" title="สรุปรายงาน" icon="fa-flag">
        <section class="tr-card">
            <x-royal.tabs label="สถานะรายงาน" :items="$tabs" />
            @include('admin.moderation.reports._filters')
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ถูกรายงาน</th><th>หัวข้อ</th><th class="num">คะแนน</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @foreach($reports as $modReport)
                            <tr data-row="{{ $modReport->id }}">
                                <td data-label="ผู้ถูกรายงาน"><span><button type="button" class="tr-rowlink" data-open="{{ $modReport->id }}">{{ $modReport->target?->name ?? '#'.$modReport->target_user_id }}</button><span class="sub">{{ $modCatalog::roleLabel($modReport->target_role) }} · {{ $modReport->created_at?->format('d/m/Y H:i') }}</span></span></td>
                                <td data-label="หัวข้อ">{{ $modReport->category_label }}</td>
                                <td data-label="คะแนน" class="num">-{{ $modReport->penalty_points }}</td>
                                <td data-label="สถานะ"><x-royal.status :tone="$statusTone[$modReport->status][0] ?? 'neutral'" :icon="$statusTone[$modReport->status][1] ?? 'fa-circle-info'" :label="$modCatalog::STATUS_LABELS[$modReport->status] ?? $modReport->status" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $reports->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($reports as $modReport)
                <div data-detail="{{ $modReport->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">#{{ $modReport->id }}</b>
                            <x-royal.status :tone="$statusTone[$modReport->status][0] ?? 'neutral'" :icon="$statusTone[$modReport->status][1] ?? 'fa-circle-info'" :label="$modCatalog::STATUS_LABELS[$modReport->status] ?? $modReport->status" />
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="tr-pill is-danger">{{ $modReport->category_label }}</span>
                            <span class="tr-hint">หัก {{ $modReport->penalty_points }} คะแนน</span>
                        </div>
                        <dl class="tr-dl">
                            <div><dt>ผู้รายงาน</dt><dd><a class="tr-link" href="{{ route('admin.moderation.party', [$modReport->reporter_role, $modReport->reporter_user_id]) }}">{{ $modReport->reporter?->name ?? '#'.$modReport->reporter_user_id }}</a><span class="block tr-hint">{{ $modCatalog::roleLabel($modReport->reporter_role) }}</span></dd></div>
                            <div><dt>ผู้ถูกรายงาน</dt><dd><a class="tr-link" href="{{ route('admin.moderation.party', [$modReport->target_role, $modReport->target_user_id]) }}">{{ $modReport->target?->name ?? '#'.$modReport->target_user_id }}</a><span class="block tr-hint">{{ $modCatalog::roleLabel($modReport->target_role) }}</span></dd></div>
                            <div><dt>ส่งเมื่อ</dt><dd>{{ $modReport->created_at?->format('d/m/Y H:i') }}</dd></div>
                            <div><dt>หลักฐาน</dt><dd>{{ empty($modReport->evidence) ? 'ไม่มี' : count((array) $modReport->evidence).' รายการ' }}</dd></div>
                            @if($modReport->resolved_at)<div><dt>ตัดสินโดย</dt><dd>{{ $modReport->admin?->name ?? '-' }}<span class="block tr-hint">{{ $modReport->resolved_at->format('d/m/Y H:i') }}</span></dd></div>@endif
                        </dl>
                        <div class="rounded-lg bg-tr-sunken p-3">
                            <div class="tr-hint mb-1">รายละเอียดจากผู้รายงาน</div>
                            <p class="m-0 whitespace-pre-line break-words">{{ \Illuminate\Support\Str::limit($modReport->detail ?: '— ไม่ได้ระบุ —', 400) }}</p>
                        </div>
                    </div>
                    <div class="tr-desk-f">
                        <a href="{{ route('admin.moderation.reports.show', $modReport) }}" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> {{ $modReport->status === 'open' ? 'ตรวจและตัดสิน' : 'ดูรายละเอียด' }}</a>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
