@extends('layouts.seller-v4')

@section('title', 'คำสั่งซื้อ #' . $order->order_number)

@push('styles')
    @include('seller.partials.v4-styles')
@endpush

@php
    use App\Services\Shop\ShopPresenter;
    use App\Support\Seller\SellerUi;

    $ship = ShopPresenter::shipping($order);
    $statusColor = SellerUi::orderStatusColor($order->status);
    $isRider = $order->isRiderDelivery();
    $express = app(\App\Services\Shop\ExpressDeliveryService::class)->forSeller($order);
    $actions = $allowedActions ?? [];
    $orderCases = $orderCases ?? collect();
    $riderStatus = $riderSummary['status'] ?? null;
    // ขนาดของ + โบนัสร้าน (2026-12-16)
    $boost = $isRider && (in_array('request_rider', $actions, true) || in_array('boost_rider', $actions, true))
        ? app(\App\Services\Shop\SellerOrderService::class)->riderBoostOptions($order)
        : null;
@endphp

@section('content')
<div class="sv4-page">

    <x-seller-v4.header :title="'คำสั่งซื้อ #' . $order->order_number"
                        :subtitle="'สั่งเมื่อ ' . $order->created_at->format('d/m/Y H:i') . ' · ' . $paymentMethodLabel"
                        icon="🧾" :back="route('seller.orders.index')">
        <span class="sv4-pill" style="{{ SellerUi::pill($statusColor) }} font-size:12px; padding:7px 12px;" data-tour="shop.order.status-pill">{{ $order->status_label }}</span>
        <a href="{{ route('seller.orders.tracking', $order->id) }}" class="tp-btn tp-btn-sm" data-tour="shop.order.tracking">📍 การจัดส่ง & แชท</a>
        <a href="{{ route('seller.orders.print', $order) }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm" data-tour="shop.order.print">🖨️ พิมพ์ใบส่งของ</a>
    </x-seller-v4.header>

    <x-seller-v4.errors />

