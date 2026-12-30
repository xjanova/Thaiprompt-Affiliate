{{--
    จำลองปันผล (ธีมโนวา) — IncomePlanController@dividend
    ตัวแปร: $rates (IncomePlanRates::forAudience) · $viewAs / $viewChoices (IncomePlanAudience) · $hasTeam (ดึงจำนวนทีมจริงได้)
    ⚠️ ก้อนที่ผู้ดูไม่มีสิทธิ์เห็นไม่มีคีย์ใน $rates['gp'] (zone = ผู้จัดการเขต · lead = CEO) ทุกจุดต้องเช็คจากคีย์ ห้ามเอ่ยชื่อก้อนนั้นนอกเงื่อนไข
--}}
@extends('layouts.user-nova')

@section('title', 'จำลองปันผล')

@include('user.mlm.partials.plan-assets')

@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $gp = $rates['gp'];
    $seesZone = isset($gp['zone']);
    $seesLead = isset($gp['lead']);
    $depth = count($gp['levels']);
    $pvLevels = count($rates['pv']['levels']);
    $riderShare = $rates['rider']['share'];
    $kept = 100 - $riderShare;
    // ส่วนที่นำมาแบ่ง คิดเป็น % ของค่าส่ง/ค่าหิ้วเต็มจำนวน
    $pool = $rates['trip']['enabled'] ? $kept * $rates['trip']['pool'] / 100 : 0;
    $ofFee = fn (string $part) => $pool * ($gp[$part] ?? 0) / 100;

    // ก้อนเงินที่นำมาแบ่ง (ซ้ายของแผนภาพ) · ผู้รับ (ขวา) — ลำดับนี้คู่กับชุดสีที่ตรวจตาบอดสีแล้ว
    $sources = ['gp' => 'GP', 'trip' => 'ค่าส่ง', 'errand' => 'ค่าหิ้ว', 'pv' => 'PV'];
    $targets = array_filter([
        'rider' => ['ไรเดอร์', 'ได้ '.$n($riderShare).'% ของค่าส่งและค่าหิ้วทันทีที่ปิดงาน โบนัสร้านและทิปได้เต็มอีกต่างหาก'],
        'team' => ['นักธุรกิจ '.$depth.' ชั้น', 'แบ่งให้นักธุรกิจ '.$depth.' ชั้นเหนือคนซื้อ ชั้นที่ไม่มีคนเข้ากระเป๋ากลาง'],
        'referral' => ['ผู้แนะนำ '.$pvLevels.' ชั้น', 'คนที่พาคนซื้อเข้ามา '.$pvLevels.' ชั้น คิดจาก PV ที่ร้านตั้งไว้ในสินค้า'],
        'zone' => $seesZone ? ['ผู้จัดการเขต', 'ผู้จัดการอำเภอที่ร้านตั้งอยู่ได้คนเดียวทั้งก้อน'] : null,
        'lead' => $seesLead ? ['CEO', 'เห็นเฉพาะ CEO และแอดมิน'] : null,
        'system' => ['แพลตฟอร์ม', $seesLead ? 'ส่วนที่เหลืออยู่ในกระเป๋าแพลตฟอร์ม' : 'ค่าดูแลระบบ เซิร์ฟเวอร์ ทีมงาน และการบริหารทั้งหมด'],
        'pool' => ['กองค่าแนะนำ', 'PV ที่ยังไม่ได้จ่ายให้ใคร พักไว้ในกองค่าแนะนำของระบบ'],
    ]);
    $targetNames = array_map(fn ($t) => $t[0], $targets);

    // กติกาแบ่งวันนี้: % ของ GP และ % ของค่าส่ง/ค่าหิ้วเต็มจำนวน
    $feeSystem = $kept - $ofFee('team') - $ofFee('zone') - $ofFee('lead');
    $ofGp = fn (string $part) => $gp['enabled'] ? $gp[$part] : 0;
    $rules = array_filter([
        'rider' => [0, $riderShare],
        'team' => [$ofGp('team'), $ofFee('team')],
        'zone' => $seesZone ? [$ofGp('zone'), $ofFee('zone')] : null,
        'lead' => $seesLead ? [$ofGp('lead'), $ofFee('lead')] : null,
        'system' => [$gp['enabled'] ? $gp['system'] : 100, $feeSystem],
    ]);
    $viewNames = ['member' => 'สมาชิกทั่วไป', 'keyman' => 'ผู้จัดการเขต', 'lead' => 'CEO และแอดมิน'];
