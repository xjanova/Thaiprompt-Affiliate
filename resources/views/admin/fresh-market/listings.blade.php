{{--
 | สินค้าตลาดไทยพร้อม (admin.fresh-market.listings) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@listings: $listings (paginator, with seller, category), $categories (หมวดที่เปิดอยู่)
 | ตัวกรอง GET: status (draft|active|sold_out|expired|suspended), category_id, seller_id, search
 | การกระทำ: POST listings.approve (เปิดขาย/ของหมด→sold_out) / listings.suspend {reason?} ผ่านโมดัลยืนยัน
 | ใช้คอลัมน์จริง: main_image_url/images (ผ่าน primary_image), compare_at_price
--}}
@extends('layouts.admin-royal')

@section('title', 'สินค้าตลาดไทยพร้อม')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $listingStatuses = ['' => 'ทั้งหมด', 'active' => 'เปิดขาย', 'sold_out' => 'สินค้าหมด', 'suspended' => 'ถูกระงับ', 'draft' => 'แบบร่าง', 'expired' => 'หมดอายุ'];
    $sellerFilter = request('seller_id') ? \App\Models\FreshMarketSeller::withTrashed()->find((int) request('seller_id'), ['id', 'shop_name']) : null;
    $hasFilter = request()->hasAny(['status', 'category_id', 'seller_id', 'search']);
@endphp
<x-royal.page-header title="สินค้าตลาดไทยพร้อม" icon="fa-basket-shopping" sub="ตรวจสินค้า อนุมัติเปิดขาย หรือระงับสินค้าที่ไม่เหมาะสม" :back="route('admin.fresh-market.dashboard')" />

