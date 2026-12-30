{{--
    จำลองรายได้ตามแผนปัจจุบัน (ธีมโนวา) — IncomePlanController@income
    ตัวแปร: $rates (อัตราจริงเท่าที่ผู้ดูมีสิทธิ์เห็น — IncomePlanRates::forAudience) · คำนวณในเบราว์เซอร์ ไม่แตะเงินและไม่บันทึกลงฐานข้อมูล
    เปิดพร้อมบทบาทได้: ?role=shop|rider|friends|fortune|team|zone|live (ห้องเรียนใช้ลิงก์แบบนี้) · zone เฉพาะคีย์แมนขึ้นไป คนอื่นเปิดลิงก์นี้ได้หน้าปกติพร้อมข้อความบอก
--}}
@extends('layouts.user-nova')

@section('title', 'จำลองรายได้')

@include('user.mlm.partials.plan-assets')

@php
    $nvR = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $pvLevels = collect($rates['pv']['levels'])->map(fn ($l) => $n($l['percentage']))->implode(' / ');

    // บทบาท: ชื่อ · คำอธิบายสั้น · ภาพ
    $seesZone = isset($rates['gp']['zone']);
    $feePercent = fn (string $part) => $n($rates['trip']['enabled'] ? (100 - $rates['rider']['share']) * $rates['trip']['pool'] / 100 * $rates['gp'][$part] / 100 : 0);
    $roles = array_filter([
        'shop' => ['เปิดร้านขายของ', 'ตลาดไทยพร้อมหรือร้าน e-commerce', 'images/nova/icons/store.webp'],
        'rider' => ['วิ่งงานไรเดอร์', 'ได้ '.$n($rates['rider']['share']).'% ของค่าส่ง', 'images/nova/icons/scooter.webp'],
        'friends' => ['ชวนเพื่อนซื้อของ', 'ค่าแนะนำ '.count($rates['pv']['levels']).' ชั้น', 'images/nova/icons/basket.webp'],
        'fortune' => ['แนะนำดูดวง', 'ได้ทุกบิลของเพื่อน', 'images/nova/icons/tarot.webp'],
        'team' => ['สายงานนักธุรกิจ', 'ส่วนแบ่ง GP '.count($rates['gp']['levels']).' ชั้น', 'images/nova/deco/coins.webp'],
        'zone' => $seesZone ? ['ผู้จัดการเขต', 'ดูแลร้านในอำเภอ', 'images/nova/deco/scroll.webp'] : null,
        'live' => ['ไลฟ์และบริการ', 'ของขวัญ ทิป และงานช่าง', 'images/nova/deco/lantern.webp'],
    ]);
    $preset = array_key_exists((string) request()->query('role'), $roles) ? (string) request()->query('role') : '';

    $presets = ['market' => 'แม่ค้าตลาดไทยพร้อม', 'online' => 'ร้าน e-commerce', 'rider' => 'ไรเดอร์หลังเลิกงาน', 'friend' => 'ชวนเพื่อนและแนะนำดูดวง', 'builder' => 'สร้างทีม'];
    $wd = $rates['withdraw'];
@endphp

@section('content')
<div class="nvm-stack nvm-pl" x-data="nvmPlanIncome(@js(array_map(fn ($r) => $r[0], $roles)), @js($preset))">

<section class="nvm-ph" aria-labelledby="nvm-pl-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Income planner</div>
            <h1 id="nvm-pl-h">ลองดูว่าคุณทำรายได้ทางไหนได้บ้าง</h1>
            <p class="nvm-ph__lead">เลือกบทบาท เลื่อนตัวเลข แล้วดูเงินเข้ากระเป๋า ค่าธรรมเนียม ภาษี และยอดที่โอนเข้าบัญชี</p>
            <div class="nvm-pl-live">ใช้อัตราเดียวกับที่ระบบจ่ายเงินจริงวันนี้</div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/coins.webp') }}" alt="" width="200" height="200">
    </div>
</section>

