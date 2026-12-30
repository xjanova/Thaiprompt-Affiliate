@extends('layouts.hotel-admin')

@section('title', 'รีวิว')
@section('page-title', 'รีวิว')

@section('content')
<div class="hotel-page an-page">
    @if(session('success'))<div class="an-card" role="status"><div class="an-card-h" style="padding-bottom:16px"><i class="fas fa-circle-check" aria-hidden="true"></i> {{ session('success') }}</div></div>@endif
    <nav class="an-pills" aria-label="เลือกรีวิวที่จะดู">
        <a class="an-pill" href="{{ route('hotel-admin.reviews.index') }}" @if(! $unanswered) aria-current="true" @endif>ทั้งหมด {{ number_format($stats['count']) }}</a>
        <a class="an-pill" href="{{ route('hotel-admin.reviews.index', ['show' => 'unanswered']) }}" @if($unanswered) aria-current="true" @endif>รอตอบ {{ number_format($stats['unanswered']) }}</a>
    </nav>
    @forelse($reviews as $review)
        <section class="an-card">
            <div class="an-card-h"><h2>{{ $review->guest_name }} ให้ {{ $review->overall_rating }} จาก 5</h2><p>{{ $review->created_at->locale('th')->isoFormat('D MMMM') }} {{ $review->created_at->year + 543 }}</p></div>
            <div class="an-card-b">
                @if($review->title)<strong>{{ $review->title }}</strong>@endif
                <p style="margin:4px 0 12px; white-space:pre-line;">{{ $review->comment ?: 'ให้คะแนนอย่างเดียว ไม่ได้เขียนข้อความ' }}</p>
                @if($review->hotel_response)<p class="an-note" style="white-space:pre-line; margin-bottom:12px;"><b>โรงแรมตอบ:</b> {{ $review->hotel_response }}</p>@endif
                <details @if(! $review->hotel_response && $unanswered) open @endif>
                    <summary class="an-link">{{ $review->hotel_response ? 'แก้คำตอบ' : 'ตอบรีวิวนี้' }}</summary>
                    <form method="POST" action="{{ route('hotel-admin.reviews.reply', $review->id) }}" style="display:grid; gap:10px; margin-top:8px;">
                        @csrf
                        <label class="an-note" for="reply-{{ $review->id }}">คำตอบนี้คนทั่วไปเห็นได้</label>
                        <textarea id="reply-{{ $review->id }}" name="response" class="an-input" rows="3" maxlength="2000" required>{{ $review->hotel_response }}</textarea>
                        <button type="submit" class="an-btn" style="justify-self:start">บันทึกคำตอบ</button>
                    </form>
                </details>
            </div>
        </section>
    @empty
        <section class="an-card"><div class="an-empty"><i class="fas fa-star" aria-hidden="true"></i><strong>{{ $unanswered ? 'ตอบครบทุกรีวิวแล้ว' : 'ยังไม่มีรีวิว' }}</strong>@unless($unanswered)<p>ลูกค้ารีวิวได้หลังเช็กเอาต์</p>@endunless</div></section>
    @endforelse
    {{ $reviews->links('pagination::bootstrap-5') }}
</div>
@endsection