{{-- 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (2026-12-20) — ไม่ใช่ผู้ร่วมห้อง/ออเดอร์ไม่มีห้อง = ไม่แสดง --}}
@include('order-chat._widget', ['chatType' => 'shop', 'chatOrderId' => $order->id])


    {{-- ⚖️ ร้านปฏิเสธ/ไม่กดรับออเดอร์ที่จ่ายแล้ว → สถานะเรื่อง + ลิงก์ไปเขียนเหตุผล (2026-12-23) --}}
    @foreach($orderCases as $orderCase)
        <div @if($loop->first) data-tour="shop.order.case" @endif class="sv4-note" style="--c:{{ $orderCase->canGiveReason() ? SellerUi::WARN : ($orderCase->penalty_stars ? SellerUi::BAD : SellerUi::INFO) }};">
            <b>{{ $orderCase->kindLabel() }} · {{ $orderCase->statusLabel() }}</b> — {{ $orderCase->sellerMessage() }}
            <a class="sv4-link" href="{{ route('seller.order-cases.index') }}#case-{{ $orderCase->id }}">{{ $orderCase->canGiveReason() ? 'เขียนเหตุผล' : 'ดูรายละเอียด' }}</a>
        </div>
    @endforeach

    <div style="display:flex; flex-wrap:wrap; gap:18px; align-items:flex-start;">

        {{-- ── คอลัมน์ซ้าย: สินค้า + การจัดการ ───────────────── --}}
        <div style="display:flex; flex-direction:column; gap:18px; min-width:0; flex:2 1 460px;">

            {{-- ปุ่มจัดการออเดอร์ (แสดงเฉพาะปุ่มที่ทำได้จริงตามสถานะ — ตรวจซ้ำฝั่งเซิร์ฟเวอร์) --}}
            @if(! empty($actions))
                <div class="tp-card" style="padding:20px;" data-tour="shop.order.actions">
                    <div class="sv4-h2">⚡ จัดการคำสั่งซื้อ</div>
                    @if($express)
                        <div class="sv4-sub">📦 {{ $express['name'] }}: เตรียมของ → กด "ของพร้อมส่ง" → ผู้ซื้อเรียกคนส่งเอง → คนส่งมาถึงให้กรอกรหัสรับของ 6 หลัก → เงินเข้ากระเป๋าร้านเมื่อผู้ซื้อได้ของ</div>
                    @elseif($order->isStorePickup())
                        <div class="sv4-sub">🏪 ลูกค้ามารับที่ร้าน: เตรียมของ → กด "พร้อมให้รับ" → ลูกค้ามาถึงให้กรอกรหัสรับของ 6 หลักจากแอปของลูกค้า → {{ $order->isCashAtShop() ? 'รับเงินสด ฿'.number_format((float) $order->total_amount, 2).' จากลูกค้าก่อนให้ของ (ลูกค้าไม่มารับ ให้กดยกเลิกคำสั่งซื้อ สต็อกจะคืนให้)' : 'เงินเข้ากระเป๋าร้านทันที' }}</div>
                    @else
                        <div class="sv4-sub">ทำตามขั้นตอน: ยืนยันรับออเดอร์ → {{ $isRider ? 'เรียกไรเดอร์มารับของ' : 'กรอกเลขพัสดุ' }} → ส่งถึงลูกค้า</div>
                    @endif

                    <div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:14px;">
                        @if(in_array('confirm', $actions, true))
                            <form action="{{ route('seller.orders.action', $order->id) }}" method="POST"
                                  x-data="{ busy: false }" @submit="busy = true">
                                @csrf
                                <input type="hidden" name="action" value="confirm">
                                <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy" data-tour="shop.order.confirm">✅ ยืนยันรับคำสั่งซื้อ</button>
                            </form>
                        @endif

                        @if(in_array('request_rider', $actions, true))
                            <x-seller-v4.confirm-form :action="route('seller.orders.action', $order->id)"
                                                      title="เรียกไรเดอร์ตอนนี้?"
                                                      message="ระบบจะแจ้งไรเดอร์ที่อยู่ใกล้ร้านให้มารับสินค้าที่จุดรับของ กรุณาเตรียมสินค้าให้พร้อมก่อนกด"
                                                      confirm-label="🛵 เรียกไรเดอร์" data-tour="shop.order.call-rider">
                                <input type="hidden" name="action" value="request_rider">
                                @if($boost)
                                    @include('seller.orders.partials.rider-boost-fields', ['boost' => $boost])
                                @endif
                                @include('seller.orders.partials.rider-pick-fields', ['order' => $order])
                                <button type="submit" class="tp-btn sv4-btn-ok">🛵 เรียกไรเดอร์มารับของ</button>
                            </x-seller-v4.confirm-form>
                        @endif

                        @if(in_array('deliver', $actions, true))
                            <x-seller-v4.confirm-form :action="route('seller.orders.action', $order->id)"
                                                      title="ยืนยันว่าลูกค้าได้รับสินค้าแล้ว?"
                                                      message="หลังยืนยัน ระบบจะเริ่มนับวันปล่อยรายได้เข้ากระเป๋าของร้าน"
                                                      confirm-label="📦 ยืนยันส่งถึง">
                                <input type="hidden" name="action" value="deliver">
                                <button type="submit" class="tp-btn" data-tour="shop.order.deliver">📦 ยืนยันส่งถึงแล้ว</button>
                            </x-seller-v4.confirm-form>
                        @endif

                        @if(in_array('pickup_ready', $actions, true))
                            <form action="{{ route('seller.orders.action', $order->id) }}" method="POST"
                                  x-data="{ busy: false }" @submit="busy = true">
                                @csrf
                                <input type="hidden" name="action" value="pickup_ready">
                                <button type="submit" class="tp-btn sv4-btn-ok" :disabled="busy" data-tour="shop.order.pickup-ready">{{ $express ? '📦 ของพร้อมส่ง' : '🏪 แจ้งลูกค้าว่าพร้อมให้รับแล้ว' }}</button>
                            </form>
                        @endif
                    </div>

                    @if(in_array('pickup_complete', $actions, true))
                        <hr class="sv4-divider" style="margin:18px 0;">
                        <form action="{{ route('seller.orders.action', $order->id) }}" method="POST"
                              x-data="{ busy: false }" @submit="busy = true" style="display:flex; flex-direction:column; gap:10px;" data-tour="shop.order.pickup-code">
                            @csrf
                            <input type="hidden" name="action" value="pickup_complete">
                            <label for="pickup_code" class="sv4-label" style="margin:0;">{{ $express ? '🔑 คนส่งหรือผู้ซื้อมาถึงแล้ว กรอกรหัสรับของ 6 หลักที่เขายื่นให้' : '🔑 ลูกค้ามาถึงแล้ว — กรอกรหัสรับของ 6 หลักจากแอปของลูกค้า' }}</label>
                            <input type="text" name="code" id="pickup_code" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                                   autocomplete="off" class="tp-input tp-num" style="max-width:200px; letter-spacing:4px; font-size:20px;" placeholder="000000">
                            @error('code')<div class="sv4-err">{{ $message }}</div>@enderror
                            @if($express)
                                <div class="sv4-hint">รหัสถูกแล้วค่อยส่งของให้ · เงินเข้ากระเป๋าร้านเมื่อผู้ซื้อยืนยันว่าได้ของ หรือครบ {{ app(\App\Services\SellerPayoutService::class)->expressConfirmHours() }} ชั่วโมงหลังส่งถึง · กรอกผิด 5 ครั้งระบบล็อก 10 นาที</div>
                            @else
                                <div class="sv4-hint">รหัสถูก = ส่งมอบสำเร็จ คำสั่งซื้อจบ {{ $order->isCashAtShop() ? 'รับเงินสดให้ครบก่อนกรอกรหัส' : 'และเงินเข้ากระเป๋าร้านทันที' }} · กรอกผิด 5 ครั้งระบบล็อก 10 นาที</div>
                            @endif
                            <div>
                                <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy">
                                    <span x-show="!busy">✅ ยืนยันส่งมอบที่ร้าน</span>
                                    <span x-show="busy" x-cloak>กำลังตรวจรหัส…</span>
                                </button>
                            </div>
                        </form>
                    @endif

                    @if(in_array('ship', $actions, true))
                        <hr class="sv4-divider" style="margin:18px 0;">
                        <form action="{{ route('seller.orders.action', $order->id) }}" method="POST"
                              x-data="{ busy: false }" @submit="busy = true" style="display:flex; flex-direction:column; gap:14px;" data-tour="shop.order.ship-form">
                            @csrf
                            <input type="hidden" name="action" value="ship">
                            <div class="sv4-h2" style="font-size:14px;">🚚 กรอกเลขพัสดุและเปลี่ยนเป็น "จัดส่งแล้ว"</div>
                            <div class="sv4-grid">
                                <div>
                                    <label for="shipping_provider_id" class="sv4-label">บริษัทขนส่ง <span class="req">*</span></label>
                                    <select name="shipping_provider_id" id="shipping_provider_id" required class="tp-input">
                                        <option value="">— เลือกบริษัทขนส่ง —</option>
                                        @foreach($shippingProviders as $provider)
                                            <option value="{{ $provider->id }}" @selected(old('shipping_provider_id') == $provider->id)>{{ $provider->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('shipping_provider_id')<div class="sv4-err">{{ $message }}</div>@enderror
                                </div>
                                <div>
                                    <label for="tracking_number" class="sv4-label">เลขพัสดุ <span class="req">*</span></label>
                                    <input type="text" name="tracking_number" id="tracking_number" required maxlength="100"
                                           value="{{ old('tracking_number') }}" class="tp-input tp-num" placeholder="เช่น TH1234567890" autocomplete="off">
                                    @error('tracking_number')<div class="sv4-err">{{ $message }}</div>@enderror
                                </div>
                                <div>
                                    <label for="estimated_delivery_at" class="sv4-label">วันที่คาดว่าจะถึง</label>
                                    <input type="date" name="estimated_delivery_at" id="estimated_delivery_at" min="{{ now()->toDateString() }}"
                                           value="{{ old('estimated_delivery_at') }}" class="tp-input">
                                    @error('estimated_delivery_at')<div class="sv4-err">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div>
                                <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy">
                                    <span x-show="!busy">💾 บันทึกเลขพัสดุ</span>
                                    <span x-show="busy" x-cloak>กำลังบันทึก…</span>
                                </button>
                            </div>
                        </form>
                    @endif

                    @if(in_array('cancel', $actions, true))
                        <hr class="sv4-divider" style="margin:18px 0;">
                        <x-seller-v4.confirm-form :action="route('seller.orders.action', $order->id)"
                                                  title="ยกเลิกคำสั่งซื้อนี้?"
                                                  message="ถ้าลูกค้าชำระเงินแล้ว ระบบจะคืนเงินให้ลูกค้าทันที และคืนสต็อกสินค้า การยกเลิกย้อนกลับไม่ได้"
                                                  confirm-label="ยกเลิกคำสั่งซื้อ" danger data-tour="shop.order.cancel"
                                                  style="display:flex; flex-direction:column; gap:10px;">
                            <input type="hidden" name="action" value="cancel">
                            <div class="sv4-h2">ปฏิเสธ/ยกเลิกคำสั่งซื้อ</div>
                            @if($order->isPaid())
                                <div class="sv4-note" style="--c:{{ SellerUi::WARN }};">⚠️ {{ \App\Support\Shop\ShopDeclineReasons::PAID_WARNING }}</div>
                            @endif
                            @include('seller.orders.partials.decline-reason-fields', ['fieldId' => 'cancel-reason'])
                            <div><button type="submit" class="tp-btn sv4-btn-danger">✕ ยกเลิกคำสั่งซื้อ</button></div>
                        </x-seller-v4.confirm-form>
                    @endif
                </div>
            @elseif(! in_array($order->status, ['cancelled', 'refunded', 'completed', 'delivered', 'shipped'], true) && $order->payment_status !== 'paid' && ! $order->isCod())
                <div class="sv4-note" style="--c:{{ SellerUi::WARN }};" data-tour="shop.order.unpaid">
                    ⏳ คำสั่งซื้อนี้ยังไม่ได้ชำระเงิน — รอลูกค้าชำระก่อน จึงเตรียมและจัดส่งสินค้าได้
                </div>
            @endif

            <x-rider.return-confirm :order="$order" :action="route('seller.orders.rider-return', $order->id)" />

            {{-- 📦 ส่งของด่วน: ผู้ซื้อเรียกคนส่งเอง ร้านดูได้ว่าใครจะมารับ --}}
            @if($express && ! in_array($express['stage'], ['cancelled', 'awaiting_payment'], true))
                <div class="tp-card" style="padding:20px;" data-tour="shop.order.express">
                    <div class="sv4-h2">📦 {{ $express['name'] }}</div>
                    <div class="sv4-sub" style="margin-top:6px;">{{ $express['stage_text'] }}</div>
                    @if($express['courier'])
                        <div class="sv4-well" style="margin-top:12px; display:flex; align-items:center; gap:12px;">
                            @if($express['courier']['photo'])<img src="{{ $express['courier']['photo'] }}" alt="" loading="lazy" style="width:44px; height:44px; border-radius:50%; object-fit:cover;">@else<span style="font-size:24px;">🛵</span>@endif
                            <div style="min-width:0;">
                                <div style="font-weight:800; overflow-wrap:anywhere;">{{ $express['courier']['name'] }}</div>
                                <div style="font-size:12px; color:var(--ink2);">คนส่งที่ผู้ซื้อเรียกมา ขอรหัสรับของก่อนส่งของให้</div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            {{-- ส่งด้วยไรเดอร์ (ออเดอร์จากเครื่อง POS) --}}
            @if($riderSummary)
                <div class="tp-card" style="padding:20px;" data-tour="shop.order.rider">
                    <div class="sv4-row" style="flex-wrap:wrap;">
                        <div class="sv4-h2">🛵 ส่งด้วยไรเดอร์</div>
                        <span class="sv4-pill" style="{{ SellerUi::pill(SellerUi::riderStatusColor($riderStatus)) }}">{{ $riderSummary['status_label'] ?? '-' }}</span>
                    </div>
                    @if($riderStatus === 'not_requested')
                        <div class="sv4-sub" style="margin-top:8px;">เตรียมสินค้าให้พร้อม แล้วกด "เรียกไรเดอร์มารับของ" ด้านบน ระบบจะหาไรเดอร์ใกล้ร้านให้อัตโนมัติ</div>
                    @endif
                    @if(! empty($riderSummary['job_number']))
                        <div class="sv4-kv" style="margin-top:10px;"><span>เลขงาน</span><span class="tp-num">{{ $riderSummary['job_number'] }}</span></div>
                    @endif
                    {{-- ขนาดของ + โบนัสร้าน (2026-12-16): ยังไม่มีไรเดอร์รับ → ร้านเพิ่มโบนัสได้ ระบบแจ้งไรเดอร์ใหม่ทันที --}}
                    @if($boost && in_array('boost_rider', $actions, true))
                        <div class="sv4-well" style="margin-top:12px;">
                            <div style="font-weight:800; margin-bottom:6px;">⏳ ยังไม่มีไรเดอร์รับงาน?</div>
                            <div style="font-size:12px; color:var(--ink2); margin-bottom:10px;">
                                ของชิ้นใหญ่/หนัก หรือรอนาน ลองเพิ่มโบนัส ระบบจะแจ้งไรเดอร์ใกล้ร้านอีกรอบด้วยรายได้ใหม่
                                @if(($boost['bonus_raise_count'] ?? 0) > 0) · เพิ่มไปแล้ว {{ $boost['bonus_raise_count'] }} ครั้ง @endif
                            </div>
                            <x-seller-v4.confirm-form :action="route('seller.orders.action', $order->id)"
                                                      title="เพิ่มโบนัสไรเดอร์?"
                                                      message="โบนัสจะหักจากรายได้ร้านของออเดอร์นี้ตอนแบ่งเงิน และระบบจะแจ้งไรเดอร์ใกล้ร้านอีกรอบ"
                                                      confirm-label="💰 เพิ่มโบนัส">
                                <input type="hidden" name="action" value="boost_rider">
                                @include('seller.orders.partials.rider-boost-fields', ['boost' => $boost])
                                <button type="submit" class="tp-btn sv4-btn-ok" @disabled(! $boost['can_boost'])>💰 เพิ่มโบนัส / อัปเดตขนาดของ</button>
                            </x-seller-v4.confirm-form>
                        </div>
                    @endif
                    @if(! empty($riderSummary['rider']))
                        <div class="sv4-well" style="margin-top:10px; display:flex; align-items:center; gap:12px;">
                            <span class="tp-tile" style="width:42px; height:42px; border-radius:13px; font-size:20px;">🛵</span>
                            <div style="min-width:0; flex:1;">
                                <div style="font-weight:800;">{{ $riderSummary['rider']['name'] ?? 'ไรเดอร์' }}</div>
                                <div style="font-size:12px; color:var(--ink2);">
                                    {{ $riderSummary['rider']['vehicle_type'] ?? '' }}
                                    @if(! empty($riderSummary['rider']['vehicle_plate'])) · ทะเบียน {{ $riderSummary['rider']['vehicle_plate'] }} @endif
                                </div>
                            </div>
                            @if(! empty($riderSummary['rider']['phone']))
                                <a href="tel:{{ $riderSummary['rider']['phone'] }}" class="tp-btn tp-btn-sm">📞 โทร</a>
                            @endif
                        </div>
                    @endif
                    @if(! empty($riderSummary['rider']['delivery_stats']))
                        <div x-data="{ s: @js($riderSummary['rider']['delivery_stats']) }"><x-rider.delivery-stats expr="s" full /></div>
                    @endif
                    @if(! empty($riderSummary['tracking_url']))
                        <a href="{{ $riderSummary['tracking_url'] }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm" style="margin-top:12px;">🗺️ ติดตามไรเดอร์แบบสด</a>
                    @endif
                    @if(! empty($riderSummary['delivered_at']))
                        <div class="sv4-kv" style="margin-top:8px;"><span>ส่งถึงเมื่อ</span><span>{{ \Illuminate\Support\Carbon::parse($riderSummary['delivered_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</span></div>
                    @endif
                </div>
            @endif

            {{-- รายการสินค้าของร้าน --}}
            <div class="tp-card" style="padding:20px;" data-tour="shop.order.items">
                <div class="sv4-h2">📦 รายการสินค้าของร้านคุณ</div>
                <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    @foreach($sellerItems as $item)
                        @php
                            $itemImage = ShopPresenter::imageUrl($item->product_image ?: $item->product?->main_image_url);
                        @endphp
                        <div class="sv4-well" style="display:flex; gap:13px; align-items:center;">
                            @if($itemImage)
                                <img src="{{ $itemImage }}" alt="รูปสินค้า {{ $item->product_name }}" class="sv4-thumb" style="width:60px; height:60px;" loading="lazy">
                            @else
                                <span class="sv4-thumb" style="width:60px; height:60px;">📦</span>
                            @endif
                            <div style="flex:1; min-width:0;">
                                <div style="font-weight:800; overflow-wrap:anywhere;">{{ $item->product_name }}</div>
                                @if($itemVariant = ShopPresenter::variantLabel($item))
                                    <div style="font-size:12.5px; font-weight:700; color:var(--deep1);">ตัวเลือก: {{ $itemVariant }}</div>
                                @endif
                                @if($item->product_sku)
                                    <div style="font-size:11px; color:var(--ink2);">SKU: {{ $item->product_sku }}</div>
                                @endif
                                <div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:5px; font-size:12.5px; color:var(--ink2);">
                                    <span class="tp-num">฿{{ number_format((float) $item->unit_price, 2) }} × {{ $item->quantity }}</span>
                                    <span class="sv4-pill" style="{{ SellerUi::pill(SellerUi::orderStatusColor($item->status)) }}">{{ SellerUi::itemStatusLabel($item->status) }}</span>
                                </div>
                            </div>
                            <div class="tp-num" style="font-weight:800; white-space:nowrap;">฿{{ number_format((float) $item->total, 2) }}</div>
                        </div>
                    @endforeach
                </div>

                <div class="sv4-well" style="margin-top:16px;" data-tour="shop.order.earning">
                    @if($payout)
                        {{-- 💰 ยอดเดียวกับที่แอปแสดงและที่เข้ากระเป๋าจริง (OrderDistributionService::sellerPayoutFor) — ทุกบรรทัดบวกลบลงตัว --}}
                        @php
                            $payoutRows = array_filter([
                                'ค่า GP แพลตฟอร์ม' => -$payout['platform_fee'],
                                'ภาษีมูลค่าเพิ่ม (VAT)' => -$payout['vat_amount'],
                                'ค่าแนะนำ' => -$payout['referral_amount'],
                                'ค่าส่งพัสดุที่ร้านได้รับ' => $payout['shipping_income'],
                                'ส่วนลดคูปองของร้าน' => -$payout['store_discount_deduction'],
                                'ค่าส่งที่ร้านออกแทนลูกค้า' => -$payout['delivery_subsidy'],
                                'คูปองค่าส่งของร้าน' => -$payout['store_shipping_discount'],
                                'โบนัสที่ร้านเติมให้ไรเดอร์' => -$payout['rider_bonus'],
                            ], fn ($amount) => abs((float) $amount) >= 0.005);
                            // ส่วนต่างที่เหลือ (เช่น หักหนี้ค้างตอนโอน) → แสดงเป็นบรรทัดเดียวให้ยอดลงตัว
                            $payoutOther = round((float) $payout['net_payout'] - (float) $payout['items_gross'] - array_sum($payoutRows), 2);
                            if (abs($payoutOther) >= 0.01) {
                                $payoutRows['รายการหักอื่น (เช่น หนี้ค้าง)'] = $payoutOther;
                            }
                        @endphp
                        <div class="sv4-kv"><span>ยอดขายของร้าน</span><span class="tp-num">฿{{ number_format($payout['items_gross'], 2) }}</span></div>
                        @foreach($payoutRows as $payoutLabel => $payoutAmount)
                            <div class="sv4-kv"><span>{{ $payoutLabel }}</span>
                                <span class="tp-num" style="color:{{ $payoutAmount < 0 ? SellerUi::BAD : SellerUi::OK }};">{{ $payoutAmount < 0 ? '−' : '+' }}฿{{ number_format(abs($payoutAmount), 2) }}</span>
                            </div>
                        @endforeach
                        <hr class="sv4-divider" style="margin:6px 0;">
                        <div class="sv4-kv" style="font-size:15px;"><span style="color:var(--ink); font-weight:800;">{{ $payout['final'] ? 'ร้านได้รับจริง' : 'ร้านจะได้รับ (ประมาณการ)' }}</span>
                            <span class="tp-num" style="color:{{ SellerUi::OK }}; font-size:18px;">฿{{ number_format($payout['net_payout'], 2) }}</span>
                        </div>
                    @elseif(in_array($order->status, ['cancelled', 'refunded'], true))
                        <div class="sv4-kv"><span>ยอดขายของร้าน</span><span class="tp-num">฿{{ number_format($sellerTotal, 2) }}</span></div>
                        <hr class="sv4-divider" style="margin:6px 0;">
                        <div class="sv4-kv" style="font-size:15px;"><span style="color:var(--ink); font-weight:800;">ร้านไม่ได้รับเงินจากออเดอร์นี้</span><span class="tp-num">—</span></div>
                    @else
                        <div class="sv4-kv"><span>ยอดขายของร้าน</span><span class="tp-num">฿{{ number_format($sellerTotal, 2) }}</span></div>
                        <div class="sv4-kv"><span>ค่า GP แพลตฟอร์ม</span><span class="tp-num">{{ $sellerCommission > 0 ? '−฿' . number_format($sellerCommission, 2) : 'ฟรี ฿0.00' }}</span></div>
                        <hr class="sv4-divider" style="margin:6px 0;">
                        <div class="sv4-kv" style="font-size:15px;"><span style="color:var(--ink); font-weight:800;">ค่าสินค้าหลังหักค่าธรรมเนียม</span>
                            <span class="tp-num" style="color:{{ SellerUi::OK }}; font-size:18px;">฿{{ number_format($sellerEarning, 2) }}</span>
                        </div>
                    @endif
                    @if($order->isCashAtShop() && ! in_array($order->status, ['cancelled', 'refunded'], true))
                        <div class="sv4-hint">บิลนี้ร้านรับเงินสดจากลูกค้าเอง เงินไม่ผ่านกระเป๋าเงินในระบบ</div>
                    @elseif(! in_array($order->status, ['cancelled', 'refunded'], true))
                        <div class="sv4-hint">{{ $order->isRiderDelivery() || $order->isStorePickup() ? 'เงินเข้ากระเป๋าทันทีเมื่อส่งมอบสินค้าให้ลูกค้าแล้ว' : 'เงินเข้ากระเป๋าหลังลูกค้าได้รับสินค้าและครบระยะพักเงิน' }} ดูได้ที่ <a href="{{ route('seller.wallet.index') }}" class="sv4-link">กระเป๋าเงิน</a></div>
                    @endif
                </div>
            </div>

            {{-- ข้อมูลพัสดุ --}}
            @if($order->tracking_number)
                <div class="tp-card" style="padding:20px;">
                    <div class="sv4-h2">🚚 ข้อมูลการจัดส่ง</div>
                    <div style="margin-top:10px;">
                        <div class="sv4-kv"><span>บริษัทขนส่ง</span><span>{{ $order->shipping_provider ?: '-' }}</span></div>
                        <div class="sv4-kv"><span>เลขพัสดุ</span><span class="tp-num">{{ $order->tracking_number }}</span></div>
                        @if($order->shipped_at)
                            <div class="sv4-kv"><span>วันที่จัดส่ง</span><span>{{ $order->shipped_at->format('d/m/Y H:i') }}</span></div>
                        @endif
                    </div>
                    @if($order->tracking_url)
                        <a href="{{ $order->tracking_url }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm" style="margin-top:10px;">🔍 ติดตามพัสดุ</a>
                    @endif
                </div>
            @endif
        </div>

        {{-- ── คอลัมน์ขวา: ลูกค้า / ที่อยู่ / สถานะ ────────────── --}}
        <div style="display:flex; flex-direction:column; gap:18px; min-width:0; flex:1 1 300px;">
            <div class="tp-card" style="padding:20px;" data-tour="shop.order.customer">
                <div class="sv4-h2">👤 ข้อมูลลูกค้า</div>
                <div style="margin-top:10px;">
                    <div class="sv4-kv"><span>ชื่อ</span><span>{{ $order->user->name ?? '-' }}</span></div>
                    @if($order->user?->phone)
                        <div class="sv4-kv"><span>เบอร์โทร</span><span><a href="tel:{{ $order->user->phone }}" class="sv4-link tp-num">{{ $order->user->phone }}</a></span></div>
                    @endif
                    @if($order->user?->email)
                        <div class="sv4-kv"><span>อีเมล</span><span style="font-weight:500;">{{ $order->user->email }}</span></div>
                    @endif
                </div>
                <a href="{{ route('seller.orders.tracking', ['orderId' => $order->id, 'tab' => 'chat']) }}" class="tp-btn tp-btn-sm" style="margin-top:12px;">💬 แชทกับลูกค้า</a>
            </div>

            {{-- ที่อยู่จัดส่ง (snapshot ณ เวลาสั่ง — ลูกค้าแก้ที่อยู่ทีหลังไม่กระทบออเดอร์นี้) --}}
            <div class="tp-card" style="padding:20px;" data-tour="shop.order.address">
                <div class="sv4-h2">📍 ที่อยู่จัดส่ง</div>
                @if($ship)
                    <div style="margin-top:10px; font-size:13px; line-height:1.7;">
                        <div style="font-weight:800;">{{ $ship['name'] }}</div>
                        @if($ship['phone'])<div class="tp-num" style="color:var(--ink2);">{{ $ship['phone'] }}</div>@endif
                        <div style="margin-top:6px;">
                            {{ $ship['address'] }}
                            @if($ship['address_line_2'])<br>{{ $ship['address_line_2'] }}@endif
                            <br>{{ trim(($ship['subdistrict'] ?? '') . ' ' . ($ship['district'] ?? '')) }}
                            <br>{{ $ship['province'] }} {{ $ship['postal_code'] }}
                        </div>
                        @if($ship['notes'])
                            <div class="sv4-note" style="margin-top:10px; --c:{{ SellerUi::INFO }};">📝 {{ $ship['notes'] }}</div>
                        @endif
                        @if($ship['latitude'] && $ship['longitude'])
                            <a href="https://www.google.com/maps/search/?api=1&query={{ $ship['latitude'] }},{{ $ship['longitude'] }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm" style="margin-top:10px;">🗺️ เปิดแผนที่</a>
                        @endif
                    </div>
                @else
                    <div class="sv4-sub" style="margin-top:8px;">ไม่มีข้อมูลที่อยู่จัดส่ง</div>
                @endif
            </div>

            <div class="tp-card" style="padding:20px;" data-tour="shop.order.summary">
                <div class="sv4-h2">📋 สถานะคำสั่งซื้อ</div>
                <div style="margin-top:10px;">
                    <div class="sv4-kv"><span>สถานะ</span><span><span class="sv4-pill" style="{{ SellerUi::pill($statusColor) }}">{{ $order->status_label }}</span></span></div>
                    <div class="sv4-kv"><span>วันที่สั่งซื้อ</span><span>{{ $order->created_at->format('d/m/Y H:i') }}</span></div>
                    <div class="sv4-kv"><span>วิธีชำระเงิน</span><span>{{ $paymentMethodLabel }}</span></div>
                    <div class="sv4-kv"><span>การชำระเงิน</span>
                        <span>
                            @if($order->payment_status === 'paid')
                                <span class="sv4-pill" style="{{ SellerUi::pill(SellerUi::OK) }}">✓ ชำระแล้ว</span>
                            @elseif($order->isCod())
                                <span class="sv4-pill" style="{{ SellerUi::pill(SellerUi::WARN) }}">💵 {{ $order->isCashAtShop() ? ShopPresenter::orderPaymentLabel($order) : 'เก็บเงินปลายทาง' }}</span>
                            @else
                                <span class="sv4-pill" style="{{ SellerUi::pill(SellerUi::WARN) }}">{{ ShopPresenter::paymentStatusLabel($order->payment_status) }}</span>
                            @endif
                        </span>
                    </div>
                    <div class="sv4-kv"><span>การจัดส่ง</span><span>{{ $order->deliveryLabel() }}</span></div>
                </div>
            </div>

            {{-- 🚩 คะแนน + รายงาน/บล็อก ผู้ซื้อและไรเดอร์ของออเดอร์นี้ --}}
            <x-moderation.source-parties source-type="shop" :source-id="$order->id" />
        </div>
    </div>
</div>
@endsection