<section class="nvm-card nvm-box" aria-labelledby="nvm-pl-role-h">
    <div class="nvm-sec-h">
        <div><h2 id="nvm-pl-role-h">คุณอยากทำอะไรบ้าง</h2></div>
        <a href="#" @click.prevent="reset()">เริ่มใหม่</a>
    </div>
    @if(! $seesZone && request()->query('role') === 'zone')
        <p class="nvm-pl-note" role="status">แบบจำลองของผู้จัดการเขตเปิดให้ผู้ที่บริษัทอนุมัติแล้ว ระหว่างนี้เรียนรู้หน้าที่และเงื่อนไขได้ใน <a class="nvm-pl-link" href="{{ route('user.classroom.index') }}">ห้องเรียนเศรษฐี</a> หรือลองคิดบทบาทอื่นด้านล่าง</p>
    @endif
    <div class="nvm-pl-roles" data-tour="marketing.income-sim.roles">
        @foreach($roles as $key => [$name, $note, $img])
            <button type="button" class="nvm-pl-role" :class="{ 'is-on': on.{{ $key }} }" :aria-pressed="on.{{ $key }} ? 'true' : 'false'" @click="on.{{ $key }} = ! on.{{ $key }}">
                <span class="nvm-pl-role__tick" aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg></span>
                <img src="{{ asset($img) }}" alt="" width="58" height="58" loading="lazy">
                <b>{{ $name }}</b>
                <small>{{ $note }}</small>
            </button>
        @endforeach
    </div>
    <div class="nvm-pl-presets" data-tour="marketing.income-sim.presets">
        <span>เริ่มจากตัวอย่าง</span>
        @foreach($presets as $key => $name)
            <button type="button" class="nvm-pl-pill" @click="usePreset('{{ $key }}')">{{ $name }}</button>
        @endforeach
    </div>
</section>

