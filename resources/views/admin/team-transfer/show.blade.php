{{--
    รายละเอียดคำขอย้ายทีม — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: TeamTransferController::show ส่ง $request (คำขอ + ความสัมพันธ์) · $binaryEnabled
    การย้ายทีม = ย้ายแม่ทีมในผังผู้บริโภค · ผังผู้บริหาร (นักธุรกิจ) ไม่ย้ายตาม
    ส่วน Binary แสดงเฉพาะเมื่อเปิด binary_enabled และคำขอมีข้อมูล Binary
    🐛 แก้: วันที่ปฏิเสธ/ดำเนินการที่ว่าง เคยทำหน้าพัง (เรียก ->locale() บน null)
--}}
@extends('layouts.admin-royal')

@section('title', 'คำขอย้ายทีม #'.$request->id)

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
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-right-left" :back="route('admin.team-transfer.index')" class="!mb-0" title="">
        <x-slot:title>คำขอย้ายทีม #{{ $request->id }}</x-slot:title>
        <x-slot:sub>ส่งคำขอเมื่อ {{ $thDate($request->created_at) }}@if($stHint) · {{ $stHint }}@endif</x-slot:sub>
            @if($request->canBeProcessed())
                <a href="{{ route('admin.team-transfer.edit', $request) }}" class="tr-btn tr-btn-primary"><i class="fas fa-right-left"></i> ดำเนินการย้ายทีม</a>
            @endif
            <a href="{{ route('admin.team-transfer.history', $request->mlm_member_id) }}" class="tr-btn"><i class="fas fa-clock-rotate-left"></i> ประวัติของสมาชิกนี้</a>
    </x-royal.page-header>


    {{-- ===== สมาชิกที่ขอย้าย ===== --}}
    <section class="tr-card tr-card-body flex flex-wrap items-center gap-4" aria-label="สมาชิกที่ขอย้าย">
        <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] !w-16 !h-16 !text-2xl {{ $isBiz ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]' }}" aria-hidden="true">{{ $initial($request->user?->name) }}</span>
        <div class="flex-1 min-w-[220px]">
            <h2 class="text-xl font-bold break-words">{{ $memberName }}</h2>
            <div class="text-xs text-tr-muted mt-1 break-words">{{ $request->user?->email ?? '-' }}@if($request->user?->phone) · {{ $request->user->phone }}@endif</div>
            <div class="flex flex-wrap gap-2 mt-2.5">
                <span class="tr-pill {{ ['ok' => 'is-success', 'pv' => 'is-success', 'warn' => 'is-warning', 'bad' => 'is-danger', 'info' => 'is-info', 'mg' => 'is-info', 'km' => 'is-info', 'ceo' => 'is-info'][$stTone] ?? '' }}"><i class="fas {{ $stIcon }}"></i> {{ $request->status_label }}</span>
                @if($isBiz)
                    <span class="tr-pill is-info"><i class="fas fa-crown"></i> นักธุรกิจ</span>
                @elseif($request->member)
                    <span class="tr-pill is-success"><i class="fas fa-leaf"></i> ผู้บริโภค</span>
                @endif
            </div>
        </div>
        <div class="text-right [&>b]:block [&>b]:text-2xl [&>small]:text-xs [&>small]:text-tr-muted">
            <small>รหัสสมาชิก</small>
            <b>{{ $request->member?->member_code ?? '-' }}</b>
            @if($request->member)
                <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.members.show', $request->member) }}">ดูข้อมูลสมาชิก <i class="fas fa-arrow-right"></i></a>
            @else
                <small>ไม่พบข้อมูลสมาชิก (อาจถูกลบ)</small>
            @endif
        </div>
    </section>

    <div class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== การย้ายในผังผู้บริโภค ===== --}}
            <section class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill" aria-labelledby="tt-move-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="tt-move-h"><i class="fas fa-leaf"></i> ย้ายแม่ทีมในผังผู้บริโภค</span><small>ลูกทีมทั้งสายย้ายตาม</small></div>
                <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2.5">
                    @foreach([['แม่ทีมเดิม', $request->oldSponsor, 'ไม่มีแม่ทีม (บนสุดของผัง)'], null, ['แม่ทีมใหม่', $request->newSponsor, 'ไม่พบแม่ทีมใหม่']] as $side)
                        @if($side === null)
                            <i class="fas fa-arrow-right text-lg text-center text-tr-gold-ink" aria-label="ย้ายไป"></i>
                        @else
                            @php [$sideLabel, $sponsor, $sponsorMissing] = $side; @endphp
                            <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line">
                                <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] {{ $sponsor?->isBusiness() ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]' }}" aria-hidden="true">{{ $initial($sponsor?->user?->name) }}</span>
                                <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted [&_b]:!whitespace-normal [&_small]:!whitespace-normal">
                                    <small>{{ $sideLabel }}</small>
                                    <b>{{ $sponsor ? ($sponsor->user?->name ?? 'ไม่พบบัญชีผู้ใช้') : $sponsorMissing }}</b>
                                    <small>{{ $sponsor?->member_code ?? '-' }}</small>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
                @if($isBiz)
                    <p class="tr-help mt-3"><i class="fas fa-crown"></i> สมาชิกนี้เป็นนักธุรกิจ — ตำแหน่งในผังผู้บริหารไม่เปลี่ยนตามการย้ายทีม</p>
                @endif
            </section>

            {{-- ===== ผัง Binary (เฉพาะเมื่อเปิดใช้) ===== --}}
            @if($showBinary)
                <section class="tr-card tr-card-body" aria-labelledby="tt-bin-h">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="tt-bin-h"><i class="fas fa-code-branch"></i> ผัง Binary</span></div>
                    <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words">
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
                <section class="tr-card tr-card-body" aria-labelledby="tt-why-h">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="tt-why-h"><i class="fas fa-comment"></i> จากสมาชิก</span></div>
                    @if($request->reason)
                        <p class="text-xs font-bold text-tr-muted">เหตุผลที่ขอย้าย</p>
                        <p class="whitespace-pre-line p-3 rounded-lg bg-tr-sunken leading-7">{{ $request->reason }}</p>
                    @endif
                    @if($request->notes)
                        <p class="text-xs font-bold text-tr-muted mt-3">หมายเหตุ</p>
                        <p class="whitespace-pre-line p-3 rounded-lg bg-tr-sunken leading-7">{{ $request->notes }}</p>
                    @endif
                </section>
            @endif

            @if($request->status === 'rejected')
                <div class="tr-alert is-danger" role="note">
                    <i class="fas fa-circle-xmark"></i>
                    <div>
                        <b>ปฏิเสธคำขอ</b>{{ $request->rejecter ? ' โดย '.$request->rejecter->name : '' }}{{ $request->rejected_at ? ' · '.$thDate($request->rejected_at) : '' }}
                        <div>{{ $request->rejection_reason ?: 'ไม่ได้ระบุเหตุผล' }}</div>
                    </div>
                </div>
            @endif

            @if($request->admin_notes)
                <section class="tr-card tr-card-body" aria-labelledby="tt-admin-h">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                        <span id="tt-admin-h"><i class="fas fa-user-shield"></i> หมายเหตุจากแอดมิน</span>
                        @if($request->processor)<small>{{ $request->processor->name }} · {{ $thDate($request->processed_at) }}</small>@endif
                    </div>
                    <p class="whitespace-pre-line p-3 rounded-lg bg-tr-sunken leading-7">{{ $request->admin_notes }}</p>
                    <p class="tr-help mt-3">สมาชิกเห็นหมายเหตุนี้ในหน้าคำขอของตัวเอง</p>
                </section>
            @endif
        </div>

        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== ค่าธรรมเนียม ===== --}}
            <section class="tr-card tr-card-body" aria-labelledby="tt-fee-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="tt-fee-h"><i class="fas fa-wallet"></i> ค่าธรรมเนียม</span></div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                    <li><span>ค่าธรรมเนียมย้ายทีม</span><span class="amt">฿{{ number_format((float) $request->transfer_fee, 2) }}</span></li>
                    <li>
                        <span>การชำระ</span>
                        <span class="amt">
                            @if($request->paid_at)
                                <span class="tr-pill is-success"><i class="fas fa-circle-check"></i> จ่ายแล้ว</span>
                                <small>{{ $thDate($request->paid_at) }}@if($request->wallet_transaction_id) · รายการ Wallet #{{ $request->wallet_transaction_id }}@endif</small>
                            @else
                                <span class="tr-pill is-warning"><i class="fas fa-clock"></i> ยังไม่จ่าย</span>
                            @endif
                        </span>
                    </li>
                </ul>
            </section>

            {{-- ===== ลำดับเหตุการณ์ ===== --}}
            <section class="tr-card tr-card-body" aria-labelledby="tt-time-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="tt-time-h"><i class="fas fa-timeline"></i> ลำดับเหตุการณ์</span></div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words">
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
                <section class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill" aria-labelledby="tt-go-h">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="tt-go-h"><i class="fas fa-bolt"></i> พร้อมดำเนินการ</span></div>
                    <p class="text-xs text-tr-muted">สมาชิกจ่ายค่าธรรมเนียมแล้ว — ตรวจข้อมูลแล้วกดดำเนินการย้ายทีม</p>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <a href="{{ route('admin.team-transfer.edit', $request) }}" class="tr-btn tr-btn-primary"><i class="fas fa-right-left"></i> ดำเนินการย้ายทีม</a>
                    </div>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
