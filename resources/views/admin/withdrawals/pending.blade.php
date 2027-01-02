@extends('layouts.admin-royal')

@section('title', 'คำขอถอนเงินรอดำเนินการ')

@section('content')
<x-royal.page-header title="คำขอถอนเงิน" icon="fa-money-bill-transfer" sub="ตรวจบัญชีปลายทางก่อนอนุมัติทุกครั้ง">
    <a href="{{ route('admin.withdrawal-batches.index') }}" class="tr-btn"><i class="fas fa-file-excel" aria-hidden="true"></i> โอนด้วยไฟล์ SCB</a>
    <a href="{{ route('admin.withdrawals.index') }}" class="tr-btn"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ประวัติการถอน</a>
</x-royal.page-header>

@include('admin.wallet._nav', ['current' => 'withdrawals'])

@php
    // จุดที่ต้องระวังต่อรายการ: ใช้เตือนในหน้าต่างยืนยันตอนอนุมัติหลายรายการ (บัญชีไม่ยืนยัน = เลือกไม่ได้อยู่แล้ว ดู $blocked)
    $risks = $withdrawals->mapWithKeys(function ($w) {
        $why = array_filter([
            match ($w->accountNameCheck()['matched']) { false => 'ชื่อบัญชีไม่ตรงกับ KYC', null => 'เทียบชื่อกับ KYC ไม่ได้', default => null },
        ]);

        return [$w->id => $why ? $w->request_id.' '.($w->user->name ?? '—').': '.implode(', ', $why) : null];
    })->filter();
