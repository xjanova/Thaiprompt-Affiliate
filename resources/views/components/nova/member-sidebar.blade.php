{{--
 | เมนูข้างพื้นที่สมาชิก — ธีมโนวา (กรมท่า + ทอง)
 | 🚨 เมนูมาจาก config/menus.php → MenuService::getMenuForRole('user') เท่านั้น — ห้ามเขียนเมนูลงไฟล์นี้ (.claude/MENU_RULES.md)
 | จอแคบ (< 1100px) กลายเป็นลิ้นชักเลื่อนจากซ้าย คุมด้วย menuOpen / closeMenu() ของ x-data="nvmShell" ใน layout
 | เมนูปักหมุด อ่านจาก $store.pinnedMenus (namespace 'user' ชุดเดียวกับเมนูข้างธีม V4) — ปักเพิ่มได้จากหน้าอื่นที่ใช้ธีม V4
 |
 | props: menus  array   เมนูที่ MenuService คืนมา (layout ส่งให้)
 |        area   string  'user' (สมาชิก) | 'seller' (ร้านค้า — เมนู config/menus.php['seller'], ปักหมุด namespace 'seller')
 |                       | 'rider' (แผงไรเดอร์ — เมนู config/menus.php['rider'] + ป้ายชื่อไรเดอร์ด้านบน)
 |                       | 'provider' (แผงงานช่างและบริการ — เมนู config/menus.php['provider'] + ป้ายชื่อผู้รับงานด้านบน)
 --}}
@props(['menus' => [], 'area' => 'user'])
@php
    $nvmArea = in_array($area, ['seller', 'rider', 'provider', 'ceo', 'zone'], true) ? $area : 'user';
    $nvmSideRider = $nvmArea === 'rider' ? \App\Support\RiderPanel::riderOf(auth()->user()) : null;
    $nvmSideProvider = $nvmArea === 'provider' ? \App\Support\ProviderPanel::providerOf(auth()->user()) : null;

    $nvmCurRoute = request()->route()?->getName();
    $nvmCurPath = rtrim(parse_url(url()->current(), PHP_URL_PATH) ?? '', '/');

    /**
     * ให้คะแนนความตรงของเมนูกับหน้าปัจจุบัน (0 = ไม่ใช่หน้านี้ ยิ่งเจาะจงยิ่งสูง)
     * หลักเดียวกับ components/theme-v4/sidebar — ตัวที่เจาะจงที่สุดชนะ จึงติด active ได้ทีละอันเสมอ
     */
    $nvmScore = function (array $it) use ($nvmCurRoute, $nvmCurPath): int {
        if (! empty($it['external'])) {
            return 0;
        }
        $best = 0;
        $r = $it['route'] ?? null;
        if ($r && $nvmCurRoute) {
            $base = preg_replace('/\.(index|show|edit|create)$/', '', $r);
            if ($nvmCurRoute === $r) {
                $best = 300000;
            } elseif ($base !== '' && str_starts_with($nvmCurRoute, $base.'.')) {
                $best = 200000 + strlen($base);
            }
        }
        $u = $it['url'] ?? null;
        if ($u && $u !== '#') {
            $iu = rtrim(parse_url($u, PHP_URL_PATH) ?? '', '/');
            if ($iu !== '' && $nvmCurPath !== '') {
                if ($iu === $nvmCurPath) {
                    $best = max($best, 100000 + strlen($iu));
                } elseif (str_starts_with($nvmCurPath.'/', $iu.'/')) {
                    $best = max($best, strlen($iu));
                }
            }
        }

        return $best;
    };

    $nvmBest = 0;
    $nvmActiveGroup = null;
    $nvmActiveKey = null;
    foreach ($menus as $gi => $g) {
        $gid = $g['id'] ?? \Illuminate\Support\Str::slug($g['label'] ?? 'g');
        if (($s = $nvmScore($g)) > $nvmBest) {
            [$nvmBest, $nvmActiveGroup, $nvmActiveKey] = [$s, $gid, "g{$gi}"];
        }
        foreach (($g['submenu'] ?? []) as $si => $sub) {
            if (is_array($sub) && ($s = $nvmScore($sub)) > $nvmBest) {
                [$nvmBest, $nvmActiveGroup, $nvmActiveKey] = [$s, $gid, "g{$gi}s{$si}"];
            }
        }
    }

    // จุดชี้ของน้อง Eve โหมดสอน (data-tour) — เฉพาะเมนูหลักฝั่งร้านค้า เขียนเป็นข้อความตรงตัวให้เทสต์ค้นเจอ
    $nvmTour = $nvmArea === 'seller' ? [
        'dashboard' => 'data-tour="shop.nav.dashboard"',
        'marketing' => 'data-tour="shop.nav.marketing"',
        'notifications' => 'data-tour="shop.nav.notifications"',
        'products' => 'data-tour="shop.nav.products"',
        'pos' => 'data-tour="shop.nav.pos"',
        'sales' => 'data-tour="shop.nav.orders"',
        'shipping' => 'data-tour="shop.nav.shipping"',
        'customer-chat' => 'data-tour="shop.nav.chat"',
        'wallet' => 'data-tour="shop.nav.wallet"',
        'analytics' => 'data-tour="shop.nav.analytics"',
        'settings' => 'data-tour="shop.nav.settings"',
    ] : [];

    // ไอคอนใน config เป็นอีโมจิหรือคลาส Font Awesome — แสดงได้ทั้งสองแบบ
    $nvmIcon = fn ($icon) => str_contains((string) $icon, 'fa-')
        ? '<i class="'.e($icon).'" aria-hidden="true"></i>'
        : e($icon ?: '•');
