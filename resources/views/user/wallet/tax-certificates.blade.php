@extends('layouts.user-nova')

@section('title', 'หนังสือรับรอง 50 ทวิ')

{{-- หนังสือรับรองการหักภาษี ณ ที่จ่าย ของผู้รับเงิน — ตัวแปร: $certificates, $totals (income|tax|issued), $years, $year (ค.ศ.), $forms [kind => name|tax_id|address|kyc_name|saved] --}}
@php
    $baht = fn ($n) => '฿'.number_format((float) $n, 2);
    $labels = \App\Models\TaxPayeeProfile::KIND_LABELS;
@endphp

@section('content')
<section class="nvm-ph" aria-labelledby="nvm-tc-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('user.wallet.withdrawals') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>คำขอถอนเงิน</a>
            <div class="nvm-eyebrow nvm-latin">Tax certificates</div>
            <h1 id="nvm-tc-h">หนังสือรับรอง 50 ทวิ</h1>
            <p class="nvm-ph__lead">หลักฐานภาษีที่ถูกหักตอนถอนเงิน ใช้ยื่นภาษีประจำปี ระบบออกให้เองทุกครั้งที่โอนเงินสำเร็จและมีการหักภาษี</p>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="200" height="200">
    </div>
</section>

<section data-tour="wallet.tax-certificates.stats" class="nvm-kpis nvm-kpis--3" aria-label="สรุปปี {{ $year + 543 }}">
    @foreach([['images/nova/wallet/deposit.webp', 'เงินได้ที่ถูกหักภาษี', 'Income', $baht($totals->income)], ['images/nova/wallet/scale.webp', 'ภาษีที่หักและนำส่ง', 'Tax', $baht($totals->tax)], ['images/nova/deco/scroll.webp', 'หนังสือรับรองที่ออกแล้ว', 'Issued', number_format((int) $totals->issued).' ใบ']] as [$img, $label, $en, $value])
        <div class="nvm-card nvm-kpi">
            <img class="nvm-kpi__img" src="{{ asset($img) }}" alt="" width="78" height="78" loading="lazy">
            <div class="nvm-kpi__lbl">{{ $label }}</div>
            <div class="nvm-kpi__en nvm-latin">{{ $en }} {{ $year + 543 }}</div>
            <div class="nvm-kpi__val nvm-num">{{ $value }}</div>
        </div>
    @endforeach
</section>

