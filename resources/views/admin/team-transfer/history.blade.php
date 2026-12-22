{{--
    ประวัติการย้ายทีมของสมาชิก — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: TeamTransferController::history ส่ง $requests (หน้าละ 20) · $member (null ถ้าสมาชิกถูกลบ) · $statusCounts นับทั้งหมดของสมาชิก
    🐛 แก้: ตัวเลขสรุปเดิมนับจาก 20 แถวของหน้าปัจจุบัน → นับทุกคำขอของสมาชิก (controller)
    เพิ่ม: หัวหน้าบอกว่าเป็นประวัติของใคร + แม่ทีมปัจจุบันในผังผู้บริโภค
--}}
@extends('layouts.admin-v4')

@section('title', 'ประวัติการย้ายทีม'.($member?->user?->name ? ' · '.$member->user->name : ''))

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warn', 'fa-hourglass-half'],
        'approved' => ['อนุมัติแล้ว', 'info', 'fa-thumbs-up'],
        'paid' => ['ชำระเงินแล้ว', 'mg', 'fa-wallet'],
        'processing' => ['กำลังดำเนินการ', 'info', 'fa-gears'],
        'completed' => ['เสร็จสมบูรณ์', 'ok', 'fa-circle-check'],
        'rejected' => ['ปฏิเสธ', 'bad', 'fa-circle-xmark'],
        'cancelled' => ['ยกเลิก', 'off', 'fa-ban'],
    ];
    $count = fn (string ...$keys) => (int) collect($keys)->sum(fn ($k) => (int) ($statusCounts[$k] ?? 0));
    $total = (int) $statusCounts->sum();
    $thDate = fn ($d, string $fmt = 'j M y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    $isBiz = (bool) $member?->isBusiness();
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ย้ายทีม · ประวัติ</div>
            <h1 class="mld-title">ประวัติการย้ายทีม 📜</h1>
            <p class="mld-sub">คำขอย้ายทีมทั้งหมดที่สมาชิกคนนี้ส่ง (ย้ายแม่ทีมในผังผู้บริโภค) · การย้ายโดยตรงของแอดมินไม่ได้บันทึกเป็นคำขอ จึงไม่อยู่ในรายการนี้</p>
        </div>
        <div class="mld-actions">
            @if($member)
                <a href="{{ route('admin.team-transfer.direct', ['member_id' => $member->id]) }}" class="tp-btn"><i class="fas fa-right-left"></i> ย้ายทีมคนนี้โดยตรง</a>
            @endif
            <a href="{{ route('admin.team-transfer.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการคำขอ</a>
        </div>
    </div>

    {{-- ===== สมาชิก ===== --}}
    <section class="tp-card mld-profile" aria-label="สมาชิก">
        <span class="mld-av mld-av--lg {{ $isBiz ? 'mld-av--mg' : 'mld-av--pv' }}" aria-hidden="true">{{ $initial($member?->user?->name) }}</span>
        <div class="mld-profile__txt">
            <h2 class="mld-profile__name">{{ $member ? ($member->user?->name ?? 'ไม่พบบัญชีผู้ใช้') : 'ไม่พบข้อมูลสมาชิก' }}</h2>
            <div class="mld-profile__meta">
                @if($member)
                    แม่ทีมตอนนี้ (ผังผู้บริโภค):
                    {{ $member->unilevelSponsor ? ($member->unilevelSponsor->user?->name ?? 'ไม่พบบัญชีผู้ใช้').' · '.$member->unilevelSponsor->member_code : 'ไม่มี (บนสุดของผัง)' }}
                @else
                    สมาชิกนี้อาจถูกลบไปแล้ว — ยังดูประวัติคำขอเดิมได้
                @endif
            </div>
            @if($isBiz)
                <div class="mld-chips"><span class="mld-tag mld-tag--mg"><i class="fas fa-crown"></i> นักธุรกิจ</span></div>
            @endif
        </div>
        @if($member)
            <div class="mld-profile__code">
                <small>รหัสสมาชิก</small>
                <b>{{ $member->member_code }}</b>
                <a class="mld-link" href="{{ route('admin.mlm.members.show', $member) }}">ดูข้อมูลสมาชิก <i class="fas fa-arrow-right"></i></a>
            </div>
        @endif
    </section>

    <div class="mld-kpis">
        @foreach([
            ['คำขอทั้งหมด', $total, 'fa-list', 'mld-tc-info'],
            ['ย้ายสำเร็จ', $count('completed'), 'fa-circle-check', 'mld-tree-pv'],
            ['ยังไม่จบ', $count('pending', 'approved', 'paid', 'processing'), 'fa-hourglass-half', 'mld-tc-warn'],
            ['ปฏิเสธ / ยกเลิก', $count('rejected', 'cancelled'), 'fa-circle-xmark', 'mld-tree-mg'],
        ] as [$label, $val, $icon, $tone])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val">{{ number_format($val) }}</div></div>
            </div>
        @endforeach
    </div>

    <div class="tp-card mld-card">
        <div class="mld-scroll">
            <table class="mld-table">
                <thead>
                    <tr><th>เลขที่</th><th>แม่ทีมในผังผู้บริโภค · เดิม → ใหม่</th><th class="r">ค่าธรรมเนียม</th><th>สถานะ</th><th>ส่งคำขอ</th><th>ย้ายเสร็จ</th><th class="r">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($requests as $item)
                        @php [$stTh, $stTone, $stIcon] = $statusMeta[$item->status] ?? [$item->status_label, 'off', 'fa-circle']; @endphp
                        <tr>
                            <td class="mld-nowrap">#{{ $item->id }}</td>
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
                            <td class="mld-nowrap">
                                {{ $thDate($item->processed_at) }}
                                @if($item->processor)<small>{{ $item->processor->name }}</small>@endif
                            </td>
                            <td class="r">
                                <div class="mld-actions mld-actions--end">
                                    <a href="{{ route('admin.team-transfer.show', $item->id) }}" class="tp-btn tp-btn-sm"><i class="fas fa-circle-info"></i> รายละเอียด</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><p class="mld-empty">สมาชิกนี้ยังไม่เคยขอย้ายทีม</p></td></tr>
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
