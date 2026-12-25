{{--
 | ร้านใกล้คุณ (taladsod.brands.show) — ธีม V4 (frontend-v4)
 | Controller: FreshMarket\BrandShopController@show
 | ตัวแปร: $brands (ShopBrand[]), $brand (ShopBrand), $provinces (จังหวัด => จำนวนสาขา)
 | ⚠️ แสดงตำแหน่งเท่านั้น: ห้ามใส่โลโก้/รูป/ตัวอักษรเลียนโลโก้ของแบรนด์ (ใช้ไอคอนหมวด + ชื่อเป็นตัวหนังสือธรรมดา) และต้องคงเครดิต OpenStreetMap + ข้อความไม่ใช่พันธมิตรใกล้ปุ่มสั่ง
 --}}
@extends('layouts.frontend-v4')

@section('title', 'สาขา '.$brand->name.' ใกล้คุณ · ตลาดสดไทยพร้อม')
@section('meta_description', 'ดูตำแหน่งสาขา '.$brand->name.' ใกล้บ้านบนแผนที่ เรียงตามระยะทาง พร้อมปุ่มนำทาง')

@php
    $brandCfg = ['url' => route('taladsod.brands.branches', $brand->slug), 'orderUrl' => route('taladsod.errands.create', ['branch' => '0000'])];
@endphp

@section('content')
<x-theme-v4.shop-kit />
@include('taladsod.partials.kit')
<x-theme-v4.leaflet />
<x-theme-v4.public-header active="taladsod" :search="false" />

<main class="ts-scope" style="flex:1; padding-bottom:44px;" x-data="tsBrandBranches({{ \Illuminate\Support\Js::from($brandCfg) }})">
    <div class="sf-wrap">
        @include('taladsod.partials.nav', ['active' => 'brands'])

        <section class="ts-stack" style="padding-top:8px;">
            <div>
                <div class="sf-kicker">{{ $brand->category }}</div>
                <h1 class="ts-h1">สาขา {{ $brand->name }} ใกล้คุณ</h1>
            </div>

            <nav data-tour="market.brand.brands" class="ts-row" aria-label="เลือกแบรนด์">
                @foreach($brands as $b)
                    <a href="{{ route('taladsod.brands.show', $b->slug) }}" class="sf-chip {{ $b->is($brand) ? 'is-on' : '' }}" @if($b->is($brand)) aria-current="page" @endif>
                        <i class="fas {{ $b->icon }}" aria-hidden="true"></i> {{ $b->name }}
                    </a>
                @endforeach
            </nav>

            @if($errandEnabled)
            <div data-tour="market.brand.status" class="tp-card ts-row" style="padding:14px 16px;" role="note">
                <span class="ts-pill ts-tone-ok"><i class="fas fa-motorcycle" aria-hidden="true"></i> ฝากซื้อได้</span>
                <span class="ts-small" style="flex:1; min-width:220px;">ไรเดอร์ไปซื้อที่ร้านแทนคุณ แล้วนำมาส่ง เงินพักไว้กับระบบจนของถึงมือ</span>
                <a href="{{ route('taladsod.errands.index') }}" class="ts-link ts-small">รายการฝากซื้อของฉัน <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </div>
            @else
            <div data-tour="market.brand.status" class="tp-card ts-row" style="padding:14px 16px;" role="note">
                <span class="ts-pill ts-tone-warn"><i class="fas fa-clock" aria-hidden="true"></i> เร็ว ๆ นี้</span>
                <span class="ts-small" style="flex:1; min-width:220px;">บริการให้ไรเดอร์ซื้อจาก {{ $brand->name }} แล้วส่งถึงบ้านกำลังเตรียมเปิด ตอนนี้ดูตำแหน่งสาขาได้ แต่ยังสั่งผ่านเราไม่ได้</span>
                <a href="{{ route('taladsod.search') }}" class="ts-link ts-small">ดูร้านที่สั่งได้ตอนนี้ <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </div>
            @endif
            @include('taladsod.partials.brand-notice')

            <div class="tp-card ts-stack" style="padding:14px;">
                <div data-tour="market.brand.search" class="ts-row">
                    <button type="button" class="ts-btn3d ts-tone-gold" x-on:click="locate()" :disabled="busy">
                        <i class="fas" :class="busy ? 'fa-circle-notch ts-spin' : 'fa-location-crosshairs'" aria-hidden="true"></i> ใช้ตำแหน่งของฉัน
                    </button>
                    <label class="ts-muted ts-small" for="ts-brand-province">หรือเลือกจังหวัด</label>
                    <select id="ts-brand-province" class="tp-input" style="width:auto; max-width:100%;" x-model="province" x-on:change="byProvince()">
                        <option value="">— จังหวัด —</option>
                        @foreach($provinces as $name => $total)
                            <option value="{{ $name }}">{{ $name }} ({{ number_format($total) }})</option>
                        @endforeach
                    </select>
                </div>
                <p class="ts-help">ตำแหน่งของคุณใช้ค้นหาเท่านั้น ไม่ถูกบันทึก</p>
                <p class="ts-err" role="alert" x-show="error" x-text="error" x-cloak></p>

                <div class="ts-grid" style="--ts-min:320px; align-items:start;" x-show="loaded" x-cloak>
                    <div data-tour="market.brand.map" class="ts-map lg" x-ref="map" aria-label="แผนที่สาขา {{ $brand->name }}"></div>
                    <div class="ts-stack" style="gap:10px; max-height:480px; overflow-y:auto; padding:2px;">
                        <b aria-live="polite" x-text="branches.length ? ('พบ ' + branches.length + ' สาขา') : 'ไม่พบสาขาในบริเวณนี้'"></b>
                        <template x-for="b in branches" :key="b.id">
                            <div data-tour="market.brand.branch" class="ts-shop">
                                <span class="ts-avatar" aria-hidden="true"><i class="fas {{ $brand->icon }}"></i></span>
                                <div class="ts-stack" style="flex:1; gap:6px;">
                                    <b x-text="b.name"></b>
                                    <span class="ts-muted ts-small" x-text="b.area"></span>
                                    <span class="ts-row" style="gap:6px;">
                                        <span class="ts-pill ts-tone-info" x-show="b.distance_km !== null"><i class="fas fa-location-dot" aria-hidden="true"></i> <span x-text="window.ts.distance(b.distance_km)"></span></span>
                                        <span class="ts-pill ts-tone-muted" x-show="b.hours" x-text="b.hours"></span>
                                    </span>
                                    <span class="ts-row">
                                        @if($errandEnabled)
                                            <a class="tp-btn tp-btn-sm tp-btn-primary" :href="cfg.orderUrl.replace('0000', b.id)"><i class="fas fa-bag-shopping" aria-hidden="true"></i> ฝากไรเดอร์ซื้อ</a>
                                        @endif
                                        <button type="button" class="tp-btn tp-btn-sm" x-on:click="focusOn(b)"><i class="fas fa-map-pin" aria-hidden="true"></i> ดูบนแผนที่</button>
                                        <a class="tp-btn tp-btn-sm" target="_blank" rel="noopener" :href="'https://www.google.com/maps/dir/?api=1&destination=' + b.lat + ',' + b.lng"><i class="fas fa-route" aria-hidden="true"></i> นำทาง</a>
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <p class="ts-help">
                ข้อมูลสาขา <a class="ts-link" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap contributors</a> (ODbL) อาจไม่ครบทุกสาขาหรือไม่เป็นปัจจุบัน ระยะทางวัดเป็นเส้นตรง กรุณาตรวจสอบกับสาขาก่อนเดินทาง
            </p>
        </section>
    </div>
