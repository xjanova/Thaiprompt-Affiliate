{{--
    เสียงเตือนออเดอร์ใหม่ / ไรเดอร์มาถึง บนหน้าเต็มจอของแคชเชียร์ (หน้าเหล่านี้ไม่ได้ใช้ layout ร้าน)
    วางก่อนปิด body · $selling = true: หน้าขาย (เต็มจอ มีตะกร้าค้างอยู่) วางระหว่างหัวหน้าจอกับหน้าต่างชำระเงิน

    - mousedown.prevent: แตะกล่องเตือนแล้วช่องสแกนบาร์โค้ดยังรับการสแกนต่อ
    - อยู่ใต้หน้าต่างชำระเงิน/ลงเวลา/ลิ้นชักเสมอ
--}}
@php $selling = $selling ?? false; @endphp
<style>
    [x-cloak] { display: none !important; }
    @media print { .no-print { display: none !important; } }
    @if($selling)
    /* จอแคบ: ล่างจอเป็นปุ่มชำระเงิน ซ้ายจอเป็นช่องสแกน → ย้ายกล่องเตือนไปทับชื่อเครื่องบนหัวหน้าจอ (ไม่มีปุ่มตรงนั้น) */
    @media (max-width: 767px) {
        #pos-order-alert > div { top: 4px; bottom: auto !important; left: 84px; max-width: 196px; gap: 4px; z-index: 50; }
        #pos-order-alert .opacity-70 { display: none; }
    }
    @endif
</style>
@unless($selling)
    {{-- ที่ว่างท้ายหน้า: เลื่อนสุดแล้วกล่องเตือนไม่ทับปุ่มของหน้า --}}
    <div class="h-56 md:h-24 no-print" aria-hidden="true"></div>
@endunless
<div id="pos-order-alert" class="no-print" x-data @mousedown.prevent>
    <x-seller.order-alert />
</div>
<div class="no-print fixed top-4 left-1/2 -translate-x-1/2 z-50 w-max max-w-[90vw] rounded-xl border border-gray-600 bg-gray-900 px-4 py-3 text-sm font-medium text-white shadow-lg"
     role="status" x-data="{ text: '', timer: null }" x-show="text" x-text="text" x-cloak
     @notify.window="text = $event.detail.message; clearTimeout(timer); timer = setTimeout(() => text = '', 6000)"></div>
@if($selling)
    <script>
        // เปิดดูออเดอร์ในแท็บใหม่ — รายการที่กำลังขายต้องไม่หาย
        document.querySelectorAll('#pos-order-alert a').forEach((link) => { link.target = '_blank'; link.rel = 'noopener'; });
    </script>
@endif
