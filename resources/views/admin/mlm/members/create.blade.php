{{--
    เพิ่มสมาชิกเอง (แอดมิน) — MlmMemberController::create/store · ธีม admin-royal (tr-*)

    (2026-12-18) เดิมโหลดผู้ใช้ทุกคน + สมาชิกทุกคนลง dropdown และให้เลือกแผน/ขา Binary
    ตอนนี้: กรอกอีเมล/เบอร์/รหัส ระบบหาเอง · ต่อสายทางเดียวกับสมัครเอง (ReferralShareService::enroll)
            · เลือกระดับสมาชิก (ผู้บริโภค / นักธุรกิจ) ได้ทันที · ไม่เลือกขา Binary (ระบบเดิม วางเองตอนต่อสาย)
    ตัวแปร: $plan (?MlmPlan), $root (?MlmMember)
--}}
@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'เพิ่มสมาชิก')

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5" x-data="{ type: @js(old('member_type', 'consumer')), busy: false }" @pageshow.window="busy = false">

    <x-royal.page-header title="เพิ่มสมาชิกเอง" icon="fa-plus" class="!mb-0" sub="ใช้กับผู้ใช้ที่มีบัญชีแล้วแต่ยังไม่อยู่ในสายงาน — ระบบวางตำแหน่งในผังผู้บริโภคตามกติกาความกว้างเดียวกับตอนสมัครเอง" :back="route('admin.mlm.members.index')" />

    @if($errors->any())
        <div class="tr-alert is-danger" role="alert">
            <i class="fas fa-circle-xmark"></i>
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    @unless($plan)
        <div class="tr-alert is-warning" role="status">
            <i class="fas fa-triangle-exclamation"></i>
            <div>ยังไม่มีแผนคอมมิชชันในระบบ — <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.settings.index') }}">ตั้งค่าสายงาน</a> ก่อนเพิ่มสมาชิก</div>
        </div>
    @endunless

    <form method="POST" action="{{ route('admin.mlm.members.store') }}" class="tr-card" @submit="if (busy) { $event.preventDefault(); } else { busy = true; }">
        @csrf

        <x-royal.section title="ข้อมูลสมาชิกใหม่" icon="fa-user-plus">


        <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
            <div class="flex flex-col gap-1.5 min-w-0">
                <label for="mc-user" class="tr-label">ผู้ใช้ที่จะเพิ่ม *</label>
                <input id="mc-user" type="text" name="user_ref" value="{{ old('user_ref') }}" maxlength="191" required autocomplete="off"
                       class="tr-input" placeholder="อีเมล · เบอร์โทร · รหัสแนะนำ · หรือ #เลขผู้ใช้">
                <span class="tr-help">ต้องเป็นผู้ใช้ที่ยังไม่เป็นสมาชิกสายงาน</span>
            </div>
            <div class="flex flex-col gap-1.5 min-w-0">
                <label for="mc-sponsor" class="tr-label">รหัสผู้แนะนำ *</label>
                <input id="mc-sponsor" type="text" name="sponsor_code" value="{{ old('sponsor_code') }}" maxlength="64" required autocomplete="off"
                       class="tr-input" placeholder="รหัสสมาชิก หรือรหัสแนะนำของผู้แนะนำ">
                <span class="tr-help">ผู้แนะนำได้ค่าแนะนำตรง · ถ้าลูกตรงของเขาเต็มตามความกว้างที่ตั้งไว้ ระบบวางลงชั้นถัดไปให้</span>
            </div>
        </div>

        <p class="text-xs font-bold text-tr-muted mt-3">ระดับสมาชิก</p>
        <div class="grid gap-2.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))] mt-3" role="radiogroup" aria-label="ระดับสมาชิก">
            <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
                <input type="radio" name="member_type" value="consumer" x-model="type">
                <span><b><i class="fas fa-leaf text-tr-muted"></i> ผู้บริโภค</b><small>อยู่ผังผู้บริโภค (PV) อย่างเดียว · ค่าเริ่มต้นของทุกคน</small></span>
            </label>
            <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
                <input type="radio" name="member_type" value="business" x-model="type">
                <span><b><i class="fas fa-crown text-tr-muted"></i> นักธุรกิจ</b><small>อยู่ทั้งสองผัง · รับค่าบริหารสายงานจาก GP ค่าเที่ยว และค่าหิ้ว</small></span>
            </label>
        </div>
        <p class="tr-help mt-3" x-show="type === 'business'" x-cloak>
            <i class="fas fa-circle-info"></i>
            ระบบต่อเข้าผังผู้บริหารใต้นักธุรกิจคนแรกบนสายผู้แนะนำ
            @if($root)
                — ไม่มีก็ต่อใต้รากกลาง <b>{{ $root->user?->name ?? '-' }}</b> ({{ $root->member_code }})
            @else
                — ไม่มีก็อยู่บนสุดของผัง (ยังไม่ได้ตั้งรากกลาง)
            @endif
            · ย้ายแม่ภายหลังได้ที่หน้ารายละเอียดสมาชิก
        </p>
        </x-royal.section>
        <div class="tr-savebar">
            <span class="tr-hint flex-1 min-w-0">
                @if($plan)
                <span class="tr-help">แผน: {{ $plan->name_th ?: $plan->name }} (แผนหลักของระบบ)</span>
            @endif
            </span>
            <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy || {{ $plan ? 'false' : 'true' }}">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-user-plus'"></i>
                <span x-text="busy ? 'กำลังเพิ่ม…' : 'เพิ่มสมาชิก'">เพิ่มสมาชิก</span>
            </button>
        </div>
    </form>
</div>
@endsection
