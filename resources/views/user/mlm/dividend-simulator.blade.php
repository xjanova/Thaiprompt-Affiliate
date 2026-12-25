{{--
    จำลองปันผลสายงาน (ธีมโนวา) — IncomePlanController@dividend
    ตัวแปร: $rates (อัตราจริงจาก IncomePlanRates) · $hasTeam (มีแถวสายงานแล้ว = ดึงจำนวนทีมจริงได้)
    แสดงส่วนแบ่ง GP เป็น 3 ก้อนเท่านั้น (ค่าบริหารระบบ · ผู้จัดการเขต · สายงานนักธุรกิจ)
--}}
@extends('layouts.user-nova')

@section('title', 'จำลองปันผลสายงาน')

@include('user.mlm.partials.plan-assets')

@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $depthMax = max(1, count($rates['gp']['levels']));
    $gpChoices = collect($rates['shop']['packages'])
        ->map(fn ($p) => ['rate' => $p['rate'], 'name' => 'ร้าน e-commerce '.$p['name']])
        ->prepend(['rate' => $rates['shop']['fresh_rate'], 'name' => 'ตลาดไทยพร้อม']);
@endphp

@section('content')
<div class="nvm-stack nvm-pl" x-data="nvmPlanDividend(@js(route('user.mlm.plan-team')))">

<section class="nvm-ph" aria-labelledby="nvm-pld-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Team dividend</div>
            <h1 id="nvm-pld-h">ปันผลสายงานมาจากไหน ได้เท่าไร</h1>
            <p class="nvm-ph__lead">ทุกออเดอร์มี GP ก้อนเล็ก ๆ อยู่ในราคา ระบบแบ่ง {{ $n($rates['gp']['team']) }}% ของก้อนนั้นให้นักธุรกิจ {{ count($rates['gp']['levels']) }} ชั้นเหนือคนซื้อ</p>
            <div class="nvm-pl-live">ใช้สัดส่วนเดียวกับที่ระบบแบ่งเงินจริงวันนี้</div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/mascot/present.webp') }}" alt="" width="200" height="200">
    </div>
</section>

{{-- ═══ บิลเดียว ═══ --}}
<section class="nvm-card nvm-box" data-tour="marketing.dividend-sim.order" aria-labelledby="nvm-pld-one-h">
    <div class="nvm-sec-h"><div><h2 id="nvm-pld-one-h">หนึ่งออเดอร์ แบ่งเงินอย่างไร</h2></div></div>
    <div class="nvm-pl-choice">
        <span>ซื้อจาก</span>
        <div class="nvm-seg" role="group" aria-label="ประเภทร้านที่ซื้อ">
            @foreach($gpChoices->unique('rate') as $choice)
                <button type="button" :class="{ 'is-on': gpRate === {{ (float) $choice['rate'] }} }" :aria-pressed="gpRate === {{ (float) $choice['rate'] }}" @click="gpRate = {{ (float) $choice['rate'] }}">{{ $gpChoices->where('rate', $choice['rate'])->pluck('name')->implode(' / ') }} {{ $n($choice['rate']) }}%</button>
            @endforeach
        </div>
    </div>
    <x-nova.plan-slider model="bill" label="ราคาร้านของออเดอร์นี้" :min="20" :max="5000" :step="10" unit="บาท"/>
    <div class="nvm-pl-flow">
        <div><small>ร้านได้ราคาร้านเต็ม</small><b><span x-text="baht(bill)"></span> บาท</b></div>
        <div><small>GP ที่บวกบนราคาร้าน</small><b><span x-text="baht(one.gp)"></span> บาท</b></div>
        <div><small>นักธุรกิจชั้น 1 ได้</small><b><span x-text="baht(one.levels.length ? one.levels[0].amount : 0)"></span> บาท</b></div>
    </div>
    <div class="nvm-pl-split" role="img" aria-label="GP แบ่งเป็นสายงานนักธุรกิจ {{ $n($rates['gp']['team']) }}% ผู้จัดการเขต {{ $n($rates['gp']['zone']) }}% ค่าบริหารระบบ {{ $n($rates['gp']['system']) }}%">
        <template x-for="p in parts" :key="p.key"><span :class="'is-' + p.key" :style="{ '--w': p.pct + '%' }" x-text="baht(p.pct) + '%'"></span></template>
    </div>
    <ul class="nvm-pl-parts">
        <li class="is-team"><small>สายงานนักธุรกิจ</small><b><span x-text="baht(one.team)"></span> บาท</b><p>แบ่งตามชั้นเหนือคนซื้อ ชั้นที่ไม่มีคน ส่วนนั้นเข้ากระเป๋ากลาง</p></li>
        <li class="is-zone"><small>ผู้จัดการเขตของร้าน</small><b><span x-text="baht(one.zone)"></span> บาท</b><p>ให้ผู้จัดการอำเภอที่ร้านตั้งอยู่คนเดียวทั้งก้อน</p></li>
        <li class="is-system"><small>ค่าบริหารระบบ</small><b><span x-text="baht(one.system)"></span> บาท</b><p>ดูแลระบบ เซิร์ฟเวอร์ และทีมงาน</p></li>
    </ul>
