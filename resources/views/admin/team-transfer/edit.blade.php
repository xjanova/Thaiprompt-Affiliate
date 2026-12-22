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
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'ดำเนินการย้ายทีม #'.$request->id)

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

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
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ย้ายทีม · ดำเนินการ</div>
            <h1 class="mld-title">ดำเนินการย้ายทีม #{{ $request->id }}</h1>
            <p class="mld-sub">สมาชิกจ่ายค่าธรรมเนียมแล้ว — ตรวจข้อมูลด้านล่าง ติ๊กยืนยันให้ครบ แล้วกดย้ายทีม</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.team-transfer.show', $request) }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายละเอียด</a>
        </div>
    </div>

    @if(session('error'))
        <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><div>{{ session('error') }}</div></div>
    @endif
    @if($errors->any())
        <div class="mld-alert mld-alert--bad" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>ดำเนินการไม่สำเร็จ<ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif
    @if($blocked)
        <div class="mld-alert mld-alert--bad" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>ย้ายไม่ได้ — {{ ! $member ? 'ไม่พบข้อมูลสมาชิกที่ขอย้าย (อาจถูกลบ)' : 'ไม่พบแม่ทีมใหม่ในคำขอ (อาจถูกลบ)' }}</div>
        </div>
    @elseif($sponsorChanged)
        <div class="mld-alert mld-alert--warn" role="alert">
            <i class="fas fa-triangle-exclamation"></i>
            <div>แม่ทีมตอนนี้ของสมาชิกในผังผู้บริโภคคือ <b>{{ $member->unilevelSponsor ? $label($member->unilevelSponsor) : 'ไม่มีแม่ทีม (บนสุดของผัง)' }}</b> ไม่ใช่แม่ทีมเดิมในคำขอ — สมาชิกอาจถูกย้ายไปแล้วหลังส่งคำขอ ตรวจให้แน่ใจก่อนย้าย</div>
        </div>
    @endif

    {{-- ===== สมาชิก + ค่าธรรมเนียม ===== --}}
    <section class="tp-card mld-profile" aria-label="สมาชิกที่ขอย้าย">
        <span class="mld-av mld-av--lg {{ $isBiz ? 'mld-av--mg' : 'mld-av--pv' }}" aria-hidden="true">{{ $initial($memberName) }}</span>
        <div class="mld-profile__txt">
            <h2 class="mld-profile__name">{{ $memberName }}</h2>
            <div class="mld-profile__meta">รหัส {{ $member?->member_code ?? '-' }}@if($request->user?->email) · {{ $request->user->email }}@endif</div>
            <div class="mld-chips">
                <span class="mld-tag mld-tag--mg"><i class="fas fa-wallet"></i> {{ $request->status_label }}</span>
                @if($isBiz)
                    <span class="mld-tag mld-tag--mg"><i class="fas fa-crown"></i> นักธุรกิจ</span>
                @endif
            </div>
        </div>
        <div class="mld-profile__code">
            <small>ค่าธรรมเนียมที่จ่าย</small>
            <b>฿{{ number_format((float) $request->transfer_fee, 2) }}</b>
            <small>{{ $request->paid_at ? 'จ่ายเมื่อ '.$thDate($request->paid_at) : 'ไม่มีวันที่ชำระ' }}</small>
        </div>
    </section>

    <div class="mld-gp">
        <div class="mld-col">
            {{-- ===== สรุปการย้าย ===== --}}
            <section class="tp-card mld-card mld-card--pv" aria-labelledby="tt-move-h">
                <div class="mld-h"><span id="tt-move-h"><i class="fas fa-leaf"></i> ย้ายแม่ทีมในผังผู้บริโภค</span><small>ลูกทีมทั้งสายย้ายตาม</small></div>
                <div class="mld-move">
                    @foreach([['แม่ทีมเดิม (ในคำขอ)', $request->oldSponsor, 'ไม่มีแม่ทีม (บนสุดของผัง)'], null, ['แม่ทีมใหม่', $newSponsor, 'ไม่พบแม่ทีมใหม่']] as $side)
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

                @if($moveBinary)
                    <ul class="mld-rows mld-rows--kv mld-gap-t">
                        <li><span><i class="fas fa-code-branch mld-ink2"></i> ผัง Binary</span><span>ไปอยู่ใต้ {{ $label($request->newBinaryParent) }} {{ $sideTh($request->new_binary_position) }}</span></li>
                    </ul>
                @endif

                @if($request->reason)
                    <p class="mld-sublbl mld-gap-t">เหตุผลที่สมาชิกขอย้าย</p>
                    <p class="mld-prose">{{ $request->reason }}</p>
                @endif
            </section>

            {{-- ===== สิ่งที่จะเกิดขึ้น ===== --}}
            <div class="mld-alert mld-alert--warn" role="note">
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

        <div class="mld-col">
            {{-- ===== ยืนยัน ===== --}}
            <form method="POST" action="{{ route('admin.team-transfer.process', $request) }}" class="tp-card mld-card mld-panel"
                  x-data="{ busy: false }" @pageshow.window="busy = false"
                  data-confirm="{{ $confirmText }}" data-confirm-title="ยืนยันการย้ายทีม" data-confirm-ok="ย้ายทีม"
                  @submit="if (busy) { $event.preventDefault(); return; } busy = true">
                @csrf
                <div class="mld-h"><span><i class="fas fa-clipboard-check"></i> ยืนยันการย้าย</span></div>

                <label class="mld-field">
                    <span class="mld-label">หมายเหตุจากแอดมิน (ไม่บังคับ)</span>
                    <textarea name="admin_notes" rows="4" maxlength="1000" class="mld-input mld-input--area" placeholder="สมาชิกเห็นหมายเหตุนี้ในหน้าคำขอของตัวเอง">{{ old('admin_notes') }}</textarea>
                    @error('admin_notes')<span class="mld-err">{{ $message }}</span>@enderror
                </label>

                <div class="mld-field">
                    <span class="mld-label">ตรวจก่อนย้าย (ติ๊กให้ครบ)</span>
                    @foreach([
                        'แม่ทีมใหม่ถูกต้อง และไม่ใช่ลูกทีมของสมาชิกที่ขอย้าย',
                        'สมาชิกจ่ายค่าธรรมเนียมครบแล้ว',
                        'เข้าใจว่าการย้ายมีผลทันที ย้อนกลับต้องย้ายกลับเอง',
                    ] as $i => $checkText)
                        <label class="mld-check">
                            <input type="checkbox" required @disabled($blocked)>
                            <span>{{ $checkText }}</span>
                        </label>
                    @endforeach
                </div>

                <div class="mld-actions">
                    <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy || {{ $blocked ? 'true' : 'false' }}">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-right-left'"></i>
                        <span x-text="busy ? 'กำลังย้ายทีม…' : 'ยืนยันย้ายทีม'">ยืนยันย้ายทีม</span>
                    </button>
                    <a href="{{ route('admin.team-transfer.show', $request) }}" class="tp-btn">ยกเลิก</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
