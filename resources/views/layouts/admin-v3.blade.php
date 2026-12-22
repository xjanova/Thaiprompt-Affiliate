{{--
 | Admin Layout V3 — ตอนนี้เป็นตัวห่อของ layouts/admin-royal (แนว C กรมท่า-ทอง)
 |
 | หน้าหลังบ้านชุดเดิมยัง @extends ไฟล์นี้ได้ต่อ แต่ไม่มีเมนู/แถบบนของตัวเองแล้ว
 | สไตล์พื้นฐานของช่องกรอก ปุ่ม และตารางในหน้าชุดนี้อยู่ที่ resources/css/admin-royal-skin.css
 |
 | หน้าใหม่ให้ใช้ @extends('layouts.admin-royal') กับ <x-royal.*> แทน
 --}}
@extends('layouts.admin-royal')

@section('flash', 'toast')
