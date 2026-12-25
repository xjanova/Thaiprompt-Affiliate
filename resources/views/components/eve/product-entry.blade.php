{{--
  แบนเนอร์ "ให้น้อง Eve ลงสินค้าให้" ในหน้าลงสินค้าของร้าน — กดแล้วเปิดแชทพร้อมการ์ดลงสินค้าของร้านนั้น
  ไม่แสดงเมื่อแอดมินปิดฟีเจอร์ หรือปิดน้อง Eve ในพื้นที่นั้น (ไม่มีแชทให้เปิด)

  <x-eve.product-entry channel="shop|fresh" surface="seller|user" />
--}}
@props(['channel', 'surface'])

@if (\App\Services\Eve\Product\EveProductAccess::enabled() && \App\Services\Eve\EveConfig::enabledFor($surface))
    @php
        $eveFee = \App\Services\Eve\Product\EveProductAccess::fee();
        $eveEntryName = (string) \App\Services\Eve\EveConfig::get('assistant_name');
    @endphp
    <link rel="stylesheet" href="{{ asset('eve/eve-product.css') }}?v={{ @filemtime(public_path('eve/eve-product.css')) ?: 1 }}">
    <section {{ $attributes->merge(['class' => 'evp-entry']) }} aria-label="ให้ {{ $eveEntryName }} ลงสินค้าให้">
        <x-eve.avatar :size="56" crop class="evp-entry-ava" />
        <div class="evp-entry-txt">
            <b>ถ่ายรูปมา ให้ {{ $eveEntryName }} ลงสินค้าให้</b>
            <span>บอกต้นทุนกับกำไรที่อยากได้ Eve คิดราคา แต่งรูป ใส่ตัวเลือกเสริมให้ {{ $eveFee > 0 ? 'ครั้งละ '.\App\Services\Eve\Product\EveProductBilling::baht($eveFee).' หักเมื่อคุณกด OK เท่านั้น' : 'ใช้ฟรี' }}</span>
        </div>
        <button type="button" onclick="window.dispatchEvent(new CustomEvent('eve-product:start', { detail: { channel: '{{ $channel === 'fresh' ? 'fresh' : 'shop' }}' } }))">ให้ Eve ช่วยลงสินค้า</button>
    </section>
@endif
