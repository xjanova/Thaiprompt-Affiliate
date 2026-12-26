@extends('layouts.admin-royal')

@section('title', 'จัดการรีวิว')

@section('content')
<x-royal.page-header title="จัดการรีวิว" icon="fa-comments" sub="อ่านรีวิวให้ครบก่อนอนุมัติขึ้นหน้าโรงแรม" />

@php
    // แท็บ "รออนุมัติ" เป็นโต๊ะทำงาน: เลือกแถวแล้วอ่าน/ตัดสินในแผงขวา
    $trDesk = request('status') === 'pending' && $reviews->count();
    $trTabs = [
        ['label' => 'รออนุมัติ', 'href' => route('admin.hotels.reviews.index', ['status' => 'pending']), 'active' => request('status') === 'pending', 'count' => $stats['pending'], 'icon' => 'fa-clock', 'hot' => true],
        ['label' => 'อนุมัติแล้ว', 'href' => route('admin.hotels.reviews.index', ['status' => 'approved']), 'active' => request('status') === 'approved', 'count' => $stats['approved'], 'icon' => 'fa-circle-check'],
        ['label' => 'ทั้งหมด', 'href' => route('admin.hotels.reviews.index'), 'active' => ! request()->filled('status'), 'count' => $stats['total'], 'icon' => 'fa-list'],
    ];
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รีวิวทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-comments'],
        ['label' => 'รออนุมัติ', 'value' => number_format($stats['pending']), 'icon' => 'fa-clock', 'tone' => 'warning'],
        ['label' => 'คะแนนเฉลี่ย', 'value' => number_format($stats['average_rating'] ?? 0, 1), 'icon' => 'fa-star'],
    ]" />

    @if($trDesk)
    <x-royal.desk :ids="$reviews->pluck('id')" title="รายละเอียดรีวิว" icon="fa-comment-dots">
        <section class="tr-card">
            <x-royal.tabs label="สถานะรีวิว" :items="$trTabs" />
            @include('admin.hotels.reviews._filters')
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้รีวิว</th><th>โรงแรม</th><th>คะแนน</th><th>วันที่</th></tr></thead>
                    <tbody>
                        @foreach($reviews as $review)
                            <tr data-row="{{ $review->id }}">
                                <td data-label="ผู้รีวิว"><button type="button" class="tr-rowlink" data-open="{{ $review->id }}">{{ $review->user->name ?? $review->guest_name ?? '-' }}</button></td>
                                <td data-label="โรงแรม">{{ $review->hotel->name ?? '-' }}</td>
                                <td data-label="คะแนน"><span><i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i> <b>{{ number_format($review->overall_rating, 1) }}</b></span></td>
                                <td data-label="วันที่"><span>{{ $review->created_at->format('d/m/Y') }}<span class="sub">{{ $review->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <x-slot:panel>
            @foreach($reviews as $review)
                <div data-detail="{{ $review->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <b class="min-w-0 truncate">{{ $review->user->name ?? $review->guest_name ?? '-' }}</b>
                            <span>@include('admin.hotels.reviews._status')</span>
                        </div>
                        <div class="tr-total"><span>คะแนนรวม</span><b><i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i> {{ number_format($review->overall_rating, 1) }} / 5.0</b></div>
                        <div>
                            @if($review->title)<h3 class="text-base font-semibold m-0 mb-1">{{ $review->title }}</h3>@endif
                            <p class="m-0 whitespace-pre-line break-words">{{ $review->comment }}</p>
                            @if($review->pros)<p class="mt-3 mb-0"><i class="fas fa-thumbs-up text-tr-success" aria-hidden="true"></i> {{ $review->pros }}</p>@endif
                            @if($review->cons)<p class="mt-1 mb-0"><i class="fas fa-thumbs-down text-tr-danger" aria-hidden="true"></i> {{ $review->cons }}</p>@endif
                        </div>
                        <dl class="tr-dl">
                            <div><dt>โรงแรม</dt><dd>{{ $review->hotel->name ?? '-' }}</dd></div>
                            <div><dt>อีเมล</dt><dd>{{ $review->user->email ?? '-' }}</dd></div>
                            <div><dt>วันที่รีวิว</dt><dd>{{ $review->created_at->format('d/m/Y H:i') }}</dd></div>
                        </dl>
                        <a href="{{ route('admin.hotels.reviews.show', $review->id) }}" class="tr-link"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> เปิดหน้ารายละเอียดเต็ม</a>
                    </div>
                    @if(! $review->is_approved)
                        <div class="tr-desk-f">
                            <form method="POST" action="{{ route('admin.hotels.reviews.reject', $review->id) }}" data-confirm="คุณต้องการปฏิเสธรีวิวนี้?" data-once>
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                            </form>
                            <form method="POST" action="{{ route('admin.hotels.reviews.approve', $review->id) }}" data-confirm="คุณต้องการอนุมัติรีวิวนี้?" data-once>
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @else
    <section class="tr-card">
        <x-royal.tabs label="สถานะรีวิว" :items="$trTabs" />
        @include('admin.hotels.reviews._filters')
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
    </section>
    @endif

    {{ $reviews->links('components.royal.pagination') }}
</div>
@endsection
