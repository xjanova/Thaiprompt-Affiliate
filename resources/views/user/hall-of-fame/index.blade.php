{{--
    ทำเนียบคนเก่ง — หน้ารวม 9 ด้าน (HallOfFameController::index)
    $boards: ข้อมูลของแต่ละด้าน · $tops: [ด้าน => แถวอันดับสูงสุด 50] · $mine: [ด้าน => อันดับของตัวเอง] เฉพาะด้านที่ติด 50 คนแรก · $broken: ด้านที่ดึงข้อมูลไม่ได้
    ภาพทั้งหมดใน public/images/hall-of-fame วาดด้วย ChatGPT
--}}
@extends('layouts.user-nova')

@section('title', 'ทำเนียบคนเก่ง')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/hall-of-fame.css') }}?v={{ filemtime(public_path('theme-nova/member/hall-of-fame.css')) }}">
@endpush

@php \App\Services\Classroom\CourseHonours::prime(array_merge(...array_values(array_map(fn ($rows) => array_column(array_slice($rows, 0, 3), 'user_id'), $tops)))); @endphp

@section('content')
<div class="nvm-stack">

<section class="nvm-ph hof-hero" aria-labelledby="hof-h">
    <div class="nvm-ph__bg"></div>
    <div class="hof-spark" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div>
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Hall of Fame</div>
            <h1 id="hof-h"><span class="nvm-foil">ทำเนียบคนเก่ง</span></h1>
            <p class="nvm-ph__lead">50 อันดับแรกของแต่ละด้าน นับจากผลงานจริงในระบบ</p>
            <div class="nvm-pills" data-tour="network.hall.mine">
                @forelse($mine as $key => $position)
                    <a class="nvm-pill nvm-pill--gold" href="{{ route('user.hall-of-fame.show', $key) }}">{{ $boards[$key]['title'] }} <span class="nvm-num">#{{ $position }}</span></a>
                @empty
                    <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>คุณยังไม่ติดอันดับ เลือกด้านที่ถนัดแล้วเริ่มได้เลย</span>
                @endforelse
            </div>
        </div>
    </div>
</section>

<ul class="hof-grid" data-tour="network.hall.boards">
    @foreach($boards as $key => $info)
        @php $rows = array_slice($tops[$key], 0, 3); @endphp
        <li>
            <a class="hof-card hof-tone--{{ $info['tone'] }}" href="{{ route('user.hall-of-fame.show', $key) }}">
                <span class="hof-card__head">
                    <img class="hof-card__art" src="{{ asset('images/hall-of-fame/'.$key.'.webp') }}" alt="" width="320" height="320">
                    <span class="hof-card__t">
                        <small class="nvm-latin">{{ $info['latin'] }}</small>
                        <b>{{ $info['title'] }}</b>
                        <span>{{ $info['lead'] }}</span>
                    </span>
                </span>
                @if($rows)
                    <span class="hof-mini">
                        @foreach($rows as $row)
                            <span class="hof-mini__row">
                                <i class="hof-no hof-no--{{ $row['position'] }} nvm-num">{{ $row['position'] }}</i>
                                @include('user.hall-of-fame._avatar', ['row' => $row, 'frame' => null])
                                <span class="hof-mini__name">{{ $row['name'] }}</span>
                                <x-course-honours :user="$row['user_id']" :size="20" class="hof-cups" />
                                <span class="hof-mini__score"><b class="nvm-num">{{ $row['score'] }}</b> {{ $info['unit'] }}</span>
                            </span>
                        @endforeach
                    </span>
                @elseif(in_array($key, $broken, true))
                    <span class="hof-card__none"><b>ยังแสดงอันดับไม่ได้</b>ด้านนี้ขัดข้องชั่วคราว กรุณากลับมาดูใหม่ภายหลัง</span>
                @else
                    <span class="hof-card__none"><b>ตำแหน่งแชมป์ยังว่าง</b>ยังไม่มีผลงานในด้านนี้ คนแรกที่ทำได้จะขึ้นอันดับ 1 ทันที</span>
                @endif
                <span class="hof-card__go">ดู 50 อันดับ<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></span>
            </a>
        </li>
    @endforeach
</ul>

<p class="hof-note">ถ้วยข้างชื่อ = เรียนและสอบผ่านคอร์สใน<a href="{{ route('user.classroom.index') }}">ห้องเรียนเศรษฐี</a> แสดงชื่อและอักษรแรกของนามสกุล ไม่แสดงรายได้ของใคร อันดับอัปเดตทุก 10 นาที</p>

</div>
@endsection