@endphp
<div class="space-y-4 md:space-y-5"
     x-data="{
        net: @js($withdrawals->reject(fn ($w) => isset($blocked[$w->id]))->mapWithKeys(fn ($w) => [$w->id => (float) $w->net_amount])),
        risks: @js((object) $risks->all()),
        get ask() {
            const bad = this.selectedIds.filter(id => this.risks[id]).map(id => '• ' + this.risks[id]);
            const head = 'อนุมัติคำขอถอนเงิน ' + this.selectedIds.length + ' รายการพร้อมกัน';
            if (!bad.length) return head + '\nบัญชียืนยันแล้วและชื่อตรงกับ KYC ทุกรายการ';
            return head + '\n\nต้องตรวจก่อน ' + bad.length + ' รายการ\n' + bad.join('\n');
        },
        get risky() { return this.selectedIds.some(id => this.risks[id]); },
        selectedIds: [],
        get all() { const n = Object.keys(this.net).length; return n > 0 && n === this.selectedIds.length; },
        get sum() { return '฿' + this.selectedIds.reduce((t, id) => t + this.net[id], 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        toggleAll(on) { this.selectedIds = on ? Object.keys(this.net) : []; },
     }">

    <x-royal.stats :items="[
        ['label' => 'รออนุมัติ', 'value' => number_format($summary['count']), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'ยอดสุทธิที่ต้องโอน', 'value' => '฿'.number_format($summary['net'], 2), 'icon' => 'fa-coins'],
        ['label' => 'ถึงรอบโอนแล้ว ยังไม่โอน', 'value' => number_format($summary['due']), 'unit' => 'รายการ', 'icon' => 'fa-calendar-check', 'tone' => $summary['due'] ? 'warning' : 'success', 'href' => route('admin.withdrawals.index', ['due' => 1])],
        ['label' => 'บัญชียังไม่ยืนยัน', 'value' => number_format($summary['unverified']), 'unit' => 'รายการ', 'icon' => 'fa-triangle-exclamation', 'tone' => $summary['unverified'] ? 'danger' : 'success'],
    ]" />

    @if($withdrawals->isEmpty())
        <section class="tr-card">
            @include('admin.withdrawals._tabs', ['current' => 'queue'])
            <x-royal.empty icon="fa-circle-check" title="ไม่มีคำขอถอนเงินรอดำเนินการ" text="อนุมัติครบทุกรายการแล้ว">
                <a href="{{ route('admin.withdrawals.index') }}" class="tr-btn">ดูรายการทั้งหมด</a>
            </x-royal.empty>
        </section>
    @else
    <x-royal.desk :ids="$withdrawals->pluck('id')" title="รายละเอียดคำขอ" icon="fa-money-check-dollar">
        <section class="tr-card">
            @include('admin.withdrawals._tabs', ['current' => 'queue'])
            <label class="md:hidden flex items-center gap-3 px-4 py-3 border-b border-tr-border">
                <input type="checkbox" class="tr-check" :checked="all" @change="toggleAll($event.target.checked)"> เลือกทั้งหมดในหน้านี้
            </label>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" class="tr-check" aria-label="เลือกทั้งหมดในหน้านี้" :checked="all" @change="toggleAll($event.target.checked)"></th>
                            <th>คำขอ</th><th>ผู้ขอ</th><th>บัญชีรับเงิน</th><th>การยืนยัน</th><th class="num">ยอดสุทธิ</th><th>รอบโอน</th><th>เวลาที่ขอ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($withdrawals as $withdrawal)
                            @php $pm = $withdrawal->paymentMethod; @endphp
                            <tr data-row="{{ $withdrawal->id }}">
                                <td><input type="checkbox" class="tr-check" value="{{ $withdrawal->id }}" x-model="selectedIds" aria-label="เลือกคำขอ {{ $withdrawal->request_id }}" @if(isset($blocked[$withdrawal->id])) disabled title="{{ $blocked[$withdrawal->id] }}" @endif></td>
                                <td data-label="คำขอ"><button type="button" class="tr-rowlink" data-open="{{ $withdrawal->id }}" title="{{ $withdrawal->request_id }}">{{ Str::limit($withdrawal->request_id, 14) }}</button><span class="sub">{{ $withdrawal->wallet_label }}</span></td>
                                <td data-label="ผู้ขอ"><span>{{ $withdrawal->user->name ?? '—' }}@if($withdrawal->user_note) <i class="fas fa-comment text-tr-gold-ink" title="มีหมายเหตุจากผู้ขอ" aria-label="มีหมายเหตุจากผู้ขอ"></i>@endif</span></td>
                                <td data-label="บัญชีรับเงิน">
                                    @if($pm)
                                        <span class="whitespace-nowrap">{{ $pm->bank_name ?: $pm->type_label }} @if($pm->account_number)<span class="tr-num text-tr-muted">{{ $pm->masked_account_number }}</span>@endif</span>
                                    @else
                                        <span class="text-tr-muted">ไม่มีข้อมูลบัญชี</span>
                                    @endif
                                </td>
                                <td data-label="การยืนยัน">
                                    @if($pm?->is_verified)<x-royal.status value="verified" />@else<x-royal.status tone="danger" icon="fa-circle-xmark" label="ยังไม่ยืนยัน" />@endif
                                </td>
                                <td data-label="ยอดสุทธิ" class="num"><b>฿{{ number_format($withdrawal->net_amount, 2) }}</b></td>
                                <td data-label="รอบโอน" class="whitespace-nowrap">{{ $withdrawal->payout_date?->format('d/m/Y') ?? '—' }}</td>
                                <td data-label="เวลาที่ขอ" class="whitespace-nowrap"><span>{{ $withdrawal->created_at->format('d/m/Y') }}<span class="sub">{{ $withdrawal->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $withdrawals->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($withdrawals as $withdrawal)
                @php
                    $pm = $withdrawal->paymentMethod;
                    $check = $withdrawal->accountNameCheck();
                @endphp
                <div data-detail="{{ $withdrawal->id }}" hidden x-data="{ rejecting: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">{{ $withdrawal->request_id }}</b>
                            <x-royal.status :value="$withdrawal->status" :label="$withdrawal->status_label" />
                        </div>

                        @if(isset($blocked[$withdrawal->id]))
                            <x-royal.alert tone="danger" title="อนุมัติรายการนี้ไม่ได้">{{ $blocked[$withdrawal->id] }}
                                @if($pm && ! $pm->is_verified)<a href="{{ route('admin.payout-accounts.index', ['q' => $pm->account_number, 'status' => ['needs_proof' => 'needs_proof', 'rejected' => 'rejected'][$pm->verification_state] ?? 'pending']) }}" class="tr-link block mt-1"><i class="fas fa-user-check" aria-hidden="true"></i> ไปยืนยันบัญชีนี้</a>@endif
                            </x-royal.alert>
                        @endif

                        <div class="tr-total">
                            <span class="text-tr-muted">ยอดสุทธิที่ต้องโอน</span>
                            <b>฿{{ number_format($withdrawal->net_amount, 2) }}</b>
                        </div>
                        <dl class="tr-dl">
                            <div><dt>ยอดที่ขอถอน</dt><dd class="tr-num">฿{{ number_format($withdrawal->amount, 2) }}</dd></div>
                            <div><dt>ค่าธรรมเนียม</dt><dd class="tr-num">฿{{ number_format($withdrawal->fee, 2) }}</dd></div>
                            <div><dt>ภาษี</dt><dd class="tr-num">฿{{ number_format($withdrawal->tax, 2) }}@foreach($withdrawal->taxLineTexts() as $taxLine)<span class="block tr-hint">{{ $taxLine }}</span>@endforeach</dd></div>
                            @if((float) $withdrawal->tax_platform_share > 0)
                                <div><dt>ภาษีที่แพลตฟอร์มออกให้</dt><dd class="tr-num">฿{{ number_format($withdrawal->tax_platform_share, 2) }}</dd></div>
                            @endif
                        </dl>

                        <dl class="tr-dl border-t border-tr-gold-line">
                            <div><dt>ผู้ขอ</dt><dd><a href="{{ route('admin.wallet.member', $withdrawal->user_id) }}" class="tr-link">{{ $withdrawal->user->name ?? '—' }}</a><span class="block tr-hint">{{ $withdrawal->user->email ?? '' }}</span></dd></div>
                            @if($pm)
                                <div><dt>ช่องทาง</dt><dd>{{ $pm->type_label }}@if($pm->bank_name) · {{ $pm->bank_name }}@endif</dd></div>
                                @if($pm->account_number)<div><dt>เลขที่บัญชี</dt><dd class="tr-num">{{ $pm->masked_account_number }}</dd></div>@endif
                                @if($pm->account_name)<div><dt>ชื่อบัญชี</dt><dd>{{ $pm->account_name }}</dd></div>@endif
                            @endif
                            <div><dt>ชื่อจาก KYC</dt><dd>{{ $check['kyc_name'] ?: '—' }}</dd></div>
                            <div>
                                <dt>ผลเทียบชื่อ</dt>
                                <dd>
                                    @if($check['matched'] === null)<x-royal.status tone="neutral" icon="fa-circle-question" label="เทียบไม่ได้" />
                                    @elseif($check['matched'])<x-royal.status tone="success" icon="fa-circle-check" label="ตรงกัน" />
                                    @else<x-royal.status tone="danger" icon="fa-circle-xmark" label="ไม่ตรงกัน" />@endif
                                </dd>
                            </div>
                            <div><dt>ถอนจาก</dt><dd>{{ $withdrawal->wallet_label }}</dd></div>
                            @if($withdrawal->payout_date)<div><dt>รอบโอน</dt><dd>{{ $withdrawal->payout_date_text }}</dd></div>@endif
                            <div><dt>เวลาที่ขอ</dt><dd>{{ $withdrawal->created_at->format('d/m/Y H:i') }}</dd></div>
                            @if($withdrawal->user_note)<div><dt>หมายเหตุ</dt><dd>{{ $withdrawal->user_note }}</dd></div>@endif
                        </dl>
                        <a href="{{ route('admin.withdrawals.show', $withdrawal->id) }}" class="tr-link"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> เปิดหน้ารายละเอียดเต็ม</a>

                        {{-- ปฏิเสธ: ต้องระบุเหตุผล --}}
                        <form id="reject-{{ $withdrawal->id }}" x-show="rejecting" x-cloak action="{{ route('admin.withdrawals.reject', $withdrawal->id) }}" method="POST" data-once>
                            @csrf
                            <input type="hidden" name="return" value="queue">
                            <label class="tr-label" for="reason-{{ $withdrawal->id }}">เหตุผลในการปฏิเสธ <span class="req">*</span></label>
                            <textarea id="reason-{{ $withdrawal->id }}" name="rejection_reason" rows="3" maxlength="500" required class="tr-textarea" x-ref="reason" placeholder="กรุณาระบุเหตุผล"></textarea>
                        </form>
                    </div>
                    <div class="tr-desk-f" x-show="!rejecting">
                        <button type="button" class="tr-btn tr-btn-danger-outline" @click="rejecting = true; $nextTick(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); })"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                        <form action="{{ route('admin.withdrawals.approve', $withdrawal->id) }}" method="POST"
                              data-confirm-title="อนุมัติคำขอ {{ $withdrawal->request_id }}"
                              data-confirm-amount="฿{{ number_format($withdrawal->net_amount, 2) }}"
                              data-confirm="ผู้ขอ: {{ $withdrawal->user->name ?? '—' }}
บัญชีรับเงิน: {{ $pm ? trim(($pm->bank_name ?? $pm->type_label).' '.$pm->masked_account_number.' '.$pm->account_name) : 'ไม่มีข้อมูลบัญชี' }}{{ $check['matched'] === false ? "\nคำเตือน: ชื่อบัญชีไม่ตรงกับ KYC" : '' }}"
                              data-confirm-ok="อนุมัติ">
                            @csrf
                            <input type="hidden" name="return" value="queue">
                            <button type="submit" class="tr-btn tr-btn-success" @disabled(isset($blocked[$withdrawal->id]))><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                        </form>
                    </div>
                    <div class="tr-desk-f" x-show="rejecting" x-cloak>
                        <button type="button" class="tr-btn" @click="rejecting = false">ยกเลิก</button>
                        <button type="submit" form="reject-{{ $withdrawal->id }}" class="tr-btn tr-btn-danger">ยืนยันการปฏิเสธ</button>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>

    {{-- อนุมัติหลายรายการ --}}
    <form action="{{ route('admin.withdrawals.batch-approve') }}" method="POST" class="tr-bulk" x-show="selectedIds.length > 0" x-cloak
          data-confirm-title="อนุมัติคำขอที่เลือก"
          :data-confirm-amount="sum" :data-confirm="ask" :data-confirm-tone="risky ? 'danger' : ''"
          data-confirm-ok="อนุมัติทั้งหมด">
        @csrf
        <template x-for="id in selectedIds" :key="id"><input type="hidden" name="withdrawal_ids[]" :value="id"></template>
        <span class="flex-1 min-w-[180px]">เลือก <b x-text="selectedIds.length"></b> รายการ · ยอดสุทธิ <b x-text="sum"></b></span>
        <button type="button" class="tr-btn" style="background:transparent; color:#fff; border-color:#ffffff59;" @click="selectedIds = []">ล้าง</button>
        <button type="submit" class="tr-btn tr-btn-gold"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติที่เลือก</button>
    </form>
    @endif
</div>
@endsection
