{{--
 | ทดสอบ LINE OA ของตลาดไทยพร้อม (admin.fresh-market.test-line) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@testLine: $settings (FreshMarketSetting — ใช้ดูแค่ว่ามีค่าหรือไม่ ไม่แสดงค่าจริง)
 | ตรวจการเชื่อมต่อ: POST verify-line (AJAX JSON {success, data{displayName,basicId,userId,pictureUrl,chatMode}, error})
 | ส่งข้อความทดสอบ: POST test-line.send {user_id*, message*} — ใช้ push 1 ครั้ง (นับโควต้า LINE ต่อเดือน)
--}}
@extends('layouts.admin-royal')

@section('title', 'ทดสอบ LINE ตลาดไทยพร้อม')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $configItems = [
        ['Channel ID', filled($settings->line_channel_id ?? null)],
        ['Channel Secret', filled($settings->line_channel_secret ?? null)],
        ['Access Token', filled($settings->line_channel_access_token ?? null)],
    ];
@endphp
<div class="flex flex-col gap-[18px]" x-data="w1LineTester()">

    {{-- ===== หัวเรื่อง ===== --}}
    <x-royal.page-header title="ทดสอบ LINE OA" icon="fa-vial" sub="ตรวจว่า Access Token ใช้งานได้ และลองส่งข้อความหาบัญชีทดสอบ">
        <a href="{{ route('admin.fresh-market.settings') }}#line" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า LINE OA</a>
    </x-royal.page-header>

    {{-- ===== สถานะการเชื่อมต่อ ===== --}}
    <div class="tr-card !p-[20px]">
        <div class="flex flex-wrap justify-between items-center gap-[10px] mb-[14px]">
            <div class="text-base font-semibold"><i class="fas fa-plug"></i> สถานะการเชื่อมต่อ</div>
            <button type="button" class="tr-btn tr-btn-sm tr-btn-primary" @click="verify()" :disabled="verifying">
                <i class="fas" :class="verifying ? 'fa-spinner fa-spin' : 'fa-plug-circle-check'"></i>
                <span x-text="verifying ? 'กำลังตรวจสอบ...' : 'ตรวจสอบการเชื่อมต่อ'"></span>
            </button>
        </div>
        <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-[10px]">
            @foreach ($configItems as [$configLabel, $configured])
                <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px] flex items-center gap-[10px]">
                    <span class="w-[10px] h-[10px] rounded-[50%] flex-none" style="background:var({{ $configured ? '--w-ok' : '--w-bad' }});"></span>
                    <div>
                        <div class="text-xs text-tr-muted">{{ $configLabel }}</div>
                        <div class="text-[13px] font-semibold">{{ $configured ? 'ตั้งค่าแล้ว' : 'ยังไม่ได้ตั้งค่า' }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        <template x-if="botInfo">
            <div class="rounded-lg border border-tr-border bg-tr-sunken mt-[14px] p-[14px] [border-left:4px_solid_var(--w-ok)] flex gap-[14px] items-center flex-wrap">
                <template x-if="botInfo.pictureUrl">
                    <img class="w-[52px] h-[52px] rounded-[50%] object-cover" :src="botInfo.pictureUrl" alt="">
                </template>
                <div class="text-[13px] grid [grid-template-columns:auto_1fr] [gap:4px_12px]">
                    <b class="[grid-column:1_/_-1] [color:color-mix(in_srgb,var(--w-ok)_74%,var(--ink))]"><i class="fas fa-circle-check"></i> เชื่อมต่อ LINE OA สำเร็จ</b>
                    <span class="text-tr-muted" x-show="botInfo.displayName">ชื่อบอท</span><span x-show="botInfo.displayName" x-text="botInfo.displayName"></span>
                    <span class="text-tr-muted" x-show="botInfo.basicId">Basic ID</span><span x-show="botInfo.basicId" x-text="'@' + botInfo.basicId"></span>
                    <span class="text-tr-muted" x-show="botInfo.chatMode">Chat mode</span><span x-show="botInfo.chatMode" x-text="botInfo.chatMode"></span>
                    <span class="text-tr-muted" x-show="botInfo.userId">Bot user ID</span><span x-show="botInfo.userId" class="tr-num text-xs [word-break:break-all]" x-text="botInfo.userId"></span>
                </div>
            </div>
        </template>
        <template x-if="verifyError">
            <div class="rounded-lg border border-tr-border bg-tr-sunken mt-[14px] [padding:12px_14px] [border-left:4px_solid_var(--w-bad)] text-[13px]">
                <b class="[color:var(--w-bad)]"><i class="fas fa-circle-xmark"></i> เชื่อมต่อไม่สำเร็จ</b>
                <div class="mt-[4px]" x-text="verifyError"></div>
            </div>
        </template>
    </div>

    {{-- ===== ส่งข้อความทดสอบ ===== --}}
    <div class="tr-card !p-[20px]">
        <div class="text-base font-semibold mb-[4px]"><i class="fas fa-paper-plane"></i> ส่งข้อความทดสอบ</div>
        <div class="text-[12.5px] [color:var(--w-warn)] mb-[14px]"><i class="fas fa-triangle-exclamation"></i> ส่งแบบ push ครั้งละ 1 ข้อความ — นับรวมในโควต้าข้อความต่อเดือนของ LINE OA ใช้เท่าที่จำเป็น</div>
        <form class="flex flex-col gap-[14px] max-w-[680px]" method="POST" action="{{ route('admin.fresh-market.test-line.send') }}" @submit="sending = true">
            @csrf
            <label>
                <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">LINE User ID <span class="[color:var(--w-bad)]">*</span></span>
                <input type="text" name="user_id" value="{{ old('user_id') }}" required class="tr-input tr-num" placeholder="เช่น U1234567890abcdef...">
                <span class="block text-xs text-tr-muted mt-[4px]">ขึ้นต้นด้วย U ตามด้วยตัวอักษร 32 ตัว — ดูได้จาก webhook ตอนมีคนเพิ่มเพื่อนหรือทักมา (ผู้รับต้องเป็นเพื่อนกับ OA)</span>
                @error('user_id')<span class="block text-[12px] [color:var(--w-bad)] mt-[4px]">{{ $message }}</span>@enderror
            </label>
            <label>
                <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">ข้อความ <span class="[color:var(--w-bad)]">*</span></span>
                <textarea name="message" rows="4" required class="tr-textarea ![resize:vertical]">{{ old('message', 'ทดสอบการส่งข้อความจากระบบตลาดไทยพร้อม') }}</textarea>
                @error('message')<span class="block text-[12px] [color:var(--w-bad)] mt-[4px]">{{ $message }}</span>@enderror
            </label>
            <div>
                <button type="submit" class="tr-btn tr-btn-primary" :disabled="sending">
                    <i class="fas" :class="sending ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i>
                    <span x-text="sending ? 'กำลังส่ง...' : 'ส่งข้อความทดสอบ'"></span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    /* ตรวจการเชื่อมต่อ LINE OA ของตลาดไทยพร้อม (ไม่ส่งข้อความ ไม่เสียโควต้า) */
    function w1LineTester() {
        return {
            verifyUrl: @js(route('admin.fresh-market.verify-line')),
            verifying: false,
            sending: false,
            botInfo: null,
            verifyError: '',
            async verify() {
                this.verifying = true;
                this.botInfo = null;
                this.verifyError = '';
                try {
                    const res = await fetch(this.verifyUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                    });
                    const json = await res.json().catch(() => ({}));
                    if (res.ok && json.success) {
                        this.botInfo = json.data || {};
                    } else {
                        this.verifyError = json.error || json.message || 'LINE ปฏิเสธการเชื่อมต่อ กรุณาตรวจ Access Token';
                    }
                } catch (e) {
                    this.verifyError = 'ติดต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่';
                } finally {
                    this.verifying = false;
                }
            },
        };
    }
</script>
@endpush
