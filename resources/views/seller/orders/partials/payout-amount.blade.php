{{--
 | ยอดที่ร้านได้รับของออเดอร์ (หน้ารายการ) — ตัวเลขเดียวกับหน้ารายละเอียดและแอป (SellerOrderService::payoutsFor)
 | ตัวแปร: $order, $sellerItems, $payout = ['net' => float, 'final' => bool] | null
 --}}
@if($payout)
    ฿{{ number_format($payout['net'], 2) }}
    <div style="font-size:10.5px; font-weight:600; color:var(--ink2);">{{ $payout['final'] ? 'ได้รับจริง' : 'ประมาณการ' }}</div>
@elseif(in_array($order->status, ['cancelled', 'refunded'], true))
    <span style="color:var(--ink2);">—</span>
@else
    ฿{{ number_format((float) $sellerItems->sum('seller_earning'), 2) }}
    <div style="font-size:10.5px; font-weight:600; color:var(--ink2);">ค่าสินค้าส่วนของร้าน</div>
@endif
