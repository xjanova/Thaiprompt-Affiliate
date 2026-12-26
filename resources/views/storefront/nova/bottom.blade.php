{{--
 | หน้าแรกไทยพร้อม — ร่วมงานกับเรา: ไรเดอร์ทั่วประเทศ / ร้านค้า 2 แบบ / นักธุรกิจขยายโครงข่าย
 | ⚠️ ห้ามใส่ตัวเลขรายได้หรือคำรับประกัน · ข้อเสนอ GP อ่านจากระบบราคาเสมอ (แอดมินเปลี่ยนได้)
 | ผู้ที่ยังไม่มีบัญชีเห็นกล่อง "สมัครฟรี" ก่อน: ปุ่ม LINE/Google แสดงเมื่อตั้งค่าไว้แล้วเท่านั้น (เงื่อนไขเดียวกับหน้า /register)
 | แถบแอป + คลิปแนะนำอยู่ที่ storefront/nova/app-band.blade.php
 --}}
@php
    $rbR = fn (string $name, array $params = [], ?string $fallback = null) => \Illuminate\Support\Facades\Route::has($name)
        ? route($name, $params)
        : ($fallback ?? url('/'));
    $rbUser = auth()->user();
    $rbImg = fn (string $p) => asset('images/nova/'.$p);
    $rbGpOffer = rescue(fn () => app(\App\Services\Pricing\PricingEngine::class)->newFreshShopOfferText(), null, true);

    // ช่องทางสมัครที่ใช้ได้จริงตอนนี้ — Google ไม่ยอมให้ล็อกอินในเบราว์เซอร์ฝังของ LINE/Facebook จึงซ่อนไว้
    $rbLine = ! $rbUser && rescue(function () {
        $line = \App\Models\LineOaSetting::getActive();

        return $line && $line->login_channel_id && $line->channel_secret;
    }, false, true);
    $rbGoogle = ! $rbUser && rescue(fn () => \App\Models\GoogleOAuthSetting::isConfigured() && ! \App\Support\InAppBrowser::current(), false, true);
    $rbSteps = [
        ['title' => 'สมัครสมาชิกฟรี', 'text' => match (true) {
            $rbLine && $rbGoogle => 'ใช้ LINE, Google หรืออีเมลก็ได้',
            $rbLine => 'ใช้ LINE หรืออีเมลก็ได้',
            $rbGoogle => 'ใช้ Google หรืออีเมลก็ได้',
            default => 'ใช้อีเมลของคุณ',
        }],
        ['title' => 'เลือกสิ่งที่อยากทำ', 'text' => 'ซื้อของ ส่งของ เปิดร้าน หรือขยายโครงข่าย'],
        ['title' => 'ทำตามหน้าจอ', 'text' => 'ทำบนมือถือได้ทั้งหมด พร้อมเริ่มเมื่อไรระบบแจ้งให้ทราบ'],
    ];

    $rbJoin = [
        ['img' => 'home/rider-m.webp', 'tag' => 'รับสมัครทั่วประเทศ', 'title' => 'ไรเดอร์', 'text' => 'รับงานส่งใกล้บ้าน เปิดหรือปิดรับงานได้เอง ไม่มีกะบังคับ',
            'points' => ['อายุ 18 ปีขึ้นไป มีบัตรประชาชน', 'ใช้มอเตอร์ไซค์ รถยนต์ จักรยาน หรือเดินส่งก็ได้', 'ส่งสำเร็จ ค่าส่งส่วนของคุณเข้ากระเป๋าเงิน'],
            'cta' => [['label' => 'สมัครไรเดอร์', 'href' => $rbUser ? $rbR('user.rider.dashboard') : $rbR('taladsod.landing.rider')]]],
        ['img' => 'home/store-m.webp', 'tag' => 'เลือกได้ 2 แบบ', 'title' => 'ร้านค้า', 'text' => 'ลงสินค้า รับออเดอร์ และคุยกับลูกค้าได้จากมือถือ',
            'points' => array_values(array_filter(['ร้านตลาดไทยพร้อม: อาหาร ของสด รถเข็น ขายคนใกล้บ้าน', $rbGpOffer, 'ร้าน e-commerce: ส่งทั่วไทย มีระบบขายหน้าร้านและไลฟ์สด'])),
            'cta' => [
                ['label' => 'เปิดร้านตลาด', 'href' => $rbR('taladsod.landing.seller')],
                ['label' => 'เปิดร้าน e-commerce', 'href' => $rbUser ? $rbR('user.seller-apply.index') : $rbR('register', ['as' => 'shop'], url('/register'))],
            ]],
        ['img' => 'home/partner-m.webp', 'tag' => 'เปิดรับทุกพื้นที่', 'title' => 'นักธุรกิจ ขยายโครงข่าย', 'text' => 'ชวนร้านค้า ไรเดอร์ และผู้ซื้อในพื้นที่ของคุณมาใช้ไทยพร้อม',
            'points' => ['รับค่าบริหารสายงานจากค่า GP ของคำสั่งซื้อที่ส่งสำเร็จ', 'สมัครและอัปเกรดไม่มีค่าใช้จ่าย', 'ได้ตามยอดขายจริงของทีม ไม่การันตีรายได้'],
            'cta' => [['label' => 'สมัครเป็นนักธุรกิจ', 'href' => $rbUser ? $rbR('user.mlm.management') : $rbR('register', ['member_type' => 'business'], url('/register'))]]],
    ];
