{{-- สถานะการจ่ายจริงของรายได้แต่ละแบบ + ทางไปต่อ · ตัวแปร: $rates --}}
@php
    $planHas = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
@endphp
<section class="nvm-card nvm-box" data-tour="marketing.plan.status" aria-labelledby="nvm-pl-st-h">
    <div class="nvm-sec-h"><div><h2 id="nvm-pl-st-h">อะไรจ่ายแล้ว อะไรยังไม่จ่าย</h2></div></div>
    <ul class="nvm-pl-status">
        <li><span>เงินขายของร้านค้า ค่าวิ่งไรเดอร์ ทิป ของขวัญในไลฟ์ งานบริการ และค่าแนะนำดูดวง</span><span class="nvm-chip nvm-chip--ok">ใช้งานแล้ว</span></li>
        <li><span>ค่าแนะนำซื้อของ {{ count($rates['pv']['levels']) }} ชั้นและตัวคูณยศ</span><span class="nvm-chip nvm-chip--ok">เฉพาะสินค้าที่มี PV</span></li>
        <li><span>ส่วนแบ่งนักธุรกิจ {{ count($rates['gp']['levels']) }} ชั้น{{ isset($rates['gp']['zone']) ? ' และส่วนแบ่งผู้จัดการเขต' : '' }} จาก GP</span><span class="nvm-chip nvm-chip--{{ $rates['gp']['enabled'] ? 'warn' : 'bad' }}">{{ $rates['gp']['enabled'] ? 'เริ่มเมื่อร้านพ้นเดือนแรก' : 'ปิดอยู่' }}</span></li>
        <li><span>ส่วนแบ่งจากค่าส่งไรเดอร์</span><span class="nvm-chip nvm-chip--{{ $rates['trip']['enabled'] ? 'ok' : 'bad' }}">{{ $rates['trip']['enabled'] ? 'ใช้งานแล้ว' : 'ปิดอยู่' }}</span></li>
        <li><span>ส่วนแบ่งจากค่าหิ้วของงานฝากซื้อ</span><span class="nvm-chip nvm-chip--{{ $rates['trip']['enabled'] && $rates['trip']['errand_open'] ? 'ok' : 'warn' }}">{{ $rates['trip']['enabled'] && $rates['trip']['errand_open'] ? 'ใช้งานแล้ว' : 'เริ่มเมื่อเปิดฝากซื้อ' }}</span></li>
        <li><span>โบนัสเลื่อนยศ โบนัสรายเดือนตามยศ และโบนัสจับคู่ซ้ายขวา ไม่ถูกนำมาคิดในหน้านี้</span><span class="nvm-chip">ยังไม่เปิดจ่าย</span></li>
    </ul>
    <div class="nvm-pl-bar">
        @if($planHas('user.classroom.index'))<a class="nvm-btn nvm-btn--gold" href="{{ route('user.classroom.index') }}">เรียนวิธีทำแต่ละบทบาท</a>@endif
        @if($planHas('user.mlm.income-simulator') && ! request()->routeIs('user.mlm.income-simulator'))<a class="nvm-btn nvm-btn--line" href="{{ route('user.mlm.income-simulator') }}">จำลองรายได้ทุกบทบาท</a>@endif
        @if($planHas('user.mlm.dividend-simulator') && ! request()->routeIs('user.mlm.dividend-simulator'))<a class="nvm-btn nvm-btn--line" href="{{ route('user.mlm.dividend-simulator') }}">จำลองปันผล</a>@endif
    </div>
</section>
