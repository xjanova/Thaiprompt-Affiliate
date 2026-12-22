@extends('layouts.admin-royal')

@section('title', 'จัดการรีวิว')

@section('content')
<x-royal.page-header title="จัดการรีวิว" icon="fa-comments" sub="จัดการและตรวจสอบรีวิวจากลูกค้า" />

<div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="รีวิวทั้งหมด" :value="number_format($stats['total'])" icon="fa-comments" />
    <x-royal.kpi label="รออนุมัติ" :value="number_format($stats['pending'])" icon="fa-clock" tone="warning" />
    <x-royal.kpi label="อนุมัติแล้ว" :value="number_format($stats['approved'])" icon="fa-circle-check" tone="success" />
    <x-royal.kpi label="คะแนนเฉลี่ย" :value="number_format($stats['average_rating'] ?? 0, 1)" icon="fa-star" />
</div>

<div class="tr-card mb-5">
    <form method="GET" class="tr-filter md:grid-cols-[minmax(0,1fr)_180px_260px_160px_auto]">
        <div>
            <label class="tr-label" for="rv-search">ค้นหา</label>
            <input type="text" id="rv-search" name="search" value="{{ request('search') }}" class="tr-input" placeholder="หัวข้อหรือข้อความรีวิว...">
        </div>
        <div>
            <label class="tr-label" for="rv-status">สถานะ</label>
            <select id="rv-status" name="status" class="tr-select">
                <option value="">ทุกสถานะ</option>
                <option value="pending" @selected(request('status') === 'pending')>รออนุมัติ</option>
                <option value="approved" @selected(request('status') === 'approved')>อนุมัติแล้ว</option>
            </select>
        </div>
        <div>
            <label class="tr-label" for="rv-hotel">โรงแรม</label>
            <select id="rv-hotel" name="hotel_id" class="tr-select">
                <option value="">ทุกโรงแรม</option>
                @foreach($hotels as $hotel)
                    <option value="{{ $hotel->id }}" @selected(request('hotel_id') == $hotel->id)>{{ $hotel->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="tr-label" for="rv-rating">คะแนน</label>
            <select id="rv-rating" name="rating" class="tr-select">
                <option value="">ทุกคะแนน</option>
                @for($i = 5; $i >= 1; $i--)
                    <option value="{{ $i }}" @selected(request('rating') == $i)>{{ $i }} ดาว</option>
                @endfor
            </select>
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-filter" aria-hidden="true"></i> กรอง</button>
    </form>
</div>

<x-royal.card flush class="overflow-hidden">
    @if($reviews->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>โรงแรม</th><th>ผู้รีวิว</th><th>คะแนน</th><th>รีวิว</th><th>วันที่</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($reviews as $review)
                        <tr>
                            <td data-label="โรงแรม">@if($review->hotel)<a href="{{ route('admin.hotels.show', $review->hotel->id) }}" class="tr-link">{{ $review->hotel->name }}</a>@else - @endif</td>
                            <td data-label="ผู้รีวิว"><span><b>{{ $review->user->name ?? $review->guest_name ?? '-' }}</b><span class="sub">{{ $review->user->email ?? '' }}</span></span></td>
                            <td data-label="คะแนน"><span><i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i> <b>{{ number_format($review->overall_rating, 1) }}</b></span></td>
                            <td data-label="รีวิว"><span>{{ Str::limit($review->comment, 100) }}</span></td>
                            <td data-label="วันที่">{{ $review->created_at->format('d/m/Y') }}</td>
                            <td data-label="สถานะ"><span>@include('admin.hotels.reviews._status')</span></td>
                            <td class="act">
                                <a href="{{ route('admin.hotels.reviews.show', $review->id) }}" class="tr-btn tr-btn-sm" title="ดู" aria-label="ดู"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                @include('admin.hotels.reviews._moderate')
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-royal.empty title="ไม่พบรีวิว" icon="fa-comments" />
    @endif
</x-royal.card>

@if($reviews->hasPages())
    <div class="mt-5">{{ $reviews->links('components.royal.pagination') }}</div>
@endif
@endsection
