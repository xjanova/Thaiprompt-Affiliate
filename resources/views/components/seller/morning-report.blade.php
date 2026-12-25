{{-- เปิด/ปิดรายงานเช้าของเจ้าของร้านที่ล็อกอินอยู่ — ใช้ในแดชบอร์ดร้าน e-commerce และร้านตลาดไทยพร้อม (ธีมโนวา) --}}
@php $enabled = app(\App\Services\Shop\ShopMorningReport::class)->isEnabled((int) auth()->id()); @endphp
<section {{ $attributes->class('nvm-card nvm-box') }} aria-labelledby="morning-report-h">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Morning report</small><h2 id="morning-report-h">รายงานเช้า</h2></div>
        <span class="nvm-pill {{ $enabled ? 'nvm-pill--ok' : '' }}">{{ $enabled ? 'เปิดอยู่' : 'ปิดอยู่' }}</span>
    </div>
    <p class="nvm-help">ทุกเช้า 07:30 น. สรุปยอดเมื่อวาน ออเดอร์รอจัดการ และของใกล้หมด ส่งเป็นแจ้งเตือนในเว็บและแอป</p>
    <form method="POST" action="{{ route('taladsod.seller.morning-report') }}" class="nvm-gap-t">
        @csrf
        @method('PUT')
        <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
        <button type="submit" class="nvm-btn nvm-btn--line nvm-btn--sm">{{ $enabled ? 'ปิดรายงานเช้า' : 'เปิดรายงานเช้า' }}</button>
    </form>
</section>
