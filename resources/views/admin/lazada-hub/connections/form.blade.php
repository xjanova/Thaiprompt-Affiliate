@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'การเชื่อมต่อ Lazada')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: Lazada Hub — ฟอร์มเพิ่ม/แก้ไขการเชื่อมต่อ
     credential ถูกเข้ารหัสฝั่งเซิร์ฟเวอร์ (ไม่ echo กลับมาตอนแก้ไข)
     ════════════════════════════════════════════════════════════ --}}
@php $isEdit = (bool) $account; @endphp
<div class="flex flex-col gap-[18px]" x-data="{ programType: '{{ old('program_type', $account?->program_type ?? 'seller') }}' }"
>

    {{-- ── Header ── --}}
    <x-royal.page-header :title="($pageTitle)" icon="fa-plug">
        <a href="{{ route('admin.lazada-hub.connections.index') }}">การเชื่อมต่อ</a>
    </x-royal.page-header>

    <form method="POST"
          action="{{ $isEdit ? route('admin.lazada-hub.connections.update', $account) : route('admin.lazada-hub.connections.store') }}"
          class="tr-card flex !flex-col !gap-[16px] p-5">
        @csrf
        @if($isEdit) @method('PUT') @endif

        {{-- ชนิดโปรแกรม --}}
        <div>
            <label class="block font-semibold text-tr-ink text-[.85rem] mb-[8px]">ชนิดโปรแกรม</label>
            <div class="flex gap-[10px] flex-wrap">
                <label class="rounded-lg border border-tr-border bg-tr-sunken flex-1 min-w-[220px] [padding:12px_14px] rounded-[12px] cursor-pointer flex gap-[10px] items-start" :style="programType==='seller' ? 'box-shadow:inset 0 0 0 2px var(--accent1);' : ''"
>
                    <input class="mt-[3px] [accent-color:var(--accent1)]" type="radio" name="program_type" value="seller" x-model="programType">
                    <span><b class="text-tr-ink"><i class="fas fa-store" aria-hidden="true"></i> Seller (Open Platform)</b><br><span class="text-tr-muted text-[.76rem]">ดึงสินค้า/ราคา/สต็อก/ออเดอร์ — ขายเองบวกกำไร</span></span>
                </label>
                <label class="rounded-lg border border-tr-border bg-tr-sunken flex-1 min-w-[220px] [padding:12px_14px] rounded-[12px] cursor-pointer flex gap-[10px] items-start" :style="programType==='affiliate_native' ? 'box-shadow:inset 0 0 0 2px var(--accent1);' : ''"
>
                    <input class="mt-[3px] [accent-color:var(--accent1)]" type="radio" name="program_type" value="affiliate_native" x-model="programType">
                    <span><b class="text-tr-ink"><i class="fas fa-percent" aria-hidden="true"></i> Lazada Affiliate (Open API)</b><br><span class="text-tr-muted text-[.76rem]">API ของ Lazada เอง — ได้ค่าคอมตรง ไม่ผ่านคนกลาง</span></span>
                </label>
                <label class="rounded-lg border border-tr-border bg-tr-sunken flex-1 min-w-[220px] [padding:12px_14px] rounded-[12px] cursor-pointer flex gap-[10px] items-start" :style="programType==='affiliate' ? 'box-shadow:inset 0 0 0 2px var(--accent1);' : ''"
