{{--
 | ชำระเงินของคำสั่งซื้อ — ธีม V4 (frontend-v4)
 | ข้อมูลจาก CheckoutController@payment: $order (items.product, shippingAddress, paymentTransaction), $transaction, $walletBalance,
 |   $payMethods (วิธีที่เปลี่ยนมาใช้ได้), $throughWallet (วิธีที่เงินเข้ากระเป๋าก่อนแล้วค่อยหัก), $lastSlipBill (บิลสลิปใบล่าสุด)
 | ฟอร์ม POST checkout.payment.process {payment_method} — เปลี่ยนวิธีจ่ายได้จากหน้านี้
 --}}
@extends('layouts.frontend-v4')

@section('title', 'ชำระเงิน #'.$order->order_number)

@php
    $pmMethod = \App\Support\Shop\PaymentMethod::normalize((string) $order->payment_method);
    $pmTotal = (float) $order->total_amount;
    $pmWallet = (float) $walletBalance;
    $pmLack = round(max(0, $pmTotal - $pmWallet), 2);
    // เติมเงินขั้นต่ำ 100 บาท · ปัดขึ้นเป็นบาทเต็ม
    $pmTopupUrl = route('user.wallet.topup', ['amount' => max(100, (int) ceil($pmLack))]);
    $pmShipping = \App\Services\Shop\ShopPresenter::shipping($order);
    // [ชื่อ, ไอคอน, คำอธิบาย, ข้อความปุ่ม]
    $pmBaht = '฿'.number_format($pmTotal, 2);
    $pmOptions = collect([
        'wallet' => ['กระเป๋าเงินไทยพร้อม', 'fa-wallet', '', 'ยืนยันจ่าย '.$pmBaht],
        'promptpay' => ['พร้อมเพย์ (สแกน QR)', 'fa-qrcode', 'สแกนด้วยแอปธนาคารไหนก็ได้', 'แสดง QR ให้สแกน'],
        'bank_transfer' => ['โอนผ่านธนาคาร', 'fa-building-columns', 'โอนเข้าเลขบัญชีตามยอดที่แสดง', 'ดูเลขบัญชีและยอดโอน'],
        'credit_card' => ['บัตรเครดิต / เดบิต', 'fa-credit-card', 'จ่ายในหน้าที่ปลอดภัยของ Stripe เราไม่เก็บเลขบัตร', 'ไปหน้าจ่ายด้วยบัตร'],
        'paysolutions' => ['PaySolutions', 'fa-credit-card', '', 'ดำเนินการชำระเงิน'],
    ])->only($payMethods);
    $pmSlipNote = match (true) {
        ! $lastSlipBill => null,
        $lastSlipBill->status === 'completed' => 'เงินที่โอนมา ฿'.number_format((float) data_get($lastSlipBill->metadata, 'original_amount', $lastSlipBill->amount), 2).' เข้ากระเป๋าแล้ว '.($pmLack > 0 ? 'แต่ยอดในกระเป๋ายังไม่พอจ่ายคำสั่งซื้อนี้' : 'กดจ่ายด้วยกระเป๋าเงินได้เลย ไม่ต้องโอนใหม่'),
        $lastSlipBill->status === 'failed' => 'สลิปที่แนบไว้ตรวจไม่ผ่าน'.($lastSlipBill->notes ? ': '.$lastSlipBill->notes : '').' ถ้าโอนแล้วจริง กรุณาแจ้งฝ่ายสนับสนุนก่อนโอนใหม่',
        default => null,
    };
    // คำสั่งซื้ออื่นจากการกดสั่งครั้งเดียวกัน (หลายร้าน = แยกออเดอร์ละร้าน แต่ละออเดอร์จ่ายแยก)
    $pmSiblings = $order->checkout_group
        ? \App\Models\Order::where('user_id', $order->user_id)
            ->where('checkout_group', $order->checkout_group)
            ->where('id', '!=', $order->id)
            ->orderBy('id')
            ->get(['id', 'order_number', 'total_amount', 'payment_status', 'status'])
        : collect();
@endphp

@section('content')
<x-theme-v4.shop-kit />
<x-theme-v4.public-header active="orders" />

