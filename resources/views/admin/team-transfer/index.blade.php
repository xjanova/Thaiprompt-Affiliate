{{--
    คำขอย้ายทีม — โต๊ะอนุมัติ
    ข้อมูล: TeamTransferController::index ส่ง $requests (หน้าละ 20 · กรอง ?status= ?search=) · $stats นับทั้งตาราง
    ขั้นตอนของคำขอ: สมาชิกส่งคำขอ → แม่ทีมเดิมอนุมัติ → สมาชิกจ่ายค่าธรรมเนียม → แอดมินกด "ดำเนินการ" (หน้า edit)
    การย้ายทีม = ย้ายแม่ทีมในผังผู้บริโภค (ไม่ย้ายผังผู้บริหาร)
--}}
@extends('layouts.admin-royal')

@section('title', 'คำขอย้ายทีม')

@php
    // ชื่อสถานะตรงกับ MlmTeamTransferRequest::status_label
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warning', 'fa-hourglass-half'],
        'approved' => ['อนุมัติแล้ว', 'info', 'fa-thumbs-up'],
        'paid' => ['ชำระเงินแล้ว', 'gold', 'fa-wallet'],
        'processing' => ['กำลังดำเนินการ', 'info', 'fa-gears'],
        'completed' => ['เสร็จสมบูรณ์', 'success', 'fa-circle-check'],
        'rejected' => ['ปฏิเสธ', 'danger', 'fa-circle-xmark'],
        'cancelled' => ['ยกเลิก', 'neutral', 'fa-ban'],
    ];
    $status = (string) request('status', '');
    $search = trim((string) request('search', ''));
    $tabUrl = fn (?string $key) => route('admin.team-transfer.index', array_filter(['status' => $key, 'search' => $search], fn ($v) => $v !== null && $v !== ''));
    $tabs = [['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => $tabUrl(null), 'active' => $status === '', 'count' => $stats['total']]];
    foreach ($statusMeta as $key => [$label, $tone, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => $tabUrl($key), 'active' => $status === $key, 'count' => $stats[$key] ?? 0, 'hot' => $key === 'paid'];
    }
    $emptyTitle = ($search !== '' || $status !== '')
        ? 'ไม่พบคำขอที่ตรงกับ'.($status !== '' ? 'สถานะ “'.($statusMeta[$status][0] ?? $status).'”' : '').($search !== '' ? ' คำค้น “'.$search.'”' : '')
        : 'ยังไม่มีคำขอย้ายทีม';
@endphp

@section('content')
<x-royal.page-header title="คำขอย้ายทีม" icon="fa-right-left" sub="แม่ทีมเดิมอนุมัติ → สมาชิกจ่ายค่าธรรมเนียม → แอดมินกดดำเนินการย้าย · ย้ายเฉพาะผังผู้บริโภค ผังผู้บริหารไม่ย้ายตาม">
    <a href="{{ route('admin.team-transfer.statistics') }}" class="tr-btn"><i class="fas fa-chart-column" aria-hidden="true"></i> สถิติ</a>
    <a href="{{ route('admin.team-transfer.direct') }}" class="tr-btn tr-btn-primary"><i class="fas fa-right-left" aria-hidden="true"></i> ย้ายทีมโดยตรง</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รอแม่ทีมเดิมอนุมัติ', 'value' => number_format($stats['pending']), 'unit' => 'คำขอ', 'icon' => 'fa-hourglass-half'],
        ['label' => 'รอแอดมินดำเนินการ', 'value' => number_format($stats['paid']), 'unit' => 'คำขอ', 'icon' => 'fa-wallet', 'tone' => 'info', 'note' => 'จ่ายค่าธรรมเนียมแล้ว', 'href' => $tabUrl('paid')],
        ['label' => 'ย้ายสำเร็จ', 'value' => number_format($stats['completed']), 'unit' => 'คำขอ', 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ]" />

    @if($requests->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอย้ายทีม" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.team-transfer.index')" search="search" placeholder="ชื่อ · อีเมล · รหัสสมาชิก" :keep="['status']" />
            <x-royal.empty :title="$emptyTitle" icon="fa-right-left">
                @if($search !== '' || $status !== '')
                    <a href="{{ route('admin.team-transfer.index') }}" class="tr-btn">ดูทั้งหมด</a>
                @endif
            </x-royal.empty>
        </section>
        {{ $requests->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$requests->pluck('id')" title="สรุปคำขอ" icon="fa-right-left">
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอย้ายทีม" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.team-transfer.index')" search="search" placeholder="ชื่อ · อีเมล · รหัสสมาชิก" :keep="['status']" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สมาชิกที่ขอย้าย</th><th>แม่ทีม เดิม → ใหม่</th><th class="num">ค่าธรรมเนียม</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @foreach($requests as $item)
                            @php [$stTh, $stTone, $stIcon] = $statusMeta[$item->status] ?? [$item->status_label, 'neutral', 'fa-circle']; @endphp
                            <tr data-row="{{ $item->id }}">
                                <td data-label="สมาชิก"><span><button type="button" class="tr-rowlink" data-open="{{ $item->id }}">{{ $item->user?->name ?? 'ไม่พบบัญชีผู้ใช้' }}</button><span class="sub">{{ $item->member?->member_code ?? 'ไม่พบข้อมูลสมาชิก' }} · {{ $item->created_at?->format('d/m/Y') }}</span></span></td>
                                <td data-label="แม่ทีม"><span>{{ $item->oldSponsor?->user?->name ?? 'ไม่มี' }}<span class="sub"><i class="fas fa-arrow-right" aria-label="ย้ายไป"></i> {{ $item->newSponsor?->user?->name ?? 'ไม่พบ' }}</span></span></td>
                                <td data-label="ค่าธรรมเนียม" class="num">฿{{ number_format((float) $item->transfer_fee, 2) }}</td>
                                <td data-label="สถานะ"><x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $requests->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($requests as $item)
                @php [$stTh, $stTone, $stIcon] = $statusMeta[$item->status] ?? [$item->status_label, 'neutral', 'fa-circle']; @endphp
                <div data-detail="{{ $item->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">#{{ $item->id }}</b>
                            <x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" />
                        </div>
                        <div>
                            <div class="tr-hint">ค่าธรรมเนียม</div>
                            <div class="tr-num text-3xl font-bold">฿{{ number_format((float) $item->transfer_fee, 2) }}</div>
                        </div>
                        <dl class="tr-dl">
                            <div><dt>สมาชิก</dt><dd>
                                @if($item->member)<a class="tr-link" href="{{ route('admin.mlm.members.show', $item->member) }}">{{ $item->user?->name ?? 'ไม่พบบัญชีผู้ใช้' }}</a>
                                @else {{ $item->user?->name ?? 'ไม่พบบัญชีผู้ใช้' }} @endif
                                <span class="block tr-hint">{{ $item->member?->member_code ?? 'ไม่พบข้อมูลสมาชิก' }}@if($item->member?->isBusiness()) · นักธุรกิจ @endif</span>
                            </dd></div>
                            <div><dt>แม่ทีมเดิม</dt><dd>{{ $item->oldSponsor?->user?->name ?? 'ไม่มี' }}<span class="block tr-hint">{{ $item->oldSponsor?->member_code ?? '-' }}</span></dd></div>
                            <div><dt>แม่ทีมใหม่</dt><dd>{{ $item->newSponsor?->user?->name ?? 'ไม่พบ' }}<span class="block tr-hint">{{ $item->newSponsor?->member_code ?? '-' }}</span></dd></div>
                            <div><dt>ส่งคำขอ</dt><dd>{{ $item->created_at?->format('d/m/Y H:i') ?? '-' }}</dd></div>
                        </dl>
                    </div>
                    <div class="tr-desk-f">
                        <a href="{{ route('admin.team-transfer.show', $item) }}" class="tr-btn"><i class="fas fa-circle-info" aria-hidden="true"></i> รายละเอียด</a>
                        @if($item->canBeProcessed())
                            <a href="{{ route('admin.team-transfer.edit', $item) }}" class="tr-btn tr-btn-primary"><i class="fas fa-right-left" aria-hidden="true"></i> ดำเนินการ</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
