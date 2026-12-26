{{--
    ดำเนินการย้ายทีม (คำขอที่จ่ายค่าธรรมเนียมแล้ว) — ธีม V4 (2026-12-18 ยกจาก v3)
    ส่ง POST admin.team-transfer.process (ช่อง admin_notes) → MlmTeamTransferService::processTransfer
    การย้าย = ย้ายแม่ทีมในผังผู้บริโภค ลูกทีมทั้งสายย้ายตาม · ผังผู้บริหารไม่เปลี่ยน · Binary แสดงเฉพาะเมื่อเปิดใช้
    🐛 แก้ (2026-12-18):
      - ช่องหมายเหตุผูก x-model="notes" ที่ไม่มีอยู่จริง → ข้อความเดิม (old input) หายหลังส่งไม่ผ่าน → เอา x-model ออก
      - ปุ่มยืนยันตั้ง busy ตอน click ก่อนฟอร์มตรวจช่องติ๊ก → ติ๊กไม่ครบแล้วปุ่มค้าง "กำลังดำเนินการ" กดใหม่ไม่ได้
        → ตั้ง busy ตอน submit (หลังเบราว์เซอร์ตรวจผ่าน) + confirm ระบุชื่อสมาชิกและแม่ทีมใหม่
      - ชำระเงินแล้วแต่ไม่มีวันที่ชำระ → หน้าพัง (->locale() บน null)
    เตือนเพิ่ม: แม่ทีมปัจจุบันไม่ตรงกับแม่ทีมเดิมในคำขอ (ถูกย้ายไปแล้ว) · ไม่พบสมาชิก/แม่ทีมใหม่ → ปิดปุ่มยืนยัน
--}}
@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'ดำเนินการย้ายทีม #'.$request->id)

