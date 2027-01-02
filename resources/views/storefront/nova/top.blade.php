{{--
 | หน้าแรกไทยพร้อม ส่วนบน — include จาก storefront/index.blade.php (โหมดหน้าแรกเท่านั้น)
 | ออกแบบให้คนทุกวัยใช้ได้: สว่าง ตัวหนังสือใหญ่ ปุ่มใหญ่ ไม่มี canvas/เสียง/การ์ดเอียง (2026-12-26)
 |   1) ช่องค้นหาใหญ่ เริ่มที่ตลาดใกล้บ้าน สลับไปช้อปออนไลน์ได้
 |   2) ร้านและของกินใกล้บ้าน ตามรัศมีจริง (storefront/nova/near.blade.php)
 |   3) ปุ่มลัด 8 ปุ่ม
 |   4) แบนเนอร์เลื่อน 4 ใบ + ป้ายรับสมัครไรเดอร์/เปิดร้าน
 |   5) ดีลเด็ด (มีเมื่อยืนยันราคาแล้ว) → สินค้า e-commerce → หมวดหมู่
 | ตัวแปรจากหน้าแม่: $stats $marketListings $shopPicks $flashDeals $flashDealEndTime $flashDealCheckedAt $categories $sfFavIds $sfCoverService
 | สไตล์: public/theme-nova/home.css · สคริปต์แบนเนอร์/คลิป/ปุ่มเลื่อน: public/theme-nova/home.js
 --}}
