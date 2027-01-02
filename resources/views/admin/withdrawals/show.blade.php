@extends('layouts.admin-royal')

@section('title', 'รายละเอียดคำขอถอนเงิน')

@section('content')
<x-royal.page-header title="รายละเอียดคำขอถอนเงิน" icon="fa-building-columns" sub="รหัสคำขอ: {{ $withdrawal->request_id }} · ถอนจาก{{ $withdrawal->wallet_label }}"
                     :back="route('admin.withdrawals.index')">
    <x-royal.status :value="$withdrawal->status" :label="$withdrawal->status_label" />
</x-royal.page-header>

@php
    // 🏦 (2026-12-21) โอนผ่าน SCB API — รายการที่ยังไม่ล้ม (กำลังโอน/สำเร็จ) ล็อกปุ่มโอนเอง + ตีกลับ
    $activePayout = ($bankPayouts ?? collect())->first(fn ($p) => ! $p->isFailed() && ! $p->isSandbox());
    $payoutSettings = $bankPayoutSettings ?? null;
    $bannerTone = ['pending' => 'warning', 'approved' => 'info', 'completed' => 'success', 'rejected' => 'danger'][$withdrawal->status] ?? 'gold';
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.alert :tone="$bannerTone" title="สถานะ: {{ $withdrawal->status_label }}">
        @if($withdrawal->status == 'pending')
            รอการอนุมัติจากแอดมิน
        @elseif($withdrawal->status == 'approved')
            อนุมัติแล้ว รอดำเนินการโอนเงิน
        @elseif($withdrawal->status == 'completed')
            โอนเงินเรียบร้อยแล้ว
        @elseif($withdrawal->status == 'rejected')
            คำขอถูกปฏิเสธ
        @endif
    </x-royal.alert>

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,65fr)_minmax(0,35fr)] gap-4 md:gap-5 items-start">
        {{-- ซ้าย: ข้อมูลสำหรับตรวจ --}}
        <div class="min-w-0 space-y-4 md:space-y-5">
            <x-royal.card title="รายละเอียดจำนวนเงิน" icon="fa-coins">
                <div class="tr-total mb-3">
                    <span class="text-tr-muted">จำนวนสุทธิที่จะได้รับ</span>
                    <b class="text-tr-success">฿{{ number_format($withdrawal->net_amount, 2) }}</b>
                </div>
                <dl class="tr-dl">
                    @if($withdrawal->payout_date)<div><dt>รอบโอน</dt><dd>{{ $withdrawal->payout_date_text }}</dd></div>@endif
                    <div><dt>จำนวนที่ขอถอน</dt><dd class="tr-num">฿{{ number_format($withdrawal->amount, 2) }}</dd></div>
                    <div><dt>ค่าธรรมเนียม</dt><dd class="tr-num text-tr-danger">− ฿{{ number_format($withdrawal->fee, 2) }}</dd></div>
                    <div>
                        <dt>ภาษี ({{ (float) $withdrawal->amount > 0 ? rtrim(rtrim(number_format((float) $withdrawal->tax / (float) $withdrawal->amount * 100, 2), "0"), ".") : 0 }}%)</dt>
                        <dd class="tr-num text-tr-danger">− ฿{{ number_format($withdrawal->tax, 2) }}</dd>
                    </div>
                    @foreach($withdrawal->taxLineTexts() as $taxLine)
                        <div><dt>{{ $loop->first ? 'ที่มาของเงิน' : '' }}</dt><dd class="tr-num tr-hint">{{ $taxLine }}</dd></div>
                    @endforeach
                    @if((float) $withdrawal->tax_platform_share > 0)
                        <div><dt>ภาษีที่แพลตฟอร์มออกให้</dt><dd class="tr-num">฿{{ number_format($withdrawal->tax_platform_share, 2) }}<span class="block tr-hint">ไม่หักจากผู้ถอน · ลงบัญชีให้ตอนโอนสำเร็จ</span></dd></div>
                    @endif
                </dl>
            </x-royal.card>

            @if($withdrawal->paymentMethod)
                <x-royal.card title="ช่องทางรับเงิน" icon="fa-money-check">
                    <dl class="tr-dl">
                        <div><dt>ประเภท</dt><dd>{{ $withdrawal->paymentMethod->type_label }}</dd></div>
                        @if($withdrawal->paymentMethod->bank_name)
                            <div><dt>ธนาคาร</dt><dd>{{ $withdrawal->paymentMethod->bank_name }}</dd></div>
                        @endif
                        @if($withdrawal->paymentMethod->account_number)
                            <div><dt>เลขที่บัญชี</dt><dd class="tr-num text-lg">{{ $withdrawal->paymentMethod->account_number }}</dd></div>
                        @endif
                        @if($withdrawal->paymentMethod->account_name)
                            <div><dt>ชื่อบัญชี</dt><dd>{{ $withdrawal->paymentMethod->account_name }}</dd></div>
                        @endif
                    </dl>
                </x-royal.card>
            @endif

            {{-- เทียบชื่อบัญชีรับเงินกับชื่อจากบัตร (KYC) — กติกา: ต้องชื่อเดียวกัน --}}
            @php
                $kycOwner = $withdrawal->user;
                $latestKyc = $kycOwner?->latestKycVerification;
                $accName = (string) ($withdrawal->paymentMethod->account_name ?? '');
                ['kyc_name' => $kycName, 'matched' => $kycNameMatched] = $withdrawal->accountNameCheck();
            @endphp
            <x-royal.card title="ตรวจชื่อบัญชีกับ KYC" icon="fa-id-card">
                <dl class="tr-dl">
                    <div>
                        <dt>สถานะ KYC</dt>
                        <dd>
                            @if($kycOwner->isKycVerified())
                                <x-royal.status tone="success" icon="fa-circle-check" label="ยืนยันตัวตนแล้ว" />
                            @else
                                <x-royal.status tone="danger" icon="fa-triangle-exclamation" label="ยังไม่ผ่านการยืนยันตัวตน" />
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>ชื่อจากบัตรประชาชน (OCR)</dt>
                        <dd>{{ $kycName !== '' ? $kycName : '— อ่านจากบัตรไม่ได้ กรุณาเปิดดูรูปบัตร —' }}</dd>
                    </div>
                </dl>
                @if($kycName !== '' && $accName !== '')
                    <x-royal.alert :tone="$kycNameMatched ? 'success' : 'warning'" class="mt-3">
                        <strong>{{ $kycNameMatched ? 'ชื่อบัญชีตรงกับบัตร' : 'ชื่อบัญชีไม่ตรงกับบัตร — ตรวจด้วยตนเองก่อนอนุมัติ' }}</strong>
                    </x-royal.alert>
                @endif
                @if($latestKyc)
                    <a href="{{ route('admin.kyc.show', $latestKyc) }}" class="tr-btn tr-btn-sm mt-3"><i class="fas fa-address-card" aria-hidden="true"></i> เปิดดูเอกสาร KYC (บัตร + เซลฟี่)</a>
                @endif
            </x-royal.card>

            <x-royal.card title="ข้อมูลผู้ขอถอน" icon="fa-user">
                <dl class="tr-dl">
                    <div><dt>ชื่อ</dt><dd><a href="{{ route('admin.wallet.member', $withdrawal->user_id) }}" class="tr-link">{{ $withdrawal->user->name ?? 'ผู้ใช้ #'.$withdrawal->user_id }}</a></dd></div>
                    <div><dt>อีเมล</dt><dd>{{ $withdrawal->user->email ?? '—' }}</dd></div>
                    <div><dt>กระเป๋าเงิน</dt><dd><a href="{{ route('admin.wallet.show', $withdrawal->wallet_id) }}" class="tr-link tr-code">{{ $withdrawal->wallet->wallet_address ?? '#'.$withdrawal->wallet_id }}</a></dd></div>
                </dl>
            </x-royal.card>

            @if($withdrawal->user_note)
                <x-royal.card title="หมายเหตุจากผู้ขอ" icon="fa-comment">
                    <p class="m-0 break-words">{{ $withdrawal->user_note }}</p>
                </x-royal.card>
            @endif

            @if($withdrawal->status == 'rejected')
                <x-royal.card title="เหตุผลในการปฏิเสธ" icon="fa-ban">
                    <x-royal.alert tone="danger">
                        <span class="block break-words">{{ $withdrawal->rejection_reason }}</span>
                        @if($withdrawal->rejectedBy)
                            <span class="block mt-2 text-tr-muted text-sm">ปฏิเสธโดย: {{ $withdrawal->rejectedBy->name }}</span>
                            <span class="block text-tr-muted text-xs">{{ $withdrawal->rejected_at->format('d/m/Y H:i') }}</span>
                        @endif
                    </x-royal.alert>
                </x-royal.card>
            @endif

            @if($withdrawal->status == 'completed')
                <x-royal.card title="ข้อมูลการโอนเงิน" icon="fa-money-bill-transfer">
                    @if($withdrawal->transfer_slip)
                        <p class="tr-label">สลิปการโอน</p>
                        <img src="{{ asset($withdrawal->transfer_slip) }}" alt="สลิปการโอน" class="w-full max-w-md rounded-xl border border-tr-border mb-4">
                    @endif
                    @if($withdrawal->transfer_note)
                        <x-royal.alert tone="success" title="หมายเหตุจากแอดมิน">{{ $withdrawal->transfer_note }}</x-royal.alert>
                    @endif
                    <p class="tr-help">โอนเรียบร้อยเมื่อ: {{ $withdrawal->transfer_completed_at->format('d/m/Y H:i') }}</p>
                </x-royal.card>
            @endif

            @if(($bankPayouts ?? collect())->isNotEmpty())
                <x-royal.card title="ประวัติโอนผ่าน SCB" icon="fa-clock-rotate-left">
                    <div class="space-y-3">
                        @foreach($bankPayouts as $p)
                            <div class="rounded-xl p-3 border {{ $p->isCompleted() ? 'border-tr-success' : ($p->isFailed() ? 'border-tr-danger' : 'border-tr-border') }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <x-royal.status :tone="$p->isCompleted() ? 'success' : ($p->isFailed() ? 'danger' : 'warning')"
                                                    :icon="$p->isCompleted() ? 'fa-circle-check' : ($p->isFailed() ? 'fa-circle-xmark' : 'fa-clock')"
                                                    :label="$p->status_label" />
                                    <b class="tr-num">฿{{ number_format((float) $p->amount, 2) }}</b>
                                </div>
                                <p class="tr-code text-tr-muted break-all mt-2 mb-0">{{ $p->partner_transaction_id }}{{ $p->tokenizer_id ? ' / '.$p->tokenizer_id : '' }}</p>
                                <p class="tr-hint m-0">{{ $p->created_at->format('d/m/Y H:i') }} · {{ $p->trigger === 'auto' ? 'อัตโนมัติ' : 'แอดมินกด' }} · {{ $p->environment }}</p>
                                @if($p->error_message)
                                    <p class="text-sm mt-1 mb-0 break-words {{ $p->isFailed() ? 'text-tr-danger' : 'text-tr-gold-ink' }}">{{ $p->error_message }}</p>
                                @endif

                                @if($p->isFile())
                                    <a href="{{ route('admin.withdrawal-batches.show', $p->batch_id) }}" class="tr-link block mt-2"><i class="fas fa-file-excel" aria-hidden="true"></i> เปิดรอบโอนด้วยไฟล์</a>
                                @elseif($p->isOpen())
                                    <form action="{{ route('admin.withdrawals.bank-payout.reconcile', [$withdrawal->id, $p->id]) }}" method="POST" class="mt-3" data-once>
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-rotate" aria-hidden="true"></i> ถามสถานะกับ SCB ตอนนี้</button>
                                    </form>
                                    @php $startedAt = $p->initiated_at ?? $p->created_at; @endphp
                                    @if($startedAt && $startedAt->diffInMinutes(now(), true) >= ($bankPayoutStuckMinutes ?? 60))
                                        <form action="{{ route('admin.withdrawals.bank-payout.resolve', [$withdrawal->id, $p->id]) }}" method="POST" class="mt-3 space-y-2"
                                              data-confirm="ยืนยันปิดผลการโอนเอง? ตรวจรายการเดินบัญชีบริษัทแล้วใช่ไหม">
                                            @csrf
                                            <p class="tr-help m-0">ธนาคารไม่ตอบสถานะนานเกินไป ตรวจรายการเดินบัญชีบริษัทแล้วปิดผลเอง</p>
                                            <select name="outcome" required class="tr-select" aria-label="ผลที่ตรวจพบ">
                                                <option value="">— ผลที่ตรวจพบ —</option>
                                                <option value="completed">เงินออกจากบัญชีแล้ว (ปิดคำขอเป็นโอนแล้ว)</option>
                                                <option value="failed">ไม่มีเงินออก (ปลดให้สั่งใหม่/ตีกลับได้)</option>
                                            </select>
                                            <input type="text" name="note" required minlength="5" maxlength="300" class="tr-input" aria-label="สิ่งที่เห็นในรายการเดินบัญชี"
                                                   placeholder="สิ่งที่เห็นในรายการเดินบัญชี เช่น วันเวลา ยอด">
                                            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block">ปิดผลเอง</button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                </x-royal.card>
            @endif
        </div>

        {{-- ขวา: ดำเนินการ + ลำดับขั้น --}}
        <div class="min-w-0 space-y-4 md:space-y-5">
            @if($withdrawal->isPending())
                <x-royal.card title="การจัดการ" icon="fa-gavel">
                    <div class="space-y-3">
                        @if($approveBlocked)
                            <x-royal.alert tone="danger" title="อนุมัติรายการนี้ไม่ได้">{{ $approveBlocked }}
                                @if($withdrawal->paymentMethod && ! $withdrawal->paymentMethod->is_verified)<a href="{{ route('admin.payout-accounts.index', ['q' => $withdrawal->paymentMethod->account_number, 'status' => ['needs_proof' => 'needs_proof', 'rejected' => 'rejected'][$withdrawal->paymentMethod->verification_state] ?? 'pending']) }}" class="tr-link block mt-1"><i class="fas fa-user-check" aria-hidden="true"></i> ไปยืนยันบัญชีนี้</a>@endif
                            </x-royal.alert>
                        @endif
                        <form action="{{ route('admin.withdrawals.approve', $withdrawal->id) }}" method="POST" data-once
                              data-confirm-title="อนุมัติคำขอ {{ $withdrawal->request_id }}"
                              data-confirm-amount="฿{{ number_format($withdrawal->net_amount, 2) }}"
                              data-confirm="ผู้ขอ: {{ $withdrawal->user->name ?? '-' }} · ตรวจบัญชีปลายทางแล้วใช่ไหม"
                              data-confirm-ok="อนุมัติ">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-success tr-btn-block" @disabled($approveBlocked)><i class="fas fa-check" aria-hidden="true"></i> อนุมัติคำขอ</button>
                        </form>
                        <button type="button" x-data x-on:click="$dispatch('show-reject-modal')" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธคำขอ</button>
                    </div>
                </x-royal.card>
            @endif

            @if($withdrawal->isApproved() && $payoutSettings && $payoutSettings->is_enabled && ! $activePayout)
                <x-royal.card title="โอนผ่าน SCB" icon="fa-building-columns">
                    <div class="space-y-3">
                        @if($payoutSettings->isReady())
                            @if($payoutSettings->isSandbox())
                                <x-royal.alert tone="warning" icon="fa-flask">
                                    <strong>โหมดทดสอบ (Sandbox) — ไม่มีเงินออกจริง และคำขอนี้จะยังรอโอนเหมือนเดิม</strong>
                                </x-royal.alert>
                            @else
                                <p class="text-tr-muted m-0">โอนยอดสุทธิ <b class="tr-num">{{ number_format($withdrawal->net_amount, 2) }}</b> บาท จากบัญชีบริษัทเข้าบัญชีผู้ถอนทันที</p>
                            @endif
                            <form action="{{ route('admin.withdrawals.bank-payout', $withdrawal->id) }}" method="POST"
                                  x-data="{ busy: false }" @submit="busy = true"
                                  data-confirm="{{ $payoutSettings->isSandbox() ? 'ทดสอบสั่งโอน (ไม่มีเงินออกจริง)' : 'ยืนยันโอนเงินจริง' }} {{ number_format($withdrawal->net_amount, 2) }} บาท ผ่าน SCB?"
                                  data-confirm-amount="฿{{ number_format($withdrawal->net_amount, 2) }}">
                                @csrf
                                <button type="submit" :disabled="busy" class="tr-btn tr-btn-success tr-btn-block">
                                    <span x-show="!busy">{{ $payoutSettings->isSandbox() ? 'ทดสอบโอนผ่าน SCB' : 'โอนผ่าน SCB' }}</span><span x-show="busy" x-cloak>กำลังโอน…</span>
                                </button>
                            </form>
                        @else
                            <x-royal.alert tone="warning">ตั้งค่า SCB ยังไม่ครบ: {{ implode(', ', $payoutSettings->missingFields()) }}</x-royal.alert>
                            <a href="{{ route('admin.bank-payout.index') }}" class="tr-btn tr-btn-block">ไปหน้าตั้งค่า <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                        @endif
                    </div>
                </x-royal.card>
            @endif

            @if($withdrawal->isApproved() && ! $activePayout)
                <x-royal.card title="ดำเนินการโอนเงิน" icon="fa-file-arrow-up">
                    <form action="{{ route('admin.withdrawals.complete', $withdrawal->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4" data-once>
                        @csrf
                        <div>
                            <label class="tr-label" for="transfer_slip">อัปโหลดสลิปการโอน <span class="req">*</span></label>
                            <input id="transfer_slip" type="file" name="transfer_slip" accept="image/*" required class="tr-input">
                            @error('transfer_slip')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="transfer_note">หมายเหตุ</label>
                            <textarea id="transfer_note" name="transfer_note" rows="3" class="tr-textarea" placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"></textarea>
                            @error('transfer_note')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-circle-check" aria-hidden="true"></i> ยืนยันการโอนเงิน</button>
                    </form>

                    {{-- ข้อ 13 (เจ้าของตัดสิน 2026-12-19): โอนไม่สำเร็จ (บัญชีผิด/ธนาคารตีกลับ) → ตีกลับคำขอ เงินคืนกระเป๋าผู้ใช้ --}}
                    <button type="button" x-data x-on:click="$dispatch('show-reject-modal')" class="tr-btn tr-btn-danger-outline tr-btn-block mt-3 !whitespace-normal">
                        <i class="fas fa-rotate-left" aria-hidden="true"></i> โอนไม่สำเร็จ ตีกลับและคืนเงินเข้ากระเป๋า
                    </button>
                </x-royal.card>
            @endif

            <x-royal.card title="ไทม์ไลน์" icon="fa-list-check">
                <ol class="tr-steps">
                    <li class="is-done">
                        <b class="block">ส่งคำขอ</b>
                        <span class="tr-hint block">{{ $withdrawal->created_at->format('d/m/Y H:i') }}</span>
                    </li>
                    @if($withdrawal->approved_at)
                        <li class="is-done">
                            <b class="block">อนุมัติ</b>
                            <span class="tr-hint block">{{ $withdrawal->approved_at->format('d/m/Y H:i') }}</span>
                            @if($withdrawal->approvedBy)<span class="tr-hint block">โดย: {{ $withdrawal->approvedBy->name }}</span>@endif
                        </li>
                    @endif
                    @if($withdrawal->transfer_completed_at)
                        <li class="is-done">
                            <b class="block">โอนเรียบร้อย</b>
                            <span class="tr-hint block">{{ $withdrawal->transfer_completed_at->format('d/m/Y H:i') }}</span>
                        </li>
                    @endif
                    @if($withdrawal->rejected_at)
                        <li class="is-bad">
                            <b class="block">ปฏิเสธ</b>
                            <span class="tr-hint block">{{ $withdrawal->rejected_at->format('d/m/Y H:i') }}</span>
                            @if($withdrawal->rejectedBy)<span class="tr-hint block">โดย: {{ $withdrawal->rejectedBy->name }}</span>@endif
                        </li>
                    @endif
                    @if($withdrawal->isPending() || $withdrawal->isApproved())
                        <li class="is-now"><b class="block">{{ $withdrawal->isPending() ? 'รอการอนุมัติจากแอดมิน' : 'รอดำเนินการโอนเงิน' }}</b></li>
                    @endif
                </ol>
            </x-royal.card>
        </div>
    </div>
