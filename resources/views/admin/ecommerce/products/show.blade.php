@extends('layouts.admin-royal')

@section('title', $product->name)

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $row = 'display:flex; justify-content:space-between; gap:12px; font-size:13px; padding:7px 0; border-top:1px dashed color-mix(in srgb, var(--ink2) 16%, transparent);';

    // อัตรา GP ที่ใช้คิดเงินจริง (จาก PricingEngine — แหล่งเดียวกับตอนแบ่งเงิน)
    $gpInfo = null;
    try {
        $gpInfo = app(\App\Services\Pricing\PricingEngine::class)->gpRateInfoForProduct($product);
    } catch (\Throwable $e) {
        $gpInfo = null;
    }
    $gallery = collect([$product->primary_image_url])
        ->merge($product->images->map(fn ($img) => $img->url))
        ->filter()->unique()->values();
    $store = $product->store;
@endphp

@section('content')
<x-royal.page-header :title="$product->name" icon="fa-box" :back="route('admin.ecommerce.products.index')">
        <a href="{{ route('admin.ecommerce.products.edit', $product) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข / บล็อก</a>
    </x-royal.page-header>

    <div class="flex flex-wrap items-center gap-2 mb-4">
                @if($product->is_blocked)
                    <span class="tr-pill" style="{{ $pill($c['bad']) }}"><i class="fas fa-ban" aria-hidden="true"></i> ถูกบล็อก</span>
                @elseif($product->is_active)
                    <span class="tr-pill" style="{{ $pill($c['ok']) }}">เปิดขาย</span>
                @else
                    <span class="tr-pill" style="{{ $pill($c['mute']) }}">ปิดขาย</span>
                @endif
                @if($product->is_featured)<span class="tr-pill is-warning"><i class="fas fa-star" aria-hidden="true"></i> สินค้าแนะนำ</span>@endif
                @if($product->is_hidden)<span class="tr-pill">ซ่อนจากหน้าร้าน</span>@endif
                <span class="tr-pill tr-num">SKU: {{ $product->sku ?: '-' }}</span>
    </div>

