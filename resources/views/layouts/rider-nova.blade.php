{{--
 |----------------------------------------------------------------------------
 | Rider Layout — แผงไรเดอร์ /rider (แยกจากหน้าสมาชิก)
 |----------------------------------------------------------------------------
 | เปลือกโนวาชุดเดียวกับ layouts.user-nova แต่เมนูข้าง แถบล่างมือถือ กระเป๋า และช่องค้นหาเป็นของไรเดอร์ทั้งหมด
 |   - เมนู: config/menus.php['rider'] (เปลี่ยนตามขั้นการสมัคร)
 |   - แถบล่างมือถือ: App\Support\RiderPanel::tabs()
 |   - สไตล์เฉพาะไรเดอร์: public/theme-nova/member/rider.css (โหลดที่นี่ที่เดียว)
 |
 | การใช้งาน:  @extends('layouts.rider-nova')  →  @section('content') ... @endsection
 --}}
@extends('layouts.user-nova', ['nvmArea' => 'rider'])

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/rider.css') }}?v={{ filemtime(public_path('theme-nova/member/rider.css')) }}">
@endpush
