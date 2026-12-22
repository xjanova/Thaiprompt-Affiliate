@extends('layouts.admin-v3')

@section('title', 'คำสั่งซื้อรอตรวจสอบ')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">
                ⏳ คำสั่งซื้อรอตรวจสอบ
            </h1>
            <p class="text-tr-muted mt-1">
                คำสั่งซื้อที่รอการยืนยันชำระเงินผ่าน SMS Payment
            </p>
        </div>
        <a href="{{ route('admin.smschecker.index') }}"
           class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
            ← กลับ Dashboard
        </a>
    </div>

    {{-- Search --}}
    <div class="rounded-xl p-4 bg-tr-surface">
        <form method="GET" class="flex flex-wrap gap-4">
            <div class="flex-1 min-w-[200px]">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="ค้นหา Order ID, ชื่อ, อีเมล..."
                       class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
            </div>
            <button type="submit"
                    class="px-6 py-2 rounded-lg hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                🔍 ค้นหา
            </button>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Pending Orders --}}
        <div class="lg:col-span-2">
            <div class="rounded-xl overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 border-b border-tr-border">
                    <h2 class="text-lg font-semibold text-tr-ink">📦 คำสั่งซื้อรอชำระเงิน</h2>
                </div>

                @if($orders->isEmpty())
                <div class="p-12 text-center">
                    <div class="text-6xl mb-4">🎉</div>
                    <h3 class="text-lg font-medium text-tr-ink mb-2">ไม่มีคำสั่งซื้อรอตรวจสอบ</h3>
                    <p class="text-tr-muted">คำสั่งซื้อทั้งหมดได้รับการชำระเงินเรียบร้อยแล้ว</p>
                </div>
                @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead class="bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Order</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ลูกค้า</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">ยอดชำระ</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">วิธีชำระ</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">เวลา</th>
                                <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line">
                            @foreach($orders as $order)
                            <tr class="hover:bg-tr-sunken transition">
                                <td class="px-6 py-4">
                                    <a href="{{ route('admin.ecommerce.orders.show', $order) }}"
                                       class="text-tr-info hover:underline font-medium">
                                        #{{ $order->id }}
                                    </a>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-medium text-tr-ink">{{ $order->user->name ?? 'Guest' }}</div>
                                    <div class="text-sm text-tr-muted">{{ $order->user->email ?? '' }}</div>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    @php
                                        $uniqueAmount = $order->paymentTransaction?->amount ?? $order->total_amount;
                                    @endphp
                                    <div class="font-bold text-lg text-tr-success">
                                        ฿{{ number_format($uniqueAmount, 2) }}
                                    </div>
                                    @if($order->paymentTransaction?->metadata['decimal_suffix'] ?? false)
                                    <div class="text-xs text-tr-muted">
                                        (ยอดจริง: ฿{{ number_format($order->total_amount, 2) }})
                                    </div>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    @if($order->payment_method === 'promptpay')
                                    <span class="px-2 py-1 text-xs font-medium text-tr-info rounded-full bg-tr-info-soft">📱 PromptPay</span>
                                    @else
                                    <span class="px-2 py-1 text-xs font-medium text-tr-gold-ink rounded-full bg-tr-raised">🏦 โอนเงิน</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-sm text-tr-muted">
                                    <div>{{ $order->created_at->format('d/m/Y') }}</div>
                                    <div class="text-xs">{{ $order->created_at->format('H:i') }}</div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex items-center justify-center gap-2">
                                        {{-- Confirm Button --}}
                                        <form method="POST" action="{{ route('admin.smschecker.order-confirm', $order) }}"
                                              onsubmit="return confirm('ยืนยันการชำระเงินคำสั่งซื้อ #{{ $order->id }}?')">
                                            @csrf
                                            <button type="submit"
                                                    class="px-3 py-1.5 text-white text-sm rounded-lg hover:opacity-90 transition bg-tr-success-fill"
                                                    title="ยืนยันการชำระเงิน">
                                                ✅ ยืนยัน
                                            </button>
                                        </form>

                                        {{-- Reject Button --}}
                                        <button type="button"
                                                onclick="showRejectModal({{ $order->id }})"
                                                class="px-3 py-1.5 text-white text-sm rounded-lg hover:opacity-90 transition bg-tr-danger-fill"
                                                title="ปฏิเสธ">
                                            ❌
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Pagination --}}
                <div class="px-6 py-4 border-t border-tr-border">
                    {{ $orders->links('components.royal.pagination') }}
                </div>
                @endif
            </div>
        </div>

        {{-- Unmatched SMS Notifications --}}
        <div class="lg:col-span-1">
            <div class="rounded-xl overflow-hidden sticky top-6 bg-tr-surface">
                <div class="px-6 py-4 border-b border-tr-border">
                    <h2 class="text-lg font-semibold text-tr-ink">📨 SMS ยังไม่จับคู่</h2>
                    <p class="text-sm text-tr-muted">SMS ที่ได้รับแต่ยังไม่มี Order ที่ตรงกัน</p>
                </div>

                @if($unmatchedNotifications->isEmpty())
                <div class="p-8 text-center">
                    <div class="text-4xl mb-2">📭</div>
                    <p class="text-tr-muted text-sm">ไม่มี SMS ที่รอจับคู่</p>
                </div>
                @else
                <div class="divide-y divide-tr-line max-h-[600px] overflow-y-auto">
                    @foreach($unmatchedNotifications as $notification)
                    <div class="p-4 hover:bg-tr-sunken transition">
                        <div class="flex items-start justify-between mb-2">
                            <span class="px-2 py-1 text-xs font-medium text-tr-warning rounded-full bg-tr-warning-soft">
                                {{ $notification->bank }}
                            </span>
                            <span class="text-xs text-tr-muted">
                                {{ $notification->created_at->diffForHumans() }}
                            </span>
                        </div>
                        <div class="text-lg font-bold {{ $notification->type === 'credit' ? 'text-tr-success' : 'text-tr-danger' }}">
                            {{ $notification->type === 'credit' ? '+' : '-' }}฿{{ number_format($notification->amount, 2) }}
                        </div>
                        @if($notification->sender_or_receiver)
                        <div class="text-sm text-tr-muted mt-1 truncate">
                            {{ $notification->sender_or_receiver }}
                        </div>
                        @endif
                        @if($notification->reference_number)
                        <div class="text-xs text-tr-muted mt-1 font-mono">
                            Ref: {{ $notification->reference_number }}
                        </div>
                        @endif
                    </div>
                    @endforeach
                </div>
                <div class="px-4 py-3 border-t border-tr-border text-center">
                    <a href="{{ route('admin.smschecker.notifications') }}"
                       class="text-sm text-tr-info hover:underline">
                        ดูทั้งหมด →
                    </a>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Reject Modal --}}