<div class="nvm-pl-main">
<div class="nvm-pl-cards" data-tour="marketing.income-sim.inputs">

    <div class="nvm-card nvm-box nvm-empty" x-show="activeKeys.length === 0" x-cloak>
        <img src="{{ asset('images/nova/mascot/welcome.webp') }}" alt="" width="130" height="130" loading="lazy">
        <b>เลือกอย่างน้อยหนึ่งบทบาทด้านบน</b>
        <p>บัญชีเดียวทำได้หลายบทบาท เงินแยกเป็นกระเป๋าส่วนตัว ร้านค้า และไรเดอร์</p>
    </div>

    {{-- ═══ ร้านค้า ═══ --}}
    <section class="nvm-card nvm-pl-card" x-show="on.shop" x-cloak x-transition.opacity.duration.300ms aria-labelledby="nvm-pl-shop-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset($roles['shop'][2]) }}" alt="" width="52" height="52">
            <div class="nvm-pl-card__t"><h2 id="nvm-pl-shop-h">{{ $roles['shop'][0] }}</h2><p>GP บวกบนราคาร้านให้ลูกค้าจ่าย ร้านได้ราคาร้านเต็ม</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(result.shop.in)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <div class="nvm-pl-choice">
            <div class="nvm-seg" role="group" aria-label="ประเภทร้าน">
                <button type="button" :class="{ 'is-on': shop.kind === 'fresh' }" :aria-pressed="shop.kind === 'fresh'" @click="shop.kind = 'fresh'">ตลาดไทยพร้อม</button>
                <button type="button" :class="{ 'is-on': shop.kind === 'online' }" :aria-pressed="shop.kind === 'online'" @click="shop.kind = 'online'">ร้าน e-commerce</button>
            </div>
            <label class="nvm-pl-check"><input type="checkbox" x-model="shop.firstMonth">ร้านเปิดใหม่ {{ $rates['shop']['free_months'] }} เดือนแรก GP 0%</label>
            <label class="nvm-pl-check" x-show="shop.kind === 'online'" x-cloak><input type="checkbox" x-model="shop.vat">ร้านจดทะเบียน VAT</label>
        </div>
        <div class="nvm-pl-choice" x-show="shop.kind === 'online'" x-cloak>
            <span>แพ็กเกจร้าน</span>
            <div class="nvm-seg" role="group" aria-label="แพ็กเกจร้าน">
                @foreach($rates['shop']['packages'] as $pkg)
                    <button type="button" :class="{ 'is-on': shop.pkg === @js($pkg['slug']) }" :aria-pressed="shop.pkg === @js($pkg['slug'])" @click="shop.pkg = @js($pkg['slug'])">{{ $pkg['name'] }} {{ $n($pkg['rate']) }}%</button>
                @endforeach
            </div>
        </div>
        <div class="nvm-pl-fields">
            <x-nova.plan-slider model="shop.price" label="ราคาร้านต่อออเดอร์" :min="10" :max="3000" :step="10" unit="บาท"/>
            <x-nova.plan-slider model="shop.orders" label="ออเดอร์ต่อเดือน" :max="2000" :step="10" unit="ออเดอร์"/>
            <x-nova.plan-slider model="shop.cost" label="ต้นทุนต่อออเดอร์" :max="3000" :step="5" unit="บาท" hint="ค่าของ ค่าแพ็ก ค่าแรง ที่ร้านจ่ายเอง"/>
            <x-nova.plan-slider model="shop.pv" label="PV ที่ร้านให้ต่อออเดอร์" :max="300" :step="1" unit="PV" hint="หักจากเงินร้าน แล้วแบ่งเป็นค่าแนะนำให้คนที่พาลูกค้ามา"/>
            <div x-show="shop.kind === 'fresh'"><x-nova.plan-slider model="shop.bonus" label="โบนัสไรเดอร์ต่อออเดอร์" :max="100" :step="5" unit="บาท" hint="ไรเดอร์ได้เต็ม ช่วยให้รับงานเร็วขึ้น"/></div>
        </div>
        <p class="nvm-pl-how">
            ลูกค้าเห็นราคา <b><span x-text="baht(price.online)"></span> บาท</b>
            <span x-show="price.vat > 0">รวม VAT <span x-text="baht(price.vat)"></span> บาทแล้ว</span>
            · ร้านได้ <b><span x-text="baht(shopNet)"></span> บาท</b> ต่อออเดอร์
            · กำไรหลังต้นทุนเดือนละ <b><span x-text="baht(result.shop.in - result.shop.cost)"></span> บาท</b>
        </p>
        <p class="nvm-pl-note">ลูกค้ามารับเองหรือขายหน้าร้านผ่าน POS ไม่มี GP เงินเข้ากระเป๋าหลังส่งถึงลูกค้า <span x-show="shop.kind !== 'fresh'">ส่งของด่วนเข้าเมื่อผู้ซื้อยืนยันว่าได้ของ </span>ส่วนพัสดุเข้าหลังของถึง 7 วัน</p>
    </section>

    {{-- ═══ ไรเดอร์ ═══ --}}
    <section class="nvm-card nvm-pl-card" x-show="on.rider" x-cloak x-transition.opacity.duration.300ms aria-labelledby="nvm-pl-rider-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset($roles['rider'][2]) }}" alt="" width="52" height="52">
            <div class="nvm-pl-card__t"><h2 id="nvm-pl-rider-h">{{ $roles['rider'][0] }}</h2><p>ค่าส่งตามระยะทาง โบนัสร้านและทิปได้เต็ม</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(result.rider.in)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <div class="nvm-pl-fields">
            <x-nova.plan-slider model="rider.jobs" label="งานต่อวัน" :max="40" unit="งาน"/>
            <x-nova.plan-slider model="rider.days" label="วันที่วิ่งต่อเดือน" :max="31" unit="วัน"/>
            <x-nova.plan-slider model="rider.km" label="ระยะทางเฉลี่ยต่องาน" :min="0.5" :max="$rates['rider']['max_km']" :step="0.5" unit="กม."/>
            <x-nova.plan-slider model="rider.tip" label="โบนัสร้านและทิปเฉลี่ยต่องาน" :max="100" :step="1" unit="บาท"/>
            <x-nova.plan-slider model="rider.fuel" label="ค่าน้ำมันต่อวัน" :max="400" :step="10" unit="บาท"/>
        </div>
        <p class="nvm-pl-how">
            งานละ <span x-text="baht(rider.km)"></span> กม. ค่าส่ง <b><span x-text="baht(job.fee)"></span> บาท</b>
            · คุณได้ {{ $n($rates['rider']['share']) }}% = <b><span x-text="baht(job.rider)"></span> บาท</b>
            · เหลือหลังค่าน้ำมันเดือนละ <b><span x-text="baht(result.rider.in - result.rider.cost)"></span> บาท</b>
        </p>
        <p class="nvm-pl-note">ค่าส่ง {{ $n($rates['rider']['base']) }} บาทใน {{ $n($rates['rider']['free_km']) }} กม.แรก แล้วกิโลเมตรละ {{ $n($rates['rider']['per_km']) }} บาท ของหนักเกิน {{ $n($rates['rider']['heavy_kg']) }} กก. ร้านเพิ่มให้กิโลละ {{ $n($rates['rider']['heavy_fee']) }} บาท</p>
    </section>

    {{-- ═══ ชวนเพื่อนซื้อของ 5 ชั้น ═══ --}}
    <section class="nvm-card nvm-pl-card" x-show="on.friends" x-cloak x-transition.opacity.duration.300ms aria-labelledby="nvm-pl-fr-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset($roles['friends'][2]) }}" alt="" width="52" height="52">
            <div class="nvm-pl-card__t"><h2 id="nvm-pl-fr-h">{{ $roles['friends'][0] }}</h2><p>คิดจาก PV ของสินค้าที่คนในทีมซื้อ ชั้นละ {{ $pvLevels }}%</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(result.friends.in)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <div class="nvm-pl-fields">
            <x-nova.plan-slider model="friends.direct" label="เพื่อนที่คุณชวนตรง" :max="100" unit="คน"/>
            <x-nova.plan-slider model="friends.spread" label="แต่ละคนชวนต่อ" :max="10" :step="0.5" unit="คน"/>
            <x-nova.plan-slider model="friends.depth" label="ทีมลึกกี่ชั้น" :min="1" :max="count($rates['pv']['levels'])" unit="ชั้น"/>
            <x-nova.plan-slider model="friends.pv" label="แต่ละคนซื้อต่อเดือน" :max="3000" :step="50" unit="PV" hint="ร้านเป็นคนตั้ง PV ของสินค้า ดูได้ที่หน้าสินค้า"/>
        </div>
        @if($rates['pv']['ranks'] !== [])
            <div class="nvm-field nvm-pl-rank">
                <label class="nvm-label" for="nvm-pl-rank">ยศของคุณ</label>
                <select id="nvm-pl-rank" class="nvm-input" x-model.number="friends.rank">
                    @foreach($rates['pv']['ranks'] as $i => $rank)
                        <option value="{{ $i }}">{{ $rank['name'] }} ได้ {{ $n($rank['multiplier']) }} เท่า{{ $rank['referrals'] ? ' (ทีมตรง '.number_format($rank['referrals']).' คน ยอดสะสม '.number_format($rank['sales']).' บาท)' : '' }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <p class="nvm-pl-how">
            ทีม <b><span x-text="baht(friendTeam.total)"></span> คน</b> ·
            <template x-for="row in friendPv.rows" :key="row.level"><span x-show="row.people > 0">ชั้น <span x-text="row.level"></span> ได้คนละ <span x-text="baht(row.each)"></span> บาท <span aria-hidden="true">·</span> </span></template>
            รวม <b><span x-text="baht(friendPv.total)"></span> บาท</b>
        </p>
        <p class="nvm-pl-note">
            @if($rates['pv']['own_pv'] > 0)เดือนนั้นคุณต้องมียอดของตัวเอง {{ $n($rates['pv']['own_pv']) }} PV หรือมีบิลดูดวงที่จ่ายแล้ว 1 บิล @endif
            ทีมงานตรวจรายการก่อนเงินเข้ากระเป๋า และค่าแนะนำรวมทุกคนในหนึ่งออเดอร์ไม่เกิน {{ $n($rates['pv']['cap_percent']) }}% ของ PV
        </p>
    </section>

    {{-- ═══ แนะนำดูดวง ═══ --}}
    <section class="nvm-card nvm-pl-card" x-show="on.fortune" x-cloak x-transition.opacity.duration.300ms aria-labelledby="nvm-pl-ft-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset($roles['fortune'][2]) }}" alt="" width="52" height="52">
            <div class="nvm-pl-card__t"><h2 id="nvm-pl-ft-h">{{ $roles['fortune'][0] }}</h2><p>{{ $rates['fortune']['condition'] ?: 'บิลดูดวงที่จ่ายเงินแล้ว' }} ทั้งในแชทและเว็บจันทรา</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(result.fortune.in)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <div class="nvm-pl-fields">
            <x-nova.plan-slider model="fortune.direct" label="บิลจากเพื่อนที่คุณแนะนำตรง" :max="500" unit="บิล" :hint="'ได้บิลละ '.$n($rates['fortune']['level1']).' บาท'"/>
            <x-nova.plan-slider model="fortune.second" label="บิลจากเพื่อนของเพื่อน" :max="500" unit="บิล" :hint="'ได้บิลละ '.$n($rates['fortune']['level2']).' บาท'"/>
        </div>
        <p class="nvm-pl-note">คุณต้องเคยมีบิลดูดวงที่จ่ายเงินแล้วอย่างน้อย 1 บิล</p>
    </section>

    {{-- ═══ สายงานนักธุรกิจ 20 ชั้น ═══ --}}
    <section class="nvm-card nvm-pl-card" x-show="on.team" x-cloak x-transition.opacity.duration.300ms aria-labelledby="nvm-pl-tm-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset($roles['team'][2]) }}" alt="" width="52" height="52">
            <div class="nvm-pl-card__t"><h2 id="nvm-pl-tm-h">{{ $roles['team'][0] }}</h2><p>นักธุรกิจ {{ count($rates['gp']['levels']) }} ชั้นแบ่ง {{ $n($rates['gp']['team']) }}% ของ GP และ {{ $feePercent('team') }}% ของค่าส่ง</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(result.team.in)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <div class="nvm-pl-fields">
            <x-nova.plan-slider model="team.direct" label="คนที่คุณชวนตรง" :max="100" unit="คน"/>
            <x-nova.plan-slider model="team.spread" label="แต่ละคนชวนต่อ" :max="10" :step="0.5" unit="คน"/>
            <x-nova.plan-slider model="team.depth" label="ทีมลึกกี่ชั้น" :min="1" :max="max(1, count($rates['gp']['levels']))" unit="ชั้น"/>
            <x-nova.plan-slider model="team.spend" label="แต่ละคนซื้อต่อเดือน" :max="10000" :step="100" unit="บาท"/>
            <x-nova.plan-slider model="team.gpRate" label="GP เฉลี่ยของร้านที่ซื้อ" :max="20" :step="1" unit="%" :hint="'ตลาดไทยพร้อม '.$n($rates['shop']['fresh_rate']).'% ร้าน e-commerce ตามแพ็กเกจของร้าน'"/>
            <x-nova.plan-slider model="team.trips" label="งานส่งไรเดอร์ที่แต่ละคนสั่งต่อเดือน" :max="60" unit="งาน"/>
            <x-nova.plan-slider model="team.fee" label="ค่าส่งเฉลี่ยต่องาน" :max="200" :step="1" unit="บาท"/>
        </div>
        <p class="nvm-pl-how">
            ทีม <b><span x-text="baht(bizTeam.total)"></span> คน</b> ซื้อรวมเดือนละ <span x-text="baht(bizTeam.total * team.spend)"></span> บาท
            · ส่วนของคุณ <b><span x-text="baht(bizDividend.total)"></span> บาท</b>
            @if($nvR('user.mlm.dividend-simulator'))<a class="nvm-pl-link" href="{{ route('user.mlm.dividend-simulator') }}">ดูทีละชั้น</a>@endif
        </p>
        <p class="nvm-pl-note">ต้องอัปเกรดเป็นนักธุรกิจก่อน อัปเกรดฟรี ร้านที่ยังอยู่ในเดือนแรกยังไม่มี GP จึงยังไม่มีส่วนแบ่ง <span x-show="bizTeam.capped" x-cloak>แบบจำลองนี้จำกัดทีมไว้ที่ <span x-text="baht(bizTeam.total)"></span> คน</span></p>
    </section>

    @if($seesZone)
    {{-- ═══ ผู้จัดการเขต ═══ --}}
    <section class="nvm-card nvm-pl-card" x-show="on.zone" x-cloak x-transition.opacity.duration.300ms aria-labelledby="nvm-pl-zn-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset($roles['zone'][2]) }}" alt="" width="52" height="52">
            <div class="nvm-pl-card__t"><h2 id="nvm-pl-zn-h">{{ $roles['zone'][0] }}</h2><p>{{ $n($rates['gp']['zone']) }}% ของ GP และ {{ $feePercent('zone') }}% ของค่าส่งในอำเภอที่คุณดูแล</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(result.zone.in)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <div class="nvm-pl-fields">
            <x-nova.plan-slider model="zone.shops" label="ร้านในเขต" :max="500" unit="ร้าน"/>
            <x-nova.plan-slider model="zone.orders" label="ออเดอร์ต่อร้านต่อเดือน" :max="1000" :step="10" unit="ออเดอร์"/>
            <x-nova.plan-slider model="zone.price" label="ราคาเฉลี่ยต่อออเดอร์" :min="10" :max="3000" :step="10" unit="บาท"/>
            <x-nova.plan-slider model="zone.gpRate" label="GP เฉลี่ยของร้านในเขต" :max="20" :step="1" unit="%"/>
            <x-nova.plan-slider model="zone.trips" label="งานส่งไรเดอร์ต่อร้านต่อเดือน" :max="1000" :step="10" unit="งาน"/>
            <x-nova.plan-slider model="zone.fee" label="ค่าส่งเฉลี่ยต่องาน" :max="200" :step="1" unit="บาท"/>
        </div>
        <p class="nvm-pl-how">GP ในเขตเดือนละ <span x-text="baht(zoneGp)"></span> บาท งานส่ง <span x-text="baht(zoneTrips)"></span> งาน · ส่วนของคุณ <b><span x-text="baht(result.zone.in)"></span> บาท</b></p>
        <p class="nvm-pl-note">หนึ่งอำเภอมีผู้จัดการคนเดียวและต้องได้รับอนุมัติ ส่วนแบ่งนับเฉพาะร้านที่พ้นเดือนแรกแล้ว</p>
    </section>
    @endif

    {{-- ═══ ไลฟ์และบริการ ═══ --}}
    <section class="nvm-card nvm-pl-card" x-show="on.live" x-cloak x-transition.opacity.duration.300ms aria-labelledby="nvm-pl-lv-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset($roles['live'][2]) }}" alt="" width="52" height="52">
            <div class="nvm-pl-card__t"><h2 id="nvm-pl-lv-h">{{ $roles['live'][0] }}</h2><p>แฟนคลับส่งของขวัญ ลูกค้าให้ทิปและเรียกใช้บริการ</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(result.live.in + direct)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <div class="nvm-pl-fields">
            <x-nova.plan-slider model="live.gift" label="ของขวัญในไลฟ์ต่อเดือน" :max="50000" :step="100" unit="บาท" :hint="'คุณได้ '.$n($rates['gifts']['gift']).'%'"/>
            <x-nova.plan-slider model="live.tip" label="ทิปจากลูกค้าต่อเดือน" :max="20000" :step="50" unit="บาท" :hint="'คุณได้ '.$n($rates['gifts']['tip']).'%'"/>
            <x-nova.plan-slider model="live.service" label="ค่างานช่างหรือบริการต่อเดือน" :max="50000" :step="100" unit="บาท" hint="คิดแบบรับเงินตรง ต้องสมัครเป็นผู้ให้บริการก่อน"/>
        </div>
        <p class="nvm-pl-note">ค่างานคุณตกลงราคากับลูกค้าและรับเงินเอง ไม่ผ่านกระเป๋า ลูกค้าจ่ายค่าเรียก {{ $n($rates['service']['call_fee']) }} บาทต่อครั้งให้ระบบ @if($rates['service']['platform_pay']) ถ้าลูกค้าเลือกจ่ายผ่านแพลตฟอร์ม ระบบหักค่า GP {{ $n($rates['service']['job_gp']) }}% จากค่างาน แล้วที่เหลือเข้ากระเป๋า @endif</p>
    </section>
</div>

{{-- ═══ สรุป ═══ --}}
<aside class="nvm-pl-side" data-tour="marketing.income-sim.result" id="nvm-pl-sum" aria-labelledby="nvm-pl-sum-h">
    <div class="nvm-pl-sum">
        <h2 class="nvm-pl-sum__k" id="nvm-pl-sum-h">เงินเข้ากระเป๋าต่อเดือน</h2>
        <p class="nvm-pl-big" aria-live="polite"><span x-text="baht(total, 0)">0</span><small>บาท</small></p>
        <ul class="nvm-pl-rows">
            <template x-for="row in rows" :key="row.key">
                <li><span x-text="row.name"></span><b x-text="baht(row.amount)"></b><i :style="{ '--w': row.pct + '%' }"></i></li>
            </template>
        </ul>
        <dl class="nvm-pl-pay">
            <dt>ค่าธรรมเนียมถอน</dt><dd x-text="(out.fee > 0 ? '-' : '') + baht(out.fee)"></dd>
            <dt>ภาษีหัก ณ ที่จ่าย</dt><dd x-text="(out.tax > 0 ? '-' : '') + baht(out.tax)"></dd>
            <dt class="is-total">โอนเข้าบัญชี</dt><dd class="is-total" x-text="baht(out.net)"></dd>
            <template x-if="direct > 0"><dt>ค่างานที่ลูกค้าจ่ายคุณเอง</dt></template>
            <template x-if="direct > 0"><dd x-text="'+' + baht(direct)"></dd></template>
            <template x-if="cost > 0"><dt>ต้นทุนและค่าน้ำมัน</dt></template>
            <template x-if="cost > 0"><dd x-text="'-' + baht(cost)"></dd></template>
            <template x-if="cost > 0 || direct > 0"><dt class="is-total">เหลือในมือ</dt></template>
            <template x-if="cost > 0 || direct > 0"><dd class="is-total" x-text="baht(left)"></dd></template>
        </dl>
        <div class="nvm-pl-times">
            <span>ถอนเดือนละ</span>
            <span class="nvm-pl-step">
                <button type="button" aria-label="ลดจำนวนครั้งที่ถอน" :disabled="times <= 1" @click="times--">−</button>
                <b><span x-text="times"></span> ครั้ง</b>
                <button type="button" aria-label="เพิ่มจำนวนครั้งที่ถอน" :disabled="times >= 10" @click="times++">+</button>
            </span>
        </div>
        <p class="nvm-pl-fine">
            ภาษีคิดตามที่มาของเงิน: ร้าน e-commerce ที่จด VAT {{ $n($wd['tax']['shop']) }}% ร้าน e-commerce ที่ไม่ได้จด {{ $n($wd['tax']['shop_no_vat']) }}% ตลาดไทยพร้อมและค่าแนะนำ {{ $n($wd['tax']['general']) }}% ไรเดอร์ {{ $n($wd['tax']['rider']) }}%
            ตัวเลขทั้งหมดเป็นตัวอย่างวิธีคิดจากค่าที่คุณกรอก ไม่ใช่การรับประกันรายได้
        </p>
    </div>
</aside>
</div>

<section class="nvm-card nvm-box" data-tour="marketing.income-sim.goal" aria-labelledby="nvm-pl-goal-h" x-show="activeKeys.length > 0" x-cloak>
    <div class="nvm-sec-h"><div><h2 id="nvm-pl-goal-h">อยากได้เดือนละเท่าไร</h2></div></div>
    <x-nova.plan-slider model="goal" label="เป้าหมายต่อเดือน (ก่อนค่าธรรมเนียมและภาษี)" :min="500" :max="100000" :step="500" unit="บาท"/>
    <div class="nvm-pl-goals">
        <template x-for="g in goals" :key="g.key">
            <div class="nvm-pl-goal"><small x-text="'ถ้า' + g.name + 'อย่างเดียว'"></small><b x-text="g.big"></b><p x-text="g.note"></p></div>
        </template>
    </div>
</section>

<section class="nvm-card nvm-box" aria-labelledby="nvm-pl-tip-h" x-show="tips.length > 0" x-cloak>
    <div class="nvm-sec-h"><div><h2 id="nvm-pl-tip-h">ข้อควรรู้จากตัวเลขของคุณ</h2></div></div>
    <ul class="nvm-pl-tips">
        <template x-for="tip in tips" :key="tip.text">
            <li :class="{ 'is-warn': tip.tone === 'warn' }"><svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-info"/></svg><span x-text="tip.text"></span></li>
        </template>
    </ul>
</section>

@include('user.mlm.partials.plan-status')

<button type="button" class="nvm-pl-dock" x-show="activeKeys.length > 0" x-cloak @click="document.getElementById('nvm-pl-sum').scrollIntoView({ behavior: 'smooth' })">
    <span><small>เงินเข้ากระเป๋าต่อเดือน</small><b><span x-text="baht(total, 0)"></span> บาท</b></span>
    <span>ดูยอดถอน<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></span>
</button>
</div>
@endsection
