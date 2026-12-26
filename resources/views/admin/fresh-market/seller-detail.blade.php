{{--
 | รายละเอียดผู้ขายตลาดไทยพร้อม (admin.fresh-market.sellers.show) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@showSeller:
 |   $seller (with user, listings 20 ล่าสุด, orders 20 ล่าสุด + buyer), $orderStats [order_status => count], $gpDebt (float),
 |   $gpDebts (WalletDebt ค่า GP 20 ล่าสุด), $payoutTotal (float — โอนให้ร้านแล้วทั้งหมด),
 |   $gp (PricingEngine::gpStateForFreshSeller), $gpFreeUntil (Carbon|null — วันสิ้นสุดเดือนฟรีค่า GP)
 | การกระทำ (ฟอร์ม POST ผ่านโมดัลยืนยัน): sellers.verify / sellers.suspend {reason?} / sellers.activate
 | ฟอร์มในหน้า: sellers.gp-free {gp_free_until, gp_free_note} — เปลี่ยนวันสิ้นสุดเดือนฟรี (บันทึกประวัติ)
 |   sellers.promo {promo_type, promo_rank, promo_starts_on, promo_ends_on} — ให้ร้านขึ้นก่อน (โฆษณา/แอดมินเลือก)
--}}
@extends('layouts.admin-royal')

@section('title', $seller->shop_name.' · ผู้ขายตลาดไทยพร้อม')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $statusOrder = ['pending', 'accepted', 'preparing', 'ready', 'delivering', 'delivered', 'completed', 'cancelled', 'delivery_failed'];
    $totalOrders = array_sum($orderStats);
    $rateText = fn (float $rate) => \App\Services\Pricing\NewShopGpFree::rateText($rate);
    $infoRows = [
        ['เจ้าของ', ($seller->user?->name ?? '-').' · ผู้ใช้ #'.$seller->user_id],
        ['อีเมล', $seller->user?->email ?? '-'],
        ['ที่อยู่ร้าน', $seller->address ?: '-'],
        ['พื้นที่', collect([$seller->sub_district, $seller->district, $seller->province])->filter()->implode(', ') ?: '-'],
        ['พิกัดรับของ', $seller->hasPickupLocation() ? number_format((float) $seller->latitude, 5).', '.number_format((float) $seller->longitude, 5) : 'ยังไม่ตั้ง (เรียกไรเดอร์ไม่ได้)'],
        ['LINE', $seller->line_display_name ?: ($seller->line_user_id ? 'เชื่อมแล้ว' : 'ยังไม่เชื่อม')],
        ['ค่า GP ตอนนี้', $rateText((float) $gp['rate']).'% · '.$gp['note']],
        ['รหัสแนะนำ', $seller->referral_code ?: '-'],
        ['สมัครเมื่อ', $seller->created_at?->thaidate('j M Y H:i') ?? '-'],
    ];
    // ร้านเคลื่อนที่ (รถเข็น/ตลาดนัด) — เปิดร้านตามจุดที่ตั้งวันนี้ + แชร์ตำแหน่งสดได้
    if (method_exists($seller, 'isMobileShop')) {
        $isMobileShop = $seller->isMobileShop();
        $infoRows[] = ['รูปแบบร้าน', $isMobileShop ? 'ร้านเคลื่อนที่ (รถเข็น/ตลาดนัด)' : 'ร้านประจำที่'];
        if ($isMobileShop) {
            $openNow = method_exists($seller, 'isOpenNow') && $seller->isOpenNow();
            $infoRows[] = ['เปิดร้านตอนนี้', $openNow
                ? 'เปิดอยู่'.($seller->location_label ? ' ที่ '.$seller->location_label : '').($seller->closes_at ? ' · ปิด '.$seller->closes_at->format('H:i').' น.' : '')
                : 'ปิดอยู่'];
            $infoRows[] = ['แชร์ตำแหน่งสด', $seller->live_location_sharing ? 'เปิด' : 'ปิด'];
        }
    }
