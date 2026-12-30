@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'ร้าน ' . $store->store_name)

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'violet' => 'var(--tr-gold-ink)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:color-mix(in srgb, {$color} 62%, var(--tr-ink));";
    $row = 'display:flex; justify-content:space-between; gap:12px; font-size:13px; padding:7px 0; border-top:1px dashed color-mix(in srgb, var(--ink2) 16%, transparent);';
    $th = 'padding:10px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); white-space:nowrap;';
    $td = 'padding:10px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $money = fn ($v) => '฿' . number_format((float) $v, 2);
    $statusMeta = [
        'active' => ['เปิดอยู่', $c['ok']],
        'pending' => ['รออนุมัติ', $c['warn']],
        'suspended' => ['ถูกระงับ', $c['bad']],
        'closed' => [$store->user ? 'ปิดถาวร · ใบสมัครถูกปฏิเสธ' : 'ปิดถาวร · บัญชีเจ้าของถูกลบ', $c['mute']],
    ];
    [$sLabel, $sColor] = $statusMeta[$store->status] ?? [$store->status ?: 'ไม่ระบุ', $c['mute']];
    $owner = $store->user;
    $recentOrders = $recentOrders ?? collect();
    $earnings = $earnings ?? null;

    // อัตรา GP ที่สินค้าของร้านนี้จะโดนจริง (ใช้สินค้าจำลองของร้าน)
    $gpInfo = null;
    try {
        $probe = new \App\Models\Product();
        $probe->seller_id = $store->user_id;
        $probe->store_id = $store->id;
        $gpInfo = app(\App\Services\Pricing\PricingEngine::class)->gpRateInfoForProduct($probe);
    } catch (\Throwable $e) {
        $gpInfo = null;
    }
    // ถูกระงับ = เปิดคืนได้ · ปิดถาวร (closed) = ใบสมัครถูกปฏิเสธ หรือเจ้าของลบบัญชีตาม PDPA → ไม่มีปุ่มเปิดร้าน
    $isBlocked = $store->status === 'suspended';
    $isClosed = $store->status === 'closed';
    $ownerDeleted = $isClosed && ! $store->user;
@endphp

@section('content')
<x-royal.page-header :title="$store->store_name" icon="fa-store" :back="route('admin.storefront.vendor-stores.index')">
        @if($store->store_slug && \Illuminate\Support\Facades\Route::has('store.show'))
                    <a href="{{ route('store.show', $store->store_slug) }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> ดูหน้าร้าน</a>
                @endif
                <a href="{{ route('admin.storefront.vendor-stores.edit', $store) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข / แพ็กเกจ</a>
    </x-royal.page-header>

    <div class="flex flex-wrap items-center gap-2 mb-4">
        @if($store->logo_url)
            <img src="{{ $store->logo_url }}" alt="" class="w-12 h-12 rounded-xl object-cover flex-none">
        @endif
                        <span class="tr-pill" style="{{ $pill($sColor) }}">{{ $sLabel }}</span>
                        <span class="tr-pill" style="{{ $pill($store->is_active ? $c['ok'] : $c['mute']) }}">{{ $store->is_active ? 'เปิดขาย' : 'ปิดขาย' }}</span>
                        @if($store->is_verified)<span class="tr-pill" style="{{ $pill($c['info']) }}"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันแล้ว</span>@endif
                        @if($store->is_featured_home)<span class="tr-pill is-warning"><i class="fas fa-star" aria-hidden="true"></i> ร้านแนะนำ</span>@endif
                        <span class="tr-pill tr-num">{{ $store->store_slug }}</span>
    </div>

