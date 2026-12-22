@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'สร้างหลักสูตรใหม่')

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: สร้างหลักสูตรทั่วไป (หลังบ้านห้องเรียน)
     ข้อมูลจาก Admin\ClassroomAdminController@createCourse: $categories
     บันทึกแล้วไปหน้าแก้ไขเพื่อเพิ่มโมดูล บทเรียน และข้อสอบท้ายหลักสูตร (ถ้าต้องการ)
     ════════════════════════════════════════════════════════════ --}}
@php
    $course = new \App\Models\ClassroomCourse(['level' => 'beginner', 'xp_reward' => 50, 'certificate_enabled' => true, 'is_featured' => false]);
@endphp
<div class="ac-scope" style="">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน · หลักสูตรทั่วไป</div>
            <h1 class="ac-h1">สร้างหลักสูตรใหม่</h1>
            <p class="tp-muted" style="margin:6px 0 0; font-size:.85rem;">กรอกข้อมูลหลักสูตรก่อน แล้วค่อยเพิ่มโมดูล บทเรียน (วิดีโอ/บทความ/แบบฝึกหัด) ในหน้าถัดไป</p>
        </div>
        <a href="{{ route('admin.classroom.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> ทุกคอร์ส</a>
    </div>

    @if($errors->any())
        <div class="tp-card ac-flash-bad">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.classroom.courses.store') }}" class="tp-card" style="display:flex; flex-direction:column; gap:14px;">
        @csrf
        <div>
            <label class="ac-label" for="title">ชื่อหลักสูตร</label>
            <input id="title" name="title" class="tp-input" maxlength="150" required value="{{ old('title') }}" placeholder="เช่น ถ่ายรูปสินค้าด้วยมือถือให้ขายดี">
            @error('title') <div class="ac-error">{{ $message }}</div> @enderror
        </div>
        <div>
            <label class="ac-label" for="description">คำอธิบาย</label>
            <textarea id="description" name="description" class="tp-input" rows="3" maxlength="3000">{{ old('description') }}</textarea>
            @error('description') <div class="ac-error">{{ $message }}</div> @enderror
        </div>

        @include('admin.classroom.partials.course-meta-fields', ['course' => $course, 'categories' => $categories])

        <label class="ac-row" style="gap:8px; cursor:pointer;">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', false)) style="width:18px; height:18px;">
            <span style="color:var(--ink); font-weight:600;">เปิดสอนทันที (แนะนำให้เพิ่มบทเรียนให้ครบก่อนค่อยเปิด)</span>
        </label>

        <div class="ac-row" style="justify-content:flex-end;">
            <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-plus"></i> สร้างหลักสูตร</button>
        </div>
    </form>
</div>
@endsection
