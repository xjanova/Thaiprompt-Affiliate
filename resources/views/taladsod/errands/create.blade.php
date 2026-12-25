{{--
 | ฝากไรเดอร์ซื้อจากสาขาแบรนด์ (taladsod.errands.create) — ธีม V4
 | Controller: FreshMarket\BrandErrandController@create
 | ตัวแปร: $branch (ShopBrandBranch + brand), $balance, $maxBudget, $detourFreeKm, $approveMinutes
 --}}
@extends('layouts.frontend-v4')

@php
    $brand = $branch->brand;
    $branchName = trim($brand->name.' '.($branch->label ?: ($branch->landmark ?: $branch->district)));
    $cfg = [
        'quoteUrl' => route('taladsod.errands.quote', $branch),
        'storeUrl' => route('taladsod.errands.store'),
        'balance' => $balance,
        'maxBudget' => $maxBudget,
        'menu' => $brand->menu_items ?? [],
    ];
@endphp

@section('title', 'ฝากซื้อ '.$branchName)
@section('meta')
    <meta name="robots" content="noindex">
@endsection

@section('content')
<x-theme-v4.shop-kit />
@include('taladsod.partials.kit')
<x-theme-v4.leaflet />
<x-theme-v4.public-header active="taladsod" :search="false" />