<div class="space-y-4 md:space-y-5">

    {{-- ===== KPI ===== --}}
    @php
        $trStats = [];
        foreach ([
            ['ขายแล้ว', number_format((int) ($stats['total_sales'] ?? 0)).' ชิ้น', 'fa-cart-shopping', null],
            ['ยอดขายรวม', '฿'.number_format((float) ($stats['total_revenue'] ?? 0), 2), 'fa-sack-dollar', $c['ok']],
            ['รีวิว', number_format((int) ($stats['total_reviews'] ?? 0)), 'fa-comments', $c['info']],
            ['คะแนนเฉลี่ย', number_format((float) ($stats['average_rating'] ?? 0), 1).' ★', 'fa-star', $c['warn']],
        ] as [$label, $value, $icon, $color]) {
            $trStats[] = ['label' => $label, 'value' => $value, 'icon' => $icon, 'tone' => collect(['danger', 'warning', 'success', 'info'])->first(fn ($t) => str_contains((string) $color, $t))];
        }
    @endphp
    <x-royal.stats :items="$trStats" />

    @if($product->source_hidden_at)
        <x-royal.alert tone="warning">พักขายตั้งแต่ {{ $product->source_hidden_at->timezone('Asia/Bangkok')->format('d/m/Y H:i') }} น. เพราะ Lazada ไม่ยืนยันว่ายังมีของ จะกลับมาเองเมื่อมีของ <a class="tr-link" href="{{ route('admin.lazada-hub.link-stock.index', ['q' => $product->external_product_id]) }}">ดูหรือสั่งให้แสดงต่อ</a></x-royal.alert>
    @endif

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr))] gap-[16px] items-start">
        {{-- รูปสินค้า --}}
        <div class="tr-card p-5" x-data="{ active: 0 }">
            @if($gallery->isNotEmpty())
                <div class="rounded-lg border border-tr-border bg-tr-sunken rounded-[18px] overflow-hidden [aspect-ratio:1/1]">
                    @foreach($gallery as $i => $src)
                        <img x-show="active === {{ $i }}" @if($i > 0) x-cloak @endif src="{{ $src }}" alt="{{ $product->name }}" loading="lazy" class="w-full h-full object-cover">
                    @endforeach
                </div>
                @if($gallery->count() > 1)
                    <div class="flex gap-[8px] flex-wrap mt-[10px]">
                        @foreach($gallery as $i => $src)
                            <button class="border-0 p-0 cursor-pointer rounded-[11px] overflow-hidden w-[54px] h-[54px]" type="button" @click="active = {{ $i }}"
                                    :style="{ boxShadow: active === {{ $i }} ? '0 0 0 2px var(--accent1)' : 'var(--raise)' }">
                                <img class="w-full h-full object-cover" src="{{ $src }}" alt="" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
            @else
                <div class="rounded-lg border border-tr-border bg-tr-sunken [aspect-ratio:1/1] rounded-[18px] grid place-items-center text-tr-muted">
                    <div class="text-center"><i class="fas fa-image text-[36px] [opacity:.5]"></i><div class="text-[12.5px] mt-[6px]">ยังไม่มีรูปสินค้า</div></div>
                </div>
            @endif
        </div>

        {{-- ข้อมูลสินค้า --}}
        <div class="flex flex-col gap-[16px]">
            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-[6px]"><i class="fas fa-tag [color:var(--accent1)]"></i> ราคาและสต็อก</div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ราคาขาย</span><span class="tr-num font-extrabold text-[16px] [color:var(--deep1)]">฿{{ number_format((float) $product->price, 2) }}</span></div>
                @if($product->shown_compare_at_price)
                    <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ราคาก่อนลด</span><span class="tr-num [text-decoration:line-through] text-tr-muted">฿{{ number_format((float) $product->shown_compare_at_price, 2) }}</span></div>
                @endif
                @if((float) $product->cost_price > 0)
                    <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ต้นทุน</span><span class="tr-num">฿{{ number_format((float) $product->cost_price, 2) }}</span></div>
                @endif
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">สต็อก</span>
                    <span class="tr-num font-bold">{{ $product->track_inventory ? number_format((int) $product->stock_quantity).' ชิ้น' : 'ไม่นับสต็อก' }}</span>
                </div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">หมวดหมู่</span><span>{{ $product->category?->name ?? 'ไม่ระบุ' }}</span></div>
            </div>

            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-[6px]"><i class="fas fa-percent [color:var(--accent1)]"></i> ค่า GP ที่ใช้คิดเงินจริง</div>
                @if($gpInfo)
                    <div class="flex [align-items:baseline] gap-[10px] mt-[6px]">
                        <span class="tr-num text-[28px] font-extrabold [color:var(--deep1)]">{{ rtrim(rtrim(number_format((float) $gpInfo['rate'], 2), '0'), '.') }}%</span>
                        <span class="text-[12.5px] text-tr-muted">{{ $gpInfo['label_th'] }}</span>
                    </div>
                    @if(!empty($gpInfo['clamped']))<div class="text-[12px] [color:var(--tr-warning)]">ปรับขึ้นเป็นอัตราขั้นต่ำของแพลตฟอร์ม</div>@endif
                @else
                    <div class="text-[13px] text-tr-muted">คำนวณอัตรา GP ไม่ได้ในขณะนี้</div>
                @endif
                <div class="text-xs text-tr-muted mt-[8px]">ค่า "คอมมิชชั่น" ที่ผู้ขายกรอกเองไม่ถูกใช้คิดเงิน — แก้อัตราเฉพาะสินค้าได้ที่หน้าแก้ไข</div>
            </div>

            <div class="tr-card p-5">
                <div class="text-base font-semibold mb-[6px]"><i class="fas fa-store [color:var(--accent1)]"></i> ร้านและผู้ขาย</div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ร้าน</span>
                    @if($store)
                        <a class="[color:var(--deep1)]" href="{{ route('admin.storefront.vendor-stores.show', $store) }}">{{ $store->store_name }}</a>
                    @else
                        <span>-</span>
                    @endif
                </div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ผู้ขาย</span><span>{{ $product->seller?->name ?? '-' }}</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">สร้างเมื่อ</span><span class="tr-num">{{ $product->created_at?->format('d/m/Y H:i') }}</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">แก้ไขล่าสุด</span><span class="tr-num">{{ $product->updated_at?->diffForHumans() }}</span></div>
            </div>
        </div>
    </div>

    @include('admin.partials.product-options', ['optionEditRoute' => 'admin.ecommerce.products.edit'])

    @if($product->is_blocked)
        <div class="tr-card ![border-left:4px_solid_var(--tr-danger)] p-5">
            <div class="text-base font-semibold [color:var(--tr-danger)]"><i class="fas fa-ban" aria-hidden="true"></i> สินค้านี้ถูกบล็อก</div>
            <div class="text-[13px] mt-[6px]">เหตุผล: {{ $product->block_reason ?: '-' }}</div>
            @if($product->blocked_at)<div class="text-[12px] text-tr-muted">เมื่อ {{ $product->blocked_at->format('d/m/Y H:i') }}</div>@endif
        </div>
    @endif

    @if($product->short_description || $product->description)
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[8px]"><i class="fas fa-align-left [color:var(--accent1)]"></i> รายละเอียดสินค้า</div>
            @if($product->short_description)<div class="font-semibold text-[13.5px] mb-[8px]">{{ $product->short_description }}</div>@endif
            <div class="text-[13px] [line-height:1.75] whitespace-pre-line [overflow-wrap:anywhere]">{{ $product->description }}</div>
        </div>
    @endif

    {{-- ===== รีวิว ===== --}}
    <div class="tr-card p-5">
        <div class="text-base font-semibold mb-[10px]"><i class="fas fa-star [color:var(--accent1)]"></i> รีวิวล่าสุด</div>
        @forelse($product->reviews->sortByDesc('created_at')->take(10) as $review)
            <div class="[padding:10px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_18%,transparent)]">
                <div class="flex justify-between gap-[8px] flex-wrap text-[13px]">
                    <span><strong>{{ $review->user?->name ?? 'ผู้ใช้' }}</strong> <span class="[color:var(--tr-warning)]">{{ str_repeat('★', (int) $review->rating) }}</span><span class="text-tr-muted">{{ str_repeat('☆', max(0, 5 - (int) $review->rating)) }}</span></span>
                    <span class="tr-num text-[12px] text-tr-muted">{{ $review->created_at?->format('d/m/Y') }}</span>
                </div>
                @if($review->comment)<div class="text-[13px] mt-[4px] [overflow-wrap:anywhere]">{{ $review->comment }}</div>@endif
            </div>
        @empty
            <div class="text-[13px] text-tr-muted">ยังไม่มีรีวิว</div>
        @endforelse
        @if($product->reviews->count() > 10)
            <a class="inline-block mt-[8px] text-[12.5px] [color:var(--deep1)]" href="{{ route('admin.ecommerce.reviews.index', ['search' => $product->name]) }}">ดูรีวิวทั้งหมด →</a>
        @endif
    </div>

    {{-- ===== ลบสินค้า ===== --}}
    <div class="flex justify-end">
        <form method="POST" action="{{ route('admin.ecommerce.products.delete', $product) }}"
              data-confirm="{{ 'ลบสินค้า "'.$product->name.'" ?' }}" data-confirm-tone="danger">
            @csrf
            @method('DELETE')
            <button type="submit" class="tr-btn tr-btn-sm ![color:var(--tr-danger)]"><i class="fas fa-trash"></i> ลบสินค้านี้</button>
        </form>
    </div>
</div>
@endsection