@endphp

<nav id="nvm-side" class="nvm-side" :class="menuOpen ? 'is-open' : ''" aria-label="{{ match ($nvmArea) { 'seller' => 'เมนูร้านค้า', 'rider' => 'เมนูไรเดอร์', 'provider' => 'เมนูงานช่างและบริการ', 'ceo' => 'เมนู CEO', 'zone' => 'เมนูผู้จัดการเขต', default => 'เมนูสมาชิก' } }}" @if($nvmArea === 'seller') data-tour="shop.nav.menu" @elseif($nvmArea === 'rider') data-tour="rider.nav" @elseif($nvmArea === 'provider') data-tour="provider.nav" @elseif(in_array($nvmArea, ['ceo', 'zone'], true)) data-tour="network.leadership.nav" @endif
     x-data="{ openId: @js($nvmActiveGroup) }"
     x-init="$nextTick(() => {
         {{-- เลื่อนเฉพาะในเมนู (ไม่ใช้ scrollIntoView เพราะจะลากทั้งหน้าเลื่อนตาม) และเลื่อนเมื่อเมนูที่เปิดอยู่ตกขอบล่างเท่านั้น --}}
         const a = $el.querySelector('[data-nvm-active]');
         if (! a) return;
         const top = a.getBoundingClientRect().top - $el.getBoundingClientRect().top + $el.scrollTop;
         if (top > $el.clientHeight * 0.6) $el.scrollTop = top - $el.clientHeight / 2;
     })">

    <div class="nvm-side__head">
        <x-theme-v4.brand-logo :height="30" variant="dark" />
        <button class="nvm-ibtn" type="button" @click="closeMenu()" aria-label="ปิดเมนู"><svg class="nvm-ico"><use href="#nvm-i-close"/></svg></button>
    </div>

    {{-- ป้ายชื่อไรเดอร์: รู้ทันทีว่าอยู่ในแผงไรเดอร์ และตอนนี้รับงานอยู่หรือไม่ --}}
    @if($nvmSideRider)
        <div class="nvm-side__rider is-{{ $nvmSideRider->status === 'approved' ? $nvmSideRider->availability : 'offline' }}">
            <span class="nvm-side__rider-pic">
                @if($nvmSideRider->profile_image)
                    <img src="{{ route('user.rider.documents.file', ['type' => 'profile']) }}" alt="" width="44" height="44">
                @else
                    <svg class="nvm-ico"><use href="#nvm-i-{{ \App\Support\RiderWebUi::novaVehicleIcon($nvmSideRider->vehicle_type) }}"/></svg>
                @endif
            </span>
            <span class="nvm-side__rider-txt">
                <b>{{ $nvmSideRider->full_name }}</b>
                <small>{{ $nvmSideRider->status === 'approved' ? $nvmSideRider->availability_text : $nvmSideRider->status_text }}</small>
            </span>
        </div>
    @endif

    {{-- ป้ายชื่อผู้รับงาน: รู้ทันทีว่าอยู่ในแผงงานช่าง และตอนนี้เปิดรับงานอยู่หรือไม่ --}}
    @if($nvmSideProvider)
        <div class="nvm-side__rider is-{{ \App\Support\ProviderPanel::lampOf($nvmSideProvider) }}">
            <span class="nvm-side__rider-pic">
                @if($nvmSideProvider->profile_photo)
                    <img src="{{ \App\Support\ProviderPanel::photoUrl($nvmSideProvider) }}" alt="" width="44" height="44" onerror="this.remove()">
                @else
                    <svg class="nvm-ico"><use href="#nvm-i-user"/></svg>
                @endif
            </span>
            <span class="nvm-side__rider-txt">
                <b>{{ $nvmSideProvider->display_name ?: $nvmSideProvider->name }}</b>
                <small>{{ \App\Support\ProviderPanel::statusText($nvmSideProvider) }}</small>
            </span>
        </div>
    @endif

    {{-- เมนูเด่น (featured ใน config/menus.php) อยู่บนสุดเสมอ เหนือเมนูปักหมุด --}}
    @foreach($menus as $gi => $group)
        @if(! empty($group['featured']))
            <x-classroom.menu-link :menu="$group" :active="$nvmActiveKey === 'g'.$gi" @click="closeMenu()" />
        @endif
    @endforeach

    {{-- เมนูปักหมุด --}}
    <template x-if="$store.pinnedMenus && $store.pinnedMenus.getPinnedMenus(@js($nvmArea)).length > 0">
        <div>
            <div class="nvm-side__label">Pinned · ปักหมุด</div>
            <template x-for="p in $store.pinnedMenus.getPinnedMenus(@js($nvmArea))" :key="p.key">
                <a class="nvm-side__item" :href="p.url" @click="closeMenu()">
                    <span class="nvm-side__ic"><svg class="nvm-ico" style="width:15px;height:15px"><use href="#nvm-i-pin"/></svg></span>
                    <span class="nvm-side__txt"><span x-text="p.label"></span></span>
                </a>
            </template>
            <hr class="nvm-side__hr">
        </div>
    </template>

    <div class="nvm-side__label">{{ match ($nvmArea) { 'seller' => 'Shop · ร้านค้าของฉัน', 'rider' => 'Rider · แผงไรเดอร์', 'provider' => 'Service · งานช่างและบริการ', 'ceo' => 'CEO · แผงบริหาร', 'zone' => 'Zone · ผู้จัดการเขต', default => 'Member · เมนูของฉัน' } }}</div>

    @foreach($menus as $gi => $group)
        @continue(! empty($group['featured']))
        @php
            $gid = $group['id'] ?? \Illuminate\Support\Str::slug($group['label'] ?? 'g');
            $subs = is_array($group['submenu'] ?? null) ? $group['submenu'] : [];
            $gUrl = $group['url'] ?? '#';
            $gExternal = ! empty($group['external']);
            $gOn = $subs ? ($gid === $nvmActiveGroup) : ($nvmActiveKey === "g{$gi}");
            $gLatin = \Illuminate\Support\Str::headline($gid);
        @endphp

        @if($subs)
            <button type="button" class="nvm-side__item {{ $gOn ? 'is-on' : '' }}" {!! $nvmTour[$gid] ?? '' !!}
                    @click="openId = openId === @js($gid) ? '' : @js($gid)"
                    :aria-expanded="openId === @js($gid)" aria-controls="nvm-sub-{{ $gid }}">
                <span class="nvm-side__ic">{!! $nvmIcon($group['icon'] ?? null) !!}</span>
                <span class="nvm-side__txt"><span>{{ $group['label'] ?? '' }}</span><small>{{ $gLatin }}</small></span>
                @if(! empty($group['badge']))<span class="nvm-side__tag">{{ $group['badge'] }}</span>@endif
                <svg class="nvm-ico nvm-side__chev" :class="openId === @js($gid) ? 'is-open' : ''"><use href="#nvm-i-chev"/></svg>
            </button>
            <div class="nvm-side__sub" id="nvm-sub-{{ $gid }}" x-show="openId === @js($gid)" @if(! $gOn) x-cloak @endif>
                @foreach($subs as $si => $sub)
                    @php
                        if (! is_array($sub)) {
                            continue;
                        }
                        $sLabel = $sub['label'] ?? '';
                        $sUrl = $sub['url'] ?? null;
                        $sOn = $nvmActiveKey === "g{$gi}s{$si}";
                        $sExternal = ! empty($sub['external']);
                    @endphp
                    @if($sLabel === '---' || $sLabel === '')
                        <hr class="nvm-side__hr">
                    @elseif(! $sUrl || $sUrl === '#')
                        <div class="nvm-side__subhead">{{ $sLabel }}</div>
                    @else
                        <a class="nvm-side__sublink {{ $sOn ? 'is-on' : '' }}" href="{{ $sUrl }}"
                           @if($sOn) aria-current="page" data-nvm-active @endif
                           @if($sExternal) target="_blank" rel="noopener" @else @click="closeMenu()" @endif>
                            <span>{{ $sLabel }}</span>
                            @if(! empty($sub['badge']))<span class="nvm-side__tag">{{ $sub['badge'] }}</span>@endif
                            @if($sExternal)<svg class="nvm-ico"><use href="#nvm-i-up"/></svg>@endif
                        </a>
                    @endif
                @endforeach
            </div>
        @else
            <a class="nvm-side__item {{ $gOn ? 'is-on' : '' }}" href="{{ $gUrl }}" {!! $nvmTour[$gid] ?? '' !!}
               @if($gOn) aria-current="page" data-nvm-active @endif
               @if($gExternal) target="_blank" rel="noopener" @else @click="closeMenu()" @endif>
                <span class="nvm-side__ic">{!! $nvmIcon($group['icon'] ?? null) !!}</span>
                <span class="nvm-side__txt"><span>{{ $group['label'] ?? '' }}</span><small>{{ $gLatin }}</small></span>
                @if(! empty($group['badge']))<span class="nvm-side__tag">{{ $group['badge'] }}</span>@endif
            </a>
        @endif
    @endforeach

    <div class="nvm-side__spacer"></div>

    {{-- ชวนโหลดแอป (ไฟล์ APK จากเซิร์ฟเวอร์เราเอง — ลิงก์เดียวกับแถบยืนยันตัวตน) --}}
    <div class="nvm-side__app">
        <b>แอป Thai Prompt</b>
        <p>ครบทุกบริการในมือ แจ้งเตือนรายได้ทันที</p>
        <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ \App\Services\Ekyc\EkycGate::downloadUrl() }}"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg>โหลดแอป Android</a>
        <img src="{{ asset('images/nova/mascot/welcome.webp') }}" alt="" width="92" height="92">
    </div>
</nav>
