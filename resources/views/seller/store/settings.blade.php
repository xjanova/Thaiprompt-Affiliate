@extends('layouts.seller-v4')

@section('title', 'ตั้งค่าร้านค้า - ' . ($store->store_name ?? 'ร้านค้าของคุณ'))

@push('styles')
    @include('seller.partials.v4-styles')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <style>
        .ss-banner { position:relative; height:220px; overflow:hidden; border-radius:18px; box-shadow:var(--inset); background:var(--surf); cursor:grab; touch-action:none; user-select:none; }
        .ss-banner.dragging { cursor:grabbing; }
        .ss-banner img { position:absolute; top:0; left:0; width:100%; height:auto; pointer-events:none; -webkit-user-drag:none; }
        .ss-map { height:300px; border-radius:18px; overflow:hidden; box-shadow:var(--inset); background:var(--surf); position:relative; z-index:0; }
        .ss-anchor { scroll-margin-top:90px; }
    </style>
@endpush

@php
    use App\Support\Seller\SellerUi;

    $primaryColor = SellerUi::colorOr(old('primary_color', $store->primary_color), SellerUi::STORE_PRIMARY_DEFAULT);
    $secondaryColor = SellerUi::colorOr(old('secondary_color', $store->secondary_color), SellerUi::STORE_SECONDARY_DEFAULT);
    $riderEnabled = (bool) old('rider_delivery_enabled', $store->rider_delivery_enabled);
    $vatRegistered = (bool) $store->vat_registered;
    $mapConfig = [
        'lat' => is_numeric(old('pickup_latitude', $store->pickup_latitude)) ? (float) old('pickup_latitude', $store->pickup_latitude) : null,
        'lng' => is_numeric(old('pickup_longitude', $store->pickup_longitude)) ? (float) old('pickup_longitude', $store->pickup_longitude) : null,
        'enabled' => $riderEnabled,
    ];
    $bannerY = (int) old('banner_position_y', $store->banner_position_y ?? 0);
    $sections = [
        ['opening', '🕘 เปิด-ปิดร้าน'], ['basic', '🏪 ข้อมูลร้าน'], ['contact', '📞 ติดต่อ'], ['business', '🏢 ธุรกิจ'], ['tax', '🧾 ภาษี'],
        ['sales', '💳 การขาย'], ['rider', '📦 ส่งของด่วน'], ['social', '📱 โซเชียล'],
    ];
@endphp

