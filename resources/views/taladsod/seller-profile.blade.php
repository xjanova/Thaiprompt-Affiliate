{{--
 | ตั้งค่าร้านตลาดไทยพร้อม (taladsod.seller.profile) — ธีมโนวาเต็ม (layouts.user-nova)
 | Controller: FreshMarket\HomeController@sellerProfile
 | ตัวแปร: $seller
 | ส่งฟอร์ม PUT taladsod.seller.profile.update: shop_name*, phone*, address*, latitude*, longitude*, shop_description, province, district, sub_district,
 |   shop_image (ไฟล์), opening_mode + opening_hours (x-seller.opening-hours)
 | โหมดร้าน: POST taladsod.seller.mobile-mode {is_mobile} (JSON ผ่าน window.ts.post)
 --}}
@extends('layouts.user-nova')

@section('title', 'ตั้งค่าร้าน · '.$seller->shop_name)

@php
    $modeCfg = [
        'isMobile' => $seller->isMobileShop(),
        'url' => route('taladsod.seller.mobile-mode'),
    ];
    $statusMessage = $seller->sellingStatusMessage();
    // ร้านเปิด/ปิดตอนนี้ — ตัวตัดสินเดียวกับที่ลูกค้าเห็นและตอนสั่งซื้อ
    $shopOpen = $seller->isOpenNow();
    $mustStudy = app(\App\Services\Classroom\TrainingGate::class)->blocks($seller, \App\Models\ClassroomCourse::ROLE_SELLER);
    $shopClosedText = $shopOpen ? null : $seller->ownerClosedMessage();
@endphp

@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/taladsod.css') }}?v={{ filemtime(public_path('theme-nova/member/taladsod.css')) }}">@endpush

@section('content')
@include('taladsod.partials.kit-js')
<x-theme-v4.leaflet />

<div class="nvm-stack">

<section class="nvm-ph" aria-labelledby="nvm-td-sp-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Shop settings</div>
            <h1 id="nvm-td-sp-h">ตั้งค่าร้าน</h1>
            <p class="nvm-ph__lead">{{ $seller->shop_name }} · รหัสแนะนำร้าน <span class="nvm-num">{{ $seller->referral_code }}</span></p>
            <div data-tour="market-shop.profile.status" class="nvm-pills">
                <span class="nvm-pill {{ $seller->status_key === 'active' ? 'nvm-pill--ok' : ($seller->status_key === 'unverified' ? 'nvm-pill--warn' : 'nvm-pill--bad') }}">สถานะร้าน: {{ $seller->status_label }}</span>
                <span class="nvm-pill {{ $shopOpen ? 'nvm-pill--ok' : 'nvm-pill--warn' }}">{{ $shopOpen ? 'เปิดรับออเดอร์อยู่' : 'ปิดอยู่ตอนนี้' }}</span>
            </div>
            <div class="nvm-hero__actions nvm-td-acts">
                <a class="nvm-btn nvm-btn--ghost nvm-btn--sm" href="{{ route('taladsod.seller', $seller->id) }}" target="_blank" rel="noopener"><svg class="nvm-ico"><use href="#nvm-i-store"/></svg>ดูหน้าร้าน</a>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/icons/store.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@include('taladsod.partials.seller-nav', ['seller' => $seller, 'active' => 'profile'])

{{-- ร้านยังขายไม่ได้ (รอแอดมิน / ถูกระงับ) — ข้อความเดียวกับแดชบอร์ด แอป และ LINE --}}
@if($statusMessage)
    <section class="nvm-card nvm-alert" role="status">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg></span>
        <div class="nvm-alert__txt"><b>ร้านยังขายไม่ได้</b><p>{{ $statusMessage }}</p></div>
    </section>
@endif

@if($mustStudy)
    <x-classroom.start-checklist role="seller"
        :steps="[['label' => 'สมัครร้านตลาดไทยพร้อม', 'sub' => $seller->shop_name, 'done' => true]]"
        :finish="['label' => 'กดเปิดร้าน', 'sub' => 'สอบผ่านแล้วกดเปิดร้านรับออเดอร์ได้']" />
@endif

@if($shopClosedText && ! $mustStudy)
    <section class="nvm-card nvm-alert" role="status">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg></span>
        <div class="nvm-alert__txt"><b>ร้านปิดอยู่ตอนนี้</b><p>{{ $shopClosedText }}</p></div>
        <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('taladsod.seller.dashboard') }}">ไปหน้าเปิด/ปิดร้าน</a>
    </section>
@endif