<div class="nvm-split">
    <section data-tour="wallet.tax-certificates.list" class="nvm-card nvm-box" aria-labelledby="nvm-tcl-h">
        <div class="nvm-sec-h">
            <div><small class="nvm-latin">Certificates</small><h2 id="nvm-tcl-h">รายการปี {{ $year + 543 }}</h2></div>
            @if($totals->issued > 0)<a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.wallet.tax-certificates.year', $year) }}">ใบสรุปทั้งปี</a>@endif
        </div>
        @if(count($years) > 1)
            <div class="nvm-pills">
                @foreach($years as $y)<a class="nvm-pill {{ $y === $year ? 'nvm-pill--ok' : 'nvm-pill--glass' }}" href="{{ route('user.wallet.tax-certificates.index', ['year' => $y]) }}">{{ $y + 543 }}</a>@endforeach
            </div>
        @endif
        @if($certificates->isEmpty())
            <div class="nvm-empty">
                <img src="{{ asset('images/nova/wallet/empty.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>ยังไม่มีหนังสือรับรอง</b>
                จะขึ้นที่นี่หลังทีมงานโอนเงินถอนที่มีการหักภาษีให้แล้ว
            </div>
        @else
            <ul class="nvm-txs">
                @foreach($certificates as $c)
                    <li class="nvm-tx">
                        <span class="nvm-tx__ic"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg></span>
                        <div class="nvm-tx__t">
                            <b class="nvm-num">{{ $c->certificate_number ?? 'รอออกเลขที่' }}</b>
                            <small>{{ collect($c->lines)->pluck('text')->implode(', ') }}</small>
                            <small class="nvm-num">จ่ายเมื่อ {{ $c->paid_on->format('d/m/') }}{{ $c->paid_on->year + 543 }} · เงินได้ {{ $baht($c->income_total) }}</small>
                            @if((float) $c->platform_tax > 0)<small class="nvm-num">แพลตฟอร์มออกภาษีให้ {{ $baht($c->platform_tax) }}</small>@endif
                            @unless($c->isIssued())<small>{{ ($forms[$c->payee_kind]['saved'] ?? false) ? 'รอทีมงานออกเอกสาร' : 'กรอกข้อมูลผู้รับเงินก่อน ระบบจึงออกให้ได้' }}</small>@endunless
                        </div>
                        <div class="nvm-tx__r">
                            <span class="nvm-tx__amt nvm-num">{{ $baht($c->tax_total) }}</span>
                            <span class="nvm-chip {{ $c->isIssued() ? 'nvm-chip--ok' : 'nvm-chip--warn' }}">{{ $c->statusLabel() }}</span>
                            @if($c->isIssued())<a class="nvm-link" href="{{ route('user.wallet.tax-certificates.show', $c->id) }}">เปิดเอกสาร</a>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @if($certificates->hasPages())<div class="nvm-pager">{{ $certificates->links() }}</div>@endif
        @endif
    </section>

    <div class="nvm-stack" data-tour="wallet.tax-certificates.profile">
        @foreach($forms as $kind => $form)
            @php $mine = old('kind', $kind) === $kind; @endphp
            <section class="nvm-card nvm-box" aria-labelledby="nvm-tcp-{{ $kind }}">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Payee</small><h2 id="nvm-tcp-{{ $kind }}">ข้อมูลผู้รับเงิน{{ $forms->count() > 1 ? ' ('.$labels[$kind].')' : '' }}</h2></div></div>
                <p class="nvm-help">{{ $form['saved'] ? 'บันทึกแล้ว แก้ไขได้ ใบที่ออกไปแล้วจะไม่เปลี่ยนตาม' : 'กรอกครั้งเดียว ใช้กับทุกใบ' }}{{ $kind === 'company' ? ' ใช้กับยอดขายของร้าน e-commerce ที่เปิดในนามบริษัท' : '' }}</p>
                <form method="POST" action="{{ route('user.wallet.tax-certificates.profile') }}" class="nvm-form" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $kind }}">
                    <div class="nvm-field">
                        <label class="nvm-label" for="tc-name-{{ $kind }}">{{ $kind === 'company' ? 'ชื่อบริษัท' : 'ชื่อ-นามสกุล' }} <em>*</em></label>
                        <input id="tc-name-{{ $kind }}" name="name" class="nvm-input" maxlength="255" required value="{{ $mine && ! $form['kyc_name'] ? old('name', $form['name']) : $form['name'] }}" @readonly($form['kyc_name'])>
                        @if($form['kyc_name'])<span class="nvm-help">ใช้ชื่อตามที่ยืนยันตัวตนไว้</span>@endif
                        @if($mine)@error('name')<span class="nvm-err">{{ $message }}</span>@enderror @endif
                    </div>
                    <div class="nvm-field">
                        <label class="nvm-label" for="tc-id-{{ $kind }}">{{ $kind === 'company' ? 'เลขประจำตัวผู้เสียภาษี' : 'เลขบัตรประชาชน / เลขผู้เสียภาษี' }} (13 หลัก) <em>*</em></label>
                        <input id="tc-id-{{ $kind }}" name="tax_id" class="nvm-input nvm-num" inputmode="numeric" maxlength="17" autocomplete="off" required value="{{ $mine ? old('tax_id', $form['tax_id']) : $form['tax_id'] }}">
                        @if($mine)@error('tax_id')<span class="nvm-err">{{ $message }}</span>@enderror @endif
                    </div>
                    <div class="nvm-field">
                        <label class="nvm-label" for="tc-ad-{{ $kind }}">ที่อยู่ตาม{{ $kind === 'company' ? 'ทะเบียนบริษัท' : 'บัตรประชาชน' }} <em>*</em></label>
                        <textarea id="tc-ad-{{ $kind }}" name="address" rows="3" maxlength="500" class="nvm-input nvm-textarea" required placeholder="บ้านเลขที่ หมู่ ถนน ตำบล อำเภอ จังหวัด รหัสไปรษณีย์">{{ $mine ? old('address', $form['address']) : $form['address'] }}</textarea>
                        @if($mine)@error('address')<span class="nvm-err">{{ $message }}</span>@enderror @endif
                    </div>
                    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy" x-text="busy ? 'กำลังบันทึก…' : 'บันทึกข้อมูล'">บันทึกข้อมูล</button>
                </form>
            </section>
        @endforeach
    </div>
</div>
@endsection
