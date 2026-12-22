@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'สร้างหลักสูตรใหม่')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: สร้างหลักสูตรทั่วไป (หลังบ้านห้องเรียน)
     ข้อมูลจาก Admin\ClassroomAdminController@createCourse: $categories
     บันทึกแล้วไปหน้าแก้ไขเพื่อเพิ่มโมดูล บทเรียน และข้อสอบท้ายหลักสูตร (ถ้าต้องการ)
     ════════════════════════════════════════════════════════════ --}}
@php
    $course = new \App\Models\ClassroomCourse(['level' => 'beginner', 'xp_reward' => 50, 'certificate_enabled' => true, 'is_featured' => false]);
@endphp
<div class="min-w-0 space-y-4 md:space-y-5" style="">
    <x-royal.page-header icon="fa-graduation-cap" :back="route('admin.classroom.index')" class="!mb-0" title="สร้างหลักสูตรใหม่">
        <x-slot:sub>กรอกข้อมูลหลักสูตรก่อน แล้วค่อยเพิ่มโมดูล บทเรียน (วิดีโอ/บทความ/แบบฝึกหัด) ในหน้าถัดไป</x-slot:sub>
    </x-royal.page-header>

    @if($errors->any())
        <div class="tr-card tr-card-body border-l-4 border-l-tr-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.classroom.courses.store') }}" class="min-w-0">
        @csrf
        <section class="tr-card">
        <x-royal.section :title="'ข้อมูลหลักสูตร'" icon="fa-graduation-cap">
        <div class="flex flex-col gap-3.5">
        <div>
            <label class="tr-label" for="title">ชื่อหลักสูตร</label>
            <input id="title" name="title" class="tr-input" maxlength="150" required value="{{ old('title') }}" placeholder="เช่น ถ่ายรูปสินค้าด้วยมือถือให้ขายดี">
            @error('title') <div class="tr-error">{{ $message }}</div> @enderror
        </div>
        <div>
            <label class="tr-label" for="description">คำอธิบาย</label>
            <textarea id="description" name="description" class="tr-textarea" rows="3" maxlength="3000">{{ old('description') }}</textarea>
            @error('description') <div class="tr-error">{{ $message }}</div> @enderror
        </div>

        @include('admin.classroom.partials.course-meta-fields', ['course' => $course, 'categories' => $categories])

        <label class="flex flex-wrap items-center gap-2 cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input class="w-[18px] h-[18px]" type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', false))>
            <span class="text-tr-ink font-semibold">เปิดสอนทันที (แนะนำให้เพิ่มบทเรียนให้ครบก่อนค่อยเปิด)</span>
        </label>
        </div>
        </x-royal.section>
        </section>
        <div class="tr-savebar">
            <span class="flex-1"></span>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> สร้างหลักสูตร</button>
        </div>
    </form>
</div>
@endsection
