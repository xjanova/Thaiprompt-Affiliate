@extends('layouts.admin-v3')

@section('title', 'รายละเอียดแผนผ่อนชำระ')

@section('content')
<div class="space-y-6">
    <!-- Back Button -->
    <div>
        <a href="{{ route('admin.installment-plans.index') }}"
           class="inline-flex items-center gap-2 text-tr-muted hover:text-tr-ink transition-colors">
            <i class="fas fa-arrow-left"></i>
            <span>กลับไปยังรายการแผนผ่อนชำระ</span>
        </a>
    </div>

    <!-- Header -->
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 w-96 h-96 opacity-5 rounded-full -mr-48 -mt-48 bg-tr-surface"></div>
        <div class="absolute bottom-0 left-0 w-64 h-64 opacity-5 rounded-full -ml-32 -mb-32 bg-tr-surface"></div>

        <div class="relative z-10">
            <div class="flex items-center justify-between flex-wrap gap-4">
                <div>
                    <div class="flex items-center gap-3 mb-3">
                        <div class="p-3 rounded-xl bg-white/15">
                            <i class="fas fa-calendar-alt text-3xl"></i>
                        </div>
                        <div>
                            <p class="text-white/85 text-sm">เลขที่แผน</p>
                            <h1 class="text-2xl font-bold">{{ $installmentPlan->plan_number }}</h1>
                        </div>
                    </div>
                    <div class="flex items-center gap-4 mt-4">
                        <span class="px-4 py-2 rounded-xl font-semibold text-sm {{ $installmentPlan->status === 'active' ? 'text-white bg-tr-success-fill' : '' }}
                            {{ $installmentPlan->status === 'completed' ? 'text-white bg-tr-info-fill' : '' }}
                            {{ $installmentPlan->status === 'overdue' ? 'text-white bg-tr-danger-fill' : '' }}
                            {{ $installmentPlan->status === 'cancelled' ? 'text-white bg-white/15' : '' }}">
                            <i class="fas fa-circle mr-2 text-xs"></i>
                            {{ ucfirst($installmentPlan->status) }}
                        </span>
                        <span class="px-4 py-2 rounded-xl font-semibold text-sm bg-white/15">
                            <i class="fas fa-hashtag mr-2"></i>
                            {{ $installmentPlan->total_installments }} งวด
                        </span>
                    </div>
                </div>

                <div class="text-right">
                    <p class="text-white/85 text-sm mb-2">ยอดรวมทั้งหมด</p>
                    <h2 class="text-5xl font-bold mb-2">฿{{ number_format($installmentPlan->total_amount, 2) }}</h2>
                    <div class="flex items-center justify-end gap-4 text-sm">
                        <div>
                            <span class="text-white/85">จ่ายแล้ว: </span>
                            <span class="font-bold text-white/85">฿{{ number_format($installmentPlan->paid_amount, 2) }}</span>
                        </div>
                        <div>
                            <span class="text-white/85">คงเหลือ: </span>
                            <span class="font-bold text-white/85">฿{{ number_format($installmentPlan->remaining_amount, 2) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Action Buttons -->
    @if($installmentPlan->status === 'active' || $installmentPlan->status === 'overdue')
    <div class="flex gap-3 justify-end">
        <button onclick="showCancelModal()" class="text-white px-6 py-3 rounded-xl font-semibold flex items-center gap-2 transition-all duration-300 transform bg-tr-danger-fill">
            <i class="fas fa-ban"></i>
            ยกเลิกแผน
        </button>
    </div>
    @endif

    <!-- Progress Bar -->
    <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-xl font-bold text-tr-ink">ความคืบหน้าการชำระ</h3>
            <span class="text-2xl font-bold text-tr-info">
                {{ number_format(($installmentPlan->paid_amount / $installmentPlan->total_amount) * 100, 1) }}%
            </span>
        </div>

        <div class="relative">
            <div class="w-full rounded-full h-8 overflow-hidden bg-tr-sunken">
                <div class="h-full rounded-full flex items-center justify-end px-4 transition-all duration-1000 bg-tr-navy"
                     style="width: {{ min(($installmentPlan->paid_amount / $installmentPlan->total_amount) * 100, 100) }}%">
                    @if($installmentPlan->paid_amount > 0)
                    <span class="text-white font-bold text-sm">฿{{ number_format($installmentPlan->paid_amount, 0) }}</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-4 mt-6">
            <div class="text-center">
                <p class="text-sm text-tr-muted mb-1">จ่ายแล้ว</p>
                <p class="text-2xl font-bold text-tr-success">{{ $installmentPlan->payments->where('status', 'paid')->count() }}</p>
                <p class="text-xs text-tr-muted">งวด</p>
            </div>
            <div class="text-center">
                <p class="text-sm text-tr-muted mb-1">รอชำระ</p>
                <p class="text-2xl font-bold text-tr-warning">{{ $installmentPlan->payments->where('status', 'pending')->count() }}</p>
                <p class="text-xs text-tr-muted">งวด</p>
            </div>
            <div class="text-center">
                <p class="text-sm text-tr-muted mb-1">เกินกำหนด</p>
                <p class="text-2xl font-bold text-tr-danger">{{ $installmentPlan->payments->where('status', 'overdue')->count() }}</p>
                <p class="text-xs text-tr-muted">งวด</p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Payments Timeline -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Customer Info -->
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-xl font-bold text-tr-ink mb-6 flex items-center">
                    <div class="p-2 rounded-lg mr-3 bg-tr-navy">
                        <i class="fas fa-user-circle text-white"></i>
                    </div>
                    ข้อมูลลูกค้า
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="text-sm font-medium text-tr-muted mb-2 block">ชื่อลูกค้า</label>
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink font-bold text-lg bg-tr-raised border border-tr-gold-line">
                                {{ strtoupper(substr($installmentPlan->user->name, 0, 2)) }}
                            </div>
                            <div>
                                <p class="font-semibold text-tr-ink">{{ $installmentPlan->user->name }}</p>
                                <p class="text-sm text-tr-muted">ID: {{ $installmentPlan->user->id }}</p>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="text-sm font-medium text-tr-muted mb-2 block">อีเมล</label>
                        <p class="text-tr-ink flex items-center gap-2">
                            <i class="fas fa-envelope text-tr-muted"></i>
                            {{ $installmentPlan->user->email }}
                        </p>
                    </div>

                    @if($installmentPlan->order)
                    <div>
                        <label class="text-sm font-medium text-tr-muted mb-2 block">เลขที่คำสั่งซื้อ</label>
                        <a href="#" class="text-tr-info hover:underline font-mono">
                            #{{ $installmentPlan->order->order_number }}
                        </a>
                    </div>
                    @endif

                    @if($installmentPlan->quotation)
                    <div>
                        <label class="text-sm font-medium text-tr-muted mb-2 block">เลขที่ใบเสนอราคา</label>
                        <a href="#" class="text-tr-gold-ink hover:underline font-mono">
                            #{{ $installmentPlan->quotation->quotation_number }}
                        </a>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Payment Schedule -->
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-xl font-bold text-tr-ink mb-6 flex items-center">
                    <div class="p-2 rounded-lg mr-3 bg-tr-navy">
                        <i class="fas fa-calendar-check text-white"></i>
                    </div>
                    ตารางการชำระเงิน
                </h3>

                <div class="space-y-4">
                    @foreach($installmentPlan->payments as $payment)
                    <div class="relative pl-8 pb-8 {{ !$loop->last ? 'border-l-4' : '' }}
                        {{ $payment->status === 'paid' ? 'border-tr-success' : '' }}
                        {{ $payment->status === 'pending' ? 'border-tr-warning' : '' }}
                        {{ $payment->status === 'overdue' ? 'border-tr-danger' : '' }}">

                        <!-- Timeline Dot -->
                        <div class="absolute left-0 top-0 transform -translate-x-1/2">
                            <div class="w-6 h-6 rounded-full flex items-center justify-center {{ $payment->status === 'paid' ? 'bg-tr-success-fill' : '' }}
                                {{ $payment->status === 'pending' ? 'bg-tr-warning-fill' : '' }}
                                {{ $payment->status === 'overdue' ? 'bg-tr-danger-fill' : '' }}">
                                @if($payment->status === 'paid')
                                <i class="fas fa-check text-white text-xs"></i>
                                @else
                                <i class="fas fa-circle text-white text-xs"></i>
                                @endif
                            </div>
                        </div>

                        <!-- Payment Card -->
                        <div class=" {{ $payment->status === 'paid' ? 'border-tr-success' : '' }}
                            {{ $payment->status === 'pending' ? 'border-tr-warning' : '' }}
                            {{ $payment->status === 'overdue' ? 'border-tr-danger' : '' }} rounded-xl p-5 border-2">

                            <div class="flex items-center justify-between flex-wrap gap-4">
                                <div class="flex-1">
                                    <div class="flex items-center gap-3 mb-3">
                                        <span class="px-3 py-1 rounded-lg font-bold text-lg {{ $payment->status === 'paid' ? 'text-tr-success bg-tr-success-soft' : '' }}
                                            {{ $payment->status === 'pending' ? 'text-tr-warning bg-tr-warning-soft' : '' }}
                                            {{ $payment->status === 'overdue' ? 'text-tr-danger bg-tr-danger-soft' : '' }}">
                                            งวดที่ {{ $payment->installment_number }}
                                        </span>
                                        <span class="px-3 py-1 rounded-lg font-semibold text-tr-ink bg-tr-sunken">
                                            <i class="fas fa-calendar-day mr-2"></i>
                                            {{ $payment->due_date->format('d/m/Y') }}
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-2 gap-4 mb-3">
                                        <div>
                                            <p class="text-xs text-tr-muted mb-1">จำนวนเงิน</p>
                                            <p class="text-2xl font-bold text-tr-ink">฿{{ number_format($payment->amount, 2) }}</p>
                                        </div>
                                        @if($payment->status === 'paid')
                                        <div>
                                            <p class="text-xs text-tr-muted mb-1">จ่ายจริง</p>
                                            <p class="text-2xl font-bold text-tr-success">฿{{ number_format($payment->paid_amount, 2) }}</p>
                                        </div>
                                        @endif
                                    </div>

                                    @if($payment->status === 'paid')
                                    <div class="flex items-center gap-4 text-sm">
                                        <div>
                                            <span class="text-tr-muted">ชำระเมื่อ: </span>
                                            <span class="font-semibold text-tr-ink">{{ $payment->paid_at->format('d/m/Y H:i') }}</span>
                                        </div>
                                        @if($payment->payment_method)
                                        <div>
                                            <span class="text-tr-muted">วิธี: </span>
                                            <span class="font-semibold text-tr-ink">{{ $payment->payment_method }}</span>
                                        </div>
                                        @endif
                                    </div>
                                    @if($payment->payment_reference)
                                    <div class="mt-2 text-xs">
                                        <span class="text-tr-muted">อ้างอิง: </span>
                                        <span class="font-mono text-tr-ink">{{ $payment->payment_reference }}</span>
                                    </div>
                                    @endif
                                    @if($payment->payment_note)
                                    <div class="mt-2 p-2 rounded text-xs text-tr-ink bg-tr-sunken">
                                        <i class="fas fa-sticky-note mr-1"></i>
                                        {{ $payment->payment_note }}
                                    </div>
                                    @endif
                                    @endif

                                    @if($payment->status === 'overdue')
                                    <div class="mt-2 flex items-center gap-2 text-tr-danger text-sm font-semibold">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        <span>เกินกำหนด {{ $payment->due_date->diffInDays(now()) }} วัน</span>
                                    </div>
                                    @endif
                                </div>

                                <!-- Action Button -->
                                @if($payment->status === 'pending' || $payment->status === 'overdue')
                                <div>
                                    <button onclick="showPaymentModal({{ $payment->id }}, {{ $payment->amount }})"
                                            class="px-6 py-3 rounded-xl font-semibold transition-all duration-300 transform bg-tr-primary text-tr-on-primary">
                                        <i class="fas fa-money-check-alt mr-2"></i>
                                        บันทึกการชำระ
                                    </button>
                                </div>
                                @endif

                                @if($payment->status === 'paid')
                                <div>
                                    <div class="text-white px-6 py-3 rounded-xl font-semibold bg-tr-success-fill">
                                        <i class="fas fa-check-circle mr-2"></i>
                                        ชำระแล้ว
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="space-y-6">
            <!-- Summary Card -->
            <div class="rounded-xl p-6 text-white bg-tr-navy">
                <h3 class="text-lg font-bold mb-4 flex items-center">
                    <i class="fas fa-chart-pie mr-2"></i>
                    สรุปแผน
                </h3>

                <div class="space-y-3">
                    <div class="flex justify-between items-center pb-3 border-b border-white/20">
                        <span class="text-sm opacity-90">ยอดรวม</span>
                        <span class="font-bold text-xl">฿{{ number_format($installmentPlan->total_amount, 2) }}</span>
                    </div>

                    <div class="flex justify-between items-center pb-3 border-b border-white/20">
                        <span class="text-sm opacity-90">จ่ายแล้ว</span>
                        <span class="font-bold text-white/85">฿{{ number_format($installmentPlan->paid_amount, 2) }}</span>
                    </div>

                    <div class="flex justify-between items-center pb-3 border-b border-white/20">
                        <span class="text-sm opacity-90">คงเหลือ</span>
                        <span class="font-bold text-white/85">฿{{ number_format($installmentPlan->remaining_amount, 2) }}</span>
                    </div>

                    <div class="flex justify-between items-center pb-3 border-b border-white/20">
                        <span class="text-sm opacity-90">จำนวนงวด</span>
                        <span class="font-semibold">{{ $installmentPlan->total_installments }} งวด</span>
                    </div>

                    <div class="flex justify-between items-center">
                        <span class="text-sm opacity-90">งวดละ</span>
                        <span class="font-semibold">฿{{ number_format($installmentPlan->installment_amount, 2) }}</span>
                    </div>
                </div>
            </div>

            <!-- Timeline -->
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                    <i class="fas fa-history text-tr-info mr-2"></i>
                    ไทม์ไลน์
                </h3>

                <div class="space-y-3">
                    <div class="flex gap-3">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-info-soft">
                                <i class="fas fa-plus text-tr-info"></i>
                            </div>
                        </div>
                        <div class="flex-1">
                            <p class="font-semibold text-tr-ink text-sm">สร้างแผน</p>
                            <p class="text-xs text-tr-muted">{{ $installmentPlan->created_at->format('d/m/Y H:i') }}</p>
                        </div>
                    </div>

                    @if($installmentPlan->first_payment_date)
                    <div class="flex gap-3">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-success-soft">
                                <i class="fas fa-calendar-check text-tr-success"></i>
                            </div>
                        </div>
                        <div class="flex-1">
                            <p class="font-semibold text-tr-ink text-sm">งวดแรก</p>
                            <p class="text-xs text-tr-muted">{{ $installmentPlan->first_payment_date->format('d/m/Y') }}</p>
                        </div>
                    </div>
                    @endif

                    @if($installmentPlan->completed_at)
                    <div class="flex gap-3">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised">
                                <i class="fas fa-check-circle text-tr-gold-ink"></i>
                            </div>
                        </div>
                        <div class="flex-1">
                            <p class="font-semibold text-tr-ink text-sm">เสร็จสมบูรณ์</p>
                            <p class="text-xs text-tr-muted">{{ $installmentPlan->completed_at->format('d/m/Y H:i') }}</p>
                        </div>
                    </div>
                    @endif

                    @if($installmentPlan->cancelled_at)
                    <div class="flex gap-3">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-danger-soft">
                                <i class="fas fa-times-circle text-tr-danger"></i>
                            </div>
                        </div>
                        <div class="flex-1">
                            <p class="font-semibold text-tr-ink text-sm">ยกเลิก</p>
                            <p class="text-xs text-tr-muted">{{ $installmentPlan->cancelled_at->format('d/m/Y H:i') }}</p>
                            @if($installmentPlan->cancellation_reason)
                            <p class="text-xs text-tr-danger mt-1">{{ $installmentPlan->cancellation_reason }}</p>
                            @endif
                        </div>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Statistics -->
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                    <i class="fas fa-chart-bar text-tr-gold-ink mr-2"></i>
                    สถิติ
                </h3>

                <div class="grid grid-cols-2 gap-4">
                    <div class="text-center p-3 rounded-xl bg-tr-success-soft">
                        <p class="text-2xl font-bold text-tr-success">{{ $installmentPlan->payments->where('status', 'paid')->count() }}</p>
                        <p class="text-xs text-tr-muted mt-1">จ่ายแล้ว</p>
                    </div>
                    <div class="text-center p-3 rounded-xl bg-tr-warning-soft">
                        <p class="text-2xl font-bold text-tr-warning">{{ $installmentPlan->payments->where('status', 'pending')->count() }}</p>
                        <p class="text-xs text-tr-muted mt-1">รอชำระ</p>
                    </div>
                    <div class="text-center p-3 rounded-xl col-span-2 bg-tr-danger-soft">
                        <p class="text-2xl font-bold text-tr-danger">{{ $installmentPlan->payments->where('status', 'overdue')->count() }}</p>
                        <p class="text-xs text-tr-muted mt-1">เกินกำหนด</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Payment Modal -->
<div id="paymentModal" class="bg-black/50 hidden fixed inset-0 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="rounded-xl max-w-lg w-full p-6 bg-tr-surface">
        <h3 class="text-xl font-bold text-tr-ink mb-4">บันทึกการชำระเงิน</h3>

        <form id="paymentForm" method="POST">
            @csrf
            <input type="hidden" id="paymentId" name="payment_id">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">จำนวนเงินที่ชำระ *</label>
                    <div class="relative">
                        <input type="number" name="paid_amount" id="paidAmount" step="0.01" required
                               class="w-full border-tr-field rounded-lg pl-10 pr-4 py-2">
                        <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-tr-muted">฿</div>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">วิธีการชำระ *</label>
                    <select name="payment_method" required class="w-full border-tr-field rounded-lg">
                        <option value="">เลือกวิธีการชำระ</option>
                        <option value="bank_transfer">โอนเงิน</option>
                        <option value="cash">เงินสด</option>
                        <option value="credit_card">บัตรเครดิต</option>
                        <option value="debit_card">บัตรเดบิต</option>
                        <option value="qr_code">QR Code</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">หมายเลขอ้างอิง</label>
                    <input type="text" name="payment_reference"
                           class="w-full border-tr-field rounded-lg"
                           placeholder="เลขที่ธุรกรรม / อ้างอิง">
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">หมายเหตุ</label>
                    <textarea name="payment_note" rows="3"
                              class="w-full border-tr-field rounded-lg"
                              placeholder="หมายเหตุเพิ่มเติม..."></textarea>
                </div>
            </div>

            <div class="flex gap-3 mt-6">
                <button type="button" onclick="hidePaymentModal()"
                        class="flex-1 hover:bg-tr-sunken text-tr-ink px-4 py-2 rounded-lg font-medium bg-tr-sunken">
                    ยกเลิก
                </button>
                <button type="submit"
                        class="flex-1 px-4 py-2 rounded-lg font-medium bg-tr-primary text-tr-on-primary">
                    บันทึกการชำระ
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Cancel Modal -->
<div id="cancelModal" class="bg-black/50 hidden fixed inset-0 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="rounded-xl max-w-md w-full p-6 bg-tr-surface">
        <h3 class="text-xl font-bold text-tr-ink mb-4">ยกเลิกแผนผ่อนชำระ</h3>

        <form action="{{ route('admin.installment-plans.cancel', $installmentPlan) }}" method="POST">
            @csrf
            <div class="mb-4">
                <label class="block text-sm font-medium text-tr-ink mb-2">เหตุผล</label>
                <textarea name="reason" rows="4"
                          class="w-full border-tr-field rounded-lg"
                          placeholder="ระบุเหตุผลในการยกเลิก..."></textarea>
            </div>

            <div class="flex gap-3">
                <button type="button" onclick="hideCancelModal()"
                        class="flex-1 hover:bg-tr-sunken text-tr-ink px-4 py-2 rounded-lg font-medium bg-tr-sunken">
                    ยกเลิก
                </button>
                <button type="submit"
                        class="flex-1 hover:opacity-90 text-white px-4 py-2 rounded-lg font-medium bg-tr-danger-fill">
                    ยืนยันการยกเลิก
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function showPaymentModal(paymentId, amount) {
    document.getElementById('paymentId').value = paymentId;
    document.getElementById('paidAmount').value = amount;
    document.getElementById('paymentForm').action = `/admin/installment-plans/{{ $installmentPlan->id }}/payments/${paymentId}/mark-paid`;
    document.getElementById('paymentModal').classList.remove('hidden');
}

function hidePaymentModal() {
    document.getElementById('paymentModal').classList.add('hidden');
}

function showCancelModal() {
    document.getElementById('cancelModal').classList.remove('hidden');
}

function hideCancelModal() {
    document.getElementById('cancelModal').classList.add('hidden');
}
</script>
@endsection