</section>

<div class="nvm-pl-main">
<div class="nvm-pl-cards">
    {{-- ═══ รูปทีม ═══ --}}
    <section class="nvm-card nvm-box" aria-labelledby="nvm-pld-team-h">
        <div class="nvm-sec-h">
            <div><h2 id="nvm-pld-team-h">ทั้งทีมในหนึ่งเดือน</h2></div>
            @if($hasTeam)
                <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="busy" @click="useMyTeam()"><span x-text="busy ? 'กำลังดึงข้อมูล' : 'ใช้ทีมจริงของฉัน'">ใช้ทีมจริงของฉัน</span></button>
            @endif
        </div>
        <p class="nvm-pl-note" role="status" x-show="message" x-text="message" x-cloak></p>
        <div class="nvm-pl-fields" data-tour="marketing.dividend-sim.team">
            <x-nova.plan-slider model="direct" label="คนที่คุณชวนตรง" :max="100" unit="คน"/>
            <x-nova.plan-slider model="spread" label="แต่ละคนชวนต่อ" :max="10" :step="0.5" unit="คน"/>
            <x-nova.plan-slider model="depth" label="ทีมลึกกี่ชั้น" :min="1" :max="$depthMax" unit="ชั้น"/>
            <x-nova.plan-slider model="spend" label="แต่ละคนซื้อต่อเดือน" :max="10000" :step="100" unit="บาท" hint="ราคาร้าน เฉพาะร้านที่พ้นเดือนแรกแล้ว"/>
        </div>
        <p class="nvm-pl-note" x-show="capped" x-cloak>แบบจำลองจำกัดทั้งทีมไว้ที่ <span x-text="baht(people)"></span> คน เพื่อให้ตัวเลขอยู่ในขอบเขตที่เป็นไปได้</p>

        <div class="nvm-pl-chart" data-tour="marketing.dividend-sim.chart" @mouseleave="hover = null">
            <div class="nvm-pl-axis" aria-hidden="true"><span x-text="short(axisMax)"></span><span x-text="short(axisMax / 2)"></span><span>0</span></div>
            <div class="nvm-pl-cols" :class="{ 'has-hover': hover !== null }">
                <template x-for="(row, i) in dividend.rows" :key="row.level">
                    <button type="button" :class="{ 'is-hot': hover === i }" :aria-label="'ชั้น ' + row.level + ' ' + baht(row.people) + ' คน รวม ' + baht(row.total) + ' บาท'" @mouseenter="hover = i" @focus="hover = i" @blur="hover = null" @click="hover = i">
                        <i :style="{ '--h': (row.total / axisMax * 100) + '%' }"></i>
                    </button>
                </template>
            </div>
            <div class="nvm-pl-ticks" aria-hidden="true"><template x-for="row in dividend.rows" :key="row.level"><span x-text="row.level === 1 || row.level % 5 === 0 ? row.level : ''"></span></template></div>
        </div>
        <div class="nvm-pl-read" x-show="active" x-cloak>
            <b x-text="(hover === null ? 'ชั้นที่ได้มากที่สุด ชั้น ' : 'ชั้น ') + (active ? active.level : '')"></b>
            <span><span x-text="active ? baht(active.people) : 0"></span> คน</span>
            <span>คนละ <span x-text="active ? baht(active.each) : 0"></span> บาท</span>
            <span>รวม <b><span x-text="active ? baht(active.total) : 0"></span> บาท</b></span>
        </div>

        <div class="nvm-pl-bar">
            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :aria-expanded="table ? 'true' : 'false'" @click="table = ! table" x-text="table ? 'ซ่อนตาราง' : 'ดูตารางและแก้จำนวนคนแต่ละชั้น'">ดูตารางและแก้จำนวนคนแต่ละชั้น</button>
            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" x-show="manual" x-cloak @click="follow()">กลับไปใช้แถบเลื่อน</button>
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
    </section>

    {{-- ═══ ค่าแนะนำ 5 ชั้น ═══ --}}
    <section class="nvm-card nvm-box" data-tour="marketing.dividend-sim.referral" aria-labelledby="nvm-pld-pv-h">
        <div class="nvm-sec-h"><div><h2 id="nvm-pld-pv-h">ทีมเดียวกันให้ค่าแนะนำอีกก้อน</h2></div></div>
        <p class="nvm-pl-note">สินค้าที่ร้านตั้ง PV ไว้ จ่ายค่าแนะนำ {{ count($rates['pv']['levels']) }} ชั้นแรก แยกจากส่วนแบ่ง GP ด้านบน</p>
        <div class="nvm-pl-fields nvm-pl-gap">
            <x-nova.plan-slider model="pv" label="แต่ละคนซื้อต่อเดือน" :max="3000" :step="50" unit="PV"/>
            @if($rates['pv']['ranks'] !== [])
                <div class="nvm-field">
                    <label class="nvm-label" for="nvm-pld-rank">ยศของคุณ</label>
                    <select id="nvm-pld-rank" class="nvm-input" x-model.number="rank">
                        @foreach($rates['pv']['ranks'] as $i => $rank)
                            <option value="{{ $i }}">{{ $rank['name'] }} ได้ {{ $n($rank['multiplier']) }} เท่า</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
        <div class="nvm-pl-scroll">
            <table class="nvm-pl-table">
                <thead><tr><th scope="col">ชั้น</th><th scope="col">% ของ PV</th><th scope="col">จำนวนคน</th><th scope="col">คนละ (บาท)</th><th scope="col">รวม (บาท)</th></tr></thead>
                <tbody>
                    <template x-for="row in referral.rows" :key="row.level">
                        <tr><td x-text="row.level"></td><td x-text="baht(row.percentage) + '%'"></td><td x-text="baht(row.people)"></td><td x-text="baht(row.each)"></td><td x-text="baht(row.total)"></td></tr>
                    </template>
                </tbody>
                <tfoot><tr><td colspan="4">รวม</td><td x-text="baht(referral.total)"></td></tr></tfoot>
            </table>
        </div>
        @if($rates['pv']['own_pv'] > 0)
            <p class="nvm-pl-note">จ่ายเมื่อเดือนนั้นคุณมียอดของตัวเอง {{ $n($rates['pv']['own_pv']) }} PV หรือมีบิลดูดวงที่จ่ายแล้ว 1 บิล</p>
        @endif
    </section>

    {{-- ═══ ผู้จัดการเขต ═══ --}}
    <section class="nvm-card nvm-box" aria-labelledby="nvm-pld-zn-h">
        <div class="nvm-sec-h"><div><h2 id="nvm-pld-zn-h">ถ้าคุณเป็นผู้จัดการเขตด้วย</h2></div></div>
        <label class="nvm-pl-check"><input type="checkbox" x-model="zoneOn">รวมส่วนแบ่งผู้จัดการเขต {{ $n($rates['gp']['zone']) }}%</label>
        <div x-show="zoneOn" x-cloak>
            <x-nova.plan-slider model="zoneGp" label="GP ของร้านทั้งหมดในเขตต่อเดือน" :max="200000" :step="500" unit="บาท" hint="หนึ่งอำเภอมีผู้จัดการคนเดียวและต้องได้รับอนุมัติ"/>
        </div>
    </section>