<div x-data="{}" class="space-y-4 md:space-y-5">

    {{-- ===== ตัวกรอง ===== --}}
    <section class="tr-card tr-card !p-0 !overflow-hidden">
        @php
            $trTabs = [];
            foreach ($listingStatuses as $value => $label) {
                $trTabs[] = ['label' => $label, 'href' => route('admin.fresh-market.listings', array_filter(['status' => $value, 'category_id' => request('category_id'), 'seller_id' => request('seller_id'), 'search' => request('search')])), 'active' => (string) request('status', '') === (string) $value, 'count' => $tabCounts[$value] ?? null];
            }
        @endphp
        <x-royal.tabs label="สถานะสินค้า" :items="$trTabs" />
        
        @if ($sellerFilter)
            <div class="text-[12.5px]">
                <span class="tr-pill"><i class="fas fa-store"></i> เฉพาะร้าน {{ $sellerFilter->shop_name }}</span>
                <a href="{{ route('admin.fresh-market.listings', array_filter(['status' => request('status'), 'category_id' => request('category_id'), 'search' => request('search')])) }}" class="w1-link ml-[6px]">เอาออก</a>
            </div>
        @endif
        <x-royal.toolbar :action="route('admin.fresh-market.listings')" search="search" placeholder="ค้นหาชื่อสินค้า">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <input type="hidden" name="seller_id" value="{{ request('seller_id') }}">
            <select name="category_id" class="tr-select">
                <option value="">ทุกหมวดหมู่</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>{{ $category->icon }} {{ $category->name }}</option>
                @endforeach
            </select>
            <x-slot:actions><span class="tr-hint">ทั้งหมด {{ number_format($listings->total()) }} รายการ</span></x-slot:actions>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>สินค้า</th>
                        <th class="num">ราคา</th>
                        <th>ร้าน</th>
                        <th class="num">คงเหลือ</th>
                        <th class="num">เข้าชม / ขาย</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($listings as $listing)
                        <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                            <td data-label="สินค้า">
                                <div class="flex items-center gap-[11px]">
                                    @if ($listing->primary_image)
                                        <img class="w-[46px] h-[46px] rounded-[12px] object-cover flex-none [box-shadow:var(--raise)]" src="{{ $listing->primary_image }}" alt="" loading="lazy">
                                    @else
                                        <span class="rounded-lg border border-tr-border bg-tr-sunken w-[46px] h-[46px] rounded-[12px] grid place-items-center text-tr-muted flex-none"><i class="fas fa-image"></i></span>
                                    @endif
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.fresh-market.listings.show', $listing) }}" class="w1-link text-tr-ink block max-w-[260px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $listing->title }}</a>
                                        <div class="text-xs text-tr-muted">
                                            {{ $listing->category ? trim(($listing->category->icon ?? '').' '.$listing->category->name) : 'ไม่มีหมวด' }}
                                            @if ($listing->is_organic) · <i class="fas fa-seedling" aria-hidden="true"></i> ออร์แกนิก @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="ราคา" class="num whitespace-nowrap">
                                <b>฿{{ number_format((float) $listing->price, 2) }}</b><span class="text-tr-muted"> / {{ $listing->unit }}</span>
                                @if ($listing->compare_at_price && (float) $listing->compare_at_price > (float) $listing->price)
                                    <div class="text-xs text-tr-muted [text-decoration:line-through]">฿{{ number_format((float) $listing->compare_at_price, 2) }}</div>
                                @endif
                            </td>
                            <td data-label="ร้าน">
                                @if ($listing->seller)
                                    <a href="{{ route('admin.fresh-market.sellers.show', $listing->seller_id) }}" class="w1-link">{{ $listing->seller->shop_name }}</a>
                                    @if ($listing->seller->is_suspended)
                                        <div>@include('admin.riders.partials.pill', ['pillTone' => 'bad', 'pillText' => 'ร้านถูกระงับ', 'pillIcon' => null, 'pillTitle' => null])</div>
                                    @elseif (! $listing->seller->is_verified)
                                        <div class="text-xs text-tr-muted">ร้านยังไม่ยืนยัน</div>
                                    @endif
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </td>
                            <td data-label="คงเหลือ" class="num">
                                <span style="{{ (int) $listing->quantity_available <= 0 ? 'color:var(--w-bad); font-weight:700;' : '' }}">{{ number_format((int) $listing->quantity_available) }}</span>
                            </td>
                            <td data-label="เข้าชม / ขาย" class="num text-tr-muted">{{ number_format((int) $listing->view_count) }} / {{ number_format((int) $listing->order_count) }}</td>
                            <td data-label="สถานะ">@include('admin.riders.partials.status', ['statusKind' => 'listing', 'statusValue' => $listing->status, 'statusLabel' => null])</td>
                            <td class="act">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                <a href="{{ route('admin.fresh-market.listings.show', $listing) }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-eye"></i> ดู</a>
                                @component('admin.users._row-menu')
                                @if ($listing->status !== 'active')
                                <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.listings.approve', $listing), 'title' => 'อนุมัติ / เปิดขาย '.$listing->title, 'message' => (int) $listing->quantity_available > 0 ? 'สินค้าจะกลับมาแสดงให้ผู้ซื้อเห็น' : 'สินค้าหมดสต็อก ระบบจะตั้งเป็น "สินค้าหมด" จนกว่าร้านจะเติมของ', 'reason' => 'none', 'confirm' => 'อนุมัติ', 'tone' => 'ok', 'icon' => 'fa-circle-check']))">
                                <i class="fas fa-check"></i> อนุมัติ / เปิดขาย
                                </button>
                                @endif
                                @if ($listing->status !== 'suspended')
                                <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.listings.suspend', $listing), 'title' => 'ระงับสินค้า '.$listing->title, 'message' => 'สินค้าจะถูกซ่อนจากผู้ซื้อทันที (ออเดอร์เดิมไม่ถูกยกเลิก)', 'reason' => 'optional', 'reasonLabel' => 'เหตุผล (บันทึกในประวัติ)', 'confirm' => 'ระงับสินค้า', 'tone' => 'bad', 'icon' => 'fa-ban']))"><i class="fas fa-ban"></i> ระงับสินค้า</button>
                                @endif
                                @endcomponent
                                </div>
                                </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty :title="($hasFilter ? 'ไม่พบสินค้าตามเงื่อนไขที่เลือก' : 'ยังไม่มีสินค้าในตลาดไทยพร้อม')" icon="fa-box-open" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($listings->hasPages())
        <div>{{ $listings->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