@endphp
<div class="flex flex-col gap-[18px]" x-data="{}">

    {{-- ===== หัวเรื่อง ===== --}}
    <x-royal.page-header :title="$seller->shop_name" icon="fa-store" :back="route('admin.fresh-market.sellers')">
        <a href="{{ route('admin.fresh-market.listings', ['seller_id' => $seller->id]) }}" class="tr-btn"><i class="fas fa-carrot" aria-hidden="true"></i> สินค้าทั้งหมด</a>
            <a href="{{ route('admin.fresh-market.orders', ['search' => $seller->shop_name]) }}" class="tr-btn"><i class="fas fa-receipt" aria-hidden="true"></i> ออเดอร์ทั้งหมด</a>
            <a href="{{ route('admin.shop-order-cases.index', ['status' => 'all', 'q' => $seller->shop_name]) }}" class="tr-btn"><i class="fas fa-store-slash" aria-hidden="true"></i> ปฏิเสธออเดอร์</a>
            @if (! $seller->is_verified)
                <button type="button" class="tr-btn"
                        @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.sellers.verify', $seller), 'title' => 'ยืนยันร้าน '.$seller->shop_name, 'message' => 'ร้านจะได้รับแจ้งเตือน และสินค้าจะแสดงให้ผู้ซื้อเห็น', 'reason' => 'none', 'confirm' => 'ยืนยันร้าน', 'tone' => 'ok', 'icon' => 'fa-certificate']))">
                    <i class="fas fa-certificate" aria-hidden="true"></i> ยืนยันร้าน
                </button>
            @endif
            @if ($seller->is_suspended || ! $seller->is_active)
                <button type="button" class="tr-btn tr-btn-primary"
                        @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.sellers.activate', $seller), 'title' => 'เปิดใช้งานร้าน', 'message' => 'ร้านกลับมาขายได้ตามปกติ ร้านจะได้รับแจ้งเตือน', 'reason' => 'none', 'confirm' => 'เปิดใช้งาน', 'tone' => 'ok', 'icon' => 'fa-store']))">
                    <i class="fas fa-store" aria-hidden="true"></i> เปิดใช้งานร้าน
                </button>
            @else
                <button type="button" class="tr-btn"
                        @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.sellers.suspend', $seller), 'title' => 'ระงับร้าน '.$seller->shop_name, 'message' => 'สินค้าของร้านจะถูกซ่อนจากผู้ซื้อทันที ออเดอร์ที่ค้างอยู่ยังต้องจัดการต่อ', 'reason' => 'optional', 'reasonLabel' => 'เหตุผลที่ระงับ (ร้านจะเห็น)', 'confirm' => 'ระงับร้าน', 'tone' => 'bad', 'icon' => 'fa-ban']))">
                    <i class="fas fa-ban" aria-hidden="true"></i> ระงับร้าน
                </button>
            @endif
    </x-royal.page-header>

    <div class="flex flex-wrap items-center gap-2 mb-4">
        @if ($seller->shop_image)
            {{-- รูปร้านเก็บได้ 3 แบบ: URL เต็ม (LINE) / path เริ่มด้วย / / path ใน disk public --}}
            <img src="{{ \Illuminate\Support\Str::startsWith($seller->shop_image, ['http://', 'https://']) ? $seller->shop_image : (\Illuminate\Support\Str::startsWith($seller->shop_image, '/') ? asset(ltrim($seller->shop_image, '/')) : asset('storage/'.$seller->shop_image)) }}" alt="" class="w-12 h-12 rounded-xl object-cover flex-none">
        @endif
                    @include('admin.riders.partials.status', ['statusKind' => 'seller', 'statusValue' => $seller->status_key, 'statusLabel' => $seller->status_label])
                    @if ($seller->is_verified)
                        @include('admin.riders.partials.pill', ['pillTone' => 'info', 'pillText' => 'ยืนยันแล้ว', 'pillIcon' => 'fa-certificate', 'pillTitle' => null])
                    @endif
                
        <span class="text-sm w-full text-tr-muted">@if ($seller->phone)<a href="tel:{{ $seller->phone }}" class="w1-link">{{ $seller->phone }}</a> · @endif
                    {{ $seller->isVisibleToBuyers() ? 'ผู้ซื้อเห็นร้านอยู่' : 'ผู้ซื้อไม่เห็นร้านนี้ตอนนี้' }}</span>
    </div>

    {{-- ===== ตัวเลข ===== --}}
    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(165px,1fr))] gap-[14px]">
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-carrot', 'kpiValue' => number_format((int) $seller->total_listings), 'kpiLabel' => 'สินค้า', 'kpiTone' => null, 'kpiHref' => route('admin.fresh-market.listings', ['seller_id' => $seller->id]), 'kpiHint' => null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-receipt', 'kpiValue' => number_format($totalOrders), 'kpiLabel' => 'ออเดอร์ทั้งหมด', 'kpiTone' => 'info', 'kpiHref' => null, 'kpiHint' => 'สำเร็จ '.number_format($orderStats['completed'] ?? 0), 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-sack-dollar', 'kpiValue' => '฿'.number_format((float) $seller->total_revenue, 2), 'kpiLabel' => 'รายได้สุทธิร้าน (สำเร็จ)', 'kpiTone' => 'ok', 'kpiHref' => null, 'kpiHint' => null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-money-bill-transfer', 'kpiValue' => '฿'.number_format($payoutTotal, 2), 'kpiLabel' => 'โอนเข้าวอลเลตร้านแล้ว', 'kpiTone' => 'violet', 'kpiHref' => null, 'kpiHint' => null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-file-invoice-dollar', 'kpiValue' => '฿'.number_format($gpDebt, 2), 'kpiLabel' => 'ค่า GP ค้างชำระ', 'kpiTone' => $gpDebt > 0 ? 'warn' : null, 'kpiHref' => null, 'kpiHint' => $gpDebt > 0 ? 'หักอัตโนมัติเมื่อมีเงินเข้าวอลเลต' : null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-star', 'kpiValue' => number_format((float) $seller->rating_average, 2), 'kpiLabel' => 'คะแนนร้าน', 'kpiTone' => null, 'kpiHref' => null, 'kpiHint' => number_format((int) $seller->rating_count).' รีวิว', 'kpiPulse' => false])
    </div>

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr))] gap-[16px] items-start">
        {{-- ข้อมูลร้าน --}}
        <div class="tr-card !p-[20px]">
            <div class="text-base font-semibold mb-[12px]"><i class="fas fa-circle-info"></i> ข้อมูลร้าน</div>
            @if ($seller->shop_description)
                <p class="text-[13px] text-tr-muted [margin:0_0_12px] whitespace-pre-line">{{ $seller->shop_description }}</p>
            @endif
            <div class="grid [grid-template-columns:minmax(90px,auto)_1fr] [gap:8px_14px] text-[13px]">
                @foreach ($infoRows as [$infoLabel, $infoValue])
                    <span class="text-tr-muted">{{ $infoLabel }}</span>
                    <span class="font-semibold [word-break:break-word]">{{ $infoValue }}</span>
                @endforeach
            </div>
            @if ($seller->hasPickupLocation())
                <a href="https://www.openstreetmap.org/?mlat={{ (float) $seller->latitude }}&mlon={{ (float) $seller->longitude }}#map=17/{{ (float) $seller->latitude }}/{{ (float) $seller->longitude }}"
                   target="_blank" rel="noopener" class="tr-btn tr-btn-sm !mt-[12px]"><i class="fas fa-map-location-dot"></i> ดูตำแหน่งร้านบนแผนที่</a>
            @endif
        </div>

        {{-- 🎁 ร้านใหม่ฟรีค่า GP เดือนแรก --}}
        <div class="tr-card !p-[20px]">
            <div class="text-base font-semibold mb-[6px]"><i class="fas fa-gift"></i> ฟรีค่า GP เดือนแรก</div>
            <div class="text-[13px] font-semibold">{{ $gpFreeUntil ? 'ฟรีค่า GP ถึง '.$gpFreeUntil->format('d/m/Y').($gpFreeUntil->isPast() ? ' (จบแล้ว)' : '') : 'ร้านนี้ยังไม่ได้เริ่มเดือนฟรี' }}</div>
            <div class="text-[12px] text-tr-muted mt-[4px] mb-[12px]">จากนั้น {{ $rateText(\App\Services\Pricing\PricingEngine::FRESH_MARKET_GP_RATE) }}% เท่ากันทุกร้าน ตลาดไทยพร้อมไม่มีแพ็กเกจ</div>
            <form method="POST" action="{{ route('admin.fresh-market.sellers.gp-free', $seller) }}" class="flex flex-col gap-[10px]" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <label>
                    <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">ฟรีค่า GP ถึงวันที่</span>
                    <input type="date" name="gp_free_until" required class="tr-input tr-num" max="{{ now()->addYear()->format('Y-m-d') }}"
                           value="{{ old('gp_free_until', $gpFreeUntil?->format('Y-m-d')) }}">
                </label>
                <label>
                    <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">เหตุผลที่เปลี่ยน</span>
                    <input type="text" name="gp_free_note" required maxlength="300" class="tr-input" value="{{ old('gp_free_note') }}" placeholder="เช่น ร้านติดปัญหาช่วงเปิดร้าน">
                </label>
                <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy"><i class="fas fa-check" aria-hidden="true"></i> บันทึกวันสิ้นสุด</button>
            </form>
        </div>

        {{-- ให้ร้านขึ้นก่อน (โฆษณา / แอดมินเลือก) --}}
        <div class="tr-card !p-[20px]" id="promo">
            <div class="text-base font-semibold mb-[6px]"><i class="fas fa-bullhorn"></i> ให้ร้านขึ้นก่อน</div>
            <div class="text-[13px] font-semibold">
                @if ($promoNow = $seller->recommendation())
                    ตอนนี้ขึ้นก่อนด้วยป้าย "{{ $promoNow['label'] }}"{{ $seller->activePromo() && $seller->promo_ends_at ? ' ถึง '.$seller->promo_ends_at->thaidate('j M Y') : '' }}
                @elseif ($seller->promo_type)
                    {{ $seller->promo_starts_at?->isFuture() ? 'ตั้งไว้แล้ว เริ่ม '.$seller->promo_starts_at->thaidate('j M Y') : 'หมดเวลาแล้วเมื่อ '.$seller->promo_ends_at?->thaidate('j M Y') }}
                @else
                    ตอนนี้เรียงตามปกติ
                @endif
            </div>
            <div class="text-[12px] text-tr-muted mt-[4px] mb-[12px]">ลำดับที่ผู้ซื้อเห็น: ร้านที่เปิดอยู่ → โฆษณา → แอดมินเลือก → ดาวเยอะ ({{ \App\Models\FreshMarketSeller::TOP_RATED_AVERAGE }} ดาวขึ้นไป รีวิว {{ \App\Models\FreshMarketSeller::TOP_RATED_MIN_REVIEWS }} ครั้งขึ้นไป) → ใกล้สุด · อยู่นอกรัศมีของผู้ซื้อจะไม่แสดง</div>
            <form method="POST" action="{{ route('admin.fresh-market.sellers.promo', $seller) }}" class="flex flex-col gap-[10px]" x-data="{ busy: false, type: @js((string) old('promo_type', $seller->promo_type)) }" @submit="busy = true">
                @csrf
                <label>
                    <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">แบบ</span>
                    <select name="promo_type" class="tr-input" x-model="type">
                        <option value="">เรียงตามปกติ</option>
                        <option value="ad">โฆษณา (ร้านซื้อพื้นที่ ผู้ซื้อเห็นป้าย "โฆษณา")</option>
                        <option value="pick">แอดมินเลือก (ป้าย "ไทยพร้อมแนะนำ")</option>
                    </select>
                </label>
                <div class="flex flex-col gap-[10px]" x-show="type !== ''" x-cloak>
                    <label>
                        <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">เริ่มวันที่ (ว่าง = ทันที)</span>
                        <input type="date" name="promo_starts_on" class="tr-input tr-num" value="{{ old('promo_starts_on', $seller->promo_starts_at?->format('Y-m-d')) }}">
                    </label>
                    <label>
                        <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">ถึงวันที่ <span x-show="type === 'pick'">(ว่าง = ไม่มีวันหมด)</span></span>
                        <input type="date" name="promo_ends_on" class="tr-input tr-num" min="{{ now()->format('Y-m-d') }}" :required="type === 'ad'" :disabled="type === ''" value="{{ old('promo_ends_on', $seller->promo_ends_at?->format('Y-m-d')) }}">
                    </label>
                    <label>
                        <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">ลำดับในกลุ่มเดียวกัน (เลขน้อยขึ้นก่อน)</span>
                        <input type="number" name="promo_rank" min="1" max="999" class="tr-input tr-num" value="{{ old('promo_rank', $seller->promo_rank ?: 100) }}">
                    </label>
                </div>
                @foreach (['promo_type', 'promo_rank', 'promo_starts_on', 'promo_ends_on'] as $promoField)
                    @error($promoField)<p class="text-[12.5px] text-tr-danger m-0">{{ $message }}</p>@enderror
                @endforeach
                <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy"><i class="fas fa-check" aria-hidden="true"></i> บันทึก</button>
            </form>
        </div>

        {{-- ออเดอร์ตามสถานะ --}}
        <div class="tr-card !p-[20px]">
            <div class="text-base font-semibold mb-[12px]"><i class="fas fa-chart-pie"></i> ออเดอร์ตามสถานะ</div>
            @if ($totalOrders === 0)
                <p class="text-[13px] text-tr-muted m-0">ยังไม่มีออเดอร์</p>
            @else
                <div class="flex flex-col gap-[9px]">
                    @foreach ($statusOrder as $statusKey)
                        @continue(empty($orderStats[$statusKey]))
                        <a class="no-underline text-tr-ink" href="{{ route('admin.fresh-market.orders', ['status' => $statusKey, 'search' => $seller->shop_name]) }}">
                            <div class="flex justify-between text-[12.5px] mb-[4px]">
                                <span>{{ \App\Models\FreshMarketOrder::statusLabel($statusKey) }}</span>
                                <b class="tr-num">{{ number_format($orderStats[$statusKey]) }}</b>
                            </div>
                            <div class="rounded-lg border border-tr-border bg-tr-sunken h-[8px] rounded-[8px] overflow-hidden">
                                <div class="h-full [background:var(--tr-gold)]" style="width:{{ round($orderStats[$statusKey] / $totalOrders * 100, 1) }}%;"></div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- หนี้ค่า GP --}}
        <div class="tr-card !p-[20px]">
            <div class="text-base font-semibold mb-[6px]"><i class="fas fa-file-invoice-dollar"></i> ค่า GP จากออเดอร์เก็บเงินปลายทาง</div>
            <div class="text-[12px] text-tr-muted mb-[10px]">ออเดอร์ COD ร้านรับเงินสดเอง ระบบจึงตั้งเป็นยอดค้างแล้วหักจากวอลเลตร้านภายหลัง</div>
            @forelse ($gpDebts as $debt)
                <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:9px_12px] mb-[7px] flex justify-between gap-[10px] items-center text-[12.5px]">
                    <div class="min-w-0">
                        @if ($debt->source_id)
                            <a href="{{ route('admin.fresh-market.orders.show', $debt->source_id) }}" class="w1-link">ออเดอร์ #{{ $debt->source_id }}</a>
                        @endif
                        <div class="text-tr-muted text-xs">{{ $debt->created_at?->thaidate('j M Y H:i') }}</div>
                    </div>
                    <div class="text-right">
                        <b class="tr-num">฿{{ number_format((float) $debt->remaining_amount, 2) }}</b>
                        <div class="text-xs text-tr-muted">จาก ฿{{ number_format((float) $debt->original_amount, 2) }} · {{ $debt->status_label }}</div>
                    </div>
                </div>
            @empty
                <p class="text-[13px] text-tr-muted m-0">ไม่มีค่า GP ค้าง</p>
            @endforelse
        </div>
    </div>

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,460px),1fr))] gap-[16px] items-start">
        {{-- สินค้าล่าสุด --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="flex justify-between items-center gap-[10px] [padding:14px_18px]">
                <div class="text-base font-semibold"><i class="fas fa-carrot"></i> สินค้าล่าสุด</div>
                <a href="{{ route('admin.fresh-market.listings', ['seller_id' => $seller->id]) }}" class="w1-link text-[12.5px]">ดูทั้งหมด →</a>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <tbody>
                        @forelse ($seller->listings as $listing)
                            <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                <td class="[padding:10px_18px]">
                                    <div class="flex items-center gap-[10px]">
                                        @if ($listing->primary_image)
                                            <img class="w-[38px] h-[38px] rounded-[10px] object-cover flex-none" src="{{ $listing->primary_image }}" alt="" loading="lazy">
                                        @else
                                            <span class="rounded-lg border border-tr-border bg-tr-sunken w-[38px] h-[38px] rounded-[10px] grid place-items-center text-tr-muted flex-none"><i class="fas fa-image"></i></span>
                                        @endif
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.fresh-market.listings.show', $listing) }}" class="w1-link text-tr-ink">{{ $listing->title }}</a>
                                            <div class="text-xs text-tr-muted">฿{{ number_format((float) $listing->price, 2) }} / {{ $listing->unit }} · เหลือ {{ number_format((int) $listing->quantity_available) }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="[padding:10px_18px] text-right">@include('admin.riders.partials.status', ['statusKind' => 'listing', 'statusValue' => $listing->status, 'statusLabel' => null])</td>
                            </tr>
                        @empty
                            <tr><td class="p-[28px] text-center text-tr-muted">ยังไม่มีสินค้า</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ออเดอร์ล่าสุด --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="flex justify-between items-center gap-[10px] [padding:14px_18px]">
                <div class="text-base font-semibold"><i class="fas fa-receipt"></i> ออเดอร์ล่าสุด</div>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <tbody>
                        @forelse ($seller->orders as $order)
                            <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                <td class="[padding:10px_18px]">
                                    <a href="{{ route('admin.fresh-market.orders.show', $order) }}" class="w1-link tr-num">#{{ $order->order_number }}</a>
                                    <div class="text-xs text-tr-muted">{{ $order->buyer?->name ?? '-' }} · {{ $order->created_at?->thaidate('j M H:i') }}</div>
                                </td>
                                <td class="tr-num [padding:10px_12px] text-right">฿{{ number_format((float) $order->total_amount, 2) }}</td>
                                <td class="[padding:10px_18px] text-right">@include('admin.riders.partials.status', ['statusKind' => 'fm_order', 'statusValue' => $order->order_status, 'statusLabel' => null])</td>
                            </tr>
                        @empty
                            <tr><td class="p-[28px] text-center text-tr-muted">ยังไม่มีออเดอร์</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
