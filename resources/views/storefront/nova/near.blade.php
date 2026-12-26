{{--
 | หน้าแรกไทยพร้อม — "ใกล้บ้านคุณ" (ตลาดไทยพร้อม) เป็นส่วนแรกต่อจากช่องค้นหา (เจ้าของ 2026-12-26)
 |
 |   ยังไม่บอกตำแหน่ง = สินค้าทั้งตลาด (บอกตรง ๆ ว่ายังไม่ได้เรียงตามระยะ)
 |   บอกตำแหน่งแล้ว    = ร้านที่เปิด + สินค้าในรัศมีจริงจากหมุดร้าน (GET taladsod.api.near-me)
 |   แถวนั้นไม่มีร้าน   = บอกระยะร้านใกล้สุด + ปุ่มขยายระยะ/ชวนเปิดร้าน แล้วแสดงของทั้งตลาดต่อ ไม่ปล่อยหน้าว่าง
 |
 | ตำแหน่งเก็บในเครื่องผู้ใช้เท่านั้น (localStorage hm_place ลบเองได้) เซิร์ฟเวอร์ไม่บันทึก · สคริปต์: public/theme-nova/home.js
 | ตัวแปรจาก top.blade.php: $hmMarket $hmMarketUrl $hmNearUrl $hmShopOpenUrl $hmR $hmImg
 --}}
@php
    $nrRadius = app(\App\Services\FreshMarketHomeFeed::class)->radius();
    $nrOpen = $hmMarket->filter(fn ($l) => $l->seller?->isOpenNow())->count();
    $nrAllText = match (true) {
        $hmMarket->isEmpty() => 'ยังไม่มีสินค้าในตลาดตอนนี้',
        $nrOpen > 0 => 'ตอนนี้แสดงของจากทั้งตลาด ร้านเปิดอยู่ขึ้นก่อน',
        default => 'ตอนนี้แสดงของจากทั้งตลาด ร้านยังไม่เปิด ดูเมนูและกดติดตามไว้ก่อนได้',
    };
@endphp
<section class="hm-wrap hm-near" id="hm-market" aria-labelledby="hm-market-title"
         data-hm-near="{{ $hmR('taladsod.api.near-me') }}" data-places="{{ $hmR('taladsod.api.places') }}"
         data-radius="{{ $nrRadius['default'] }}" data-choices="{{ implode(',', $nrRadius['choices']) }}"
         data-search="{{ $hmR('taladsod.search', [], $hmMarketUrl) }}">
    <div class="hm-panel hm-panel--market">
        <header class="hm-head">
            <img class="hm-head__ic" src="{{ $hmImg('icons/basket.webp') }}" alt="" width="96" height="96" decoding="async">
            <div class="hm-head__txt">
                <p class="hm-tag">ตลาดไทยพร้อม</p>
                <h2 id="hm-market-title"><span class="nv-nw">ร้านและของกิน</span> <span class="nv-nw">ใกล้บ้านคุณ</span></h2>
            </div>
            <div class="hm-head__act">
                <a href="{{ $hmMarketUrl }}" class="hm-btn hm-btn--line" data-hm-near-all>ดูทั้งหมด</a>
            </div>
        </header>

        {{-- บอกตำแหน่ง: ปุ่มเดียวจบ หรือเลือกอำเภอเอง · ไม่มี JavaScript = ไปหน้าตลาดที่มีแผนที่แทน --}}
        <div class="hm-place" data-tour="site.home.near">
            <p class="hm-place__at"><i class="fas fa-location-dot" aria-hidden="true"></i> <b data-hm-place>คุณอยู่แถวไหน</b> <button type="button" class="hm-place__change" data-hm-change aria-expanded="false" hidden>เปลี่ยน</button></p>
            <div class="hm-place__act" data-hm-act>
                <a href="{{ $hmNearUrl }}" role="button" class="hm-btn hm-btn--gold" data-hm-locate><i class="fas fa-location-crosshairs" aria-hidden="true"></i> <span>ใช้ตำแหน่งของฉัน</span></a>
                <button type="button" class="hm-btn hm-btn--line" data-hm-choose aria-expanded="false" aria-controls="hm-place-form">เลือกอำเภอเอง</button>
            </div>
            <form id="hm-place-form" class="hm-place__form" data-hm-place-form hidden>
                <label>จังหวัด<select data-hm-province required><option value="">กำลังโหลด</option></select></label>
                <label>อำเภอ / เขต<select data-hm-district required disabled><option value="">เลือกจังหวัดก่อน</option></select></label>
                <button type="submit" class="hm-btn hm-btn--navy">ดูร้านแถวนี้</button>
            </form>
            <div class="hm-place__km" data-hm-km role="group" aria-label="ระยะจากคุณ" hidden>
                <span>ในระยะ</span>
                @foreach($nrRadius['choices'] as $km)
                    <button type="button" data-hm-radius="{{ $km }}" aria-pressed="false">{{ $km }} กม.</button>
                @endforeach
                <button type="button" class="hm-place__forget" data-hm-forget>ลบตำแหน่ง</button>
            </div>
        </div>

        <div class="hm-near__say">
            <p data-hm-say role="status" data-all="{{ $nrAllText }}">{{ $nrAllText }}</p>
            <div data-hm-more></div>
        </div>
        <div class="hm-rail hm-rail--shops" data-hm-rail data-hm-shops hidden></div>
        @if($hmMarket->isNotEmpty())
            <h3 class="hm-near__h" data-hm-items-title hidden>ของในระยะที่เลือก</h3>
            <div class="hm-rail" data-hm-rail data-hm-items>
                @include('storefront.nova.near-listings', ['listings' => $hmMarket])
            </div>
        @else
            <p class="hm-empty">ขายอาหารหรือของสดอยู่ <a href="{{ $hmShopOpenUrl }}">เปิดร้านในตลาดไทยพร้อมได้เลย</a></p>
        @endif
        <template data-hm-tpl-open><a href="{{ $hmShopOpenUrl }}" class="hm-btn hm-btn--navy">เปิดร้านแถวนี้</a></template>
    </div>
</section>