@endphp

@section('content')
<div class="nvm-stack nvm-pl" x-data="nvmPlanDividend(@js(route('user.mlm.plan-team')), @js($sources), @js($targetNames))">

<section class="nvm-ph" aria-labelledby="nvm-pld-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Profit sharing</div>
            <h1 id="nvm-pld-h">หนึ่งออเดอร์ เงินไปหาใครบ้าง</h1>
            <p class="nvm-ph__lead">ทั้ง GP ค่าส่งไรเดอร์ ค่าหิ้ว และ PV แบ่งต่อให้คนที่ช่วยกันทำให้ออเดอร์นี้เกิดขึ้น ลองปรับตัวเลขแล้วดูเส้นเงินเปลี่ยนตาม</p>
            <div class="nvm-pl-live">ใช้สัดส่วนเดียวกับที่ระบบแบ่งเงินจริงวันนี้</div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/mascot/present.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@if(count($viewChoices) > 1)
    <nav class="nvm-pl-as" aria-label="เลือกมุมมองตามสิทธิ์">
        <span><svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-lock"/></svg>ดูแบบที่คนนี้เห็น</span>
        <div class="nvm-seg">
            @foreach($viewChoices as $choice)
                <a href="{{ route('user.mlm.dividend-simulator', $loop->last ? [] : ['as' => $choice]) }}" @class(['is-on' => $viewAs === $choice]) @if($viewAs === $choice) aria-current="page" @endif>{{ $viewNames[$choice] }}</a>
            @endforeach
        </div>
    </nav>
@endif

{{-- ═══ หนึ่งออเดอร์ ═══ --}}
<section class="nvm-card nvm-box" data-tour="marketing.dividend-sim.order" aria-labelledby="nvm-pld-one-h">
    <div class="nvm-sec-h"><div><h2 id="nvm-pld-one-h">ตั้งค่าออเดอร์ตัวอย่าง</h2></div></div>
    <div class="nvm-pl-choice">
        <div class="nvm-seg" role="group" aria-label="ประเภทออเดอร์">
            @foreach(['online' => 'ร้าน e-commerce', 'fresh' => 'ตลาดไทยพร้อม', 'errand' => 'ฝากซื้อ'] as $key => $label)
                <button type="button" :class="{ 'is-on': order.kind === '{{ $key }}' }" :aria-pressed="order.kind === '{{ $key }}'" @click="order.kind = '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>
        @unless($rates['trip']['errand_open'])
            <span class="nvm-chip nvm-chip--warn" x-show="order.kind === 'errand'" x-cloak>ฝากซื้อยังไม่เปิดให้ใช้</span>
        @endunless
        <label class="nvm-pl-check" x-show="order.kind === 'fresh'" x-cloak><input type="checkbox" x-model="order.rider">ส่งด้วยไรเดอร์</label>
        <label class="nvm-pl-check" x-show="order.kind !== 'errand'"><input type="checkbox" x-model="order.firstMonth">ร้านใหม่ {{ $rates['shop']['free_months'] }} เดือนแรก GP 0%</label>
    </div>
    <div class="nvm-pl-choice" x-show="order.kind === 'online'">
        <span>แพ็กเกจร้าน</span>
        <div class="nvm-seg" role="group" aria-label="แพ็กเกจร้าน">
            @foreach($rates['shop']['packages'] as $pkg)
                <button type="button" :class="{ 'is-on': order.pkg === @js($pkg['slug']) }" :aria-pressed="order.pkg === @js($pkg['slug'])" @click="order.pkg = @js($pkg['slug'])">{{ $pkg['name'] }} {{ $n($pkg['rate']) }}%</button>
            @endforeach
        </div>
    </div>
    <div class="nvm-pl-fields">
        <div x-show="order.kind !== 'errand'"><x-nova.plan-slider model="order.price" label="ราคาร้านของออเดอร์นี้" :min="20" :max="5000" :step="10" unit="บาท"/></div>
        <div x-show="order.kind === 'errand' || on.rider || (order.kind === 'fresh' && order.rider)"><x-nova.plan-slider model="order.km" label="ระยะทางส่ง" :min="0.5" :max="$rates['rider']['max_km']" :step="0.5" unit="กม."/></div>
        <div x-show="order.kind === 'errand'" x-cloak><x-nova.plan-slider model="order.fee" label="ค่าหิ้วที่ตกลงกัน" :max="500" :step="5" unit="บาท" hint="ราคาสินค้าหน้าร้านคืนให้ไรเดอร์เต็มจำนวน จึงไม่นำมาแบ่ง"/></div>
        <div x-show="order.kind === 'online'"><x-nova.plan-slider model="order.pv" label="PV ที่ร้านให้" :max="500" :step="1" unit="PV" hint="หักจากเงินร้าน ไปเป็นค่าแนะนำของคนที่พาลูกค้ามา"/>
            <p class="nvm-pl-field__hint nvm-pl-over" role="status" x-show="pvOver" x-cloak>ร้านตั้ง PV ได้ไม่เกิน {{ $n($rates['shop']['pv_max_percent']) }}% ของราคา ออเดอร์นี้จึงคิดที่ <b x-text="baht(pvMax)"></b> PV</p>
        </div>
        <div x-show="order.kind !== 'errand'"><x-nova.plan-slider model="order.promo" label="คูปองและแคชแบ็กที่ระบบออกให้" :max="200" :step="1" unit="บาท" hint="หักจาก GP ก่อน ที่เหลือจึงแบ่ง"/></div>
    </div>
