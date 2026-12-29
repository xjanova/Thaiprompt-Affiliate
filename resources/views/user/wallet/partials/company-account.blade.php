{{--
    🏦 บัญชีรับโอนของบริษัท (2026-12-21) — ใช้ในหน้าฝากเงิน (ส่วนโอนธนาคาร) และหน้าสถานะเติมเงิน
    ข้อมูลมาจาก CompanyBankAccount::resolve() ที่เดียว (ห้ามใส่เลขบัญชีตายตัวในหน้านี้)

    ตัวแปร:
      $account  array  บัญชีจาก CompanyBankAccount::resolve()
      $amount   float|null  ยอดที่ต้องโอน (null = ใช้ยอดที่ลูกค้าพิมพ์ใน Alpine `amount` ของหน้าฝากเงิน)
      $qr       string|null QR พร้อมเพย์แบบ data URI (หน้าสถานะ) · หน้าฝากเงินดึงเองผ่าน route deposit.bank-qr
--}}
@php
    $dynamic = ! isset($amount) || $amount === null;
    $qrUrl = $dynamic && \Illuminate\Support\Facades\Route::has('user.wallet.deposit.bank-qr') && ! empty($account['promptpay_id'])
        ? route('user.wallet.deposit.bank-qr') : null;
    $staticQr = ! $dynamic && ! empty($qr) && str_starts_with($qr, 'data:image/') ? $qr : null;
    // รูปที่แอดมินอัปโหลดมักเป็นโปสเตอร์ Thai QR แนวตั้ง ไม่ใช่จัตุรัส → ต้องแสดงตามสัดส่วนรูปจริง
    $uploadedQr = $account['qr_image_url'] ?? null;
    $billQr = $dynamic ? null : ($staticQr ?: $uploadedQr);
    $payText = $dynamic ? '' : number_format((float) $amount, 2, '.', '');
@endphp

<div class="nvm-pay">
<div class="nvm-pay__grid{{ $billQr ? ' has-qr' : '' }}" @if($billQr) :class="{ 'has-qr': ! broken }" @endif @if($qrUrl) x-data="nvmCompanyQr(@js($qrUrl))" x-effect="load(amount)" @elseif($billQr) x-data="nvmPayQr(@js('qr-'.$payText))" @else x-data @endif>
<div class="nvm-field nvm-pay__info">
    {{-- หน้าบิลมีหัวข้อ "โอนเข้าบัญชีนี้" อยู่แล้ว ไม่ต้องขึ้นซ้ำ --}}
    @if($dynamic)<span class="nvm-label">โอนเข้าบัญชีบริษัท</span>@endif
    <dl class="nvm-kv">
        <dt>ธนาคาร</dt><dd>{{ $account['bank_name'] }}@if(! empty($account['branch'])) <small class="nvm-help">สาขา {{ $account['branch'] }}</small>@endif</dd>
        <dt>ชื่อบัญชี</dt><dd>{{ $account['account_name'] }}</dd>
    </dl>
    <div class="nvm-copy nvm-copy--box">
        <code class="nvm-num" aria-label="เลขที่บัญชี">{{ $account['account_number'] }}</code>
        <button type="button" @click="nvmCopy(@js(preg_replace('/\D/', '', $account['account_number'])), 'คัดลอกเลขบัญชีแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกเลขบัญชี</button>
    </div>

    @if($dynamic)
        <dl class="nvm-kv nvm-gap-t">
            <dt class="nvm-kv__total">ยอดที่ต้องโอน</dt>
            <dd class="nvm-num nvm-kv__total" x-text="(parseFloat(amount) > 0) ? '฿' + Number(amount).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'กรอกจำนวนเงินด้านบน'">กรอกจำนวนเงินด้านบน</dd>
        </dl>
    @else
        <span class="nvm-label nvm-gap-t">ยอดที่ต้องโอน (ตรงทุกสตางค์)</span>
        <div class="nvm-copy nvm-copy--box">
            <code class="nvm-num" aria-label="ยอดที่ต้องโอน">{{ $payText }}</code>
            <button type="button" @click="nvmCopy(@js($payText), 'คัดลอกยอดแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกยอด</button>
        </div>
    @endif

