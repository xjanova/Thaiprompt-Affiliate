@extends('layouts.admin-royal')

@section('title', 'รายละเอียดรีวิว')

@section('content')
@php($reviewer = $review->user->name ?? $review->guest_name ?? '-')
<x-royal.page-header title="รายละเอียดรีวิว" icon="fa-comment-dots" :sub="$review->hotel->name ?? '-'" :back="route('admin.hotels.reviews.index')">
    @include('admin.hotels.reviews._status')
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        <x-royal.card :title="$reviewer" icon="fa-user">
            <p class="tr-hint mt-0">{{ $review->created_at->format('d/m/Y') }}</p>
            <p class="text-lg m-0 mb-2" aria-label="คะแนน {{ number_format($review->overall_rating, 1) }} จาก 5">
                @for($i = 1; $i <= 5; $i++)<i class="{{ $i <= $review->overall_rating ? 'fas text-tr-gold-ink' : 'far text-tr-muted' }} fa-star" aria-hidden="true"></i>@endfor
                <b>{{ number_format($review->overall_rating, 1) }}</b>
            </p>
            @if($review->title)<h3 class="text-base font-semibold m-0 mb-1">{{ $review->title }}</h3>@endif
            <p class="m-0 whitespace-pre-line">{{ $review->comment }}</p>
            @if($review->pros)<p class="mt-3 mb-0"><i class="fas fa-thumbs-up text-tr-success" aria-hidden="true"></i> {{ $review->pros }}</p>@endif
            @if($review->cons)<p class="mt-1 mb-0"><i class="fas fa-thumbs-down text-tr-danger" aria-hidden="true"></i> {{ $review->cons }}</p>@endif
        </x-royal.card>

        @php($parts = array_filter(['ความสะอาด' => $review->cleanliness_rating, 'การบริการ' => $review->staff_rating, 'สิ่งอำนวยความสะดวก' => $review->facilities_rating, 'ทำเลที่ตั้ง' => $review->location_rating, 'คุ้มค่า' => $review->value_rating]))
        @if($parts)
            <x-royal.card title="รายละเอียดคะแนน" icon="fa-chart-simple">
                <div class="grid md:grid-cols-2 gap-x-8 gap-y-3">
                    @foreach($parts as $label => $score)
                        <div>
                            <div class="flex justify-between gap-3"><span>{{ $label }}</span><b class="tr-num">{{ number_format($score, 1) }}</b></div>
                            <div class="h-2 rounded-full bg-tr-sunken overflow-hidden"><div class="h-full bg-tr-gold" style="width: {{ ($score / 5) * 100 }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            </x-royal.card>
        @endif

        @if($review->hotel_response)
            <x-royal.card title="คำตอบจากโรงแรม" icon="fa-reply">
                <p class="m-0 whitespace-pre-line">{{ $review->hotel_response }}</p>
                @if($review->hotel_response_date)
                    <p class="tr-hint mb-0">ตอบกลับเมื่อ: {{ $review->hotel_response_date->format('d/m/Y H:i') }}</p>
                @endif
            </x-royal.card>
        @endif
    </div>

    <div class="grid gap-5 min-w-0">
        <x-royal.card title="ข้อมูลรีวิว" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>ผู้รีวิว</dt><dd>{{ $reviewer }}</dd></div>
                <div><dt>อีเมล</dt><dd class="break-all">{{ $review->user->email ?? '-' }}</dd></div>
                @if($review->booking?->roomType)
                    <div><dt>ประเภทห้อง</dt><dd>{{ $review->booking->roomType->name }}</dd></div>
                @endif
                @if($review->booking)
                    <div><dt>การจอง</dt><dd><a href="{{ route('admin.hotels.bookings.show', $review->booking->id) }}" class="tr-link">#{{ $review->booking->booking_number }}</a></dd></div>
                @endif
                <div><dt>วันที่รีวิว</dt><dd>{{ $review->created_at->format('d/m/Y H:i') }}</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="การจัดการ" icon="fa-gears">
            <div class="grid gap-3">
                @include('admin.hotels.reviews._moderate', ['btnClass' => 'tr-btn-block', 'withText' => true])
                <form method="POST" action="{{ route('admin.hotels.reviews.toggle-featured', $review->id) }}">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-star" aria-hidden="true"></i> {{ $review->is_featured ? 'ยกเลิกแนะนำ' : 'ตั้งเป็นแนะนำ' }}</button>
                </form>
                <form method="POST" action="{{ route('admin.hotels.reviews.destroy', $review->id) }}"
                      data-confirm="คุณแน่ใจหรือว่าต้องการลบรีวิวนี้? การกระทำนี้ไม่สามารถย้อนกลับได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบรีวิว</button>
                </form>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection
