{{--
    ลองคิดค่าส่ง (user.rider.fee-simulator) · ธีมโนวาเต็ม
    Controller: User\RiderController@feeSimulator
    ตัวแปร: $sim (RiderFeeSimulator::payload — ตารางที่คิดจากฟังก์ชันเงินจริง) · $facts (RiderFeeSimulator::facts — ข้อความที่มาของตัวเลข)
    ⚠️ ห้ามพิมพ์อัตราลงในหน้านี้ ทุกตัวเลขต้องมาจาก $sim / $facts
--}}
@extends('layouts.rider-nova')

@section('title', $pageTitle ?? 'ลองคิดค่าส่ง')

@push('styles')
    @foreach(['income-plan', 'rider-fee'] as $css)
        <link rel="stylesheet" href="{{ asset('theme-nova/member/'.$css.'.css') }}?v={{ filemtime(public_path('theme-nova/member/'.$css.'.css')) }}">
    @endforeach
@endpush
@push('scripts')
    <script src="{{ asset('theme-nova/member/rider-fee.js') }}?v={{ filemtime(public_path('theme-nova/member/rider-fee.js')) }}"></script>
@endpush

@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $hh = fn ($h) => str_pad((string) $h, 2, '0', STR_PAD_LEFT).':00';
    $fee = $sim['fee'];
    $extra = $sim['surcharge'];
    $weight = $sim['weight'];
    $peakText = implode(' และ ', array_map(fn ($p) => $hh($p[0]).'–'.$hh($p[1]), $extra['peak_hours']));
    $nightText = $extra['night_start'] === $extra['night_end'] ? 'ปิดอยู่' : $hh($extra['night_start']).'–'.$hh($extra['night_end']);

    // ขีดบอกระยะใต้ถนน (ไม่เกิน 6 ขีด)
    $tickGap = max(1, (int) ceil($sim['max_km'] / 5));
    $ticks = range(0, (int) floor($sim['max_km']), $tickGap);

    $rates = [
        ['ค่าเริ่มต้น', 'รวม '.$n($fee['free_km']).' กม.แรกแล้ว', '฿'.$n($fee['base'])],
        ['ค่าระยะทาง', 'คิดเฉพาะส่วนที่เกิน '.$n($fee['free_km']).' กม. แล้วปัดขึ้นเป็นบาทเต็ม', '฿'.$n($fee['per_km']).'/กม.'],
        ['ค่าส่งขั้นต่ำ', 'คิดได้น้อยกว่านี้จะใช้ยอดนี้แทน', '฿'.$n($fee['min'])],
        ['ระยะไกลสุดที่เรียกไรเดอร์ได้', 'ร้านตั้งให้ใกล้กว่านี้ได้ แต่ไกลกว่านี้ไม่ได้', $n($sim['max_km']).' กม.'],
        ['ค่าเพิ่มกลางคืน', $nightText, '฿'.$n($extra['night'])],
        ['ค่าเพิ่มชั่วโมงเร่งด่วน', $peakText, '฿'.$n($extra['peak'])],
        ['ส่วนแบ่งไรเดอร์', 'ที่เหลือ '.$n(100 - $fee['share']).'% เป็นของแพลตฟอร์ม', $n($fee['share']).'%'],
        ['ค่าของหนัก', 'ร้านจ่าย คิดส่วนที่เกิน '.$n($weight['free_kg']).' กก. เศษนับเป็นกิโลเต็ม', '฿'.$n($weight['per_kg']).'/กก.'],
        ['ภาษีหัก ณ ที่จ่าย', 'หักตอนถอนเงิน', $sim['tax_percent'] > 0 ? $n($sim['tax_percent']).'%' : 'ไม่หัก'],
        ['ความเร็วเฉลี่ย', 'ใช้ประมาณเวลาวิ่ง ไม่เกี่ยวกับค่าส่ง', $n($fee['speed']).' กม./ชม.'],
    ];
    $fuelStatus = $facts['fuel_status'];
@endphp

@section('content')
<div class="nvm-stack nvm-pl nvm-rf" x-data="nvmRiderFee(@js($sim))">

<section class="nvm-ph" aria-labelledby="nvm-rf-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Fee simulator</div>
            <h1 id="nvm-rf-h">ลองคิดค่าส่ง</h1>
            <p class="nvm-ph__lead">เลื่อนระยะทาง เวลา น้ำหนัก และชนิดรถ แล้วดูว่าลูกค้าจ่ายเท่าไร คุณได้เท่าไร และแต่ละบาทมาจากไหน</p>
            <div class="nvm-pl-live">ใช้สูตรและค่าตั้งเดียวกับที่ระบบคิดเงินจริงตอนนี้</div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/scooter.webp') }}" alt="" width="200" height="200">
    </div>
</section>

{{-- ═══ ระยะทาง ═══ --}}
<section class="nvm-card nvm-box" aria-labelledby="nvm-rf-km-h" data-tour="rider.fee-sim.distance">
    <div class="nvm-rf-head">
        <div class="nvm-sec-h" style="margin:0"><div><h2 id="nvm-rf-km-h">ระยะจากร้านถึงลูกค้า</h2></div></div>
        <div class="nvm-rf-km">
            <button type="button" aria-label="ลดระยะ 0.5 กม." :disabled="km <= 0" @click="setKm(km - 0.5)">−</button>
            <span class="nvm-pl-num"><input type="number" inputmode="decimal" min="0" max="{{ $sim['max_km'] }}" step="0.1" aria-label="ระยะทาง (กม.)" x-model.number="v.km" @change="setKm(v.km)"><small>กม.</small></span>
            <button type="button" aria-label="เพิ่มระยะ 0.5 กม." :disabled="km >= {{ $sim['max_km'] }}" @click="setKm(km + 0.5)">+</button>
        </div>
    </div>
    <div class="nvm-rf-stage" :style="{ '--x': at + '%', '--y': y(b.total) / 2 + '%', '--fill': at + '%' }">
        <div class="nvm-rf-plot" aria-hidden="true">
            <svg viewBox="0 0 1000 200" preserveAspectRatio="none"><path class="is-full" :d="path(100)"/><path class="is-share" :d="path({{ $fee['share'] }})"/></svg>
            <span class="nvm-rf-pin"></span>
            <span class="nvm-rf-tag">ค่าส่ง <b class="nvm-num">฿<span x-text="baht(b.total)"></span></b></span>
        </div>
        <div class="nvm-rf-road" aria-hidden="true"><img src="{{ asset('images/nova/deco/scooter.webp') }}" alt="" width="56" height="56"></div>
        <input class="nvm-pl-range" type="range" min="0" max="{{ $sim['max_km'] }}" step="0.1" aria-label="เลื่อนระยะทาง" :aria-valuetext="n(km) + ' กิโลเมตร ค่าส่ง ' + baht(b.total) + ' บาท'" x-model.number="v.km">
        <div class="nvm-rf-ticks" aria-hidden="true">@foreach($ticks as $tick)<span class="nvm-num" style="--x: {{ $tick / $sim['max_km'] * 100 }}%">{{ $tick }}</span>@endforeach</div>
    </div>
    <div class="nvm-rf-key">
        <span><i></i>ค่าส่งเต็ม</span><span><i class="is-share"></i>ส่วนของไรเดอร์ {{ $n($fee['share']) }}%</span>
        <span>วิ่งส่งประมาณ <b class="nvm-num" x-text="b.minutes"></b> นาที</span>
    </div>
</section>

<div class="nvm-pl-main">
    <div class="nvm-pl-cards">
        {{-- ═══ เงื่อนไขของงาน ═══ --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-rf-cond-h" data-tour="rider.fee-sim.conditions">
            <div class="nvm-sec-h">
                <div><h2 id="nvm-rf-cond-h">เงื่อนไขของงาน</h2></div>
                <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="reset()">เริ่มใหม่</button>
            </div>
            <div class="nvm-rf-fields">
                <div class="nvm-pl-field">
                    <div class="nvm-pl-field__top"><label for="nvm-rf-hour">เวลาที่เรียกไรเดอร์</label><span class="nvm-pl-num"><b class="nvm-num" x-text="hourText(v.hour)"></b><small>น.</small></span></div>
                    <input id="nvm-rf-hour" class="nvm-pl-range" type="range" min="0" max="23" step="1" x-model.number="v.hour" :aria-valuetext="hourText(v.hour) + ' น.'" :style="{ '--fill': v.hour / 23 * 100 + '%' }">
                    <div class="nvm-rf-hours" aria-hidden="true">@foreach($sim['hours'] as $slot)<i @class(['is-night' => $slot['night'], 'is-peak' => $slot['peak']])></i>@endforeach</div>
                    <p class="nvm-rf-state"><span x-text="slot.peak ? 'ชั่วโมงเร่งด่วน' : (slot.night ? 'ช่วงกลางคืน' : 'เวลาปกติ')"></span> <span x-text="slot.extra > 0 ? 'เพิ่ม ฿' + baht(slot.extra) : 'ไม่มีค่าเพิ่ม'"></span></p>
                </div>
                <div>
                    <x-nova.plan-slider model="v.weight" label="น้ำหนักของ" :max="$weight['max_input']" :step="0.5" unit="กก."/>
                    <p class="nvm-rf-state" :class="{ 'is-warn': heavy.over }"
                       x-text="heavy.over ? 'เกิน {{ $n($weight['max_kg']) }} กก. ที่มอเตอร์ไซค์รับได้ ควรแยกส่งหลายรอบ' : (heavy.bonus > 0 ? 'เกินมา ' + heavy.kg + ' กก. ร้านต้องให้โบนัสอย่างน้อย ฿' + baht(heavy.bonus) : 'ไม่มีค่าของหนัก')"></p>
                </div>
                <div>
                    <x-nova.plan-slider model="v.bonus" label="โบนัสที่ร้านให้" :max="$sim['max_bonus']" :step="5" unit="บาท"/>
                    <p class="nvm-rf-state" x-text="b.bonus > v.bonus ? 'ของหนัก ระบบคิดโบนัสขั้นต่ำ ฿' + baht(b.bonus) : 'ไรเดอร์ได้เต็มจำนวน ไม่ถูกหักส่วนแบ่ง'"></p>
                </div>
                @if($sim['deposit'])
                    <div>
                        <x-nova.plan-slider model="v.deposit" label="หักเงินประกันต่อบิล" :max="$sim['deposit']['max']" :step="1" unit="บาท"/>
                        <p class="nvm-rf-state">ยังต้องวางอีก ฿{{ $n($sim['deposit']['remaining']) }} จาก ฿{{ $n($sim['deposit']['target']) }} และยังเป็นเงินของคุณ</p>
                    </div>
                @endif
                <label class="nvm-rf-toggle"><input type="checkbox" x-model="v.shopPays"><span>ร้านออกค่าส่งให้ลูกค้า<small>ลูกค้าเห็นว่าส่งฟรี ไรเดอร์ได้เท่าเดิม ร้านออกได้ไม่เกินรายได้ของออเดอร์นั้น</small></span></label>
            </div>
        </section>

        {{-- ═══ รถ ═══ --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-rf-car-h" data-tour="rider.fee-sim.vehicle">
            <div class="nvm-sec-h"><div><h2 id="nvm-rf-car-h">รถที่ใช้วิ่ง</h2></div></div>
            <p class="nvm-pl-how" style="margin:0 0 16px"><b>ชนิดรถไม่เปลี่ยนค่าส่ง</b> ทุกคันได้ค่าส่งเท่ากัน ที่ต่างคือค่าเชื้อเพลิงซึ่งคุณจ่ายเอง</p>
            <div class="nvm-pl-choice">
                <div class="nvm-seg" role="group" aria-label="ชนิดรถ">
                    @foreach($sim['vehicles'] as $key => $vehicle)
                        <button type="button" :class="{ 'is-on': type === '{{ $key }}' }" :aria-pressed="type === '{{ $key }}'" @click="type = '{{ $key }}'">{{ $vehicle['label'] }}</button>
                    @endforeach
                </div>
                @if($sim['mine'])<span class="nvm-chip nvm-chip--ok" x-show="type === '{{ $sim['mine']['type'] }}'">ตั้งต้นจากรถที่คุณลงทะเบียน</span>@endif
            </div>
            <div class="nvm-rf-selects" x-show="engine" x-cloak>
                <div class="nvm-field"><label class="nvm-label" for="nvm-rf-engine">เครื่องยนต์</label>
                    <select id="nvm-rf-engine" class="nvm-input" @change="pickEngine($event.target.value)">
                        <template x-for="(e, key) in vehicle.engines" :key="type + key"><option :value="key" x-text="e.label" :selected="key === cars[type].engine"></option></template>
                    </select></div>
                <div class="nvm-field"><label class="nvm-label" for="nvm-rf-size" x-text="engine && engine.electric ? 'กำลังมอเตอร์' : 'ขนาดเครื่องยนต์'"></label>
                    <select id="nvm-rf-size" class="nvm-input" @change="cars[type].size = $event.target.value">
                        <template x-for="s in (engine ? engine.sizes : [])" :key="type + cars[type].engine + s.value"><option :value="s.value" x-text="s.label" :selected="s.value === cars[type].size"></option></template>
                    </select></div>
                <div class="nvm-field"><label class="nvm-label" for="nvm-rf-fuel">เชื้อเพลิง</label>
                    <select id="nvm-rf-fuel" class="nvm-input" @change="cars[type].fuel = $event.target.value">
                        <template x-for="f in (engine ? engine.fuels : [])" :key="type + cars[type].engine + f.value"><option :value="f.value" x-text="f.label" :selected="f.value === cars[type].fuel"></option></template>
                    </select></div>
            </div>
            <x-nova.plan-slider model="v.approach" label="ระยะจากคุณไปถึงร้าน" :max="$sim['approach_max_km']" :step="0.5" unit="กม." hint="ช่วงนี้ไม่มีค่าส่ง แต่ใช้เชื้อเพลิงจริง จึงนับเป็นต้นทุน"/>

            <h3 class="nvm-gap-t" style="font-size:15px">งานเดียวกันนี้ แต่ละชนิดรถเหลือเท่าไร</h3>
            <ul class="nvm-rf-cars">
                <template x-for="row in rows" :key="row.type">
                    <li><button type="button" :class="{ 'is-on': row.type === type }" :aria-pressed="row.type === type" @click="type = row.type">
                        <b x-text="row.label"></b><b x-text="'เหลือ ฿' + baht(row.net)"></b>
                        <small x-text="row.text"></small><small x-text="row.fuel > 0 ? 'เชื้อเพลิง ฿' + baht(row.fuel) : ''"></small>
                        <i :style="{ '--w': row.width }"></i>
                    </button></li>
                </template>
            </ul>
        </section>

        {{-- ═══ ใบคิดเงินทีละบรรทัด ═══ --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-rf-bill-h" data-tour="rider.fee-sim.bill">
            <div class="nvm-sec-h"><div><h2 id="nvm-rf-bill-h">คิดให้ดูทีละบรรทัด</h2></div></div>
            <ul class="nvm-rf-bill">
                <li><span>ค่าเริ่มต้น</span><b>฿<span x-text="baht(b.base)"></span></b><small>รวม {{ $n($fee['free_km']) }} กม.แรก</small></li>
                <li><span>ค่าระยะทาง</span><b>+฿<span x-text="baht(b.distance)"></span></b><small x-text="b.overKm > 0 ? '(' + n(km) + ' − {{ $n($fee['free_km']) }}) = ' + n(b.overKm) + ' กม. × ฿{{ $n($fee['per_km']) }} ปัดขึ้นเป็นบาทเต็ม ขั้นต่ำ ฿{{ $n($fee['min']) }}' : 'ไม่เกิน {{ $n($fee['free_km']) }} กม. ไม่คิดเพิ่ม'"></small></li>
                <li><span>ค่าเพิ่มตามเวลา</span><b>+฿<span x-text="baht(b.extra)"></span></b><small>กลางคืน {{ $nightText }} ฿{{ $n($extra['night']) }} · เร่งด่วน {{ $peakText }} ฿{{ $n($extra['peak']) }}</small></li>
                <li class="is-sum"><span>ค่าส่งเต็ม</span><b>฿<span x-text="baht(b.total)"></span></b><small x-text="v.shopPays ? 'ร้านออกให้ทั้งหมด ลูกค้าจ่าย ฿0' : 'ลูกค้าจ่ายทั้งหมด'"></small></li>
                <li><span>ส่วนของไรเดอร์ {{ $n($fee['share']) }}%</span><b>฿<span x-text="baht(b.share)"></span></b><small>อีก ฿<span x-text="baht(b.platform)"></span> ({{ $n(100 - $fee['share']) }}%) เป็นของแพลตฟอร์ม</small></li>
                <li><span>โบนัสจากร้าน</span><b>+฿<span x-text="baht(b.bonus)"></span></b><small>ค่าของหนัก ฿{{ $n($weight['per_kg']) }} ต่อ กก. ที่เกิน {{ $n($weight['free_kg']) }} กก. รวมอยู่ในโบนัสนี้</small></li>
                <li class="is-sum"><span>ไรเดอร์ได้จากงานนี้</span><b>฿<span x-text="baht(b.earn)"></span></b><small x-show="b.deposit > 0">พักเป็นเงินประกัน ฿<span x-text="baht(b.deposit)"></span> เข้ากระเป๋า ฿<span x-text="baht(b.wallet)"></span></small></li>
                <li><span>ค่าเชื้อเพลิงโดยประมาณ</span><b>−฿<span x-text="baht(b.fuel)"></span></b><small x-text="engine ? 'วิ่งรวม ' + n(b.rodeKm) + ' กม. (ไปร้าน + ไปส่ง) · ' + fuelText : 'รถชนิดนี้ไม่ใช้เชื้อเพลิง'"></small></li>
                @if($sim['tax_percent'] > 0)<li><span>ภาษีตอนถอนเงิน {{ $n($sim['tax_percent']) }}%</span><b>−฿<span x-text="baht(b.tax)"></span></b><small>หักตอนถอน ไม่ได้หักตอนจบงาน</small></li>@endif
                <li class="is-sum"><span>เหลือถึงมือโดยประมาณ</span><b>฿<span x-text="baht(b.net)"></span></b><small>ยังไม่รวมค่าสึกหรอ ค่าซ่อม และเที่ยวกลับ</small></li>
            </ul>
        </section>

        @if($sim['trial']['enabled'])
            <section class="nvm-card nvm-box" aria-labelledby="nvm-rf-trial-h" data-tour="rider.fee-sim.trial">
                <div class="nvm-sec-h"><div><h2 id="nvm-rf-trial-h">ถ้าคิดตามต้นทุนจริง</h2></div><span class="nvm-chip nvm-chip--warn">ตัวเลขทดลอง ยังไม่จ่ายจริง</span></div>
                <x-nova.plan-slider model="v.traffic" label="เวลาที่รถติด" :max="60" :step="1" unit="นาที" :hint="$n($sim['trial']['free_minutes']).' นาทีแรกไม่คิด หลังจากนั้นนาทีละ ฿'.$n($sim['trial']['rate']).' เฉพาะรถมีเครื่องยนต์'"/>
                <ul class="nvm-rf-bill nvm-gap-t">
                    <li><span>เวลารถติด</span><b>+฿<span x-text="baht(b.trafficExtra)"></span></b></li>
                    <li><span>เชื้อเพลิงส่วนที่แพงกว่ามอเตอร์ไซค์ 125 ซีซี</span><b>+฿<span x-text="baht(b.fuelExtra)"></span></b></li>
                    <li class="is-sum"><span>รายได้ถ้าเปิดใช้</span><b>฿<span x-text="baht(b.trial)"></span></b><small>ตอนนี้ระบบยังจ่าย ฿<span x-text="baht(b.earn)"></span></small></li>
                </ul>
            </section>
        @endif
    </div>

    {{-- ═══ สรุป ═══ --}}
    <aside class="nvm-pl-side" id="nvm-rf-sum" data-tour="rider.fee-sim.summary">
        <section class="nvm-pl-sum" aria-label="สรุปเงินของงานนี้">
            <p class="nvm-pl-sum__k">ไรเดอร์ได้จากงานนี้</p>
            <p class="nvm-pl-big nvm-num"><span x-text="baht(b.earn)"></span><small>บาท</small></p>
            <dl class="nvm-pl-pay">
                <dt>ลูกค้าจ่ายค่าส่ง</dt><dd>฿<span x-text="baht(b.buyer)"></span></dd>
                <dt>ร้านจ่าย</dt><dd>฿<span x-text="baht(b.shop)"></span></dd>
                <dt>แพลตฟอร์มได้</dt><dd>฿<span x-text="baht(b.platform)"></span></dd>
            </dl>
            <dl class="nvm-pl-pay">
                <dt>ค่าเชื้อเพลิง</dt><dd>−฿<span x-text="baht(b.fuel)"></span></dd>
                @if($sim['tax_percent'] > 0)<dt>ภาษีตอนถอน</dt><dd>−฿<span x-text="baht(b.tax)"></span></dd>@endif
                <dt class="is-total">เหลือถึงมือ</dt><dd class="is-total">฿<span x-text="baht(b.net)"></span></dd>
            </dl>
            <p class="nvm-pl-fine"><span x-text="n(km)"></span> กม. · <span x-text="hourText(v.hour)"></span> น. · <span x-text="vehicle.label"></span></p>
        </section>
    </aside>
</div>

{{-- ═══ ที่มาของตัวเลข ═══ --}}
<section class="nvm-card nvm-box" aria-labelledby="nvm-rf-src-h" data-tour="rider.fee-sim.sources">
    <div class="nvm-sec-h"><div><h2 id="nvm-rf-src-h">ตัวเลขที่ใช้อยู่ตอนนี้ และมาจากไหน</h2></div></div>
    <div class="nvm-rf-tables">
        <table class="nvm-rf-table">
            <caption>อัตราที่ทีมงานตั้งไว้</caption>
            <tbody>@foreach($rates as [$label, $note, $value])<tr><th scope="row">{{ $label }}<small>{{ $note }}</small></th><td>{{ $value }}</td></tr>@endforeach</tbody>
        </table>
        <div>
            <table class="nvm-rf-table">
                <caption>ราคาเชื้อเพลิง</caption>
                <tbody>@foreach($facts['fuels'] as $fuel)<tr><th scope="row">{{ $fuel['label'] }}@unless($fuel['auto'])<small>ทีมงานกรอกเอง</small>@endunless</th><td>{{ number_format($fuel['price'], 2) }} {{ $fuel['unit'] }}</td></tr>@endforeach</tbody>
            </table>
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>
                @if($fuelStatus['synced_at'])
                    ราคาน้ำมันจาก {{ implode(' และ ', $fuelStatus['sources']) }} (กรุงเทพฯ) อัปเดตล่าสุด {{ $fuelStatus['synced_at']->timezone('Asia/Bangkok')->thaidate('j M Y H:i') }} น.
                    @if($fuelStatus['stale'])<b>ราคาไม่ได้อัปเดตเกิน 2 วันแล้ว อาจไม่ตรงกับหน้าปั๊ม</b>@endif
                @else
                    ยังไม่เคยดึงราคาน้ำมันจากผู้ค้า ตัวเลขนี้เป็นค่าตั้งต้นของระบบ
                @endif
                อัตราสิ้นเปลืองเป็นค่าประมาณการวิ่งในเมือง รถของคุณอาจต่างไปบ้าง</span></p>
        </div>
    </div>
    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg><span>ระยะทางในงานจริงวัดตามถนนจากระบบแผนที่ ถ้าแผนที่ใช้ไม่ได้ ระบบจะใช้ระยะเส้นตรงคูณ {{ $n($facts['road_factor']) }} แทน</span></p>
</section>

<section class="nvm-card nvm-box" aria-labelledby="nvm-rf-other-h" data-tour="rider.fee-sim.other">
    <div class="nvm-sec-h"><div><h2 id="nvm-rf-other-h">งานที่คิดเงินไม่เหมือนกัน</h2></div></div>
    <ul class="nvm-pl-tips">
        <li><svg class="nvm-ico"><use href="#nvm-i-bag"/></svg><span><b>ส่งของด่วนของร้าน e-commerce</b><br>{{ $facts['express_note'] }} จึงไม่ใช้สูตรในหน้านี้</span></li>
        <li><svg class="nvm-ico"><use href="#nvm-i-basket"/></svg><span><b>ฝากซื้อ</b> @unless($facts['errand']['enabled'])<span class="nvm-chip nvm-chip--warn">ยังไม่เปิดให้ใช้</span>@endunless<br>ค่าส่งคิดจากตัวไรเดอร์ถึงลูกค้าด้วยสูตรเดียวกันนี้ บวกค่าอ้อมไปร้าน {{ $n($facts['errand']['detour_free_km']) }} กม.แรกฟรี เกินจากนั้นกิโลละ ฿{{ $n($facts['errand']['detour_per_km']) }} รวมแล้วไม่ต่ำกว่า ฿{{ $n($facts['errand']['min_fee']) }}</span></li>
    </ul>
</section>

<a href="#nvm-rf-sum" class="nvm-pl-dock nvm-rf-dock">
    {{-- ฝั่งขวาเว้นไว้ให้ปุ่มน้อง Eve ที่ลอยทับมุมนี้ --}}
    <span><b class="nvm-num">ได้ ฿<span x-text="baht(b.earn)"></span></b><small>เหลือถึงมือ ฿<span x-text="baht(b.net)"></span></small></span>
</a>
</div>
@endsection
