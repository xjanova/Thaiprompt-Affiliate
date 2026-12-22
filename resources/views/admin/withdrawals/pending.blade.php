@extends('layouts.admin-royal')

@section('title', 'คำขอถอนเงินรอดำเนินการ')

@section('content')
<x-royal.page-header title="คำขอถอนเงินรอดำเนินการ" icon="fa-building-columns" sub="ตรวจบัญชีปลายทางก่อนอนุมัติทุกครั้ง">
    <a href="{{ route('admin.withdrawals.index') }}" class="tr-btn"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ประวัติการถอน</a>
</x-royal.page-header>

@if($withdrawals->count() > 0)
@php($unverified = $withdrawals->filter(fn ($w) => $w->paymentMethod && ! $w->paymentMethod->is_verified)->count())
<div class="space-y-4 md:space-y-5"
     x-data="{
        net: @js($withdrawals->mapWithKeys(fn ($w) => [$w->id => (float) $w->net_amount])),
        selectedIds: [],
        get all() { return Object.keys(this.net).length === this.selectedIds.length; },
        get sum() { return '฿' + this.selectedIds.reduce((t, id) => t + this.net[id], 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        toggleAll(on) { this.selectedIds = on ? Object.keys(this.net) : []; },
     }">

    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="รออนุมัติทั้งหมด" :value="number_format($withdrawals->total())" unit="รายการ" icon="fa-clock" tone="info" />
        <x-royal.kpi label="ยอดสุทธิในหน้านี้" :value="'฿'.number_format($withdrawals->sum('net_amount'), 2)" icon="fa-coins" />
        <x-royal.kpi label="บัญชียังไม่ยืนยันในหน้านี้" :value="number_format($unverified)" unit="รายการ" icon="fa-triangle-exclamation"
                     :tone="$unverified ? 'danger' : 'success'" class="col-span-2 lg:col-span-1" />
    </div>

    <section class="tr-card">
        <label class="md:hidden flex items-center gap-3 px-4 py-3 border-b border-tr-border">
            <input type="checkbox" class="tr-check" :checked="all" @change="toggleAll($event.target.checked)"> เลือกทั้งหมดในหน้านี้
        </label>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" class="tr-check" aria-label="เลือกทั้งหมดในหน้านี้" :checked="all" @change="toggleAll($event.target.checked)"></th>
                        <th>คำขอ</th><th>ผู้ขอ</th><th>บัญชีรับเงิน</th>
                        <th class="num">ยอดถอน</th><th class="num">ค่าธรรมเนียม</th><th class="num">ภาษี</th><th class="num">ยอดสุทธิ</th>
                        <th class="act">ดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($withdrawals as $withdrawal)
                        @php($pm = $withdrawal->paymentMethod)
                        <tr>
                            <td>
                                <label class="flex items-center gap-3">
                                    <input type="checkbox" class="tr-check" value="{{ $withdrawal->id }}" x-model="selectedIds" aria-label="เลือกคำขอ {{ $withdrawal->request_id }}">
                                    <b class="md:hidden">{{ $withdrawal->request_id }}</b>
                                </label>
                            </td>
                            <td data-label="วันที่ขอ">
                                <span class="md:block md:max-w-[130px]"><b class="hidden md:block tr-code">{{ $withdrawal->request_id }}</b>
                                <span class="md:text-tr-muted md:text-xs whitespace-nowrap">{{ $withdrawal->created_at->format('d/m/Y H:i') }}</span></span>
                            </td>
                            <td data-label="ผู้ขอ">
                                <span>{{ $withdrawal->user->name }}<span class="sub">{{ $withdrawal->user->email }}</span>
                                @if($withdrawal->user_note)<span class="sub"><i class="fas fa-comment" aria-hidden="true"></i> หมายเหตุ: {{ $withdrawal->user_note }}</span>@endif</span>
                            </td>
                            <td data-label="บัญชีรับเงิน">
                                @if($pm)
                                    <span class="md:block md:min-w-[170px]">{{ $pm->type_label }}@if($pm->bank_name) · {{ $pm->bank_name }}@endif
                                        @if($pm->account_number)<span class="block tr-num">{{ $pm->masked_account_number }}</span>@endif
                                        @if($pm->account_name)<span class="sub">{{ $pm->account_name }}</span>@endif
                                        @if($pm->is_verified)<x-royal.status value="verified" />@else<x-royal.status tone="danger" icon="fa-circle-xmark" label="ยังไม่ยืนยัน" />@endif
                                    </span>
                                @else
                                    <span class="text-tr-muted">ไม่มีข้อมูลบัญชี</span>
                                @endif
                            </td>
                            <td data-label="ยอดถอน" class="num">฿{{ number_format($withdrawal->amount, 2) }}</td>
                            <td data-label="ค่าธรรมเนียม" class="num">฿{{ number_format($withdrawal->fee, 2) }}</td>
                            <td data-label="ภาษี" class="num">฿{{ number_format($withdrawal->tax, 2) }}</td>
                            <td data-label="ยอดสุทธิ" class="num"><b class="text-lg md:text-sm">฿{{ number_format($withdrawal->net_amount, 2) }}</b></td>
                            <td class="act">
                                <form action="{{ route('admin.withdrawals.approve', $withdrawal->id) }}" method="POST" class="inline-block"
                                      data-confirm-title="อนุมัติคำขอ {{ $withdrawal->request_id }}"
                                      data-confirm-amount="฿{{ number_format($withdrawal->net_amount, 2) }}"
                                      data-confirm="ผู้ขอ: {{ $withdrawal->user->name }}
บัญชีรับเงิน: {{ $pm ? trim(($pm->bank_name ?? $pm->type_label).' '.$pm->masked_account_number.' '.$pm->account_name) : 'ไม่มีข้อมูลบัญชี' }}{{ $pm && ! $pm->is_verified ? "\nคำเตือน: บัญชีนี้ยังไม่ผ่านการยืนยัน" : '' }}"
                                      data-confirm-ok="อนุมัติ">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                                </form>
                                <button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline"
                                        x-on:click="$dispatch('show-reject-modal', { id: {{ $withdrawal->id }}, requestId: @js($withdrawal->request_id) })"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                                <a href="{{ route('admin.withdrawals.show', $withdrawal->id) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i> <span class="md:sr-only">รายละเอียด</span></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{ $withdrawals->links('components.royal.pagination') }}

    {{-- อนุมัติหลายรายการ --}}
    <form action="{{ route('admin.withdrawals.batch-approve') }}" method="POST" class="tr-bulk" x-show="selectedIds.length > 0" x-cloak
          data-confirm-title="อนุมัติคำขอที่เลือก"
          :data-confirm-amount="sum" :data-confirm="'อนุมัติคำขอถอนเงิน ' + selectedIds.length + ' รายการพร้อมกัน ตรวจบัญชีปลายทางครบทุกรายการแล้วใช่ไหม'"
          data-confirm-ok="อนุมัติทั้งหมด">
        @csrf
        <template x-for="id in selectedIds" :key="id"><input type="hidden" name="withdrawal_ids[]" :value="id"></template>
        <span class="flex-1 min-w-[180px]">เลือก <b x-text="selectedIds.length"></b> รายการ · ยอดสุทธิ <b x-text="sum"></b></span>
        <button type="button" class="tr-btn" style="background:transparent; color:#fff; border-color:#ffffff59;" @click="selectedIds = []">ล้าง</button>
        <button type="submit" class="tr-btn tr-btn-gold"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติที่เลือก</button>
    </form>
</div>

{{-- ปฏิเสธ: ต้องระบุเหตุผล --}}
<div x-data="{ showModal: false, withdrawalId: null, requestId: '' }"
     x-on:show-reject-modal.window="withdrawalId = $event.detail.id; requestId = $event.detail.requestId; showModal = true; $nextTick(() => $refs.reason.focus())"
     x-on:keydown.escape.window="showModal = false">
    <div class="tr-modal" x-show="showModal" x-cloak x-transition.opacity @click.self="showModal = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="reject-title">
            <div class="tr-modal-h is-danger"><i class="fas fa-ban" aria-hidden="true"></i><h2 id="reject-title">ปฏิเสธคำขอถอนเงิน</h2></div>
            <form x-bind:action="`{{ route('admin.withdrawals.index') }}/${withdrawalId}/reject`" method="POST" data-once>
                @csrf
                <div class="tr-modal-b">
                    <p class="mt-0">รหัสคำขอ <b x-text="requestId"></b></p>
                    <label class="tr-label" for="rejection_reason">เหตุผลในการปฏิเสธ <span class="req">*</span></label>
                    <textarea id="rejection_reason" name="rejection_reason" rows="4" maxlength="500" required class="tr-textarea" x-ref="reason" placeholder="กรุณาระบุเหตุผล"></textarea>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" @click="showModal = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-danger">ยืนยันการปฏิเสธ</button>
                </div>
            </form>
        </div>
    </div>
</div>
@else
<x-royal.card>
    <x-royal.empty icon="fa-circle-check" title="ไม่มีคำขอถอนเงินรอดำเนินการ" text="อนุมัติครบทุกรายการแล้ว">
        <a href="{{ route('admin.withdrawals.index') }}" class="tr-btn">ดูรายการทั้งหมด</a>
    </x-royal.empty>
</x-royal.card>
@endif
@endsection