@section('content')
<div class="sv4-page">

    <x-seller-v4.header title="ตั้งค่าร้านค้า" subtitle="ข้อมูลร้าน การขาย การจัดส่ง และภาษี" icon="⚙️" :back="route('seller.settings')">
        <a href="{{ route('seller.store.layout.index') }}" class="tp-btn tp-btn-sm" data-tour="shop.store.layout-link">🎨 ปรับแต่งหน้าร้าน</a>
        @if($store->store_url ?? null)
            <a href="{{ $store->store_url }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm">🌐 ดูหน้าร้าน</a>
        @endif
    </x-seller-v4.header>

    <x-seller-v4.errors />

    <nav class="sv4-tabs" aria-label="ไปยังหัวข้อ" data-tour="shop.store.tabs">
        @foreach($sections as [$anchor, $label])
            <a href="#{{ $anchor }}" class="sv4-tab">{{ $label }}</a>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('seller.store.update') }}" enctype="multipart/form-data"
          x-data="{ busy: false }" @submit="busy = true" style="display:flex; flex-direction:column; gap:18px;">
        @csrf
        @method('PUT')

        {{-- ── เปิด/พักร้าน + เวลาเปิด-ปิด (กติกาเดียวกับแอป) ───────── --}}
        @php
            $acceptingOrders = (bool) old('accepting_orders', $store->accepting_orders ?? true);
        @endphp
        <section id="opening" class="tp-card ss-anchor" style="padding:20px;" x-data="{ on: @js($acceptingOrders) }" data-tour="shop.store.opening">
            <div class="sv4-row" style="flex-wrap:wrap;">
                <div>
                    <div class="sv4-h2">🕘 รับออเดอร์</div>
                    <div class="sv4-sub">ปิดสวิตช์เมื่อหยุดขายชั่วคราว ลูกค้าจะสั่งซื้อไม่ได้จนกว่าจะเปิดอีกครั้ง</div>
                </div>
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                    <span style="font-size:12.5px; font-weight:700;" x-text="on ? 'เปิดรับออเดอร์' : 'พักร้านอยู่'">{{ $acceptingOrders ? 'เปิดรับออเดอร์' : 'พักร้านอยู่' }}</span>
                    <input type="hidden" name="accepting_orders" value="0">
                    <span class="sv4-switch"><input type="checkbox" name="accepting_orders" value="1" x-model="on" @checked($acceptingOrders)><span></span></span>
                </label>
                @error('accepting_orders')<div class="sv4-err" style="flex-basis:100%;">{{ $message }}</div>@enderror
            </div>
            <div style="margin-top:14px;" x-show="! on" @if($acceptingOrders) x-cloak @endif>
                <label for="closed_message" class="sv4-label">ข้อความบอกลูกค้าตอนพักร้าน</label>
                <input type="text" name="closed_message" id="closed_message" maxlength="255" class="tp-input"
                       value="{{ old('closed_message', $store->closed_message) }}" placeholder="เช่น หยุดสงกรานต์ เปิดอีกครั้ง 17 เมษายน">
                @error('closed_message')<div class="sv4-err">{{ $message }}</div>@enderror
            </div>
            <div class="sv4-label" style="margin:18px 0 8px;">เวลาเปิดร้าน</div>
            <x-seller.opening-hours :value="$store->opening_hours" />
        </section>

        {{-- ── ข้อมูลร้าน ─────────────────────────────────────── --}}
        <section id="basic" class="tp-card ss-anchor" style="padding:20px;">
            <div class="sv4-h2">🏪 ข้อมูลร้าน</div>
            <div style="display:flex; flex-direction:column; gap:14px; margin-top:14px;">
                <div data-tour="shop.store.name">
                    <label for="store_name" class="sv4-label">ชื่อร้านค้า <span class="req">*</span></label>
                    <input type="text" name="store_name" id="store_name" required maxlength="255" class="tp-input"
                           value="{{ old('store_name', $store->store_name) }}">
                    <div class="sv4-hint">เปลี่ยนชื่อร้านแล้วลิงก์หน้าร้านจะเปลี่ยนตาม</div>
                    @error('store_name')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div data-tour="shop.store.description">
                    <label for="store_description" class="sv4-label">คำอธิบายร้านค้า</label>
                    <textarea name="store_description" id="store_description" rows="4" class="tp-input"
                              placeholder="เล่าเรื่องร้าน จุดเด่น สินค้าหลัก">{{ old('store_description', $store->store_description) }}</textarea>
                    @error('store_description')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>

                <div style="display:flex; flex-wrap:wrap; gap:18px;">
                    {{-- โลโก้ --}}
                    <div x-data="{ preview: @js($store->logo_url) }" style="flex:0 0 auto;" data-tour="shop.store.logo">
                        <label for="store_logo" class="sv4-label">โลโก้ร้าน</label>
                        <label for="store_logo" style="display:grid; place-items:center; width:128px; height:128px; border-radius:22px; overflow:hidden; box-shadow:var(--inset); cursor:pointer; background:var(--surf);">
                            <img x-show="preview" :src="preview" alt="โลโก้ร้าน" style="width:100%; height:100%; object-fit:cover;">
                            <span x-show="!preview" style="font-size:12px; color:var(--ink2); text-align:center;"><span style="font-size:28px; display:block;">🏪</span>เลือกโลโก้</span>
                        </label>
                        <input type="file" name="store_logo" id="store_logo" accept="image/jpeg,image/png,image/gif,image/webp"
                               style="margin-top:8px; font-size:12px; max-width:150px; color:var(--ink2);"
                               @change="const f = $event.target.files[0]; if (f) { if (f.size > 2 * 1024 * 1024) { alert('โลโก้ต้องไม่เกิน 2MB'); $event.target.value = ''; return; } const r = new FileReader(); r.onload = (e) => preview = e.target.result; r.readAsDataURL(f); }">
                        <div class="sv4-hint">JPG/PNG/WebP ไม่เกิน 2MB (แปลงเป็น WebP ให้อัตโนมัติ)</div>
                        @error('store_logo')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>

                    {{-- แบนเนอร์ + ลากปรับตำแหน่ง --}}
                    <div x-data="bannerEditor(@js($store->banner_url), {{ $bannerY }})" style="flex:1 1 320px; min-width:0;" data-tour="shop.store.banner">
                        <label for="store_banner" class="sv4-label">แบนเนอร์ร้าน</label>
                        <div class="ss-banner" x-ref="box" :class="dragging && 'dragging'"
                             @pointerdown="start($event)" @pointermove.window="move($event)" @pointerup.window="end()" @pointercancel.window="end()">
                            <img x-show="src" :src="src" x-ref="img" alt="แบนเนอร์ร้าน" :style="{ transform: 'translateY(' + y + 'px)' }" @load="clamp()">
                            <div x-show="!src" class="grid" style="position:absolute; inset:0; place-items:center; color:var(--ink2); font-size:12.5px;">📸 ยังไม่มีแบนเนอร์</div>
                            <div x-show="src" style="position:absolute; left:10px; bottom:10px;">
                                <span class="sv4-pill" style="background:rgba(0,0,0,.45); color:var(--tp-on-accent, #fff);">↕ ลากขึ้น-ลงเพื่อจัดตำแหน่ง</span>
                            </div>
                        </div>
                        <input type="hidden" name="banner_position_y" :value="Math.round(y)">
                        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin-top:8px;">
                            <input type="file" name="store_banner" id="store_banner" accept="image/jpeg,image/png,image/gif,image/webp"
                                   @change="pick($event)" style="font-size:12px; color:var(--ink2); max-width:220px;">
                            <span class="sv4-hint tp-num" style="margin:0;">ตำแหน่ง Y: <span x-text="Math.round(y) + 'px'"></span></span>
                            <button type="button" class="tp-btn tp-btn-sm" @click="y = 0">รีเซ็ตตำแหน่ง</button>
                        </div>
                        <div class="sv4-hint">แนะนำ 1920×600 พิกเซล ไม่เกิน 4MB</div>
                        @error('store_banner')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </section>

        {{-- ── ติดต่อ ─────────────────────────────────────────── --}}
        <section id="contact" class="tp-card ss-anchor" style="padding:20px;" data-tour="shop.store.contact">
            <div class="sv4-h2">📞 ข้อมูลติดต่อ</div>
            <div class="sv4-grid" style="margin-top:14px;">
                <div>
                    <label for="store_email" class="sv4-label">อีเมลร้าน</label>
                    <input type="email" name="store_email" id="store_email" maxlength="255" class="tp-input" value="{{ old('store_email', $store->store_email) }}">
                    @error('store_email')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="store_phone" class="sv4-label">เบอร์โทรร้าน</label>
                    <input type="tel" name="store_phone" id="store_phone" maxlength="20" class="tp-input tp-num" value="{{ old('store_phone', $store->store_phone) }}">
                    @error('store_phone')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
            </div>
            <div style="margin-top:14px;">
                <label for="store_address" class="sv4-label">ที่อยู่ร้าน</label>
                <textarea name="store_address" id="store_address" rows="3" class="tp-input">{{ old('store_address', $store->store_address) }}</textarea>
                @error('store_address')<div class="sv4-err">{{ $message }}</div>@enderror
            </div>
            <div class="sv4-well" style="margin-top:14px;">
                {{-- ระบบเลือกที่อยู่ไทย (จังหวัด/อำเภอ/รหัสไปรษณีย์) + ประเทศ --}}
                <x-thai-address-picker
                    province-field="store_state"
                    district-field="store_city"
                    sub-district-field=""
                    postal-code-field="store_postal_code"
                    country-field="store_country"
                    :province-value="old('store_state', $store->store_state ?? '')"
                    :district-value="old('store_city', $store->store_city ?? '')"
                    :sub-district-value="''"
                    :postal-code-value="old('store_postal_code', $store->store_postal_code ?? '')"
                    :country-value="old('store_country', $store->store_country ?? 'TH')"
                    :show-sub-district="false"
                />
            </div>
        </section>

        {{-- ── ธุรกิจ ─────────────────────────────────────────── --}}
        <section id="business" class="tp-card ss-anchor" style="padding:20px;" data-tour="shop.store.business">
            <div class="sv4-h2">🏢 ข้อมูลธุรกิจ</div>
            <div class="sv4-grid" style="margin-top:14px;">
                <div>
                    <label for="business_type" class="sv4-label">ประเภทธุรกิจ <span class="req">*</span></label>
                    <select name="business_type" id="business_type" required class="tp-input">
                        @php
                            $businessType = old('business_type', $store->business_type ?: 'individual');
                        @endphp
                        <option value="individual" @selected($businessType === 'individual')>บุคคลธรรมดา</option>
                        <option value="company" @selected($businessType === 'company')>นิติบุคคล (บริษัท/ห้างหุ้นส่วน)</option>
                    </select>
                    @error('business_type')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="company_name" class="sv4-label">ชื่อบริษัท (ถ้ามี)</label>
                    <input type="text" name="company_name" id="company_name" maxlength="255" class="tp-input" value="{{ old('company_name', $store->company_name) }}">
                    @error('company_name')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        {{-- ── ภาษี (VAT) ────────────────────────────────────── --}}
        {{-- เจ้าของสั่ง 2026-12-25: จด VAT = VAT รวมในราคาที่ลูกค้าเห็น · ไม่จด = ไม่คิด VAT แต่หัก ณ ที่จ่ายตอนถอน --}}
        @php($vatOnNote = \App\Support\Shop\ShopVatNote::for(true))
        @php($vatOffNote = \App\Support\Shop\ShopVatNote::for(false))
        {{-- ร้านเปิด VAT เองไม่ได้: ส่งคำขอ → แอดมินเทียบทะเบียนกรมสรรพากร → ล็อก (StoreVatRequestService) --}}
        <section id="tax" class="tp-card ss-anchor" style="padding:20px;" data-tour="shop.store.tax">
            <div class="sv4-h2">🧾 ภาษีมูลค่าเพิ่ม (VAT)</div>

            @if($vatRegistered)
                <div class="sv4-note" style="margin-top:14px; --c:{{ SellerUi::INFO }};">
                    ✅ <b>ยืนยันแล้ว: ร้านจดทะเบียน VAT</b><br>{{ $vatOnNote['title'] }} — {{ $vatOnNote['note'] }}
                </div>
                <div class="sv4-grid" style="margin-top:14px;">
                    <div>
                        <span class="sv4-label">เลขประจำตัวผู้เสียภาษี</span>
                        <div class="tp-num" style="font-weight:800;">🔒 {{ $store->tax_id }}</div>
                        <div class="sv4-hint">สถานะ VAT และเลขนี้แก้ได้เฉพาะแอดมิน ถ้าข้อมูลเปลี่ยนให้ติดต่อทีมงาน</div>
                    </div>
                </div>
                <div class="sv4-hint" style="margin-top:10px;">
                    ดูราคาที่ลูกค้าเห็นและเงินที่ร้านได้ได้ที่ <a href="{{ route('seller.pricing.planner') }}" class="sv4-link">วางแผนราคา</a>
                </div>
            @else
                <div class="sv4-sub">สถานะตอนนี้: ร้านไม่ได้จด VAT — {{ $vatOffNote['note'] }}</div>
                <div class="sv4-grid" style="margin-top:14px;">
                    <div>
                        <label for="tax_id" class="sv4-label">เลขประจำตัวผู้เสียภาษี (ถ้ามี)</label>
                        <input type="text" name="tax_id" id="tax_id" maxlength="50" inputmode="numeric" class="tp-input tp-num"
                               value="{{ old('tax_id', $store->tax_id) }}" placeholder="13 หลัก">
                        @error('tax_id')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>

                @if($vatState['status'] === 'pending')
                    <div class="sv4-note" style="margin-top:14px; --c:{{ SellerUi::INFO }};">
                        ⏳ <b>คำขอ VAT รอแอดมินตรวจ</b> (เลข {{ $vatState['request']->tax_id }}) — ระหว่างรอ ยอดขายยังคิดแบบร้านไม่จด VAT
                    </div>
                @else
                    {{-- ช่องด้านล่างเป็นของฟอร์ม vat-request-form (อยู่ท้ายหน้า) ไม่ปนกับฟอร์มตั้งค่าร้าน --}}
                    <details class="sv4-well" style="margin-top:14px;" @if($vatState['status'] === 'rejected' || $errors->hasAny(['vat_tax_id', 'vat_registered_name', 'vat_document'])) open @endif>
                        <summary style="cursor:pointer; font-weight:800; font-size:13px;">ร้านจดทะเบียน VAT แล้ว? ส่งคำขอยืนยัน</summary>
                        @if($vatState['status'] === 'rejected')
                            <div class="sv4-err" style="margin-top:10px;">คำขอก่อนหน้าไม่ผ่าน: {{ $vatState['request']->reject_reason }}</div>
                        @endif
                        <div class="sv4-hint" style="margin-top:10px;">แอดมินเทียบข้อมูลกับทะเบียนกรมสรรพากรก่อนอนุมัติ มีผลกับออเดอร์หลังอนุมัติ และแก้เองไม่ได้หลังจากนั้น</div>
                        <div class="sv4-grid" style="margin-top:12px;">
                            <div>
                                <label for="vat_tax_id" class="sv4-label">เลขผู้เสียภาษีตาม ภ.พ.20 <span class="req">*</span></label>
                                <input type="text" form="vat-request-form" name="vat_tax_id" id="vat_tax_id" required maxlength="30" inputmode="numeric" class="tp-input tp-num"
                                       value="{{ old('vat_tax_id', $vatState['request']?->tax_id ?? $store->tax_id) }}" placeholder="13 หลัก">
                                @error('vat_tax_id')<div class="sv4-err">{{ $message }}</div>@enderror
                            </div>
                            <div>
                                <label for="vat_registered_name" class="sv4-label">ชื่อผู้ประกอบการตาม ภ.พ.20 <span class="req">*</span></label>
                                <input type="text" form="vat-request-form" name="vat_registered_name" id="vat_registered_name" required maxlength="255" class="tp-input"
                                       value="{{ old('vat_registered_name', $vatState['request']?->registered_name ?? $store->company_name) }}">
                                @error('vat_registered_name')<div class="sv4-err">{{ $message }}</div>@enderror
                            </div>
                            <div>
                                <label for="vat_document" class="sv4-label">รูปใบ ภ.พ.20 <span class="req">*</span></label>
                                <input type="file" form="vat-request-form" name="vat_document" id="vat_document" required accept="image/jpeg,image/png,image/webp" class="tp-input">
                                <div class="sv4-hint">JPG, PNG หรือ WebP ไม่เกิน 5MB เห็นเฉพาะทีมงานที่ตรวจ</div>
                                @error('vat_document')<div class="sv4-err">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <button type="submit" form="vat-request-form" class="tp-btn" style="margin-top:14px;">ส่งคำขอ VAT</button>
                        <div class="sv4-hint" style="margin-top:6px;">ถ้าแก้ช่องอื่นในหน้านี้ไว้ ให้กดบันทึกการตั้งค่าก่อนส่งคำขอ</div>
                    </details>
                @endif
                <div class="sv4-hint" style="margin-top:10px;">ร้านที่รายได้ทั้งปีเกิน 1,800,000 บาท ต้องจดทะเบียน VAT ตามกฎหมาย</div>
            @endif
        </section>

        {{-- ── การขาย ─────────────────────────────────────────── --}}
        <section id="sales" class="tp-card ss-anchor" style="padding:20px;">
            <div class="sv4-h2">💳 การตั้งค่าการขาย</div>
            <div class="sv4-grid" style="margin-top:14px;">
                <div data-tour="shop.store.min-order">
                    <label for="minimum_order_amount" class="sv4-label">ยอดสั่งซื้อขั้นต่ำ (บาท)</label>
                    <input type="number" name="minimum_order_amount" id="minimum_order_amount" min="0" step="0.01" class="tp-input tp-num"
                           value="{{ old('minimum_order_amount', $store->minimum_order_amount) }}">
                    @error('minimum_order_amount')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
            </div>

            {{-- 🚚 ค่าส่งพัสดุของร้าน (ร้านกำหนดเอง) — สูตรเดียวกับตะกร้าจริง (ShippingService) --}}
            <div class="sv4-h2" style="margin-top:20px; font-size:15px;">🚚 ค่าส่งพัสดุของร้าน</div>
            <div class="sv4-sub">ใช้กับสินค้าที่เลือก "ใช้ค่าเริ่มต้นของร้าน" และ "คิดตามน้ำหนัก" · ช่องที่เว้นว่างใช้ค่ามาตรฐานของระบบ</div>
            <div class="sv4-grid" style="margin-top:12px;" data-tour="shop.store.shipping-fees">
                <div>
                    <label for="shipping_fee" class="sv4-label">ค่าส่งเริ่มต้นต่อออเดอร์ (บาท)</label>
                    <input type="number" name="shipping_fee" id="shipping_fee" min="0" step="1" class="tp-input tp-num"
                           value="{{ old('shipping_fee', $store->shipping_fee) }}" placeholder="{{ \App\Services\ShippingService::DEFAULT_SHIPPING_FEE }}">
                    <div class="mt-1.5 flex flex-wrap gap-1.5" x-data>
                        @foreach(\App\Services\ShippingService::FEE_PRESETS as $fee)
                            <button type="button" class="rounded-full border border-gray-200 px-2.5 py-0.5 text-xs font-semibold hover:border-emerald-500 hover:text-emerald-600 dark:border-gray-700"
                                    @click="document.getElementById('shipping_fee').value = {{ $fee }}">฿{{ $fee }}</button>
                        @endforeach
                    </div>
                    <div class="sv4-hint">คิดครั้งเดียวต่อออเดอร์ของร้าน · เริ่มที่ ฿{{ \App\Services\ShippingService::MIN_CHARGE_FEE }} · 0/ว่าง = ค่ามาตรฐาน ฿{{ number_format(\App\Services\ShippingService::DEFAULT_SHIPPING_FEE) }}</div>
                    @error('shipping_fee')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="free_shipping_threshold" class="sv4-label">ส่งฟรีเมื่อซื้อครบ (บาท)</label>
                    <input type="number" name="free_shipping_threshold" id="free_shipping_threshold" min="0" step="0.01" class="tp-input tp-num"
                           value="{{ old('free_shipping_threshold', $store->free_shipping_threshold) }}" placeholder="{{ \App\Services\ShippingService::DEFAULT_FREE_SHIPPING_THRESHOLD }}">
                    <div class="sv4-hint">0/ว่าง = ค่ามาตรฐาน ฿{{ number_format(\App\Services\ShippingService::DEFAULT_FREE_SHIPPING_THRESHOLD) }}</div>
                    @error('free_shipping_threshold')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="weight_first_kg_fee" class="sv4-label">ตามน้ำหนัก: กิโลแรก (บาท)</label>
                    <input type="number" name="weight_first_kg_fee" id="weight_first_kg_fee" min="0" step="1" class="tp-input tp-num"
                           value="{{ old('weight_first_kg_fee', $store->weight_first_kg_fee) }}" placeholder="ว่าง = อัตราระบบ">
                    <div class="mt-1.5 flex flex-wrap gap-1.5" x-data>
                        @foreach(\App\Services\ShippingService::FEE_PRESETS as $fee)
                            <button type="button" class="rounded-full border border-gray-200 px-2.5 py-0.5 text-xs font-semibold hover:border-emerald-500 hover:text-emerald-600 dark:border-gray-700"
                                    @click="document.getElementById('weight_first_kg_fee').value = {{ $fee }}">฿{{ $fee }}</button>
                        @endforeach
                    </div>
                    <div class="sv4-hint">ค่าส่งสำหรับน้ำหนักไม่เกิน 1 กก. · เริ่มที่ ฿{{ \App\Services\ShippingService::MIN_CHARGE_FEE }}</div>
                    @error('weight_first_kg_fee')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="weight_extra_kg_fee" class="sv4-label">ตามน้ำหนัก: กิโลถัดไปกิโลละ (บาท)</label>
                    <input type="number" name="weight_extra_kg_fee" id="weight_extra_kg_fee" min="0" step="1" class="tp-input tp-num"
                           value="{{ old('weight_extra_kg_fee', $store->weight_extra_kg_fee) }}" placeholder="0">
                    <div class="mt-1.5 flex flex-wrap gap-1.5" x-data>
                        @foreach(\App\Services\ShippingService::EXTRA_KG_PRESETS as $fee)
                            <button type="button" class="rounded-full border border-gray-200 px-2.5 py-0.5 text-xs font-semibold hover:border-emerald-500 hover:text-emerald-600 dark:border-gray-700"
                                    @click="document.getElementById('weight_extra_kg_fee').value = {{ $fee }}">฿{{ $fee }}</button>
                        @endforeach
                    </div>
                    <div class="sv4-hint">เศษกิโลปัดขึ้น เช่น 2.3 กก. = กิโลแรก + 2 × ค่านี้</div>
                    @error('weight_extra_kg_fee')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="sv4-hint" style="margin-top:8px;">ค่าส่งที่ลูกค้าจ่ายโอนเข้าร้านเต็มจำนวน (ไม่หัก GP) เพื่อใช้จ่ายค่าขนส่ง · ส่งของด่วนไม่มีค่าส่งในบิล ผู้ซื้อตกลงค่าวิ่งกับคนส่งเอง</div>

            <div class="sv4-grid" style="margin-top:14px;" data-tour="shop.store.colors">
                <div x-data="{ c: @js($primaryColor) }">
                    <label for="primary_color" class="sv4-label">สีหลักของหน้าร้าน</label>
                    <div style="display:flex; gap:8px; align-items:center;">
                        <input type="color" name="primary_color" id="primary_color" x-model="c" value="{{ $primaryColor }}"
                               style="width:52px; height:42px; border:0; border-radius:12px; background:transparent; cursor:pointer; padding:0;">
                        <span class="tp-input tp-num" style="flex:1;" x-text="c">{{ $primaryColor }}</span>
                    </div>
                    @error('primary_color')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div x-data="{ c: @js($secondaryColor) }">
                    <label for="secondary_color" class="sv4-label">สีรองของหน้าร้าน</label>
                    <div style="display:flex; gap:8px; align-items:center;">
                        <input type="color" name="secondary_color" id="secondary_color" x-model="c" value="{{ $secondaryColor }}"
                               style="width:52px; height:42px; border:0; border-radius:12px; background:transparent; cursor:pointer; padding:0;">
                        <span class="tp-input tp-num" style="flex:1;" x-text="c">{{ $secondaryColor }}</span>
                    </div>
                    @error('secondary_color')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="sv4-grid" style="margin-top:14px;" data-tour="shop.store.cod-reviews">
                {{-- hidden 0 ก่อน checkbox: ไม่ติ๊ก = ส่ง 0 มา → old() หลัง validation error จำค่า "ปิด" ได้ ไม่เด้งกลับเป็นค่าใน DB --}}
                <label class="sv4-well" style="display:flex; align-items:center; gap:12px; cursor:pointer;">
                    <input type="hidden" name="enable_reviews" value="0">
                    <span class="sv4-switch"><input type="checkbox" name="enable_reviews" value="1" @checked((bool) old('enable_reviews', $store->enable_reviews))><span></span></span>
                    <span><span style="font-weight:800; font-size:13px;">เปิดให้ลูกค้ารีวิวสินค้า</span>
                        <span class="sv4-hint" style="display:block; margin-top:1px;">รีวิวช่วยเพิ่มความน่าเชื่อถือ</span></span>
                </label>
            </div>
        </section>

        {{-- ── ส่งของด่วน + ปักหมุดจุดรับของ (สวิตช์เดียวกับไรเดอร์ของเครื่อง POS) ── --}}
        <section id="rider" class="tp-card ss-anchor" style="padding:20px;" x-data="pickupMap(@js($mapConfig))">
            <div class="sv4-row" style="flex-wrap:wrap;" data-tour="shop.store.rider-switch">
                <div>
                    <div class="sv4-h2">📦 ส่งของด่วน</div>
                    <div class="sv4-sub">ของพร้อมแล้วกด "ของพร้อมส่ง" ผู้ซื้อเรียกคนส่งมารับที่ร้านและจ่ายค่าส่งเอง เงินเข้าร้านเมื่อผู้ซื้อได้ของ</div>
                </div>
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                    <span style="font-size:12.5px; font-weight:700;" x-text="enabled ? 'เปิดอยู่' : 'ปิดอยู่'"></span>
                    <input type="hidden" name="rider_delivery_enabled" value="0">
                    <span class="sv4-switch"><input type="checkbox" name="rider_delivery_enabled" value="1" x-model="enabled" @checked($riderEnabled)><span></span></span>
                </label>
            </div>

            {{-- 🏪 รับที่ร้าน: ใช้หมุดจุดรับของเดียวกัน (ลูกค้าเห็นที่อยู่/แผนที่นี้ตอนสั่งและในหน้าคำสั่งซื้อ) --}}
            @php($storePickupEnabled = (bool) old('store_pickup_enabled', $store->store_pickup_enabled))
            <div class="sv4-row" style="flex-wrap:wrap; margin-top:14px;" x-data="{ pickupOn: @js($storePickupEnabled), cashOn: @js((bool) old('pickup_cash_enabled', $store->pickup_cash_enabled)) }" data-tour="shop.store.pickup-switch">
                <div>
                    <div class="sv4-h2">🏪 ให้ลูกค้ามารับที่ร้าน</div>
                    <div class="sv4-sub">ไม่มีค่าส่ง กด "พร้อมให้รับ" เมื่อเตรียมของเสร็จ ลูกค้ามาถึงให้สแกน QR หรือกรอกรหัสรับของ เงินเข้ากระเป๋าร้านทันที</div>
                </div>
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                    <span style="font-size:12.5px; font-weight:700;" x-text="pickupOn ? 'เปิดอยู่' : 'ปิดอยู่'"></span>
                    <input type="hidden" name="store_pickup_enabled" value="0">
                    <span class="sv4-switch"><input type="checkbox" name="store_pickup_enabled" value="1" x-model="pickupOn" @checked($storePickupEnabled)><span></span></span>
                </label>
                @error('store_pickup_enabled')<div class="sv4-err" style="flex-basis:100%;">{{ $message }}</div>@enderror

                {{-- 💵 เงินสดที่ร้าน: เฉพาะลูกค้าที่มารับเอง · เปิดครั้งใดต้องเห็นคำเตือนก่อน --}}
                @php($cashWarning = \App\Support\Shop\PaymentMethod::PICKUP_CASH_WARNING)
                <div class="sv4-row" style="flex-wrap:wrap; flex-basis:100%;" x-show="pickupOn" @if(! $storePickupEnabled) x-cloak @endif data-tour="shop.store.pickup-cash">
                    <div>
                        <div class="sv4-h2">💵 รับเงินสดตอนลูกค้ามารับ</div>
                        <div class="sv4-sub">ลูกค้าจ่ายเงินสดให้ร้านโดยตรง เงินไม่ผ่านระบบ</div>
                    </div>
                    <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                        <span style="font-size:12.5px; font-weight:700;" x-text="cashOn ? 'เปิดอยู่' : 'ปิดอยู่'"></span>
                        <input type="hidden" name="pickup_cash_enabled" value="0">
                        <span class="sv4-switch"><input type="checkbox" name="pickup_cash_enabled" value="1" x-model="cashOn"
                            @change="if (cashOn && ! window.confirm(@js($cashWarning.' ต้องการเปิดรับเงินสดใช่ไหม'))) { cashOn = false }"
                            @checked(old('pickup_cash_enabled', $store->pickup_cash_enabled))><span></span></span>
                    </label>
                    <div class="sv4-note" style="--c:{{ \App\Support\Seller\SellerUi::WARN }}; flex-basis:100%;">⚠️ {{ $cashWarning }}</div>
                </div>
            </div>

            <div style="margin-top:14px;" data-tour="shop.store.pickup-address">
                <label for="pickup_address" class="sv4-label">ที่อยู่จุดรับของ <span style="font-weight:500; color:var(--ink2);">(ว่าง = ใช้ที่อยู่ร้าน)</span></label>
                <input type="text" name="pickup_address" id="pickup_address" maxlength="500" class="tp-input"
                       value="{{ old('pickup_address', $store->pickup_address) }}" placeholder="เช่น หน้าร้าน ซอยสุขุมวิท 50 ตึกสีเหลือง">
                @error('pickup_address')<div class="sv4-err">{{ $message }}</div>@enderror
            </div>

            {{-- 🛵 (2026-12-19) ระยะส่งไกลสุดของไรเดอร์ — ใช้กับออเดอร์จากเครื่อง POS เท่านั้น (ส่งของด่วนตกลงระยะกับคนส่งเอง) --}}
            @php($riderSystemMaxKm = app(\App\Services\DeliveryFeeCalculator::class)->maxDistanceKm())
            <div class="sv4-grid" style="margin-top:14px;" data-tour="shop.store.rider-distance">
                <div>
                    <label for="rider_max_distance_km" class="sv4-label">ไรเดอร์จากเครื่อง POS ส่งไกลสุด (กม.)</label>
                    <input type="number" name="rider_max_distance_km" id="rider_max_distance_km" min="1" max="{{ $riderSystemMaxKm }}" step="0.5"
                           class="tp-input tp-num" value="{{ old('rider_max_distance_km', $store->rider_max_distance_km !== null ? (float) $store->rider_max_distance_km : null) }}"
                           placeholder="{{ rtrim(rtrim(number_format($riderSystemMaxKm, 1), '0'), '.') }}">
                    <div class="mt-1.5 flex flex-wrap gap-1.5" x-data>
                        @foreach([3, 5, 8, 10, 15] as $km)
                            @if($km <= $riderSystemMaxKm)
                                <button type="button" class="rounded-full border border-gray-200 px-2.5 py-0.5 text-xs font-semibold hover:border-emerald-500 hover:text-emerald-600 dark:border-gray-700"
                                        @click="document.getElementById('rider_max_distance_km').value = {{ $km }}">{{ $km }} กม.</button>
                            @endif
                        @endforeach
                    </div>
                    <div class="sv4-hint">ว่าง = ใช้เพดานระบบ {{ rtrim(rtrim(number_format($riderSystemMaxKm, 1), '0'), '.') }} กม. · ใช้เฉพาะออเดอร์ที่ขายผ่านเครื่อง POS</div>
                    @error('rider_max_distance_km')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div class="sv4-well" style="display:flex; flex-direction:column; justify-content:center; gap:6px;">
                    <span style="font-weight:800; font-size:13px;">💛 ไรเดอร์คนโปรด / 🚫 ไรเดอร์ที่แบน</span>
                    <span class="sv4-hint" style="margin:0;">ใช้ตอนเรียกไรเดอร์ให้ออเดอร์จากเครื่อง POS</span>
                    <a href="{{ route('seller.riders.index') }}" class="sv4-link">ไปหน้าไรเดอร์ของร้าน →</a>
                </div>
            </div>

            <div style="margin-top:14px;" data-tour="shop.store.map">
                <div class="sv4-row" style="flex-wrap:wrap; margin-bottom:8px;">
                    <span class="sv4-label" style="margin:0;">📍 ปักหมุดจุดรับของ <span class="req" x-show="enabled">*</span></span>
                    <button type="button" class="tp-btn tp-btn-sm" @click="locate()" :disabled="locating">
                        <span x-show="!locating">🎯 ใช้ตำแหน่งปัจจุบัน</span>
                        <span x-show="locating" x-cloak>กำลังระบุตำแหน่ง…</span>
                    </button>
                </div>
                <div class="ss-map" x-ref="map" role="application" aria-label="แผนที่ปักหมุดจุดรับของ">
                    <div x-show="!ready" class="grid" style="position:absolute; inset:0; place-items:center; color:var(--ink2); font-size:12.5px;" x-text="mapError || 'กำลังโหลดแผนที่…'"></div>
                </div>
                <div class="sv4-hint">แตะบนแผนที่หรือลากหมุดไปยังจุดที่ให้คนส่งหรือลูกค้ามารับของ</div>
                <div class="sv4-grid" style="margin-top:10px; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr));">
                    <div>
                        <label for="pickup_latitude" class="sv4-label">ละติจูด</label>
                        <input type="number" step="0.0000001" min="-90" max="90" name="pickup_latitude" id="pickup_latitude" class="tp-input tp-num"
                               x-model="lat" @change="syncFromInputs()" :required="enabled">
                        @error('pickup_latitude')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="pickup_longitude" class="sv4-label">ลองจิจูด</label>
                        <input type="number" step="0.0000001" min="-180" max="180" name="pickup_longitude" id="pickup_longitude" class="tp-input tp-num"
                               x-model="lng" @change="syncFromInputs()" :required="enabled">
                        @error('pickup_longitude')<div class="sv4-err">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="sv4-err" x-show="locError" x-text="locError"></div>
                <div class="sv4-note" style="margin-top:10px; --c:{{ SellerUi::WARN }};" x-show="enabled && (!lat || !lng)" x-cloak>
                    ต้องปักหมุดจุดรับของก่อน ลูกค้าจึงจะเลือกส่งของด่วนได้
                </div>
            </div>
        </section>

        {{-- ── โซเชียล ─────────────────────────────────────────── --}}
        <section id="social" class="tp-card ss-anchor" style="padding:20px;" data-tour="shop.store.social">
            <div class="sv4-h2">📱 โซเชียลมีเดีย</div>
            <div class="sv4-grid" style="margin-top:14px;">
                <div>
                    <label for="facebook_url" class="sv4-label">Facebook</label>
                    <input type="url" name="facebook_url" id="facebook_url" maxlength="255" class="tp-input" value="{{ old('facebook_url', $store->facebook_url) }}" placeholder="https://facebook.com/ร้านของคุณ">
                    @error('facebook_url')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="line_oa_id" class="sv4-label">LINE OA ID</label>
                    <input type="text" name="line_oa_id" id="line_oa_id" maxlength="255" class="tp-input" value="{{ old('line_oa_id', $store->line_oa_id) }}" placeholder="@ร้านของคุณ">
                    @error('line_oa_id')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="instagram_url" class="sv4-label">Instagram</label>
                    <input type="url" name="instagram_url" id="instagram_url" maxlength="255" class="tp-input" value="{{ old('instagram_url', $store->instagram_url) }}" placeholder="https://instagram.com/…">
                    @error('instagram_url')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="twitter_url" class="sv4-label">X (Twitter)</label>
                    <input type="url" name="twitter_url" id="twitter_url" maxlength="255" class="tp-input" value="{{ old('twitter_url', $store->twitter_url) }}" placeholder="https://x.com/…">
                    @error('twitter_url')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="tiktok_url" class="sv4-label">TikTok</label>
                    <input type="url" name="tiktok_url" id="tiktok_url" maxlength="255" class="tp-input" value="{{ old('tiktok_url', $store->tiktok_url) }}" placeholder="https://tiktok.com/@…">
                    @error('tiktok_url')<div class="sv4-err">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        {{-- มือถือ: เผื่อระยะแถบล่างโนวา (--nvm-tabbar-space) — เดิม bottom:12px ปุ่มบันทึกจมใต้แถบล่างจนกดไม่ได้ --}}
        <div style="position:sticky; bottom:calc(12px + var(--nvm-tabbar-space, 0px)); z-index:5;">
            <div class="tp-card" style="padding:12px 14px; display:flex; flex-wrap:wrap; justify-content:flex-end; gap:10px;" data-tour="shop.store.save">
                <a href="{{ route('seller.dashboard') }}" class="tp-btn">ยกเลิก</a>
                <button type="submit" class="tp-btn tp-btn-primary" style="padding:0 24px;" :disabled="busy">
                    <span x-show="!busy">💾 บันทึกการตั้งค่า</span>
                    <span x-show="busy" x-cloak>กำลังบันทึก…</span>
                </button>
            </div>
        </div>
    </form>

    @if(! $vatRegistered && $vatState['status'] !== 'pending')
        <form id="vat-request-form" method="POST" action="{{ route('seller.store.vat-request') }}" enctype="multipart/form-data">
            @csrf
        </form>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>
