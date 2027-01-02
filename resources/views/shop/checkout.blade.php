{{--
 | ชำระเงิน (เว็บ) — ธีม V4 (frontend-v4)
 | ข้อมูลจาก CheckoutController@index:
 |   $cartItems, $addresses (มี latitude/longitude), $hasPhysicalProducts, $subtotal, $shippingFee, $total,
 |   $cashbackPreview, $pvPreview, $earningsSummary, $paymentMethods, $walletBalance,
 |   $quote (รูปแบบเดียวกับ GET /api/v1/cart — stores[].express / stores[].pickup / summary), $promptpayEnabled
 |
 | ฟอร์ม POST checkout.process:
 |   shipping_address_id, delivery_method (parcel|express|pickup), payment_method (wallet|promptpay|tpix|cod|credit_card|bank_transfer),
 |   coupon_code, customer_notes, idempotency_key (+ turnstile ถ้าเปิด)
 |   - wallet/promptpay/tpix = กฎเดียวกับแอป (ShopCheckoutService) · ส่งของด่วนต้องปักหมุดที่อยู่
 |   - 💵 (2027-01-02) cod = เงินสดที่ร้าน เลือกได้เฉพาะรับที่ร้าน และทุกร้านในตะกร้าเปิดรับ (summary.cod_available)
 |   - credit_card/bank_transfer = จ่ายต่อที่หน้าชำระเงิน แยกออเดอร์ตามร้านเหมือนวิธีอื่น (ส่งพัสดุเท่านั้น ไม่มีคูปอง)
 | JSON: GET checkout.quote?address_id&delivery_method&coupon_code · POST checkout.address-location {address_id, latitude, longitude}
 --}}
@extends('layouts.frontend-v4')

@section('title', 'ชำระเงิน')

@php
    $coMethods = collect($paymentMethods ?? []);
    $coCardEnabled = $coMethods->contains(fn ($m) => ($m['id'] ?? null) === 'credit_card' && ($m['enabled'] ?? false));
    // 🪙 เหรียญ TPIX — เปิดรับ + รู้ราคาจริง (ราคา ณ ตอนเปิดหน้า ใช้แสดงยอดประมาณ · ยอดจริงออกหลังยืนยันคำสั่งซื้อ)
    $coTpixEnabled = $coMethods->contains(fn ($m) => ($m['id'] ?? null) === 'tpix' && ($m['enabled'] ?? false))
        // สินค้า Lazada จ่ายด้วย TPIX ไม่ได้ → ตะกร้าที่มีสินค้า Lazada ไม่เสนอตัวเลือกนี้
        && ! collect($cartItems)->contains(fn ($ci) => \App\Services\TpixPay\TpixPriceService::isExternalProduct($ci->product ?? null));
    $coTpixSpot = $coTpixEnabled ? app(\App\Services\TpixPay\TpixPriceService::class)->spot() : null;
    $coBankEnabled = $coMethods->contains(fn ($m) => ($m['id'] ?? null) === 'bank_transfer' && ($m['enabled'] ?? false));

    $coAddresses = $addresses->map(fn ($a) => [
        'id' => (int) $a->id,
        'has_location' => $a->hasLocation(),
        'lat' => $a->hasLocation() ? (float) $a->latitude : null,
        'lng' => $a->hasLocation() ? (float) $a->longitude : null,
        'label' => (string) $a->recipient_name,
    ])->values();

    $coDefaultAddressId = old('shipping_address_id', optional($addresses->first())->id);
    $coErrorCode = session('checkout_error_code');
    $coErrorContext = (array) session('checkout_error_context', []);

    $coPayment = old('payment_method');
    // เงินสดใช้ได้เฉพาะรับที่ร้าน — ฟอร์มที่ค้างค่านี้กับวิธีส่งอื่น → เลือกกระเป๋าเงินให้แทน
    if (in_array($coPayment, ['cod', 'cash_on_delivery'], true)) {
        $coPayment = old('delivery_method') === 'pickup' ? 'cod' : 'wallet';
    }

    $coConfig = [
        'quoteUrl' => route('checkout.quote'),
        'pinUrl' => route('checkout.address-location'),
        'addresses' => $coAddresses,
        'addressId' => $coDefaultAddressId ? (int) $coDefaultAddressId : null,
        'delivery' => old('delivery_method') === 'rider' ? 'parcel' : \App\Models\Order::normalizeDeliveryMethod(old('delivery_method', 'parcel')),
        'payment' => $coPayment,
        'coupon' => (string) old('coupon_code', ''),
        'quote' => $quote ?: null,
        'walletBalance' => round((float) $walletBalance, 2),
        'hasPhysical' => (bool) $hasPhysicalProducts,
        'promptpayEnabled' => (bool) ($promptpayEnabled ?? false),
        'tpixEnabled' => $coTpixEnabled && $coTpixSpot !== null,
        'tpixRate' => $coTpixSpot['price_thb'] ?? null,
        'tpixRateDisplay' => $coTpixSpot ? \App\Services\TpixPay\TpixPriceService::formatRate($coTpixSpot['price_thb']) : null,
        'fallbackTotal' => round((float) $total, 2),
        'openPinFor' => $coErrorCode === 'ADDRESS_LOCATION_REQUIRED' ? ($coErrorContext['address_id'] ?? null) : null,
    ];
    $coIdempotency = (string) \Illuminate\Support\Str::uuid();
@endphp

@section('content')
<x-theme-v4.shop-kit />
<x-theme-v4.leaflet />
<x-theme-v4.public-header active="cart" />

