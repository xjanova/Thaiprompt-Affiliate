@extends('layouts.admin-royal')

@section('title', 'เพิ่มฐานความรู้ - LINE AI Bot')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="เพิ่มฐานความรู้" icon="fa-book" :sub="$setting->name.' · '.strtoupper($setting->provider)" :back="route('admin.line-bot.ai.knowledge.index', $setting->id)" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <x-royal.card title="แหล่งข้อมูล" icon="fa-book-open" class="xl:col-span-2">
        <form action="{{ route('admin.line-bot.ai.knowledge.store', $setting->id) }}" method="POST" enctype="multipart/form-data" data-once>
            @csrf
            @include('admin.line-bot.ai.knowledge._form')
            <div class="flex flex-wrap justify-end gap-2 mt-4">
                <a href="{{ route('admin.line-bot.ai.knowledge.index', $setting->id) }}" class="tr-btn">ยกเลิก</a>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มฐานความรู้</button>
            </div>
        </form>
    </x-royal.card>
    <x-royal.card title="คำแนะนำ" icon="fa-circle-info">
        <ul class="list-disc pl-5 space-y-1 m-0 text-tr-muted">
            <li>ข้อความ: พิมพ์ข้อมูลที่ต้องการให้ AI รู้โดยตรง ใส่รายละเอียดให้ครบ</li>
            <li>ลิงก์ URL: ใช้หน้าเว็บที่เปิดได้แบบสาธารณะ</li>
            <li>ไฟล์: เอกสารไม่เกิน 10MB</li>
            <li>ข้อมูลภายใน: ระบุ path หรือชื่อแหล่งข้อมูลในระบบ</li>
        </ul>
    </x-royal.card>
    </div>
</div>
@endsection
