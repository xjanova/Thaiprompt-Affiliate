{{--
  น้อง Eve บนเลย์เอาต์ที่เดิมไม่มีเธอ (ตลาดไทยพร้อม เข้าสู่ระบบ ติดต่อเรา บอทแชท ฯลฯ)
  - แสดงเฉพาะหน้าที่มีบทสอน (resources/eve-tours) → หน้าอื่นที่ใช้เลย์เอาต์เดียวกันไม่มีปุ่มลอยเพิ่ม
  - หน้าไหนใส่ <x-eve.widget> เองอยู่แล้ว จะไม่ใส่ซ้ำ (x-eve.tour ปัก eve.on ไว้ในคำขอนี้)
  - แอดมินปิดน้อง Eve ฝั่งหน้าร้านได้ที่ ตั้งค่าน้อง Eve เหมือนเดิม (surface = storefront)
--}}
@props(['surface' => 'storefront', 'mobileOffset' => 18])
@php
    $evePageHasLesson = false;
    try {
        $evePageHasLesson = ! request()->attributes->get('eve.on')
            && app(\App\Services\Eve\EveTourCatalog::class)->forRoute(\Illuminate\Support\Facades\Route::currentRouteName()) !== [];
    } catch (\Throwable $e) {
        report($e);   // คลังบทสอนมีปัญหา = ไม่แสดงน้อง Eve หน้าเว็บต้องเปิดได้ตามปกติ
    }
@endphp
@if ($evePageHasLesson)
    <x-eve.widget :surface="$surface" :mobile-offset="$mobileOffset" />
@endif
