{{-- หนังสือรับรองการหักภาษี ณ ที่จ่าย (มาตรา 50 ทวิ) 2 ฉบับ — ตัวแปร: $certificate (WithholdingCertificate ที่ออกแล้ว/ยกเลิก), $backUrl --}}
@extends('tax.print-layout', ['title' => 'หนังสือรับรอง 50 ทวิ '.$certificate->certificate_number])
@php
    $c = $certificate;
    $payer = $c->payer ?? [];
    $thaiDate = fn ($d) => $d->format('d/m/').($d->year + 543);
    $taxId = fn ($id) => preg_replace('/^(\d)(\d{4})(\d{5})(\d{2})(\d)$/', '$1-$2-$3-$4-$5', (string) $id);
    $signature = \App\Services\Tax\WithholdingPayer::signatureDataUri($payer['signature_path'] ?? null);
    $company = $c->payee_kind === \App\Models\TaxPayeeProfile::COMPANY;
    $platform = (float) $c->platform_tax;
    $tick = fn (bool $on) => $on ? '✓' : '';
    $emptyTypes = ['1. เงินเดือน ค่าจ้าง เบี้ยเลี้ยง โบนัส ฯลฯ ตามมาตรา 40 (1)', '2. ค่าธรรมเนียม ค่านายหน้า ฯลฯ ตามมาตรา 40 (2)', '3. ค่าแห่งลิขสิทธิ์ ฯลฯ ตามมาตรา 40 (3)', '4. ดอกเบี้ย เงินปันผล ฯลฯ ตามมาตรา 40 (4)'];
@endphp
@section('sheets')
@foreach(['ฉบับที่ 1 (สำหรับผู้ถูกหักภาษี ณ ที่จ่าย ใช้แนบพร้อมกับแบบแสดงรายการภาษี)', 'ฉบับที่ 2 (สำหรับผู้ถูกหักภาษี ณ ที่จ่าย เก็บไว้เป็นหลักฐาน)'] as $copy)
<article class="sheet">
    @if($c->status === \App\Models\WithholdingCertificate::CANCELLED)<div class="void">ยกเลิก</div>@endif
    <p class="copy">{{ $copy }}</p>
    <div class="top">
        <h1>หนังสือรับรองการหักภาษี ณ ที่จ่าย<small>ตามมาตรา 50 ทวิ แห่งประมวลรัษฎากร</small></h1>
        <div class="no">เลขที่ <b>{{ $c->certificate_number }}</b></div>
    </div>

    <section class="box">
        <div class="row"><b>ผู้มีหน้าที่หักภาษี ณ ที่จ่าย</b><span>เลขประจำตัวผู้เสียภาษี <span class="taxid">{{ $taxId($payer['tax_id'] ?? '') }}</span></span></div>
        <div>ชื่อ {{ $payer['name'] ?? '' }}</div>
        <div>ที่อยู่ {{ $payer['address'] ?? '' }}</div>
    </section>

    <section class="box">
        <div class="row"><b>ผู้ถูกหักภาษี ณ ที่จ่าย</b><span>เลขประจำตัวผู้เสียภาษี <span class="taxid">{{ $taxId($c->payee_tax_id) }}</span></span></div>
        <div>ชื่อ {{ $c->payee_name }}</div>
        <div>ที่อยู่ {{ $c->payee_address }}</div>
        <div>แบบที่ยื่น
            <span class="tick"></span>ภ.ง.ด.1ก
            <span class="tick"></span>ภ.ง.ด.2
            <span class="tick">{{ $tick(! $company) }}</span>ภ.ง.ด.3
            <span class="tick">{{ $tick($company) }}</span>ภ.ง.ด.53
        </div>
    </section>

    <table class="types">
        <thead><tr><th>ประเภทเงินได้พึงประเมินที่จ่าย</th><th>วัน เดือน ปี<br>ที่จ่าย</th><th>จำนวนเงินที่จ่าย</th><th>ภาษีที่หัก<br>และนำส่งไว้</th></tr></thead>
        <tbody>
            @foreach($emptyTypes as $type)<tr><td>{{ $type }}</td><td></td><td></td><td></td></tr>@endforeach
            <tr><td>5. การจ่ายเงินได้ที่ต้องหักภาษี ณ ที่จ่าย ตามคำสั่งกรมสรรพากรที่ออกตามมาตรา 3 เตรส</td><td></td><td></td><td></td></tr>
            @foreach($c->lines as $line)
                <tr><td>&nbsp;&nbsp;&nbsp;{{ $line['text'] }}</td><td class="mid">{{ $thaiDate($c->paid_on) }}</td><td class="num">{{ number_format($line['amount'], 2) }}</td><td class="num">{{ number_format($line['tax'], 2) }}</td></tr>
            @endforeach
            <tr><td>6. อื่น ๆ</td><td></td><td></td><td></td></tr>
            <tr class="total"><td colspan="2">รวมเงินที่จ่ายและภาษีที่หักนำส่ง</td><td class="num">{{ number_format((float) $c->income_total, 2) }}</td><td class="num">{{ number_format((float) $c->tax_total, 2) }}</td></tr>
        </tbody>
    </table>
    <div class="box">รวมเงินภาษีที่หักนำส่ง (ตัวอักษร) <b>{{ \App\Support\Tax\ThaiBahtText::of($c->tax_total) }}</b></div>

    <div class="box">ผู้จ่ายเงิน
        <span class="tick">{{ $tick($platform <= 0) }}</span>(1) หัก ณ ที่จ่าย
        <span class="tick"></span>(2) ออกให้ตลอดไป
        <span class="tick"></span>(3) ออกให้ครั้งเดียว
        <span class="tick">{{ $tick($platform > 0) }}</span>(4) อื่น ๆ {{ $platform > 0 ? 'หักจากผู้รับ '.number_format((float) $c->tax_total - $platform, 2).' บาท ผู้จ่ายออกให้ '.number_format($platform, 2).' บาท' : '' }}
    </div>

    <div class="sign">
        <div><b>คำเตือน</b><br>ผู้มีหน้าที่ออกหนังสือรับรองการหักภาษี ณ ที่จ่าย ฝ่าฝืนไม่ปฏิบัติตามมาตรา 50 ทวิ แห่งประมวลรัษฎากร ต้องรับโทษทางอาญาตามมาตรา 35 แห่งประมวลรัษฎากร</div>
        <div class="who">
            ขอรับรองว่าข้อความและตัวเลขดังกล่าวข้างต้นถูกต้องตรงกับความจริงทุกประการ
            @if($signature)<img src="{{ $signature }}" alt="ลายเซ็นผู้จ่ายเงิน">@else<div class="gap"></div>@endif
            ลงชื่อ ........................................ ผู้จ่ายเงิน<br>
            ({{ $payer['signer_name'] ?? '' }})@if(! empty($payer['signer_position']))<br>{{ $payer['signer_position'] }}@endif<br>
            วันที่ออกหนังสือรับรอง {{ $c->issued_at ? $thaiDate($c->issued_at) : '' }}
        </div>
    </div>
</article>
@endforeach
@endsection
