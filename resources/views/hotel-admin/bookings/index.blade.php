@extends('layouts.hotel-admin')

@section('title', 'การจอง')
@section('page-title', 'การจอง')

@section('content')
<div class="hotel-page an-page">
    <div class="an-period">
        <nav class="an-pills" aria-label="สถานะการจอง">
            <a class="an-pill" href="{{ route('hotel-admin.bookings.index', array_filter(['q' => $search])) }}" @if(! $status) aria-current="true" @endif>ทั้งหมด {{ number_format($counts->sum()) }}</a>
            @foreach(\App\Services\Analytics\HotelAnalytics::STATUSES as $key => [$label])
                @if(($counts[$key] ?? 0) > 0 || $status === $key)
                    <a class="an-pill" href="{{ route('hotel-admin.bookings.index', array_filter(['status' => $key, 'q' => $search])) }}" @if($status === $key) aria-current="true" @endif>{{ $label }} {{ number_format($counts[$key] ?? 0) }}</a>
                @endif
            @endforeach
        </nav>
        <form method="GET" action="{{ route('hotel-admin.bookings.index') }}" class="an-custom">
            @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <label style="flex:1 1 220px; max-width:360px;">ชื่อผู้เข้าพักหรือเลขที่จอง<input type="search" name="q" class="an-input" value="{{ $search }}" maxlength="60"></label>
            <button type="submit" class="an-btn is-line">ค้นหา</button>
        </form>
    </div>

    <section class="an-card">
        @if($bookings->isEmpty())
            <div class="an-empty"><i class="fas fa-calendar-check" aria-hidden="true"></i><strong>{{ $search !== '' ? 'ไม่พบการจองที่ค้นหา' : 'ยังไม่มีการจอง' }}</strong><p>{{ $search !== '' ? 'ลองพิมพ์เฉพาะบางส่วนของชื่อหรือเลขที่จอง' : 'เมื่อลูกค้าจองห้อง รายการจะขึ้นที่นี่' }}</p></div>
        @else
            @include('hotel-admin.partials.booking-rows', ['bookings' => $bookings])
        @endif
    </section>
    {{ $bookings->links('pagination::bootstrap-5') }}
</div>
@endsection
