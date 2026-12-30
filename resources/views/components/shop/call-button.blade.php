@props(['shop', 'btn' => 'tp-btn', 'icon' => 'fas fa-phone'])
{{--
 | 📞 ปุ่ม "โทรหาร้าน" (2026-12-30) — ลูกค้าโทรสอบถามผ่านระบบได้ตอนร้านเปิด โดยยังไม่ต้องสั่งซื้อ
 |
 | ใช้: <x-shop.call-button :shop="$seller|$store" btn="ts-btn3d soft" />
 | สถานะจาก ShopInquiryCallService::status — ร้านไม่มีบริการโทร (ร้านตัวเอง/ร้านลิงก์/ปิดระบบ) = ไม่แสดงอะไรเลย
 | โทรไม่ได้ตอนนี้ = ปุ่มจาง + เหตุผล แตะแล้วเช็คใหม่ · เซิร์ฟเวอร์ตรวจซ้ำทุกครั้งที่โทร ไม่เชื่อปุ่ม
 | ยังไม่ล็อกอิน = พาไปล็อกอินแล้วกลับมาหน้าร้านเดิม · ไม่แสดงเบอร์โทรของร้าน
 --}}
@php
    $scbStatus = null;
    try {
        $scbStatus = app(\App\Services\OrderChat\ShopInquiryCallService::class)->status($shop, auth()->user());
    } catch (\Throwable $e) {
        report($e); // ระบบโทรขัดข้อง = ไม่แสดงปุ่ม (หน้าร้านต้องเปิดได้เสมอ)
    }
@endphp
@if($scbStatus && $scbStatus['available'])
@php
    $scbBase = url('/order-chat/shop-calls/'.$scbStatus['shop']['type'].'/'.$scbStatus['shop']['id']);
    $scbCfg = [
        'base' => $scbBase,
        'callsBase' => url('/order-chat/calls'),
        'loginUrl' => auth()->check() ? null : $scbBase.'/continue',
        'canCall' => $scbStatus['can_call'],
        'reason' => $scbStatus['reason'],
    ];
@endphp
<div x-data="shopCallButton(@js($scbCfg))" data-tour="shop-call.button" {{ $attributes->merge(['style' => 'display:inline-flex; flex-direction:column; align-items:flex-start; gap:6px; max-width:280px;']) }}>
    <button type="button" class="{{ $btn }}" x-on:click="tap()" :disabled="busy || callBusy || !!call" :style="canCall ? '' : 'opacity:.6'">
        <i class="{{ $icon }}" aria-hidden="true"></i>
        <span x-text="callBusy ? 'กำลังโทร…' : (busy ? 'กำลังเช็ค…' : 'โทรหาร้าน')">โทรหาร้าน</span>
    </button>
    <span x-show="error || !canCall" @if($scbStatus['can_call']) x-cloak @endif role="status" style="font-size:12.5px; line-height:1.45;" x-text="error || reason">{{ $scbStatus['reason'] }}</span>

    <template x-teleport="body">
        <div>@include('order-chat._call-screens', ['callNoun' => 'สอบถาม', 'callIncoming' => false])</div>
    </template>
</div>

@once
@push('scripts')
@include('order-chat._rtc-script')
@include('order-chat._call-script')
<script>
window.shopCallButton = function (cfg) {
    return Object.assign(window.orderCallMixin({
        callsBase: cfg.callsBase,
        iceUrl: function () { return cfg.base + '/ice-servers'; },
        stopOnIceError: true,
    }), {
        canCall: cfg.canCall,
        reason: cfg.reason,
        busy: false,

        init: function () {
            this.watchPageLeave();
        },

        /** โทรได้ = โทรเลย · โทรไม่ได้ = ถามเซิร์ฟเวอร์ใหม่ (ร้านอาจเพิ่งเปิด) แล้วบอกเหตุผลล่าสุด */
        tap: function () {
            var self = this;
            if (cfg.loginUrl && this.canCall) {
                window.location.href = cfg.loginUrl;
                return;
            }
            if (!this.rtcOk) {
                this.error = 'เบราว์เซอร์นี้โทรไม่ได้ เปิดด้วย Chrome หรือ Safari รุ่นใหม่ หรือใช้แอปไทยพร้อม';
                return;
            }
            if (cfg.loginUrl) {
                window.location.reload();
                return;
            }
            if (!this.canCall) {
                this.refresh();
                return;
            }
            this.placeCall(cfg.base + '/calls').then(function (ok) {
                if (!ok) {
                    self.refresh();
                }
            });
        },

        refresh: function () {
            var self = this;
            this.busy = true;
            return window.orderCallApi('GET', cfg.base).then(function (r) {
                self.busy = false;
                if (!r.ok || !r.data) {
                    self.error = self.error || r.message;
                    return;
                }
                self.canCall = !!r.data.can_call;
                self.reason = r.data.reason;
                if (!self.canCall) {
                    self.error = '';
                }
            });
        },
    });
};
</script>
@endpush
@endonce
@endif