</div>

{{-- ═══ สรุป ═══ --}}
<aside class="nvm-pl-side" data-tour="marketing.dividend-sim.result" id="nvm-pl-sum" aria-labelledby="nvm-pld-sum-h">
    <div class="nvm-pl-sum">
        <h2 class="nvm-pl-sum__k" id="nvm-pld-sum-h">ปันผลและค่าแนะนำต่อเดือน</h2>
        <p class="nvm-pl-big" aria-live="polite"><span x-text="baht(total)">0</span><small>บาท</small></p>
        <ul class="nvm-pl-rows">
            <li><span>ส่วนแบ่งนักธุรกิจ {{ count($rates['gp']['levels']) }} ชั้น</span><b x-text="baht(dividend.total)"></b><i :style="{ '--w': (total > 0 ? dividend.total / total * 100 : 0) + '%' }"></i></li>
            <li><span>ค่าแนะนำซื้อของ {{ count($rates['pv']['levels']) }} ชั้น</span><b x-text="baht(referral.total)"></b><i :style="{ '--w': (total > 0 ? referral.total / total * 100 : 0) + '%' }"></i></li>
            <li x-show="zoneOn"><span>ผู้จัดการเขต</span><b x-text="baht(zoneIncome)"></b><i :style="{ '--w': (total > 0 ? zoneIncome / total * 100 : 0) + '%' }"></i></li>
        </ul>
        <dl class="nvm-pl-pay">
            <dt>คนในทีมที่ซื้อ</dt><dd><span x-text="baht(people)"></span> คน</dd>
            <dt>ค่าธรรมเนียมถอน</dt><dd x-text="(out.fee > 0 ? '-' : '') + baht(out.fee)"></dd>
            <dt>ภาษีหัก ณ ที่จ่าย {{ $n($rates['withdraw']['tax']['general']) }}%</dt><dd x-text="(out.tax > 0 ? '-' : '') + baht(out.tax)"></dd>
            <dt class="is-total">โอนเข้าบัญชี</dt><dd class="is-total" x-text="baht(out.net)"></dd>
        </dl>
        <p class="nvm-pl-fine" x-show="out.belowMin" x-cloak>ถอนได้ขั้นต่ำครั้งละ {{ $n($rates['withdraw']['min']) }} บาท เก็บยอดให้ถึงก่อนแล้วค่อยถอน</p>
        <p class="nvm-pl-fine">ต้องเป็นนักธุรกิจก่อน อัปเกรดฟรี ไม่มีค่าหัวจากการชวนคน รายได้เกิดเมื่อคนในทีมซื้อของจริงเท่านั้น ตัวเลขนี้เป็นตัวอย่างวิธีคิด ไม่ใช่การรับประกันรายได้</p>
    </div>
</aside>
</div>

@include('user.mlm.partials.plan-status')

<button type="button" class="nvm-pl-dock" @click="document.getElementById('nvm-pl-sum').scrollIntoView({ behavior: 'smooth' })">
    <span><small>ปันผลและค่าแนะนำต่อเดือน</small><b><span x-text="baht(total)"></span> บาท</b></span>
    <span>ดูยอดถอน<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></span>
</button>
</div>
@endsection