@php
    $hmR = fn (string $name, array $params = [], ?string $fallback = null) => \Illuminate\Support\Facades\Route::has($name)
        ? route($name, $params)
        : ($fallback ?? url('/'));
    $hmUser = auth()->user();
    $hmImg = fn (string $p) => asset('images/nova/'.$p);
    $hmArt = fn (string $key, string $suffix = '') => asset("images/nova/home/{$key}{$suffix}.webp");
    // คลิปเคลื่อนไหวของแบนเนอร์ (ไม่มีไฟล์ = ใช้ภาพนิ่งอย่างเดียว)
    $hmClip = fn (string $key) => is_file(public_path("images/nova/home/{$key}.mp4"))
        ? asset("images/nova/home/{$key}.mp4").'?v='.filemtime(public_path("images/nova/home/{$key}.mp4"))
        : null;
    $hmAll = (int) ($stats['all'] ?? 0);
    $hmIntro = \App\Support\IntroClip::current(); // คลิปแนะนำน้องพร้อม (คนละตัวกับคลิปแบนเนอร์)

    // หลังบ้านปิด "ส่วนดาวน์โหลดแอป" = ไม่มี #nv-app ในหน้า ปุ่มต้องชี้ไปกล่องคลิปแทน
    $hmDownloads = app(\App\Services\AppDownloadService::class);
    $hmAppSection = $hmDownloads->sectionOn();
    $hmApkReady = $hmAppSection && $hmDownloads->available() !== null;

    // ปลายทางที่ใช้ซ้ำหลายจุด
    $hmMarketUrl = $hmR('taladsod.home', [], url('/taladsod'));
    $hmNearUrl = $hmMarketUrl.'#near-me';
    $hmRiderUrl = $hmUser ? $hmR('user.rider.dashboard') : $hmR('taladsod.landing.rider');
    $hmShopOpenUrl = $hmR('taladsod.landing.seller');
    $hmBusinessUrl = $hmUser ? $hmR('user.mlm.management') : $hmR('register', ['member_type' => 'business'], url('/register'));
    $hmReferralUrl = $hmUser ? $hmR('user.mlm.referral', [], $hmR('user.dashboard')) : $hmR('register', [], url('/register'));

    // แบนเนอร์เลื่อน — พูดเฉพาะสิ่งที่ใช้ได้จริง ห้ามรับประกันรายได้
    $hmSlides = [
        ['key' => 'market', 'tag' => 'ตลาดไทยพร้อม', 'title' => 'ของกินของสด จากร้านใกล้บ้าน',
            'text' => 'อาหาร ผัก ผลไม้ และรถเข็น สั่งแล้วให้ไรเดอร์ไปส่ง หรือแวะรับเองที่ร้าน',
            'cta' => 'เปิดแผนที่ร้าน', 'href' => $hmNearUrl],
        ['key' => 'shop', 'tag' => 'ร้าน e-commerce', 'title' => 'ช้อปออนไลน์ ส่งทั่วไทย',
            'text' => ($hmAll > 0 ? 'มีสินค้าพร้อมขาย '.number_format($hmAll).' รายการ' : 'สินค้าหลากหลายหมวด').' ทั้งของใช้ แฟชั่น มือถือ และของเข้าบ้าน',
            'cta' => 'เลือกซื้อเลย', 'href' => '#hm-shop'],
        ['key' => 'reward', 'tag' => 'สำหรับผู้ซื้อ', 'title' => 'ซื้อกินซื้อใช้ สะสมคะแนน รับปันผล',
            'text' => 'รับปันผลเมื่อคนในทีมซื้อสินค้าที่มีคะแนน คิดจากยอดซื้อจริง 5 ชั้น ไม่การันตีรายได้',
            'cta' => 'ดูวิธีรับปันผล', 'href' => '#hm-rewards'],
        ['key' => 'partner', 'tag' => 'เปิดรับทั่วประเทศ', 'title' => 'นักธุรกิจ ขยายโครงข่าย',
            'text' => 'ชวนร้านค้า ไรเดอร์ และผู้ซื้อในพื้นที่ของคุณ รับส่วนแบ่งจากยอดขายที่เกิดขึ้นจริง',
            'cta' => 'ดูรายละเอียด', 'href' => '#hm-join'],
    ];
    $hmTiles = [
        ['key' => 'rider', 'title' => 'รับไรเดอร์ ทั่วประเทศ', 'text' => 'เลือกเวลาทำงานเอง', 'cta' => 'สมัครไรเดอร์', 'href' => $hmRiderUrl],
        ['key' => 'store', 'title' => 'เปิดร้าน กับไทยพร้อม', 'text' => 'ขายใกล้บ้านหรือทั่วไทย', 'cta' => 'เปิดร้านเลย', 'href' => $hmShopOpenUrl],
    ];

    // ปุ่มลัด — ไอคอนชุดเดียวกับแอป ชื่อสั้นอ่านแล้วรู้ทันทีว่าไปไหน
    $hmQuick = [
        ['icon' => 'basket', 'label' => 'ตลาดไทยพร้อม', 'href' => $hmMarketUrl],
        ['icon' => 'cart', 'label' => 'แผนที่ร้าน', 'href' => $hmNearUrl],
        ['icon' => 'bag', 'label' => 'ช้อปออนไลน์', 'href' => '#hm-shop'],
        ['icon' => 'wallet', 'label' => 'กระเป๋าเงิน', 'href' => $hmR('user.wallet.index', [], url('/login'))],
        ['icon' => 'scooter', 'label' => 'สมัครไรเดอร์', 'href' => $hmRiderUrl],
        ['icon' => 'store', 'label' => 'เปิดร้าน', 'href' => $hmShopOpenUrl],
        ['icon' => 'gift', 'label' => 'ชวนเพื่อน', 'href' => $hmReferralUrl],
        ['icon' => 'tarot', 'label' => 'ดูดวง', 'href' => (string) config('services.juntra.url', 'https://xn--82c4af5bzdj.online')],
    ];

    $hmMarket = $marketListings ?? collect();
    $hmPicks = $shopPicks ?? collect();
    $hmDeals = $flashDeals ?? collect();

    // หมวดหมู่: จับคู่ภาพด้วย slug หรือชื่อหมวด (ลำดับสำคัญ: สุขภาพก่อนอาหาร เพราะ "อาหารเสริม")
    $hmCatKeys = [
        'wallet' => ['wallet', 'topup', 'top-up', 'เติมเงิน'],
        'electronics' => ['electronic', 'gadget', 'อิเล็กทรอ'],
        'fashion' => ['fashion', 'apparel', 'แฟชั่น', 'เสื้อผ้า'],
        'beauty' => ['beauty', 'cosmetic', 'ความงาม'],
        'health' => ['health', 'supplement', 'vitamin', 'สุขภาพ', 'อาหารเสริม'],
        'home' => ['home', 'garden', 'บ้าน'],
        'sports' => ['sport', 'outdoor', 'fitness', 'กีฬา'],
        'books' => ['book', 'stationery', 'หนังสือ', 'เครื่องเขียน'],
        'toys' => ['toy', 'hobb', 'ของเล่น'],
        'food' => ['food', 'beverage', 'drink', 'snack', 'อาหาร', 'เครื่องดื่ม'],
        'pets' => ['pet', 'สัตว์เลี้ยง'],
        'amulet' => ['amulet', 'lucky', 'สายมู', 'เครื่องราง', 'มงคล'],
    ];
    $hmCatKey = function ($cat) use ($hmCatKeys) {
        $hay = mb_strtolower(($cat->slug ?? '').' '.($cat->name ?? ''));
        foreach ($hmCatKeys as $key => $needles) {
            foreach ($needles as $n) {
                if (str_contains($hay, $n)) {
                    return $key;
                }
            }
        }

        return null;
    };
