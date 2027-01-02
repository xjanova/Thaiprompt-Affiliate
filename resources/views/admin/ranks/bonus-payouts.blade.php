{{--
    โบนัสยศรออนุมัติ — RankBonusPayoutController::index
    ข้อมูล: $payouts · $totals (นับทั้งตาราง ตามสถานะ) · $status · $fund (กองโบนัสยศ) · $feeBalance · $canMoveFund
    จ่ายจากกองโบนัสยศเท่านั้น เงินไม่พอ = อนุมัติไม่ผ่าน คำขอยังรออยู่
--}}
@extends('layouts.admin-royal')

@section('title', 'โบนัสยศรออนุมัติ')

@php
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warning', 'fa-hourglass-half'],
        'paid' => ['จ่ายแล้ว', 'success', 'fa-circle-check'],
        'rejected' => ['ไม่จ่าย', 'danger', 'fa-circle-xmark'],
    ];
    $count = fn (string $key) => (int) ($totals[$key]->n ?? 0);
    $sum = fn (string $key) => (float) ($totals[$key]->amount ?? 0);
    $tabs = [['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => route('admin.ranks.bonus-payouts.index'), 'active' => $status === '', 'count' => (int) $totals->sum('n')]];
    foreach ($statusMeta as $key => [$label, $tone, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => route('admin.ranks.bonus-payouts.index', ['status' => $key]), 'active' => $status === $key, 'count' => $count($key), 'hot' => $key === 'pending'];
    }
    $balance = (float) $fund->balance;
    $short = max(0, $sum('pending') - $balance);
    $baht = fn ($n) => '฿'.number_format((float) $n, 2);
@endphp

@section('content')
<x-royal.page-header title="โบนัสยศรออนุมัติ" icon="fa-gift" sub="ระบบไม่จ่ายเอง แอดมินต้องกดอนุมัติทุกก้อน และจ่ายจากกองโบนัสยศเท่านั้น" :back="route('admin.ranks.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'เงินในกองโบนัสยศ', 'value' => $baht($balance), 'icon' => 'fa-piggy-bank', 'tone' => 'info'],
        ['label' => 'รออนุมัติ '.number_format($count('pending')).' รายการ', 'value' => $baht($sum('pending')), 'icon' => 'fa-hourglass-half', 'tone' => 'warning'],
        ['label' => 'จ่ายแล้ว '.number_format($count('paid')).' รายการ', 'value' => $baht($sum('paid')), 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ]" />

    @if($short > 0)
        <x-royal.alert tone="warning">เงินในกองยังขาดอีก {{ $baht($short) }} ถ้าจะอนุมัติครบทุกรายการที่รออยู่</x-royal.alert>
    @endif

    @if($canMoveFund)
        <x-royal.card title="เติมหรือคืนเงินกองโบนัสยศ" icon="fa-right-left">
            <form method="POST" action="{{ route('admin.ranks.bonus-payouts.fund') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end"
                  data-confirm="ย้ายเงินตามจำนวนที่กรอก ?" data-confirm-ok="ย้ายเงิน">
                @csrf
                <input type="hidden" name="form_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                <div>
                    <label class="tr-label" for="fund-direction">รายการ</label>
                    <select id="fund-direction" name="direction" class="tr-select">
                        <option value="in" @selected(old('direction', 'in') === 'in')>เติมเข้ากอง</option>
                        <option value="out" @selected(old('direction') === 'out')>คืนกลับค่าธรรมเนียม</option>
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="fund-amount">จำนวนเงิน (บาท)</label>
                    <input id="fund-amount" type="number" name="amount" value="{{ old('amount') }}" min="1" step="0.01" inputmode="decimal" class="tr-input" required>
                </div>
                <div>
                    <label class="tr-label" for="fund-note">หมายเหตุ (ไม่บังคับ)</label>
                    <input id="fund-note" type="text" name="note" value="{{ old('note') }}" maxlength="200" class="tr-input">
                </div>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-right-left" aria-hidden="true"></i> ย้ายเงิน</button>
            </form>
            @error('amount')<p class="mt-2 text-sm text-tr-danger" role="alert">{{ $message }}</p>@enderror
            <p class="tr-hint mt-3">เงินมาจากกระเป๋าค่าธรรมเนียม Platform ตอนนี้มี {{ $baht($feeBalance) }} กระเป๋านี้ใช้จ่ายส่วนแบ่งอื่นด้วย เติมเท่าที่ตั้งใจให้เป็นโบนัส</p>
        </x-royal.card>
    @endif

    @error('reason')<x-royal.alert tone="danger">{{ $message }}</x-royal.alert>@enderror

    @if($payouts->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะโบนัสยศ" :items="$tabs" />
            <x-royal.empty :title="$status !== '' ? 'ไม่มีรายการสถานะ “'.$statusMeta[$status][0].'”' : 'ยังไม่มีโบนัสยศรออนุมัติ'" icon="fa-gift" />
        </section>
        {{ $payouts->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$payouts->pluck('id')" title="ตรวจโบนัสยศ" icon="fa-gift">
        <section class="tr-card">
            <x-royal.tabs label="สถานะโบนัสยศ" :items="$tabs" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สมาชิก</th><th>โบนัส</th><th>จำนวนเงิน</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @foreach($payouts as $payout)
                            @php [$stTh, $stTone, $stIcon] = $statusMeta[$payout->status] ?? [$payout->status, 'neutral', 'fa-circle']; @endphp
                            <tr data-row="{{ $payout->id }}">
                                <td data-label="สมาชิก"><span><button type="button" class="tr-rowlink" data-open="{{ $payout->id }}">{{ $payout->user?->name ?? 'ไม่พบบัญชีผู้ใช้' }}</button><span class="sub">{{ $payout->created_at?->format('d/m/Y H:i') }} น.</span></span></td>
                                <td data-label="โบนัส"><span>{{ $payout->bonus_name }}<span class="sub">{{ $payout->rank?->name_th ?: ($payout->rank?->name ?? 'ยศที่ถูกลบ') }}@if($payout->period) · เดือน {{ $payout->period }}@endif</span></span></td>
                                <td data-label="จำนวนเงิน" class="tr-num">{{ $baht($payout->amount) }}</td>
                                <td data-label="สถานะ"><x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $payouts->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($payouts as $payout)
                @php
                    [$stTh, $stTone, $stIcon] = $statusMeta[$payout->status] ?? [$payout->status, 'neutral', 'fa-circle'];
                    $userName = $payout->user?->name ?? 'ไม่พบบัญชีผู้ใช้';
                    $enough = $balance >= (float) $payout->amount;
                @endphp
                <div data-detail="{{ $payout->id }}" hidden x-data="{ rejecting: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">#{{ $payout->id }}</b>
                            <x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" />
                        </div>
                        <div class="tr-num text-3xl font-bold text-tr-ink">{{ $baht($payout->amount) }}</div>
                        <dl class="tr-dl">
                            <div><dt>สมาชิก</dt><dd>@if($payout->user)<a class="tr-link" href="{{ route('admin.users.show', $payout->user) }}">{{ $userName }}</a>@else {{ $userName }} @endif</dd></div>
                            <div><dt>โบนัส</dt><dd>{{ $payout->bonus_name }}</dd></div>
                            <div><dt>ยศ</dt><dd>{{ $payout->rank?->name_th ?: ($payout->rank?->name ?? 'ยศที่ถูกลบ') }}</dd></div>
                            @if($payout->decided_at)
                                <div><dt>ผู้ตัดสินใจ</dt><dd>{{ $payout->decider?->name ?? '-' }}<span class="block tr-hint">{{ $payout->decided_at->format('d/m/Y H:i') }}</span></dd></div>
                            @endif
                            @if($payout->reject_reason)<div><dt>เหตุผล</dt><dd>{{ $payout->reject_reason }}</dd></div>@endif
                        </dl>
                        @if($payout->status === 'pending')
                            @unless($enough)<x-royal.alert tone="warning">เงินในกองไม่พอจ่ายรายการนี้ เติมกองก่อน</x-royal.alert>@endunless
                            <form id="reject-{{ $payout->id }}" method="POST" action="{{ route('admin.ranks.bonus-payouts.reject', $payout) }}" x-show="rejecting" x-cloak
                                  data-confirm="{{ 'ไม่จ่ายโบนัสของ '.$userName.' ? สมาชิกจะไม่ได้รับโบนัสก้อนนี้อีก' }}" data-confirm-tone="danger" data-confirm-ok="ไม่จ่าย">
                                @csrf
                                <label class="tr-label" for="reason-{{ $payout->id }}">เหตุผลที่ไม่จ่าย</label>
                                <textarea id="reason-{{ $payout->id }}" name="reason" rows="3" maxlength="500" class="tr-textarea" required x-ref="reason"></textarea>
                            </form>
                        @endif
                    </div>
                    @if($payout->status === 'pending')
                        <div class="tr-desk-f" x-show="! rejecting">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="rejecting = true; $nextTick(() => $refs.reason.focus())"><i class="fas fa-ban" aria-hidden="true"></i> ไม่จ่าย</button>
                            <form method="POST" action="{{ route('admin.ranks.bonus-payouts.approve', $payout) }}"
                                  data-confirm="{{ 'จ่าย '.$baht($payout->amount).' ให้ '.$userName.' จากกองโบนัสยศ ? เงินเข้ากระเป๋าทันที' }}" data-confirm-ok="อนุมัติและจ่าย">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success" @disabled(! $enough)><i class="fas fa-check" aria-hidden="true"></i> อนุมัติและจ่าย</button>
                            </form>
                        </div>
                        <div class="tr-desk-f" x-show="rejecting" x-cloak>
                            <button type="button" class="tr-btn" @click="rejecting = false">ยกเลิก</button>
                            <button type="submit" form="reject-{{ $payout->id }}" class="tr-btn tr-btn-danger">ยืนยันไม่จ่าย</button>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