{{-- ประเภทร้าน (บันทึกทันทีผ่าน AJAX) --}}
<section class="nvm-card nvm-box" aria-labelledby="sp-mode-h"
         x-data="{ isMobile: {{ $modeCfg['isMobile'] ? 'true' : 'false' }}, busy: false,
            async save(on) {
                if (on === this.isMobile || this.busy) { return; }
                this.busy = true;
                const r = await window.ts.post(@js($modeCfg['url']), { is_mobile: on ? 1 : 0 });
                this.busy = false;
                if (r.ok) { this.isMobile = !!(r.data && r.data.is_mobile); }
                // บันทึกไม่สำเร็จ = ตั้งปุ่มเลือกกลับตามสถานะจริง (ค่าเดิมไม่เปลี่ยน Alpine จึงไม่วาดใหม่ให้เอง)
                this.$root.querySelectorAll('input[name=sp_mode]').forEach((el) => { el.checked = (el.value === 'mobile') === this.isMobile; });
                window.ts.notify(r.message, r.ok ? 'success' : 'error');
            } }">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Shop type</small><h2 id="sp-mode-h">ประเภทร้าน</h2></div></div>
    <div data-tour="market-shop.profile.mode" class="nvm-opts nvm-opts--2" role="radiogroup" aria-labelledby="sp-mode-h">
        <label class="nvm-opt" :class="busy ? 'is-off' : ''">
            <input type="radio" name="sp_mode" value="fixed" :checked="!isMobile" x-on:change="save(false)" :disabled="busy" @checked(! $modeCfg['isMobile'])>
            <img src="{{ asset('images/nova/icons/store.webp') }}" alt="" width="44" height="44" loading="lazy">
            <span><b>ร้านประจำที่</b><small>ลูกค้าเห็นร้านตามที่อยู่ด้านล่าง</small></span>
        </label>
        <label class="nvm-opt" :class="busy ? 'is-off' : ''">
            <input type="radio" name="sp_mode" value="mobile" :checked="isMobile" x-on:change="save(true)" :disabled="busy" @checked($modeCfg['isMobile'])>
            <img src="{{ asset('images/nova/icons/basket.webp') }}" alt="" width="44" height="44" loading="lazy">
            <span><b>ร้านเคลื่อนที่ (รถเข็น/ตลาดนัด)</b><small>กด "เปิดร้านที่นี่วันนี้" ทุกครั้งที่ไปขาย</small></span>
        </label>
    </div>
    <p class="nvm-note" x-show="isMobile" @if(! $modeCfg['isMobile']) x-cloak @endif><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>เปลี่ยนเป็นร้านเคลื่อนที่แล้วร้านจะปิดไว้ก่อน ไปเปิดร้านได้ที่ <a class="nvm-link" href="{{ route('taladsod.seller.dashboard') }}">หน้าร้านวันนี้</a></span></p>
</section>

{{-- 💵 รับเงินสดเมื่อลูกค้ามารับเอง (บันทึกทันที · เปิดครั้งใดต้องเห็นคำเตือนก่อน) --}}
@php $cashWarning = \App\Support\Shop\PaymentMethod::PICKUP_CASH_WARNING; @endphp
<section class="nvm-card nvm-box" aria-labelledby="sp-cash-h" data-tour="market-shop.profile.pickup-cash"
         x-data="{ on: {{ $seller->acceptsPickupCash() ? 'true' : 'false' }}, busy: false,
            async save(next) {
                if (next === this.on || this.busy) { return; }
                if (next && ! window.confirm(@js($cashWarning.' ต้องการเปิดรับเงินสดใช่ไหม'))) { this.sync(); return; }
                this.busy = true;
                const r = await window.ts.post(@js(route('taladsod.seller.pickup-cash')), { enabled: next ? 1 : 0 });
                this.busy = false;
                if (r.ok) { this.on = !!(r.data && r.data.pickup_cash_enabled); }
                this.sync();
                window.ts.notify(r.message, r.ok ? 'success' : 'error');
            },
            sync() { this.$root.querySelectorAll('input[name=sp_cash]').forEach((el) => { el.checked = (el.value === '1') === this.on; }); } }">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Cash at shop</small><h2 id="sp-cash-h">ลูกค้ามารับเอง จ่ายเงินสดได้ไหม</h2></div></div>
    <div class="nvm-opts nvm-opts--2" role="radiogroup" aria-labelledby="sp-cash-h">
        <label class="nvm-opt" :class="busy ? 'is-off' : ''">
            <input type="radio" name="sp_cash" value="0" x-on:change="save(false)" :disabled="busy" @checked(! $seller->acceptsPickupCash())>
            <span><b>ไม่รับเงินสด</b><small>ลูกค้าจ่ายก่อนทุกบิล ร้านไม่เสี่ยง</small></span>
        </label>
        <label class="nvm-opt" :class="busy ? 'is-off' : ''">
            <input type="radio" name="sp_cash" value="1" x-on:change="save(true)" :disabled="busy" @checked($seller->acceptsPickupCash())>
            <span><b>รับเงินสดตอนมารับของ</b><small>เฉพาะลูกค้าที่มารับเองที่ร้าน</small></span>
        </label>
    </div>
    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>{{ $cashWarning }}</span></p>
