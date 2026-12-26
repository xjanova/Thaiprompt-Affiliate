@extends('layouts.seller-v4')

@section('title', 'การตลาด')

{{-- หน้าแจ้ง "กำลังพัฒนา" — ย้ายจากเปลือก Arrow X มาเปลือกร้านค้า (โนวา) 2026-12-18 ข้อความเดิมทุกคำ --}}
@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">
    <x-seller-v4.header title="เครื่องมือการตลาด" icon="📢" />

    <div class="tp-card" style="padding:48px 24px; text-align:center;">
        <div style="font-size:56px; line-height:1; margin-bottom:14px;">📢</div>
        <p style="color:var(--ink); font-size:17px; font-weight:700; margin:0;">ระบบการตลาดกำลังพัฒนา</p>
        <p style="color:var(--ink2); font-size:13.5px; margin:8px 0 0;">คุณสามารถจัดการแคมเปญการตลาดและโปรโมชั่นของคุณได้ที่นี่ในอนาคต</p>
    </div>
</div>
@endsection