<main style="flex:1; padding-bottom:40px;" x-data="tpCheckout({{ \Illuminate\Support\Js::from($coConfig) }})">
    <section class="sf-wrap" style="padding-top:20px;">
        <nav class="sf-breadcrumb" aria-label="เส้นทาง">
            <a href="{{ route('storefront.index') }}">ร้านค้า</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('cart.index') }}">ตะกร้าสินค้า</a>
            <span aria-hidden="true">/</span>
            <span style="color:var(--ink); font-weight:600;">ชำระเงิน</span>
        </nav>
        <h1 class="sf-h1" style="margin-top:8px;"><i class="fas fa-lock" style="color:var(--deep1);"></i> ชำระเงิน</h1>
        <p class="tp-muted" style="margin:6px 0 0;">เลือกที่อยู่ วิธีจัดส่ง และวิธีชำระเงิน</p>
    </section>

    @if(session('error'))
        <section class="sf-wrap" style="padding-top:14px;">
            <div class="sf-note sf-note-err" role="alert">
                <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
                @if($coErrorCode === 'INSUFFICIENT_BALANCE')
                    <a href="{{ route('user.wallet.topup') }}" class="tp-btn tp-btn-sm tp-btn-primary" style="text-decoration:none; margin-left:8px;">เติมเงินกระเป๋า</a>
                @endif
            </div>
        </section>
    @endif

    <form method="POST" action="{{ route('checkout.process') }}" id="checkoutForm" @submit="submit($event)" novalidate>
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $coIdempotency }}">
        {{-- ยอดที่ผู้ซื้อเห็นตอนกดยืนยัน (จากใบเสนอราคาที่โหลดล่าสุดเท่านั้น — ห้ามเติมจาก old()) · เซิร์ฟเวอร์คิดได้มากกว่านี้ = ไม่สั่ง ไม่ตัดเงิน
             ใบเสนอราคายังไม่มา = ค่าว่าง (ไม่ตรวจ) --}}
        <input type="hidden" name="expected_total" :value="quote && quote.summary ? quote.summary.grand_total : ''">
        <input type="hidden" name="delivery_method" :value="delivery">
        <input type="hidden" name="coupon_code" :value="couponApplied">

        <section class="sf-wrap" style="padding-top:16px;">
            <div class="sf-2col">
                <div class="sf-stack">

                    {{-- ── 1) ที่อยู่จัดส่ง ── --}}
                    @if($hasPhysicalProducts)
                        <div class="tp-card sf-stack" style="gap:12px;" data-tour="order.checkout.address">
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                                <div class="tp-section-h"><span class="tp-tile" style="width:30px; height:30px; display:inline-grid; font-size:13px; margin-right:6px;">1</span>ที่อยู่จัดส่ง</div>
                                <a href="{{ route('shipping-addresses.create') }}" class="tp-btn tp-btn-sm" style="text-decoration:none;" data-tour="order.checkout.add-address"><i class="fas fa-plus"></i> เพิ่มที่อยู่ใหม่</a>
                            </div>

                            @forelse($addresses as $address)
                                <label class="sf-opt" :class="addressId === {{ (int) $address->id }} && 'is-on'">
                                    <input type="radio" name="shipping_address_id" value="{{ $address->id }}" class="sr-only" style="position:absolute; opacity:0; width:1px; height:1px;"
                                           :checked="addressId === {{ (int) $address->id }}" @change="setAddress({{ (int) $address->id }})">
                                    <span class="sf-radio"></span>
                                    <span style="flex:1; min-width:0;">
                                        <span style="display:flex; flex-wrap:wrap; align-items:center; gap:6px;">
                                            <strong>{{ $address->recipient_name }}</strong>
                                            @if($address->is_default)
                                                <span class="tp-pill tp-pill-gold">ค่าเริ่มต้น</span>
                                            @endif
                                            <span class="tp-pill" :style="hasPin({{ (int) $address->id }}) ? 'color:var(--on-accent, #fff); background:linear-gradient(135deg, var(--sf-ok, #4f9e7e), var(--sf-ok2, #3b8467));' : 'color:var(--deep2); background:var(--a2soft);'">
                                                <i class="fas fa-location-dot"></i>
                                                <span x-text="hasPin({{ (int) $address->id }}) ? 'ปักหมุดแล้ว' : 'ยังไม่ปักหมุด'"></span>
                                            </span>
                                        </span>
                                        <span class="tp-muted" style="display:block; font-size:12.5px; margin-top:4px;">{{ $address->phone_number }}</span>
                                        <span style="display:block; font-size:13px; line-height:1.55; margin-top:2px; overflow-wrap:anywhere;">{{ $address->full_address }}</span>
                                        <button type="button" class="tp-btn tp-btn-sm" style="margin-top:8px;" data-tour="order.checkout.pin" @click.prevent="openPin({{ (int) $address->id }})">
                                            <i class="fas fa-map-pin"></i> <span x-text="hasPin({{ (int) $address->id }}) ? 'แก้ไขหมุดตำแหน่ง' : 'ปักหมุดตำแหน่ง (สำหรับส่งของด่วน)'"></span>
                                        </button>
                                    </span>
                                </label>
                            @empty
                                <div style="text-align:center; padding:20px 10px; border-radius:16px; background:var(--surf); box-shadow:var(--inset-sm);">
                                    <div style="font-size:34px;" aria-hidden="true">📍</div>
                                    <p class="tp-muted" style="margin:8px 0 12px;">ยังไม่มีที่อยู่จัดส่ง</p>
                                    <a href="{{ route('shipping-addresses.create') }}" class="sf-btn3d"><i class="fas fa-plus"></i> เพิ่มที่อยู่จัดส่ง</a>
                                </div>
                            @endforelse
                            @error('shipping_address_id')
                                <div class="sf-note sf-note-err" style="padding:8px 12px;">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- ── 2) วิธีจัดส่ง ── --}}
                        <div class="tp-card sf-stack" style="gap:12px;" data-tour="order.checkout.delivery">
                            <div class="tp-section-h"><span class="tp-tile" style="width:30px; height:30px; display:inline-grid; font-size:13px; margin-right:6px;">2</span>วิธีจัดส่ง</div>

                            <button type="button" class="sf-opt" :class="delivery === 'parcel' && 'is-on'" @click="setDelivery('parcel')">
                                <span class="sf-radio"></span>
                                <span class="tp-tile" style="width:40px; height:40px; font-size:17px;"><i class="fas fa-box"></i></span>
                                <span style="flex:1; min-width:0;">
                                    <strong style="display:block;">ส่งพัสดุ</strong>
                                    <span class="tp-muted" style="display:block; font-size:12.5px;">ส่งทั่วไทย 1-3 วันทำการ มีเลขติดตามพัสดุ</span>
                                </span>
                                <span class="tp-num" style="font-weight:800; color:var(--deep1);" x-text="parcelFee() > 0 ? money(parcelFee()) : 'ส่งฟรี'"></span>
                            </button>

                            {{-- 📦 ส่งของด่วน (2026-12-30): งานเรียกคนส่งของ ไม่ใช่ไรเดอร์สูตรส่งอาหาร — ตอนนี้จ่ายแค่ค่าสินค้า เรียกคนส่งที่หน้าคำสั่งซื้อเมื่อร้านแจ้งว่าของพร้อม --}}
                            <button type="button" class="sf-opt" data-tour="order.checkout.express" :class="{ 'is-on': delivery === 'express', 'is-disabled': !expressAvailable() || legacyPayment() }" @click="setDelivery('express')" :aria-disabled="(!expressAvailable() || legacyPayment()).toString()">
                                <span class="sf-radio"></span>
                                <span class="tp-tile" style="width:40px; height:40px; font-size:17px; background:linear-gradient(135deg, var(--accent2), var(--deep2));"><i class="fas fa-motorcycle"></i></span>
                                <span style="flex:1; min-width:0;">
                                    <strong style="display:block;">ส่งของด่วน</strong>
                                    <span class="tp-muted block" style="font-size:12.5px;" x-show="expressAvailable() && !legacyPayment()">เรียกคนส่งของไปรับที่ร้านเมื่อของพร้อม ค่าวิ่งตกลงกับคนส่งเอง</span>
                                    <span class="block" style="font-size:12.5px; color:var(--deep2); font-weight:600;" x-show="legacyPayment()" x-cloak>ใช้ได้เมื่อชำระด้วยกระเป๋าเงิน พร้อมเพย์ หรือ TPIX</span>
                                    <template x-for="r in expressReasons()" :key="r">
                                        <span class="block" style="font-size:12.5px; color:var(--deep2); font-weight:600;" x-show="!legacyPayment()" x-text="r"></span>
                                    </template>
                                </span>
                                <span class="tp-num" style="font-weight:800; color:var(--deep1); text-align:right;" x-show="expressAvailable()"><small class="block" style="font-weight:600;">ค่าเรียก</small><span x-text="money(callFee())"></span></span>
                            </button>

                            <div class="sf-note sf-note-info" style="font-size:12.5px;" x-show="delivery === 'express'" x-cloak>
                                <strong>ตอนนี้จ่ายเฉพาะค่าสินค้า</strong>
                                <ol style="margin:6px 0 0; padding-left:18px; list-style:decimal;">
                                    <li>ร้านเตรียมของเสร็จแล้วแจ้งคุณ</li>
                                    <li>กดเรียกคนส่งของที่หน้าคำสั่งซื้อ จ่ายค่าเรียก <span x-text="money(callFee())"></span> จากกระเป๋าเงิน ไม่มีคนรับคืนเต็มจำนวน</li>
                                    <li>ตกลงค่าวิ่งกับคนส่ง แล้วคนส่งไปรับของที่ร้านมาส่งให้คุณ</li>
                                </ol>
                                <span class="block" style="margin-top:6px;" x-show="physicalStores().length > 1">สั่งจาก <span x-text="physicalStores().length"></span> ร้าน ต้องเรียกคนส่งแยกร้านละครั้ง</span>
                            </div>

                            {{-- 🏪 รับที่ร้าน: ไม่มีค่าส่ง ไปรับเองแล้วยื่นรหัส/QR ในหน้าคำสั่งซื้อให้ร้านสแกน --}}
                            <button type="button" class="sf-opt" :class="{ 'is-on': delivery === 'pickup', 'is-disabled': !pickupAvailable() || legacyPayment() }" @click="setDelivery('pickup')" :aria-disabled="(!pickupAvailable() || legacyPayment()).toString()">
                                <span class="sf-radio"></span>
                                <span class="tp-tile" style="width:40px; height:40px; font-size:17px;"><i class="fas fa-store"></i></span>
                                <span style="flex:1; min-width:0;">
                                    <strong style="display:block;">รับที่ร้าน</strong>
                                    <span class="tp-muted block" style="font-size:12.5px;" x-show="pickupAvailable() && !legacyPayment()">ไม่มีค่าส่ง ร้านแจ้งเมื่อของพร้อม แล้วยื่นรหัสรับของให้ร้านสแกน</span>
                                    <span class="block" style="font-size:12.5px; color:var(--deep2); font-weight:600;" x-show="legacyPayment()" x-cloak>ใช้ได้เมื่อชำระด้วยกระเป๋าเงิน พร้อมเพย์ หรือ TPIX</span>
                                    <template x-for="r in pickupReasons()" :key="r">
                                        <span class="block" style="font-size:12.5px; color:var(--deep2); font-weight:600;" x-show="!legacyPayment()" x-text="r"></span>
                                    </template>
                                </span>
                                <span class="tp-num" style="font-weight:800; color:var(--deep1);" x-show="pickupAvailable()">ฟรี</span>
                            </button>

                            <template x-if="delivery === 'pickup' && quote && quote.stores">
                                <div style="display:flex; flex-direction:column; gap:6px;">
                                    <template x-for="s in quote.stores.filter(x => x.pickup && x.pickup.point)" :key="'pk' + s.key">
                                        <div class="sf-row" style="font-size:12.5px; align-items:flex-start;">
                                            <span style="overflow-wrap:anywhere;"><i class="fas fa-location-dot"></i> <strong x-text="s.pickup.point.store_name"></strong> · <span x-text="s.pickup.point.address"></span></span>
                                            <a class="tp-btn tp-btn-sm" style="text-decoration:none; white-space:nowrap;" target="_blank" rel="noopener"
                                               :href="'https://www.google.com/maps/search/?api=1&query=' + s.pickup.point.latitude + ',' + s.pickup.point.longitude">
                                                <i class="fas fa-map"></i> แผนที่
                                            </a>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    @else
                        <div class="tp-card" style="display:flex; align-items:center; gap:14px;" data-tour="order.checkout.digital">
                            <span class="tp-tile" style="width:46px; height:46px; font-size:20px;"><i class="fas fa-cloud-arrow-down"></i></span>
                            <span>
                                <strong style="display:block; color:var(--ink);">สินค้าดิจิทัล — ไม่ต้องจัดส่ง</strong>
                                <span class="tp-muted" style="font-size:13px;">ได้รับทันทีหลังชำระเงินสำเร็จ</span>
                            </span>
                        </div>
                    @endif

                    {{-- ── 3) วิธีชำระเงิน ── --}}
                    <div class="tp-card sf-stack" style="gap:12px;" data-tour="order.checkout.payment">
                        <div class="tp-section-h"><span class="tp-tile" style="width:30px; height:30px; display:inline-grid; font-size:13px; margin-right:6px;">{{ $hasPhysicalProducts ? 3 : 1 }}</span>วิธีชำระเงิน</div>
                        <input type="hidden" name="payment_method" :value="payment || ''">

                        <button type="button" class="sf-opt" :class="payment === 'wallet' && 'is-on'" @click="setPayment('wallet')">
                            <span class="sf-radio"></span>
                            <span class="tp-tile" style="width:40px; height:40px; font-size:17px;"><i class="fas fa-wallet"></i></span>
                            <span style="flex:1; min-width:0;">
                                <strong style="display:block;">กระเป๋าเงินไทยพร้อม</strong>
                                <span class="tp-muted" style="display:block; font-size:12.5px;">ยอดคงเหลือ <span class="tp-num" style="font-weight:800; color:var(--ink);" x-text="money(cfg.walletBalance)"></span> · ตัดเงินทันที</span>
                                <span x-show="payment === 'wallet' && walletShort()" x-cloak class="block" style="font-size:12.5px; color:var(--sf-sale, #e0564f); font-weight:700; margin-top:4px;">
                                    ยอดไม่พอ ขาดอีก <span class="tp-num" x-text="money(grand() - cfg.walletBalance)"></span>
                                    · <a href="{{ route('user.wallet.topup') }}" style="color:var(--deep1);">เติมเงิน</a>
                                </span>
                            </span>
                        </button>

                        <button type="button" class="sf-opt" :class="{ 'is-on': payment === 'promptpay', 'is-disabled': !cfg.promptpayEnabled }" @click="setPayment('promptpay')">
                            <span class="sf-radio"></span>
                            <span class="tp-tile" style="width:40px; height:40px; font-size:17px;"><i class="fas fa-qrcode"></i></span>
                            <span style="flex:1; min-width:0;">
                                <strong style="display:block;">พร้อมเพย์ (สแกน QR)</strong>
                                <span class="tp-muted" style="display:block; font-size:12.5px;" x-text="cfg.promptpayEnabled ? 'สแกนจ่ายผ่านแอปธนาคาร ระบบยืนยันอัตโนมัติ' : 'ยังไม่เปิดให้บริการ'"></span>
                            </span>
                        </button>

                        @if($coTpixEnabled)
                            <button type="button" class="sf-opt" :class="{ 'is-on': payment === 'tpix', 'is-disabled': !cfg.tpixEnabled }" @click="setPayment('tpix')">
                                <span class="sf-radio"></span>
                                <span class="tp-tile" style="width:40px; height:40px; display:inline-grid; place-items:center;">
                                    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="#f5b72e"/><circle cx="12" cy="12" r="7.2" fill="none" stroke="#a86b05" stroke-width="1.4"/><path d="M8.6 8.4h6.8v1.9h-2.4V16h-2V10.3H8.6z" fill="#7c4a03"/></svg>
                                </span>
                                <span style="flex:1; min-width:0;">
                                    <strong style="display:block;">เหรียญ TPIX (TPIX Chain)</strong>
                                    <span class="tp-muted" style="display:block; font-size:12.5px;" x-show="cfg.tpixEnabled">
                                        <span class="tp-num" style="font-weight:800; color:var(--ink);" x-text="tpixEstimate()"></span>
                                        · 1 TPIX = <span class="tp-num" x-text="cfg.tpixRateDisplay"></span> ราคาจริงจาก TPIX DEX
                                    </span>
                                    <span class="tp-muted" style="display:block; font-size:12px;" x-show="cfg.tpixEnabled">จ่ายด้วย MetaMask / สแกน QR · ยอดเหรียญจริงออกให้หลังยืนยันคำสั่งซื้อ</span>
                                    <span class="tp-muted" style="display:block; font-size:12.5px;" x-show="!cfg.tpixEnabled">ยังดึงราคา TPIX ไม่ได้ในขณะนี้</span>
                                </span>
                            </button>
                        @endif

                        <button type="button" class="sf-opt" x-show="cashAvailable()" x-cloak :class="payment === 'cod' && 'is-on'" @click="setPayment('cod')">
                            <span class="sf-radio"></span>
                            <span class="tp-tile" style="width:40px; height:40px; font-size:17px;"><i class="fas fa-money-bill-wave"></i></span>
                            <span style="flex:1; min-width:0;">
                                <strong style="display:block;">เงินสดที่ร้าน</strong>
                                <span class="tp-muted" style="display:block; font-size:12.5px;">จ่ายให้ร้านตอนไปรับของ ถ้าไปรับไม่ได้ กรุณายกเลิกหรือแจ้งร้านก่อน</span>
                            </span>
                        </button>

                        @if($coCardEnabled && $hasPhysicalProducts)
                            <button type="button" class="sf-opt" :class="payment === 'credit_card' && 'is-on'" @click="setPayment('credit_card')">
                                <span class="sf-radio"></span>
                                <span class="tp-tile" style="width:40px; height:40px; font-size:17px;"><i class="fas fa-credit-card"></i></span>
                                <span style="flex:1; min-width:0;">
                                    <strong style="display:block;">บัตรเครดิต / เดบิต</strong>
                                    <span class="tp-muted" style="display:block; font-size:12.5px;">ผ่านหน้าชำระเงินที่ปลอดภัยของ Stripe · ส่งพัสดุเท่านั้น ไม่ร่วมคูปอง</span>
                                </span>
                            </button>
                        @endif
                        @if($coBankEnabled && $hasPhysicalProducts)
                            <button type="button" class="sf-opt" :class="payment === 'bank_transfer' && 'is-on'" @click="setPayment('bank_transfer')">
                                <span class="sf-radio"></span>
                                <span class="tp-tile" style="width:40px; height:40px; font-size:17px;"><i class="fas fa-building-columns"></i></span>
                                <span style="flex:1; min-width:0;">
                                    <strong style="display:block;">โอนผ่านธนาคาร</strong>
                                    <span class="tp-muted" style="display:block; font-size:12.5px;">โอนตามยอดที่ระบบกำหนด ยืนยันอัตโนมัติ · ส่งพัสดุเท่านั้น ไม่ร่วมคูปอง</span>
                                </span>
                            </button>
                        @endif
                        @error('payment_method')
                            <div class="sf-note sf-note-err" style="padding:8px 12px;">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- ── คูปอง ── --}}
                    <div class="tp-card sf-stack" style="gap:10px;" x-show="!legacyPayment()" data-tour="order.checkout.coupon">
                        <div class="tp-section-h"><i class="fas fa-ticket" style="color:var(--deep1);"></i> คูปองส่วนลด</div>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <label for="co-coupon" style="position:absolute; left:-9999px;">โค้ดคูปอง</label>
                            <input id="co-coupon" type="text" x-model="couponInput" maxlength="50" autocomplete="off" class="tp-input" placeholder="กรอกโค้ดคูปอง" style="flex:1 1 180px; height:46px; text-transform:uppercase;"
                                   @keydown.enter.prevent="applyCoupon()">
                            <button type="button" class="tp-btn tp-btn-primary" style="height:46px;" @click="applyCoupon()" :disabled="loading"><i class="fas fa-check"></i> ใช้คูปอง</button>
                            <button type="button" class="tp-btn" style="height:46px;" x-show="couponApplied" x-cloak @click="removeCoupon()"><i class="fas fa-xmark"></i> เอาออก</button>
                        </div>
                        <template x-if="quote && quote.coupon">
                            <div class="sf-note sf-note-ok"><i class="fas fa-circle-check"></i> ใช้คูปอง <strong x-text="quote.coupon.code"></strong> ลด <strong class="tp-num" x-text="money(quote.coupon.discount)"></strong></div>
                        </template>
                        <template x-if="quote && quote.coupon_error">
                            <div class="sf-note sf-note-err" x-text="quote.coupon_error.message"></div>
                        </template>
                    </div>

                    {{-- ── หมายเหตุ ── --}}
                    <div class="tp-card sf-stack" style="gap:10px;" data-tour="order.checkout.notes">
                        <label for="co-notes" class="tp-section-h"><i class="fas fa-note-sticky" style="color:var(--deep1);"></i> หมายเหตุถึงร้าน (ถ้ามี)</label>
                        <textarea id="co-notes" name="customer_notes" rows="3" maxlength="500" class="tp-input" placeholder="เช่น เวลาที่สะดวกรับของ จุดสังเกตหน้าบ้าน">{{ old('customer_notes') }}</textarea>
                        @error('customer_notes')
                            <div class="sf-note sf-note-err" style="padding:8px 12px;">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                {{-- ── สรุปคำสั่งซื้อ ── --}}
                <aside class="sf-sticky">
                    <div class="tp-card sf-stack" style="gap:12px;" data-tour="order.checkout.summary">
                        <div class="tp-section-h">สรุปคำสั่งซื้อ</div>

                        <div style="display:flex; flex-direction:column; gap:10px; max-height:260px; overflow-y:auto; padding-right:4px;">
                            @foreach($cartItems as $item)
                                @php $coImg = $item->product ? (\App\Services\Shop\ShopPresenter::productImages($item->product)[0] ?? null) : null; @endphp
                                <div style="display:flex; gap:10px; align-items:center;">
                                    <span class="sf-thumb" style="width:52px; height:52px;">
                                        @if($coImg)<img src="{{ $coImg }}" alt="" loading="lazy">@else 📦 @endif
                                    </span>
                                    <span style="flex:1; min-width:0;">
                                        <span style="display:block; font-size:13px; font-weight:600; color:var(--ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $item->product->name ?? 'สินค้า' }}</span>
                                        <span class="tp-muted" style="font-size:12px;">× {{ (int) $item->quantity }}</span>
                                    </span>
                                    <span class="tp-num" style="font-weight:700; font-size:13px; color:var(--ink);" x-text="money(lineTotal({{ (int) $item->id }}, {{ round((float) ($item->product->price ?? 0) * (int) $item->quantity, 2) }}))">฿{{ number_format((float) ($item->product->price ?? 0) * (int) $item->quantity, 2) }}</span>
                                </div>
                            @endforeach
                        </div>

                        <template x-if="quote && quote.stores && quote.stores.length > 1">
                            <div class="sf-note sf-note-info" style="font-size:12.5px;"><i class="fas fa-store"></i> สินค้ามาจาก <strong x-text="quote.stores.length"></strong> ร้าน ระบบจะแยกเป็นคำสั่งซื้อละร้าน</div>
                        </template>

                        <div class="sf-row"><span>ยอดรวมสินค้า</span><strong class="tp-num" x-text="money(sum('subtotal', {{ (float) $subtotal }}))">฿{{ number_format((float) $subtotal, 2) }}</strong></div>
                        @if($hasPhysicalProducts)
                            <div class="sf-row"><span>ค่าจัดส่ง</span><strong class="tp-num" x-text="delivery === 'express' ? 'ตกลงกับคนส่ง' : sum('shipping_fee', {{ (float) $shippingFee }}) > 0 ? money(sum('shipping_fee', {{ (float) $shippingFee }})) : 'ฟรี'"></strong></div>
                        @endif
                        <div class="sf-row" x-show="sum('discount', 0) > 0" x-cloak><span>ส่วนลดคูปอง</span><strong class="tp-num" style="color:var(--sf-ok, #4f9e7e);" x-text="'-' + money(sum('discount', 0))"></strong></div>

                        @if(($cashbackPreview['total_cashback'] ?? 0) > 0)
                            <div class="sf-note sf-note-ok" style="font-size:12.5px;"><i class="fas fa-coins"></i> รับเงินคืนเข้ากระเป๋าประมาณ <strong class="tp-num">฿{{ number_format((float) $cashbackPreview['total_cashback'], 2) }}</strong> หลังชำระเงิน</div>
                        @endif

                        {{-- คะแนนสะสม (ถ้อยคำกลาง — หน้านี้อาจเปิดในแอป) --}}
                        @if(($pvPreview['total_pv'] ?? 0) > 0)
                            <div class="sf-note sf-note-info" style="font-size:12.5px;">
                                <div style="display:flex; justify-content:space-between; gap:8px; font-weight:700;">
                                    <span><i class="fas fa-star" style="color:var(--deep2);"></i> คะแนนสะสมที่จะได้รับ</span>
                                    <span class="tp-num">{{ number_format((float) $pvPreview['total_pv'], 0) }} คะแนน</span>
                                </div>
                                @if(! empty($pvPreview['breakdown']))
                                    <div style="margin-top:6px; display:flex; flex-direction:column; gap:3px;">
                                        @foreach($pvPreview['breakdown'] as $pvLine)
                                            <div style="display:flex; justify-content:space-between; gap:8px;">
                                                <span class="tp-muted">{{ \Illuminate\Support\Str::limit($pvLine['product_name'] ?? '', 28) }}@if(($pvLine['quantity'] ?? 1) > 1) ×{{ $pvLine['quantity'] }}@endif</span>
                                                <span class="tp-num">{{ number_format((float) ($pvLine['total_pv'] ?? 0), 0) }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="tp-muted" style="margin-top:6px;">คะแนนจะเข้าบัญชีหลังชำระเงินสำเร็จ</div>
                            </div>
                        @endif

                        <div class="sf-total" data-tour="order.checkout.total">
                            <span style="font-weight:800; color:var(--ink);">ยอดชำระ</span>
                            <span class="tp-num" x-text="money(grand())">฿{{ number_format((float) $total, 2) }}</span>
                        </div>
                        {{-- ร้านจด VAT: ราคาและค่าส่งรวม VAT แล้ว ไม่บวกเพิ่ม · ร้านไม่จด VAT ไม่แสดง --}}
                        <div class="tp-muted" style="font-size:12px; text-align:right;" x-show="sum('vat_included', 0) > 0" x-cloak x-text="'รวม VAT ' + Number(quote && quote.summary ? quote.summary.vat_rate || 0 : 0) + '% แล้ว ' + money(sum('vat_included', 0))"></div>
                        <p x-show="loading" x-cloak class="tp-muted" style="margin:0; font-size:12px;"><i class="fas fa-spinner fa-spin"></i> กำลังคำนวณยอด...</p>

                        <x-turnstile point="checkout" />

                        {{-- ของจาก Lazada: เช็กกับร้านต้นทางก่อนรับเงิน --}}
                        <div x-show="sourceWaiting()" x-cloak class="sf-note sf-note-info" role="status" style="margin:0; font-size:12.5px;">
                            <i class="fas" :class="sourceTries < sourceMaxTries && sourceState() === 'checking' ? 'fa-spinner fa-spin' : 'fa-circle-info'"></i>
                            <span x-text="sourceText()"></span>
                            <button type="button" class="tp-btn tp-btn-sm" style="margin-top:8px;" x-show="sourceTries >= sourceMaxTries" @click="restartSource()"><i class="fas fa-rotate"></i> เช็กอีกครั้ง</button>
                        </div>
                        <p x-show="blockReason() && blockReason() !== sourceText()" x-cloak x-text="blockReason()" class="sf-note sf-note-warn" style="margin:0; font-size:12.5px;"></p>
                        <button type="submit" class="sf-btn3d is-block" style="min-height:56px; font-size:16px;" data-tour="order.checkout.submit" :class="(!canSubmit() || submitting) && 'is-disabled'" :disabled="submitting">
                            <i class="fas" :class="submitting ? 'fa-spinner fa-spin' : 'fa-lock'"></i>
                            <span x-text="submitting ? 'กำลังสร้างคำสั่งซื้อ...' : submitLabel()">ยืนยันคำสั่งซื้อ</span>
                        </button>
                        <a href="{{ route('cart.index') }}" class="tp-btn" style="text-decoration:none; height:46px;"><i class="fas fa-arrow-left"></i> กลับไปที่ตะกร้า</a>
                        <p class="tp-muted" style="margin:0; font-size:12px; text-align:center;"><i class="fas fa-shield-halved"></i> ข้อมูลการชำระเงินเข้ารหัสและปลอดภัย</p>
                    </div>
                </aside>
            </div>
        </section>
    </form>

    {{-- ── หน้าต่างปักหมุดตำแหน่ง ── --}}
    <div x-show="pin.open" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-label="ปักหมุดตำแหน่งที่อยู่"
         @keydown.escape.window="closePin()" class="flex"
         style="position:fixed; inset:0; z-index:80; align-items:flex-end; justify-content:center; padding:12px; background:rgba(0,0,0,.5);">
        <div class="tp-card sf-stack" style="width:min(640px, 100%); gap:12px; max-height:calc(100vh - 24px); overflow-y:auto;" @click.outside="closePin()">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
                <div class="tp-section-h"><i class="fas fa-map-pin" style="color:var(--deep1);"></i> ปักหมุดตำแหน่งจัดส่ง</div>
                <button type="button" class="tp-icon-btn" @click="closePin()" aria-label="ปิด"><i class="fas fa-xmark"></i></button>
            </div>
            <p class="tp-muted" style="margin:0; font-size:13px;">ลากหมุดไปยังจุดส่งของ หรือกด "ใช้ตำแหน่งปัจจุบัน" คนส่งของจะใช้หมุดนี้นำทาง</p>
            <div id="co-pin-map" class="sf-map" style="height:min(52vh, 380px);"></div>
            <p class="tp-muted tp-num" style="margin:0; font-size:12px;" x-show="pin.lat" x-text="'พิกัด ' + Number(pin.lat).toFixed(6) + ', ' + Number(pin.lng).toFixed(6)"></p>
            <p x-show="pin.error" x-cloak x-text="pin.error" class="sf-note sf-note-err" style="margin:0;"></p>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:10px;">
                <button type="button" class="sf-btn3d is-soft" @click="locate()" :disabled="pin.locating">
                    <i class="fas" :class="pin.locating ? 'fa-spinner fa-spin' : 'fa-location-crosshairs'"></i> ใช้ตำแหน่งปัจจุบัน
                </button>
                <button type="button" class="sf-btn3d" @click="savePin()" :disabled="pin.saving || !pin.lat">
                    <i class="fas" :class="pin.saving ? 'fa-spinner fa-spin' : 'fa-check'"></i> บันทึกหมุด
                </button>
            </div>
        </div>
    </div>
</main>

<x-theme-v4.public-footer />
{{-- 🎓 น้อง Eve — ถาม/ให้สอนการสั่งซื้อทีละขั้นได้ในหน้านี้ --}}
<x-eve.widget surface="storefront" />
@endsection

@push('scripts')
<script>
    /**
     * หน้าชำระเงิน: เลือกที่อยู่/วิธีส่ง/วิธีจ่าย/คูปอง → ขอยอดใหม่จาก checkout.quote ทุกครั้ง (กฎเดียวกับแอป)
     */
    function tpCheckout(cfg) {
        const LEGACY = ['credit_card', 'bank_transfer'];
        const BKK = [13.7563, 100.5018];

        return {
            cfg: cfg,
            addresses: cfg.addresses || [],
            addressId: cfg.addressId,
            delivery: cfg.delivery || 'parcel',
            payment: cfg.payment || null,
            couponInput: cfg.coupon || '',
            couponApplied: cfg.coupon || '',
            quote: cfg.quote,
            loading: false,
            submitting: false,
            seq: 0,
            // ของจาก Lazada: ถามสถานะทุก 4 วินาที ไม่เกิน 5 นาที แล้วให้ลูกค้ากดเช็กเอง
            sourceTimer: null,
            sourceTries: 0,
            sourceMaxTries: 75,
            pin: { open: false, addressId: null, lat: null, lng: null, locating: false, saving: false, error: '' },
            map: null,
            marker: null,

            init() {
                if (!this.quote || this.couponApplied) { this.requote(); }
                this.watchSource();
                if (cfg.openPinFor) { this.$nextTick(() => this.openPin(Number(cfg.openPinFor))); }
            },

            money(v) { return '฿' + Number(v || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            legacyPayment() { return LEGACY.includes(this.payment); },
            hasPin(id) { const a = this.addresses.find(x => x.id === id); return !!(a && a.has_location); },
            stores() { return (this.quote && Array.isArray(this.quote.stores)) ? this.quote.stores : []; },
            physicalStores() { return this.stores().filter(s => !(s.express && s.express.reason === 'สินค้าดิจิทัลไม่ต้องจัดส่ง')); },
            // 📦 ส่งของด่วน
            expressAvailable() { return !!(this.quote && this.quote.summary && this.quote.summary.express_available); },
            callFee() { return Number((this.quote && this.quote.summary && this.quote.summary.express_call_fee) || 0); },
            parcelFee() { return this.stores().reduce((t, s) => t + Number(s.parcel_fee || 0), 0); },
            // 🏪 รับที่ร้าน
            pickupAvailable() { return !!(this.quote && this.quote.summary && this.quote.summary.pickup_available); },
            pickupReasons() {
                if (this.pickupAvailable()) { return []; }
                const out = [];
                this.physicalStores().forEach(s => {
                    if (s.pickup && !s.pickup.available && s.pickup.reason) {
                        const msg = this.stores().length > 1 ? (s.store_name + ': ' + s.pickup.reason) : s.pickup.reason;
                        if (!out.includes(msg)) { out.push(msg); }
                    }
                });
                return out.length ? out : (this.quote ? ['ร้านนี้ยังไม่เปิดให้รับสินค้าที่ร้าน'] : ['กำลังตรวจสอบ...']);
            },
            expressReasons() {
                if (this.expressAvailable()) { return []; }
                const out = [];
                this.physicalStores().forEach(s => {
                    if (s.express && !s.express.available && s.express.reason) {
                        const msg = this.stores().length > 1 ? (s.store_name + ': ' + s.express.reason) : s.express.reason;
                        if (!out.includes(msg)) { out.push(msg); }
                    }
                });
                return out.length ? out : ['กำลังตรวจสอบพื้นที่ให้บริการ...'];
            },
            sum(key, fallback) {
                if (!this.quote || !this.quote.summary) { return Number(fallback || 0); }
                return Number(this.quote.summary[key] || 0);
            },
            grand() { return this.quote && this.quote.summary ? Number(this.quote.summary.grand_total || 0) : Number(cfg.fallbackTotal || 0); },
            lineTotal(id, fallback) {
                const line = this.quote && Array.isArray(this.quote.items) ? this.quote.items.find(i => i.id === id) : null;
                return line ? Number(line.line_total || 0) : fallback;
            },
            goneItem() { return this.quote && Array.isArray(this.quote.items) ? this.quote.items.find(i => !i.is_available) : null; },

            // ── ของจาก Lazada ต้องเช็กกับร้านต้นทางก่อนรับเงิน ──
            sourceState() { return (this.quote && this.quote.source_check && this.quote.source_check.state) || 'ready'; },
            sourceWaiting() { return this.sourceState() !== 'ready'; },
            sourceText() {
                if (!this.sourceWaiting()) { return ''; }
                if (this.sourceTries >= this.sourceMaxTries) { return 'เช็กกับร้านต้นทางนานกว่าปกติ ยังไม่ตัดเงิน'; }
                return this.sourceState() === 'checking'
                    ? 'กำลังเช็กว่าร้านต้นทางยังมีของ รอสักครู่ เช็กเสร็จแล้วปุ่มจะกดได้เอง'
                    : this.quote.source_check.message;
            },
            restartSource() { this.sourceTries = 0; this.watchSource(true); },
            watchSource(now) {
                clearTimeout(this.sourceTimer);
                if (!this.sourceWaiting()) { this.sourceTries = 0; return; }
                if (this.sourceTries >= this.sourceMaxTries) { return; }
                this.sourceTimer = setTimeout(async () => {
                    // กำลังคิดยอดใหม่หรือกำลังส่งอยู่ ไม่แทรก
                    if (!this.loading && !this.submitting) {
                        this.sourceTries++;
                        const before = this.grand();
                        await this.requote(false, true);
                        if (!this.sourceWaiting() && !this.loading) {
                            const gone = this.goneItem();
                            if (gone) { window.tpShop.notify(gone.name + ' หมดแล้วที่ร้านต้นทาง', 'error'); }
                            else if (Math.abs(this.grand() - before) > 0.004) { window.tpShop.notify('ราคาล่าสุดจากร้านต้นทางเปลี่ยน ยอดใหม่ ' + this.money(this.grand()), 'info'); }
                            else { window.tpShop.notify('ร้านต้นทางยังมีของ สั่งซื้อได้เลย', 'success'); }
                        }
                    }
                    this.watchSource();
                }, now ? 0 : 4000);
            },

            walletShort() { return this.payment === 'wallet' && Number(cfg.walletBalance) + 0.0001 < this.grand(); },

            blockReason() {
                if (cfg.hasPhysical && !this.addressId && this.delivery !== 'pickup') { return 'กรุณาเลือกหรือเพิ่มที่อยู่จัดส่ง'; }
                if (!this.payment) { return 'กรุณาเลือกวิธีชำระเงิน'; }
                if (this.delivery === 'express' && !this.expressAvailable()) { return 'ส่งของด่วนไม่ได้ กรุณาเลือกส่งพัสดุ'; }
                if (this.delivery === 'pickup' && !this.pickupAvailable()) { return 'รับที่ร้านไม่ได้ กรุณาเลือกวิธีจัดส่งอื่น'; }
                if (this.payment === 'cod' && !this.cashAvailable()) { return 'ร้านนี้ไม่รับเงินสดตอนรับของ กรุณาเลือกวิธีชำระอื่น'; }
                if (this.payment === 'promptpay' && !cfg.promptpayEnabled) { return 'พร้อมเพย์ยังไม่เปิดให้บริการ'; }
                if (this.payment === 'tpix' && !cfg.tpixEnabled) { return 'ยังชำระด้วยเหรียญ TPIX ไม่ได้ในขณะนี้'; }
                const gone = this.goneItem();
                if (gone) { return gone.name + ': ' + (gone.unavailable_reason || 'สั่งซื้อไม่ได้แล้ว') + ' กรุณากลับไปแก้ที่ตะกร้า'; }
                if (this.walletShort()) { return 'ยอดเงินในกระเป๋าไม่พอ กรุณาเติมเงินหรือเลือกวิธีอื่น'; }
                return this.sourceText();
            },
            canSubmit() { return !this.loading && this.blockReason() === ''; },
            submitLabel() {
                if (this.payment === 'wallet') { return 'ชำระ ' + this.money(this.grand()) + ' ด้วยกระเป๋าเงิน'; }
                if (this.payment === 'cod') { return 'ยืนยัน จ่ายเงินสด ' + this.money(this.grand()) + ' ที่ร้าน'; }
                if (this.payment === 'promptpay') { return 'ยืนยันและรับ QR พร้อมเพย์'; }
                if (this.payment === 'tpix') { return 'ยืนยันและรับยอดเหรียญ TPIX'; }
                return 'ยืนยันคำสั่งซื้อ';
            },
            // ยอด TPIX โดยประมาณของยอดรวม (ปัดขึ้น 4 ตำแหน่ง เหมือนเซิร์ฟเวอร์ · ยอดจริงมีเลขท้ายยืนยันอัตโนมัติ)
            tpixEstimate() {
                const rate = Number(cfg.tpixRate || 0);
                if (!rate) { return ''; }
                const t = Math.ceil(this.grand() / rate * 10000) / 10000;
                return '≈ ' + t.toLocaleString('th-TH', { maximumFractionDigits: t >= 100 ? 2 : 4 }) + ' TPIX';
            },

            setAddress(id) { this.addressId = id; this.requote(); },
            setDelivery(m) {
                if (m === 'express') {
                    if (this.legacyPayment()) { window.tpShop.notify('ส่งของด่วนใช้ได้เมื่อชำระด้วยกระเป๋าเงิน พร้อมเพย์ หรือ TPIX', 'info'); return; }
                    if (!this.expressAvailable()) {
                        const reasons = this.expressReasons();
                        if (this.addressId && !this.hasPin(this.addressId)) { this.openPin(this.addressId); }
                        window.tpShop.notify(reasons[0] || 'ส่งของด่วนไม่ได้', 'info');
                        return;
                    }
                }
                if (m === 'pickup') {
                    if (this.legacyPayment()) { window.tpShop.notify('รับที่ร้านใช้ได้เมื่อชำระด้วยกระเป๋าเงิน พร้อมเพย์ หรือ TPIX', 'info'); return; }
                    if (!this.pickupAvailable()) {
                        window.tpShop.notify(this.pickupReasons()[0] || 'รับที่ร้านไม่ได้', 'info');
                        return;
                    }
                }
                this.delivery = m;
                this.dropCash();
                this.requote();
            },
            // 💵 เงินสดที่ร้าน: เฉพาะรับที่ร้าน และทุกร้านในตะกร้าเปิดรับ
            cashAvailable() { return this.delivery === 'pickup' && !!(this.quote && this.quote.summary && this.quote.summary.cod_available); },
            dropCash() { if (this.payment === 'cod' && this.delivery !== 'pickup') { this.payment = 'wallet'; } },
            setPayment(p) {
                if (p === 'cod' && !this.cashAvailable()) { return; }
                if (p === 'promptpay' && !cfg.promptpayEnabled) { return; }
                if (p === 'tpix' && !cfg.tpixEnabled) { return; }
                this.payment = p;
                if (LEGACY.includes(p)) {
                    const changed = this.delivery !== 'parcel' || this.couponApplied !== '';
                    this.delivery = 'parcel';
                    this.couponApplied = '';
                    if (changed) { this.requote(); }
                }
            },
            applyCoupon() {
                const code = (this.couponInput || '').trim().toUpperCase();
                if (!code) { window.tpShop.notify('กรุณากรอกโค้ดคูปอง', 'info'); return; }
                this.couponApplied = code;
                this.requote(true);
            },
            removeCoupon() { this.couponApplied = ''; this.couponInput = ''; this.requote(); },

            // quiet = ถามสถานะเบื้องหลัง ไม่ขึ้น "กำลังคำนวณยอด" และไม่แจ้งเตือนเมื่อเน็ตสะดุด (รอบหน้าถามใหม่เอง)
            async requote(fromCoupon, quiet) {
                const mySeq = ++this.seq;
                if (!quiet) { this.loading = true; }
                try {
                    const params = new URLSearchParams();
                    if (this.addressId) { params.set('address_id', this.addressId); }
                    params.set('delivery_method', this.delivery);
                    if (this.couponApplied) { params.set('coupon_code', this.couponApplied); }
                    const res = await fetch(cfg.quoteUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const data = await res.json().catch(() => null);
                    if (mySeq !== this.seq) { return; }
                    if (!res.ok || !data || !data.success) {
                        if (!quiet) { window.tpShop.notify((data && data.message) || 'คำนวณยอดไม่สำเร็จ กรุณาลองใหม่', 'error'); }
                        return;
                    }
                    this.quote = data.data;
                    if (!quiet) { this.watchSource(); }
                    if (this.quote.coupon_error && this.couponApplied) {
                        if (fromCoupon) { window.tpShop.notify(this.quote.coupon_error.message, 'error'); }
                        this.couponApplied = '';
                    } else if (fromCoupon && this.quote.coupon) {
                        window.tpShop.notify('ใช้คูปองเรียบร้อย', 'success');
                    }
                    // ส่งของด่วนใช้ไม่ได้แล้ว (เช่นเปลี่ยนที่อยู่) → กลับไปส่งพัสดุ
                    if (this.delivery === 'express' && !this.expressAvailable()) {
                        this.delivery = 'parcel';
                        window.tpShop.notify('ที่อยู่นี้ส่งของด่วนไม่ได้ เปลี่ยนเป็นส่งพัสดุให้แล้ว', 'info');
                        this.requote();
                    } else if (this.delivery === 'pickup' && !this.pickupAvailable()) {
                        // 🏪 ร้านปิดรับที่ร้านระหว่างเปิดหน้านี้ → กลับไปส่งพัสดุ
                        this.delivery = 'parcel';
                        this.dropCash();
                        window.tpShop.notify('ร้านไม่เปิดให้รับที่ร้านแล้ว เปลี่ยนเป็นส่งพัสดุให้แล้ว', 'info');
                        this.requote();
                    }
                } catch (e) {
                    if (mySeq === this.seq && !quiet) { window.tpShop.notify('เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่', 'error'); }
                } finally {
                    if (mySeq === this.seq) { this.loading = false; }
                }
            },

            submit(e) {
                if (this.submitting) { e.preventDefault(); return; }
                const reason = this.blockReason();
                if (reason || this.loading) {
                    e.preventDefault();
                    window.tpShop.notify(reason || 'กำลังคำนวณยอด กรุณารอสักครู่', 'error');
                    return;
                }
                this.submitting = true;
            },

            // ── ปักหมุด ──
            openPin(id) {
                const a = this.addresses.find(x => x.id === id);
                if (!a) { return; }
                this.pin = { open: true, addressId: id, lat: a.lat, lng: a.lng, locating: false, saving: false, error: '' };
                this.$nextTick(() => setTimeout(() => this.drawMap(), 60));
            },
            closePin() { this.pin.open = false; },
            drawMap() {
                if (!window.tpMap || !window.tpMap.ready()) { this.pin.error = 'โหลดแผนที่ไม่สำเร็จ กรุณารีเฟรชหน้า'; return; }
                const lat = this.pin.lat || BKK[0];
                const lng = this.pin.lng || BKK[1];
                if (!this.map) {
                    this.map = window.tpMap.create(document.getElementById('co-pin-map'), lat, lng, this.pin.lat ? 17 : 12);
                    this.marker = window.tpMap.pin(this.map, lat, lng, 'home', true);
                    this.marker.on('dragend', () => { const p = this.marker.getLatLng(); this.pin.lat = p.lat; this.pin.lng = p.lng; });
                    this.map.on('click', (ev) => { this.marker.setLatLng(ev.latlng); this.pin.lat = ev.latlng.lat; this.pin.lng = ev.latlng.lng; });
                } else {
                    this.map.setView([lat, lng], this.pin.lat ? 17 : 12);
                    this.marker.setLatLng([lat, lng]);
                }
                this.map.invalidateSize();
                if (!this.pin.lat) { this.locate(); }
            },
            locate() {
                if (!navigator.geolocation) { this.pin.error = 'อุปกรณ์นี้ไม่รองรับการหาตำแหน่ง กรุณาลากหมุดเอง'; return; }
                this.pin.locating = true;
                this.pin.error = '';
                navigator.geolocation.getCurrentPosition((pos) => {
                    this.pin.locating = false;
                    this.pin.lat = pos.coords.latitude;
                    this.pin.lng = pos.coords.longitude;
                    if (this.map) { this.map.setView([this.pin.lat, this.pin.lng], 17); this.marker.setLatLng([this.pin.lat, this.pin.lng]); }
                }, () => {
                    this.pin.locating = false;
                    this.pin.error = 'หาตำแหน่งไม่ได้ (ไม่ได้อนุญาตหรือสัญญาณอ่อน) กรุณาลากหมุดไปยังจุดส่งของ';
                }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 });
            },
            async savePin() {
                if (!this.pin.lat || this.pin.saving) { return; }
                this.pin.saving = true;
                this.pin.error = '';
                try {
                    const res = await fetch(cfg.pinUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.tpShop.csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ address_id: this.pin.addressId, latitude: this.pin.lat, longitude: this.pin.lng })
                    });
                    const data = await res.json().catch(() => null);
                    if (!res.ok || !data || !data.success) {
                        this.pin.error = (data && data.message) || 'บันทึกหมุดไม่สำเร็จ กรุณาลองใหม่';
                        return;
                    }
                    const a = this.addresses.find(x => x.id === this.pin.addressId);
                    if (a) { a.has_location = true; a.lat = data.data.latitude; a.lng = data.data.longitude; }
                    this.pin.open = false;
                    window.tpShop.notify(data.message || 'บันทึกตำแหน่งเรียบร้อยแล้ว', 'success');
                    this.addressId = this.pin.addressId;
                    this.requote();
                } catch (e) {
                    this.pin.error = 'เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่';
                } finally {
                    this.pin.saving = false;
                }
            }
        };
    }
</script>
@endpush