<div id="rejectModal" class="bg-black/50 fixed inset-0 hidden items-center justify-center z-50">
    <div class="rounded-xl max-w-md w-full mx-4 p-6 bg-tr-surface">
        <h3 class="text-lg font-semibold text-tr-ink mb-4">❌ ปฏิเสธการชำระเงิน</h3>
        <form id="rejectForm" method="POST">
            @csrf
            <div class="mb-4">
                <label class="block text-sm font-medium text-tr-ink mb-2">เหตุผล (ไม่บังคับ)</label>
                <textarea name="reason" rows="3"
                          class="w-full px-4 py-2 border border-tr-field rounded-lg"
                          placeholder="ระบุเหตุผลที่ปฏิเสธ..."></textarea>
            </div>
            <div class="flex gap-3">
                <button type="button" onclick="hideRejectModal()"
                        class="flex-1 px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    ยกเลิก
                </button>
                <button type="submit"
                        class="flex-1 px-4 py-2 text-white rounded-lg hover:opacity-90 transition bg-tr-danger-fill">
                    ยืนยันปฏิเสธ
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function showRejectModal(orderId) {
    const modal = document.getElementById('rejectModal');
    const form = document.getElementById('rejectForm');
    form.action = `/admin/smschecker/orders/${orderId}/reject`;
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function hideRejectModal() {
    const modal = document.getElementById('rejectModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

// Close modal on backdrop click
document.getElementById('rejectModal').addEventListener('click', function(e) {
    if (e.target === this) {
        hideRejectModal();
    }
});
</script>
@endpush
@endsection