</div>

    {{-- QR พร้อมเพย์ของบัญชีเดียวกัน (ฝังยอด) · ไม่มีพร้อมเพย์ = ใช้รูป QR ที่แอดมินอัปโหลดไว้ (ถ้ามี) --}}
    @if($qrUrl)
        <div class="nvm-qr" x-show="qr" x-cloak>
            <div class="nvm-qr__box"><img :src="qr" alt="QR พร้อมเพย์บัญชีบริษัท" width="232" height="232"></div>
            <p class="nvm-help nvm-gap-t">สแกนจ่ายด้วยแอปธนาคาร ยอดเงินถูกใส่ไว้ใน QR แล้ว</p>
        </div>
    @elseif($billQr)
        <div class="nvm-qr nvm-pay__qr" x-show="! broken">
            @if($staticQr)
                <div class="nvm-qr__box"><img src="{{ $staticQr }}" alt="QR พร้อมเพย์บัญชีบริษัท" width="232" height="232" x-ref="qr"><span class="nvm-qr__tag">฿{{ number_format((float) $amount, 2) }}</span></div>
            @else
                {{-- รูปหาย/โหลดไม่ขึ้น → ซ่อนส่วน QR ทั้งหมด เหลือเลขบัญชีให้คัดลอก --}}
                <div class="nvm-qr__box nvm-qr__box--photo"><img src="{{ $uploadedQr }}" alt="QR รับเงินบัญชีบริษัท" x-ref="qr" onerror="this.dataset.bad = 1" x-init="if ($el.dataset.bad) broken = true" x-on:error="broken = true"></div>
            @endif
        </div>
        <div class="nvm-pay__act" x-show="! broken">
            @if($staticQr)
                <p class="nvm-pay__say"><span>สแกนด้วยแอปธนาคาร</span> <span>ยอด <b class="nvm-num">฿{{ number_format((float) $amount, 2) }}</b> อยู่ใน QR แล้ว</span></p>
            @else
                {{-- รูปที่อัปโหลดไม่มียอดฝังอยู่ → ต้องบอกยอดตรงจุดที่สแกน ไม่งั้นลูกค้ากรอกเลขกลม --}}
                <p class="nvm-pay__say"><span>QR นี้ไม่ได้ใส่ยอดไว้ สแกนแล้วกรอกเอง</span> <span><b class="nvm-num">{{ $payText }}</b> บาท ให้ตรงทุกสตางค์</span></p>
            @endif
            <p class="nvm-help" x-show="touch" x-cloak><span>จ่ายด้วยมือถือเครื่องนี้</span> <span>บันทึกรูป QR แล้วเลือกรูปในแอปธนาคาร</span></p>
            <button type="button" class="nvm-btn nvm-btn--line" @click="saveQr()" :disabled="busy !== ''"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg><span x-text="busy ? 'กำลังเตรียมรูป…' : 'บันทึกรูป QR'">บันทึกรูป QR</span></button>
        </div>
        {{-- ย้ายไปใต้ body: การ์ดใช้ container query ซึ่งทำให้ position: fixed ข้างในไม่เต็มจอ --}}
        <template x-teleport="body">
            <div class="nvm-pay-ready">@include('user.partials.card-ready-modal', ['readyAlt' => 'รูป QR สำหรับจ่ายเงิน'])</div>
        </template>
    @elseif($uploadedQr)
        <div class="nvm-qr nvm-pay__qr">
            <div class="nvm-qr__box nvm-qr__box--photo"><img src="{{ $uploadedQr }}" alt="QR รับเงินบัญชีบริษัท"></div>
            <p class="nvm-help nvm-gap-t">สแกนแล้วกรอกยอดเงินให้ตรงกับที่แจ้ง</p>
        </div>
    @endif
</div>
</div>

@if($billQr)
    @once
        @push('scripts')
            @foreach(['card-export.js', 'pay-qr.js'] as $payJs)
                <script src="{{ asset('theme-nova/member/'.$payJs) }}?v={{ filemtime(public_path('theme-nova/member/'.$payJs)) }}"></script>
            @endforeach
        @endpush
    @endonce
@endif

@if($qrUrl)
    @once
        @push('scripts')
        <script>
            // QR พร้อมเพย์บัญชีบริษัทตามยอดที่พิมพ์ — หน่วง 400ms กันยิงทุกตัวอักษร · ยอดไม่ถูกต้อง = ซ่อน QR
            document.addEventListener('alpine:init', function () {
                window.Alpine.data('nvmCompanyQr', function (url) {
                    return {
                        qr: null, timer: null, last: null,
                        load(amount) {
                            var a = parseFloat(amount) || 0;
                            clearTimeout(this.timer);
                            if (a < 1) { this.qr = null; this.last = null; return; }
                            var self = this;
                            this.timer = setTimeout(function () {
                                var key = a.toFixed(2);
                                if (key === self.last) return;
                                self.last = key;
                                fetch(url + '?amount=' + encodeURIComponent(key), { headers: { 'Accept': 'application/json' } })
                                    .then(function (r) { return r.ok ? r.json() : null; })
                                    .then(function (j) { if (self.last === key) self.qr = (j && j.success && j.data) ? j.data.qr : null; })
                                    .catch(function () { self.qr = null; });
                            }, 400);
                        },
                    };
                });
            });
        </script>
        @endpush
    @endonce
@endif
