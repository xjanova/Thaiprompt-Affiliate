{{--
 | แผง CEO และแผงผู้จัดการเขต (แยกจากหน้าสมาชิก) — เปลือกโนวาชุดเดียวกับ layouts.user-nova
 |   - เมนู: config/menus.php['ceo'] และ ['zone'] · แถบล่างมือถือและสิทธิ์: App\Support\LeadershipPanel
 | การใช้งาน: @extends('layouts.leadership-nova', ['nvmArea' => 'ceo'])  หรือ 'zone'
 --}}
@extends('layouts.user-nova')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/leadership.css') }}?v={{ filemtime(public_path('theme-nova/member/leadership.css')) }}">
@endpush