<script>
/**
 * แบนเนอร์ร้าน: พรีวิวรูปที่เลือก + ลากขึ้น-ลงเพื่อเลือกตำแหน่ง (เก็บใน banner_position_y)
 */
function bannerEditor(initialSrc, initialY) {
    return {
        src: initialSrc || null,
        y: Number(initialY) || 0,
        dragging: false,
        startY: 0,
        startPos: 0,
        pick(e) {
            const f = e.target.files && e.target.files[0];
            if (!f) return;
            if (f.size > 4 * 1024 * 1024) { alert('แบนเนอร์ต้องไม่เกิน 4MB'); e.target.value = ''; return; }
            const r = new FileReader();
            r.onload = (ev) => { this.src = ev.target.result; this.y = 0; };
            r.readAsDataURL(f);
        },
        start(e) {
            if (!this.src) return;
            this.dragging = true;
            this.startY = e.clientY;
            this.startPos = this.y;
        },
        move(e) {
            if (!this.dragging) return;
            this.y = this.startPos + (e.clientY - this.startY);
            this.clamp();
        },
        end() { this.dragging = false; },
        clamp() {
            const box = this.$refs.box, img = this.$refs.img;
            if (!box || !img) return;
            const min = Math.min(0, box.offsetHeight - img.offsetHeight);
            this.y = Math.max(min, Math.min(0, this.y));
        }
    };
}

