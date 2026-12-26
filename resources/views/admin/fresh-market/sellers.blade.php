{{--
 | ผู้ขายตลาดไทยพร้อม (admin.fresh-market.sellers) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@sellers: $sellers (paginator, with user, withCount listings/orders)
 | ตัวกรอง GET: status (active|suspended|unverified|verified|promo), search
 | สถานะร้านใช้ $seller->status_key (suspended|inactive|unverified|active) — ไม่มีคอลัมน์ status จริง
 | การกระทำ: POST sellers.verify / sellers.suspend {reason?} / sellers.activate (ผ่านโมดัลยืนยัน)
--}}
@extends('layouts.admin-royal')

@section('title', 'ผู้ขายตลาดไทยพร้อม')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $statusFilters = ['' => 'ทั้งหมด', 'active' => 'เปิดขาย', 'unverified' => 'รอยืนยัน', 'verified' => 'ยืนยันแล้ว', 'promo' => 'ขึ้นก่อน', 'suspended' => 'ถูกระงับ'];
    $hasFilter = request()->hasAny(['status', 'search']);
@endphp
<x-royal.page-header title="ผู้ขายตลาดไทยพร้อม" icon="fa-store" sub="ยืนยันร้าน ระงับร้านที่ผิดกฎ และดูยอดขาย/ค่า GP ค้างของแต่ละร้าน" :back="route('admin.fresh-market.dashboard')" />

