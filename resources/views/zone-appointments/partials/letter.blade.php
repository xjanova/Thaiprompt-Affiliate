{{--
 | หนังสือแต่งตั้งผู้จัดการเขต (คำสั่ง A4 แนวตั้ง) — ลงนามโดย CEO
 | เนื้อหาเงื่อนไขตาม MOU ข้อ 5 และเอกสารแนบท้าย 2 (เงื่อนไขของบริษัทสำหรับผู้จัดการเขต)
 | ⚠️ คนนอกเปิดอ่านได้จาก QR: ข้อ 3 บอกที่มาของเงินเป็นคำทั่วไป ไม่บอกชื่อก้อนหรืออัตรา และไม่เอ่ยถึงส่วนแบ่งของ CEO
 |    เจ้าของสั่ง 2026-12-26: ส่วนแบ่งของผู้จัดการเขตไม่แสดงให้คนทั่วไปทราบ
 |    กฎจริง: GP ของร้านในอำเภอ (OrderZoneService) + ค่าเที่ยว/ค่าหิ้วที่ไรเดอร์ไปรับของในอำเภอ (GpSplitService::splitRiderFee)
 |    + GP ค่างานบริการที่ลูกค้าจ่ายผ่านแพลตฟอร์ม ตามอำเภอที่ไปทำงานจริง (OrderZoneService::forServiceBooking)
 |    ระบบจ่ายเอง นับตั้งแต่ได้รับอนุมัติ (ZoneMapService::approvalChanged)
 | ตัวแปร: $a = ZoneManagerAppointment, $qr = SVG QR, $url = ลิงก์ออนไลน์, $signature = data URI ลายเซ็น (อาจ null)
 --}}
@php
    $zcDate = fn ($d) => \App\Models\ZoneManagerAppointment::thaiDate($d);
    $zcRevoked = $a->status === \App\Models\ZoneManagerAppointment::STATUS_REVOKED;
