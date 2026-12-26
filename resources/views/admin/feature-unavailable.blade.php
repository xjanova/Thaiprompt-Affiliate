{{--
 | หน้า "ฟีเจอร์นี้ยังไม่เปิดให้บริการ" ของหลังบ้าน
 | ใช้แทนหน้าที่ไม่เคยมี view (เดิมเปิดแล้วเจอ 500) สำหรับฟีเจอร์ที่ยังไม่พร้อมเปิดตัว
 | ตัวแปร (ไม่บังคับ): $featureName, $reason, $backUrl, $backLabel
 --}}
@extends('layouts.admin-royal')

@section('title', 'ยังไม่เปิดให้บริการ')

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="ฟีเจอร์นี้ยังไม่เปิดให้บริการ" icon="fa-helmet-safety" :sub="$featureName ?? null" />
    <div class="tr-card">
        <div class="tr-card-body text-center py-12">
            <x-royal.empty :title="$featureName ?? 'ยังไม่เปิดให้บริการ'" icon="fa-helmet-safety"
                :text="$reason ?? 'ส่วนนี้กำลังปรับปรุงให้พร้อมใช้งานจริง ระหว่างนี้ใช้เมนูอื่นในหลังบ้านได้ตามปกติ'" />
            <a href="{{ $backUrl ?? route('admin.dashboard') }}" class="tr-btn tr-btn-primary"><i class="fas fa-arrow-left"></i> {{ $backLabel ?? 'กลับแดชบอร์ด' }}</a>
        </div>
    </div>
</div>
@endsection