<main class="ts-scope" style="flex:1; padding-bottom:96px;" x-data="tsErrandForm({{ \Illuminate\Support\Js::from($cfg) }})" x-on:ts-pin.window="setPin($event.detail)">
    <div class="sf-wrap">
        @include('taladsod.partials.nav', ['active' => 'brands'])

        <form class="ts-stack" style="padding-top:8px;" x-on:submit.prevent="submit()">
            <div>
                <a href="{{ route('taladsod.brands.show', $brand->slug) }}" class="ts-link ts-small"><i class="fas fa-arrow-left" aria-hidden="true"></i> เลือกสาขาอื่น</a>
                <h1 class="ts-h1" style="margin-top:6px;">ฝากไรเดอร์ซื้อ</h1>
                <div class="ts-row" style="gap:10px; margin-top:6px;">
                    <i class="fas {{ $brand->icon }}" aria-hidden="true"></i>
                    <b>{{ $branchName }}</b>
                    <span class="ts-muted ts-small">{{ implode(' · ', array_filter([$branch->district, $branch->province])) }}</span>
                </div>
                <p class="ts-help" style="margin-top:6px;">ไรเดอร์ไปซื้อที่ร้านแทนคุณ แล้วนำมาส่ง</p>
            </div>

            <x-theme-v4.separate-order-note current="errand" />

            <div class="sf-2col">
                <div class="sf-stack">
                    <section class="tp-card ts-stack" aria-labelledby="er-items">
                        <h2 id="er-items" class="ts-h2">1. อยากได้อะไรบ้าง</h2>
                        @if($brand->menu_items)
                            <div data-tour="market.errand-new.menu">
                                <p class="ts-label" id="er-menu">เมนูหลัก กดเพื่อเพิ่ม</p>
                                <div class="ts-row" style="gap:8px;" role="group" aria-labelledby="er-menu">
                                    <template x-for="m in cfg.menu" :key="m.name">
                                        <button type="button" class="tp-btn tp-btn-sm" style="min-height:44px;" :aria-pressed="picked(m.name) > 0" :disabled="full() && !picked(m.name)" x-on:click="pick(m)">
                                            <span x-text="m.name"></span>
                                            <span class="ts-muted ts-small" x-show="m.price">~฿<span x-text="money(m.price)"></span></span>
                                            <template x-if="picked(m.name) > 0"><span class="ts-pill ts-tone-ok" x-text="'×' + picked(m.name)"></span></template>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        @endif
                        @if($brand->official_url)
                            <p class="ts-help">
                                ราคาและโปรโมชันต่างกันแต่ละสาขา
                                <a class="ts-link" href="{{ $brand->official_url }}" target="_blank" rel="noopener noreferrer">ดูโปรวันนี้ที่เว็บ {{ $brand->name }} <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                                อยากได้โปรไหน พิมพ์ชื่อโปรลงในช่องด้านล่าง
                            </p>
                        @endif
                        <template x-for="(item, i) in items" :key="item.key">
                            <div data-tour="market.errand-new.item" class="ts-stack" style="gap:8px;">
                                <div class="ts-row" style="flex-wrap:nowrap; gap:8px;">
                                    <input type="text" class="tp-input" style="flex:1; min-width:0;" maxlength="120" x-model="item.name" :aria-label="'ชื่อสินค้ารายการที่ ' + (i + 1)" placeholder="ชื่อสินค้า เช่น ไก่ทอด 1 ชิ้น">
                                    <input type="number" class="tp-input" style="width:72px;" min="1" max="50" x-model.number="item.qty" :aria-label="'จำนวนรายการที่ ' + (i + 1)">
                                    <button type="button" class="tp-btn tp-btn-sm" x-show="items.length > 1 || item.name" x-on:click="remove(i)" :aria-label="'ลบรายการที่ ' + (i + 1)"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </div>
                                <input type="text" class="tp-input" maxlength="120" x-model="item.note" :aria-label="'หมายเหตุรายการที่ ' + (i + 1)" placeholder="หมายเหตุ เช่น ไม่เผ็ด (ไม่บังคับ)">
                            </div>
                        </template>
                        <p class="ts-help">{{ \App\Support\ErrandItemRules::NOTICE }}</p>
                        <button type="button" class="tp-btn tp-btn-sm" style="align-self:flex-start;" x-show="items.length < 15" x-on:click="add()"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มรายการ</button>

                        <p class="ts-small" x-show="estimate() > 0" x-cloak>เมนูที่เลือกรวมประมาณ <b>฿<span x-text="money(estimate())"></span></b> ยังไม่รวมค่าหิ้วและรายการที่ไม่มีราคา</p>
                        <div data-tour="market.errand-new.budget">
                            <label class="ts-label" for="er-budget">งบสูงสุด (ค่าสินค้า + ค่าหิ้ว) <span class="req">*</span></label>
                            <div class="ts-input-group">
                                <input id="er-budget" type="number" inputmode="decimal" class="tp-input" min="1" max="{{ (int) $maxBudget }}" step="1" x-model.number="budget" placeholder="เช่น 300">
                                <span class="suffix">บาท</span>
                            </div>
                            <p class="ts-help">ไรเดอร์แจ้งราคาหน้าร้านกับค่าหิ้วแยกกัน รวมแล้วไม่เกินงบนี้ คุณกดยืนยันก่อนเสมอ เงินที่เหลือคืนเข้ากระเป๋า</p>
                        </div>
                    </section>

                    <section class="tp-card ts-stack" aria-labelledby="er-drop">
                        <h2 id="er-drop" class="ts-h2">2. ส่งที่ไหน</h2>
                        <div data-tour="market.errand-new.pin" x-data="tsPinMap({ id: 'errand', kind: 'home', defaultZoom: 14, defaultLat: {{ \Illuminate\Support\Js::from($branch->latitude) }}, defaultLng: {{ \Illuminate\Support\Js::from($branch->longitude) }} })">
                            <div class="ts-row" style="justify-content:space-between; margin-bottom:8px;">
                                <span class="ts-label" style="margin:0;">ปักหมุดจุดส่ง <span class="req">*</span></span>
                                <button type="button" class="ts-btn3d sm ts-tone-info" x-on:click="locate()" :disabled="locating">
                                    <i class="fas" :class="locating ? 'fa-circle-notch ts-spin' : 'fa-location-crosshairs'" aria-hidden="true"></i> ใช้ตำแหน่งปัจจุบัน
                                </button>
                            </div>
                            <div class="ts-map sm" x-ref="map" aria-label="แผนที่ปักหมุดจุดส่ง"></div>
                            <p class="ts-err" x-show="error" x-text="error" x-cloak></p>
                        </div>
                        <div data-tour="market.errand-new.address">
                            <label class="ts-label" for="er-address">ที่อยู่จัดส่ง <span class="req">*</span></label>
                            <textarea id="er-address" class="tp-input" rows="2" maxlength="500" x-model="address" placeholder="บ้านเลขที่ ซอย ถนน จุดสังเกต"></textarea>
                        </div>
                        <div>
                            <label class="ts-label" for="er-note">โน้ตถึงไรเดอร์ (ไม่บังคับ)</label>
                            <input id="er-note" type="text" class="tp-input" maxlength="500" x-model="note" placeholder="เช่น โทรก่อนถึง">
                        </div>
                    </section>
                </div>

                <aside data-tour="market.errand-new.summary" class="tp-card ts-stack" aria-labelledby="er-sum">
                    <h2 id="er-sum" class="ts-h2">3. สรุปยอด</h2>
                    <button data-tour="market.errand-new.quote" type="button" class="ts-btn3d soft" x-on:click="getQuote()" :disabled="quoting || lat === null">
                        <i class="fas" :class="quoting ? 'fa-circle-notch ts-spin' : 'fa-calculator'" aria-hidden="true"></i> <span x-text="quote ? 'คิดค่าส่งใหม่' : 'คิดค่าส่ง'"></span>
                    </button>
                    <p class="ts-help" x-show="lat === null">ปักหมุดจุดส่งก่อน แล้วกดคิดค่าส่ง</p>

                    <div x-show="quote" x-cloak>
                        <div class="ts-kv"><span>ค่าวิ่งจากไรเดอร์ถึงคุณ</span><b>฿<span x-text="money(quote?.trip_fee)"></span></b></div>
                        <div class="ts-kv"><span>ค่าอ้อมไปร้าน (ฟรี {{ rtrim(rtrim(number_format($detourFreeKm, 1), '0'), '.') }} กม.แรก)</span><b>฿<span x-text="money(quote?.detour_fee)"></span></b></div>
                        <div class="ts-kv" x-show="quote && quote.delivery_fee > quote.trip_fee + quote.detour_fee"><span>ส่วนเพิ่มให้ถึงค่าส่งขั้นต่ำ</span><b>฿<span x-text="money((quote?.delivery_fee || 0) - (quote?.trip_fee || 0) - (quote?.detour_fee || 0))"></span></b></div>
                        <div class="ts-kv"><span>งบค่าสินค้า + ค่าหิ้ว (พักไว้)</span><b>฿<span x-text="money(budget)"></span></b></div>
                        <div style="margin:8px 0;">
                            <label class="ts-label" for="er-tip">ทิปไรเดอร์ <span x-show="quote?.min_tip > 0">(อย่างน้อย ฿<span x-text="money(quote?.min_tip)"></span> เพราะอยู่นอกพื้นที่ปกติ)</span></label>
                            <input id="er-tip" type="number" inputmode="decimal" class="tp-input" min="0" max="2000" x-model.number="tip">
                        </div>
                        <div class="ts-kv" style="font-size:16px;"><strong>จ่ายจากกระเป๋าตอนนี้</strong><strong>฿<span x-text="money(total())"></span></strong></div>
                        <p class="ts-help">ยอดในกระเป๋า ฿{{ number_format($balance, 2) }} · ราคาค่าส่งนี้ใช้ได้ 5 นาที</p>
                        <p class="ts-err" x-show="total() > cfg.balance">ยอดเงินไม่พอ <a class="ts-link" href="{{ url('/user/wallet') }}">เติมเงิน</a></p>
                    </div>

                    <p class="ts-err" role="alert" x-show="error" x-text="error" x-cloak></p>
                    @include('taladsod.partials.brand-notice', ['short' => true])
                    <button data-tour="market.errand-new.submit" type="submit" class="ts-btn3d ts-tone-gold" :disabled="!quote || sending">
                        <i class="fas" :class="sending ? 'fa-circle-notch ts-spin' : 'fa-check'" aria-hidden="true"></i> จ่ายและเรียกไรเดอร์
                    </button>
                    <ul class="ts-help" style="padding-left:18px; list-style:disc;">
                        <li>ไม่มีไรเดอร์รับงาน คืนเงินเต็มจำนวน</li>
                        <li>ไม่ยืนยันราคาภายใน {{ $approveMinutes }} นาที ระบบยกเลิกให้</li>
                        <li>ยกเลิกหลังไรเดอร์เดินทางไปแล้ว หรือไรเดอร์ถึงร้านแล้วซื้อไม่ได้ อาจหักค่าเสียเวลาให้ไรเดอร์บางส่วนจากค่าส่ง</li>
                    </ul>
                </aside>
            </div>
        </form>
    </div>
