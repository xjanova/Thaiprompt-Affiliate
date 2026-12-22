@extends('layouts.admin-royal')

@section('title', "หนี้ #{$debt->id}")

@section('content')
@php($trTone = ['active' => ['danger', 'fa-triangle-exclamation'], 'paid' => ['success', 'fa-circle-check'], 'waived' => ['warning', 'fa-hand-holding-dollar'], 'cancelled' => ['neutral', 'fa-ban']][$debt->status] ?? ['neutral', 'fa-circle'])
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'หนี้ #'.$debt->id" icon="fa-file-invoice-dollar" :back="route('admin.platform-revenue.debts.index')">
        <x-royal.status :tone="$trTone[0]" :icon="$trTone[1]" :label="$debt->status_label" />
        @if($debt->status === 'active')
            <button type="button" class="tr-btn" x-data x-on:click="$dispatch('waive-debt', '{{ route('admin.platform-revenue.debts.waive', $debt) }}')"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i>ยกเว้น</button>
            <form method="POST" action="{{ route('admin.platform-revenue.debts.cancel', $debt) }}"
                  data-confirm="ยืนยันยกเลิกหนี้?" data-confirm-tone="danger" data-confirm-ok="ยกเลิกหนี้">
                @csrf
                @method('DELETE')
                <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-ban" aria-hidden="true"></i>ยกเลิกหนี้</button>
            </form>
        @endif
    </x-royal.page-header>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <x-royal.card class="xl:col-span-2" title="รายละเอียดหนี้" icon="fa-coins">
            <dl class="tr-dl">
                <div><dt>เหตุผล</dt><dd>{{ $debt->reason }}</dd></div>
                <div><dt>ยอดหนี้เดิม</dt><dd class="tr-num">฿{{ number_format($debt->original_amount, 2) }}</dd></div>
                <div><dt>หักชำระแล้ว</dt><dd class="tr-num">฿{{ number_format($debt->deducted_amount, 2) }}</dd></div>
                @if($debt->status === 'waived' && $debt->waive_reason)
                    <div><dt>เหตุผลที่ยกเว้น</dt><dd>{{ $debt->waive_reason }}{{ $debt->waivedByUser ? ' (โดย '.$debt->waivedByUser->name.')' : '' }}</dd></div>
                @endif
                <div><dt>สร้างเมื่อ</dt><dd>{{ $debt->created_at->format('d/m/Y H:i') }}{{ $debt->createdByUser ? ' โดย '.$debt->createdByUser->name : '' }}</dd></div>
            </dl>
            <div class="tr-total mt-4">
                <span class="text-sm text-tr-muted">คงเหลือ</span>
                <b class="{{ $debt->remaining_amount > 0 ? 'text-tr-danger' : 'text-tr-success' }}">฿{{ number_format($debt->remaining_amount, 2) }}</b>
            </div>
            <div class="mt-4">
                <div class="flex justify-between text-sm mb-1"><span class="text-tr-muted">ความคืบหน้า</span><span class="tr-num">{{ number_format($debt->paid_percentage, 1) }}%</span></div>
                <div class="h-2 rounded-full overflow-hidden bg-tr-sunken" role="progressbar" aria-valuenow="{{ (int) $debt->paid_percentage }}" aria-valuemin="0" aria-valuemax="100" aria-label="ความคืบหน้าการชำระ">
                    <div class="h-full bg-tr-success-fill" style="width: {{ min($debt->paid_percentage, 100) }}%"></div>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ข้อมูลผู้ใช้" icon="fa-user">
            <p class="text-lg font-semibold text-tr-ink">{{ $debt->user->name ?? 'User #'.$debt->user_id }}</p>
            <p class="text-tr-muted break-all">{{ $debt->user->email ?? '' }}</p>
            <a href="{{ route('admin.platform-revenue.debts.user', $debt->user_id) }}" class="tr-btn mt-4"><i class="fas fa-list" aria-hidden="true"></i>หนี้ทั้งหมดของผู้ใช้</a>
        </x-royal.card>
    </div>

    @if(count($deductionHistory) > 0)
        <x-royal.card title="ประวัติการหัก" icon="fa-clock-rotate-left" :flush="true">
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>วันที่</th><th class="num">ยอดที่หัก</th><th>ที่มา</th></tr></thead>
                    <tbody>
                        @foreach($deductionHistory as $history)
                            <tr>
                                <td data-label="วันที่">{{ \Carbon\Carbon::parse($history['date'])->format('d/m/Y H:i') }}</td>
                                <td data-label="ยอดที่หัก" class="num"><b>฿{{ number_format($history['amount'], 2) }}</b></td>
                                <td data-label="ที่มา">{{ ! empty($history['from_earning_id']) ? 'จาก Earning #'.$history['from_earning_id'] : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    @endif
</div>
@include('admin.platform-revenue.debts._waive')
@endsection