</section>

<section class="nvm-card nvm-box nvm-pl-stage" aria-labelledby="nvm-pld-flow-h">
    <div class="nvm-sec-h">
        <div><h2 id="nvm-pld-flow-h">เงินที่แบ่งได้ <span class="nvm-pl-em"><span x-text="baht(splitTotal)"></span> บาท</span> ไปที่ไหน</h2></div>
    </div>
    <p class="nvm-pl-note" x-show="order.kind !== 'errand'">ลูกค้าเห็นราคา <b x-text="baht(flow.online)"></b> บาท<span x-show="flow.fee > 0"> และค่าส่ง <b x-text="baht(flow.fee)"></b> บาท</span> · ร้านได้ราคาร้าน <b x-text="baht(flow.shopGets)"></b> บาท<span x-show="flow.pv > 0"> หลังให้ PV</span></p>
    <p class="nvm-pl-note" x-show="order.kind === 'errand'" x-cloak>ค่าส่ง <b x-text="baht(flow.fee)"></b> บาท ค่าหิ้ว <b x-text="baht(order.fee)"></b> บาท</p>

    <div class="nvm-pl-flowmap" x-show="splitTotal > 0" :style="{ '--H': chart.height + 'px' }">
        <ul class="nvm-pl-from" aria-label="ก้อนเงินที่นำมาแบ่ง">
            @foreach($sources as $key => $label)
                <li x-show="flow.from.{{ $key }} > 0" :class="{ 'is-dim': focus !== '' && focus !== '{{ $key }}' && ! (flow.sources.{{ $key }}[focus] > 0) }">
                    <button type="button" :aria-pressed="focus === '{{ $key }}'" @click="toggleFocus('{{ $key }}')"><small>{{ $label }}</small><b x-text="baht(flow.from.{{ $key }})"></b></button>
                </li>
            @endforeach
        </ul>
        <div class="nvm-pl-river" aria-hidden="true">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none">
                @foreach($sources as $s => $sourceLabel)
                    @foreach($targets as $t => $target)
                        <path class="is-{{ $t }}" :class="{ 'is-dim': dim('{{ $s }}', '{{ $t }}') }" :d="chart.paths['{{ $s }}>{{ $t }}'] || ''"/>
                    @endforeach
                @endforeach
            </svg>
            @foreach($sources as $s => $sourceLabel)<i class="is-from" :style="bar('from-{{ $s }}')"></i>@endforeach
            @foreach($targets as $t => $target)<i class="is-to is-{{ $t }}" :style="bar('to-{{ $t }}')"></i>@endforeach
        </div>
        <ul class="nvm-pl-to" aria-label="ผู้รับส่วนแบ่ง">
            @foreach($targets as $key => [$label, $about])
                <li class="is-{{ $key }}" x-show="flow.to.{{ $key }} > 0" :class="{ 'is-dim': focus !== '' && focus !== '{{ $key }}' && ! (flow.sources[focus] && flow.sources[focus].{{ $key }} > 0) }">
                    <button type="button" :aria-pressed="focus === '{{ $key }}'" @click="toggleFocus('{{ $key }}')"><small>{{ $label }}</small><b><span x-text="baht(flow.to.{{ $key }})"></span> บาท</b></button>
                </li>
            @endforeach
        </ul>
    </div>
    <p class="nvm-pl-how" x-show="splitTotal <= 0" x-cloak>ออเดอร์นี้ยังไม่มีเงินให้แบ่ง ลองปรับราคา PV หรือวิธีส่ง</p>
    <div class="nvm-pl-read" x-show="splitTotal > 0" aria-live="polite">
        <span x-show="focus === ''">แตะชื่อผู้รับหรือก้อนเงิน เพื่อดูเฉพาะเส้นนั้น</span>
        @foreach($sources as $key => $label)
            <span x-show="focus === '{{ $key }}'" x-cloak><b>{{ $label }} <span x-text="baht(flow.from.{{ $key }})"></span> บาท</b> {{ ['gp' => 'บวกอยู่บนราคาร้าน แบ่งเมื่อพ้นช่วงคืนสินค้า', 'trip' => 'ลูกค้าจ่ายตามระยะทาง แบ่งทันทีเมื่อส่งสำเร็จ', 'errand' => 'ไรเดอร์ตั้งและลูกค้ายืนยันก่อนซื้อ แบ่งเมื่อส่งสำเร็จ', 'pv' => 'ร้านเป็นคนให้ ทีมงานตรวจก่อนเงินเข้ากระเป๋าผู้แนะนำ'][$key] }}</span>
        @endforeach
        @foreach($targets as $key => [$label, $about])
            <span x-show="focus === '{{ $key }}'" x-cloak><b>{{ $label }}</b> <span x-text="madeOf('{{ $key }}')"></span> บาท · {{ $about }}</span>
        @endforeach
    </div>

    <h3 class="nvm-pl-h3">กติกาแบ่งวันนี้</h3>
    <div class="nvm-pl-scroll">
        <table class="nvm-pl-table nvm-pl-rules">
            <thead><tr><th scope="col">ใครได้</th><th scope="col">จาก GP</th><th scope="col">จากค่าส่งและค่าหิ้ว</th><th scope="col">ออเดอร์นี้ (บาท)</th></tr></thead>
            <tbody>
                @foreach($rules as $key => [$gpShare, $feeShare])
                    <tr><th scope="row" class="is-{{ $key }}">{{ $targets[$key][0] }}</th><td>{{ $gpShare > 0 ? $n($gpShare).'%' : '–' }}</td><td>{{ $feeShare > 0 ? $n($feeShare).'%' : '–' }}</td><td x-text="baht(flow.to.{{ $key }})"></td></tr>
                @endforeach
                <tr><th scope="row" class="is-referral">{{ $targets['referral'][0] }}</th><td colspan="2">{{ collect($rates['pv']['levels'])->map(fn ($l) => $n($l['percentage']))->implode(' / ') }}% ของ PV</td><td x-text="baht(flow.to.referral)"></td></tr>
            </tbody>
        </table>
    </div>
