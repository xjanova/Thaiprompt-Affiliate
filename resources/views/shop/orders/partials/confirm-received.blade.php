{{-- ปุ่มผู้ซื้อยืนยันว่าได้รับของครบ (ปิดออเดอร์ เงินเข้าร้าน) — แสดงเมื่อ $order->canConfirmReceived() เท่านั้น --}}
<form method="POST" action="{{ route('orders.confirm-received', $order->id) }}" x-data="{ busy: false }"
      @submit="if (busy || ! confirm(@js('ยืนยันว่าได้รับสินค้าครบถ้วนแล้ว?'))) { $event.preventDefault(); return; } busy = true">
    @csrf
    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy" data-tour="order.order-detail.confirm"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ยืนยันว่าได้รับสินค้าแล้ว</button>
</form>
