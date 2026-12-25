{{-- คลัง QR ของฉัน — รูปย่อวาดจากค่าการแต่ง (public/theme-nova/member/qr-library.js) --}}
@extends('layouts.user-nova')

@section('title', 'คลัง QR ของฉัน')

@php
    $qsTabs = ['all' => 'ทั้งหมด', 'product' => 'สินค้าและร้าน', 'link' => 'ลิงก์ติดตาม', 'plain' => 'QR ทั่วไป', 'barcode' => 'บาร์โค้ด', 'favorite' => 'ที่ปักดาว'];
    $qsNames = ['product' => 'สินค้า', 'shop' => 'หน้าร้าน', 'referral' => 'ลิงก์ชวน', 'url' => 'ลิงก์เว็บ', 'line' => 'LINE', 'wifi' => 'WiFi', 'phone' => 'เบอร์โทร', 'vcard' => 'นามบัตร', 'map' => 'แผนที่', 'text' => 'ข้อความ', 'email' => 'อีเมล', 'sms' => 'SMS'];
@endphp

@section('content')
@include('frontend.qr-barcode.partials.base')
<script type="application/json" id="qr-library-config">{!! json_encode($studio + ['rows' => $rows], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

<div class="qs" x-data="qrLibrary">
    <header class="qs-head">
        <div><h1>คลัง QR ของฉัน</h1><p>แก้แบบ โหลดใหม่ และดูยอดสแกนได้ตลอด</p></div>
        <div class="qs-head__acts">
            <a class="nvm-btn nvm-btn--line" href="{{ route('qr-barcode.scanner') }}"><svg class="nvm-ico"><use href="#nvm-i-camera"/></svg>สแกน</a>
            <a class="nvm-btn nvm-btn--gold" href="{{ route('qr-barcode.index') }}"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>สร้าง QR ใหม่</a>
        </div>
    </header>

    @if($totals['codes'] > 0)
        <div class="qs-sum">
            <div><b class="nvm-num">{{ number_format($totals['codes']) }}</b><span>QR ในคลัง</span></div>
            <div><b class="nvm-num">{{ number_format($totals['links']) }}</b><span>ลิงก์ติดตาม</span></div>
            <div><b class="nvm-num">{{ number_format($totals['scans']) }}</b><span>ครั้งที่ถูกสแกน</span></div>
        </div>

        <div class="qs-tools">
            <nav class="qs-tabs" data-tour="marketing.qr-library.filter" aria-label="กรองคลัง">
                @foreach($qsTabs as $id => $name)
                    <a href="{{ route('qr-barcode.library', array_filter(['show' => $id === 'all' ? null : $id, 'q' => $keyword])) }}" @class(['is-on' => $filter === $id]) @if($filter === $id) aria-current="page" @endif>{{ $name }}</a>
                @endforeach
            </nav>
            <form class="qs-find" method="get" action="{{ route('qr-barcode.library') }}" role="search">
                <svg class="nvm-ico"><use href="#nvm-i-search"/></svg>
                @if($filter !== 'all')<input type="hidden" name="show" value="{{ $filter }}">@endif
                <input type="search" name="q" value="{{ $keyword }}" maxlength="80" placeholder="ค้นหาชื่อ" aria-label="ค้นหาในคลัง">
            </form>
        </div>
    @endif

    @if($rows === [])
        <div class="nvm-card nvm-empty">
            <img src="{{ asset('images/qr/icons/'.($totals['codes'] > 0 ? 'link' : 'shop').'.webp') }}" alt="">
            @if($totals['codes'] > 0)
                <b>ไม่พบ QR ที่ตรงกับที่ค้นหา</b>ลองคำอื่น หรือดูทั้งหมด<br>
                <a class="nvm-btn nvm-btn--line" href="{{ route('qr-barcode.library') }}">ดูทั้งหมด</a>
            @else
                <b>ยังไม่มี QR ในคลัง</b>เลือกสินค้าในร้านแล้วกดเก็บเข้าคลัง จะเห็นยอดสแกนของแต่ละชิ้นที่นี่<br>
                <a class="nvm-btn nvm-btn--gold" href="{{ route('qr-barcode.index') }}">สร้าง QR แรก</a>
            @endif
        </div>
    @else
        <div class="qs-cards">
            <template x-for="r in rows" :key="r.id">
                <article class="nvm-card qs-code" data-tour="marketing.qr-library.card" :class="r.is_dynamic && ! r.is_active && 'is-closed'">
                    <div class="qs-code__pic">
                        <canvas :data-id="r.id" width="240" height="240" role="img" :aria-label="'ภาพ ' + r.title"></canvas>
                        <span class="qs-code__off" x-show="r.is_dynamic && ! r.is_active">ปิดลิงก์อยู่</span>
                        <button type="button" class="qs-code__star" :class="r.is_favorite && 'is-on'" :aria-pressed="r.is_favorite" :aria-label="r.is_favorite ? 'เอาดาวออก' : 'ปักดาว'" @click="star(r)"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3.6 2.6 5.3 5.8.8-4.2 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L3.6 9.7l5.8-.8z"/></svg></button>
                    </div>
                    <h2><a :href="r.show_url" x-text="r.title"></a></h2>
                    <p class="qs-code__meta"><span x-text="r.type === 'barcode' ? r.format : ({{ Js::from($qsNames) }}[r.format] || 'QR')"></span><span x-text="r.created"></span><b x-show="r.is_dynamic" x-text="Number(r.scan_count).toLocaleString('th-TH') + ' สแกน'"></b></p>
                    <div class="qs-code__acts">
                        <a class="nvm-btn nvm-btn--gold nvm-btn--sm" :href="r.show_url" x-text="r.is_dynamic ? 'ดูสถิติ' : 'เปิดดู'"></a>
                        <a class="nvm-btn nvm-btn--line nvm-btn--sm" :href="'{{ route('qr-barcode.index') }}?edit=' + r.id">แก้แบบ</a>
                        <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm qs-del" :aria-label="'ลบ ' + r.title" @click="gone = r"><svg class="nvm-ico"><use href="#nvm-i-close"/></svg></button>
                    </div>
                </article>
            </template>
        </div>
        {{ $codes->links() }}
    @endif

    <div class="nvm-modal" :class="gone && 'is-open'" x-show="gone" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="qs-del-h" @click.self="gone = null" @keydown.escape.window="gone = null">
        <div class="nvm-card nvm-modal__box">
            <h2 id="qs-del-h">ลบ QR นี้</h2>
            <p x-text="gone ? (gone.is_dynamic ? 'ป้าย ' + gone.title + ' ที่พิมพ์ไปแล้วจะสแกนไม่ได้อีก และยอดสแกนจะหายไปด้วย กู้คืนไม่ได้' : 'ลบ ' + gone.title + ' ออกจากคลัง ป้ายที่พิมพ์ไปแล้วยังสแกนได้ตามเดิม') : ''"></p>
            <div class="nvm-filter__btns"><button type="button" class="nvm-btn nvm-btn--line" @click="gone = null">เก็บไว้</button><button type="button" class="nvm-btn nvm-btn--bad" :disabled="!! busy" @click="remove()"><span x-text="busy === 'remove' ? 'กำลังลบ' : 'ลบ'"></span></button></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @foreach(['vendor/qr-libs.js', 'member/qr-art.js', 'member/qr-library.js'] as $qsFile)
        <script src="{{ asset('theme-nova/'.$qsFile) }}?v={{ filemtime(public_path('theme-nova/'.$qsFile)) }}"></script>
    @endforeach
@endpush