@endphp

{{-- ════════ ค้นหา ════════ --}}
<section id="nv-hero" class="hm-hero" aria-labelledby="hm-hero-title">
    <img class="hm-hero__kanok hm-hero__kanok--l" src="{{ $hmImg('brand/kanok-gold.webp') }}" alt="" aria-hidden="true" decoding="async">
    <img class="hm-hero__kanok hm-hero__kanok--r" src="{{ $hmImg('brand/kanok-gold.webp') }}" alt="" aria-hidden="true" decoding="async">
    <div class="hm-wrap">
        <h1 class="hm-hero__title" id="hm-hero-title"><span class="nv-nw">อยากได้อะไร</span> <span class="nv-nw">หาได้ที่ไทยพร้อม</span></h1>
        <p class="hm-hero__sub"><span class="nv-nw">ของกินของสดจากร้านใกล้บ้าน</span> <span class="nv-nw">และสินค้าออนไลน์ส่งทั่วไทย</span></p>

        <form class="hm-search" method="GET" role="search" action="{{ $hmR('taladsod.search', [], $hmMarketUrl) }}"
              :action="market ? @js($hmR('taladsod.search', [], $hmMarketUrl)) : @js(route('storefront.index'))"
              x-data="{ market: true, place: window.hmPlace || null, q: '', items: [], timer: null, seq: 0,
                        pick(m) { this.market = m; this.items = []; this.$refs.q.focus(); },
                        suggest() {
                            clearTimeout(this.timer);
                            const word = this.q.trim(), my = ++this.seq;
                            if (this.market || word.length < 2) { this.items = []; return; }
                            this.timer = setTimeout(() => {
                                fetch(@js($hmR('storefront.search', [], '')) + '?q=' + encodeURIComponent(word), { headers: { 'Accept': 'application/json' } })
                                    .then(r => r.ok ? r.json() : [])
                                    .then(d => { if (my === this.seq && !this.market) { this.items = Array.isArray(d) ? d.slice(0, 6) : []; } })
                                    .catch(() => { this.items = []; });
                            }, 300);
                        } }"
              @submit="if (! q.trim()) { $event.preventDefault(); $refs.q.focus(); }"
              @hm-place.window="place = $event.detail"
              @click.outside="items = []" @keydown.escape="items = []">
            <div class="hm-search__tabs" role="group" aria-label="อยากหาของแบบไหน">
                <button type="button" class="hm-search__tab is-on" :class="{ 'is-on': market }" aria-pressed="true" :aria-pressed="market.toString()" @click="pick(true)"><i class="fas fa-carrot" aria-hidden="true"></i> ตลาดใกล้บ้าน</button>
                <button type="button" class="hm-search__tab" :class="{ 'is-on': ! market }" aria-pressed="false" :aria-pressed="(! market).toString()" @click="pick(false)"><i class="fas fa-bag-shopping" aria-hidden="true"></i> ช้อปออนไลน์</button>
            </div>
            <div class="hm-search__box">
                <label for="hm-q" class="nv-sr">พิมพ์ชื่อสินค้าที่ต้องการ</label>
                <input id="hm-q" x-ref="q" type="search" name="q" :name="market ? 'q' : 'search'" x-model="q" @input="suggest()" autocomplete="off" enterkeyhint="search" maxlength="100"
                       placeholder="พิมพ์ชื่ออาหารหรือของสด เช่น ส้มตำ" :placeholder="market ? 'พิมพ์ชื่ออาหารหรือของสด เช่น ส้มตำ' : 'พิมพ์ชื่อสินค้า เช่น รองเท้า อาหารแมว'">
                {{-- รู้ตำแหน่งแล้ว: ค้นหาเฉพาะร้านในระยะที่เลือกไว้ด้านล่าง --}}
                <template x-if="market && place"><span hidden><input type="hidden" name="lat" :value="place.lat"><input type="hidden" name="lng" :value="place.lng"><input type="hidden" name="radius" :value="place.radius"></span></template>
                <button type="submit" class="hm-search__go"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                <div class="hm-search__list" x-show="items.length > 0" x-cloak>
                    <template x-for="s in items" :key="s.id">
                        <a :href="@js($hmR('shop.show', ['slug' => '__SLUG__'], url('/shop/__SLUG__'))).replace('__SLUG__', encodeURIComponent(s.slug || s.id))">
                            <span class="hm-search__thumb"><img x-show="s.main_image_url" :src="s.main_image_url" alt=""></span>
                            <span class="hm-search__name" x-text="s.name"></span>
                            <b x-text="'฿' + Number(s.price || 0).toLocaleString('th-TH')"></b>
                        </a>
                    </template>
                </div>
            </div>
        </form>

        {{-- ปุ่มลัดไปคลิปแนะนำ + โหลดแอป (เห็นตั้งแต่จอแรกบนมือถือ) — ทำงานคู่กับ storefront/nova/app-band --}}
        <div data-tour="site.home.start" class="hm-hero__start">
            <a href="{{ $hmAppSection ? '#nv-app' : '#nv-intro-sec' }}" data-nv-intro><i class="fas fa-circle-play" aria-hidden="true"></i> ดูคลิปแนะนำ{{ $hmIntro['minutes'] ? ' '.$hmIntro['minutes'] : '' }}</a>
            @if($hmAppSection)
                <a href="#nv-app"><i class="fab fa-android" aria-hidden="true"></i> {{ $hmApkReady ? 'โหลดแอปฟรี' : 'แอป Thai Prompt' }}</a>
            @endif
        </div>
    </div>
