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
    $uploadedQr = $account['qr_image_url'] ?? null;
@endphp

<div class="nvm-field" @if($qrUrl) x-data="nvmCompanyQr(@js($qrUrl))" x-effect="load(amount)" @else x-data @endif>
    <span class="nvm-label">โอนเข้าบัญชีบริษัท</span>
    <dl class="nvm-kv">
        <dt>ธนาคาร</dt><dd>{{ $account['bank_name'] }}@if(! empty($account['branch'])) <small class="nvm-help">สาขา {{ $account['branch'] }}</small>@endif</dd>
        <dt>ชื่อบัญชี</dt><dd>{{ $account['account_name'] }}</dd>
    </dl>
    <div class="nvm-copy nvm-copy--box">
        <code class="nvm-num" aria-label="เลขที่บัญชี">{{ $account['account_number'] }}</code>
        <button type="button" @click="nvmCopy(@js(preg_replace('/\D/', '', $account['account_number'])), 'คัดลอกเลขบัญชีแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกเลขบัญชี</button>
    </div>

    <dl class="nvm-kv nvm-gap-t">
        @if($dynamic)
            <dt class="nvm-kv__total">ยอดที่ต้องโอน</dt>
            <dd class="nvm-num nvm-kv__total" x-text="(parseFloat(amount) > 0) ? '฿' + Number(amount).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'กรอกจำนวนเงินด้านบน'">กรอกจำนวนเงินด้านบน</dd>
        @else
            <dt class="nvm-kv__total">ยอดที่ต้องโอน (ตรงทุกสตางค์)</dt>
            <dd class="nvm-num nvm-kv__total">฿{{ number_format((float) $amount, 2) }}</dd>
        @endif
    </dl>
    @unless($dynamic)
        <div class="nvm-copy nvm-copy--box">
            <code class="nvm-num" aria-label="ยอดที่ต้องโอน">{{ number_format((float) $amount, 2, '.', '') }}</code>
            <button type="button" @click="nvmCopy(@js(number_format((float) $amount, 2, '.', '')), 'คัดลอกยอดแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกยอด</button>
        </div>
    @endunless

    {{-- QR พร้อมเพย์ของบัญชีเดียวกัน (ฝังยอด) · ไม่มีพร้อมเพย์ = ใช้รูป QR ที่แอดมินอัปโหลดไว้ (ถ้ามี) --}}
    @if($qrUrl)
        <div class="nvm-qr" x-show="qr" x-cloak>
            <div class="nvm-qr__box"><img :src="qr" alt="QR พร้อมเพย์บัญชีบริษัท" width="232" height="232"></div>
            <p class="nvm-help nvm-gap-t">สแกนจ่ายด้วยแอปธนาคาร ยอดเงินถูกใส่ไว้ใน QR แล้ว</p>
        </div>
    @elseif($staticQr)
        <div class="nvm-qr">
            <div class="nvm-qr__box"><img src="{{ $staticQr }}" alt="QR พร้อมเพย์บัญชีบริษัท" width="232" height="232"><span class="nvm-qr__tag">฿{{ number_format((float) $amount, 2) }}</span></div>
        </div>
    @elseif($uploadedQr)
        <div class="nvm-qr">
            <div class="nvm-qr__box"><img src="{{ $uploadedQr }}" alt="QR รับเงินบัญชีบริษัท" width="232" height="232" loading="lazy"></div>
            <p class="nvm-help nvm-gap-t">สแกนแล้วกรอกยอดเงินให้ตรงกับที่แจ้ง</p>
        </div>
    @endif
</div>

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
