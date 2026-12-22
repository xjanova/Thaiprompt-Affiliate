@extends('layouts.admin-royal')

@section('title', 'แก้ไขบทบาท')

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="แก้ไขบทบาท" icon="fa-user-pen" :sub="'แก้ไขข้อมูลและสิทธิ์ของบทบาท: ' . $role->display_name" :back="route('admin.roles.index')" />

    @if($role->is_system_role)
        <div class="tr-alert is-warning">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
            <div><strong>บทบาทระบบ</strong> นี่คือบทบาทระบบที่สำคัญต่อการทำงานของแอปพลิเคชัน กรุณาระมัดระวังในการแก้ไข</div>
        </div>
    @endif

    <form action="{{ route('admin.roles.update', $role) }}" method="POST" class="space-y-4" data-once>
        @csrf
        @method('PUT')
        @include('admin.roles._form')
        @include('admin.roles._permission-picker', ['selected' => old('permissions', $rolePermissions)])
        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('admin.roles.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึกการแก้ไข</button>
        </div>
    </form>
</div>
@endsection