@php
    $thDate = fn ($d, string $fmt = 'j M Y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    $label = fn ($m) => $m ? ($m->user?->name ?? 'ไม่พบบัญชีผู้ใช้').' ('.$m->member_code.')' : '-';

    $member = $request->member;
    $memberName = $request->user?->name ?? $member?->user?->name ?? 'ไม่พบบัญชีผู้ใช้';
    $isBiz = (bool) $member?->isBusiness();
    $newSponsor = $request->newSponsor;
    // แม่ทีมตอนนี้ไม่ใช่แม่ทีมเดิมในคำขอ = ถูกย้ายไปแล้วหลังส่งคำขอ
    $sponsorChanged = $member && (int) $member->unilevel_sponsor_id !== (int) $request->old_unilevel_sponsor_id;
    $blocked = ! $member || ! $newSponsor;
    $sideTh = fn (?string $side) => $side === 'left' ? 'ขาซ้าย' : ($side === 'right' ? 'ขาขวา' : '');
    $moveBinary = $binaryEnabled && $request->new_binary_parent_id;

    $confirmText = 'ยืนยันย้ายทีมของ '.$memberName.' ('.($member?->member_code ?? '-').') ?'
        ."\n\n• ผังผู้บริโภค: ไปอยู่ใต้ ".$label($newSponsor)
        .($moveBinary ? "\n• ผัง Binary: ไปอยู่ใต้ ".$label($request->newBinaryParent).' '.$sideTh($request->new_binary_position) : '')
        ."\n\nลูกทีมในผังผู้บริโภคย้ายตามทั้งสาย · มีผลทันที · ผังผู้บริหารไม่เปลี่ยน";
@endphp

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-right-left" :back="route('admin.team-transfer.show', $request)" class="!mb-0" title="">
        <x-slot:title>ดำเนินการย้ายทีม #{{ $request->id }}</x-slot:title>
        <x-slot:sub>สมาชิกจ่ายค่าธรรมเนียมแล้ว — ตรวจข้อมูลด้านล่าง ติ๊กยืนยันให้ครบ แล้วกดย้ายทีม</x-slot:sub>
    </x-royal.page-header>

    @if($errors->any())
        <div class="tr-alert is-danger" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>ดำเนินการไม่สำเร็จ<ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif
    @if($blocked)
        <div class="tr-alert is-danger" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>ย้ายไม่ได้ — {{ ! $member ? 'ไม่พบข้อมูลสมาชิกที่ขอย้าย (อาจถูกลบ)' : 'ไม่พบแม่ทีมใหม่ในคำขอ (อาจถูกลบ)' }}</div>
        </div>
    @elseif($sponsorChanged)
        <div class="tr-alert is-warning" role="alert">
            <i class="fas fa-triangle-exclamation"></i>
            <div>แม่ทีมตอนนี้ของสมาชิกในผังผู้บริโภคคือ <b>{{ $member->unilevelSponsor ? $label($member->unilevelSponsor) : 'ไม่มีแม่ทีม (บนสุดของผัง)' }}</b> ไม่ใช่แม่ทีมเดิมในคำขอ — สมาชิกอาจถูกย้ายไปแล้วหลังส่งคำขอ ตรวจให้แน่ใจก่อนย้าย</div>
        </div>
    @endif

    {{-- ===== สมาชิก + ค่าธรรมเนียม ===== --}}
    <section class="tr-card tr-card-body flex flex-wrap items-center gap-4" aria-label="สมาชิกที่ขอย้าย">
        <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] !w-16 !h-16 !text-2xl {{ $isBiz ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]' }}" aria-hidden="true">{{ $initial($memberName) }}</span>
        <div class="flex-1 min-w-[220px]">
            <h2 class="text-xl font-bold break-words">{{ $memberName }}</h2>
            <div class="text-xs text-tr-muted mt-1 break-words">รหัส {{ $member?->member_code ?? '-' }}@if($request->user?->email) · {{ $request->user->email }}@endif</div>
            <div class="flex flex-wrap gap-2 mt-2.5">
                <span class="tr-pill is-info"><i class="fas fa-wallet"></i> {{ $request->status_label }}</span>
                @if($isBiz)
                    <span class="tr-pill is-info"><i class="fas fa-crown"></i> นักธุรกิจ</span>
                @endif
            </div>
        </div>
        <div class="text-right [&>b]:block [&>b]:text-2xl [&>small]:text-xs [&>small]:text-tr-muted">
            <small>ค่าธรรมเนียมที่จ่าย</small>
            <b>฿{{ number_format((float) $request->transfer_fee, 2) }}</b>
            <small>{{ $request->paid_at ? 'จ่ายเมื่อ '.$thDate($request->paid_at) : 'ไม่มีวันที่ชำระ' }}</small>
        </div>
    </section>

    <div class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== สรุปการย้าย ===== --}}
            <section class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill" aria-labelledby="tt-move-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="tt-move-h"><i class="fas fa-leaf"></i> ย้ายแม่ทีมในผังผู้บริโภค</span><small>ลูกทีมทั้งสายย้ายตาม</small></div>
                <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2.5">
                    @foreach([['แม่ทีมเดิม (ในคำขอ)', $request->oldSponsor, 'ไม่มีแม่ทีม (บนสุดของผัง)'], null, ['แม่ทีมใหม่', $newSponsor, 'ไม่พบแม่ทีมใหม่']] as $side)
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

                @if($moveBinary)
                    <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words mt-3">
                        <li><span><i class="fas fa-code-branch text-tr-muted"></i> ผัง Binary</span><span>ไปอยู่ใต้ {{ $label($request->newBinaryParent) }} {{ $sideTh($request->new_binary_position) }}</span></li>
                    </ul>
                @endif

                @if($request->reason)
                    <p class="text-xs font-bold text-tr-muted mt-3">เหตุผลที่สมาชิกขอย้าย</p>
                    <p class="whitespace-pre-line p-3 rounded-lg bg-tr-sunken leading-7">{{ $request->reason }}</p>
                @endif
            </section>

            {{-- ===== สิ่งที่จะเกิดขึ้น ===== --}}
            <div class="tr-alert is-warning" role="note">
                <i class="fas fa-triangle-exclamation"></i>
                <ul>
                    <li>มีผลทันที — ถ้าต้องการย้อนกลับ ต้องย้ายกลับเองที่หน้า “ย้ายทีมโดยตรง”</li>
                    <li>ลูกทีมของ {{ $memberName }} ในผังผู้บริโภคย้ายตามไปอยู่ใต้แม่ทีมใหม่ทั้งสาย</li>
                    <li>คอม PV ที่เกิดไปแล้วไม่ถูกคำนวณใหม่ · ออเดอร์หลังจากนี้คิดคอม PV ตามผังใหม่</li>
                    <li>ผังผู้บริหาร (นักธุรกิจ) ไม่เปลี่ยน{{ $isBiz ? ' — สมาชิกนี้ยังอยู่ตำแหน่งเดิมในผังผู้บริหาร' : '' }}</li>
                    <li>ระบบแจ้งเตือนสมาชิก แม่ทีมเดิม และแม่ทีมใหม่ ให้อัตโนมัติ</li>
                </ul>
            </div>
        </div>

        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== ยืนยัน ===== --}}
            <form method="POST" action="{{ route('admin.team-transfer.process', $request) }}" class="tr-card tr-card-body space-y-4"
                  x-data="{ busy: false }" @pageshow.window="busy = false"
                  data-confirm="{{ $confirmText }}" data-confirm-title="ยืนยันการย้ายทีม" data-confirm-ok="ย้ายทีม"
                  @submit="if (busy) { $event.preventDefault(); return; } busy = true">
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-clipboard-check"></i> ยืนยันการย้าย</span></div>

                <label class="flex flex-col gap-1.5 min-w-0">
                    <span class="tr-label">หมายเหตุจากแอดมิน (ไม่บังคับ)</span>
                    <textarea name="admin_notes" rows="4" maxlength="1000" class="tr-textarea" placeholder="สมาชิกเห็นหมายเหตุนี้ในหน้าคำขอของตัวเอง">{{ old('admin_notes') }}</textarea>
                    @error('admin_notes')<span class="tr-error">{{ $message }}</span>@enderror
                </label>

                <div class="flex flex-col gap-1.5 min-w-0">
                    <span class="tr-label">ตรวจก่อนย้าย (ติ๊กให้ครบ)</span>
                    @foreach([
                        'แม่ทีมใหม่ถูกต้อง และไม่ใช่ลูกทีมของสมาชิกที่ขอย้าย',
                        'สมาชิกจ่ายค่าธรรมเนียมครบแล้ว',
                        'เข้าใจว่าการย้ายมีผลทันที ย้อนกลับต้องย้ายกลับเอง',
                    ] as $i => $checkText)
                        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]">
                            <input type="checkbox" required @disabled($blocked)>
                            <span>{{ $checkText }}</span>
                        </label>
                    @endforeach
                </div>

                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy || {{ $blocked ? 'true' : 'false' }}">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-right-left'"></i>
                        <span x-text="busy ? 'กำลังย้ายทีม…' : 'ยืนยันย้ายทีม'">ยืนยันย้ายทีม</span>
                    </button>
                    <a href="{{ route('admin.team-transfer.show', $request) }}" class="tr-btn">ยกเลิก</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
