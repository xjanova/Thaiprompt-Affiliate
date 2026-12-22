@extends('layouts.admin-royal')

@section('title', 'จัดการสิทธิ์')

@section('content')
<div class="space-y-5">
    <x-royal.page-header :title="'จัดการสิทธิ์: ' . $role->display_name" icon="fa-shield-halved"
        :sub="'กำหนดสิทธิ์การเข้าถึงสำหรับบทบาทนี้ (' . number_format($permissions->flatten()->count()) . ' สิทธิ์ทั้งหมด)'"
        :back="route('admin.roles.show', $role)" />

    <div class="grid grid-cols-2 md:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="สิทธิ์ทั้งหมด" :value="number_format($permissions->flatten()->count())" icon="fa-list" />
        <x-royal.kpi label="หมวดหมู่" :value="number_format($permissions->count())" icon="fa-folder" tone="info" />
        <x-royal.kpi label="ผู้ใช้ในบทบาท" :value="number_format($role->users()->count())" icon="fa-users" tone="success" />
    </div>

    <form action="{{ route('admin.roles.permissions.update', $role) }}" method="POST" id="permissionForm" class="space-y-4" data-once>
        @csrf
        @method('PUT')
        @include('admin.roles._permission-picker', ['selected' => $rolePermissions])
        <div class="tr-bulk justify-end">
            <a href="{{ route('admin.roles.show', $role) }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-gold"><i class="fas fa-floppy-disk"></i> บันทึกสิทธิ์</button>
        </div>
    </form>
</div>
@endsection
