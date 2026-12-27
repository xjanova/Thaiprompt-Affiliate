@extends('layouts.admin-royal')

@section('title', 'จัดการสิทธิ์')

@section('content')
<div class="space-y-5">
    <x-royal.page-header :title="'จัดการสิทธิ์: ' . $role->display_name" icon="fa-shield-halved"
        :sub="$role->accessSummary()"
        :back="route('admin.roles.show', $role)" />

    @include('admin.roles._scope-note')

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
