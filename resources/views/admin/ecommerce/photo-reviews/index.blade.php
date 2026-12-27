{{-- คิวอนุมัติรูปสินค้า (admin.ecommerce.photo-reviews.index) — ตัวแปร: $reviews, $status --}}
@extends('layouts.admin-royal')

@section('title', 'อนุมัติรูปสินค้า')

@section('content')
<x-royal.page-header title="อนุมัติรูปสินค้า" icon="fa-image" sub="รูปหลักที่ AI ไม่ให้ผ่าน แต่ร้านยืนยันใช้ สินค้าจะขึ้นขายเมื่ออนุมัติ" />

<div class="space-y-4 md:space-y-5">
    <div class="flex flex-wrap gap-2">
        @foreach(['pending' => 'รออนุมัติ', 'approved' => 'อนุมัติแล้ว', 'rejected' => 'ไม่อนุมัติ'] as $key => $label)
            <a href="{{ route('admin.ecommerce.photo-reviews.index', ['status' => $key]) }}"
               class="tr-btn tr-btn-sm {{ $status === $key ? 'tr-btn-primary' : '' }}" @if($status === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </div>

    @error('note')<div class="tr-card [color:var(--tr-danger)]" role="alert">{{ $message }}</div>@enderror

    <section class="tr-card !p-0 !overflow-hidden">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>รูปหลัก</th>
                        <th>สินค้า</th>
                        <th>ปัญหาที่ AI พบ</th>
                        <th>ส่งเมื่อ</th>
                        <th class="act">{{ $status === 'pending' ? 'ตัดสิน' : 'ผลตัดสิน' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($reviews as $review)
                        @php
                            $item = $review->reviewable;
                            $isListing = $item instanceof \App\Models\FreshMarketListing;
                            $image = \App\Services\Shop\ShopPresenter::imageUrl($review->image_path);
                            $shop = $isListing ? $item->seller?->shop_name : $item?->store?->store_name;
                        @endphp
                        <tr>
                            <td data-label="รูปหลัก">
                                @if($image)
                                    <a href="{{ $image }}" target="_blank" rel="noopener" title="เปิดรูปเต็ม">
                                        <img src="{{ $image }}" alt="รูปหลักของ {{ $review->product_name }}" width="112" height="112" loading="lazy" class="w-28 h-28 object-cover rounded-lg">
                                    </a>
                                @endif
                            </td>
                            <td data-label="สินค้า">
                                @if($item)
                                    <a class="font-bold text-tr-ink no-underline [overflow-wrap:anywhere]" href="{{ $isListing ? route('admin.fresh-market.listings.show', $item) : route('admin.ecommerce.products.show', $item) }}">{{ $review->product_name }}</a>
                                @else
                                    <span class="font-bold">{{ $review->product_name }}</span> <span class="text-tr-muted">(ลบแล้ว)</span>
                                @endif
                                <div class="text-xs text-tr-muted">{{ $isListing ? 'ตลาดไทยพร้อม' : 'ร้าน e-commerce' }} · {{ $shop ?: ($review->user?->name ?? 'ไม่ระบุร้าน') }}</div>
                            </td>
                            <td class="max-w-[320px]" data-label="ปัญหาที่ AI พบ"><div class="[overflow-wrap:anywhere]">{{ $review->issue }}</div></td>
                            <td class="whitespace-nowrap" data-label="ส่งเมื่อ">{{ $review->updated_at?->format('d/m/Y H:i') }}</td>
                            <td class="act">
                                @if($status === 'pending')
                                    <form method="POST" action="{{ route('admin.ecommerce.photo-reviews.approve', $review) }}" class="mb-2">
                                        @csrf
                                        <input type="hidden" name="seen" value="{{ $review->seenKey() }}">
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-check"></i> อนุมัติรูปนี้</button>
                                    </form>
                                    <details>
                                        <summary class="tr-btn tr-btn-sm cursor-pointer">ไม่อนุมัติ</summary>
                                        <form method="POST" action="{{ route('admin.ecommerce.photo-reviews.reject', $review) }}" class="mt-2 space-y-2">
                                            @csrf
                                            <input type="hidden" name="seen" value="{{ $review->seenKey() }}">
                                            <label class="block text-xs text-tr-muted" for="note-{{ $review->id }}">เหตุผลที่ร้านจะเห็น</label>
                                            <textarea id="note-{{ $review->id }}" name="note" rows="2" maxlength="300" required class="tr-input w-full"></textarea>
                                            <button type="submit" class="tr-btn tr-btn-sm [color:var(--tr-danger)]">ส่งผลไม่อนุมัติ</button>
                                        </form>
                                    </details>
                                @else
                                    <div>{{ $review->reviewer?->name ?? '-' }} · {{ $review->reviewed_at?->format('d/m/Y H:i') }}</div>
                                    @if($review->note)<div class="text-xs text-tr-muted [overflow-wrap:anywhere]">{{ $review->note }}</div>@endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty :title="$status === 'pending' ? 'ไม่มีรูปรออนุมัติ' : 'ยังไม่มีรายการ'" icon="fa-image" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($reviews->hasPages())
        <div>{{ $reviews->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