</section>

<div class="nvm-pl-main">
<div class="nvm-pl-cards">
    {{-- ═══ ทีมนักธุรกิจ ═══ --}}
    <section class="nvm-card nvm-pl-card" aria-labelledby="nvm-pld-team-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset('images/nova/deco/coins.webp') }}" alt="" width="52" height="52" loading="lazy">
            <div class="nvm-pl-card__t"><h2 id="nvm-pld-team-h">สายงานนักธุรกิจ {{ $depth }} ชั้น</h2><p>ทั้งทีมสั่งออเดอร์แบบด้านบนทุกเดือน</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(dividend.total)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <div class="nvm-pl-fields" data-tour="marketing.dividend-sim.team">
            <x-nova.plan-slider model="direct" label="คนที่คุณชวนตรง" :max="100" unit="คน"/>
            <x-nova.plan-slider model="spread" label="แต่ละคนชวนต่อ" :max="10" :step="0.5" unit="คน"/>
            <x-nova.plan-slider model="depth" label="ทีมลึกกี่ชั้น" :min="1" :max="max(1, $depth)" unit="ชั้น"/>
            <x-nova.plan-slider model="orders" label="แต่ละคนสั่งต่อเดือน" :max="60" unit="ออเดอร์"/>
        </div>
        <div class="nvm-pl-bar">
            @if($hasTeam)
                <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="busy" @click="useMyTeam()"><span x-text="busy ? 'กำลังดึงข้อมูล' : 'ใช้ทีมจริงของฉัน'">ใช้ทีมจริงของฉัน</span></button>
            @endif
            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" x-show="manual" x-cloak @click="follow()">กลับไปใช้แถบเลื่อน</button>
        </div>
        <p class="nvm-pl-note" role="status" x-show="message" x-text="message" x-cloak></p>
        <p class="nvm-pl-note" x-show="capped" x-cloak>แบบจำลองจำกัดทั้งทีมไว้ที่ <span x-text="baht(people)"></span> คน เพื่อให้ตัวเลขอยู่ในขอบเขตที่เป็นไปได้</p>

        <ul class="nvm-pl-key" aria-hidden="true"><li class="is-gp">จาก GP</li><li class="is-trip">จากค่าส่งและค่าหิ้ว</li></ul>
        <div class="nvm-pl-chart" data-tour="marketing.dividend-sim.chart" @mouseleave="hover = null">
            <div class="nvm-pl-axis" aria-hidden="true"><span x-text="short(axisMax)"></span><span x-text="short(axisMax / 2)"></span><span>0</span></div>
            <div class="nvm-pl-cols" :class="{ 'has-hover': hover !== null }">
                <template x-for="(row, i) in dividend.rows" :key="row.level">
                    <button type="button" :class="{ 'is-hot': hover === i }" :aria-label="'ชั้น ' + row.level + ' ' + baht(row.people) + ' คน รวม ' + baht(row.total) + ' บาท'" @mouseenter="hover = i" @focus="hover = i" @blur="hover = null" @click="hover = i">
                        <i class="is-trip" :style="{ '--h': (row.trip / axisMax * 100) + '%' }"></i>
                        <i :style="{ '--h': (row.gp / axisMax * 100) + '%' }"></i>
                    </button>
                </template>
            </div>
            <div class="nvm-pl-ticks" aria-hidden="true"><template x-for="row in dividend.rows" :key="row.level"><span x-text="row.level === 1 || row.level % 5 === 0 ? row.level : ''"></span></template></div>
        </div>
        <div class="nvm-pl-read" x-show="active" x-cloak>
            <b x-text="(hover === null ? 'ชั้นที่ได้มากที่สุด ชั้น ' : 'ชั้น ') + (active ? active.level : '')"></b>
            <span><span x-text="active ? baht(active.people) : 0"></span> คน</span>
            <span>GP <span x-text="active ? baht(active.gp) : 0"></span></span>
            <span>ค่าส่ง <span x-text="active ? baht(active.trip) : 0"></span></span>
            <span>รวม <b><span x-text="active ? baht(active.total) : 0"></span> บาท</b></span>
        </div>

        <div class="nvm-pl-bar">
            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :aria-expanded="table ? 'true' : 'false'" @click="table = ! table" x-text="table ? 'ซ่อนตาราง' : 'ดูตารางและแก้จำนวนคนแต่ละชั้น'">ดูตารางและแก้จำนวนคนแต่ละชั้น</button>
        </div>
        <div class="nvm-pl-scroll" x-show="table" x-cloak>
            <table class="nvm-pl-table">
                <thead><tr><th scope="col">ชั้น</th><th scope="col">ส่วนแบ่งของชั้น</th><th scope="col">จำนวนคน</th><th scope="col">คนละ (บาท)</th><th scope="col">รวม (บาท)</th></tr></thead>
                <tbody>
                    <template x-for="(row, i) in dividend.rows" :key="row.level">
                        <tr>
                            <td x-text="row.level"></td>
                            <td x-text="baht(row.share) + '%'"></td>
                            <td><input type="number" inputmode="numeric" min="0" :value="row.people" :aria-label="'จำนวนคนชั้น ' + row.level" @change="setCount(i, $event.target.value)"></td>
                            <td x-text="baht(row.each)"></td>
                            <td x-text="baht(row.total)"></td>
                        </tr>
                    </template>
                </tbody>
                <tfoot><tr><td colspan="2">รวม</td><td x-text="baht(people)"></td><td></td><td x-text="baht(dividend.total)"></td></tr></tfoot>
            </table>
        </div>
        <p class="nvm-pl-note">ต้องอัปเกรดเป็นนักธุรกิจก่อน อัปเกรดฟรี</p>
    </section>

    {{-- ═══ ค่าแนะนำ PV ═══ --}}
    <section class="nvm-card nvm-pl-card" data-tour="marketing.dividend-sim.referral" aria-labelledby="nvm-pld-pv-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset('images/nova/icons/basket.webp') }}" alt="" width="52" height="52" loading="lazy">
            <div class="nvm-pl-card__t"><h2 id="nvm-pld-pv-h">ค่าแนะนำ PV {{ $pvLevels }} ชั้น</h2><p>ทีมเดียวกันให้อีกก้อน เมื่อซื้อสินค้าที่มี PV</p></div>
            <div class="nvm-pl-card__sum"><b x-text="baht(referral.total)"></b><small>บาทต่อเดือน</small></div>
        </div>
        <p class="nvm-pl-how nvm-pl-how--top" x-show="order.kind !== 'online'" x-cloak>ออเดอร์แบบนี้ไม่มี PV เลือก ร้าน e-commerce ด้านบนเพื่อดูก้อนนี้</p>
        <div x-show="order.kind === 'online'">
            @if($rates['pv']['ranks'] !== [])
                <div class="nvm-field nvm-pl-rank nvm-pl-rank--top">
                    <label class="nvm-label" for="nvm-pld-rank">ยศของคุณ</label>
                    <select id="nvm-pld-rank" class="nvm-input" x-model.number="rank">
                        @foreach($rates['pv']['ranks'] as $i => $rank)
                            <option value="{{ $i }}">{{ $rank['name'] }} ได้ {{ $n($rank['multiplier']) }} เท่า</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="nvm-pl-scroll">
                <table class="nvm-pl-table">
                    <thead><tr><th scope="col">ชั้น</th><th scope="col">% ของ PV</th><th scope="col">จำนวนคน</th><th scope="col">คนละ (บาท)</th><th scope="col">รวม (บาท)</th></tr></thead>
                    <tbody>
                        <template x-for="row in referral.rows" :key="row.level">
                            <tr><td x-text="row.level"></td><td x-text="baht(row.percentage) + '%'"></td><td x-text="baht(row.people)"></td><td x-text="baht(row.each)"></td><td x-text="baht(row.total)"></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
        @if($rates['pv']['own_pv'] > 0)
            <p class="nvm-pl-note">จ่ายเมื่อเดือนนั้นคุณมียอดของตัวเอง {{ $n($rates['pv']['own_pv']) }} PV หรือมีบิลดูดวงที่จ่ายแล้ว 1 บิล</p>
        @endif
    </section>

    {{-- ═══ ไรเดอร์ ═══ --}}
    <section class="nvm-card nvm-pl-card" data-tour="marketing.dividend-sim.rider" aria-labelledby="nvm-pld-rd-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset('images/nova/icons/scooter.webp') }}" alt="" width="52" height="52" loading="lazy">
            <div class="nvm-pl-card__t"><h2 id="nvm-pld-rd-h">วิ่งงานไรเดอร์</h2><p>ได้ {{ $n($riderShare) }}% ของค่าส่ง งานระยะ <span x-text="baht(order.km)"></span> กม. ได้งานละ <span x-text="baht(tripPay.rider)"></span> บาท</p></div>
            <label class="nvm-pl-check"><input type="checkbox" x-model="on.rider">รวมในยอดของฉัน</label>
        </div>
        <div x-show="on.rider" x-cloak>
            <div class="nvm-pl-fields">
                <x-nova.plan-slider model="jobs" label="งานต่อวัน" :max="40" unit="งาน"/>
                <x-nova.plan-slider model="days" label="วันที่วิ่งต่อเดือน" :max="31" unit="วัน"/>
            </div>
            <p class="nvm-pl-how">เดือนละ <b><span x-text="baht(riderIncome)"></span> บาท</b> ยังไม่หักค่าน้ำมัน</p>
        </div>
        @if($pool > 0)
            <p class="nvm-pl-note">ระบบหัก {{ $n($kept) }}% แต่เก็บไว้ไม่หมด นำ {{ $n($pool) }}% ของค่าส่งกลับไปแบ่งต่อ โดยนักธุรกิจ {{ $depth }} ชั้นเหนือคนซื้อได้ {{ $n($ofFee('team')) }}% ของค่าส่ง</p>
        @endif
    </section>

    {{-- ═══ ดูดวง ═══ --}}
    <section class="nvm-card nvm-pl-card" aria-labelledby="nvm-pld-ft-h">
        <div class="nvm-pl-card__h">
            <img src="{{ asset('images/nova/icons/tarot.webp') }}" alt="" width="52" height="52" loading="lazy">
            <div class="nvm-pl-card__t"><h2 id="nvm-pld-ft-h">แนะนำดูดวง</h2><p>เพื่อนที่แนะนำตรงบิลละ {{ $n($rates['fortune']['level1']) }} บาท เพื่อนของเพื่อนบิลละ {{ $n($rates['fortune']['level2']) }} บาท</p></div>
            <label class="nvm-pl-check"><input type="checkbox" x-model="on.fortune">รวมในยอดของฉัน</label>
        </div>
        <div x-show="on.fortune" x-cloak>
            <div class="nvm-pl-fields">
                <x-nova.plan-slider model="fortuneDirect" label="บิลจากเพื่อนที่แนะนำตรง" :max="500" unit="บิล"/>
                <x-nova.plan-slider model="fortuneSecond" label="บิลจากเพื่อนของเพื่อน" :max="500" unit="บิล"/>
            </div>
            <p class="nvm-pl-how">เดือนละ <b><span x-text="baht(fortuneIncome)"></span> บาท</b> {{ $rates['fortune']['condition'] }}</p>
        </div>
    </section>

    @if($seesZone)
    {{-- ═══ ผู้จัดการเขต (คีย์แมนขึ้นไป) ═══ --}}
    <section class="nvm-card nvm-pl-card nvm-pl-private" aria-labelledby="nvm-pld-zn-h">
        <span class="nvm-pl-only"><svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-lock"/></svg>สมาชิกทั่วไปไม่เห็นส่วนนี้</span>
        <div class="nvm-pl-card__h">
            <img src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="52" height="52" loading="lazy">
            <div class="nvm-pl-card__t"><h2 id="nvm-pld-zn-h">ผู้จัดการเขต</h2><p>{{ $n($gp['zone']) }}% ของ GP ร้านในอำเภอ{{ $pool > 0 ? ' และ '.$n($ofFee('zone')).'% ของค่าส่งและค่าหิ้วที่ไรเดอร์รับของในอำเภอ' : '' }}</p></div>
            <label class="nvm-pl-check"><input type="checkbox" x-model="on.zone">รวมในยอดของฉัน</label>
        </div>
        <x-nova.plan-slider model="zoneOrders" label="ออเดอร์แบบนี้ในเขตต่อเดือน" :max="20000" :step="50" unit="ออเดอร์"/>
        <p class="nvm-pl-how">ออเดอร์ละ <span x-text="baht(flow.to.zone)"></span> บาท · เดือนละ <b><span x-text="baht(monthly('zone', zoneOrders))"></span> บาท</b></p>
        <p class="nvm-pl-note">หนึ่งอำเภอมีผู้จัดการคนเดียวและต้องได้รับอนุมัติ ไม่หารกับคีย์แมนคนอื่น อำเภอที่ไม่มีผู้จัดการ เงินเข้ากระเป๋ากลาง</p>
    </section>
    @endif

    @if($seesLead)
    {{-- ═══ CEO และภาพรวมทั้งระบบ ═══ --}}
    <section class="nvm-card nvm-pl-card nvm-pl-private" aria-labelledby="nvm-pld-ld-h">
        <span class="nvm-pl-only"><svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-lock"/></svg>เห็นเฉพาะ CEO และแอดมิน</span>
        <div class="nvm-pl-card__h">
            <img src="{{ asset('images/nova/deco/elephant.webp') }}" alt="" width="52" height="52" loading="lazy">
            <div class="nvm-pl-card__t"><h2 id="nvm-pld-ld-h">CEO และภาพรวมทั้งระบบ</h2><p>CEO ได้ {{ $n($gp['lead']) }}% ของ GP{{ $pool > 0 ? ' และ '.$n($ofFee('lead')).'% ของค่าส่งและค่าหิ้ว' : '' }}</p></div>
            <label class="nvm-pl-check"><input type="checkbox" x-model="on.lead">รวมในยอดของฉัน</label>
        </div>
        <x-nova.plan-slider model="companyOrders" label="ออเดอร์แบบนี้ทั้งระบบต่อเดือน" :max="200000" :step="500" unit="ออเดอร์"/>
        <ul class="nvm-pl-parts">
            @foreach($targets as $key => [$label, $about])
                <li class="is-{{ $key }}" x-show="flow.to.{{ $key }} > 0"><small>{{ $label }}</small><b><span x-text="baht(monthly('{{ $key }}', companyOrders))"></span> บาท</b><p>ออเดอร์ละ <span x-text="baht(flow.to.{{ $key }})"></span> บาท</p></li>
            @endforeach
        </ul>
        <p class="nvm-pl-note">คิดแบบทุกชั้นและทุกเขตมีผู้รับครบ ส่วนที่ไม่มีผู้รับเข้ากระเป๋ากลาง</p>
    </section>
    @endif
