@extends('layouts.seller-v4')

@section('title', 'อัพเกรดเป็น Enterprise - รับชำระเงินตรง')

{{-- ชวนอัพเกรด Enterprise (ร้านที่ยังไม่มีสิทธิ์รับชำระเงินตรง) — ย้ายจากเปลือก Arrow X มาเปลือกร้านค้า (โนวา) 2026-12-18
     ข้อความ/ตัวเลข/ลิงก์เหมือนเดิมทุกตัว --}}
@php
    $smsEntRate = $enterprise_package ? number_format($enterprise_package->commission_rate, 0).'%' : '5%';
    $smsTh = 'padding:12px 18px; font-size:12px; font-weight:700; color:var(--ink2);';
    $smsTd = 'padding:12px 18px; font-size:13.5px;';
    $smsYes = '<span style="color:#5aa07e; font-weight:800;">✔</span>';
    $smsNo = '<span style="color:#d9534f;">✖</span>';
    $smsRows = [
        ['รับชำระเงินตรง', $smsNo, $smsYes],
        ['จับคู่แอป SMS Checker', $smsNo, $smsYes],
        ['ยืนยันอัตโนมัติ', $smsNo, $smsYes],
        ['ค่าคอมมิชชั่น', e($current_package ? number_format($current_package->commission_rate, 0).'%' : '-'), e($smsEntRate)],
        ['สินค้า', e($current_package->max_products ?? 'จำกัด'), 'ไม่จำกัด'],
        ['คำสั่งซื้อ/เดือน', e($current_package->max_monthly_orders ?? 'จำกัด'), 'ไม่จำกัด'],
    ];
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px; max-width:980px; margin-inline:auto;">

    <x-seller-v4.header title="รับชำระเงินเข้าบัญชีตนเอง" subtitle="เพิ่มยอดขายด้วยระบบรับชำระเงินตรง พร้อมยืนยันอัตโนมัติ" icon="🏦" />

    {{-- ป้ายใหญ่ --}}
    <div class="tp-card" data-tour="shop.sms.promo" style="padding:26px 26px 28px; position:relative; overflow:hidden; background:linear-gradient(125deg, color-mix(in srgb, var(--accent1) 30%, transparent), transparent 78%);">
        <div aria-hidden="true" style="position:absolute; top:-8px; right:6px; font-size:110px; line-height:1; opacity:.12;">👑</div>
        <div style="position:relative;">
            <span class="tp-pill tp-pill-gold">Enterprise Package Only</span>
            <h2 style="font-size:clamp(19px,3.4vw,24px); font-weight:800; color:var(--ink); margin:12px 0 8px;">ปลดล็อคพลังเต็มของร้านคุณ</h2>
            <p style="color:var(--ink2); font-size:14px; margin:0 0 18px; max-width:640px;">
                ด้วยแพ็คเกจ Enterprise ร้านค้าของคุณสามารถรับชำระเงินเข้าบัญชีธนาคารตนเองได้โดยตรง
                พร้อมแอป SMS Checker ที่ยืนยันการโอนเงินอัตโนมัติ ไม่ต้องรอตรวจสอบ
            </p>
            <a href="{{ route('seller.packages') }}" class="tp-btn tp-btn-primary" style="display:inline-flex; align-items:center; gap:8px; padding:12px 24px; font-weight:800; text-decoration:none;">อัพเกรดเป็น Enterprise →</a>
        </div>
    </div>

    {{-- ประโยชน์ --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
        @foreach([
            ['💰', 'รับเงินทันที', 'ลูกค้าโอนเงินเข้าบัญชีคุณโดยตรง ไม่ต้องรอ platform หักค่าธรรมเนียม'],
            ['⚡', 'ยืนยันอัตโนมัติ', 'แอป SMS Checker ส่งข้อมูลยืนยันอัตโนมัติ ไม่ต้องอัพโหลดสลิปด้วยตนเอง'],
            ['📉', 'ค่าคอมมิชชั่นต่ำ', 'Enterprise เสียค่าคอมมิชชั่นเพียง '.$smsEntRate.' ต่ำที่สุดในทุกแพ็คเกจ'],
        ] as [$smsIcon, $smsTitle, $smsText])
            <div class="tp-card" style="padding:20px; text-align:center;">
                <span class="tp-tile" style="width:52px; height:52px; border-radius:16px; font-size:24px; margin:0 auto 10px;">{{ $smsIcon }}</span>
                <h3 style="font-weight:800; color:var(--ink); margin:0 0 6px; font-size:15px;">{{ $smsTitle }}</h3>
                <p style="font-size:13px; color:var(--ink2); margin:0;">{{ $smsText }}</p>
            </div>
        @endforeach
    </div>

    {{-- เปรียบเทียบ --}}
    <div class="tp-card" style="padding:0; overflow:hidden;">
        <div style="padding:16px 20px; background:color-mix(in srgb, var(--ink2) 7%, transparent);">
            <h3 class="tp-section-h" style="margin:0;">เปรียบเทียบแพ็คเกจ</h3>
        </div>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; min-width:480px;">
                <thead>
                    <tr>
                        <th style="{{ $smsTh }} text-align:left;">ฟีเจอร์</th>
                        <th style="{{ $smsTh }} text-align:center;">{{ $current_package->display_name ?? 'แพ็คเกจปัจจุบัน' }}</th>
                        <th style="{{ $smsTh }} text-align:center; color:var(--deep1);">Enterprise</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($smsRows as [$smsFeature, $smsCurrent, $smsEnt])
                        <tr style="border-top:1px solid color-mix(in srgb, var(--ink2) 12%, transparent);">
                            <td style="{{ $smsTd }} color:var(--ink);">{{ $smsFeature }}</td>
                            <td style="{{ $smsTd }} text-align:center; color:var(--ink2);">{!! $smsCurrent !!}</td>
                            <td style="{{ $smsTd }} text-align:center; font-weight:800; color:var(--deep1);">{!! $smsEnt !!}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- ปุ่มปิดท้าย --}}
    <div style="text-align:center;">
        <a href="{{ route('seller.packages') }}" class="tp-btn tp-btn-primary" style="display:inline-flex; align-items:center; gap:8px; padding:14px 30px; font-size:16px; font-weight:800; text-decoration:none;">อัพเกรดเป็น Enterprise เลย →</a>
        <p style="font-size:13px; color:var(--ink2); margin:10px 0 0;">
            แพ็คเกจปัจจุบันของคุณ: <strong style="color:var(--ink);">{{ $current_package->display_name ?? 'ไม่มี' }}</strong>
            — การชำระเงินผ่านบัญชีแพลตฟอร์มเท่านั้น
        </p>
    </div>
</div>
@endsection
