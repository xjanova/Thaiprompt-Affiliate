{{--
    ปุ่ม "แชทออเดอร์" บนหน้ารายละเอียดออเดอร์ของแอดมิน (แสดงเมื่อมีห้องแชทแล้วเท่านั้น)
    ตัวแปร: $chatType (shop | fresh-market) · $chatOrderId
--}}
@php
    $chatConversation = null;
    try {
        $chatConversation = \App\Models\OrderConversation::query()
            ->where('order_type', $chatType)
            ->where('order_id', $chatOrderId)
            ->first(['id', 'message_count', 'last_message_at']);
    } catch (\Throwable $e) {
        $chatConversation = null; // ยังไม่ได้รัน migration
    }
@endphp
@if($chatConversation)
    <a href="{{ route('admin.order-chat.thread', ['type' => $chatType, 'order' => $chatOrderId]) }}"
       class="tr-btn tr-btn-sm"
       title="ดูแชท/บันทึกการโทรระหว่างผู้ซื้อ ร้าน และไรเดอร์">
        <i class="fas fa-comments"></i> แชทออเดอร์ ({{ number_format((int) $chatConversation->message_count) }})
    </a>
@endif
