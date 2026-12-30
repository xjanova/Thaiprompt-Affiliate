{{--
 | ป้ายไวนิลหน้าร้าน — QrBarcodeController::vinyl
 | ตัวแปร: $vinyl ['shops' => ร้านของสมาชิกที่ล็อกอิน, 'pick' => ลำดับร้านที่เลือกก่อน, 'assets' => ภาพ]
 | วาดและทำไฟล์ในเบราว์เซอร์ทั้งหมด (public/theme-nova/member/vinyl-banner.js) ผังตาม docs/promo/vinyl-partner-shop
 --}}
@extends('layouts.user-nova')

@section('title', 'ป้ายไวนิลหน้าร้าน')

@section('content')
@include('frontend.qr-barcode.partials.base')
@php
    $vbAsset = fn (string $f) => asset('theme-nova/'.$f).'?v='.filemtime(public_path('theme-nova/'.$f));
@endphp
@push('styles')
    <link rel="stylesheet" href="{{ $vbAsset('member/business-card.css') }}">
    <link rel="stylesheet" href="{{ $vbAsset('member/vinyl-banner.css') }}">
@endpush

@if(empty($vinyl['shops']))
    <div class="qs">
        <header class="qs-head"><div><h1>ป้ายไวนิลหน้าร้าน</h1><p>ป้ายติดหน้าร้านที่มีชื่อร้านและ QR ให้ลูกค้าสแกนเข้าร้านคุณ</p></div></header>
        <div class="nvm-card vb-empty">
            <p>บัญชีนี้ยังไม่มีร้าน เปิดร้านก่อน แล้วกลับมาดาวน์โหลดป้ายได้ที่หน้านี้</p>
            <div>
                <a class="nvm-btn nvm-btn--gold" href="{{ route('taladsod.register-seller') }}"><svg class="nvm-ico"><use href="#nvm-i-basket"/></svg>เปิดร้านตลาดไทยพร้อม</a>
                <a class="nvm-btn nvm-btn--line" href="{{ route('user.seller-apply.index') }}"><svg class="nvm-ico"><use href="#nvm-i-store"/></svg>เปิดร้าน e-commerce</a>
            </div>
        </div>
    </div>
@else
    <script type="application/json" id="vinyl-config">{!! json_encode($vinyl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

    <div class="qs" x-data="vinylBanner">
        <header class="qs-head">
            <div>
                <h1>ป้ายไวนิลหน้าร้าน</h1>
                <p>ชื่อร้านและ QR ของคุณอยู่บนป้ายแล้ว เลือกขนาด ดาวน์โหลด แล้วส่งร้านพิมพ์ได้เลย</p>
            </div>
            <div class="qs-head__acts">
                <a class="nvm-btn nvm-btn--line" href="{{ route('qr-barcode.index') }}"><svg class="nvm-ico"><use href="#nvm-i-qr"/></svg>สตูดิโอ QR</a>
            </div>
        </header>

        <div class="vb-grid">
            <section class="nvm-card vb-view" data-tour="marketing.vinyl.preview">
                <div class="vb-frame" :class="'vb-frame--' + size">
                    <canvas x-ref="preview" role="img" :aria-label="'ตัวอย่างป้าย ' + meta().label + ' ของร้าน ' + current().name"></canvas>
                    <div class="vb-state" x-show="loading">กำลังเตรียมป้าย</div>
                    <div class="vb-state" x-show="failed" x-cloak>
                        <span>โหลดภาพของป้ายไม่สำเร็จ ตรวจอินเทอร์เน็ตแล้วลองใหม่</span>
                        <button type="button" class="nvm-btn nvm-btn--gold" @click="start()">ลองใหม่</button>
                    </div>
                </div>
                <p class="vb-cap">ภาพตัวอย่างบนจอ ไฟล์ที่ดาวน์โหลดคมกว่านี้และเป็นขนาดจริง</p>
            </section>

            <aside class="nvm-card vb-side">
                <template x-if="shops.length > 1">
                    <div class="vb-pick" data-tour="marketing.vinyl.shop" role="radiogroup" aria-label="ร้าน">
                        <template x-for="(s, i) in shops" :key="s.key">
                            <button type="button" role="radio" :aria-checked="shop === i" :class="shop === i && 'is-on'" :disabled="!! busy" @click="pickShop(i)"><b x-text="s.name"></b><small x-text="s.kind"></small></button>
                        </template>
                    </div>
                </template>

                <h2>ขนาดป้าย (กว้าง × สูง)</h2>
                <div class="vb-pick" data-tour="marketing.vinyl.size" role="radiogroup" aria-label="ขนาดป้าย">
                    <template x-for="s in sizes" :key="s.id">
                        <button type="button" role="radio" :aria-checked="size === s.id" :class="size === s.id && 'is-on'" :disabled="!! busy" @click="pickSize(s.id)"><b x-text="s.label"></b><small x-text="s.hint"></small></button>
                    </template>
                </div>

                <p class="vb-warn" x-show="! current().live" x-cloak x-text="current().hint + ' ยังดาวน์โหลดป้ายไม่ได้ เพราะลูกค้าสแกนแล้วจะเข้าร้านไม่ได้'"></p>

                <button type="button" class="nvm-btn nvm-btn--gold" data-tour="marketing.vinyl.pdf" :disabled="loading || failed || !! busy || ! current().live" @click="download('pdf')"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg><span x-text="busy === 'pdf' ? 'กำลังทำไฟล์ รอสักครู่' : 'ดาวน์โหลด PDF ส่งร้านพิมพ์'"></span></button>
                <button type="button" class="nvm-btn nvm-btn--line" data-tour="marketing.vinyl.jpg" :disabled="loading || failed || !! busy || ! current().live" @click="download('jpg')"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg><span x-text="busy === 'jpg' ? 'กำลังทำไฟล์ รอสักครู่' : 'ดาวน์โหลดรูป JPG'"></span></button>
                <p class="vb-warn" x-show="note" x-cloak x-text="note"></p>

                <ul class="vb-tips" data-tour="marketing.vinyl.tips">
                    <li>สั่งพิมพ์ขนาดจริง 100% ห้ามยืดให้พอดีแผ่น</li>
                    <li>ตาไก่ใส่ที่มุมและตามขอบ ห่างขอบราว 2 ซม.</li>
                    <li>ให้ร้านพิมพ์ลองพิมพ์ชิ้นเล็กดูสีก่อนสั่งจำนวนมาก</li>
                    <li>ได้ป้ายแล้วลองสแกนด้วยมือถืออีกเครื่องก่อนแขวน</li>
                </ul>
                <p class="vb-link">QR พาไปที่ <span x-text="current().url"></span></p>
            </aside>
        </div>

        @include('user.partials.card-ready-modal', ['readyAlt' => 'ป้ายที่สร้างเสร็จแล้ว'])
    </div>

    @push('scripts')
        @foreach(['vendor/qr-libs.js', 'member/qr-art.js', 'member/card-export.js', 'member/business-card-print.js', 'member/vinyl-banner.js'] as $vbFile)
            <script src="{{ $vbAsset($vbFile) }}"></script>
        @endforeach
    @endpush
@endif
@endsection
