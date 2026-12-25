{{--
    ป้ายแนะนำเครื่องมือที่ระบบมีให้ — แต่ละบทบาทเห็นเครื่องมือของตัวเอง เปิดใช้ได้ทันที
    เครื่องมือที่ยังไม่มีเส้นทางในระบบจะไม่แสดง · ปุ่มท้ายป้ายพาไปหลักสูตรที่สอนใช้เครื่องมือชุดนั้น

    area = member (ค่าเริ่มต้น) / seller / market / rider / provider
--}}
@props(['area' => 'member'])

@php
    $toolSets = [
        'seller' => ['path' => 'seller', 'title' => 'เครื่องมือเพิ่มยอดขาย มีครบในร้านคุณ', 'lead' => 'จัดโปร ไลฟ์ขาย แต่งหน้าร้าน แล้วดูตัวเลขว่าอะไรได้ผล', 'tools' => [
            ['gift', 'คูปองร้าน', 'ส่วนลดชวนกลับมาซื้อ', 'seller.coupons.index', []],
            ['megaphone', 'โปรโมทสินค้า', 'ดันสินค้าให้คนเห็น', 'seller.marketing.index', []],
            ['phone', 'ไลฟ์ขายของ', 'เตรียมไลฟ์และดูผล', 'seller.live.index', []],
            ['shop', 'แต่งหน้าร้าน', 'จัดหน้าร้านด้วยตัวเอง', 'seller.store.layout.index', []],
            ['chart', 'รายงานยอดขาย', 'ดูว่าอะไรขายดี', 'seller.reports.sales', []],
        ]],
        'market' => ['path' => 'market', 'title' => 'เครื่องมือช่วยร้านตลาดไทยพร้อม', 'lead' => 'ทำ QR ติดหน้าร้าน แจกบัตร และลองคิดรายได้ก่อนตั้งราคา', 'tools' => [
            ['phone', 'สร้าง QR Code', 'ติดหน้าร้านให้ลูกค้าสแกน', 'qr-barcode.index', []],
            ['cards', 'บัตรแนะนำตัว', 'นามบัตรพร้อม QR', 'user.business-card.index', []],
            ['scroll', 'คลังเอกสารและคลิป', 'แผ่นพับและรูปพร้อมใช้', 'user.marketing.library.index', []],
            ['chart', 'จำลองรายได้ร้าน', 'ลองด้วยอัตราจริง', 'user.mlm.income-simulator', ['role' => 'shop']],
        ]],
        'rider' => ['path' => 'rider', 'title' => 'ระหว่างทางก็บอกต่อได้', 'lead' => 'เครื่องมือชวนคนที่ใช้ได้จากมือถือ ไม่ต้องทำสื่อเอง', 'tools' => [
            ['cards', 'บัตรแนะนำตัว', 'นามบัตรพร้อม QR', 'user.business-card.index', []],
            ['phone', 'สร้าง QR Code', 'ให้คนสแกนจากมือถือคุณ', 'qr-barcode.index', []],
            ['megaphone', 'หน้าแนะนำสมาชิก', 'ลิงก์ชวนเพื่อนสมัคร', 'user.marketing.recruit.index', []],
            ['scroll', 'คลังเอกสารและคลิป', 'แผ่นพับและรูปพร้อมใช้', 'user.marketing.library.index', []],
            ['chart', 'จำลองรายได้ไรเดอร์', 'ลองด้วยอัตราจริง', 'user.mlm.income-simulator', ['role' => 'rider']],
        ]],
        'member' => ['path' => 'partner', 'title' => 'เครื่องมือการตลาดพร้อมใช้ ไม่ต้องทำเอง', 'lead' => 'เลือกหนึ่งอย่าง เปิดแล้วส่งให้คนที่คุณรู้จักได้เลย', 'tools' => [
            ['megaphone', 'หน้าแนะนำสมาชิก', 'ลิงก์และหน้าเว็บของคุณ', 'user.marketing.recruit.index', []],
            ['cards', 'บัตรแนะนำตัว', 'นามบัตรพร้อม QR', 'user.business-card.index', []],
            ['scroll', 'คลังเอกสารและคลิป', 'แผ่นพับ รูป และคลิป', 'user.marketing.library.index', []],
            ['phone', 'สร้าง QR Code', 'QR และบาร์โค้ด', 'qr-barcode.index', []],
            ['chart', 'จำลองรายได้', 'ลองด้วยอัตราจริง', 'user.mlm.income-simulator', []],
        ]],
    ];
    $toolSets['provider'] = ['title' => 'บอกต่อบริการของคุณให้คนรู้จัก'] + $toolSets['member'];
    $set = $toolSets[$area] ?? $toolSets['member'];
    $tools = array_values(array_filter($set['tools'], fn (array $t) => \Illuminate\Support\Facades\Route::has($t[3])));
    $learnUrl = app(\App\Services\Classroom\ClassroomInvite::class)->toolsCourseUrl($set['path']);
@endphp

@if($tools !== [])
@once('nvm-pb-css')
    @push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/promo-banners.css') }}?v={{ filemtime(public_path('theme-nova/member/promo-banners.css')) }}">@endpush
@endonce
<div {{ $attributes->merge(['class' => 'nvm-pb']) }}>
    <section data-tour="member.dashboard.tools" class="nvm-pb-tools" aria-label="เครื่องมือที่ระบบมีให้" data-tools-banner="{{ $area }}">
        <span class="nvm-pb__bg" aria-hidden="true"><i class="nvm-pb__rays"></i><i class="nvm-pb__shine"></i></span>
        <span class="nvm-pb__art" aria-hidden="true"><img class="nvm-pb__eve" src="{{ asset('images/classroom/eve-marketer.webp') }}" alt="" width="451" height="680" loading="lazy"></span>
        <div class="nvm-pb__txt">
            <span class="nvm-pb__eyebrow">เครื่องมือที่ระบบมีให้</span>
            <h2>{{ $set['title'] }}</h2>
            <p>{{ $set['lead'] }}</p>
            <div class="nvm-pb__tools">
                @foreach($tools as [$icon, $name, $hint, $route, $params])
                    <a class="nvm-pb__tool" href="{{ route($route, $params) }}">
                        <img src="{{ asset('images/classroom/icons/'.$icon.'.webp') }}" alt="" width="200" height="200" loading="lazy">
                        <span><b>{{ $name }}</b><small>{{ $hint }}</small></span>
                    </a>
                @endforeach
                @if($learnUrl)
                    <a class="nvm-pb__tool nvm-pb__tool--learn" href="{{ $learnUrl }}">
                        <img src="{{ asset('images/classroom/icons/cap.webp') }}" alt="" width="200" height="200" loading="lazy">
                        <span><b>เรียนวิธีใช้</b><small>สอนทีละขั้นในห้องเรียน</small></span>
                    </a>
                @endif
            </div>
        </div>
    </section>
</div>
@endif
