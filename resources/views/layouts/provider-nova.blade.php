{{--
 |----------------------------------------------------------------------------
 | Provider Layout — แผงผู้รับงานช่างและบริการ /provider (แยกจากหน้าสมาชิก)
 |----------------------------------------------------------------------------
 | เปลือกโนวาชุดเดียวกับ layouts.user-nova แต่เมนูข้าง แถบล่างมือถือ และช่องค้นหาเป็นของผู้รับงาน
 |   - เมนู: config/menus.php['provider'] (เปลี่ยนตามขั้นของใบสมัคร)
 |   - แถบล่างมือถือ: App\Support\ProviderPanel::tabs()
 |   - หน้าปัด การ์ดงาน และฟอร์มใช้สไตล์ชุดเดียวกับแผงไรเดอร์ (rider.css) ส่วนเสริมอยู่ที่ provider.css
 |
 | การใช้งาน:  @extends('layouts.provider-nova')  →  @section('content') ... @endsection
 --}}
@extends('layouts.user-nova', ['nvmArea' => 'provider'])

@push('styles')
    @foreach(['rider.css', 'provider.css'] as $nvmPanelCss)
        <link rel="stylesheet" href="{{ asset('theme-nova/member/'.$nvmPanelCss) }}?v={{ filemtime(public_path('theme-nova/member/'.$nvmPanelCss)) }}">
    @endforeach
@endpush