/**
 * แผนที่ปักหมุดจุดรับของ (Leaflet + OpenStreetMap) — หมุดลากได้ / แตะแผนที่เพื่อย้าย / ใช้ GPS ของเครื่อง
 */
function pickupMap(cfg) {
    const BKK = [13.7563, 100.5018];
    return {
        enabled: !!cfg.enabled,
        lat: cfg.lat !== null ? Number(cfg.lat).toFixed(7) : '',
        lng: cfg.lng !== null ? Number(cfg.lng).toFixed(7) : '',
        ready: false,
        locating: false,
        locError: '',
        mapError: '',
        _map: null,
        _marker: null,
        init() {
            let tries = 0;
            const boot = () => {
                if (window.L) return this.setup();
                if (++tries > 60) { this.mapError = 'โหลดแผนที่ไม่ได้ กรอกพิกัดเองด้านล่างได้'; return; }
                setTimeout(boot, 150);
            };
            boot();
        },
        setup() {
            const has = this.lat !== '' && this.lng !== '';
            const center = has ? [Number(this.lat), Number(this.lng)] : BKK;
            this._map = window.L.map(this.$refs.map, { scrollWheelZoom: false }).setView(center, has ? 16 : 11);
            window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(this._map);
            if (has) this.placeMarker(center);
            this._map.on('click', (e) => this.setPoint(e.latlng.lat, e.latlng.lng));
            this.ready = true;
            setTimeout(() => this._map && this._map.invalidateSize(), 200);
        },
        placeMarker(latlng) {
            if (!this._map) return;
            if (!this._marker) {
                this._marker = window.L.marker(latlng, { draggable: true }).addTo(this._map);
                this._marker.on('dragend', () => {
                    const p = this._marker.getLatLng();
                    this.setPoint(p.lat, p.lng, false);
                });
            } else {
                this._marker.setLatLng(latlng);
            }
        },
        setPoint(lat, lng, move = true) {
            this.lat = Number(lat).toFixed(7);
            this.lng = Number(lng).toFixed(7);
            this.placeMarker([Number(this.lat), Number(this.lng)]);
            if (move && this._map) this._map.setView([Number(this.lat), Number(this.lng)], Math.max(this._map.getZoom(), 16));
        },
        syncFromInputs() {
            const la = parseFloat(this.lat), ln = parseFloat(this.lng);
            if (isFinite(la) && isFinite(ln) && Math.abs(la) <= 90 && Math.abs(ln) <= 180) this.setPoint(la, ln);
        },
        locate() {
            if (!navigator.geolocation) { this.locError = 'เบราว์เซอร์นี้ไม่รองรับการระบุตำแหน่ง'; return; }
            this.locating = true;
            this.locError = '';
            navigator.geolocation.getCurrentPosition(
                (p) => { this.setPoint(p.coords.latitude, p.coords.longitude); this.locating = false; },
                () => { this.locError = 'ระบุตำแหน่งไม่ได้ กรุณาอนุญาตการเข้าถึงตำแหน่ง หรือแตะบนแผนที่แทน'; this.locating = false; },
                { enableHighAccuracy: true, timeout: 15000 }
            );
        }
    };
}
</script>
@endpush
