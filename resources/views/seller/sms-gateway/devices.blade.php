@extends('layouts.seller-v4')

@section('title', 'อุปกรณ์ SMS Checker')

{{-- อุปกรณ์ SMS Checker — ย้ายจากเปลือก Arrow X มาเปลือกร้านค้า (โนวา) 2026-12-18 ฟอร์ม/ลิงก์/ข้อมูลเหมือนเดิม --}}
@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-v4.header title="อุปกรณ์ SMS Checker" subtitle="จัดการอุปกรณ์ที่ใช้รับ SMS จากธนาคาร" icon="📱" crumb="รับชำระเงินตรง" :back="route('seller.sms-gateway.index')" />

    @include('seller.sms-gateway.partials.flash')

    {{-- QR Code สำหรับอุปกรณ์ใหม่ --}}
    @if(session('qr_data'))
        <div class="tp-card" style="padding:20px 22px; border:1.5px solid var(--accent1); text-align:center;">
            <h3 class="tp-section-h" style="margin:0 0 14px;">สแกน QR Code เพื่อจับคู่อุปกรณ์</h3>
            <div style="display:inline-block; background:#fff; padding:14px; border-radius:14px; margin-bottom:12px;">
                {!! QrCode::size(200)->generate(base64_decode(session('qr_data'))) !!}
            </div>
            <p style="font-size:13px; color:var(--ink2); margin:0;">เปิดแอป SMS Checker แล้วสแกน QR Code นี้เพื่อเชื่อมต่ออุปกรณ์</p>
        </div>
    @endif

    {{-- ดาวน์โหลดแอป --}}
    <div class="tp-card" data-tour="shop.sms-dev.app" style="padding:16px 20px; background:color-mix(in srgb, #5aa07e 10%, transparent); border:1px solid color-mix(in srgb, #5aa07e 28%, transparent);">
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;">
            <div>
                <p style="font-size:14px; font-weight:700; color:var(--ink); margin:0;">ยังไม่มีแอป SMS Checker?</p>
                <p style="font-size:12.5px; color:var(--ink2); margin:2px 0 0;">ดาวน์โหลดและติดตั้งบนมือถือ Android ที่รับ SMS จากธนาคาร</p>
            </div>
            <a href="{{ $downloadUrl }}" target="_blank" rel="noopener" class="tp-btn tp-btn-primary" style="display:inline-flex; align-items:center; gap:6px; padding:9px 16px; font-size:13px; font-weight:700; text-decoration:none; flex-shrink:0;">⬇️ ดาวน์โหลด APK</a>
        </div>
    </div>

    {{-- เพิ่มอุปกรณ์ --}}
    @if($status['can_add_device'] ?? false)
        <div class="tp-card" style="padding:20px 22px;" data-tour="shop.sms-dev.add">
            <h3 class="tp-section-h" style="margin:0 0 12px;">เพิ่มอุปกรณ์ใหม่</h3>
            <form action="{{ route('seller.sms-gateway.devices.create') }}" method="POST" style="display:flex; flex-wrap:wrap; gap:10px;">
                @csrf
                <input type="text" name="device_name" placeholder="ชื่ออุปกรณ์ (เช่น มือถือ Samsung A54)"
                       class="tp-input" style="flex:1 1 240px; padding:11px 14px;" required>
                <button type="submit" class="tp-btn tp-btn-primary" style="padding:11px 20px; font-weight:700; flex-shrink:0;">+ เพิ่มอุปกรณ์</button>
            </form>
        </div>
    @endif

    {{-- รายการอุปกรณ์ --}}
    <div class="tp-card" style="padding:0; overflow:hidden;" data-tour="shop.sms-dev.list">
        <div style="padding:16px 20px; border-bottom:1px solid color-mix(in srgb, var(--ink2) 13%, transparent);">
            <h3 class="tp-section-h" style="margin:0;">รายการอุปกรณ์ ({{ $devices->count() }})</h3>
        </div>

        @forelse($devices as $device)
            @php $smsActive = $device->status === 'active'; @endphp
            <div style="padding:14px 20px; border-top:{{ $loop->first ? '0' : '1px solid color-mix(in srgb, var(--ink2) 10%, transparent)' }}; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
                <div style="min-width:0;">
                    <div style="font-weight:700; color:var(--ink); font-size:14px;">{{ $device->device_name }}</div>
                    <div style="font-size:12.5px; color:var(--ink2); margin-top:2px; overflow-wrap:anywhere;">
                        ID: {{ $device->device_id }} | สร้างเมื่อ: {{ $device->created_at->diffForHumans() }}
                    </div>
                    @if($device->last_active_at)
                        <div style="font-size:11.5px; color:var(--ink2); margin-top:2px;">ใช้งานล่าสุด: {{ $device->last_active_at->diffForHumans() }}</div>
                    @endif
                </div>
                <div style="display:flex; align-items:center; gap:12px;">
                    <span class="tp-pill" style="display:inline-flex; align-items:center; gap:5px; color:{{ $smsActive ? '#5aa07e' : 'var(--ink2)' }}; background:color-mix(in srgb, {{ $smsActive ? '#5aa07e' : '#9a8f7c' }} 14%, transparent);">
                        <span style="width:6px; height:6px; border-radius:50%; background:currentColor;"></span>
                        {{ $smsActive ? 'ใช้งาน' : 'ปิดใช้งาน' }}
                    </span>
                    @if($smsActive)
                        <form action="{{ route('seller.sms-gateway.devices.delete', $device->id) }}" method="POST"
                              onsubmit="return confirm('ต้องการลบอุปกรณ์นี้?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" style="background:none; border:0; color:#d9534f; font-weight:700; font-size:13px; cursor:pointer; font-family:inherit;">ลบ</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div style="padding:44px 20px; text-align:center;">
                <p style="font-weight:700; color:var(--ink); margin:0;">ยังไม่มีอุปกรณ์</p>
                <p style="font-size:13px; color:var(--ink2); margin:4px 0 0;">เพิ่มอุปกรณ์ด้านบนเพื่อเริ่มใช้งาน</p>
            </div>
        @endforelse
    </div>
</div>
@endsection