@endphp

<section class="hm-sec hm-join" id="hm-join" aria-labelledby="hm-join-title">
    <div class="hm-wrap">
        <header class="hm-join__head">
            <h2 id="hm-join-title">มาร่วมงานกับไทยพร้อม</h2>
            <p>เปิดรับทั้งไรเดอร์ ร้านค้า และนักธุรกิจ ทั่วประเทศ</p>
        </header>
        @guest
            <div class="hm-start">
                <ol class="hm-steps">
                    @foreach($rbSteps as $i => $step)
                        <li><span class="hm-steps__no" aria-hidden="true">{{ $i + 1 }}</span><div><h3>{{ $step['title'] }}</h3><p>{{ $step['text'] }}</p></div></li>
                    @endforeach
                </ol>
                <div class="hm-start__act">
                    @if($rbLine)
                        <a href="{{ $rbR('line.login') }}" class="hm-btn hm-btn--gold"><i class="fab fa-line" aria-hidden="true"></i> สมัครด้วย LINE</a>
                    @endif
                    @if($rbGoogle)
                        <a href="{{ $rbR('google.login') }}" class="hm-btn hm-btn--line"><i class="fab fa-google" aria-hidden="true"></i> สมัครด้วย Google</a>
                    @endif
                    <a href="{{ $rbR('register', [], url('/register')) }}" class="hm-btn {{ $rbLine ? 'hm-btn--line' : 'hm-btn--gold' }}"><i class="fas fa-envelope" aria-hidden="true"></i> สมัครด้วยอีเมล</a>
                </div>
            </div>
        @endguest
        <div class="hm-join__grid" data-tour="site.home.earn">
            @foreach($rbJoin as $j)
                <article class="hm-jcard">
                    <img src="{{ $rbImg($j['img']) }}" alt="" width="800" height="600" loading="lazy" decoding="async">
                    <div class="hm-jcard__txt">
                        <p class="hm-tag">{{ $j['tag'] }}</p>
                        <h3>{{ $j['title'] }}</h3>
                        <p>{{ $j['text'] }}</p>
                        <ul>
                            @foreach($j['points'] as $point)
                                <li><i class="fas fa-check" aria-hidden="true"></i>{{ $point }}</li>
                            @endforeach
                        </ul>
                        <div class="hm-jcard__act">
                            @foreach($j['cta'] as $k => $cta)
                                <a href="{{ $cta['href'] }}" class="hm-btn {{ $k === 0 ? 'hm-btn--gold' : 'hm-btn--night' }}">{{ $cta['label'] }}</a>
                            @endforeach
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>