</main>
<x-theme-v4.public-footer />
@endsection

@push('scripts')
<script>
    window.tsBrandBranches = function (cfg) {
        // วัตถุ Leaflet เก็บนอก state ของ Alpine (ไม่ให้ถูกห่อเป็น reactive proxy)
        let map = null, layer = null, seq = 0;
        const markers = {};

        return {
            cfg: cfg, busy: false, loaded: false, error: '', province: '', me: null, branches: [],

            async init() {
                // เคยอนุญาตตำแหน่งแล้ว → ค้นหาให้เลยโดยไม่ต้องกด
                if (await window.ts.geoGranted()) { this.locate(); }
            },

            async locate() {
                const mine = ++seq;
                this.busy = true;
                this.error = '';
                try {
                    const p = await window.ts.geo();
                    if (mine !== seq) { return; }
                    this.province = '';
                    this.me = p;
                    await this.load({ lat: p.lat, lng: p.lng }, mine);
                } catch (e) {
                    if (mine === seq) { this.error = ((e && e.message) || 'หาตำแหน่งไม่ได้') + ' หรือเลือกจังหวัดแทน'; }
                } finally {
                    if (mine === seq) { this.busy = false; }
                }
            },

            async byProvince() {
                if (!this.province) { return; }
                const mine = ++seq;
                this.busy = true;
                this.error = '';
                this.me = null;
                await this.load({ province: this.province }, mine);
                if (mine === seq) { this.busy = false; }
            },

            /** ผลของคำขอเก่าที่มาช้ากว่าถูกทิ้ง (mine !== seq) */
            async load(params, mine) {
                const r = await window.ts.get(cfg.url, params);
                if (mine !== seq) { return; }
                if (!r.ok) { this.error = r.message; return; }
                this.branches = (r.data && r.data.branches) || [];
                this.loaded = true;
                this.$nextTick(() => this.draw());
            },

            draw() {
                if (!window.tpMap || !window.tpMap.ready()) { return; }
                const first = this.me || this.branches[0];
                if (!first) { if (layer) { layer.clearLayers(); } return; }
                if (!map) {
                    map = window.tpMap.create(this.$refs.map, first.lat, first.lng, 13);
                    layer = window.L.layerGroup().addTo(map);
                }
                map.invalidateSize();
                layer.clearLayers();
                Object.keys(markers).forEach((k) => delete markers[k]);

                const bounds = [];
                if (this.me) {
                    layer.addLayer(window.L.marker([this.me.lat, this.me.lng], { icon: window.tpMap.icon('home') }));
                    bounds.push([this.me.lat, this.me.lng]);
                }
                this.branches.forEach((b, i) => {
                    // ชื่อมาจากแผนที่สาธารณะ → ใส่ด้วย textContent เท่านั้น
                    const box = document.createElement('b');
                    box.textContent = b.name;
                    markers[b.id] = window.L.marker([b.lat, b.lng], { icon: window.tpMap.icon('shop') }).bindPopup(box);
                    layer.addLayer(markers[b.id]);
                    // มีตำแหน่งผู้ใช้ → ซูมให้เห็น 5 สาขาใกล้สุด ไม่ใช่ทั้ง 30
                    if (!this.me || i < 5) { bounds.push([b.lat, b.lng]); }
                });
                map.fitBounds(bounds, { padding: [36, 36], maxZoom: 16 });
            },

            focusOn(b) {
                if (!map || !markers[b.id]) { return; }
                map.setView([b.lat, b.lng], 16);
                markers[b.id].openPopup();
                this.$refs.map.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        };
    };
</script>
@endpush