<main style="flex:1; padding-bottom:40px;">
    <section class="sf-wrap" style="padding-top:20px; max-width:980px;">
        <nav class="sf-breadcrumb" aria-label="เส้นทาง">
            <a href="{{ route('orders.index') }}">คำสั่งซื้อของฉัน</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('orders.show', $order->id) }}">#{{ $order->order_number }}</a>
            <span aria-hidden="true">/</span>
            <span style="color:var(--ink); font-weight:600;">ชำระเงิน</span>
        </nav>
        <h1 class="sf-h1" style="margin-top:8px;">ชำระเงิน</h1>
        <p class="tp-muted" style="margin:6px 0 0;">คำสั่งซื้อ #{{ $order->order_number }}</p>
    </section>

    @if(session('success'))
        <section class="sf-wrap" style="padding-top:14px; max-width:980px;">
            <div class="sf-note sf-note-info" role="status"><i class="fas fa-circle-check"></i> {{ session('success') }}</div>
        </section>
    @endif

    @if(session('error'))
        <section class="sf-wrap" style="padding-top:14px; max-width:980px;">
            <div class="sf-note sf-note-err" role="alert"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
        </section>
    @endif

    <section class="sf-wrap" style="padding-top:16px; max-width:980px;">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap:16px; align-items:start;">
            <div class="tp-card sf-stack" style="gap:14px;">
                <div style="text-align:center; padding:16px; border-radius:16px; background:var(--surf); box-shadow:var(--inset-sm);">
                    <div class="tp-muted" style="font-size:13px;">{{ $pmMethod === 'cod' ? 'ยอดที่ต้องจ่ายปลายทาง' : 'ยอดที่ต้องชำระ' }}</div>
                    <div class="tp-num" style="font-size:clamp(32px, 8vw, 42px); line-height:1.2; font-weight:800; color:var(--deep1);">{{ $pmBaht }}</div>
                </div>

                @if($pmSlipNote)
                    <div class="sf-note sf-note-warn" role="status">{{ $pmSlipNote }}</div>
                @endif

                @if($pmMethod === 'cod')
                    <div class="sf-note sf-note-info" data-tour="order.payment.action">
                        <strong>ชำระเงินสดเมื่อได้รับสินค้า</strong><br>
                        ไม่ต้องทำรายการเพิ่มที่หน้านี้
                    </div>
                    <a href="{{ route('orders.show', $order->id) }}" class="sf-btn3d is-block">ดูสถานะคำสั่งซื้อ</a>
                @else
                    <form method="POST" action="{{ route('checkout.payment.process', $order->id) }}" class="sf-stack" style="gap:14px;"
                          x-data="{ busy: false, method: @js($pmOptions->has($pmMethod) ? $pmMethod : $pmOptions->keys()->first()), lack: @js($pmLack > 0), labels: @js($pmOptions->map(fn ($o) => $o[3])) }"
                          @submit="if (busy) { $event.preventDefault(); return; } busy = true" @pageshow.window="busy = false">
                        @csrf
                        <input type="hidden" name="payment_method" value="{{ $pmMethod }}" :value="method">

                        <div class="sf-stack" style="gap:10px;" role="radiogroup" aria-label="วิธีชำระเงิน" data-tour="order.payment.method">
                            <div class="tp-section-h">เลือกวิธีชำระเงิน</div>
                            @foreach($pmOptions as $id => [$label, $icon, $hint])
                                <button type="button" class="sf-opt @if($id === $pmMethod) is-on @endif" role="radio" :aria-checked="(method === @js($id)).toString()" :class="{ 'is-on': method === @js($id) }" @click="method = @js($id)">
                                    <span class="sf-radio"></span>
                                    <span class="tp-tile" style="width:40px; height:40px; font-size:17px;"><i class="fas {{ $icon }}"></i></span>
                                    <span style="flex:1; min-width:0;">
                                        <strong style="display:block;">{{ $label }}</strong>
                                        <span class="tp-muted" style="display:block; font-size:12.5px;">
                                            @if($id === 'wallet')
                                                มีอยู่ <span class="tp-num" style="font-weight:800; color:var(--ink);">฿{{ number_format($pmWallet, 2) }}</span>
                                                @if($pmLack > 0) · <span style="color:var(--sf-sale, #e0564f); font-weight:700;">ขาดอีก ฿{{ number_format($pmLack, 2) }}</span> @else · จ่ายได้ทันที @endif
                                            @else
                                                {{ $hint }}
                                            @endif
                                        </span>
                                    </span>
                                </button>
                            @endforeach
                        </div>

                        <div class="sf-stack" style="gap:10px;" data-tour="order.payment.action">
                            <div x-show="method === 'wallet' && !lack" x-cloak style="padding:14px; border-radius:16px; background:var(--surf); box-shadow:var(--inset-sm);">
                                <div class="sf-row"><span>เหลือในกระเป๋าหลังจ่าย</span><strong class="tp-num" style="color:var(--sf-ok, #4f9e7e);">฿{{ number_format(max(0, $pmWallet - $pmTotal), 2) }}</strong></div>
                            </div>
                            @if($throughWallet)
                                <div x-show="@js($throughWallet).includes(method)" x-cloak class="sf-note sf-note-info" style="font-size:12.5px;">
                                    <i class="fas fa-wallet"></i> เงินเข้ากระเป๋าของคุณก่อน แล้วระบบหักจ่ายคำสั่งซื้อนี้ให้ทันที
                                    <span x-show="method === 'promptpay' || method === 'bank_transfer'">· เศษสตางค์ที่โอนเพิ่มอยู่ในกระเป๋าของคุณ</span>
                                </div>
                            @endif

                            <a x-show="method === 'wallet' && lack" x-cloak href="{{ $pmTopupUrl }}" class="sf-btn3d is-alt is-block" style="min-height:54px;"><i class="fas fa-plus"></i> เติมเงินเข้ากระเป๋า</a>
                            <button type="submit" x-show="!(method === 'wallet' && lack)" class="sf-btn3d is-block" style="min-height:54px;" :disabled="busy || (method === 'wallet' && lack)">
                                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-lock'"></i> <span x-text="busy ? 'กำลังดำเนินการ…' : labels[method]">{{ $pmOptions[$pmMethod][3] ?? 'ดำเนินการชำระเงิน' }}</span>
                            </button>
                        </div>
                    </form>
                @endif

                <a href="{{ route('orders.show', $order->id) }}" class="tp-btn" style="text-decoration:none; height:46px;" data-tour="order.payment.back"><i class="fas fa-arrow-left"></i> กลับไปดูคำสั่งซื้อ</a>
            </div>

            <div class="tp-card sf-stack" style="gap:12px;" data-tour="order.payment.summary">
                <div class="tp-section-h">สรุปคำสั่งซื้อ</div>
                @foreach($order->items as $item)
                    <div style="display:flex; gap:10px; align-items:center;">
                        <span class="sf-thumb" style="width:52px; height:52px;">
                            @php $pmImg = \App\Services\Shop\ShopPresenter::imageUrl($item->product_image); @endphp
                            @if($pmImg)<img src="{{ $pmImg }}" alt="" loading="lazy">@else 📦 @endif
                        </span>
                        <span style="flex:1; min-width:0;">
                            <span style="display:block; font-size:13px; font-weight:600; color:var(--ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $item->product_name }}</span>
                            <span class="tp-muted" style="font-size:12px;">× {{ (int) $item->quantity }}</span>
                        </span>
                        <span class="tp-num" style="font-weight:700; font-size:13px;">฿{{ number_format((float) $item->total, 2) }}</span>
                    </div>
                @endforeach
                <div class="sf-row"><span>ยอดรวมสินค้า</span><strong class="tp-num">฿{{ number_format((float) $order->subtotal, 2) }}</strong></div>
                <div class="sf-row"><span>ค่าจัดส่ง</span><strong class="tp-num">{{ (float) $order->shipping_fee > 0 ? '฿'.number_format((float) $order->shipping_fee, 2) : 'ฟรี' }}</strong></div>
                @if((float) $order->discount_amount > 0)
                    <div class="sf-row"><span>ส่วนลด</span><strong class="tp-num" style="color:var(--sf-ok, #4f9e7e);">-฿{{ number_format((float) $order->discount_amount, 2) }}</strong></div>
                @endif
                @if($order->addedVatAmount() > 0)
                    <div class="sf-row"><span>ภาษีมูลค่าเพิ่ม {{ rtrim(rtrim(number_format((float) $order->vat_percentage, 2), '0'), '.') }}%</span><strong class="tp-num">฿{{ number_format((float) $order->tax_amount, 2) }}</strong></div>
                @endif
                <div class="sf-total"><span style="font-weight:800; color:var(--ink);">รวมทั้งหมด</span><span class="tp-num">฿{{ number_format($pmTotal, 2) }}</span></div>
                @if($order->includedVatAmount() > 0)
                    <div class="tp-muted" style="font-size:12px; text-align:right;">รวม VAT {{ rtrim(rtrim(number_format((float) $order->vat_percentage, 2), '0'), '.') }}% แล้ว ฿{{ number_format($order->includedVatAmount(), 2) }}</div>
                @endif

                <div style="padding-top:10px; border-top:1px solid color-mix(in srgb, var(--ink2) 20%, transparent);">
                    <div style="font-weight:700; color:var(--ink); margin-bottom:6px;"><i class="fas fa-location-dot" style="color:var(--deep1);"></i> ที่อยู่จัดส่ง</div>
                    @if($pmShipping)
                        <div style="font-size:13px; line-height:1.6; color:var(--ink2);">
                            <strong style="color:var(--ink);">{{ $pmShipping['name'] }}</strong> · {{ $pmShipping['phone'] }}<br>
                            {{ $pmShipping['full_address'] ?: trim(implode(' ', array_filter([$pmShipping['address'], $pmShipping['address_line_2'], $pmShipping['subdistrict'], $pmShipping['district'], $pmShipping['province'], $pmShipping['postal_code']]))) }}
                        </div>
                    @else
                        <div class="tp-muted" style="font-size:13px;"><i class="fas fa-cloud-arrow-down"></i> สินค้าดิจิทัล — ไม่ต้องจัดส่ง</div>
                    @endif
                </div>

                @if($transaction)
                    <div class="tp-muted" style="font-size:11.5px; display:flex; flex-direction:column; gap:3px;">
                        <span>เลขรายการ: <span class="tp-num">{{ $transaction->transaction_id }}</span></span>
                        @if($transaction->expired_at)
                            <span>หมดอายุ: {{ $transaction->expired_at->timezone('Asia/Bangkok')->format('d/m/Y H:i') }} น.</span>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        @if($pmSiblings->isNotEmpty())
            <div class="tp-card sf-stack" style="gap:10px; margin-top:16px;">
                <div class="tp-section-h"><i class="fas fa-store" style="color:var(--deep1);"></i> คำสั่งซื้ออื่นจากการสั่งครั้งนี้</div>
                <p class="tp-muted" style="margin:0; font-size:12.5px;">สินค้ามาจากหลายร้าน ระบบแยกเป็นคำสั่งซื้อละร้าน — ชำระให้ครบทุกรายการ</p>
                @foreach($pmSiblings as $sib)
                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; padding:10px 12px; border-radius:14px; background:var(--surf); box-shadow:var(--raise);">
                        <span style="flex:1; min-width:160px;"><strong class="tp-num">#{{ $sib->order_number }}</strong> · ฿{{ number_format((float) $sib->total_amount, 2) }}</span>
                        @if($sib->payment_status === 'paid')
                            <span class="tp-pill tp-pill-soft"><i class="fas fa-check"></i> ชำระแล้ว</span>
                        @elseif($sib->canRetryPayment())
                            <a href="{{ route('checkout.payment', $sib->id) }}" class="tp-btn tp-btn-sm tp-btn-primary" style="text-decoration:none;">ชำระรายการนี้</a>
                        @else
                            <a href="{{ route('orders.show', $sib->id) }}" class="tp-btn tp-btn-sm" style="text-decoration:none;">ดูคำสั่งซื้อ</a>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</main>

<x-theme-v4.public-footer />
{{-- 🎓 น้อง Eve — ถาม/ให้สอนการสั่งซื้อทีละขั้นได้ในหน้านี้ --}}
<x-eve.widget surface="storefront" />
@endsection
