@extends('layouts.seller-v4')

@section('title', 'บัญชีธนาคาร - รับชำระเงินตรง')

{{-- บัญชีธนาคารรับชำระเงินตรง — ย้ายจากเปลือก Arrow X มาเปลือกร้านค้า (โนวา) 2026-12-18 ฟอร์ม/ชื่อช่อง/ลิงก์เหมือนเดิม --}}
@php
    $smsLabel = 'display:block; font-size:12.5px; font-weight:700; color:var(--ink2); margin-bottom:5px;';
    $smsField = 'width:100%; padding:10px 13px;';
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-v4.header title="บัญชีธนาคาร" subtitle="จัดการบัญชีธนาคารที่ลูกค้าจะโอนเงินเข้าโดยตรง" icon="🏦" crumb="รับชำระเงินตรง" :back="route('seller.sms-gateway.index')" />

    @include('seller.sms-gateway.partials.flash')

    {{-- ฟอร์มเพิ่มบัญชี --}}
    <div class="tp-card" style="padding:20px 22px;" x-data="{ showForm: false }" data-tour="shop.sms-bank.add">
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
            <h3 class="tp-section-h" style="margin:0;">เพิ่มบัญชีธนาคาร</h3>
            <button type="button" @click="showForm = !showForm" class="tp-btn" :class="showForm ? '' : 'tp-btn-primary'" style="padding:9px 16px; font-size:13px; font-weight:700;">
                <span x-text="showForm ? 'ยกเลิก' : '+ เพิ่มบัญชี'"></span>
            </button>
        </div>

        <form action="{{ route('seller.sms-gateway.bank-accounts.create') }}" method="POST"
              x-show="showForm" x-cloak x-transition style="margin-top:16px; display:flex; flex-direction:column; gap:14px;">
            @csrf
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:14px;">
                <div>
                    <label style="{{ $smsLabel }}">ธนาคาร</label>
                    <select name="bank_code" required class="tp-input" style="{{ $smsField }}">
                        <option value="">-- เลือกธนาคาร --</option>
                        @foreach(config('smschecker.supported_banks', []) as $code => $name)
                            <option value="{{ $code }}">{{ $name }} ({{ $code }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="{{ $smsLabel }}">ชื่อบัญชี</label>
                    <input type="text" name="account_name" required class="tp-input" style="{{ $smsField }}" placeholder="ชื่อ-นามสกุลในบัญชี">
                </div>
                <div>
                    <label style="{{ $smsLabel }}">เลขที่บัญชี</label>
                    <input type="text" name="account_number" required class="tp-input" style="{{ $smsField }}" placeholder="เลขที่บัญชีธนาคาร">
                </div>
                <div>
                    <label style="{{ $smsLabel }}">สาขา (ไม่บังคับ)</label>
                    <input type="text" name="branch" class="tp-input" style="{{ $smsField }}" placeholder="ชื่อสาขา">
                </div>
                <div>
                    <label style="{{ $smsLabel }}">PromptPay (ไม่บังคับ)</label>
                    <input type="text" name="promptpay_id" class="tp-input" style="{{ $smsField }}" placeholder="เบอร์โทร หรือ เลขบัตรประชาชน">
                </div>
                <div>
                    <label style="{{ $smsLabel }}">ประเภท PromptPay</label>
                    <select name="promptpay_type" class="tp-input" style="{{ $smsField }}">
                        <option value="">-- ไม่ใช้ --</option>
                        <option value="phone">เบอร์โทรศัพท์</option>
                        <option value="citizen_id">เลขบัตรประชาชน</option>
                        <option value="ewallet">e-Wallet</option>
                    </select>
                </div>
            </div>
            <label for="is_primary" style="display:flex; align-items:center; gap:8px; font-size:13.5px; color:var(--ink); cursor:pointer;">
                <input type="checkbox" name="is_primary" value="1" id="is_primary" style="width:17px; height:17px; accent-color:var(--accent2);">
                ตั้งเป็นบัญชีหลัก
            </label>
            <div>
                <button type="submit" class="tp-btn tp-btn-primary" style="padding:11px 22px; font-weight:700;">บันทึกบัญชี</button>
            </div>
        </form>
    </div>

    {{-- รายการบัญชี --}}
    <div class="tp-card" style="padding:0; overflow:hidden;" data-tour="shop.sms-bank.list">
        <div style="padding:16px 20px; border-bottom:1px solid color-mix(in srgb, var(--ink2) 13%, transparent);">
            <h3 class="tp-section-h" style="margin:0;">บัญชีธนาคารของร้าน ({{ $accounts->count() }})</h3>
        </div>

        @forelse($accounts as $account)
            <div style="padding:14px 20px; border-top:{{ $loop->first ? '0' : '1px solid color-mix(in srgb, var(--ink2) 10%, transparent)' }}; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
                <div style="min-width:0;">
                    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:7px;">
                        <span style="font-weight:700; color:var(--ink); font-size:14px;">{{ $account->bank_display_name }}</span>
                        @if($account->is_primary)
                            <span class="tp-pill tp-pill-gold">หลัก</span>
                        @endif
                        @if(! $account->is_active)
                            <span class="tp-pill" style="color:var(--ink2); background:color-mix(in srgb, #9a8f7c 14%, transparent);">ปิดใช้งาน</span>
                        @endif
                    </div>
                    <p style="font-size:13px; color:var(--ink2); margin:4px 0 0; overflow-wrap:anywhere;">{{ $account->account_name }} | {{ $account->account_number }}</p>
                    @if($account->promptpay_id)
                        <p style="font-size:12px; color:var(--ink2); margin:2px 0 0;">PromptPay: {{ $account->promptpay_id }}</p>
                    @endif
                </div>
                <form action="{{ route('seller.sms-gateway.bank-accounts.delete', $account->id) }}" method="POST"
                      onsubmit="return confirm('ต้องการลบบัญชีนี้?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" style="background:none; border:0; color:#d9534f; font-weight:700; font-size:13px; cursor:pointer; font-family:inherit;">ลบ</button>
                </form>
            </div>
        @empty
            <div style="padding:44px 20px; text-align:center;">
                <p style="font-weight:700; color:var(--ink); margin:0;">ยังไม่มีบัญชีธนาคาร</p>
                <p style="font-size:13px; color:var(--ink2); margin:4px 0 0;">เพิ่มบัญชีด้านบนเพื่อให้ลูกค้าสามารถโอนเงินเข้าร้านคุณได้โดยตรง</p>
            </div>
        @endforelse
    </div>

    {{-- คำเตือน --}}
    <div class="tp-card" data-tour="shop.sms-bank.warn" style="padding:14px 18px; background:color-mix(in srgb, #e0a52e 11%, transparent); border:1px solid color-mix(in srgb, #e0a52e 32%, transparent);">
        <p style="font-size:13.5px; color:var(--ink); margin:0;">
            <strong>สำคัญ:</strong> ตรวจสอบให้แน่ใจว่าบัญชีธนาคารที่เพิ่มถูกต้อง เพราะลูกค้าจะโอนเงินเข้าบัญชีเหล่านี้โดยตรง
        </p>
    </div>
</div>
@endsection
