{{--
    คำขอย้ายทีม — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: TeamTransferController::index ส่ง $requests (หน้าละ 20 · กรอง ?status= ?search=) · $stats นับทั้งตาราง
    ขั้นตอนของคำขอ: สมาชิกส่งคำขอ → แม่ทีมเดิมอนุมัติ → สมาชิกจ่ายค่าธรรมเนียม → แอดมินกด "ดำเนินการ" (หน้า edit)
    การย้ายทีม = ย้ายแม่ทีมในผังผู้บริโภค (ไม่ย้ายผังผู้บริหาร)
    สิ่งที่เปลี่ยน: การ์ดสถิติ 8 ใบ → ตัวเลขหลัก 4 ใบ + แท็บกรองสถานะพร้อมจำนวน · ตัวกรองที่ซ่อนอยู่ → แสดงตลอด
                   ค้นหาแล้วสลับแท็บสถานะ คำค้นยังอยู่ · เลขหน้าเก็บตัวกรองไว้ (withQueryString)
--}}
@extends('layouts.admin-v4')

@section('title', 'คำขอย้ายทีม')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    // ชื่อสถานะตรงกับ MlmTeamTransferRequest::status_label
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warn', 'fa-hourglass-half'],
        'approved' => ['อนุมัติแล้ว', 'info', 'fa-thumbs-up'],
        'paid' => ['ชำระเงินแล้ว', 'mg', 'fa-wallet'],
        'processing' => ['กำลังดำเนินการ', 'info', 'fa-gears'],
        'completed' => ['เสร็จสมบูรณ์', 'ok', 'fa-circle-check'],
        'rejected' => ['ปฏิเสธ', 'bad', 'fa-circle-xmark'],
        'cancelled' => ['ยกเลิก', 'off', 'fa-ban'],
    ];
    $status = (string) request('status', '');
    $search = trim((string) request('search', ''));
    $thDate = fn ($d, string $fmt = 'j M y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    $tabUrl = fn (?string $key) => route('admin.team-transfer.index', array_filter(['status' => $key, 'search' => $search], fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ย้ายทีม</div>
            <h1 class="mld-title">คำขอย้ายทีม 🔄</h1>
            <p class="mld-sub">สมาชิกขอย้ายไปอยู่ใต้แม่ทีมใหม่ในผังผู้บริโภค · ขั้นตอน: แม่ทีมเดิมอนุมัติ → สมาชิกจ่ายค่าธรรมเนียม → แอดมินกดดำเนินการย้าย · ผังผู้บริหารไม่ย้ายตาม</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.team-transfer.direct') }}" class="tp-btn tp-btn-primary"><i class="fas fa-right-left"></i> ย้ายทีมโดยตรง</a>
            <a href="{{ route('admin.team-transfer.statistics') }}" class="tp-btn"><i class="fas fa-chart-column"></i> สถิติ</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad', 'info' => 'warn'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : ($tone === 'warn' ? 'fa-circle-info' : 'fa-circle-exclamation') }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    <div class="mld-kpis">
        @foreach([
            ['คำขอทั้งหมด', $stats['total'], 'fa-list', 'mld-tc-info', 'ทุกสถานะ'],
            ['รอแม่ทีมเดิมอนุมัติ', $stats['pending'], 'fa-hourglass-half', 'mld-tc-warn', 'แม่ทีมเดิมเป็นคนกด'],
            ['รอแอดมินดำเนินการ', $stats['paid'], 'fa-wallet', 'mld-tree-mg', 'จ่ายค่าธรรมเนียมแล้ว'],
            ['ย้ายสำเร็จ', $stats['completed'], 'fa-circle-check', 'mld-tree-pv', 'ปฏิเสธ '.number_format($stats['rejected']).' · ยกเลิก '.number_format($stats['cancelled'])],
        ] as [$label, $val, $icon, $tone, $sub])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val">{{ number_format($val) }}</div><div class="mld-kpi__sub">{{ $sub }}</div></div>
            </div>
        @endforeach
    </div>

    <div class="tp-card mld-card">
        {{-- ===== ค้นหา (คงสถานะที่เลือกไว้) ===== --}}
        <form method="GET" action="{{ route('admin.team-transfer.index') }}" class="mld-form">
            @if($status !== '')
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <label class="mld-field">
                <span class="mld-label">ค้นหาสมาชิกที่ขอย้าย</span>
                <input type="search" name="search" value="{{ $search }}" class="mld-input" placeholder="ชื่อ · อีเมล · รหัสสมาชิก" maxlength="100">
            </label>
            <div class="mld-actions">
                <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
                @if($search !== '' || $status !== '')
                    <a href="{{ route('admin.team-transfer.index') }}" class="tp-btn">ล้างตัวกรอง</a>
                @endif
            </div>
        </form>

        {{-- ===== กรองสถานะ ===== --}}
        <nav class="mld-tabs mld-tabs--lg mld-gap-t" aria-label="กรองตามสถานะ">
            <a href="{{ $tabUrl(null) }}" class="{{ $status === '' ? 'is-on' : '' }}" @if($status === '') aria-current="page" @endif>ทั้งหมด</a>
            @foreach($statusMeta as $key => [$label, $tone, $icon])
                <a href="{{ $tabUrl($key) }}" class="{{ $status === $key ? 'is-on' : '' }}" @if($status === $key) aria-current="page" @endif>
                    <i class="fas {{ $icon }}"></i> {{ $label }}
                    @if(($stats[$key] ?? 0) > 0)<span class="mld-tag mld-tag--{{ $tone }}">{{ number_format($stats[$key]) }}</span>@endif
                </a>
            @endforeach
        </nav>

        <div class="mld-scroll mld-gap-t">
            <table class="mld-table">
                <thead>
                    <tr><th>#</th><th>สมาชิกที่ขอย้าย</th><th>แม่ทีมในผังผู้บริโภค · เดิม → ใหม่</th><th class="r">ค่าธรรมเนียม</th><th>สถานะ</th><th>ส่งคำขอ</th><th class="r">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($requests as $item)
                        @php
                            [$stTh, $stTone, $stIcon] = $statusMeta[$item->status] ?? [$item->status_label, 'off', 'fa-circle'];
                            $memberName = $item->user?->name ?? 'ไม่พบบัญชีผู้ใช้';
                        @endphp
                        <tr>
                            <td class="mld-nowrap">#{{ $item->id }}</td>
                            <td>
                                <div class="mld-person mld-person--flat mld-maxw">
                                    <span class="mld-av {{ $item->member?->isBusiness() ? 'mld-av--mg' : 'mld-av--pv' }}" aria-hidden="true">{{ $initial($item->user?->name) }}</span>
                                    <div class="mld-person__txt">
                                        @if($item->member)
                                            <b><a class="mld-link" href="{{ route('admin.mlm.members.show', $item->member) }}">{{ $memberName }}</a></b>
                                        @else
                                            <b>{{ $memberName }}</b>
                                        @endif
                                        <small>{{ $item->member?->member_code ?? 'ไม่พบข้อมูลสมาชิก' }}</small>
                                    </div>
                                </div>
                                @if($item->member?->isBusiness())
                                    <span class="mld-tag mld-tag--mg"><i class="fas fa-crown"></i> นักธุรกิจ</span>
                                @endif
                            </td>
                            <td>
                                <div class="mld-flow">
                                    <span>{{ $item->oldSponsor?->user?->name ?? 'ไม่มี' }}<small>{{ $item->oldSponsor?->member_code ?? '-' }}</small></span>
                                    <i class="fas fa-arrow-right" aria-label="ย้ายไป"></i>
                                    <span>{{ $item->newSponsor?->user?->name ?? 'ไม่พบ' }}<small>{{ $item->newSponsor?->member_code ?? '-' }}</small></span>
                                </div>
                            </td>
                            <td class="r">฿{{ number_format((float) $item->transfer_fee, 2) }}</td>
                            <td><span class="mld-tag mld-tag--{{ $stTone }}"><i class="fas {{ $stIcon }}"></i> {{ $stTh }}</span></td>
                            <td class="mld-nowrap">{{ $thDate($item->created_at) }}</td>
                            <td class="r">
                                <div class="mld-actions mld-actions--end">
                                    <a href="{{ route('admin.team-transfer.show', $item) }}" class="tp-btn tp-btn-sm"><i class="fas fa-circle-info"></i> รายละเอียด</a>
                                    @if($item->canBeProcessed())
                                        <a href="{{ route('admin.team-transfer.edit', $item) }}" class="tp-btn tp-btn-sm tp-btn-primary"><i class="fas fa-right-left"></i> ดำเนินการ</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <p class="mld-empty">
                                    @if($search !== '' || $status !== '')
                                        ไม่พบคำขอที่ตรงกับ{{ $status !== '' ? 'สถานะ “'.($statusMeta[$status][0] ?? $status).'”' : '' }}{{ $search !== '' ? ' คำค้น “'.$search.'”' : '' }}
                                        — <a class="mld-link" href="{{ route('admin.team-transfer.index') }}">ดูทั้งหมด</a>
                                    @else
                                        ยังไม่มีคำขอย้ายทีม — ย้ายเองได้ที่ <a class="mld-link" href="{{ route('admin.team-transfer.direct') }}">ย้ายทีมโดยตรง</a>
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($requests->hasPages())
            <div class="mld-gap-t">{{ $requests->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
