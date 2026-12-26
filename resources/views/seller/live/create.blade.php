{{--
 | หลังร้าน: สร้างไลฟ์ใหม่ (ธีม V4)
 | ตัวแปรจาก Seller\LiveController@create: $liveEnabled
 --}}
@extends('layouts.seller-v4')

@section('title', 'สร้างไลฟ์ใหม่')

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-kit.header title="สร้างไลฟ์ใหม่" icon="🎥" crumb="ร้านค้า · ไลฟ์สด"
                         subtitle="บันทึกแล้วเลือกสินค้าและราคาไลฟ์ต่อได้ทันที — การเริ่มออกอากาศทำจากแอปบนมือถือ">
        <a href="{{ route('seller.live.index') }}" class="tp-btn tp-btn-sm">← ไลฟ์ทั้งหมด</a>
    </x-seller-kit.header>

    @if(! $liveEnabled)
        <div class="tp-card" role="status" style="padding:14px 18px; border-left:4px solid var(--tp-warn, #d9a441); font-size:13px;">
            ระบบไลฟ์สดยังไม่เปิดให้บริการ จึงยังสร้างไลฟ์ไม่ได้
        </div>
    @endif

    <x-seller-kit.errors />

    @include('seller.live.partials.form', [
        'live' => null,
        'action' => route('seller.live.store'),
        'method' => 'POST',
        'submitLabel' => '🎥 สร้างไลฟ์',
    ])
</div>
@endsection
