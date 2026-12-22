{{--
 | Admin Layout V4 — ตอนนี้เป็นตัวห่อของ layouts/admin-royal (แนว C กรมท่า-ทอง)
 |
 | หน้าหลังบ้านที่ใช้คลาส .tp-* เดิมยัง @extends ไฟล์นี้ได้ต่อ
 | หน้าตาของ .tp-* ในหลังบ้านอยู่ที่ resources/css/admin-royal-skin.css
 | (หน้าสมาชิก/ผู้ขายที่ใช้ theme-v4 โดยตรงไม่เกี่ยวกับไฟล์นี้)
 |
 | หน้าใหม่ให้ใช้ @extends('layouts.admin-royal') กับ <x-royal.*> แทน
 --}}
@extends('layouts.admin-royal')

@section('flash', 'toast')
