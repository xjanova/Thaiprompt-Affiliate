{{--
    รายละเอียดคำขอย้ายทีม — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: TeamTransferController::show ส่ง $request (คำขอ + ความสัมพันธ์) · $binaryEnabled
    การย้ายทีม = ย้ายแม่ทีมในผังผู้บริโภค · ผังผู้บริหาร (นักธุรกิจ) ไม่ย้ายตาม
    ส่วน Binary แสดงเฉพาะเมื่อเปิด binary_enabled และคำขอมีข้อมูล Binary
    🐛 แก้: วันที่ปฏิเสธ/ดำเนินการที่ว่าง เคยทำหน้าพัง (เรียก ->locale() บน null)
--}}
@extends('layouts.admin-v4')

@section('title', 'คำขอย้ายทีม #'.$request->id)

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $statusMeta = [
        'pending' => ['warn', 'fa-hourglass-half', 'รอแม่ทีมเดิมอนุมัติ'],
        'approved' => ['info', 'fa-thumbs-up', 'แม่ทีมเดิมอนุมัติแล้ว รอสมาชิกจ่ายค่าธรรมเนียม'],
        'paid' => ['mg', 'fa-wallet', 'จ่ายค่าธรรมเนียมแล้ว รอแอดมินดำเนินการย้าย'],
        'processing' => ['info', 'fa-gears', 'กำลังย้ายทีม'],
        'completed' => ['ok', 'fa-circle-check', 'ย้ายทีมเรียบร้อยแล้ว'],
        'rejected' => ['bad', 'fa-circle-xmark', 'แม่ทีมเดิมปฏิเสธคำขอ'],
        'cancelled' => ['off', 'fa-ban', 'คำขอถูกยกเลิก'],
    ];
    [$stTone, $stIcon, $stHint] = $statusMeta[$request->status] ?? ['off', 'fa-circle', ''];
    $thDate = fn ($d, string $fmt = 'j M Y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    $memberName = $request->user?->name ?? 'ไม่พบบัญชีผู้ใช้';
    $isBiz = (bool) $request->member?->isBusiness();
    $showBinary = $binaryEnabled && ($request->old_binary_parent_id || $request->new_binary_parent_id);
    $sideTh = fn (?string $side) => $side === 'left' ? 'ขาซ้าย' : ($side === 'right' ? 'ขาขวา' : '');
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ย้ายทีม · รายละเอียด</div>
            <h1 class="mld-title">คำขอย้ายทีม #{{ $request->id }}</h1>
            <p class="mld-sub">ส่งคำขอเมื่อ {{ $thDate($request->created_at) }}@if($stHint) · {{ $stHint }}@endif</p>
        </div>
        <div class="mld-actions">
            @if($request->canBeProcessed())
                <a href="{{ route('admin.team-transfer.edit', $request) }}" class="tp-btn tp-btn-primary"><i class="fas fa-right-left"></i> ดำเนินการย้ายทีม</a>
            @endif
            <a href="{{ route('admin.team-transfer.history', $request->mlm_member_id) }}" class="tp-btn"><i class="fas fa-clock-rotate-left"></i> ประวัติของสมาชิกนี้</a>
            <a href="{{ route('admin.team-transfer.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการ</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    {{-- ===== สมาชิกที่ขอย้าย ===== --}}
    <section class="tp-card mld-profile" aria-label="สมาชิกที่ขอย้าย">
        <span class="mld-av mld-av--lg {{ $isBiz ? 'mld-av--mg' : 'mld-av--pv' }}" aria-hidden="true">{{ $initial($request->user?->name) }}</span>
        <div class="mld-profile__txt">
            <h2 class="mld-profile__name">{{ $memberName }}</h2>
            <div class="mld-profile__meta">{{ $request->user?->email ?? '-' }}@if($request->user?->phone) · {{ $request->user->phone }}@endif</div>
            <div class="mld-chips">
                <span class="mld-tag mld-tag--{{ $stTone }}"><i class="fas {{ $stIcon }}"></i> {{ $request->status_label }}</span>
                @if($isBiz)
                    <span class="mld-tag mld-tag--mg"><i class="fas fa-crown"></i> นักธุรกิจ</span>
                @elseif($request->member)
                    <span class="mld-tag mld-tag--pv"><i class="fas fa-leaf"></i> ผู้บริโภค</span>
                @endif
            </div>
        </div>
        <div class="mld-profile__code">
            <small>รหัสสมาชิก</small>
            <b>{{ $request->member?->member_code ?? '-' }}</b>
            @if($request->member)
                <a class="mld-link" href="{{ route('admin.mlm.members.show', $request->member) }}">ดูข้อมูลสมาชิก <i class="fas fa-arrow-right"></i></a>
            @else
                <small>ไม่พบข้อมูลสมาชิก (อาจถูกลบ)</small>
            @endif
        </div>
    </section>

    <div class="mld-gp">
        <div class="mld-col">
            {{-- ===== การย้ายในผังผู้บริโภค ===== --}}
            <section class="tp-card mld-card mld-card--pv" aria-labelledby="tt-move-h">
                <div class="mld-h"><span id="tt-move-h"><i class="fas fa-leaf"></i> ย้ายแม่ทีมในผังผู้บริโภค</span><small>ลูกทีมทั้งสายย้ายตาม</small></div>
                <div class="mld-move">
                    @foreach([['แม่ทีมเดิม', $request->oldSponsor, 'ไม่มีแม่ทีม (บนสุดของผัง)'], null, ['แม่ทีมใหม่', $request->newSponsor, 'ไม่พบแม่ทีมใหม่']] as $side)
                        @if($side === null)
                            <i class="fas fa-arrow-right mld-move__arrow" aria-label="ย้ายไป"></i>
                        @else
                            @php [$sideLabel, $sponsor, $sponsorMissing] = $side; @endphp
                            <div class="mld-person">
                                <span class="mld-av {{ $sponsor?->isBusiness() ? 'mld-av--mg' : 'mld-av--pv' }}" aria-hidden="true">{{ $initial($sponsor?->user?->name) }}</span>
                                <div class="mld-person__txt mld-wrap">
                                    <small>{{ $sideLabel }}</small>
                                    <b>{{ $sponsor ? ($sponsor->user?->name ?? 'ไม่พบบัญชีผู้ใช้') : $sponsorMissing }}</b>
                                    <small>{{ $sponsor?->member_code ?? '-' }}</small>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
                @if($isBiz)
                    <p class="mld-hint mld-gap-t"><i class="fas fa-crown"></i> สมาชิกนี้เป็นนักธุรกิจ — ตำแหน่งในผังผู้บริหารไม่เปลี่ยนตามการย้ายทีม</p>
                @endif
            </section>

            {{-- ===== ผัง Binary (เฉพาะเมื่อเปิดใช้) ===== --}}
            @if($showBinary)
                <section class="tp-card mld-card" aria-labelledby="tt-bin-h">
                    <div class="mld-h"><span id="tt-bin-h"><i class="fas fa-code-branch"></i> ผัง Binary</span></div>
                    <ul class="mld-rows mld-rows--kv">
                        <li>
                            <span>แม่ทีม Binary เดิม</span>
                            <span>{{ $request->old_binary_parent_id ? ($request->oldBinaryParent?->user?->name ?? 'ไม่พบ').' · '.($request->oldBinaryParent?->member_code ?? '-').' '.$sideTh($request->old_binary_position) : 'ไม่มี' }}</span>
                        </li>
                        <li>
                            <span>แม่ทีม Binary ใหม่</span>
                            <span>{{ $request->new_binary_parent_id ? ($request->newBinaryParent?->user?->name ?? 'ไม่พบ').' · '.($request->newBinaryParent?->member_code ?? '-').' '.$sideTh($request->new_binary_position) : 'ไม่ย้าย' }}</span>
                        </li>
                    </ul>
                </section>
            @endif

            {{-- ===== เหตุผล / หมายเหตุ ===== --}}
            @if($request->reason || $request->notes)
                <section class="tp-card mld-card" aria-labelledby="tt-why-h">
                    <div class="mld-h"><span id="tt-why-h"><i class="fas fa-comment"></i> จากสมาชิก</span></div>
                    @if($request->reason)
                        <p class="mld-sublbl">เหตุผลที่ขอย้าย</p>
                        <p class="mld-prose">{{ $request->reason }}</p>
                    @endif
                    @if($request->notes)
                        <p class="mld-sublbl mld-gap-t">หมายเหตุ</p>
                        <p class="mld-prose">{{ $request->notes }}</p>
                    @endif
                </section>
            @endif

            @if($request->status === 'rejected')
                <div class="mld-alert mld-alert--bad" role="note">
                    <i class="fas fa-circle-xmark"></i>
                    <div>
                        <b>ปฏิเสธคำขอ</b>{{ $request->rejecter ? ' โดย '.$request->rejecter->name : '' }}{{ $request->rejected_at ? ' · '.$thDate($request->rejected_at) : '' }}
                        <div>{{ $request->rejection_reason ?: 'ไม่ได้ระบุเหตุผล' }}</div>
                    </div>
                </div>
            @endif

            @if($request->admin_notes)
                <section class="tp-card mld-card" aria-labelledby="tt-admin-h">
                    <div class="mld-h">
                        <span id="tt-admin-h"><i class="fas fa-user-shield"></i> หมายเหตุจากแอดมิน</span>
                        @if($request->processor)<small>{{ $request->processor->name }} · {{ $thDate($request->processed_at) }}</small>@endif
                    </div>
                    <p class="mld-prose">{{ $request->admin_notes }}</p>
                    <p class="mld-hint mld-gap-t">สมาชิกเห็นหมายเหตุนี้ในหน้าคำขอของตัวเอง</p>
                </section>
            @endif
        </div>

        <div class="mld-col">
            {{-- ===== ค่าธรรมเนียม ===== --}}
            <section class="tp-card mld-card" aria-labelledby="tt-fee-h">
                <div class="mld-h"><span id="tt-fee-h"><i class="fas fa-wallet"></i> ค่าธรรมเนียม</span></div>
                <ul class="mld-rows">
                    <li><span>ค่าธรรมเนียมย้ายทีม</span><span class="amt">฿{{ number_format((float) $request->transfer_fee, 2) }}</span></li>
                    <li>
                        <span>การชำระ</span>
                        <span class="amt">
                            @if($request->paid_at)
                                <span class="mld-tag mld-tag--ok"><i class="fas fa-circle-check"></i> จ่ายแล้ว</span>
                                <small>{{ $thDate($request->paid_at) }}@if($request->wallet_transaction_id) · รายการ Wallet #{{ $request->wallet_transaction_id }}@endif</small>
                            @else
                                <span class="mld-tag mld-tag--warn"><i class="fas fa-clock"></i> ยังไม่จ่าย</span>
                            @endif
                        </span>
                    </li>
                </ul>
            </section>

            {{-- ===== ลำดับเหตุการณ์ ===== --}}
            <section class="tp-card mld-card" aria-labelledby="tt-time-h">
                <div class="mld-h"><span id="tt-time-h"><i class="fas fa-timeline"></i> ลำดับเหตุการณ์</span></div>
                <ul class="mld-rows mld-rows--kv">
                    <li><span>ส่งคำขอ</span><span>{{ $thDate($request->created_at) }}</span></li>
                    @if($request->approved_at)
                        <li><span>แม่ทีมเดิมอนุมัติ</span><span>{{ $thDate($request->approved_at) }}{{ $request->approver ? ' · '.$request->approver->name : '' }}</span></li>
                    @endif
                    @if($request->rejected_at)
                        <li><span>ปฏิเสธ</span><span>{{ $thDate($request->rejected_at) }}{{ $request->rejecter ? ' · '.$request->rejecter->name : '' }}</span></li>
                    @endif
                    @if($request->paid_at)
                        <li><span>จ่ายค่าธรรมเนียม</span><span>{{ $thDate($request->paid_at) }}</span></li>
                    @endif
                    @if($request->processed_at)
                        <li><span>ย้ายทีมเสร็จ</span><span>{{ $thDate($request->processed_at) }}{{ $request->processor ? ' · '.$request->processor->name : '' }}</span></li>
                    @endif
                </ul>
            </section>

            {{-- ===== พร้อมดำเนินการ ===== --}}
            @if($request->canBeProcessed())
                <section class="tp-card mld-card mld-card--pv" aria-labelledby="tt-go-h">
                    <div class="mld-h"><span id="tt-go-h"><i class="fas fa-bolt"></i> พร้อมดำเนินการ</span></div>
                    <p class="mld-muted">สมาชิกจ่ายค่าธรรมเนียมแล้ว — ตรวจข้อมูลแล้วกดดำเนินการย้ายทีม</p>
                    <div class="mld-actions mld-gap-t">
                        <a href="{{ route('admin.team-transfer.edit', $request) }}" class="tp-btn tp-btn-primary"><i class="fas fa-right-left"></i> ดำเนินการย้ายทีม</a>
                    </div>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
