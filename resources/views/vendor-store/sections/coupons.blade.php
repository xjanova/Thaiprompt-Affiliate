{{--
 | คูปองร้าน (V5) — คูปองสาธารณะของร้านที่ยังใช้ได้ · ลูกค้ากด "คัดลอกโค้ด" แล้วไปใส่ตอนชำระเงิน
 | (ระบบชำระเงินรับคูปองด้วยโค้ด — ไม่มีขั้นตอน "เก็บคูปอง" แยก)
 | ตัวแปร: $coupons (array จาก StorefrontService::couponCard), $template, $isPreview
 --}}
@php
    $vcpCoupons = is_array($coupons ?? null) ? $coupons : [];
    $vcpIcon = fn (string $type) => match ($type) {
        'free_shipping' => 'fa-truck-fast',
        'percentage' => 'fa-percent',
        default => 'fa-tag',
    };
@endphp

@if($vcpCoupons !== [])
    <section class="sf-wrap sf-section" style="padding-top:14px;">
        <div class="sf5-coupon-wrap">
            <div class="sf5-coupons" role="list" data-tour="order.store.coupons"
                 x-data="{ copied: null,
                           async copy(code) {
                               @if($isPreview ?? false) return; @endif
                               try { await navigator.clipboard.writeText(code); }
                               catch (e) { const t = document.createElement('textarea'); t.value = code; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
                               this.copied = code; window.tpShop?.notify?.('คัดลอกโค้ด ' + code + ' แล้ว ใช้ได้ตอนชำระเงิน');
                               setTimeout(() => { if (this.copied === code) this.copied = null; }, 2500);
                           } }">
                <div class="sf5-coupon-lead">
                    <img class="sf5-coupon-lead-ic" src="{{ \App\Support\Shop\CategoryIcons::section('coupons', $template['key'] ?? null) }}" alt="" width="56" height="56" loading="lazy" decoding="async">
                    <div>
                        <div style="font-weight:800; font-size:16px; color:var(--ink);">คูปองร้าน</div>
                        <div style="font-size:12px; color:var(--ink2);">กดคัดลอกโค้ด แล้วใช้ตอนชำระเงิน</div>
                    </div>
                </div>
                @foreach($vcpCoupons as $coupon)
                    <div class="sf5-coupon" role="listitem">
                        <span class="sf5-coupon-ic"><i class="fas {{ $vcpIcon($coupon['type'] ?? '') }}"></i></span>
                        <div style="min-width:0;">
                            <div class="sf5-coupon-t">{{ $coupon['title'] }}</div>
                            <div class="sf5-coupon-c">{{ $coupon['condition'] }}</div>
                            <div class="sf5-coupon-code">โค้ด {{ $coupon['code'] }}</div>
                        </div>
                        <button type="button" class="sf5-coupon-btn" @click="copy(@js($coupon['code']))"
                                x-text="copied === @js($coupon['code']) ? 'คัดลอกแล้ว ✓' : 'คัดลอกโค้ด'">คัดลอกโค้ด</button>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@elseif($isPreview ?? false)
    <section class="sf-wrap sf-section" style="padding-top:14px;"><div class="sf-empty-hint"><i class="fas fa-ticket"></i> ยังไม่มีคูปองสาธารณะที่ใช้ได้ — สร้างคูปองได้ที่เมนู "คูปอง" ของผู้ขาย (ลูกค้าจะไม่เห็นส่วนนี้จนกว่าจะมีคูปอง)</div></section>
@endif
