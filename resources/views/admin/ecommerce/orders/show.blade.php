@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'คำสั่งซื้อ #' . $order->order_number)

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'violet' => 'var(--tr-gold-ink)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $statusColor = [
        'pending' => $c['warn'], 'paid' => $c['info'], 'processing' => $c['info'],
        'shipped' => $c['violet'], 'delivered' => $c['ok'], 'completed' => $c['ok'],
        'cancelled' => $c['bad'], 'refunded' => $c['mute'],
    ];
    $paymentColor = ['pending' => $c['warn'], 'paid' => $c['ok'], 'failed' => $c['bad'], 'refunded' => $c['mute']];

    $th = 'padding:11px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:11px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $row = 'display:flex; justify-content:space-between; gap:12px; font-size:13px; padding:6px 0;';

    $ledgers = $ledgers ?? collect();
    $platformTransactions = $platformTransactions ?? collect();
    $paymentAudits = $paymentAudits ?? collect();
    $riderSummary = $riderSummary ?? null;
    $isSuperAdmin = $isSuperAdmin ?? false;

    $shipping = \App\Services\Shop\ShopPresenter::shipping($order);
    $isRider = ($order->delivery_method ?? 'parcel') === 'rider';
    $express = app(\App\Services\Shop\ExpressDeliveryService::class)->forSeller($order);
    $courierJobs = $express ? $order->courierBookings()->with('provider')->latest('id')->get() : collect();
    $money = fn ($v) => '฿' . number_format((float) $v, 2);

    // สถานะที่แอดมินเลือกได้ (ตรงกับ validation ของ updateOrderStatus)
    $statusChoices = [
        'pending' => 'รอดำเนินการ',
        'processing' => 'กำลังเตรียมสินค้า',
        'shipped' => 'จัดส่งแล้ว',
        'completed' => 'สำเร็จ',
        'cancelled' => 'ยกเลิก',
        'refunded' => 'คืนเงิน',
    ];
    $paymentChoices = ['pending' => 'รอชำระเงิน', 'paid' => 'ชำระแล้ว', 'failed' => 'ชำระไม่สำเร็จ', 'refunded' => 'คืนเงินแล้ว'];

    $canRefund = $order->payment_status === 'paid' && $order->canBeRefunded();
    // ไรเดอร์รอบ 2 รอบแก้ 2: เงินพักรอตัดสินการส่งมอบ → ยกเลิก/คืนเงินทางนี้ไม่ได้ (ตัดสินที่หน้างานไรเดอร์)
    $handoverHold = $order->riderHandoverHoldMessage();
    $totalGp = (float) $ledgers->sum('platform_fee');
    // บัญชีผู้ขายมีเฉพาะ VAT ของสินค้า — ร้านจด VAT เก็บ VAT ของค่าส่งด้วย จึงใช้ยอดของทั้งบิล
    $totalVat = $order->vat_included ? $order->includedVatAmount() : (float) $ledgers->sum('vat_amount');
    $totalPool = (float) $ledgers->sum('mlm_commission');
    $totalNet = (float) $ledgers->sum('net_amount');
@endphp

@section('content')
<x-royal.page-header :title="'#'.$order->order_number" icon="fa-receipt" :back="route('admin.ecommerce.orders.index')">
        <a href="{{ route('admin.ecommerce.orders.tracking', $order) }}" class="tr-btn tr-btn-primary"><i class="fas fa-truck" aria-hidden="true"></i> จัดการพัสดุ / ข้อความ</a>
            @include('admin.order-chat._order-link', ['chatType' => 'shop', 'chatOrderId' => $order->id])
    </x-royal.page-header>

    <div class="flex flex-wrap items-center gap-2 mb-4">
                <span class="tr-pill" style="{{ $pill($statusColor[$order->status] ?? $c['mute']) }}">{{ $order->status_label }}</span>
                <span class="tr-pill" style="{{ $pill($paymentColor[$order->payment_status] ?? $c['mute']) }}"><i class="fas fa-credit-card" aria-hidden="true"></i> {{ \App\Services\Shop\ShopPresenter::paymentStatusLabel($order->payment_status) }}</span>
                <span class="tr-pill"><i class="fas {{ $isRider || $express ? 'fa-motorcycle' : ($order->isStorePickup() ? 'fa-store' : 'fa-box') }}" aria-hidden="true"></i> {{ $order->deliveryLabel() }}</span>
                @if($order->has_unread_messages)
                    <span class="tr-pill" style="{{ $pill($c['bad']) }}"><i class="fas fa-comment-dots"></i> มีข้อความใหม่</span>
                @endif
    </div>

