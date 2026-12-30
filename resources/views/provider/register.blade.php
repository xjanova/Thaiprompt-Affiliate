{{--
    สมัครรับงานช่างและบริการ / แก้ใบสมัครที่ไม่ผ่านแล้วส่งใหม่ (provider.register → POST provider.register.store)
    ตัวแปร: provider (null = ครั้งแรก), user, needsKyc, categories, areas, banks, pickedCategories, pickedAreas, photoUrl, pageTitle
--}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@section('content')
<div class="nvm-stack">
    <section class="nvm-ph" aria-labelledby="pv-reg-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Become a provider</div>
                <h1 id="pv-reg-h">{{ $pageTitle }}</h1>
                <p class="nvm-ph__lead">ช่าง แม่บ้าน หมอนวด ครู และงานบริการอื่น รับงานจากลูกค้าใกล้คุณ</p>
                <ul class="nvm-rd-perks">
                    <li><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>งานที่ลูกค้าเรียก คุณตกลงราคาเอง เก็บเงินตรงได้เต็มจำนวน</li>
                    @if(\App\Services\ServiceTrades\JobPayments::enabled())
                    <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>หรือให้ลูกค้าจ่ายผ่านแพลตฟอร์ม ระบบพักเงินไว้ให้ หัก GP {{ (float) \App\Services\Escrow\EscrowService::gpPercent('service_job') }}%</li>
                    @endif
                    <li><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>เปิดปิดรับงานเองได้ตลอด</li>
                    <li><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg>เลือกประเภทงานและพื้นที่ที่อยากรับ</li>
                </ul>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/mascot/present.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    @if($provider)
        <section class="nvm-card nvm-alert nvm-alert--bad" role="status">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg></span>
            <div class="nvm-alert__txt"><b>ใบสมัครครั้งก่อนไม่ผ่าน</b><p>{{ $provider->rejection_reason ?: 'ทีมงานไม่ได้ระบุเหตุผลไว้ ตรวจข้อมูลและรูปบัตรให้ชัด หรือสอบถามทีมงาน' }}</p></div>
        </section>
    @endif

    @if($needsKyc)
        <section class="nvm-card nvm-alert" role="status" data-tour="provider.apply.kyc">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg></span>
            <div class="nvm-alert__txt"><b>ยืนยันตัวตนก่อนสมัคร</b><p>{{ $user->isKycPending() ? 'ทีมงานกำลังตรวจเอกสารของคุณ ผ่านแล้วกลับมากรอกใบสมัครได้เลย' : 'ลูกค้าจะให้คุณเข้าบ้าน เราจึงต้องรู้ว่าคุณเป็นใคร ทำครั้งเดียว' }}</p></div>
            <x-ekyc-verify-actions />
        </section>
    @else
        @include('provider.partials.errors')

        <form method="POST" action="{{ route('provider.register.store') }}" enctype="multipart/form-data" class="nvm-form" x-data="{ sent: false }" x-on:submit="sent ? $event.preventDefault() : sent = true">
            @csrf
            <section class="nvm-card nvm-box" aria-labelledby="pv-r1">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Step 1</small><h2 id="pv-r1">ข้อมูลของคุณ</h2></div></div>
                @include('provider.partials.person-fields', ['fallback' => $user])
            </section>

            <section class="nvm-card nvm-box" aria-labelledby="pv-r2" data-tour="provider.apply.id-card">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Step 2</small><h2 id="pv-r2">บัตรประชาชน</h2></div></div>
                <div class="nvm-rd-grid">
                    <div class="nvm-field">
                        <label class="nvm-label" for="id_card_number">เลขบัตร 13 หลัก <em>*</em></label>
                        <input id="id_card_number" class="nvm-input nvm-num {{ $errors->has('id_card_number') ? 'is-bad' : '' }}" type="text" inputmode="numeric" autocomplete="off" name="id_card_number" required maxlength="17" value="{{ old('id_card_number', $provider?->id_card_number) }}">
                        <span class="nvm-help">เห็นเฉพาะทีมงานที่ตรวจใบสมัคร ลูกค้าไม่เห็น</span>
                        @error('id_card_number')<span class="nvm-err">{{ $message }}</span>@enderror
                    </div>
                    <div class="nvm-field" x-data="{ src: null }">
                        <label class="nvm-label" for="id_card_photo">รูปถ่ายหน้าบัตร @unless($provider?->id_card_photo)<em>*</em>@endunless</label>
                        <input id="id_card_photo" type="file" name="id_card_photo" accept="image/jpeg,image/png,image/webp" @required(! $provider?->id_card_photo) x-on:change="src = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                        <span class="nvm-help">{{ $provider?->id_card_photo ? 'มีรูปเดิมอยู่แล้ว เลือกใหม่เฉพาะเมื่ออยากเปลี่ยน' : 'เห็นตัวหนังสือชัด ไม่เกิน 5MB' }}</span>
                        <img class="nvm-pv-idcard" x-show="src" x-cloak :src="src" alt="ตัวอย่างรูปบัตรที่เลือก">
                        @error('id_card_photo')<span class="nvm-err">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            <section class="nvm-card nvm-box" aria-labelledby="pv-r3" data-tour="provider.apply.trades">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Step 3</small><h2 id="pv-r3">งานที่รับ</h2></div></div>
                @include('provider.partials.trade-picker')
            </section>

            <section class="nvm-card nvm-box" aria-labelledby="pv-r4" data-tour="provider.apply.areas">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Step 4</small><h2 id="pv-r4">พื้นที่รับงาน</h2></div></div>
                @include('provider.partials.area-picker')
                @include('provider.partials.auto-accept')
            </section>

            <section class="nvm-card nvm-box" aria-labelledby="pv-r4h" data-tour="provider.apply.hours">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Step 5</small><h2 id="pv-r4h">เวลาทำงาน</h2></div></div>
                @include('provider.partials.work-hours')
            </section>

            <section class="nvm-card nvm-box" aria-labelledby="pv-r5" data-tour="provider.apply.bank">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Step 6</small><h2 id="pv-r5">บัญชีธนาคาร</h2></div></div>
                @include('provider.partials.bank-fields')
            </section>

            <label class="nvm-rd-consent-box" data-tour="provider.apply.terms">
                <input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms'))>
                <span>ฉันยอมรับ<a class="nvm-link" href="{{ route('terms-of-service') }}" target="_blank" rel="noopener">ข้อกำหนดการใช้งาน</a>และ<a class="nvm-link" href="{{ route('privacy-policy') }}" target="_blank" rel="noopener">นโยบายความเป็นส่วนตัว</a> และรับรองว่าข้อมูลเป็นจริง</span>
            </label>
            @error('accept_terms')<span class="nvm-err">{{ $message }}</span>@enderror

            <div><button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sent" data-tour="provider.apply.submit"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg><span x-text="sent ? 'กำลังส่ง…' : @js($provider ? 'ส่งใบสมัครใหม่' : 'ส่งใบสมัคร')">{{ $provider ? 'ส่งใบสมัครใหม่' : 'ส่งใบสมัคร' }}</span></button></div>
        </form>
    @endif
</div>
@endsection