@endphp
<article class="zc-letter">
    <header class="zc-head">
        <img src="{{ asset('images/brand/thaiprompt-logo-light.png') }}" alt="Thai Prompt">
        <div class="zc-org">
            <b>บริษัท เอ็กซ์แมน เอ็นเตอร์ไพรส์ จำกัด</b>
            <span>Thaiprompt Platform · thaiprompt.online</span>
        </div>
        <div class="zc-ref">
            เลขที่ <b>{{ $a->appointment_no }}</b><br>
            รหัสตรวจสอบ {{ $a->verify_code }}
        </div>
    </header>
    <div class="zc-gold-rule"></div>

    <h1>คำสั่ง Thaiprompt Platform</h1>
    <p class="zc-sub">ที่ {{ $a->appointment_no }}</p>
    <p class="zc-sub">เรื่อง <b>แต่งตั้ง{{ $a->position_title }}</b></p>
    <div class="zc-star">✦ ✦ ✦</div>

    <p class="zc-indent">
        ตามที่บริษัท เอ็กซ์แมน เอ็นเตอร์ไพรส์ จำกัด เจ้าของและผู้พัฒนาระบบ Thaiprompt Platform ได้แต่งตั้งประธานเจ้าหน้าที่บริหาร (CEO)
        ให้มีอำนาจแต่งตั้งผู้จัดการเขตเพื่อดูแลร้านค้า สมาชิก และไรเดอร์ในพื้นที่ ภายใต้เงื่อนไขของบริษัท นั้น
    </p>
    <p class="zc-indent">
        เพื่อให้การดำเนินงานในพื้นที่เป็นไปอย่างมีประสิทธิภาพ จึงแต่งตั้ง <b>{{ $a->appointee_name }}</b>
        ให้ดำรงตำแหน่ง <b>{{ $a->position_title }}</b> โดยมีเขตรับผิดชอบ ขอบเขตความรับผิดชอบ และเงื่อนไข ดังต่อไปนี้
    </p>

    <h2>1. เขตรับผิดชอบ</h2>
    <p>พื้นที่ตามที่จองไว้บนแผนที่เขตผู้จัดการของแพลตฟอร์ม ณ วันที่ออกคำสั่งนี้ รวม {{ number_format($a->amphoe_count) }} อำเภอ</p>
    <table>
        <thead><tr><th style="width:14mm">ลำดับ</th><th style="width:44mm">จังหวัด</th><th>อำเภอ/เขต</th></tr></thead>
        <tbody>
            @foreach ($a->territory as $i => $p)
                <tr>
                    <td class="zc-n">{{ $i + 1 }}</td>
                    <td>{{ $p['province'] ?? '' }}</td>
                    <td>{{ implode(' · ', $p['amphoes'] ?? []) }} <span style="color:#666">({{ count($p['amphoes'] ?? []) }})</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>2. ขอบเขตความรับผิดชอบ</h2>
    <ol>
        @foreach ($a->responsibilities as $r)
            <li>{{ $r }}</li>
        @endforeach
    </ol>

    <h2>3. ค่าตอบแทนและสถานะ</h2>
    <p class="zc-indent">
        ระบบจ่ายค่าตอบแทนให้ผู้จัดการเขตที่ดูแลอำเภอนั้นโดยอัตโนมัติ จากค่าบริการที่แพลตฟอร์มได้รับจากการขายของร้านค้าในเขต
        จากงานที่ไรเดอร์ไปรับของในเขต และจากงานบริการในเขตที่ลูกค้าจ่ายค่างานผ่านแพลตฟอร์ม
        ตามอัตราที่บริษัทแจ้งแก่ผู้ได้รับแต่งตั้ง โดยเริ่มนับเมื่อบริษัทอนุมัติให้เป็นผู้จัดการเขตแล้ว
        บริษัทไม่รับประกันรายได้ และไม่มีภาระจ่ายเกินเงินที่แบ่งได้จริง
        ผู้จัดการเขตปฏิบัติงานอย่างอิสระ ไม่มีฐานะเป็นลูกจ้างของบริษัท และไม่มีอำนาจทำสัญญาหรือก่อภาระผูกพันใดในนามบริษัท
    </p>

    <h2>4. การเปลี่ยนแปลงและการพ้นตำแหน่ง</h2>
    <p class="zc-indent">
        เขตรับผิดชอบอาจปรับเปลี่ยนได้ตามการจัดสรรพื้นที่บนแผนที่เขตของแพลตฟอร์ม CEO ถอดถอนได้เมื่อไม่ถึงเป้าหมาย 3 เดือนติดกัน
        หรือทันทีเมื่อฝ่าฝืนกฎหมายหรือเงื่อนไขของบริษัท และบริษัทขอให้ถอดถอนได้เมื่อพบการทุจริตหรือการกระทำผิดกฎหมาย
        สถานะล่าสุดของคำสั่งนี้ตรวจสอบได้จากลิงก์และ QR ท้ายหนังสือ
    </p>

    <p class="zc-indent" style="margin-top:4mm">
        ทั้งนี้ ตั้งแต่วันที่ {{ $zcDate($a->effective_date) }}
        @if ($a->end_date) ถึงวันที่ {{ $zcDate($a->end_date) }} @else เป็นต้นไป จนกว่าจะมีคำสั่งเปลี่ยนแปลง @endif
    </p>
    <p class="zc-indent">สั่ง ณ วันที่ {{ $zcDate($a->created_at) }}</p>

    <div class="zc-signs">
        <div class="zc-signbox">
            <div class="zc-sig"></div>
            ลงชื่อ <span class="zc-dots"></span><br>
            ({{ $a->appointee_name }})<br>
            <span class="zc-role">ผู้ได้รับแต่งตั้ง · {{ $a->position_title }}</span>
            <small>รับทราบและยอมรับเงื่อนไข วันที่ <span class="zc-dots sm"></span></small>
        </div>
        <div class="zc-signbox">
            <div class="zc-sig">@if ($signature)<img src="{{ $signature }}" alt="ลายมือชื่อ {{ $a->signer_name }}">@endif</div>
            ลงชื่อ <span class="zc-dots"></span><br>
            ({{ $a->signer_name }})<br>
            <span class="zc-role">ผู้สั่ง</span>
            <small>{{ $a->signer_title }}</small>
        </div>
    </div>

    <div class="zc-verifybar">
        <div class="zc-q">{!! $qr !!}</div>
        <div>
            <b>ตรวจสอบความถูกต้องของหนังสือฉบับนี้</b> — สแกน QR หรือเปิด
            <a href="{{ $url }}">{{ $url }}</a><br>
            รหัสตรวจสอบ <b>{{ $a->verify_code }}</b> · หนังสือที่ถูกเพิกถอนหรือหมดอายุจะแสดงสถานะบนหน้าตรวจสอบทันที
        </div>
    </div>

    @if ($zcRevoked)
        <div class="zc-void">เพิกถอนแล้ว<small>{{ $zcDate($a->revoked_at) }}</small></div>
    @endif
</article>