</main>
<x-theme-v4.public-footer />
@endsection

@push('scripts')
<script>
    window.tsErrandForm = function (cfg) {
        let key = 1;
        return {
            cfg: cfg, items: [{ key: 0, name: '', qty: 1, note: '' }], budget: null, tip: 0, address: '', note: '',
            lat: null, lng: null, quote: null, quoting: false, sending: false, error: '',

            money(n) { return window.ts.money(n); },
            add() { this.items.push({ key: key++, name: '', qty: 1, note: '' }); },
            full() { return this.items.length >= 15 && this.items.every((i) => i.name.trim()); },
            picked(name) { return this.items.filter((i) => i.name.trim() === name).reduce((n, i) => n + (Number(i.qty) || 0), 0); },
            pick(m) {
                const same = this.items.find((i) => i.name.trim() === m.name);
                if (same) { same.qty = Math.min(50, (Number(same.qty) || 0) + 1); return; }
                const blank = this.items.find((i) => !i.name.trim());
                if (blank) { blank.name = m.name; blank.qty = 1; return; }
                if (this.items.length < 15) { this.items.push({ key: key++, name: m.name, qty: 1, note: '' }); }
            },
            remove(i) {
                this.items.splice(i, 1);
                if (!this.items.length) { this.add(); }
            },
            estimate() { return cfg.menu.reduce((sum, m) => sum + (Number(m.price) || 0) * this.picked(m.name), 0); },
            total() { return (Number(this.budget) || 0) + (this.quote ? this.quote.delivery_fee : 0) + (Number(this.tip) || 0); },

            setPin(d) {
                if (!d || d.id !== 'errand') { return; }
                this.lat = d.lat;
                this.lng = d.lng;
                this.quote = null; // ย้ายหมุด = ราคาเดิมใช้ไม่ได้
            },

            async getQuote() {
                if (this.quoting || this.lat === null) { return; }
                const lat = this.lat, lng = this.lng;
                this.quoting = true;
                this.error = '';
                const r = await window.ts.post(cfg.quoteUrl, { lat: lat, lng: lng });
                this.quoting = false;
                if (lat !== this.lat || lng !== this.lng) { return; }
                this.quote = r.ok ? r.data : null;
                if (!r.ok) { this.error = r.message; return; }
                this.tip = Math.max(Number(this.tip) || 0, this.quote.min_tip);
            },

            async submit() {
                if (this.sending || !this.quote) { return; }
                this.error = '';
                if (this.items.some((i) => !i.name.trim())) { this.error = 'กรุณาใส่ชื่อสินค้าให้ครบทุกรายการ'; return; }
                if (!(this.budget >= 1 && this.budget <= cfg.maxBudget)) { this.error = 'งบต้องอยู่ระหว่าง 1 ถึง ' + this.money(cfg.maxBudget) + ' บาท'; return; }
                if (this.address.trim().length < 5) { this.error = 'กรุณาใส่ที่อยู่ให้ไรเดอร์หาเจอ'; return; }
                this.sending = true;
                const r = await window.ts.post(cfg.storeUrl, {
                    quote_ref: this.quote.quote_ref, budget: this.budget, tip: Number(this.tip) || 0, address: this.address, note: this.note,
                    items: this.items.map((i) => ({ name: i.name, qty: i.qty, note: i.note }))
                });
                if (r.ok) { window.location.href = r.data.url; return; }
                this.sending = false;
                this.error = r.message;
                if (r.code === 'QUOTE_EXPIRED' || r.code === 'DISPATCH_FAILED') { this.quote = null; }
            }
        };
    };
</script>
@endpush