<div class="space-y-4 md:space-y-5">

    {{-- ===== คำขอเปิดร้าน (รออนุมัติ) ===== --}}
    @if($store->status === 'pending')
        <div class="tr-card ![border-left:4px_solid_var(--tr-warning)] p-5" x-data="{ showReject: false, busy: false }">
            <div class="text-base font-semibold"><i class="fas fa-hourglass-half" aria-hidden="true"></i> ร้านนี้รออนุมัติ</div>
            <div class="text-[12.5px] text-tr-muted mt-[4px]">อนุมัติแล้วเจ้าของจะได้บทบาทผู้ขายและเข้าหลังร้านได้ทันที</div>
            <div class="flex gap-[10px] flex-wrap mt-[12px]">
                <form method="POST" action="{{ route('admin.seller-applications.approve', $store->id) }}"
                      data-confirm="{{ 'อนุมัติร้าน '.$store->store_name.' ?' }}" @submit="busy = true">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary" :disabled="busy"><i class="fas fa-check"></i> อนุมัติ</button>
                </form>
                <button type="button" class="tr-btn tr-btn-sm" @click="showReject = !showReject"><i class="fas fa-xmark"></i> ปฏิเสธ</button>
            </div>
            <form x-show="showReject" x-cloak method="POST" action="{{ route('admin.seller-applications.reject', $store->id) }}" class="flex mt-[12px] gap-[10px] flex-wrap items-start"
 @submit="busy = true">
                @csrf
                <textarea name="reason" rows="2" maxlength="500" required class="tr-textarea !flex-1 !min-w-[220px]" placeholder="เหตุผลที่ปฏิเสธ (ผู้สมัครจะเห็น)"></textarea>
                <button type="submit" class="tr-btn tr-btn-sm ![background:var(--tr-danger-fill)] !text-white" :disabled="busy">ยืนยันปฏิเสธ</button>
            </form>
        </div>
    @endif

    {{-- ===== KPI ===== --}}
    @php
        $trStats = [];
        foreach ([
            ['สินค้า', number_format((int) ($stats['products_count'] ?? 0)), 'fa-box', null, route('admin.ecommerce.products.index', ['store_id' => $store->id])],
            ['ออเดอร์', number_format((int) ($stats['orders_count'] ?? 0)), 'fa-receipt', $c['info'], null],
            ['ยอดขาย (ชำระแล้ว)', $money($stats['total_revenue'] ?? 0), 'fa-sack-dollar', $c['ok'], null],
            ['คะแนนรีวิว', number_format((float) ($stats['avg_rating'] ?? 0), 1).' ★ ('.number_format((int) ($stats['reviews_count'] ?? 0)).')', 'fa-star', $c['warn'], null],
        ] as [$label, $value, $icon, $color, $url]) {
            $trStats[] = ['label' => $label, 'value' => $value, 'icon' => $icon, 'href' => $url, 'tone' => collect(['danger', 'warning', 'success', 'info'])->first(fn ($t) => str_contains((string) $color, $t))];
        }
    @endphp
    <x-royal.stats :items="$trStats" />

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr))] gap-[16px] items-start">
        {{-- ส่วนแบ่งรายได้ --}}
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[8px]"><i class="fas fa-scale-balanced [color:var(--accent1)]"></i> GP และรายได้ของร้าน</div>
            @if($gpInfo)
                <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px] mb-[10px]">
                    <div class="flex [align-items:baseline] gap-[10px] flex-wrap">
                        <span class="tr-num text-[24px] font-extrabold [color:var(--deep1)]">{{ rtrim(rtrim(number_format((float) $gpInfo['rate'], 2), '0'), '.') }}%</span>
                        <span class="text-[12.5px] text-tr-muted">{{ $gpInfo['label_th'] }}</span>
                    </div>
                    <div class="text-xs text-tr-muted mt-[3px]">อัตรา GP ที่สินค้าทั่วไปของร้านนี้โดนตอนนี้ (สินค้าที่แอดมินตั้งอัตราเฉพาะจะต่างออกไป)</div>
                    <div class="text-[12.5px] mt-[8px]"><i class="fas fa-gift" aria-hidden="true"></i>
                        {{ $gpFreeUntil ? 'ฟรีค่า GP ถึง '.$gpFreeUntil->format('d/m/Y').($gpFreeUntil->isPast() ? ' (จบแล้ว)' : '') : 'ยังไม่ได้เริ่มเดือนฟรีค่า GP' }}
                        · <a href="{{ route('admin.storefront.vendor-stores.edit', $store) }}" class="[color:var(--deep1)] font-semibold">เปลี่ยนวัน</a></div>
                </div>
            @endif
            @if($earnings)
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ยอดขายที่แบ่งเงินแล้ว</span><span class="tr-num">{{ $money($earnings['gross']) }}</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">GP ที่แพลตฟอร์มได้</span><span class="tr-num [color:var(--tr-info)]">{{ $money($earnings['gp']) }}</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">VAT ที่หัก</span><span class="tr-num">{{ $money($earnings['vat']) }}</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ค่าแนะนำ (กองทุน)</span><span class="tr-num">{{ $money($earnings['pool']) }}</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">รอโอนให้ร้าน</span><span class="tr-num [color:var(--tr-warning)] font-bold">{{ $money($earnings['pending']) }}</span></div>
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">โอนเข้ากระเป๋าแล้ว</span><span class="tr-num [color:var(--tr-success)] font-bold">{{ $money($earnings['paid']) }}</span></div>
            @endif
        </div>

        {{-- ข้อมูลร้าน --}}
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[8px]"><i class="fas fa-id-card [color:var(--accent1)]"></i> ข้อมูลร้านและเจ้าของ</div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">เจ้าของ</span>
                <span class="text-right">
                    @if($owner)
                        <a class="[color:var(--deep1)]" href="{{ route('admin.users.show', $owner->id) }}">{{ $owner->name }}</a>
                        <div class="text-xs text-tr-muted">{{ $owner->email }}</div>
                    @else
                        ไม่พบบัญชี
                    @endif
                </span>
            </div>
            @if($owner)
                <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">KYC เจ้าของ</span><span class="tr-pill {{ $owner->kyc_status === 'approved' ? 'is-warning' : '' }}">{{ $owner->kyc_status ?? 'ยังไม่ส่ง' }}</span></div>
            @endif
            <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ประเภทธุรกิจ</span><span>{{ $store->business_type === 'company' ? 'นิติบุคคล' : 'บุคคลธรรมดา' }}{{ $store->company_name ? ' · '.$store->company_name : '' }}</span></div>
            @if($store->tax_id)<div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">เลขผู้เสียภาษี</span><span class="tr-num">{{ $store->tax_id }}</span></div>@endif
            <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">จด VAT</span><span class="text-right">{{ $store->vat_registered ? 'จดแล้ว' : 'ไม่ได้จด' }}<span class="block text-xs text-tr-muted">{{ \App\Support\Shop\ShopVatNote::for((bool) $store->vat_registered)['note'] }}</span></span></div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">แพ็กเกจ</span><span>{{ $store->package?->display_name ?? $store->package?->package_name ?? 'ไม่มี' }}{{ $store->subscription_status ? ' · '.$store->subscription_status : '' }}</span></div>
            @if($store->subscription_expires_at)<div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">หมดอายุแพ็กเกจ</span><span class="tr-num">{{ $store->subscription_expires_at->format('d/m/Y') }}</span></div>@endif
            <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ติดต่อ</span><span class="text-right">{{ $store->store_phone ?: '-' }}<div class="text-xs text-tr-muted">{{ $store->store_email }}</div></span></div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ที่อยู่</span><span class="text-right max-w-[60%]">{{ trim(implode(' ', array_filter([$store->store_address, $store->store_city, $store->store_state, $store->store_postal_code]))) ?: '-' }}</span></div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">ส่งของด่วน / ไรเดอร์ของ POS</span>
                <span class="text-right">
                    {{ $store->rider_delivery_enabled ? 'เปิด' : 'ปิด' }}
                    <div class="text-xs text-tr-muted">{{ $store->hasPickupLocation() ? 'ตั้งจุดรับของแล้ว' : 'ยังไม่ตั้งจุดรับของ' }}</div>
                </span>
            </div>
            <div class="flex justify-between gap-[12px] text-[13px] [padding:7px_0] [border-top:1px_dashed_color-mix(in_srgb,var(--ink2)_16%,transparent)]"><span class="text-tr-muted">สมัครเมื่อ</span><span class="tr-num">{{ $store->created_at?->format('d/m/Y') }}</span></div>
        </div>
    </div>

    {{-- ===== ระงับ / เปิดร้าน ===== --}}
    @if($store->status !== 'pending' && ! $store->isPlatformStore())
        <div class="tr-card p-5" style="border-left:4px solid {{ $isBlocked ? $c['bad'] : ($isClosed ? $c['mute'] : 'transparent') }};" x-data="{ open: false, busy: false }">
            @if($isBlocked)
                <div class="text-base font-semibold [color:var(--tr-danger)]"><i class="fas fa-ban" aria-hidden="true"></i> ร้านนี้ถูกระงับอยู่</div>
                <div class="text-[13px] mt-[6px]">เหตุผล: {{ $store->suspension_reason ?: '-' }}</div>
                <form class="mt-[12px]" method="POST" action="{{ route('admin.storefront.vendor-stores.unsuspend', $store) }}"
                      data-confirm="{{ 'เปิดร้าน '.$store->store_name.' ให้กลับมาขายได้?' }}" @submit="busy = true">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary" :disabled="busy"><i class="fas fa-lock-open"></i> ยกเลิกการระงับ / เปิดร้าน</button>
                </form>
            @elseif($isClosed)
                <div class="text-base font-semibold text-tr-muted"><i class="fas fa-store-slash"></i> ร้านนี้ปิดถาวร</div>
                @if($ownerDeleted)
                    <div class="text-[13px] mt-[6px] [line-height:1.6]">เจ้าของร้านลบบัญชีแล้ว (PDPA) — ร้านนี้เปิดขายหรือกลับมาแสดงต่อสาธารณะไม่ได้</div>
                @else
                    <div class="text-[13px] mt-[6px] [line-height:1.6]">ใบสมัครเปิดร้าน e-commerce ถูกปฏิเสธ · เหตุผล: {{ $store->suspension_reason ?: '-' }}</div>
                    <div class="text-[12px] text-tr-muted mt-[6px] [line-height:1.6]">
                        ถ้าจะให้เปิดร้าน ผู้สมัครต้องแก้ไขและยื่นคำขอใหม่ แล้วอนุมัติผ่านหน้าคำขอเปิดร้าน (ได้บทบาทผู้ขายและแพ็กเกจครบ)
                    </div>
                    <a href="{{ route('admin.seller-applications.index') }}" class="tr-btn tr-btn-sm !mt-[10px]"><i class="fas fa-inbox"></i> ไปหน้าคำขอเปิดร้าน</a>
                @endif
            @else
                <div class="flex justify-between gap-[12px] flex-wrap items-center">
                    <div>
                        <div class="text-base font-semibold"><i class="fas fa-shield-halved [color:var(--accent1)]"></i> ระงับร้าน</div>
                        <div class="text-[12.5px] text-tr-muted mt-[3px]">ร้านจะขายและเข้าหลังร้านไม่ได้จนกว่าจะเปิดอีกครั้ง เจ้าของร้านได้รับแจ้งพร้อมเหตุผล</div>
                    </div>
                    <button type="button" class="tr-btn tr-btn-sm ![color:var(--tr-danger)]" @click="open = !open"><i class="fas fa-ban"></i> ระงับร้านนี้</button>
                </div>
                <form x-show="open" x-cloak method="POST" action="{{ route('admin.storefront.vendor-stores.suspend', $store) }}" class="flex mt-[12px] gap-[10px] flex-wrap items-start"

                      data-confirm="{{ 'ยืนยันระงับร้าน '.$store->store_name.' ?' }}" data-confirm-tone="danger" @submit="busy = true">
                    @csrf
                    <textarea name="reason" rows="2" minlength="5" maxlength="500" required class="tr-textarea !flex-1 !min-w-[220px]" placeholder="เหตุผลที่ระงับ (เจ้าของร้านจะเห็น)">{{ old('reason') }}</textarea>
                    <button type="submit" class="tr-btn tr-btn-sm ![background:var(--tr-danger-fill)] !text-white" :disabled="busy">ยืนยันระงับ</button>
                </form>
            @endif
        </div>
    @endif

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,380px),1fr))] gap-[16px]">
        {{-- ออเดอร์ล่าสุด --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[padding:14px_18px] [box-shadow:var(--inset-sm)]"><div class="text-base font-semibold">ออเดอร์ล่าสุด</div></div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <tbody>
                        @forelse($recentOrders as $order)
                            <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                                <td class="[padding:10px_14px] text-[13px] text-tr-ink [vertical-align:middle]">
                                    <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="tr-num font-bold [color:var(--deep1)] no-underline">#{{ $order->order_number }}</a>
                                    <div class="text-xs text-tr-muted">{{ $order->user?->name ?? '-' }} · {{ $order->created_at?->format('d/m H:i') }}</div>
                                </td>
                                <td class="[padding:10px_14px] text-[13px] text-tr-ink [vertical-align:middle] text-right whitespace-nowrap">
                                    <div class="tr-num font-bold">{{ $money($order->total_amount) }}</div>
                                    <span class="tr-pill">{{ $order->status_label }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="p-[30px] text-center text-tr-muted">ร้านนี้ยังไม่มีออเดอร์</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- สินค้าล่าสุด --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[padding:14px_18px] flex justify-between items-center [box-shadow:var(--inset-sm)]">
                <div class="text-base font-semibold">สินค้าล่าสุด</div>
                <a class="text-[12.5px] [color:var(--deep1)]" href="{{ route('admin.ecommerce.products.index', ['store_id' => $store->id]) }}">ดูทั้งหมด →</a>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สินค้า</th><th class="num">ราคา</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @forelse($store->products as $product)
                            <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                                <td data-label="สินค้า">
                                    <a class="text-tr-ink no-underline flex items-center gap-[8px]" href="{{ route('admin.ecommerce.products.show', $product) }}">
                                        @if($product->primary_image_url)
                                            <img class="w-[34px] h-[34px] rounded-[9px] object-cover flex-none" src="{{ $product->primary_image_url }}" alt="" loading="lazy">
                                        @endif
                                        <span class="max-w-[200px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $product->name }}</span>
                                    </a>
                                </td>
                                <td data-label="ราคา" class="num">{{ $money($product->price) }}</td>
                                <td data-label="สถานะ">
                                    @if($product->is_blocked)
                                        <span class="tr-pill" style="{{ $pill($c['bad']) }}">บล็อก</span>
                                    @else
                                        <span class="tr-pill" style="{{ $pill($product->is_active ? $c['ok'] : $c['mute']) }}">{{ $product->is_active ? 'เปิดขาย' : 'ปิด' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty title="ยังไม่มีสินค้า" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if($store->store_description)
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[8px]"><i class="fas fa-align-left [color:var(--accent1)]"></i> คำอธิบายร้าน</div>
            <div class="text-[13px] [line-height:1.7] whitespace-pre-line [overflow-wrap:anywhere]">{{ $store->store_description }}</div>
        </div>
    @endif

    {{-- ===== ลบร้าน ===== --}}
    @unless($store->isPlatformStore())
        <div class="flex justify-end">
            <form method="POST" action="{{ route('admin.storefront.vendor-stores.destroy', $store) }}"
                  data-confirm="{{ 'ลบร้าน '.$store->store_name.' ? (ซ่อนร้านออกจากระบบ กู้คืนได้จากฐานข้อมูลเท่านั้น) — ถ้าต้องการหยุดชั่วคราวให้ใช้ ระงับร้าน แทน' }}" data-confirm-tone="danger">
                @csrf
                @method('DELETE')
                <button type="submit" class="tr-btn tr-btn-sm ![color:var(--tr-danger)]"><i class="fas fa-trash"></i> ลบร้าน</button>
            </form>
        </div>
    @endunless
</div>
@endsection