>
                    <input class="mt-[3px] [accent-color:var(--accent1)]" type="radio" name="program_type" value="affiliate" x-model="programType">
                    <span><b class="text-tr-ink"><i class="fas fa-handshake" aria-hidden="true"></i> Affiliate (Involve Asia)</b><br><span class="text-tr-muted text-[.76rem]">ผ่านคนกลาง Involve Asia ~6.5%</span></span>
                </label>
            </div>
        </div>

        {{-- ชื่อเรียก --}}
        <div>
            <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">ชื่อเรียกบัญชี <span class="[color:var(--tr-danger)]">*</span></label>
            <input type="text" name="account_name" value="{{ old('account_name', $account?->account_name ?? '') }}"
                   class="tr-input" placeholder="เช่น ร้านหลัก Lazada / Affiliate Involve" required>
        </div>

        {{-- คู่คีย์หลัก --}}
        <div class="grid [grid-template-columns:1fr_1fr] gap-[14px]">
            <div>
                <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">
                    <span x-show="programType==='seller'">App Key</span>
                    <span class="hidden" x-show="programType==='affiliate_native'" x-cloak>App Key (Lazada Affiliate)</span>
                    <span class="hidden" x-show="programType==='affiliate'" x-cloak>Involve Asia API Key</span>
                    @if(!$isEdit)<span class="[color:var(--tr-danger)]">*</span>@endif
                </label>
                <input type="text" name="app_key" class="tr-input tr-num" autocomplete="off"
                       placeholder="{{ $isEdit ? 'เว้นว่าง = คงค่าเดิม' : 'วางคีย์ที่นี่' }}">
            </div>
            <div>
                <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">
                    <span x-show="programType==='seller'">App Secret</span>
                    <span class="hidden" x-show="programType==='affiliate_native'" x-cloak>App Secret</span>
                    <span class="hidden" x-show="programType==='affiliate'" x-cloak>Involve Asia Secret</span>
                    @if(!$isEdit)<span class="[color:var(--tr-danger)]">*</span>@endif
                </label>
                <input type="password" name="app_secret" class="tr-input tr-num" autocomplete="new-password"
                       placeholder="{{ $isEdit ? 'เว้นว่าง = คงค่าเดิม' : 'วาง secret ที่นี่' }}">
            </div>
        </div>

        {{-- Access Token — Seller (จาก OAuth) หรือ Lazada Affiliate native (ไม่บังคับ เผื่อ endpoint ต้องการ) --}}
        {{-- หมายเหตุ: input เดียว name=access_token ใช้ร่วมกัน กัน field ชื่อซ้ำ (ค่าซ้อนทับกันตอน submit) --}}
        <div class="hidden max-w-[100%]" x-show="programType==='seller' || programType==='affiliate_native'" x-cloak>
            <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">
                Access Token <span x-show="programType==='affiliate_native'">(ไม่บังคับ — ทดสอบคีย์ไม่ต้องใช้)</span>
            </label>
            <input type="text" name="access_token" class="tr-input tr-num" autocomplete="off"
                   placeholder="{{ $isEdit ? 'เว้นว่าง = คงค่าเดิม' : 'Seller: จาก OAuth /auth/token/create' }}">
        </div>

        {{-- Seller เท่านั้น: refresh token + shop --}}
        <div class="flex flex-col gap-[14px]" x-show="programType==='seller'">
            <div class="max-w-[100%]">
                <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">Refresh Token</label>
                <input type="text" name="refresh_token" class="tr-input tr-num" autocomplete="off"
                       placeholder="{{ $isEdit ? 'เว้นว่าง = คงค่าเดิม' : 'ไม่บังคับ' }}">
            </div>
            <div class="max-w-[280px]">
                <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">Shop ID (ไม่บังคับ)</label>
                <input type="text" name="shop_id" value="{{ old('shop_id', $account?->shop_id ?? '') }}" class="tr-input tr-num">
            </div>
        </div>

        {{-- Affiliate (ทั้ง Involve + Lazada native): sub id / tracking --}}
        <div class="hidden max-w-[320px]" x-show="programType==='affiliate' || programType==='affiliate_native'" x-cloak>
            <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">Sub ID / Tracking ID (ไม่บังคับ)</label>
            <input type="text" name="sub_id" value="{{ old('sub_id', $account?->cred('sub_id') ?? '') }}" class="tr-input tr-num"
                   placeholder="ใช้แยกแหล่งที่มาของยอด">
        </div>

        {{-- Lazada native affiliate: User Token — จำเป็นสำหรับ Open API "Get product feed" (ดึงสินค้าเอง 24 ชม.) --}}
        <div class="hidden max-w-[100%]" x-show="programType==='affiliate_native'" x-cloak>
            <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">
                User Token
                <span class="text-tr-muted [font-weight:400]">— กด "Acquire User Token" ในพอร์ทัล Lazada Affiliate → Open API แล้ววางที่นี่</span>
            </label>
            <input type="text" name="user_token" class="tr-input tr-num" autocomplete="off"
                   placeholder="{{ $isEdit && $account?->cred('user_token') ? 'มีค่าเดิมอยู่ — เว้นว่าง = คงเดิม' : 'วาง User Token ที่นี่' }}">
        </div>


        {{-- ตั้งค่า sync + คอม --}}
        <div class="grid [grid-template-columns:repeat(auto-fit,minmax(160px,1fr))] gap-[14px] [align-items:end]">
            <div>
                <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">ค่าคอมเริ่มต้น (%)</label>
                <input type="number" name="commission_rate" step="0.01" min="0" max="100"
                       value="{{ old('commission_rate', $account?->commission_rate ?? '') }}" class="tr-input tr-num" placeholder="เช่น 5">
            </div>
            <div>
                <label class="block font-semibold text-tr-ink text-[.85rem] mb-[6px]">ความถี่ sync</label>
                @php $freq = old('sync_frequency', $account?->sync_frequency ?? 'daily'); @endphp
                <select name="sync_frequency" class="tr-select">
                    <option value="hourly" @selected($freq==='hourly')>ทุกชั่วโมง</option>
                    <option value="daily" @selected($freq==='daily')>ทุกวัน</option>
                    <option value="weekly" @selected($freq==='weekly')>ทุกสัปดาห์</option>
                </select>
            </div>
        </div>

        <div class="flex flex-wrap gap-[18px]">
            <label class="flex items-center gap-[8px] text-[.85rem] text-tr-ink cursor-pointer">
                <input class="w-[18px] h-[18px] [accent-color:var(--accent1)]" type="checkbox" name="auto_sync_products" value="1"
                       @checked(old('auto_sync_products', $account?->auto_sync_products ?? false))>
                auto-sync สินค้า/ราคา
            </label>
            <label class="flex items-center gap-[8px] text-[.85rem] text-tr-ink cursor-pointer">
                <input class="w-[18px] h-[18px] [accent-color:var(--accent1)]" type="checkbox" name="auto_sync_orders" value="1"
                       @checked(old('auto_sync_orders', $account?->auto_sync_orders ?? false))>
                auto-sync ออเดอร์
            </label>
        </div>

        {{-- ปุ่ม --}}
        <div class="flex gap-[10px] justify-end pt-[6px]">
            <a href="{{ route('admin.lazada-hub.connections.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary">
                <i class="fas fa-floppy-disk"></i> <span>{{ $isEdit ? 'บันทึกการแก้ไข' : 'บันทึก' }}</span>
            </button>
        </div>
    </form>

    <p class="text-tr-muted text-[.76rem] m-0">
        <i class="fas fa-shield-halved [color:var(--tr-success)]"></i> คีย์ทั้งหมดถูกเข้ารหัสก่อนเก็บลงฐานข้อมูล และจะไม่แสดงกลับมาอีก
    </p>
</div>
@endsection
