@extends('layouts.admin-royal')

@section('title', 'คำสั่งซื้อรอตรวจสอบ')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="คำสั่งซื้อรอตรวจสอบ" icon="fa-clock" sub="คำสั่งซื้อที่รอการยืนยันชำระเงินผ่าน SMS Payment" :back="route('admin.smschecker.index')" class="!mb-0" />

    <section class="tr-card">
        <form method="GET" class="tr-filter grid-cols-1 md:grid-cols-[1fr_auto]">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" class="tr-input" placeholder="Order ID, ชื่อ, อีเมล">
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>
    </section>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <div class="xl:col-span-2 space-y-4 min-w-0">
            <x-royal.card title="คำสั่งซื้อรอชำระเงิน" icon="fa-box" :hint="number_format($orders->total()).' รายการ'" flush>
                @if($orders->isEmpty())
                    <x-royal.empty icon="fa-circle-check" title="ไม่มีคำสั่งซื้อรอตรวจสอบ" />
                @else
                    <div class="tr-table-wrap"><table class="tr-table">
                        <thead><tr><th>Order</th><th>ลูกค้า</th><th class="num">ยอดชำระ</th><th>วิธีชำระ</th><th>เวลา</th><th class="act">จัดการ</th></tr></thead>
                        <tbody>
                            @foreach($orders as $order)
                                <tr>
                                    <td data-label="Order"><a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="tr-link">#{{ $order->id }}</a></td>
                                    <td data-label="ลูกค้า"><span>{{ $order->user->name ?? 'Guest' }}<span class="sub">{{ $order->user->email ?? '' }}</span></span></td>
                                    <td data-label="ยอดชำระ" class="num">
                                        <span><b>฿{{ number_format($order->paymentTransaction?->amount ?? $order->total_amount, 2) }}</b>
                                            @if($order->paymentTransaction?->metadata['decimal_suffix'] ?? false)
                                                <span class="sub">(ยอดจริง: ฿{{ number_format($order->total_amount, 2) }})</span>
                                            @endif
                                        </span>
                                    </td>
                                    <td data-label="วิธีชำระ">
                                        @if($order->payment_method === 'promptpay')
                                            <x-royal.status tone="info" icon="fa-qrcode" label="PromptPay" />
                                        @else
                                            <x-royal.status tone="neutral" icon="fa-building-columns" label="โอนเงิน" />
                                        @endif
                                    </td>
                                    <td data-label="เวลา">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="act">
                                        <form method="POST" action="{{ route('admin.smschecker.order-confirm', $order) }}" class="inline-block"
                                              data-confirm="ยืนยันการชำระเงินคำสั่งซื้อ #{{ $order->id }}?" data-confirm-ok="ยืนยันรับเงิน"
                                              data-confirm-amount="฿{{ number_format($order->paymentTransaction?->amount ?? $order->total_amount, 2) }}">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> ยืนยัน</button>
                                        </form>
                                        <button type="button" onclick="showRejectModal({{ $order->id }})" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </x-royal.card>
            {{ $orders->links('components.royal.pagination') }}
        </div>

        <x-royal.card title="SMS ยังไม่จับคู่" icon="fa-envelope" flush>
            @if($unmatchedNotifications->isEmpty())
                <x-royal.empty icon="fa-envelope-open" title="ไม่มี SMS ที่รอจับคู่" />
            @else
                <div class="divide-y divide-tr-line max-h-[600px] overflow-y-auto">
                    @foreach($unmatchedNotifications as $notification)
                        <div class="px-4 py-3">
                            <div class="flex items-center justify-between gap-2">
                                <span><i class="fas fa-building-columns text-tr-gold-ink" aria-hidden="true"></i> {{ $notification->bank }}</span>
                                <span class="tr-hint">{{ $notification->created_at->diffForHumans() }}</span>
                            </div>
                            <b class="block text-lg tr-num {{ $notification->type === 'credit' ? 'text-tr-success' : 'text-tr-danger' }}">{{ $notification->type === 'credit' ? '+' : '-' }}฿{{ number_format($notification->amount, 2) }}</b>
                            @if($notification->sender_or_receiver)<div class="tr-hint truncate">{{ $notification->sender_or_receiver }}</div>@endif
                            @if($notification->reference_number)<div class="tr-hint tr-code">Ref: {{ $notification->reference_number }}</div>@endif
                        </div>
                    @endforeach
                </div>
                <div class="px-4 py-3 text-center border-t border-tr-border">
                    <a href="{{ route('admin.smschecker.notifications') }}" class="tr-link">ดูทั้งหมด</a>
                </div>
            @endif
        </x-royal.card>
    </div>
</div>

{{-- หน้าต่างปฏิเสธการชำระเงิน --}}
<div id="rejectModal" class="tr-modal" style="display:none">
    <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="reject-title">
        <div class="tr-modal-h is-danger"><i class="fas fa-ban" aria-hidden="true"></i><h2 id="reject-title">ปฏิเสธการชำระเงิน</h2></div>
        <form id="rejectForm" method="POST" data-once>
            @csrf
            <div class="tr-modal-b">
                <p class="mt-0">คำสั่งซื้อ <b id="rejectOrderLabel"></b> จะถูกยกเลิก</p>
                <label class="tr-label" for="reject-reason">เหตุผล (ไม่บังคับ)</label>
                <textarea id="reject-reason" name="reason" rows="3" maxlength="500" class="tr-textarea" placeholder="ระบุเหตุผลที่ปฏิเสธ..."></textarea>
            </div>
            <div class="tr-modal-f">
                <button type="button" onclick="hideRejectModal()" class="tr-btn">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-ban" aria-hidden="true"></i> ยืนยันปฏิเสธ</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function showRejectModal(orderId) {
    document.getElementById('rejectForm').action = `{{ url('admin/smschecker/orders') }}/${orderId}/reject`;
    document.getElementById('rejectOrderLabel').textContent = '#' + orderId;
    document.getElementById('rejectModal').style.display = '';
}

function hideRejectModal() {
    document.getElementById('rejectModal').style.display = 'none';
}

document.getElementById('rejectModal').addEventListener('click', function (e) {
    if (e.target === this) hideRejectModal();
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') hideRejectModal();
});
</script>
@endpush
@endsection
