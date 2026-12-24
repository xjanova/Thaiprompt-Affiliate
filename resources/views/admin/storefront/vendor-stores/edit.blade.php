@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'แก้ไขร้าน ' . $store->store_name)

@php
    $bad = 'var(--tr-danger)';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $hint = 'font-size:11.5px; color:var(--ink2); margin-top:5px; line-height:1.5;';
    $check = 'display:flex; align-items:flex-start; gap:10px; font-size:13px; cursor:pointer; padding:12px 13px; border-radius:13px;';
    $packages = $packages ?? collect();
    // ร้านที่ถูกระงับ/ปิดถาวร/รออนุมัติ เปิดขายจากสวิตช์ไม่ได้ (ต้องเปิดคืน/อนุมัติที่หน้ารายละเอียด) → ไม่แสดงสวิตช์เปิดขาย
    $activeLocked = ! $store->is_active && in_array($store->status, ['suspended', 'closed', 'pending'], true);
    $activeLockedText = match ($store->status) {
        'suspended' => 'ร้านนี้ถูกระงับอยู่ — เปิดร้านคืนด้วยปุ่ม "ยกเลิกการระงับ" ในหน้ารายละเอียดร้าน',
        'closed' => 'ร้านนี้ปิดถาวร (ใบสมัครถูกปฏิเสธหรือบัญชีเจ้าของถูกลบ) — เปิดขายจากหน้านี้ไม่ได้',
        default => 'ร้านนี้ยังรออนุมัติ — อนุมัติที่หน้ารายละเอียดร้านหรือหน้าคำขอเปิดร้าน',
    };
    // เปิด VAT ผู้ซื้อ (ค่าเริ่มต้น) = ลูกค้าจ่าย VAT เพิ่มตอนชำระ แพลตฟอร์มนำส่ง ไม่หักจากเงินร้าน
    $buyerVatOn = app(\App\Services\Pricing\PricingEngine::class)->buyerVatEnabled();
    $switches = array_values(array_filter([
        $activeLocked ? null : ['is_active', 'เปิดขาย', 'ร้านรับออเดอร์ได้ (ปิดชั่วคราวได้ที่นี่ ถ้าต้องการระงับพร้อมเหตุผลใช้หน้ารายละเอียดร้าน)', (bool) $store->is_active],
        ['is_verified', 'ร้านยืนยันแล้ว', 'แสดงป้าย "ยืนยันแล้ว" บนหน้าร้าน', (bool) $store->is_verified],
        ['is_featured_home', 'ร้านแนะนำหน้าแรก', 'เรียงลำดับได้ที่หน้า "ร้านแนะนำ"', (bool) $store->is_featured_home],
        ['vat_registered', 'จดทะเบียน VAT', $buyerVatOn
            ? 'บันทึกสถานะภาษีของร้าน — ตอนนี้ VAT เก็บจากลูกค้าบนยอดชำระ ไม่หักจากยอดขายของร้าน — ต้องมีเลขผู้เสียภาษี 13 หลัก'
            : 'ระบบหัก VAT 7/107 จากยอดขายตอนแบ่งเงิน แล้วนำส่งแทนร้าน — ต้องมีเลขผู้เสียภาษี 13 หลัก', (bool) $store->vat_registered],
        ['rider_delivery_enabled', 'ส่งด้วยไรเดอร์', $store->hasPickupLocation() ? 'ร้านตั้งจุดรับของแล้ว' : 'ร้านยังไม่ตั้งจุดรับของ — เปิดไม่ได้จนกว่าร้านจะตั้งค่า', (bool) $store->rider_delivery_enabled],
    ]));
@endphp

@section('content')
<x-royal.page-header :title="'แก้ไขร้าน '.($store->store_name)" icon="fa-pen" :sub="'เจ้าของ: '.($store->user?->name ?? '-').' · '.($store->user?->email)">
        <a href="{{ route('admin.storefront.vendor-stores.show', $store) }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> กลับหน้าร้าน</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    <form method="POST" action="{{ route('admin.storefront.vendor-stores.update', $store) }}"
          x-data="{ busy: false, primary: @js((string) old('primary_color', $store->primary_color ?: '#f97316')), secondary: @js((string) old('secondary_color', $store->secondary_color ?: '#ec4899')) }"
          @submit="busy = true" data-once>
        @csrf
        @method('PUT')