</section>

<form method="POST" action="{{ route('taladsod.seller.profile.update') }}" enctype="multipart/form-data" class="nvm-stack" x-data="{ sending: false }" x-on:submit="sending = true" @pageshow.window="sending = false">
    @csrf
    @method('PUT')
    @if($errors->any())
        <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
            <div class="nvm-alert__txt">
                <b>บันทึกไม่สำเร็จ กรุณาตรวจสอบ</b>
                @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
            </div>
        </section>
    @endif

    {{-- รูปร้าน (ลูกค้าเห็นในหน้าร้านและรายการร้าน) --}}
    <section data-tour="market-shop.profile.image" class="nvm-card nvm-box" aria-labelledby="sp-image-h"
             x-data="{ preview: null, error: '', pick(e) {
                const file = e.target.files[0] || null; this.error = '';
                if (this.preview) { URL.revokeObjectURL(this.preview); this.preview = null; }
                if (file && file.size > 5 * 1024 * 1024) { this.error = 'รูปร้านต้องไม่เกิน 5MB'; e.target.value = ''; return; }
                if (file) { this.preview = URL.createObjectURL(file); }
             } }">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Shop photo</small><h2 id="sp-image-h">รูปร้าน</h2></div></div>
        <div class="flex flex-wrap items-center gap-4">
            <span class="grid h-24 w-24 flex-none place-items-center overflow-hidden rounded-2xl border border-gray-200 text-sm dark:border-gray-700">
                <img x-show="preview" x-cloak :src="preview || ''" alt="รูปที่เลือก" class="h-full w-full object-cover">
                @if($seller->shop_image)
                    <img x-show="! preview" src="{{ $seller->shop_image }}" alt="รูปร้านปัจจุบัน" class="h-full w-full object-cover">
                @else
                    <span x-show="! preview">ยังไม่มีรูป</span>
                @endif
            </span>
            <div class="min-w-0 flex-1">
                <label class="nvm-label" for="sp-image">{{ $seller->shop_image ? 'เปลี่ยนรูปร้าน' : 'เลือกรูปร้าน' }}</label>
                <input id="sp-image" type="file" name="shop_image" accept="image/jpeg,image/png,image/webp" class="nvm-input" x-on:change="pick($event)">
                <span class="nvm-help">JPG, PNG หรือ WebP ไม่เกิน 5MB</span>
                <p x-show="error" x-cloak x-text="error" class="m-0 text-sm font-bold text-red-600 dark:text-red-400" role="alert"></p>
            </div>
        </div>
    </section>

    {{-- เวลาเปิด-ปิดรายวัน (ใช้ร่วมกับแอป) --}}
    <section data-tour="market-shop.profile.hours" class="nvm-card nvm-box" aria-labelledby="sp-hours-h">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Opening hours</small><h2 id="sp-hours-h">เวลาเปิดร้าน</h2></div></div>
        <x-seller.opening-hours :value="$seller->opening_hours" />
        @if($seller->isMobileShop())
            <span class="nvm-help">ร้านเคลื่อนที่ยังต้องกด "เปิดร้านที่นี่วันนี้" ก่อนขายทุกครั้ง นอกเวลาที่ตั้งไว้ลูกค้าสั่งไม่ได้</span>
        @endif
    </section>

    @include('taladsod.partials.shop-form', ['shopData' => $seller])

    <div data-tour="market-shop.profile.save" class="nvm-card nvm-td-bar">
        <span>ข้อมูลร้านแสดงให้ลูกค้าเห็นทันทีหลังบันทึก</span>
        <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sending">
            <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span x-text="sending ? 'กำลังบันทึก…' : 'บันทึกข้อมูลร้าน'">บันทึกข้อมูลร้าน</span>
        </button>
    </div>
</form>

</div>
@endsection

{{-- 🔔 เสียงเตือนออเดอร์ใหม่/ไรเดอร์ถึง --}}
@push('scripts')
    <x-seller.order-alert />
@endpush