</section>

@include('storefront.nova.near')

{{-- ════════ ปุ่มลัด ════════ --}}
<nav class="hm-wrap" aria-label="บริการทั้งหมด">
    <ul class="hm-quick" id="nv-svc-grid" data-tour="order.browse.services">
        @foreach($hmQuick as $item)
            <li><a href="{{ $item['href'] }}"><img src="{{ $hmImg('icons/'.$item['icon'].'.webp') }}" alt="" width="96" height="96" decoding="async" draggable="false"><span>{{ $item['label'] }}</span></a></li>
        @endforeach
    </ul>
</nav>

{{-- ════════ แบนเนอร์เลื่อน + ป้ายรับสมัคร ════════ --}}
<section class="hm-wrap hm-show" aria-label="แนะนำบริการของไทยพร้อม">
    <div class="hm-car" data-hm-car role="group" aria-roledescription="แบนเนอร์เลื่อน" aria-label="บริการของไทยพร้อม {{ count($hmSlides) }} เรื่อง">
        <div class="hm-car__track" data-hm-track>
            @foreach($hmSlides as $i => $s)
                <article class="hm-slide" data-hm-slide aria-label="เรื่องที่ {{ $i + 1 }} จาก {{ count($hmSlides) }}">
                    <div class="hm-slide__media" aria-hidden="true">
                        <picture>
                            <source media="(max-width: 639px)" srcset="{{ $hmArt($s['key'], '-m') }}">
                            <img src="{{ $hmArt($s['key']) }}" alt="" width="1280" height="720" decoding="async" @if($i === 0) fetchpriority="high" @else loading="lazy" @endif draggable="false">
                        </picture>
                        @if($clip = $hmClip($s['key']))
                            <video data-hm-clip data-src="{{ $clip }}" muted loop playsinline preload="none" disablepictureinpicture tabindex="-1"></video>
                        @endif
                    </div>
                    <div class="hm-slide__txt">
                        <p class="hm-tag">{{ $s['tag'] }}</p>
                        <h2>@foreach(explode(' ', $s['title']) as $part)<span class="nv-nw">{{ $part }}</span> @endforeach</h2>
                        <p>{{ $s['text'] }}</p>
                        <a href="{{ $s['href'] }}" class="hm-btn hm-btn--gold hm-cover">{{ $s['cta'] }} <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="hm-car__ctl">
            <button type="button" class="hm-round hm-car__arrow" data-hm-prev aria-label="แบนเนอร์ก่อนหน้า"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
            <div class="hm-car__dots">
                @foreach($hmSlides as $i => $s)
                    <button type="button" data-hm-dot="{{ $i }}" aria-label="ดูเรื่อง {{ $s['title'] }}" @if($i === 0) aria-current="true" @endif><span></span></button>
                @endforeach
            </div>
            <button type="button" class="hm-round" data-hm-pause aria-label="หยุดเลื่อนแบนเนอร์" hidden><i class="fas fa-pause" aria-hidden="true"></i></button>
            <button type="button" class="hm-round hm-car__arrow" data-hm-next aria-label="แบนเนอร์ถัดไป"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
        </div>
    </div>

    <div class="hm-tiles">
        @foreach($hmTiles as $t)
            <article class="hm-tile">
                <div class="hm-tile__media" aria-hidden="true">
                    <picture>
                        <source media="(max-width: 639px)" srcset="{{ $hmArt($t['key'], '-m') }}">
                        <img src="{{ $hmArt($t['key']) }}" alt="" width="1280" height="720" decoding="async" draggable="false">
                    </picture>
                    @if($clip = $hmClip($t['key']))
                        <video data-hm-clip data-src="{{ $clip }}" muted loop playsinline preload="none" disablepictureinpicture tabindex="-1"></video>
                    @endif
                </div>
                <div class="hm-tile__txt">
                    <h2>@foreach(explode(' ', $t['title']) as $part)<span class="nv-nw">{{ $part }}</span> @endforeach</h2>
                    <p>{{ $t['text'] }}</p>
                    <a href="{{ $t['href'] }}" class="hm-btn hm-btn--navy hm-cover">{{ $t['cta'] }}</a>
                </div>
            </article>
        @endforeach
    </div>
    <p class="hm-show__note">ภาพประกอบในแบนเนอร์สร้างด้วย AI</p>