<section class="tr-card tr-card p-0">
        
            <x-royal.section title="ข้อมูลร้าน" icon="fa-store">
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ชื่อร้าน <span style="color:{{ $bad }};">*</span></label>
                <input type="text" name="store_name" value="{{ old('store_name', $store->store_name) }}" required maxlength="255" class="tr-input">
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">คำอธิบายร้าน</label>
                <textarea name="store_description" rows="4" maxlength="1000" class="tr-textarea">{{ old('store_description', $store->store_description) }}</textarea>
</x-royal.section>

            <x-royal.section title="แพ็กเกจและ GP" icon="fa-percent">
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-[14px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">แพ็กเกจร้าน</label>
                        <select name="package_id" class="tr-select">
                            <option value="">— ไม่มีแพ็กเกจ (ใช้อัตรา GP ของร้าน) —</option>
                            @foreach($packages as $package)
                                <option value="{{ $package->id }}" @selected((string) old('package_id', $store->package_id) === (string) $package->id)>
                                    {{ $package->display_name ?: $package->package_name }} · GP {{ rtrim(rtrim(number_format((float) $package->commission_rate, 2), '0'), '.') }}%{{ $package->is_active ? '' : ' (ปิดขาย)' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">เปลี่ยนแพ็กเกจโดยแอดมินจะไม่เก็บเงินร้าน — อัตรา GP ของแพ็กเกจมีผลกับออเดอร์ใหม่ทันที</div>
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">อัตรา GP ของร้าน (%)</label>
                        <input type="number" name="commission_rate" step="0.01" min="0" max="100" value="{{ old('commission_rate', $store->commission_rate) }}" class="tr-input tr-num">
                        <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">ใช้เฉพาะร้านที่ไม่มีแพ็กเกจ · ระหว่างเดือนฟรีของร้านใหม่หรือแคมเปญฟรีค่า GP ระบบไม่คิดค่า GP</div>
                    </div>
                </div>

                {{-- 🎁 ร้านใหม่ฟรีค่า GP เดือนแรก — แก้วันได้ ต้องใส่เหตุผล (บันทึกประวัติ) · เว้นวันเดิมไว้ = ไม่เปลี่ยน --}}
                <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px] mt-[14px]">
                    <div class="text-[13px] font-bold"><i class="fas fa-gift" aria-hidden="true"></i> {{ $gpFreeUntil ? 'ฟรีค่า GP ถึง '.$gpFreeUntil->format('d/m/Y').($gpFreeUntil->isPast() ? ' (จบแล้ว)' : '') : 'ร้านนี้ยังไม่ได้เริ่มเดือนฟรีค่า GP' }}</div>
                    <div class="text-xs text-tr-muted mt-[3px] [line-height:1.5]">{{ $gp['note'] }}</div>
                    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-[14px] mt-[12px]">
                        <div>
                            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]" for="gp_free_until">ฟรีค่า GP ถึงวันที่</label>
                            <input id="gp_free_until" type="date" name="gp_free_until" value="{{ old('gp_free_until', $gpFreeUntil?->format('Y-m-d')) }}"
                                   max="{{ now()->addYear()->format('Y-m-d') }}" class="tr-input tr-num">
                            @error('gp_free_until')<div class="text-[12px] mt-[5px]" style="color:{{ $bad }};">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]" for="gp_free_note">เหตุผลที่เปลี่ยนวัน</label>
                            <input id="gp_free_note" type="text" name="gp_free_note" value="{{ old('gp_free_note') }}" maxlength="300" class="tr-input" placeholder="จำเป็นเมื่อเปลี่ยนวัน">
                            @error('gp_free_note')<div class="text-[12px] mt-[5px]" style="color:{{ $bad }};">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">ฟรีถึงสิ้นวันที่เลือก ราคาร้านไม่เปลี่ยน ราคาออนไลน์ที่ลูกค้าเห็นปรับตามให้เอง</div>
                </div>
