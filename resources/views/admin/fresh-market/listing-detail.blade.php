{{--
 | รายละเอียดสินค้าตลาดไทยพร้อม (admin.fresh-market.listings.show) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@showListing: $listing (with seller.user, category, orders 20 ล่าสุด + buyer), $isVisibleToBuyers
 | การกระทำ: POST listings.approve / listings.suspend {reason?} ผ่านโมดัลยืนยัน
--}}
@extends('layouts.admin-royal')

@section('title', $listing->title.' · สินค้าตลาดไทยพร้อม')

@section('content')
@include('admin.riders.partials.v4-kit')
@include('admin.riders.partials.doc-viewer')
@php
    $gallery = collect([$listing->main_image_url])
        ->merge(is_array($listing->images) ? $listing->images : [])
        ->filter(fn ($url) => is_string($url) && $url !== '')
        ->unique()
        ->values()
        ->map(fn ($url, $i) => ['label' => $listing->title.' รูปที่ '.($i + 1), 'url' => $url])
        ->all();
    try {
        // อัตรา GP จริงของร้านนี้ตอนนี้ (เดือนฟรีของร้านใหม่/แคมเปญ = 0) — ชุดเดียวกับตอนสั่งซื้อ
        $gpRate = app(\App\Services\FreshMarketService::class)->gpRateFor($listing);
    } catch (\Throwable) {
        $gpRate = null;
    }
    // กลุ่มตัวเลือก (เช่น "เลือกเนื้อสัตว์" / "เพิ่มเติม") + สินค้าทำตามสั่งที่ไม่ตัดสต็อก
    $optionGroups = method_exists($listing, 'optionGroups') ? $listing->optionGroups()->with('options')->get() : collect();
    $tracksStock = method_exists($listing, 'tracksStock') ? $listing->tracksStock() : true;
    // price = ราคาออนไลน์ (ราคาร้าน + GP) · ร้านได้ราคาร้านเต็ม (GP บวกบนราคา ไม่หักจากร้าน) · ไม่มี VAT
    $price = (float) $listing->price;
    $storePrice = app(\App\Services\Pricing\PricingEngine::class)->storePriceOf($listing);
    $sellerGets = $storePrice;
    $details = [
        ['หมวดหมู่', $listing->category ? trim(($listing->category->icon ?? '').' '.$listing->category->name) : 'ไม่มีหมวด'],
        ['ความสด', $listing->freshness_level ?: '-'],
        ['ออร์แกนิก', $listing->is_organic ? 'ใช่' : 'ไม่ใช่'],
        ['ช่วงเวลาขาย', ($listing->available_from || $listing->available_until) ? trim(($listing->available_from ?? '').' – '.($listing->available_until ?? '')) : 'ตลอดวัน'],
        ['รัศมีส่ง', $listing->delivery_radius_km ? number_format((float) $listing->delivery_radius_km, 1).' กม.' : '-'],
        ['ลงขายผ่าน', ['web' => 'เว็บ', 'line' => 'LINE', 'app' => 'แอป', 'api' => 'แอป'][$listing->created_via] ?? ($listing->created_via ?: '-')],
        ['แคชแบ็ค', (float) $listing->cashback_percentage > 0 ? number_format((float) $listing->cashback_percentage, 2).'%' : ((float) $listing->cashback_amount > 0 ? '฿'.number_format((float) $listing->cashback_amount, 2) : 'ไม่มี')],
        ['ลงขายเมื่อ', $listing->created_at?->thaidate('j M Y H:i') ?? '-'],
        ['แก้ไขล่าสุด', $listing->updated_at?->thaidate('j M Y H:i') ?? '-'],
    ];
