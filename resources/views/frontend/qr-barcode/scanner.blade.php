{{-- สแกน QR และบาร์โค้ด — อ่านบนเครื่องผู้ใช้ ไม่ส่งผลสแกนไปเซิร์ฟเวอร์ (public/theme-nova/member/qr-scan.js) --}}
@extends(auth()->check() ? 'layouts.user-nova' : 'layouts.app')

@section('title', 'สแกน QR')

@section('content')
@include('frontend.qr-barcode.partials.base')
<div @class(['qs', 'qs--guest' => ! auth()->check()]) x-data="qrScan">
    <header class="qs-head">
        <div><h1>สแกน QR และบาร์โค้ด</h1><p>อ่านบนเครื่องของคุณเอง ผลสแกนไม่ถูกส่งไปไหน</p></div>
        <div class="qs-head__acts"><a class="nvm-btn nvm-btn--gold" href="{{ route('qr-barcode.index') }}"><svg class="nvm-ico"><use href="#nvm-i-qr"/></svg>สร้าง QR</a></div>
    </header>

    <div class="qs-scan">
        <section class="nvm-card qs-box">
            <div class="qs-cam" data-tour="marketing.qr-scan.camera">
                <video x-ref="video" autoplay playsinline muted x-show="state === 'on'" x-cloak aria-label="ภาพจากกล้อง"></video>
                <span class="qs-cam__aim" x-show="state === 'on'" x-cloak aria-hidden="true"></span>
                <div class="qs-cam__msg" x-show="state !== 'on'">
                    <img src="{{ asset('images/qr/icons/barcode.webp') }}" alt="">
                    <span x-text="{
                        idle: 'หันกล้องหา QR หรือบาร์โค้ด ระบบอ่านให้เอง',
                        opening: 'กำลังเปิดกล้อง',
                        denied: 'ยังไม่ได้อนุญาตให้ใช้กล้อง กดไอคอนรูปแม่กุญแจข้างที่อยู่เว็บ เลือกอนุญาตกล้อง แล้วลองใหม่',
                        none: 'ไม่พบกล้องในเครื่องนี้ ใช้รูปภาพแทนได้เลย',
                        failed: 'เปิดกล้องไม่สำเร็จ ปิดแอปอื่นที่ใช้กล้องอยู่แล้วลองใหม่',
                    }[state]">หันกล้องหา QR หรือบาร์โค้ด ระบบอ่านให้เอง</span>
                    <button type="button" class="nvm-btn nvm-btn--gold" x-show="state !== 'opening'" @click="start()"><svg class="nvm-ico"><use href="#nvm-i-camera"/></svg><span x-text="state === 'idle' ? 'เปิดกล้อง' : 'ลองใหม่'">เปิดกล้อง</span></button>
                </div>
            </div>
            <div class="qs-row" x-show="state === 'on'" x-cloak>
                <button type="button" class="nvm-btn nvm-btn--line" @click="stop()">ปิดกล้อง</button>
                <button type="button" class="nvm-btn nvm-btn--line" x-show="many" @click="flip()"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>สลับกล้อง</button>
            </div>
        </section>

        <div class="qs-show__col">
            <section class="nvm-card qs-box" x-show="result" x-cloak x-ref="result" data-tour="marketing.qr-scan.result" aria-live="polite">
                <h2>อ่านได้แล้ว</h2>
                <span class="nvm-pill nvm-pill--gold" x-text="kind()[2]"></span>
                <pre class="qs-result" x-text="result"></pre>
                <div class="qs-row">
                    <button type="button" class="nvm-btn nvm-btn--gold" x-show="canOpen()" @click="open()"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg><span x-text="openText()"></span></button>
                    <button type="button" class="nvm-btn nvm-btn--gold" x-show="wifiPass()" @click="copy(wifiPass())">คัดลอกรหัส WiFi</button>
                    <button type="button" class="nvm-btn nvm-btn--line" @click="copy(result)"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอก</button>
                    <button type="button" class="nvm-btn nvm-btn--line" @click="start()">สแกนใหม่</button>
                </div>
                <p class="nvm-note" x-show="kind()[0] === 'url'"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ดูชื่อเว็บก่อนเปิดทุกครั้ง และอย่ากรอกรหัสผ่านในเว็บที่ไม่รู้จัก</p>
            </section>

            <section class="nvm-card qs-box">
                <h2>อ่านจากรูปภาพ</h2>
                <label class="qs-drop" data-tour="marketing.qr-scan.image" :class="over && 'is-over'" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="file($event.dataTransfer.files)">
                    <svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>
                    <b x-text="reading ? 'กำลังอ่าน' : 'เลือกรูป หรือลากมาวางตรงนี้'">เลือกรูป หรือลากมาวางตรงนี้</b>
                    <small>ใช้ภาพหน้าจอหรือรูปถ่ายป้ายก็ได้</small>
                    <input type="file" class="nvm-sr" x-ref="file" accept="image/*" @change="file($event.target.files)">
                </label>
            </section>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('theme-nova/member/qr-scan.js') }}?v={{ filemtime(public_path('theme-nova/member/qr-scan.js')) }}"></script>
@endpush