</x-royal.section>

            <x-royal.section title="สีหน้าร้าน" icon="fa-palette">
                <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-[14px]">
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">สีหลัก</label>
                        <div class="flex gap-[10px] items-center">
                            <input class="w-[48px] h-[44px] border-0 p-0 [background:transparent] cursor-pointer flex-none" type="color" x-model="primary" aria-label="เลือกสีหลัก">
                            <input type="text" name="primary_color" x-model="primary" required maxlength="7" pattern="#?([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})"
                                   title="รหัสสี เช่น #f97316" class="tr-input tr-num">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">สีรอง</label>
                        <div class="flex gap-[10px] items-center">
                            <input class="w-[48px] h-[44px] border-0 p-0 [background:transparent] cursor-pointer flex-none" type="color" x-model="secondary" aria-label="เลือกสีรอง">
                            <input type="text" name="secondary_color" x-model="secondary" required maxlength="7" pattern="#?([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})"
                                   title="รหัสสี เช่น #ec4899" class="tr-input tr-num">
                        </div>
                    </div>
                </div>
                <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">รหัสสี 6 หลักแบบ #rrggbb (หรือย่อ #rgb) — เว้นว่างไม่ได้</div>
                <div class="h-[44px] rounded-[13px] mt-[12px]" :style="{ background: 'linear-gradient(90deg,' + primary + ',' + secondary + ')' }"></div>
</x-royal.section>

        
            <x-royal.section title="สถานะและการตั้งค่า" icon="fa-toggle-on">
                <div class="flex flex-col gap-[8px]">
                    @if($activeLocked)
                        <div class="rounded-lg border border-tr-border bg-tr-sunken flex items-start gap-[10px] text-[13px] cursor-pointer [padding:12px_13px] rounded-[13px] [cursor:default]">
                            <i class="fas fa-lock text-tr-muted mt-[3px]"></i>
                            <span><span class="font-bold">เปิดขาย: ปิดอยู่</span><br><span class="text-xs text-tr-muted">{{ $activeLockedText }}</span></span>
                        </div>
                    @endif
                    @foreach($switches as [$name, $label, $desc, $value])
                        <input type="hidden" name="{{ $name }}" value="0">
                        <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-start gap-[10px] text-[13px] cursor-pointer [padding:12px_13px] rounded-[13px]">
                            <input class="[accent-color:var(--accent1)] w-[18px] h-[18px] mt-[2px] flex-none" type="checkbox" name="{{ $name }}" value="1" @checked((bool) old($name, $value))>
                            <span><span class="font-bold">{{ $label }}</span><br><span class="text-xs text-tr-muted">{{ $desc }}</span></span>
                        </label>
                    @endforeach
                </div>

                {{-- เลขผู้เสียภาษี: บังคับ 13 หลักเมื่อจดทะเบียน VAT (ตรวจที่ controller แบบเดียวกับฝั่งผู้ขาย + บันทึกประวัติ) --}}
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[14px]">เลขประจำตัวผู้เสียภาษี</label>
                <input type="text" name="tax_id" value="{{ old('tax_id', $store->tax_id) }}" maxlength="50" inputmode="numeric"
                       class="tr-input tr-num" placeholder="13 หลัก เช่น 0105561234567">
                @error('tax_id')<div class="text-[12px] mt-[5px]" style="color:{{ $bad }};">{{ $message }}</div>@enderror
                <div class="text-xs text-tr-muted mt-[5px] [line-height:1.5]">จำเป็นเมื่อเปิด "จดทะเบียน VAT" · การเปลี่ยน VAT แพ็กเกจ และอัตรา GP ถูกบันทึกประวัติทุกครั้ง</div>
</x-royal.section>
</section>

<x-royal.savebar label="บันทึก" :cancel="route('admin.storefront.vendor-stores.show', $store)" />
</form>
</div>
@endsection