<div class="space-y-4 md:space-y-5">

    {{-- ===== ข้อผิดพลาดจากฟอร์ม ===== --}}
    {{-- ===== ข้อมูลหลัก 3 การ์ด ===== --}}
    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(260px,1fr))] gap-[16px]">
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[10px]"><i class="fas fa-user [color:var(--accent1)]"></i> ลูกค้า</div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ชื่อ</span><span class="font-semibold text-right">{{ $order->user?->name ?: 'ไม่ระบุ' }}</span></div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">อีเมล</span><span class="text-right [overflow-wrap:anywhere]">{{ $order->user?->email ?: '-' }}</span></div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">โทร</span><span class="tr-num">{{ $shipping['phone'] ?? ($order->shippingAddress?->phone_number ?: '-') }}</span></div>
            @if($order->user)
                <a class="inline-block mt-[6px] text-[12.5px] [color:var(--deep1)]" href="{{ route('admin.users.show', $order->user->id) }}">ดูข้อมูลผู้ใช้ →</a>
            @endif
        </div>

        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[10px]"><i class="fas fa-calendar-days [color:var(--accent1)]"></i> เวลาและการชำระเงิน</div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">สั่งซื้อ</span><span class="tr-num">{{ $order->created_at?->format('d/m/Y H:i') }}</span></div>
            @if($order->paid_at)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ชำระเงิน</span><span class="tr-num">{{ $order->paid_at->format('d/m/Y H:i') }}</span></div>@endif
            @if($order->shipped_at)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">จัดส่ง</span><span class="tr-num">{{ $order->shipped_at->format('d/m/Y H:i') }}</span></div>@endif
            @if($order->delivered_at)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ส่งถึง</span><span class="tr-num">{{ $order->delivered_at->format('d/m/Y H:i') }}</span></div>@endif
            <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">วิธีชำระ</span><span>{{ \App\Support\Shop\PaymentMethod::labelTh($order->payment_method) }}</span></div>
            @if($order->payment_reference)
                <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">เลขอ้างอิง</span><span class="tr-num [overflow-wrap:anywhere] text-right">{{ $order->payment_reference }}</span></div>
            @endif
        </div>

        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[10px]"><i class="fas fa-location-dot [color:var(--accent1)]"></i> ที่อยู่จัดส่ง</div>
            @if($shipping)
                <div class="text-[13px] [line-height:1.7]">
                    <div class="font-bold">{{ $shipping['name'] ?? '-' }} <span class="tr-num font-medium text-tr-muted">{{ $shipping['phone'] ?? '' }}</span></div>
                    <div>{{ $shipping['full_address'] ?? trim(implode(' ', array_filter([$shipping['address'] ?? null, $shipping['address_line_2'] ?? null, $shipping['subdistrict'] ?? null, $shipping['district'] ?? null, $shipping['province'] ?? null, $shipping['postal_code'] ?? null]))) }}</div>
                    @if(!empty($shipping['notes']))<div class="text-tr-muted [font-style:italic]"><i class="fas fa-note-sticky" aria-hidden="true"></i> {{ $shipping['notes'] }}</div>@endif
                </div>
            @elseif($order->shippingAddress)
                <div class="text-[13px] [line-height:1.7]">
                    <div class="font-bold">{{ $order->shippingAddress->recipient_name }} <span class="tr-num font-medium text-tr-muted">{{ $order->shippingAddress->phone_number }}</span></div>
                    <div>{{ $order->shippingAddress->full_address }}</div>
                    @if($order->shippingAddress->notes)<div class="text-tr-muted [font-style:italic]"><i class="fas fa-note-sticky" aria-hidden="true"></i> {{ $order->shippingAddress->notes }}</div>@endif
                </div>
            @else
                <div class="text-tr-muted text-[13px]">ไม่มีข้อมูลที่อยู่จัดส่ง</div>
            @endif
            @if($order->tracking_number)
                <div class="h-px bg-tr-line [margin:10px_0]"></div>
                <div class="text-[12.5px]"><i class="fas fa-box" aria-hidden="true"></i> {{ $order->shippingProvider?->name ?? $order->shipping_provider ?? 'ขนส่ง' }} · <span class="tr-num font-bold">{{ $order->tracking_number }}</span></div>
            @endif
        </div>
    </div>

    {{-- ===== 📦 ส่งของด่วน: งานเรียกคนส่งทุกรอบของออเดอร์นี้ ===== --}}
    @if($express)
        <div class="tr-card p-5">
            <div class="text-base font-semibold"><i class="fas fa-motorcycle" aria-hidden="true"></i> {{ $express['name'] }}</div>
            <div class="text-[12.5px] text-tr-muted mt-[4px]">{{ $express['stage_text'] }}</div>
            @foreach($courierJobs as $courierJob)
                <div class="flex justify-between gap-[12px] flex-wrap text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)] mt-[8px]">
                    <span class="tr-num">#{{ $courierJob->booking_number }}</span>
                    <span>{{ $courierJob->provider?->display_name ?: $courierJob->provider?->name ?: 'ยังไม่มีคนรับ' }} · {{ $courierJob->status_text }}{{ $courierJob->payment_status === 'refunded' ? ' · คืนค่าเรียกแล้ว' : '' }}</span>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ===== ไรเดอร์ ===== --}}
    @if($isRider && $riderSummary)
        <div class="tr-card flex !flex-wrap !justify-between !gap-[12px] !items-center p-5">
            <div class="flex items-center gap-[12px]">
                <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[42px] h-[42px] text-[20px]"><i class="fas fa-motorcycle" aria-hidden="true"></i></span>
                <div>
                    <div class="text-base font-semibold">งานไรเดอร์ {{ $riderSummary['job_number'] ?? '' }}</div>
                    <div class="text-[12.5px] text-tr-muted">
                        {{ $riderSummary['status_label'] ?? '-' }}
                        @if(!empty($riderSummary['rider']['name'])) · ไรเดอร์ {{ $riderSummary['rider']['name'] }} ({{ $riderSummary['rider']['vehicle_plate'] ?? '-' }}) @endif
                    </div>
                </div>
            </div>
            <div class="flex gap-[8px] flex-wrap">
                @if(!empty($riderSummary['job_id']) && \Illuminate\Support\Facades\Route::has('admin.rider-jobs.show'))
                    <a href="{{ route('admin.rider-jobs.show', $riderSummary['job_id']) }}" class="tr-btn tr-btn-sm"><i class="fas fa-route"></i> ดูงานไรเดอร์</a>
                @endif
                @if(!empty($riderSummary['tracking_url']))
                    <a href="{{ $riderSummary['tracking_url'] }}" target="_blank" rel="noopener" class="tr-btn tr-btn-sm"><i class="fas fa-location-crosshairs"></i> ติดตามสด</a>
                @endif
            </div>
        </div>
    @endif

    {{-- (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด: ใคร/เมื่อไร/สถานะล่าสุด (ไม่ได้ล็อก = ไม่แสดง) --}}
    @include('admin.partials.customer-rider-lock', ['order' => $order])

    {{-- ===== รายการสินค้า ===== --}}
    <div class="tr-card !p-0 !overflow-hidden">
        <div class="[padding:14px_18px] [box-shadow:var(--inset-sm)]">
            <div class="text-base font-semibold"><i class="fas fa-bag-shopping [color:var(--accent1)]"></i> รายการสินค้า</div>
        </div>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>สินค้า</th>
                        <th>ผู้ขาย</th>
                        <th class="num">ราคา/ชิ้น</th>
                        <th class="text-center">จำนวน</th>
                        <th class="num">รวม</th>
                        <th class="num" title="ค่า GP ที่บันทึกไว้ตอนสั่งซื้อ">GP (ตอนสั่ง)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($order->items as $item)
                        @php
                            $img = \App\Services\Shop\ShopPresenter::imageUrl($item->product_image) ?? $item->product?->primary_image_url;
                        @endphp
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td data-label="สินค้า">
                                <div class="flex items-center gap-[10px] min-w-0">
                                    @if($img)
                                        <img class="w-[44px] h-[44px] rounded-[11px] object-cover [box-shadow:var(--inset-sm)] flex-none" src="{{ $img }}" alt="" loading="lazy">
                                    @else
                                        <span class="rounded-lg border border-tr-border bg-tr-sunken w-[44px] h-[44px] rounded-[11px] grid place-items-center text-tr-muted flex-none"><i class="fas fa-image"></i></span>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-semibold max-w-[280px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $item->product_name ?: ($item->product?->name ?? 'ไม่ระบุ') }}</div>
                                        <div class="text-xs text-tr-muted">SKU: {{ $item->product_sku ?: ($item->product?->sku ?? '-') }}
                                            @if(is_array($item->product_attributes) && count($item->product_attributes))
                                                · {{ collect($item->product_attributes)->map(fn ($v, $k) => is_scalar($v) ? (is_string($k) ? "$k: $v" : $v) : null)->filter()->implode(', ') }}
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-tr-muted" data-label="ผู้ขาย">{{ $item->seller?->name ?? '-' }}</td>
                            <td data-label="ราคา/ชิ้น" class="num">{{ $money($item->unit_price) }}</td>
                            <td class="text-center" data-label="จำนวน">{{ number_format((int) $item->quantity) }}</td>
                            <td data-label="รวม" class="num font-bold">{{ $money($item->total ?: $item->subtotal) }}</td>
                            <td data-label="GP (ตอนสั่ง)" class="num text-tr-muted">
                                {{ $money($item->commission_amount) }}
                                @if((float) $item->commission_rate > 0)<div class="text-xs">{{ rtrim(rtrim(number_format((float) $item->commission_rate, 2), '0'), '.') }}%</div>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="[padding:14px_18px] flex justify-end">
            <div class="w-full max-w-[340px]">
                <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ยอดสินค้า</span><span class="tr-num">{{ $money($order->subtotal) }}</span></div>
                @if((float) $order->discount_amount > 0)
                    <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ส่วนลด</span><span class="tr-num [color:var(--tr-danger)]">-{{ $money($order->discount_amount) }}</span></div>
                @endif
                <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ค่าจัดส่ง</span><span class="tr-num">{{ $money($order->shipping_fee) }}</span></div>
                @if($order->addedVatAmount() > 0)
                    <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ภาษี</span><span class="tr-num">{{ $money($order->tax_amount) }}</span></div>
                @endif
                <div class="h-px bg-tr-line [margin:6px_0]"></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0] text-[16px]"><span class="font-bold">ยอดรวมทั้งสิ้น</span><span class="tr-num font-extrabold [color:var(--deep1)]">{{ $money($order->total_amount) }}</span></div>
                @if($order->includedVatAmount() > 0)
                    <div class="flex justify-between gap-[12px] text-[12px] [padding:6px_0] text-tr-muted"><span>รวม VAT {{ rtrim(rtrim(number_format((float) $order->vat_percentage, 2), '0'), '.') }}% แล้ว</span><span class="tr-num">{{ $money($order->includedVatAmount()) }}</span></div>
                @endif
            </div>
        </div>
    </div>

    {{-- ===== การแบ่งเงิน (GP / VAT / ค่าแนะนำ / ผู้ขาย) ===== --}}
    <div class="tr-card p-5">
        <div class="flex justify-between gap-[10px] flex-wrap items-center mb-[12px]">
            <div class="text-base font-semibold"><i class="fas fa-scale-balanced [color:var(--accent1)]"></i> การแบ่งเงินของออเดอร์</div>
            @if($ledgers->isEmpty())
                <span class="tr-pill">ยังไม่แบ่งเงิน</span>
            @else
                <span class="tr-pill" style="{{ $pill($c['ok']) }}">แบ่งเงินแล้ว</span>
            @endif
        </div>

        @if($ledgers->isEmpty())
            <div class="text-[13px] text-tr-muted [line-height:1.7]">
                ระบบแบ่งเงินอัตโนมัติเมื่อออเดอร์ชำระเงินแล้ว (GP เข้ากระเป๋าแพลตฟอร์ม · ค่าแนะนำเข้ากองทุนผู้แนะนำ · ส่วนที่เหลือพักไว้ให้ผู้ขายจนลูกค้าได้รับของ)
                @if($order->payment_status === 'paid')
                    <br>ออเดอร์นี้ชำระแล้วแต่ยังไม่มีรายการแบ่งเงิน — ระบบจะเก็บตกให้อัตโนมัติตามรอบ
                @endif
            </div>
        @else
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[12px] mb-[14px]">
                @foreach([
                    ['ค่า GP แพลตฟอร์ม', $totalGp, $c['info']],
                    ['VAT ที่เก็บ', $totalVat, $c['violet']],
                    ['กองทุนผู้แนะนำ', $totalPool, $c['warn']],
                    ['ผู้ขายได้สุทธิ', $totalNet, $c['ok']],
                ] as [$label, $value, $color])
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px]">
                        <div class="text-xs text-tr-muted font-semibold">{{ $label }}</div>
                        <div class="tr-num text-[19px] font-extrabold mt-[2px]" style="color:{{ $color }};">{{ $money($value) }}</div>
                    </div>
                @endforeach
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>ผู้ขาย</th>
                            <th class="num">ยอดขาย</th>
                            <th class="num">GP</th>
                            <th class="num">VAT</th>
                            <th class="num">ค่าแนะนำ</th>
                            <th class="num">หักอื่น</th>
                            <th class="num">สุทธิ</th>
                            <th>สถานะเงิน</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ledgers as $ledger)
                            <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                                <td data-label="ผู้ขาย">{{ $ledger->user?->name ?? ('#'.$ledger->user_id) }}</td>
                                <td data-label="ยอดขาย" class="num">{{ $money($ledger->gross_amount) }}</td>
                                <td data-label="GP" class="num">{{ $money($ledger->platform_fee) }}</td>
                                <td data-label="VAT" class="num">{{ $money($ledger->vat_amount) }}</td>
                                <td data-label="ค่าแนะนำ" class="num">{{ $money($ledger->mlm_commission) }}</td>
                                <td data-label="หักอื่น" class="num">{{ $money((float) $ledger->other_deductions + (float) $ledger->debt_deduction) }}</td>
                                <td data-label="สุทธิ" class="num font-bold">{{ $money($ledger->net_amount) }}</td>
                                <td class="whitespace-nowrap" data-label="สถานะเงิน">
                                    <span class="tr-pill">{{ $ledger->trashed() ? 'ยกเลิก (คืนเงิน)' : $ledger->status_label }}</span>
                                    @if($ledger->available_at && ! $ledger->paid_at)
                                        <div class="text-xs text-tr-muted mt-[3px]">โอนได้ {{ $ledger->available_at->format('d/m/Y') }}</div>
                                    @elseif($ledger->paid_at)
                                        <div class="text-xs text-tr-muted mt-[3px]">โอนแล้ว {{ $ledger->paid_at->format('d/m/Y') }}</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if($platformTransactions->isNotEmpty())
            <div class="h-px bg-tr-line [margin:14px_0_10px]"></div>
            <div class="text-[12px] text-tr-muted font-bold mb-[6px]">รายการเงินในกระเป๋าแพลตฟอร์ม</div>
            @foreach($platformTransactions as $pt)
                <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_18%,transparent)]">
                    <span>{{ $pt->wallet?->name ?? 'กระเป๋าแพลตฟอร์ม' }} · <span class="text-tr-muted">{{ $pt->sub_type_label }}</span></span>
                    <span class="tr-num font-bold" style="color:{{ in_array($pt->type, ['income', 'transfer_in'], true) ? $c['ok'] : $c['bad'] }};">
                        {{ in_array($pt->type, ['income', 'transfer_in'], true) ? '+' : '-' }}{{ $money(abs((float) $pt->amount)) }}
                    </span>
                </div>
            @endforeach
        @endif
    </div>

    {{-- ===== ฟอร์มจัดการ ===== --}}
    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr))] gap-[16px]">

        {{-- สถานะคำสั่งซื้อ --}}
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[12px]"><i class="fas fa-list-check [color:var(--accent1)]"></i> อัปเดตสถานะคำสั่งซื้อ</div>
            <form method="POST" action="{{ route('admin.ecommerce.orders.status.update', $order) }}"
                  x-data="{ selected: @js(array_key_exists($order->status, $statusChoices) ? $order->status : ''), busy: false }"
                  :data-confirm="selected === 'cancelled' ? @js('ยืนยันยกเลิกคำสั่งซื้อ #'.$order->order_number.' ?'."\n".($order->payment_status === 'paid' ? '- คืนเงิน '.$money($order->total_amount).' เข้ากระเป๋าลูกค้า'."\n".'- ดึงค่าคอม/เงินคืนที่จ่ายไปแล้วกลับ'."\n" : '').'- คืนสต็อกสินค้า') : (selected === 'refunded' ? @js('ยืนยันคืนเงินเต็มจำนวน '.$money($order->total_amount).' ?'."\n".'- เงินเข้ากระเป๋าลูกค้า'."\n".'- ดึงรายได้ผู้ขาย/ค่าคอมกลับ (อาจเกิดหนี้ถ้าผู้ขายถอนไปแล้ว)') : null)"
                  data-confirm-tone="danger"
                  @submit="busy = true">
                @csrf
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">สถานะใหม่</label>
                <select name="status" x-model="selected" class="tr-select" required>
                    @unless(array_key_exists($order->status, $statusChoices))
                        <option value="" disabled>ปัจจุบัน: {{ $order->status_label }}</option>
                    @endunless
                    @foreach($statusChoices as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>

                <div x-show="selected === 'cancelled'" x-cloak class="rounded-lg border border-tr-border bg-tr-sunken mt-[10px] [padding:10px_12px] text-[12.5px] [color:var(--tr-danger)]">
                    ยกเลิกแล้วระบบคืนสต็อก{{ $order->payment_status === 'paid' ? ' และคืนเงินเข้ากระเป๋าลูกค้าอัตโนมัติ' : '' }}
                    @if($handoverHold) <br><strong>{{ $handoverHold }}</strong>
                    @elseif(! $order->canBeCancelled()) <br><strong>สถานะนี้ยกเลิกไม่ได้แล้ว (ส่งของ/ไรเดอร์รับของไปแล้ว)</strong>@endif
                </div>
                <div x-show="selected === 'refunded'" x-cloak class="rounded-lg border border-tr-border bg-tr-sunken mt-[10px] [padding:10px_12px] text-[12.5px] [color:var(--tr-warning)]">
                    คืนเงินจริงผ่านระบบคืนเงิน: เงินเข้ากระเป๋าลูกค้า + ดึงรายได้ผู้ขาย/ค่าคอมกลับ
                    @if($handoverHold) <br><strong>{{ $handoverHold }}</strong>
                    @elseif(! $canRefund) <br><strong>ออเดอร์นี้ยังคืนเงินไม่ได้ (ต้องชำระแล้วและยังไม่จบ)</strong>@endif
                </div>

                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">หมายเหตุ / เหตุผล <span class="[color:var(--tr-danger)]" x-show="selected === 'cancelled' || selected === 'refunded'">*</span>
                    <span class="font-medium">(ต่อท้ายบันทึกของแอดมินเดิม ไม่เขียนทับ)</span></label>
                <textarea name="admin_notes" rows="2" class="tr-textarea"
                          :required="selected === 'cancelled' || selected === 'refunded'"
                          :placeholder="(selected === 'cancelled' || selected === 'refunded') ? 'กรุณาระบุเหตุผล (ลูกค้าจะเห็นในประวัติ)' : 'หมายเหตุเพิ่มเติม (ไม่บังคับ)'"></textarea>

                <button type="submit" class="tr-btn tr-btn-primary !w-full !mt-[12px]" :disabled="busy || !selected"
                        :style="{ background: selected === 'cancelled' ? 'var(--tr-danger)' : '' }">
                    <i class="fas fa-floppy-disk"></i>
                    <span x-text="selected === 'cancelled' ? 'ยกเลิกคำสั่งซื้อ' : (selected === 'refunded' ? 'คืนเงินคำสั่งซื้อ' : 'บันทึกสถานะ')"></span>
                </button>
            </form>
        </div>

        {{-- สถานะการชำระเงิน (ต้องมีเหตุผล · audit) --}}
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[12px]"><i class="fas fa-money-check-dollar [color:var(--accent1)]"></i> สถานะการชำระเงิน</div>
            <form method="POST" action="{{ route('admin.ecommerce.orders.payment-status.update', $order) }}"
                  x-data="{ ps: @js(old('payment_status', $order->payment_status)), busy: false }"
                  :data-confirm="ps === 'paid' ? @js('ยืนยันว่าได้รับเงิน '.$money($order->total_amount).' แล้ว?'."\n".'ระบบจะแบ่งเงินให้ผู้ขายทันที (เงินจริง)') : (ps === 'refunded' ? @js('ยืนยันคืนเงิน '.$money($order->total_amount).' เข้ากระเป๋าลูกค้า?') : null)"
                  data-confirm-tone="danger"
                  @submit="busy = true">
                @csrf
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">สถานะการชำระเงิน</label>
                <select name="payment_status" x-model="ps" class="tr-select" required>
                    @foreach($paymentChoices as $value => $label)
                        <option value="{{ $value }}">{{ $label }}{{ in_array($value, ['paid', 'refunded'], true) ? ' (Super Admin)' : '' }}</option>
                    @endforeach
                </select>

                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">เหตุผล <span class="[color:var(--tr-danger)]">*</span></label>
                <textarea name="reason" rows="2" class="tr-textarea" required minlength="5" maxlength="1000"
                          placeholder="เช่น ตรวจสลิปโอนเงินแล้ว ยอดตรง">{{ old('reason') }}</textarea>

                <div x-show="ps === 'paid'" x-cloak>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">เลขอ้างอิงสลิป/ธุรกรรม <span class="[color:var(--tr-danger)]">*</span></label>
                    <input type="text" name="payment_reference" maxlength="255" class="tr-input" value="{{ old('payment_reference') }}"
                           placeholder="เลขที่รายการจากสลิป" :required="ps === 'paid'">
                </div>

                <div class="rounded-lg border border-tr-border bg-tr-sunken mt-[12px] [padding:10px_12px] text-[12px] text-tr-muted [line-height:1.6]">
                    ยอด <span class="tr-num font-bold text-tr-ink">{{ $money($order->total_amount) }}</span> · {{ \App\Support\Shop\PaymentMethod::labelTh($order->payment_method) }}<br>
                    "ชำระแล้ว" และ "คืนเงินแล้ว" ทำได้เฉพาะ Super Admin · ย้อนจากชำระแล้วกลับไม่ได้ · ทุกครั้งถูกบันทึกประวัติ
                    @unless($isSuperAdmin)<br><strong class="[color:var(--tr-warning)]">บัญชีของคุณไม่ใช่ Super Admin</strong>@endunless
                </div>

                <button type="submit" class="tr-btn tr-btn-primary !w-full !mt-[12px]" :disabled="busy">
                    <i class="fas fa-shield-halved"></i> บันทึกสถานะการชำระเงิน
                </button>
            </form>
        </div>
    </div>

    {{-- ===== คืนเงินเต็มจำนวน (ปุ่มลัด) ===== --}}
    @if($canRefund)
        <div class="tr-card ![border-left:4px_solid_var(--tr-warning)] p-5" x-data="{ open: false, busy: false }">
            <div class="flex justify-between gap-[12px] flex-wrap items-center">
                <div>
                    <div class="text-base font-semibold"><i class="fas fa-rotate-left [color:var(--tr-warning)]"></i> คืนเงินเต็มจำนวน</div>
                    <div class="text-[12.5px] text-tr-muted mt-[3px]">คืน {{ $money($order->total_amount) }} เข้ากระเป๋าลูกค้า และดึงรายได้ผู้ขาย/ค่าคอมที่จ่ายไปแล้วกลับ</div>
                </div>
                <button type="button" class="tr-btn tr-btn-sm" @click="open = !open"><i class="fas fa-hand-holding-dollar"></i> เริ่มคืนเงิน</button>
            </div>
            <form x-show="open" x-cloak method="POST" action="{{ route('admin.ecommerce.orders.status.update', $order) }}" class="flex mt-[12px] gap-[10px] flex-wrap items-start"

                  data-confirm="{{ 'ยืนยันคืนเงิน '.$money($order->total_amount).' ให้ออเดอร์ #'.$order->order_number.' ? ย้อนกลับไม่ได้' }}" data-confirm-tone="danger" @submit="busy = true">
                @csrf
                <input type="hidden" name="status" value="refunded">
                <textarea name="admin_notes" rows="2" class="tr-textarea !flex-1 !min-w-[240px]" required minlength="5" maxlength="1000"
                          placeholder="เหตุผลการคืนเงิน (บังคับ)"></textarea>
                <button type="submit" class="tr-btn tr-btn-sm ![background:var(--tr-gold)] ![color:#10223F]" :disabled="busy">ยืนยันคืนเงิน</button>
            </form>
        </div>
    @endif

    {{-- ⚖️ ร้านปฏิเสธ/ไม่กดรับออเดอร์ที่จ่ายแล้ว (2026-12-23) --}}
    @include('admin.shop-order-cases._order-link', ['socSource' => \App\Models\ShopOrderCase::SOURCE_ORDER, 'socOrderId' => $order->id])

    {{-- ===== 💸 คืนเงินบางรายการ (2026-10-10) ===== --}}
    @include('admin.refunds.partials.order-panel', ['refundOrder' => $order])

    {{-- ===== ข้อมูลการยกเลิก/คืนเงิน ===== --}}
    @if(in_array($order->status, ['cancelled', 'refunded'], true) || $order->refunded_at || $order->cancelled_at)
        <div class="tr-card ![border-left:4px_solid_var(--tr-danger)] p-5">
            <div class="text-base font-semibold mb-[8px]">{{ $order->status === 'refunded' || $order->refunded_at ? 'ข้อมูลการคืนเงิน' : 'ข้อมูลการยกเลิก' }}</div>
            @if($order->cancellation_reason)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">เหตุผลยกเลิก</span><span class="text-right">{{ $order->cancellation_reason }}</span></div>@endif
            @if($order->refund_reason)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">เหตุผลคืนเงิน</span><span class="text-right">{{ $order->refund_reason }}</span></div>@endif
            @if($order->cancelled_at)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ยกเลิกเมื่อ</span><span class="tr-num">{{ $order->cancelled_at->format('d/m/Y H:i') }}</span></div>@endif
            @if($order->refunded_at)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">คืนเงินเมื่อ</span><span class="tr-num">{{ $order->refunded_at->format('d/m/Y H:i') }}</span></div>@endif
            @if($order->refunded_by)
                <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">คืนเงินโดย</span><span>{{ \App\Models\User::withTrashed()->find($order->refunded_by)?->name ?? ('#'.$order->refunded_by) }}</span></div>
            @endif
        </div>
    @endif

    {{-- ===== ประวัติการเปลี่ยนสถานะชำระเงิน ===== --}}
    <div class="tr-card p-5">
        <div class="text-base font-semibold mb-[10px]"><i class="fas fa-clock-rotate-left [color:var(--accent1)]"></i> ประวัติการเปลี่ยนสถานะชำระเงินด้วยมือ</div>
        @forelse($paymentAudits as $log)
            <div class="[padding:10px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_18%,transparent)] text-[13px]">
                <div class="flex justify-between gap-[10px] flex-wrap">
                    <span>
                        <span class="tr-pill">{{ \App\Services\Shop\ShopPresenter::paymentStatusLabel($log->old_values['payment_status'] ?? null) }}</span>
                        <i class="fas fa-arrow-right text-tr-muted text-xs"></i>
                        <span class="tr-pill is-warning">{{ \App\Services\Shop\ShopPresenter::paymentStatusLabel($log->new_values['payment_status'] ?? null) }}</span>
                    </span>
                    <span class="text-tr-muted text-[12px]">{{ $log->user?->name ?? 'ระบบ' }} · <span class="tr-num">{{ $log->created_at?->format('d/m/Y H:i') }}</span></span>
                </div>
                <div class="mt-[5px] text-tr-ink [overflow-wrap:anywhere]">{{ $log->description }}</div>
                @if(!empty($log->new_values['payment_reference']))
                    <div class="text-[12px] text-tr-muted">อ้างอิง: <span class="tr-num">{{ $log->new_values['payment_reference'] }}</span></div>
                @endif
            </div>
        @empty
            <div class="text-[13px] text-tr-muted">ยังไม่มีการเปลี่ยนสถานะชำระเงินด้วยมือ</div>
        @endforelse
    </div>

    {{-- ===== หมายเหตุ ===== --}}
    @if($order->customer_notes || $order->admin_notes)
        <div class="grid [grid-template-columns:repeat(auto-fit,minmax(280px,1fr))] gap-[16px]">
            @if($order->customer_notes)
                <div class="tr-card p-5">
                    <div class="text-base font-semibold mb-[8px]"><i class="fas fa-comment [color:var(--accent1)]"></i> หมายเหตุจากลูกค้า</div>
                    <div class="text-[13px] whitespace-pre-wrap [overflow-wrap:anywhere]">{{ $order->customer_notes }}</div>
                </div>
            @endif
            @if($order->admin_notes)
                <div class="tr-card p-5">
                    <div class="text-base font-semibold mb-[8px]"><i class="fas fa-note-sticky [color:var(--accent1)]"></i> บันทึกของแอดมิน</div>
                    <div class="text-[13px] whitespace-pre-wrap [overflow-wrap:anywhere] max-h-[260px] overflow-auto">{{ $order->admin_notes }}</div>
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