</div>

{{-- ═══ สรุป ═══ --}}
<aside class="nvm-pl-side" data-tour="marketing.dividend-sim.result" id="nvm-pl-sum" aria-labelledby="nvm-pld-sum-h">
    <div class="nvm-pl-sum">
        <h2 class="nvm-pl-sum__k" id="nvm-pld-sum-h">ยอดของฉันต่อเดือน</h2>
        <p class="nvm-pl-big" aria-live="polite"><span x-text="baht(total)">0</span><small>บาท</small></p>
        <ul class="nvm-pl-rows">
            @foreach(array_filter(['team' => 'สายงานนักธุรกิจ '.$depth.' ชั้น', 'referral' => 'ค่าแนะนำ PV '.$pvLevels.' ชั้น', 'rider' => 'วิ่งงานไรเดอร์', 'fortune' => 'แนะนำดูดวง', 'zone' => $seesZone ? 'ผู้จัดการเขต' : null, 'lead' => $seesLead ? 'CEO' : null]) as $key => $label)
                <li @if(! in_array($key, ['team', 'referral'], true)) x-show="on.{{ $key }}" x-cloak @endif><span>{{ $label }}</span><b x-text="baht(part('{{ $key }}'))"></b><i :style="width('{{ $key }}')"></i></li>
            @endforeach
        </ul>
        <dl class="nvm-pl-pay">
            <dt>ค่าธรรมเนียมถอน</dt><dd x-text="(out.fee > 0 ? '-' : '') + baht(out.fee)"></dd>
            <dt>ภาษีหัก ณ ที่จ่าย</dt><dd x-text="(out.tax > 0 ? '-' : '') + baht(out.tax)"></dd>
            <dt class="is-total">โอนเข้าบัญชี</dt><dd class="is-total" x-text="baht(out.net)"></dd>
        </dl>
        <p class="nvm-pl-fine" x-show="out.belowMin" x-cloak>ถอนได้ขั้นต่ำครั้งละ {{ $n($rates['withdraw']['min']) }} บาท เก็บยอดให้ถึงก่อนแล้วค่อยถอน</p>
        <p class="nvm-pl-fine">ภาษี {{ $n($rates['withdraw']['tax']['general']) }}%@if($rates['withdraw']['tax']['rider'] !== $rates['withdraw']['tax']['general']) ส่วนเงินวิ่งงานไรเดอร์ {{ $n($rates['withdraw']['tax']['rider']) }}%@endif ไม่มีค่าหัวจากการชวนคน รายได้เกิดเมื่อมีออเดอร์จริงเท่านั้น ตัวเลขนี้เป็นตัวอย่างวิธีคิด ไม่ใช่การรับประกันรายได้</p>
    </div>
</aside>
</div>

@include('user.mlm.partials.plan-status')

<button type="button" class="nvm-pl-dock" @click="document.getElementById('nvm-pl-sum').scrollIntoView({ behavior: 'smooth' })">
    <span><small>ยอดของฉันต่อเดือน</small><b><span x-text="baht(total)"></span> บาท</b></span>
    <span>ดูยอดถอน<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></span>
</button>
</div>
@endsection
