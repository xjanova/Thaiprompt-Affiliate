@extends('layouts.admin-royal')

@section('title', 'ถอนรายได้บอท')

@php
    $total = fn (string $status, string $field) => (float) ($totals[$status][$field] ?? 0);
    // คำขอที่ตัดสินแล้วไม่มียอดค้างโอน
    $netLabel = $status === 'processing' ? 'ยอดที่ต้องโอน' : 'ยอดหลังหักภาษี';
    $statusLabels = ['processing' => 'รอโอน', 'paid' => 'โอนแล้ว', 'cancelled' => 'ยกเลิก'];
    $methods = ['bank_transfer' => 'โอนธนาคาร', 'promptpay' => 'พร้อมเพย์'];
@endphp

@section('content')
<x-royal.page-header title="ถอนรายได้บอท" icon="fa-robot" sub="โอนเงินให้เจ้าของบอทก่อน แล้วกดโอนแล้ว · แต่ละคำขอตัดสินได้ครั้งเดียว" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รอโอน', 'value' => number_format($total('processing', 'items')), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'ยอดที่ต้องโอน', 'value' => '฿'.number_format($total('processing', 'net'), 2), 'icon' => 'fa-coins'],
        ['label' => 'โอนแล้วทั้งหมด', 'value' => '฿'.number_format($total('paid', 'net'), 2), 'icon' => 'fa-money-bill-transfer', 'tone' => 'success'],
        ['label' => 'ภาษีที่หักไว้', 'value' => '฿'.number_format($total('paid', 'tax'), 2), 'icon' => 'fa-receipt'],
    ]" />

    <x-royal.desk :ids="$payouts->pluck('id')" title="รายละเอียดคำขอ" icon="fa-money-check-dollar">
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอ" :items="[
                ['label' => 'รอโอน', 'icon' => 'fa-clock', 'href' => route('admin.owner-payouts.index'), 'active' => $status === 'processing', 'count' => $total('processing', 'items'), 'hot' => true],
                ['label' => 'โอนแล้ว', 'icon' => 'fa-circle-check', 'href' => route('admin.owner-payouts.index', ['status' => 'paid']), 'active' => $status === 'paid', 'count' => $total('paid', 'items')],
                ['label' => 'ยกเลิก', 'icon' => 'fa-ban', 'href' => route('admin.owner-payouts.index', ['status' => 'cancelled']), 'active' => $status === 'cancelled', 'count' => $total('cancelled', 'items')],
                ['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => route('admin.owner-payouts.index', ['status' => 'all']), 'active' => $status === 'all', 'count' => $totals->sum('items')],
            ]" />
            @if($payouts->isEmpty())
                <x-royal.empty icon="fa-circle-check" title="ไม่มีคำขอในสถานะนี้" />
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead>
                            <tr><th>คำขอ</th><th>เจ้าของบอท</th><th>บัญชีปลายทาง</th><th class="num">{{ $netLabel }}</th><th>สถานะ</th><th>เวลาที่ขอ</th></tr>
                        </thead>
                        <tbody>
                            @foreach($payouts as $payout)
                                <tr data-row="{{ $payout->id }}">
                                    <td data-label="คำขอ"><button type="button" class="tr-rowlink" data-open="{{ $payout->id }}">#{{ $payout->id }}</button></td>
                                    <td data-label="เจ้าของบอท">{{ $payout->owner->name ?? '—' }}</td>
                                    <td data-label="บัญชีปลายทาง"><span>{{ $payout->bank_name ?? 'พร้อมเพย์' }}<span class="sub tr-num">{{ $payout->account_number }}</span></span></td>
                                    <td data-label="{{ $netLabel }}" class="num"><b>฿{{ number_format($payout->net_amount, 2) }}</b></td>
                                    <td data-label="สถานะ"><x-royal.status :value="$payout->status" :label="$statusLabels[$payout->status] ?? null" /></td>
                                    <td data-label="เวลาที่ขอ" class="whitespace-nowrap"><span>{{ $payout->created_at->format('d/m/Y') }}<span class="sub">{{ $payout->created_at->format('H:i') }} น.</span></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        <div class="mt-4">{{ $payouts->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($payouts as $payout)
                @php
                    $waiting = $payout->status === 'processing';
                    $own = (int) $payout->owner_id === (int) auth()->id();
                    $nameMatches = $payout->accountNameMatchesKyc();
                    $kycPassed = (bool) $payout->owner?->isKycVerified();
                    $destination = trim(($payout->bank_name ?? 'พร้อมเพย์').' '.$payout->account_number.' '.$payout->account_name);
                @endphp
                <div data-detail="{{ $payout->id }}" hidden x-data="{ cancelling: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">#{{ $payout->id }}</b>
                            <x-royal.status :value="$payout->status" :label="$statusLabels[$payout->status] ?? null" />
                        </div>

                        @if($waiting && $own)
                            <x-royal.alert tone="danger" title="กดโอนแล้วไม่ได้">เป็นคำขอของคุณเอง ต้องให้แอดมินคนอื่นโอน</x-royal.alert>
                        @endif
                        @if($waiting && ! $kycPassed)
                            <x-royal.alert tone="warning" title="KYC ไม่อยู่ในสถานะผ่านแล้ว">ตอนส่งคำขอผ่านแล้ว แต่ตอนนี้ไม่ผ่าน ตรวจก่อนโอน</x-royal.alert>
                        @endif

                        <div class="tr-total">
                            <span class="text-tr-muted">{{ $waiting ? 'ยอดที่ต้องโอน' : 'ยอดหลังหักภาษี' }}</span>
                            <b>฿{{ number_format($payout->net_amount, 2) }}</b>
                        </div>
                        <dl class="tr-dl">
                            <div><dt>ยอดที่ขอถอน</dt><dd class="tr-num">฿{{ number_format($payout->amount, 2) }}</dd></div>
                            <div><dt>ภาษีหัก ณ ที่จ่าย</dt><dd class="tr-num">฿{{ number_format($payout->tax, 2) }}</dd></div>
                        </dl>

                        <dl class="tr-dl border-t border-tr-gold-line">
                            <div><dt>ช่องทาง</dt><dd>{{ $methods[$payout->payout_method] ?? $payout->payout_method }}@if($payout->bank_name) · {{ $payout->bank_name }}@endif</dd></div>
                            <div><dt>{{ $payout->bank_name ? 'เลขที่บัญชี' : 'เลขพร้อมเพย์' }}</dt><dd class="tr-num text-lg">{{ $payout->account_number }}</dd></div>
                            <div><dt>ชื่อบัญชี</dt><dd>{{ $payout->account_name }}</dd></div>
                            <div>
                                <dt>เทียบชื่อกับ KYC</dt>
                                <dd>
                                    @if($nameMatches === null)<x-royal.status tone="neutral" icon="fa-circle-question" label="เทียบไม่ได้" />
                                    @elseif($nameMatches)<x-royal.status tone="success" icon="fa-circle-check" label="ตรงกัน" />
                                    @else<x-royal.status tone="danger" icon="fa-circle-xmark" label="ไม่ตรงกัน" /><span class="block tr-hint">ชื่อ KYC: {{ $payout->owner->thai_first_name }} {{ $payout->owner->thai_last_name }}</span>@endif
                                </dd>
                            </div>
                        </dl>

                        <dl class="tr-dl border-t border-tr-gold-line">
                            <div><dt>เจ้าของบอท</dt><dd>{{ $payout->owner->name ?? '—' }}<span class="block tr-hint">{{ $payout->owner->email ?? '' }}</span></dd></div>
                            <div><dt>เวลาที่ขอ</dt><dd>{{ $payout->created_at->format('d/m/Y H:i') }}</dd></div>
                            @if($payout->reviewed_at)
                                <div><dt>{{ $payout->status === 'paid' ? 'บันทึกการโอนโดย' : 'ยกเลิกโดย' }}</dt><dd>{{ $payout->reviewer->name ?? '—' }}<span class="block tr-hint">{{ $payout->reviewed_at->format('d/m/Y H:i') }}</span></dd></div>
                            @endif
                            @if($payout->cancel_reason)
                                <div><dt>เหตุผลที่ยกเลิก</dt><dd class="break-words">{{ $payout->cancel_reason }}</dd></div>
                            @endif
                        </dl>

                        @if($waiting)
                            <form id="cancel-{{ $payout->id }}" x-show="cancelling" x-cloak action="{{ route('admin.owner-payouts.cancel', $payout) }}" method="POST" data-once>
                                @csrf
                                <label class="tr-label" for="reason-{{ $payout->id }}">เหตุผลที่ยกเลิก (เจ้าของบอทเห็นข้อความนี้) <span class="req">*</span></label>
                                <textarea id="reason-{{ $payout->id }}" name="cancel_reason" rows="3" maxlength="500" required class="tr-textarea" x-ref="reason" placeholder="เช่น เลขบัญชีไม่ถูกต้อง"></textarea>
                            </form>
                        @endif
                    </div>
                    @if($waiting)
                        {{-- x-show แสดงช่องเหตุผลในเฟรมถัดไป ต้องรอเฟรมนั้นก่อนจึงโฟกัสได้ --}}
                        <div class="tr-desk-f" x-show="!cancelling">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="cancelling = true; $nextTick(() => requestAnimationFrame(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); }))"><i class="fas fa-ban" aria-hidden="true"></i> ยกเลิกคำขอ</button>
                            <form action="{{ route('admin.owner-payouts.paid', $payout) }}" method="POST"
                                  data-confirm-title="โอนคำขอ #{{ $payout->id }} แล้วใช่ไหม"
                                  data-confirm-amount="฿{{ number_format($payout->net_amount, 2) }}"
                                  data-confirm="โอนเข้า: {{ $destination }}{{ $nameMatches === false ? "\nคำเตือน: ชื่อบัญชีไม่ตรงกับ KYC" : '' }}
ระบบไม่ได้โอนเงินให้ กดเมื่อโอนเองเรียบร้อยแล้วเท่านั้น และแก้กลับไม่ได้"
                                  data-confirm-ok="โอนแล้ว">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success" @disabled($own)><i class="fas fa-check" aria-hidden="true"></i> โอนแล้ว</button>
                            </form>
                        </div>
                        <div class="tr-desk-f" x-show="cancelling" x-cloak>
                            <button type="button" class="tr-btn" @click="cancelling = false">กลับ</button>
                            <button type="submit" form="cancel-{{ $payout->id }}" class="tr-btn tr-btn-danger">ยืนยันการยกเลิก</button>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
</div>
@endsection
