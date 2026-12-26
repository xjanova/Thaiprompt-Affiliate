{{--
 | หน้าแรกไทยพร้อม — "ซื้อแล้วได้อะไร" (ปันผล/คะแนน + เงินคืน/คูปอง/ส่วนลดที่เปิดใช้อยู่จริง)
 | ⚠️ ถ้อยคำปันผล: ได้จากยอดซื้อจริงของคนในทีม 5 ชั้น ไม่ใช่เงินคืนให้ผู้ซื้อ — ห้ามใส่ตัวเลขรายได้หรือคำรับประกัน
 | $homePerks มาจาก StorefrontController::getHomePerks() — ไม่มีแคมเปญ = ไม่ขึ้นการ์ดนั้น
 --}}
@php
    $rwUser = auth()->user();
    $rwR = fn (string $name, array $params = [], ?string $fallback = null) => \Illuminate\Support\Facades\Route::has($name)
        ? route($name, $params)
        : ($fallback ?? url('/'));
    $rwDeals = ($flashDeals ?? collect())->count();
    $rwDiscounted = (int) ($homePerks['discounted'] ?? 0);

    $rwPerks = array_values(array_filter([
        ! empty($homePerks['cashback'])
            ? ['icon' => 'fa-coins', 'title' => $homePerks['cashback'], 'text' => 'เงินคืนเข้ากระเป๋าเงินตามเงื่อนไขแคมเปญ', 'cta' => 'เลือกซื้อสินค้า', 'href' => '#products'] : null,
        ($homePerks['coupons'] ?? 0) > 0
            ? ['icon' => 'fa-ticket', 'title' => 'คูปองที่ใช้ได้ '.number_format($homePerks['coupons']).' ใบ', 'text' => 'ใส่โค้ดในหน้าชำระเงิน ระบบหักส่วนลดให้ทันที', 'cta' => 'เลือกซื้อสินค้า', 'href' => '#products'] : null,
        $rwDeals > 0
            ? ['icon' => 'fa-bolt', 'title' => 'ดีลที่ตรวจราคาแล้ว '.number_format($rwDeals).' ชิ้น', 'text' => 'ระบบเช็คราคากับร้านปลายทางเป็นรอบ ๆ', 'cta' => 'ดูดีลทั้งหมด', 'href' => route('storefront.index', ['deals' => 1, 'sort_by' => 'discount'])] : null,
        $rwDeals === 0 && $rwDiscounted > 0
            ? ['icon' => 'fa-tags', 'title' => 'สินค้าลดราคา '.number_format($rwDiscounted).' ชิ้น', 'text' => 'ดูป้ายส่วนลดสีแดงบนรูปสินค้าได้เลย', 'cta' => 'ดูสินค้าลดราคา', 'href' => route('storefront.index', ['sort_by' => 'discount']).'#products'] : null,
    ]));

    $rwSteps = [
        ['title' => 'ซื้อของที่มีคะแนนสะสม', 'text' => 'ของกินของใช้ที่ต้องซื้ออยู่แล้ว ดูป้าย “คะแนนสะสม” ที่การ์ดสินค้า'],
        ['title' => 'ชวนครอบครัวและเพื่อน', 'text' => 'ส่งลิงก์ชวนของคุณให้คนใกล้ตัว สมัครฟรีและอยู่ทีมเดียวกัน'],
        ['title' => 'คนในทีมซื้อ คุณรับปันผล', 'text' => 'ระบบแบ่งให้จากยอดซื้อจริงของทีม 5 ชั้น เข้ากระเป๋าเงินในไทยพร้อม'],
    ];
@endphp

<section class="hm-wrap hm-sec" id="hm-rewards" aria-labelledby="hm-rewards-title">
    <div class="hm-reward">
        <img class="hm-reward__girl" src="{{ asset('images/nova/mascot/present.webp') }}" alt="" aria-hidden="true" loading="lazy" decoding="async">
        <header class="hm-reward__head">
            <img src="{{ asset('images/nova/deco/coins.webp') }}" alt="" aria-hidden="true" width="200" height="200" loading="lazy" decoding="async">
            <div>
                <p class="hm-tag">สำหรับผู้ซื้อ</p>
                <h2 id="hm-rewards-title"><span class="nv-nw">ซื้อกินซื้อใช้</span> <span class="nv-nw">สะสมคะแนน</span> <span class="nv-nw">รับปันผล</span></h2>
            </div>
        </header>
        <ol class="hm-steps">
            @foreach($rwSteps as $i => $step)
                <li><span class="hm-steps__no" aria-hidden="true">{{ $i + 1 }}</span><div><h3>{{ $step['title'] }}</h3><p>{{ $step['text'] }}</p></div></li>
            @endforeach
        </ol>
        <div class="hm-reward__foot">
            <div class="hm-reward__act">
                @auth
                    <a href="{{ $rwR('user.mlm.referral', [], $rwR('user.dashboard')) }}" class="hm-btn hm-btn--gold">เริ่มชวนเพื่อน</a>
                    <a href="{{ $rwR('user.mlm.dividend-simulator', [], $rwR('user.dashboard')) }}" class="hm-btn hm-btn--line">ลองคำนวณปันผล</a>
                @else
                    <a href="{{ $rwR('register', [], url('/register')) }}" class="hm-btn hm-btn--gold">สมัครสมาชิกฟรี</a>
                @endauth
            </div>
            <p>ปันผลคิดจากยอดซื้อจริงของสินค้าที่มีคะแนน ไม่การันตีรายได้</p>
        </div>
        @if($rwPerks !== [])
            <ul class="hm-perks">
                @foreach($rwPerks as $perk)
                    <li><i class="fas {{ $perk['icon'] }}" aria-hidden="true"></i><div><h3>{{ $perk['title'] }}</h3><p>{{ $perk['text'] }}</p><a href="{{ $perk['href'] }}">{{ $perk['cta'] }}</a></div></li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
