@extends('layouts.admin-royal')

@section('title', 'รายละเอียดแผนผ่อนชำระ')

@php
    $plan = $installmentPlan;
    $tones = ['pending' => 'warning', 'active' => 'info', 'completed' => 'success', 'overdue' => 'danger', 'defaulted' => 'danger', 'cancelled' => 'neutral', 'paid' => 'success', 'partial' => 'warning'];
    $icons = ['pending' => 'fa-clock', 'active' => 'fa-spinner', 'completed' => 'fa-circle-check', 'overdue' => 'fa-triangle-exclamation', 'defaulted' => 'fa-triangle-exclamation', 'cancelled' => 'fa-ban', 'paid' => 'fa-circle-check', 'partial' => 'fa-circle-half-stroke'];
    // คอลัมน์ยอดที่จ่ายแล้วคือ total_paid (ไม่มีคอลัมน์ paid_amount ในตารางแผน)
    $paidTotal = (float) $plan->total_paid;
    $percent = (float) $plan->total_amount > 0 ? $paidTotal / (float) $plan->total_amount * 100 : 0;
    $count = fn (string $status) => $plan->payments->where('status', $status)->count();
    $methods = ['bank_transfer' => 'โอนเงิน', 'cash' => 'เงินสด', 'credit_card' => 'บัตรเครดิต', 'debit_card' => 'บัตรเดบิต', 'qr_code' => 'QR Code'];
@endphp