@endphp
<div class="flex flex-col gap-[18px]" x-data="{}">

    {{-- ===== หัวเรื่อง ===== --}}
    <x-royal.page-header :title="$listing->title" icon="fa-basket-shopping" :back="route('admin.fresh-market.listings')">
        @if ($listing->status !== 'active')
                <button type="button" class="tr-btn"
                        @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.listings.approve', $listing), 'title' => 'อนุมัติ / เปิดขาย', 'message' => (int) $listing->quantity_available > 0 ? 'สินค้าจะกลับมาแสดงให้ผู้ซื้อเห็น' : 'สินค้าหมดสต็อก ระบบจะตั้งเป็น "สินค้าหมด" จนกว่าร้านจะเติมของ', 'reason' => 'none', 'confirm' => 'อนุมัติ', 'tone' => 'ok', 'icon' => 'fa-circle-check']))">
                    <i class="fas fa-check" aria-hidden="true"></i> อนุมัติ / เปิดขาย
                </button>
            @endif
            @if ($listing->status !== 'suspended')
                <button type="button" class="tr-btn"
                        @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.listings.suspend', $listing), 'title' => 'ระงับสินค้า', 'message' => 'สินค้าจะถูกซ่อนจากผู้ซื้อทันที (ออเดอร์เดิมไม่ถูกยกเลิก)', 'reason' => 'optional', 'reasonLabel' => 'เหตุผล (บันทึกในประวัติ)', 'confirm' => 'ระงับสินค้า', 'tone' => 'bad', 'icon' => 'fa-ban']))">
                    <i class="fas fa-ban" aria-hidden="true"></i> ระงับสินค้า
                </button>
            @endif
    </x-royal.page-header>

    <div class="flex flex-wrap items-center gap-2 mb-4">
                    @include('admin.riders.partials.status', ['statusKind' => 'listing', 'statusValue' => $listing->status, 'statusLabel' => null])
                    @include('admin.riders.partials.pill', ['pillTone' => $isVisibleToBuyers ? 'ok' : 'mute', 'pillText' => $isVisibleToBuyers ? 'ผู้ซื้อเห็นอยู่' : 'ผู้ซื้อไม่เห็น', 'pillIcon' => $isVisibleToBuyers ? 'fa-eye' : 'fa-eye-slash', 'pillTitle' => null])
                
        <span class="text-sm w-full text-tr-muted">ร้าน @if ($listing->seller)<a href="{{ route('admin.fresh-market.sellers.show', $listing->seller_id) }}" class="w1-link">{{ $listing->seller->shop_name }}</a>@else - @endif
                    @if ($listing->slug) · <a href="{{ route('taladsod.listing', $listing->slug) }}" target="_blank" rel="noopener" class="w1-link">ดูหน้าร้าน <i class="fas fa-up-right-from-square text-xs"></i></a>@endif</span>
    </div>

    @if (! $isVisibleToBuyers)
        <div class="tr-card ![padding:12px_18px] ![border-left:4px_solid_var(--w-warn)] !text-[13px]">
            <i class="fas fa-circle-info [color:var(--w-warn)]"></i>
            ผู้ซื้อยังไม่เห็นสินค้านี้ เพราะ
            @if ($listing->status !== 'active') สถานะสินค้าไม่ใช่ "เปิดขาย"
            @elseif (! $listing->is_available) ร้านปิดการขายสินค้านี้ชั่วคราว
            @elseif ($tracksStock && (int) $listing->quantity_available <= 0) สินค้าหมดสต็อก
            @else ร้านถูกระงับ/ปิดร้าน หรือยังไม่ได้รับการยืนยัน
            @endif
        </div>
    @endif

    <div class="flex flex-wrap gap-[16px] items-start">
        {{-- รูป + ราคา --}}
        <div class="[flex:1_1_320px] min-w-0 flex flex-col gap-[16px]">
            <div class="tr-card !p-[14px]">
                @if (count($gallery) > 0)
                    <button class="border-0 p-0 [background:none] [cursor:zoom-in] w-full" type="button"
                            @click="$dispatch('w1-doc', @js(['items' => $gallery, 'index' => 0]))">
                        <img class="w-full [aspect-ratio:4/3] object-cover rounded-[16px] block [box-shadow:var(--raise)]" src="{{ $gallery[0]['url'] }}" alt="{{ $listing->title }}">
                    </button>
                    @if (count($gallery) > 1)
                        <div class="grid [grid-template-columns:repeat(5,minmax(0,1fr))] gap-[8px] mt-[10px]">
                            @foreach ($gallery as $galleryIndex => $image)
                                @continue($galleryIndex === 0)
                                <button class="border-0 p-0 [background:none] [cursor:zoom-in]" type="button" @click="$dispatch('w1-doc', @js(['items' => $gallery, 'index' => $galleryIndex]))">
                                    <img class="w-full [aspect-ratio:1] object-cover rounded-[10px] block" src="{{ $image['url'] }}" alt="" loading="lazy">
                                </button>
                            @endforeach
                        </div>
                    @endif
                @else
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [aspect-ratio:4/3] rounded-[16px] grid place-items-center text-tr-muted">
                        <span class="text-center"><i class="fas fa-image text-[30px] block mb-[6px]"></i> ไม่มีรูปสินค้า</span>
                    </div>
                @endif
            </div>

            <div class="tr-card !p-[18px]">
                <div class="text-base font-semibold mb-[10px]"><i class="fas fa-tag"></i> ราคาและส่วนแบ่ง</div>
                <div class="flex [align-items:baseline] gap-[10px] flex-wrap">
                    <span class="tr-num text-[28px] font-extrabold">฿{{ number_format($price, 2) }}</span>
                    <span class="text-tr-muted">/ {{ $listing->unit }}</span>
                    @if ($listing->compare_at_price && (float) $listing->compare_at_price > $price)
                        <span class="text-tr-muted [text-decoration:line-through]">฿{{ number_format((float) $listing->compare_at_price, 2) }}</span>
                        @include('admin.riders.partials.pill', ['pillTone' => 'bad', 'pillText' => 'ลด '.$listing->discount_percentage.'%', 'pillIcon' => null, 'pillTitle' => null])
                    @endif
                </div>
                @if ($gpRate !== null)
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:10px_12px] mt-[12px] grid [grid-template-columns:1fr_auto] [gap:5px_10px] text-[13px]">
                        <span class="text-tr-muted">ราคาร้าน (รับเองที่ร้าน)</span><b class="tr-num">฿{{ number_format($storePrice, 2) }}</b>
                        <span class="text-tr-muted">ค่า GP ตลาดไทยพร้อมตอนนี้ (บวกเฉพาะส่งไรเดอร์)</span><b class="tr-num">{{ rtrim(rtrim(number_format($gpRate, 2), '0'), '.') }}%</b>
                        <span class="text-tr-muted">ร้านได้รับต่อ 1 {{ $listing->unit }} (ทุกช่องทาง · ไม่มี VAT)</span><b class="tr-num">฿{{ number_format($sellerGets, 2) }}</b>
                    </div>
                @endif
                <div class="grid [grid-template-columns:repeat(3,minmax(0,1fr))] gap-[8px] mt-[12px] text-center">
                    @if ($tracksStock)
                        <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:10px_6px]"><div class="tr-num font-extrabold text-[18px]" style="{{ (int) $listing->quantity_available <= 0 ? 'color:var(--w-bad);' : '' }};">{{ number_format((int) $listing->quantity_available) }}</div><div class="text-xs text-tr-muted">คงเหลือ</div></div>
                    @else
                        <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:10px_6px]"><div class="font-extrabold text-[14px] [line-height:1.6]">ทำตามสั่ง</div><div class="text-xs text-tr-muted">ไม่ตัดสต็อก</div></div>
                    @endif
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:10px_6px]"><div class="tr-num font-extrabold text-[18px]">{{ number_format((int) $listing->order_count) }}</div><div class="text-xs text-tr-muted">ออเดอร์</div></div>
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:10px_6px]"><div class="tr-num font-extrabold text-[18px]">{{ number_format((int) $listing->view_count) }}</div><div class="text-xs text-tr-muted">เข้าชม</div></div>
                </div>
            </div>
        </div>

        {{-- รายละเอียด + ออเดอร์ --}}
        <div class="[flex:2_1_460px] min-w-0 flex flex-col gap-[16px]">
            @if ($optionGroups->isNotEmpty())
                <div class="tr-card !p-[20px]">
                    <div class="text-base font-semibold mb-[12px]"><i class="fas fa-list-check"></i> ตัวเลือกสินค้า</div>
                    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr))] gap-[12px]">
                        @foreach ($optionGroups as $group)
                            <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px]">
                                <div class="flex justify-between items-center gap-[8px] mb-[8px]">
                                    <b class="text-[13.5px]">{{ $group->name }}</b>
                                    @include('admin.riders.partials.pill', ['pillTone' => $group->is_required ? 'warn' : 'mute', 'pillText' => method_exists($group, 'ruleLabel') ? $group->ruleLabel() : ($group->is_required ? 'ต้องเลือก' : 'ไม่บังคับ'), 'pillIcon' => null, 'pillTitle' => null])
                                </div>
                                @foreach ($group->options as $option)
                                    <div class="flex justify-between gap-[8px] text-[13px] [padding:4px_0]" style="{{ $option->is_available ? '' : 'opacity:.55;' }};">
                                        <span>{{ $option->name }} @if (! $option->is_available)<span class="text-xs [color:var(--w-bad)]">(หมด)</span>@endif</span>
                                        <span class="tr-num text-tr-muted">{{ (float) $option->price_delta > 0 ? '+฿'.number_format((float) $option->price_delta, 2) : ((float) $option->price_delta < 0 ? '−฿'.number_format(abs((float) $option->price_delta), 2) : 'ราคาเดิม') }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="tr-card !p-[20px]">
                <div class="text-base font-semibold mb-[12px]"><i class="fas fa-circle-info"></i> รายละเอียดสินค้า</div>
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-[10px]">
                    @foreach ($details as [$detailLabel, $detailValue])
                        <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:10px_12px]">
                            <div class="text-xs text-tr-muted">{{ $detailLabel }}</div>
                            <div class="font-semibold text-[13px] [word-break:break-word]">{{ $detailValue }}</div>
                        </div>
                    @endforeach
                </div>
                @if (is_array($listing->tags) && count($listing->tags) > 0)
                    <div class="flex flex-wrap gap-[6px] mt-[12px]">
                        @foreach ($listing->tags as $tag)
                            <span class="tr-pill">#{{ $tag }}</span>
                        @endforeach
                    </div>
                @endif
                <div class="h-px bg-tr-line [margin:14px_0]"></div>
                <div class="text-[13px] [line-height:1.7] whitespace-pre-line">{{ $listing->description ?: 'ร้านไม่ได้ใส่คำอธิบาย' }}</div>
            </div>

            <div class="tr-card !p-0 !overflow-hidden">
                <div class="text-base font-semibold [padding:14px_18px]"><i class="fas fa-receipt"></i> ออเดอร์ล่าสุดของสินค้านี้</div>
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <tbody>
                            @forelse ($listing->orders as $order)
                                <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                    <td class="[padding:10px_18px]">
                                        <a href="{{ route('admin.fresh-market.orders.show', $order) }}" class="w1-link tr-num">#{{ $order->order_number }}</a>
                                        <div class="text-xs text-tr-muted">{{ $order->buyer?->name ?? '-' }} · {{ $order->created_at?->thaidate('j M H:i') }}</div>
                                    </td>
                                    <td class="tr-num [padding:10px_12px] text-right">× {{ $order->quantity }}</td>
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
</div>
@endsection
