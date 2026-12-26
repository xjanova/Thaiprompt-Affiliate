{{--
 |----------------------------------------------------------------------------
 | Seller Layout V4 → วิ่งในเปลือกโนวาชุดเดียวกับฝั่งสมาชิกแล้ว (2026-12-18)
 |----------------------------------------------------------------------------
 | หน้าร้านค้าทุกหน้าที่ @extends('layouts.seller-v4') ได้แถบบน/เมนูข้าง/แถบล่างมือถือชุดโนวา
 | (layouts.user-nova, พื้นที่ 'seller') โดยไม่ต้องแก้หน้า — หลักเดียวกับ layouts.user-v4:
 |   - เนื้อหาในหน้ายังใช้คลาส tp-* + ตัวแปร V4 (--ink, --surf, --accent1, --inset-sm ...)
 |   - nvmV4Bridge=true → โหลด theme-v4.css + public/theme-nova/nova-v4-bridge.css ทับตัวแปรเป็นสีโนวา
 |   - nvmArea='seller' → เมนูจาก config/menus.php['seller'], ปักหมุด namespace 'seller',
 |     กระเป๋า/แจ้งเตือน/โปรไฟล์ชี้ route ของร้าน, แถบล่างมือถือชุดร้าน, น้อง Eve โหมดผู้ขาย
 |   - โหมดมืดใช้คีย์เดียวกับเดิม (localStorage tp_theme_v4.dark) จึงตรงกันทั้งฝั่งสมาชิกและร้าน
 |
 | หน้าไหนออกแบบใหม่เป็นโนวาเต็มแล้ว → เปลี่ยนเป็น @extends('layouts.seller-nova') ตรง ๆ
 | ส่วนเสริมเหมือนเดิม: @section('title') / @section('content') / @push('styles') / @push('scripts')
 --}}
@extends('layouts.user-nova', ['nvmV4Bridge' => true, 'nvmArea' => 'seller'])

{{-- 🔔 เสียงเตือนออเดอร์ใหม่/ไรเดอร์ถึง (ทุกหน้าของร้าน) --}}
@push('scripts')
    <x-seller.order-alert />
@endpush