@section('content')
<div x-data="{ pay: null, cancel: false }" @keydown.escape.window="pay = null; cancel = false">
    <x-royal.page-header :title="$plan->plan_number" icon="fa-calendar-days" :sub="'แผนผ่อนชำระ '.$plan->total_installments.' งวด'" :back="route('admin.installment-plans.index')">
        <x-royal.status :tone="$tones[$plan->status] ?? 'neutral'" :icon="$icons[$plan->status] ?? 'fa-circle'" :label="$plan->status_label" />
        @if($plan->status === 'active' || $plan->status === 'overdue')
            <button type="button" class="tr-btn tr-btn-danger-outline" @click="cancel = true"><i class="fas fa-ban" aria-hidden="true"></i> ยกเลิกแผน</button>
        @endif
    </x-royal.page-header>

    <div class="space-y-5">
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
            <x-royal.kpi label="ยอดรวมทั้งหมด" :value="'฿'.number_format($plan->total_amount, 2)" icon="fa-sack-dollar" />
            <x-royal.kpi label="จ่ายแล้ว" :value="'฿'.number_format($paidTotal, 2)" icon="fa-circle-check" tone="success" />
            <x-royal.kpi label="คงเหลือ" :value="'฿'.number_format($plan->remaining_amount, 2)" icon="fa-hourglass-half" tone="warning" />
            <x-royal.kpi label="งวดละ" :value="'฿'.number_format($plan->installment_amount, 2)" icon="fa-calendar-check" tone="info" />
        </div>

        <x-royal.card title="ความคืบหน้าการชำระ" icon="fa-chart-simple">
            <div class="flex items-center gap-3">
                <div class="flex-1 h-4 rounded-full overflow-hidden bg-tr-sunken"><div class="h-full bg-tr-gold" style="width: {{ min($percent, 100) }}%"></div></div>
                <b class="tr-num">{{ number_format($percent, 1) }}%</b>
            </div>
            <p class="tr-hint" style="margin:10px 0 0;">จ่ายแล้ว {{ $count('paid') }} งวด · รอชำระ {{ $count('pending') }} งวด · เกินกำหนด {{ $count('overdue') }} งวด</p>
        </x-royal.card>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-start">
            <div class="xl:col-span-2 space-y-5">
                <x-royal.card title="ตารางการชำระเงิน" icon="fa-calendar-check" flush>
                    <div class="tr-table-wrap">
                        <table class="tr-table">
                            <thead>
                                <tr><th>งวด</th><th>กำหนดชำระ</th><th class="num">จำนวนเงิน</th><th>สถานะ</th><th>รายละเอียดการจ่าย</th><th class="act">จัดการ</th></tr>
                            </thead>
                            <tbody>
                                @forelse($plan->payments as $payment)
                                    <tr>
                                        <td data-label="งวด">งวดที่ {{ $payment->installment_number }}</td>
                                        <td data-label="กำหนดชำระ"><div>
                                            {{ $payment->due_date->format('d/m/Y') }}
                                            @if($payment->status === 'overdue')
                                                <span class="sub text-tr-danger">เกินกำหนด {{ (int) abs($payment->due_date->diffInDays(now())) }} วัน</span>
                                            @endif
                                </div></td>
                                        <td data-label="จำนวนเงิน" class="num">฿{{ number_format($payment->amount, 2) }}</td>
                                        <td data-label="สถานะ"><x-royal.status :tone="$tones[$payment->status] ?? 'neutral'" :icon="$icons[$payment->status] ?? 'fa-circle'" :label="$payment->status_label" /></td>
                                        <td data-label="รายละเอียดการจ่าย"><div>
                                            @if($payment->status === 'paid')
                                                จ่ายจริง ฿{{ number_format($payment->paid_amount, 2) }}
                                                <span class="sub">ชำระเมื่อ {{ $payment->paid_at?->format('d/m/Y H:i') }}@if($payment->payment_method) · {{ $methods[$payment->payment_method] ?? $payment->payment_method }}@endif</span>
                                                @if($payment->payment_reference)<span class="sub">อ้างอิง {{ $payment->payment_reference }}</span>@endif
                                                @if($payment->payment_note)<span class="sub">{{ $payment->payment_note }}</span>@endif
                                            @else
                                                -
                                            @endif
                                </div></td>
                                        <td data-label="จัดการ" class="act">
                                            @if($payment->status === 'pending' || $payment->status === 'overdue')
                                                <button type="button" class="tr-btn tr-btn-sm tr-btn-primary"
                                                        @click="pay = { id: {{ (int) $payment->id }}, amount: {{ (float) $payment->amount }} }">
                                                    <i class="fas fa-money-check-dollar" aria-hidden="true"></i> บันทึกการชำระ
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6"><x-royal.empty title="ยังไม่มีตารางงวด" icon="fa-calendar-xmark" /></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-royal.card>
            </div>

            <div class="space-y-5">
                <x-royal.card title="ข้อมูลลูกค้า" icon="fa-circle-user">
                    <dl class="tr-dl">
                        <div><dt>ชื่อลูกค้า</dt><dd>{{ $plan->user?->name ?? 'ไม่พบผู้ใช้' }}</dd></div>
                        <div><dt>รหัสผู้ใช้</dt><dd>{{ $plan->user_id }}</dd></div>
                        <div><dt>อีเมล</dt><dd>{{ $plan->user?->email ?? '-' }}</dd></div>
                        @if($plan->order)
                            <div><dt>คำสั่งซื้อ</dt><dd><a class="tr-link" href="{{ route('admin.ecommerce.orders.show', $plan->order->id) }}">#{{ $plan->order->order_number }}</a></dd></div>
                        @endif
                        @if($plan->quotation)
                            <div><dt>ใบเสนอราคา</dt><dd><a class="tr-link" href="{{ route('admin.software-quotations.show', $plan->quotation->id) }}">#{{ $plan->quotation->quotation_number }}</a></dd></div>
                        @endif
                    </dl>
                </x-royal.card>

                <x-royal.card title="ไทม์ไลน์" icon="fa-clock-rotate-left">
                    <ol class="tr-steps">
                        <li class="is-done"><b>สร้างแผน</b><div class="tr-hint">{{ $plan->created_at->format('d/m/Y H:i') }}</div></li>
                        @if($plan->first_payment_date)
                            <li class="is-done"><b>งวดแรก</b><div class="tr-hint">{{ $plan->first_payment_date->format('d/m/Y') }}</div></li>
                        @endif
                        @if($plan->completed_at)
                            <li class="is-done"><b>เสร็จสมบูรณ์</b><div class="tr-hint">{{ $plan->completed_at->format('d/m/Y H:i') }}</div></li>
                        @endif
                        @if($plan->cancelled_at)
                            <li class="is-bad"><b>ยกเลิก</b><div class="tr-hint">{{ $plan->cancelled_at->format('d/m/Y H:i') }}</div>
                                @if($plan->cancellation_reason)<div class="tr-hint text-tr-danger">{{ $plan->cancellation_reason }}</div>@endif
                            </li>
                        @endif
                    </ol>
                </x-royal.card>
            </div>
        </div>
    </div>

    {{-- หน้าต่างบันทึกการชำระ --}}
    <div x-show="pay" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
        <div class="tr-card tr-card-body w-full max-w-lg max-h-[90vh] overflow-y-auto" @click.outside="pay = null">
            <h2 class="text-lg font-semibold mb-4">บันทึกการชำระเงิน</h2>
            <form method="POST" data-once :action="pay ? '{{ url('/admin/installment-plans/'.$plan->id.'/payments') }}/' + pay.id + '/mark-paid' : ''" class="space-y-4">
                @csrf
                <input type="hidden" name="payment_id" :value="pay ? pay.id : ''">
                <div>
                    <label class="tr-label" for="paidAmount">จำนวนเงินที่ชำระ (บาท) <span class="req">*</span></label>
                    <input type="number" name="paid_amount" id="paidAmount" step="0.01" required class="tr-input" :value="pay ? pay.amount : ''">
                </div>
                <div>
                    <label class="tr-label" for="payMethod">วิธีการชำระ <span class="req">*</span></label>
                    <select name="payment_method" id="payMethod" required class="tr-select">
                        <option value="">เลือกวิธีการชำระ</option>
                        @foreach($methods as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="payRef">หมายเลขอ้างอิง</label>
                    <input type="text" name="payment_reference" id="payRef" class="tr-input" placeholder="เลขที่ธุรกรรม / อ้างอิง">
                </div>
                <div>
                    <label class="tr-label" for="payNote">หมายเหตุ</label>
                    <textarea name="payment_note" id="payNote" rows="3" class="tr-textarea" placeholder="หมายเหตุเพิ่มเติม..."></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="button" class="tr-btn flex-1" @click="pay = null">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary flex-1">บันทึกการชำระ</button>
                </div>
            </form>
        </div>
    </div>

    {{-- หน้าต่างยกเลิกแผน --}}
    <div x-show="cancel" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
        <div class="tr-card tr-card-body w-full max-w-md" @click.outside="cancel = false">
            <h2 class="text-lg font-semibold mb-4">ยกเลิกแผนผ่อนชำระ</h2>
            <form action="{{ route('admin.installment-plans.cancel', $plan) }}" method="POST" data-once>
                @csrf
                <label class="tr-label" for="cancelReason">เหตุผล</label>
                <textarea name="reason" id="cancelReason" rows="4" class="tr-textarea" placeholder="ระบุเหตุผลในการยกเลิก..."></textarea>
                <div class="flex gap-3 mt-4">
                    <button type="button" class="tr-btn flex-1" @click="cancel = false">ปิด</button>
                    <button type="submit" class="tr-btn tr-btn-danger flex-1">ยืนยันการยกเลิก</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