<div x-data="{}" class="space-y-4 md:space-y-5">

    {{-- ===== ตัวกรอง ===== --}}
    <section class="tr-card tr-card !p-0 !overflow-hidden">
        @php
            $trTabs = [];
            foreach ($statusFilters as $value => $label) {
                $trTabs[] = ['label' => $label, 'href' => route('admin.fresh-market.sellers', array_filter(['status' => $value, 'search' => request('search')])), 'active' => (string) request('status', '') === (string) $value, 'count' => $tabCounts[$value] ?? null, 'hot' => $value === 'unverified'];
            }
        @endphp
        <x-royal.tabs label="สถานะร้าน" :items="$trTabs" />
        <x-royal.toolbar :action="route('admin.fresh-market.sellers')" search="search" placeholder="ชื่อร้าน เบอร์โทร หรือชื่อเจ้าของ">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <x-slot:actions><span class="tr-hint">ทั้งหมด {{ number_format($sellers->total()) }} ร้าน</span></x-slot:actions>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ร้าน</th>
                        <th>เจ้าของ / ติดต่อ</th>
                        <th class="num">สินค้า / ออเดอร์</th>
                        <th class="num">ขายสำเร็จ</th>
                        <th class="text-center">คะแนน</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sellers as $seller)
                        <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                            <td data-label="ร้าน">
                                <div class="flex items-center gap-[10px]">
                                    <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[38px] h-[38px] rounded-[50%] font-extrabold">{{ mb_substr($seller->shop_name ?: 'ร', 0, 1) }}</span>
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.fresh-market.sellers.show', $seller) }}" class="w1-link text-tr-ink">{{ $seller->shop_name }}</a>
                                        <div class="text-xs text-tr-muted">#{{ $seller->id }} · สมัคร {{ $seller->created_at?->thaidate('j M Y') }}</div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="เจ้าของ / ติดต่อ">
                                <div>{{ $seller->user?->name ?? '-' }}</div>
                                <div class="text-xs text-tr-muted">
                                    @if ($seller->phone)<a href="tel:{{ $seller->phone }}" class="w1-link">{{ $seller->phone }}</a>@else - @endif
                                    · {{ collect([$seller->district, $seller->province])->filter()->implode(', ') ?: 'ไม่ระบุพื้นที่' }}
                                </div>
                            </td>
                            <td data-label="สินค้า / ออเดอร์" class="num">
                                <a href="{{ route('admin.fresh-market.listings', ['seller_id' => $seller->id]) }}" class="w1-link">{{ number_format((int) $seller->listings_count) }}</a>
                                <span class="text-tr-muted">/ {{ number_format((int) $seller->orders_count) }}</span>
                            </td>
                            <td data-label="ขายสำเร็จ" class="num">
                                {{ number_format((int) $seller->total_sales) }} ออเดอร์
                                <div class="text-xs text-tr-muted">฿{{ number_format((float) $seller->total_revenue, 2) }}</div>
                            </td>
                            <td class="text-center whitespace-nowrap" data-label="คะแนน">
                                @if ((int) $seller->rating_count > 0)
                                    <i class="fas fa-star [color:var(--accent1)]"></i> {{ number_format((float) $seller->rating_average, 1) }}
                                    <span class="text-xs text-tr-muted">({{ number_format((int) $seller->rating_count) }})</span>
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </td>
                            <td data-label="สถานะ">
                                <div class="flex flex-col items-start gap-[4px]">
                                    @include('admin.riders.partials.status', ['statusKind' => 'seller', 'statusValue' => $seller->status_key, 'statusLabel' => null])
                                    @if ($seller->is_verified && $seller->status_key !== 'unverified')
                                        <span class="text-xs text-tr-muted"><i class="fas fa-certificate"></i> ยืนยันแล้ว</span>
                                    @endif
                                    @if ($seller->promo_type)
                                        <span class="text-xs text-tr-muted"><i class="fas fa-bullhorn"></i> {{ \App\Models\FreshMarketSeller::PROMO_LABELS[$seller->promo_type] ?? $seller->promo_type }}{{ $seller->activePromo() ? '' : ($seller->promo_starts_at?->isFuture() ? ' (ยังไม่เริ่ม)' : ' (หมดเวลา)') }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="act">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                <a href="{{ route('admin.fresh-market.sellers.show', $seller) }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-eye"></i> ดู</a>
                                @component('admin.users._row-menu')
                                @if (! $seller->is_verified)
                                <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.sellers.verify', $seller), 'title' => 'ยืนยันร้าน '.$seller->shop_name, 'message' => 'ร้านจะได้รับแจ้งเตือน และสินค้าจะแสดงให้ผู้ซื้อเห็น', 'reason' => 'none', 'confirm' => 'ยืนยันร้าน', 'tone' => 'ok', 'icon' => 'fa-certificate']))"><i class="fas fa-check"></i> ยืนยันร้าน</button>
                                @endif
                                @if ($seller->is_suspended || ! $seller->is_active)
                                <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.sellers.activate', $seller), 'title' => 'เปิดใช้งานร้าน '.$seller->shop_name, 'message' => 'ร้านกลับมาขายได้ตามปกติ ร้านจะได้รับแจ้งเตือน', 'reason' => 'none', 'confirm' => 'เปิดใช้งาน', 'tone' => 'ok', 'icon' => 'fa-store']))"><i class="fas fa-rotate-left"></i> เปิดใช้งานร้าน</button>
                                @else
                                <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.sellers.suspend', $seller), 'title' => 'ระงับร้าน '.$seller->shop_name, 'message' => 'สินค้าของร้านจะถูกซ่อนจากผู้ซื้อทันที ร้านจะเห็นเหตุผลในการแจ้งเตือน', 'reason' => 'optional', 'reasonLabel' => 'เหตุผลที่ระงับ (ร้านจะเห็น)', 'confirm' => 'ระงับร้าน', 'tone' => 'bad', 'icon' => 'fa-ban']))"><i class="fas fa-ban"></i> ระงับร้าน</button>
                                @endif
                                @endcomponent
                                </div>
                                </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty :title="($hasFilter ? 'ไม่พบร้านตามเงื่อนไขที่เลือก' : 'ยังไม่มีร้านสมัครเข้ามา')" icon="fa-store" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($sellers->hasPages())
        <div>{{ $sellers->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
