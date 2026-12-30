@extends('layouts.seller-v4')

@section('title', 'ตั้งค่าการวิเคราะห์')

@php
    // มีเฉพาะตัวเลือกที่ระบบทำตามจริง
    $options = [
        ['track_visits', 'นับคนเข้าร้าน', 'ปิดแล้วหน้าวิเคราะห์จะไม่มีจำนวนคนเข้าร้านและอัตราการซื้อ ยอดขายยังแสดงตามเดิม'],
        ['anonymize_ip', 'ไม่เก็บ IP ของคนเข้าร้าน', 'เก็บเป็นรหัสที่ย้อนกลับไม่ได้แทน (แนะนำให้เปิด)'],
        ['respect_dnt', 'ไม่นับคนที่ตั้งเบราว์เซอร์ว่าไม่ให้ติดตาม', 'คนกลุ่มนี้จะไม่อยู่ในจำนวนคนเข้าร้าน'],
    ];
    $on = fn ($key) => (bool) old($key, $settings->{$key});
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-kit.header title="ตั้งค่าการวิเคราะห์" icon="⚙️" crumb="ร้านค้า · วิเคราะห์"
                         subtitle="เลือกว่าจะนับคนเข้าร้านอย่างไร และล้างสถิติเก่า" />

    @include('seller.analytics.partials.nav')

    <x-seller-kit.errors />

    <form method="POST" action="{{ route('seller.analytics.settings.update') }}" class="tp-card" style="display:flex; flex-direction:column; gap:18px;"
          x-data="{ saving: false }" @submit="saving = true">
        @csrf
        @method('PUT')

        <div data-tour="shop.an-set.tracking">
            <div class="tp-section-h">การนับคนเข้าร้าน</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:10px; margin-top:10px;">
                @foreach($options as [$key, $label, $hint])
                    <label class="tp-inset-sm" style="display:flex; align-items:flex-start; gap:10px; padding:12px 14px; border-radius:14px; cursor:pointer;">
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input type="checkbox" name="{{ $key }}" value="1" @checked($on($key)) style="width:20px; height:20px; margin-top:2px; accent-color:var(--accent1);">
                        <span><span style="display:block; font-size:14px; font-weight:700;">{{ $label }}</span><span style="display:block; font-size:12.5px; color:var(--ink2);">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </div>
        </div>

        <div style="display:flex; justify-content:flex-end;">
            <button type="submit" class="tp-btn tp-btn-primary" data-tour="shop.an-set.save" :disabled="saving" :style="{ opacity: saving ? .6 : 1 }">
                <span x-text="saving ? 'กำลังบันทึก…' : '💾 บันทึกการตั้งค่า'"></span>
            </button>
        </div>
    </form>

    {{-- ล้างข้อมูลด้วยตัวเอง --}}
    <form method="POST" action="{{ route('seller.analytics.cleanup') }}" class="tp-card" style="display:flex; flex-direction:column; gap:12px; border-left:4px solid var(--tp-bad, #d9534f);" data-tour="shop.an-set.cleanup"
          onsubmit="return confirm('ต้องการลบสถิติที่เก่ากว่าจำนวนวันที่กำหนดใช่หรือไม่? ลบแล้วกู้คืนไม่ได้');">
        @csrf
        <div class="tp-section-h">🗑️ ล้างสถิติเก่าด้วยตัวเอง</div>
        <div style="font-size:12.5px; color:var(--ink2); line-height:1.6;">ลบข้อมูลสถิติรายวันและประวัติการเข้าชมที่เก่ากว่าที่กำหนด — <strong style="color:var(--tp-bad, #d9534f);">ลบแล้วกู้คืนไม่ได้</strong> (ไม่กระทบออเดอร์และยอดเงิน)</div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; align-items:end;">
            <div>
                <label for="as-older" style="font-size:12.5px; font-weight:700;">ลบข้อมูลที่เก่ากว่า (วัน)</label>
                <input id="as-older" type="number" name="older_than_days" value="{{ old('older_than_days', 90) }}" min="7" max="730" required class="tp-input tp-num" style="margin-top:6px;">
            </div>
            <label style="display:flex; align-items:center; gap:10px; font-size:13px; font-weight:700; cursor:pointer;">
                <input type="checkbox" name="confirm" value="1" required style="width:18px; height:18px; accent-color:var(--accent1);">
                ฉันเข้าใจและต้องการลบข้อมูลเก่า
            </label>
            <button type="submit" class="tp-btn" style="color:var(--tp-bad, #d9534f);">🗑️ ล้างข้อมูลเก่า</button>
        </div>
    </form>
</div>
@endsection