</section>

{{-- ════════ ดีลเด็ด (มีเมื่อยืนยันราคากับปลายทางแล้วเท่านั้น) ════════ --}}
@if($hmDeals->count() > 0)
    <section class="hm-wrap hm-sec" id="nv-deals" aria-labelledby="hm-deals-title"
             x-data="{ end: new Date({{ \Illuminate\Support\Js::from($flashDealEndTime ?? now()->addHours(3)->toIso8601String()) }}).getTime(), h: '00', m: '00', s: '00',
                       tick() { const d = Math.max(0, this.end - Date.now()); this.h = String(Math.floor(d / 3600000)).padStart(2, '0'); this.m = String(Math.floor(d % 3600000 / 60000)).padStart(2, '0'); this.s = String(Math.floor(d % 60000 / 1000)).padStart(2, '0'); } }"
             x-init="tick(); setInterval(() => tick(), 1000)">
        <div class="hm-panel hm-panel--deal">
            <header class="hm-head">
                <img class="hm-head__ic" src="{{ $hmImg('icons/gift.webp') }}" alt="" width="96" height="96" loading="lazy" decoding="async">
                <div class="hm-head__txt">
                    <p class="hm-tag">ส่วนลด</p>
                    <h2 id="hm-deals-title">ดีลเด็ด ราคายืนยันแล้ว</h2>
                    <p class="hm-timer">ตรวจราคารอบถัดไปใน <b x-text="h">00</b>:<b x-text="m">00</b>:<b x-text="s">00</b>
                        @if($flashDealCheckedAt)<span>ตรวจล่าสุด {{ $flashDealCheckedAt->timezone('Asia/Bangkok')->format('H:i') }} น.</span>@endif
                    </p>
                </div>
                <div class="hm-head__act">
                    <a href="{{ route('storefront.index', ['deals' => 1, 'sort_by' => 'discount']) }}" class="hm-btn hm-btn--line">ดูดีลทั้งหมด</a>
                </div>
            </header>
            <div class="hm-rail" data-hm-rail data-tour="order.browse.deals">
                @foreach($hmDeals as $deal)
                    <div class="hm-rail__item"><x-theme-v4.product-card :product="$deal" :favorited="in_array((int) $deal->id, $sfFavIds, true)" /></div>
                @endforeach
            </div>
        </div>
    </section>
