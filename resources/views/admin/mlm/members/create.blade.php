{{--
    เพิ่มสมาชิกเอง (แอดมิน) — MlmMemberController::create/store · ธีม V4 (คลาส mld-* ใน public/theme-v4/admin-mlm.css)

    (2026-12-18) เดิมโหลดผู้ใช้ทุกคน + สมาชิกทุกคนลง dropdown และให้เลือกแผน/ขา Binary
    ตอนนี้: กรอกอีเมล/เบอร์/รหัส ระบบหาเอง · ใช้แผนหลักของระบบ · วางตำแหน่งตามกติกาความกว้างเหมือนสมัครเอง
            · เลือกระดับสมาชิก (ผู้บริโภค / นักธุรกิจ) ได้ทันที · ขา Binary เฉพาะเมื่อเปิดใช้
    ตัวแปร: $binaryEnabled, $plan (?MlmPlan), $root (?MlmMember)
--}}
@extends('layouts.admin-v4')

@section('title', 'เพิ่มสมาชิก')

@push('styles')
@include('admin.mlm.partials.styles')
@endpush

@section('content')
<div class="mld" x-data="{ type: @js(old('member_type', 'consumer')), busy: false }">

    <header class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบ MLM · สมาชิก</div>
            <h1 class="mld-title">เพิ่มสมาชิกเอง</h1>
            <p class="mld-sub">ใช้กับผู้ใช้ที่มีบัญชีแล้วแต่ยังไม่อยู่ในสายงาน — ระบบวางตำแหน่งในผังผู้บริโภคตามกติกาความกว้างเดียวกับตอนสมัครเอง</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm.members.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายชื่อ</a>
        </div>
    </header>

    @if($errors->any())
        <div class="mld-alert mld-alert--bad" role="alert">
            <i class="fas fa-circle-xmark"></i>
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    @unless($plan)
        <div class="mld-alert mld-alert--warn" role="status">
            <i class="fas fa-triangle-exclamation"></i>
            <div>ยังไม่มีแผนคอมมิชชันในระบบ — <a class="mld-link" href="{{ route('admin.mlm.settings.index') }}">ตั้งค่า MLM</a> ก่อนเพิ่มสมาชิก</div>
        </div>
    @endunless

    <form method="POST" action="{{ route('admin.mlm.members.store') }}" class="tp-card mld-card" @submit="if (busy) { $event.preventDefault(); } else { busy = true; }">
        @csrf

        <div class="mld-h"><span><i class="fas fa-user-plus"></i> ข้อมูลสมาชิกใหม่</span></div>

        <div class="mld-form">
            <div class="mld-field">
                <label for="mc-user" class="mld-label">ผู้ใช้ที่จะเพิ่ม *</label>
                <input id="mc-user" type="text" name="user_ref" value="{{ old('user_ref') }}" maxlength="191" required autocomplete="off"
                       class="mld-input" placeholder="อีเมล · เบอร์โทร · รหัสแนะนำ · หรือ #เลขผู้ใช้">
                <span class="mld-hint">ต้องเป็นผู้ใช้ที่ยังไม่เป็นสมาชิกสายงาน</span>
            </div>
            <div class="mld-field">
                <label for="mc-sponsor" class="mld-label">รหัสผู้แนะนำ *</label>
                <input id="mc-sponsor" type="text" name="sponsor_code" value="{{ old('sponsor_code') }}" maxlength="64" required autocomplete="off"
                       class="mld-input" placeholder="รหัสสมาชิก หรือรหัสแนะนำของผู้แนะนำ">
                <span class="mld-hint">ผู้แนะนำได้ค่าแนะนำตรง · ถ้าลูกตรงของเขาเต็มตามความกว้างที่ตั้งไว้ ระบบวางลงชั้นถัดไปให้</span>
            </div>
        </div>

        <p class="mld-sublbl mld-gap-t">ระดับสมาชิก</p>
        <div class="mld-radio-cards mld-gap-t" role="radiogroup" aria-label="ระดับสมาชิก">
            <label class="mld-radio-card">
                <input type="radio" name="member_type" value="consumer" x-model="type">
                <span><b><i class="fas fa-leaf mld-ink2"></i> ผู้บริโภค</b><small>อยู่ผังผู้บริโภค (PV) อย่างเดียว · ค่าเริ่มต้นของทุกคน</small></span>
            </label>
            <label class="mld-radio-card">
                <input type="radio" name="member_type" value="business" x-model="type">
                <span><b><i class="fas fa-crown mld-ink2"></i> นักธุรกิจ</b><small>อยู่ทั้งสองผัง · รับค่าบริหารสายงานจาก GP</small></span>
            </label>
        </div>
        <p class="mld-hint mld-gap-t" x-show="type === 'business'" x-cloak>
            <i class="fas fa-circle-info"></i>
            ระบบต่อเข้าผังผู้บริหารใต้นักธุรกิจคนแรกบนสายผู้แนะนำ
            @if($root)
                — ไม่มีก็ต่อใต้รากกลาง <b>{{ $root->user?->name ?? '-' }}</b> ({{ $root->member_code }})
            @else
                — ไม่มีก็อยู่บนสุดของผัง (ยังไม่ได้ตั้งรากกลาง)
            @endif
            · ย้ายแม่ภายหลังได้ที่หน้ารายละเอียดสมาชิก
        </p>

        @if($binaryEnabled)
            <div class="mld-form mld-gap-t">
                <div class="mld-field">
                    <label for="mc-leg" class="mld-label">ขา Binary (ไม่บังคับ)</label>
                    <select id="mc-leg" name="binary_position" class="mld-input">
                        <option value="">ให้ระบบเลือกตามกลยุทธ์ที่ตั้งไว้</option>
                        <option value="left" @selected(old('binary_position') === 'left')>ซ้าย</option>
                        <option value="right" @selected(old('binary_position') === 'right')>ขวา</option>
                    </select>
                </div>
            </div>
        @endif

        <div class="tp-divider mld-gap-t"></div>
        <div class="mld-actions mld-gap-t">
            <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy || {{ $plan ? 'false' : 'true' }}">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-user-plus'"></i>
                <span x-text="busy ? 'กำลังเพิ่ม…' : 'เพิ่มสมาชิก'">เพิ่มสมาชิก</span>
            </button>
            @if($plan)
                <span class="mld-hint">แผน: {{ $plan->name_th ?: $plan->name }} (แผนหลักของระบบ)</span>
            @endif
        </div>
    </form>
</div>
@endsection
