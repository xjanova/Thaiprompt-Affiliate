{{--
    ป้ายชวนเข้าห้องเรียน — วางบนแดชบอร์ดของทุกบทบาท (สมาชิก ร้านค้า ไรเดอร์ ตลาดไทยพร้อม ผู้ให้บริการ)
    ยังไม่เคยเรียน = ชวนเริ่มบทแรก · ค้างไว้ = เรียนต่อพร้อมความคืบหน้า · จบแล้ว = หลักสูตรถัดไป / ใบประกาศ
    ป้ายดูแลสไตล์ของตัวเอง (promo-banners.css) จึงวางในธีมไหนก็ได้ที่มี stack styles

    audience = เส้นทางของหน้านั้น (market / seller / rider / partner) ไม่ส่ง = ดูจากสิ่งที่ผู้ใช้ทำอยู่
--}}
@props(['user', 'audience' => null])

@php
    use App\Services\Classroom\ClassroomInvite;

    $invite = app(ClassroomInvite::class)->for($user, $audience);
    if ($invite !== null) {
        [$headline, $lead] = match ($invite['audience']) {
            'market' => ['ขายในตลาดไทยพร้อมให้คล่องทุกวัน', 'ลงของ เปิดปิดร้าน ใช้ร้านเคลื่อนที่ รับออเดอร์ และดูเงินเข้า ครบในหลักสูตรเดียว'],
            'seller' => ['เปิดร้านให้พร้อม ขายให้เป็นระบบ', 'ตั้งราคาให้เหลือกำไร จัดการออเดอร์ และใช้เครื่องมือร้านให้ครบทุกหน้า'],
            'rider' => ['ขับอย่างรู้งาน รู้ที่มาของทุกบาท', 'รับงานเป็น ส่งของปลอดภัย และเห็นเส้นทางต่อยอดของตัวเอง'],
            default => ['เห็นเส้นทางก่อน แล้วค่อยออกเดิน', 'หัวใจธุรกิจ เส้นทางเศรษฐี และเครื่องมือทุกตัว สอนทีละบทสั้นๆ ด้วยอัตราที่ใช้จริง'],
        };
        [$title, $text, $cta] = match ($invite['state']) {
            ClassroomInvite::STATE_RESUME => ['เรียนต่อจากบทที่ค้างไว้', $invite['course'], 'เรียนต่อ'],
            ClassroomInvite::STATE_EXAM => ['อ่านครบทุกบทแล้ว เหลือแค่สอบ', $invite['course'], 'ไปหน้าสอบ'],
            ClassroomInvite::STATE_NEXT => ['ไปต่อกับหลักสูตรถัดไป', $invite['course'], 'ดูหลักสูตรนี้'],
            ClassroomInvite::STATE_DONE => ['คุณเรียนจบทั้งเส้นทางแล้ว', 'เปิดดูใบประกาศ หรือเลือกเส้นทางอื่นมาเรียนเพิ่มได้เลย', 'ดูใบประกาศ'],
            default => [$headline, $lead, 'เริ่มเรียนฟรี'],
        };
        $showBar = in_array($invite['state'], [ClassroomInvite::STATE_RESUME, ClassroomInvite::STATE_EXAM], true);
    }
@endphp

@if($invite !== null)
@once('nvm-pb-css')
    @push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/promo-banners.css') }}?v={{ filemtime(public_path('theme-nova/member/promo-banners.css')) }}">@endpush
@endonce
<div {{ $attributes->merge(['class' => 'nvm-pb']) }}>
    <section data-tour="member.dashboard.learn" class="nvm-pb-learn" aria-label="ห้องเรียนไทยพร้อม" data-learn-banner="{{ $invite['state'] }}">
        <span class="nvm-pb__bg" aria-hidden="true">
            <img src="{{ asset('images/classroom/hero.webp') }}" alt="" width="1600" height="900" loading="lazy">
            <i class="nvm-pb__shine"></i>
        </span>
        <div class="nvm-pb__txt">
            <span class="nvm-pb__eyebrow">ห้องเรียนไทยพร้อม<em>เรียนฟรี</em></span>
            <h2>{{ $title }}</h2>
            <p>{{ $text }}</p>
            @if($showBar)
                <div class="nvm-pb__bar">
                    <span role="progressbar" aria-valuenow="{{ $invite['progress_pct'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="ความคืบหน้าของหลักสูตรนี้" style="--p: {{ $invite['progress_pct'] }}%"><i></i></span>
                    <small>เรียนแล้ว {{ $invite['done'] }}/{{ $invite['total'] }} บท</small>
                </div>
            @endif
            <div class="nvm-pb__acts">
                <a class="nvm-pb__cta" href="{{ $invite['url'] }}">{{ $cta }}<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
                <a class="nvm-pb__more" href="{{ $invite['map_url'] }}">{{ number_format($invite['courses']) }} หลักสูตร<span> {{ number_format($invite['lessons']) }} บทเรียน</span></a>
            </div>
        </div>
        <span class="nvm-pb__art" aria-hidden="true">
            <img class="nvm-pb__eve" src="{{ asset('images/classroom/eve-teacher.webp') }}" alt="" width="458" height="680" loading="lazy">
            <img class="nvm-pb__fly nvm-pb__fly--a" src="{{ asset('images/classroom/icons/cap.webp') }}" alt="" width="200" height="200" loading="lazy">
            <img class="nvm-pb__fly nvm-pb__fly--b" src="{{ asset('images/classroom/icons/medal.webp') }}" alt="" width="200" height="200" loading="lazy">
            <img class="nvm-pb__fly nvm-pb__fly--c" src="{{ asset('images/classroom/icons/idea.webp') }}" alt="" width="200" height="200" loading="lazy">
        </span>
    </section>
</div>
@endif