@endif

{{-- ════════ ร้าน e-commerce + หมวดหมู่ ════════ --}}
<section class="hm-wrap hm-sec" id="hm-shop" aria-labelledby="hm-shop-title">
    <div class="hm-panel hm-panel--shop">
        <header class="hm-head">
            <img class="hm-head__ic" src="{{ $hmImg('icons/bag.webp') }}" alt="" width="96" height="96" loading="lazy" decoding="async">
            <div class="hm-head__txt">
                <p class="hm-tag">ร้าน e-commerce</p>
                <h2 id="hm-shop-title">ช้อปออนไลน์ ส่งทั่วไทย</h2>
                <p>{{ match (true) { $hmPicks->isEmpty() => 'เลือกดูตามหมวดที่สนใจ', $shopRanked ?? false => 'แนะนำจากความนิยม รีวิว ร้านใกล้คุณ และหมวดที่คุณสนใจ', default => 'สินค้ายอดนิยม เรียงตามยอดขาย' } }}</p>
            </div>
            <div class="hm-head__act">
                <a href="#products" class="hm-btn hm-btn--gold"><i class="fas fa-bag-shopping" aria-hidden="true"></i> ดูสินค้าทั้งหมด</a>
                <a href="{{ route('storefront.stores') }}" class="hm-btn hm-btn--line">ดูร้านค้า</a>
            </div>
        </header>
        @if($hmPicks->isNotEmpty())
            <div class="hm-rail" data-hm-rail @if($shopRanked ?? false) data-hm-picks="{{ route('storefront.picks') }}" data-seen="{{ route('storefront.picks.seen') }}" @endif>
                @include('storefront.nova.shop-picks', ['picks' => $hmPicks, 'favIds' => $sfFavIds])
            </div>
        @endif

        @if($categories && $categories->count() > 0)
            <div id="nv-cats" class="hm-cats">
                <h3>เลือกตามหมวดหมู่</h3>
                <ul data-tour="order.browse.categories">
                    @foreach($categories->take(12) as $cat)
                        @php
                            $hmKey = $hmCatKey($cat);
                            $hmCatImg = $hmKey ? $hmImg('cat/'.$hmKey.'.webp') : ($sfCoverService->cover($cat)['urls'][0] ?? null);
                            $hmCatCount = (int) ($cat->total_products_count ?? $cat->products_count ?? 0);
                        @endphp
                        <li>
                            <a href="{{ route('storefront.index', ['category' => $cat->slug]) }}">
                                <span class="hm-cats__img" aria-hidden="true">@if($hmCatImg)<img src="{{ $hmCatImg }}" alt="" width="720" height="360" loading="lazy" decoding="async" draggable="false">@endif</span>
                                <b>{{ $cat->name }}</b>
                                @if($hmCatCount > 0)<small>{{ number_format($hmCatCount) }} รายการ</small>@endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</section>
