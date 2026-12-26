@extends('layouts.seller-v4')

@section('title', 'รับชำระเงินตรง - SMS Payment Gateway')

{{-- หน้าภาพรวม "รับชำระเงินตรง" — ย้ายจากเปลือก Arrow X มาเปลือกร้านค้า (โนวา) 2026-12-18 ข้อมูล/ลิงก์เหมือนเดิม --}}
@php
    $smsHasAccess = (bool) ($status['has_access'] ?? false);
    $smsBankCount = \App\Models\SmsGatewayBankAccount::where('store_id', $store->id)->where('is_active', true)->count();
    $smsSteps = [
        ['1', 'ดาวน์โหลดแอป SMS Checker', 'ติดตั้งแอปบนมือถือ Android ที่รับ SMS จากธนาคาร', $downloadUrl, '⬇️ ดาวน์โหลด APK', true],
        ['2', 'เพิ่มอุปกรณ์ + สแกน QR Code', 'สร้างอุปกรณ์ใหม่แล้วสแกน QR Code ด้วยแอปเพื่อจับคู่', route('seller.sms-gateway.devices'), 'จัดการอุปกรณ์ →', false],
        ['3', 'ตั้งค่าบัญชีธนาคาร', 'เพิ่มบัญชีธนาคารที่ลูกค้าจะโอนเงินเข้าโดยตรง', route('seller.sms-gateway.bank-accounts'), 'จัดการบัญชีธนาคาร →', false],
        ['✓', 'พร้อมรับชำระเงิน!', 'เมื่อลูกค้าโอนเงิน แอป SMS Checker จะส่ง SMS ไปยืนยันที่เซิร์ฟเวอร์อัตโนมัติ', null, null, false],
    ];
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-v4.header title="รับชำระเงินตรง" subtitle="จัดการระบบรับชำระเงินเข้าบัญชีร้านค้าของคุณโดยตรง ผ่านแอป SMS Checker" icon="🏦" />

    @include('seller.sms-gateway.partials.flash')

    {{-- สถานะ Enterprise --}}
    <div class="tp-card" style="padding:18px 22px; background:linear-gradient(120deg, color-mix(in srgb, var(--accent1) 26%, transparent), transparent 75%);">
        <div style="display:flex; align-items:center; gap:12px;">
            <span class="tp-tile" style="width:44px; height:44px; border-radius:13px; font-size:20px;">👑</span>
            <div>
                <h2 class="tp-section-h" style="margin:0;">Enterprise Package</h2>
                <p style="color:var(--ink2); font-size:13.5px; margin:3px 0 0;">ร้านค้าของคุณมีสิทธิ์รับชำระเงินเข้าบัญชีตนเองได้โดยตรง</p>
            </div>
        </div>
    </div>

    {{-- ตัวเลขสรุป --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px;" data-tour="shop.sms.stats">
        <div class="tp-card" style="padding:18px 20px;">
            <div style="font-size:12.5px; color:var(--ink2); font-weight:600;">อุปกรณ์ที่ใช้งาน</div>
            <div class="tp-num" style="font-size:28px; font-weight:800; color:var(--ink); margin-top:2px;">{{ $status['current_devices'] ?? 0 }}</div>
            <a href="{{ route('seller.sms-gateway.devices') }}" style="font-size:13px; font-weight:700; color:var(--deep1); text-decoration:none;">จัดการอุปกรณ์ →</a>
        </div>
        <div class="tp-card" style="padding:18px 20px;">
            <div style="font-size:12.5px; color:var(--ink2); font-weight:600;">บัญชีธนาคาร</div>
            <div class="tp-num" style="font-size:28px; font-weight:800; color:var(--ink); margin-top:2px;">{{ $smsBankCount }}</div>
            <a href="{{ route('seller.sms-gateway.bank-accounts') }}" style="font-size:13px; font-weight:700; color:var(--deep1); text-decoration:none;">จัดการบัญชี →</a>
        </div>
        <div class="tp-card" style="padding:18px 20px;">
            <div style="font-size:12.5px; color:var(--ink2); font-weight:600;">สถานะระบบ</div>
            <div style="display:flex; align-items:center; gap:8px; margin-top:8px;">
                <span style="width:11px; height:11px; border-radius:50%; background:{{ $smsHasAccess ? '#5aa07e' : '#d9534f' }};"></span>
                <span style="font-size:17px; font-weight:700; color:var(--ink);">{{ $smsHasAccess ? 'พร้อมใช้งาน' : 'ยังไม่เปิดใช้' }}</span>
            </div>
        </div>
    </div>

    {{-- ขั้นตอนการตั้งค่า --}}
    <div class="tp-card" style="padding:20px 22px;" data-tour="shop.sms.steps">
        <h3 class="tp-section-h" style="margin:0 0 16px;">ขั้นตอนการตั้งค่า</h3>
        <div style="display:flex; flex-direction:column; gap:16px;">
            @foreach($smsSteps as [$smsNo, $smsTitle, $smsText, $smsUrl, $smsBtn, $smsNewTab])
                <div style="display:flex; gap:14px;">
                    <span class="tp-tile" style="width:38px; height:38px; border-radius:50%; font-size:15px; font-weight:800; flex:none;">{{ $smsNo }}</span>
                    <div style="flex:1; min-width:0;">
                        <h4 style="font-weight:700; color:var(--ink); margin:0; font-size:14.5px;">{{ $smsTitle }}</h4>
                        <p style="font-size:13px; color:var(--ink2); margin:3px 0 {{ $smsUrl ? '9px' : '0' }};">{{ $smsText }}</p>
                        @if($smsUrl)
                            <a href="{{ $smsUrl }}" @if($smsNewTab) target="_blank" rel="noopener" @endif
                               class="tp-btn {{ $smsNewTab ? 'tp-btn-primary' : '' }}" style="display:inline-flex; align-items:center; gap:6px; padding:8px 15px; font-size:13px; font-weight:700; text-decoration:none;">{{ $smsBtn }}</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- คำอธิบายระบบ --}}
    <div class="tp-card" data-tour="shop.sms.how" style="padding:18px 22px; background:color-mix(in srgb, #5689b8 9%, transparent); border:1px solid color-mix(in srgb, #5689b8 26%, transparent);">
        <h3 style="font-weight:800; color:var(--ink); margin:0 0 8px; font-size:15px;">ระบบทำงานอย่างไร?</h3>
        <ul style="font-size:13.5px; color:var(--ink2); margin:0; padding-left:20px; list-style:disc; display:flex; flex-direction:column; gap:4px;">
            <li>ลูกค้าสั่งซื้อสินค้าและเลือกโอนเงินเข้าบัญชีร้านคุณ</li>
            <li>ลูกค้าโอนเงินไปยังบัญชีธนาคารที่คุณตั้งค่าไว้</li>
            <li>ธนาคารส่ง SMS แจ้งเตือนมายังมือถือที่ติดตั้งแอป SMS Checker</li>
            <li>แอปส่งข้อมูล SMS ไปยืนยันที่เซิร์ฟเวอร์โดยอัตโนมัติ</li>
            <li>ระบบจับคู่ยอดเงินและยืนยันคำสั่งซื้อให้ทันที</li>
        </ul>
    </div>
</div>
@endsection