</div>

{{-- ปฏิเสธ: ต้องระบุเหตุผล --}}
<div x-data="{ showModal: false }"
     x-on:show-reject-modal.window="showModal = true; $nextTick(() => $refs.reason.focus())"
     x-on:keydown.escape.window="showModal = false">
    <div class="tr-modal" x-show="showModal" x-cloak x-transition.opacity @click.self="showModal = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="reject-title">
            <div class="tr-modal-h is-danger"><i class="fas fa-ban" aria-hidden="true"></i><h2 id="reject-title">ปฏิเสธคำขอถอนเงิน</h2></div>
            <form action="{{ route('admin.withdrawals.reject', $withdrawal->id) }}" method="POST" data-once>
                @csrf
                <div class="tr-modal-b">
                    <p class="mt-0">รหัสคำขอ: <b>{{ $withdrawal->request_id }}</b></p>
                    <label class="tr-label" for="rejection_reason">เหตุผลในการปฏิเสธ <span class="req">*</span></label>
                    <textarea id="rejection_reason" name="rejection_reason" rows="4" maxlength="500" required class="tr-textarea" x-ref="reason" placeholder="กรุณาระบุเหตุผล..."></textarea>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" x-on:click="showModal = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-danger">ยืนยันการปฏิเสธ</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
