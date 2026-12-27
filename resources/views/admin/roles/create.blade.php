@extends('layouts.admin-royal')

@section('title', 'สร้างบทบาทใหม่')

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="สร้างบทบาทใหม่" icon="fa-user-shield" sub="กำหนดชื่อและสิทธิ์สำหรับบทบาทใหม่" :back="route('admin.roles.index')" />

    <form action="{{ route('admin.roles.store') }}" method="POST" class="space-y-4" data-once>
        @csrf
        @include('admin.roles._form', ['role' => null])
        @include('admin.roles._scope-note', ['role' => null])
        @include('admin.roles._permission-picker', ['selected' => old('permissions', [])])
                <x-royal.savebar label="บันทึก" :cancel="route('admin.roles.index')" />
    </form>
</div>
@endsection
