@extends('layouts.admin-royal')

@section('title', 'คิวถอน TPIX')

@section('content')
{{-- หน้า: คิวถอน TPIX · ข้อมูลจาก Admin\TpixWithdrawalAdminController@index: $pending, $history (paginate), $stats --}}
@php
    $money = fn ($value) => rtrim(rtrim((string) $value, '0'), '.') ?: '0';
    $refund = fn ($withdrawal) => $money(bcadd((string) $withdrawal->amount, (string) $withdrawal->fee, 18));
    $oldFor = fn ($field, $id) => (int) session('tpix_withdrawal_row') === (int) $id ? old($field) : '';
    $statusBadge = [
        'confirmed' => ['success', 'fa-circle-check', 'ส่งแล้ว'],
        'completed' => ['success', 'fa-circle-check', 'ส่งแล้ว'],
        'cancelled' => ['neutral', 'fa-ban', 'ปฏิเสธ คืนยอดแล้ว'],
        'failed' => ['danger', 'fa-circle-xmark', 'ไม่สำเร็จ'],
        'broadcasted' => ['info', 'fa-spinner', 'กำลังส่ง'],
        'confirming' => ['info', 'fa-spinner', 'กำลังส่ง'],
    ];
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="คิวถอน TPIX" icon="fa-coins" sub="โอนเองก่อน แล้วบันทึก tx hash" />

    {{-- ── วิธีใช้: ต้องเห็นก่อนกดทุกครั้ง ── --}}
    <x-royal.alert tone="warning" title="หน้านี้ไม่ได้ส่งเหรียญให้">
        โอนเหรียญจากกระเป๋าของระบบเองก่อน แล้วค่อยกรอก tx hash ที่นี่
        ระบบตรวจ hash บนเชนไม่ได้ จึงต้องเช็คยอดและที่อยู่ปลายทางให้ตรงก่อนบันทึก
    </x-royal.alert>

    <x-royal.stats :items="[
        ['label' => 'รอดำเนินการ', 'value' => number_format($stats['pending_count']), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'warning'],
        ['label' => 'ยอดที่ต้องส่ง', 'value' => $money($stats['pending_amount']), 'unit' => 'TPIX', 'icon' => 'fa-coins'],
        ['label' => 'ส่งแล้ว', 'value' => number_format($stats['confirmed_count']), 'unit' => 'รายการ', 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ปฏิเสธและคืนยอด', 'value' => number_format($stats['cancelled_count']), 'unit' => 'รายการ', 'icon' => 'fa-ban', 'tone' => 'info'],
    ]" />

    {{-- ── คิวรอดำเนินการ เก่าสุดก่อน: ตารางซ้าย รายละเอียด+ฟอร์มขวา ── --}}
    @if($pending->isEmpty())
        <x-royal.card title="รอดำเนินการ" icon="fa-hourglass-half" flush><x-royal.empty title="ไม่มีรายการรอดำเนินการ" icon="fa-circle-check" /></x-royal.card>
    @else
    <x-royal.desk :ids="$pending->pluck('id')" :open="session('tpix_withdrawal_row')" title="รายละเอียดคำขอ" icon="fa-coins">
        <x-royal.card title="รอดำเนินการ" icon="fa-hourglass-half" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>คำขอ</th><th>สมาชิก</th><th class="num">ยอดที่ต้องส่ง</th><th>ที่อยู่ปลายทาง</th><th>เวลาที่ขอ</th></tr></thead>
                    <tbody>
                        @foreach($pending as $withdrawal)
                            <tr data-row="{{ $withdrawal->id }}">
                                <td data-label="คำขอ"><button type="button" class="tr-rowlink" data-open="{{ $withdrawal->id }}">#{{ $withdrawal->id }}</button></td>
                                <td data-label="สมาชิก">{{ $withdrawal->user?->name ?? 'ไม่พบผู้ใช้' }}</td>
                                <td data-label="ยอดที่ต้องส่ง" class="num"><b>{{ $money($withdrawal->amount) }} TPIX</b></td>
                                <td data-label="ที่อยู่ปลายทาง"><span class="tr-code" title="{{ $withdrawal->to_address }}">{{ Str::limit($withdrawal->to_address, 10).substr($withdrawal->to_address, -6) }}</span></td>
                                <td data-label="เวลาที่ขอ" class="whitespace-nowrap"><span>{{ $withdrawal->created_at->format('d/m/Y') }}<span class="sub">{{ $withdrawal->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-royal.card>
        <div class="mt-4">{{ $pending->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($pending as $withdrawal)
                <div data-detail="{{ $withdrawal->id }}" data-testid="pending-{{ $withdrawal->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="tr-total"><span class="text-tr-muted">ยอดที่ต้องส่ง</span><b class="break-all">{{ $money($withdrawal->amount) }} TPIX</b></div>
                        <div>
                            <span class="tr-label">ที่อยู่ปลายทาง</span>
                            <div class="tr-code break-all select-all">{{ $withdrawal->to_address }}</div>
                        </div>
                        <dl class="tr-dl">
                            <div><dt>สมาชิก</dt><dd>{{ $withdrawal->user?->name ?? 'ไม่พบผู้ใช้' }}<span class="block tr-hint">{{ $withdrawal->user?->email }}</span></dd></div>
                            <div><dt>ค่าธรรมเนียม</dt><dd class="tr-num"><span class="block">{{ $money($withdrawal->fee) }}</span><span class="block tr-hint">ถ้าปฏิเสธคืน {{ $refund($withdrawal) }}</span></dd></div>
                            <div><dt>ขอเมื่อ</dt><dd>{{ $withdrawal->created_at->format('d/m/Y H:i') }}</dd></div>
                        </dl>
                        <form method="POST" action="{{ route('admin.tpix.withdrawals.confirm', $withdrawal->id) }}" class="space-y-2 pt-3 border-t border-tr-gold-line"
                              data-confirm="{{ 'ยืนยันว่าส่ง '.$money($withdrawal->amount).' TPIX ไปที่ '.$withdrawal->to_address.' แล้ว?' }}" data-confirm-ok="ยืนยันว่าส่งแล้ว">
                            @csrf
                            <label class="tr-label" for="tx-hash-{{ $withdrawal->id }}">tx hash หลังโอนแล้ว</label>
                            <input id="tx-hash-{{ $withdrawal->id }}" name="tx_hash" class="tr-input" required autocomplete="off" spellcheck="false"
                                   pattern="0x[a-fA-F0-9]{64}" title="0x ตามด้วยตัวอักษรฐานสิบหก 64 ตัว" placeholder="0x..." value="{{ $oldFor('tx_hash', $withdrawal->id) }}">
                            <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันว่าส่งแล้ว</button>
                        </form>
                        <form method="POST" action="{{ route('admin.tpix.withdrawals.reject', $withdrawal->id) }}" class="space-y-2 pt-3 border-t border-tr-line"
                              data-confirm="{{ 'ปฏิเสธรายการนี้และคืน '.$refund($withdrawal).' TPIX เข้ากระเป๋าสมาชิก?' }}" data-confirm-tone="danger" data-confirm-ok="ปฏิเสธและคืนยอด">
                            @csrf
                            <label class="tr-label" for="reason-{{ $withdrawal->id }}">เหตุผลที่ปฏิเสธ (สมาชิกจะเห็น)</label>
                            <input id="reason-{{ $withdrawal->id }}" name="reason" class="tr-input" required maxlength="500" autocomplete="off" value="{{ $oldFor('reason', $withdrawal->id) }}">
                            <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธและคืนยอด</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif

    {{-- ── ประวัติ ── --}}
    <x-royal.card title="ประวัติ" icon="fa-clock-rotate-left" flush>
        @if($history->isEmpty())
            <x-royal.empty title="ยังไม่มีประวัติ" icon="fa-clock-rotate-left" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สมาชิก</th><th class="num">จำนวน</th><th>ปลายทาง / tx hash</th><th>สถานะ</th><th>ตรวจโดย</th></tr></thead>
                    <tbody>
                        @foreach($history as $withdrawal)
                            @php [$badgeTone, $badgeIcon, $badgeLabel] = $statusBadge[$withdrawal->status] ?? ['neutral', 'fa-circle', $withdrawal->status]; @endphp
                            <tr>
                                <td data-label="สมาชิก">{{ $withdrawal->user?->name ?? 'ไม่พบผู้ใช้' }}</td>
                                <td data-label="จำนวน" class="num"><b>{{ $money($withdrawal->amount) }} TPIX</b></td>
                                <td data-label="ปลายทาง"><span class="tr-code break-all">{{ $withdrawal->to_address }}@if($withdrawal->tx_hash)<span class="sub break-all">{{ $withdrawal->tx_hash }}</span>@endif</span></td>
                                <td data-label="สถานะ"><span><x-royal.status :tone="$badgeTone" :icon="$badgeIcon" :label="$badgeLabel" />
                                    @if($withdrawal->status === 'cancelled' && $withdrawal->error_message)<span class="sub">เหตุผล: {{ $withdrawal->error_message }}</span>@endif</span></td>
                                <td data-label="ตรวจโดย"><span>{{ $withdrawal->reviewer?->name ?? 'ระบบ' }}<span class="sub">{{ $withdrawal->reviewed_at?->format('d/m/Y H:i') ?? '—' }}</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>
    {{ $history->links('components.royal.pagination') }}
</div>
@endsection
