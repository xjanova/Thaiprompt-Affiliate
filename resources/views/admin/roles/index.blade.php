@extends('layouts.admin-royal')

@section('title', 'จัดการบทบาทและสิทธิ์')

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="บทบาทและสิทธิ์" icon="fa-user-shield" sub="กำหนดและจัดการบทบาทและสิทธิ์ของผู้ใช้ในระบบ">
        @can('create', \App\Models\Role::class)
            <a href="{{ route('admin.roles.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> สร้างบทบาทใหม่</a>
        @endcan
    </x-royal.page-header>

    @cannot('create', \App\Models\Role::class)
        @include('admin.roles._locked')
    @endcannot

    <x-royal.stats :items="[
        ['label' => 'จำนวนบทบาท', 'value' => number_format($roles->count()), 'icon' => 'fa-user-tag'],
        ['label' => 'บทบาทระบบ', 'value' => number_format($roles->where('is_system_role', true)->count()), 'icon' => 'fa-gear', 'tone' => 'warning'],
        ['label' => 'ผู้ใช้ที่มีบทบาท', 'value' => number_format($roles->sum('users_count')), 'icon' => 'fa-users', 'tone' => 'success'],
    ]" />

    <x-royal.card flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>บทบาท</th><th>คำอธิบาย</th><th class="num">สิทธิ์</th><th class="num">ผู้ใช้</th><th>ประเภท</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($roles as $role)
                        <tr>
                            <td data-label="บทบาท">
                                <a href="{{ route('admin.roles.show', $role) }}" class="tr-link font-semibold">{{ $role->display_name }}</a>
                                <span class="sub">{{ $role->name }}</span>
                            </td>
                            <td data-label="คำอธิบาย" class="text-tr-muted">{{ $role->description ?? '-' }}</td>
                            <td data-label="สิทธิ์" class="num">{{ number_format($role->permissions_count) }}</td>
                            <td data-label="ผู้ใช้" class="num">{{ number_format($role->users_count) }}</td>
                            <td data-label="ประเภท">
                                <x-royal.status :tone="$role->is_system_role ? 'warning' : 'neutral'" :icon="$role->is_system_role ? 'fa-lock' : 'fa-sliders'" :label="$role->is_system_role ? 'ระบบ' : 'กำหนดเอง'" />
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.roles.show', $role) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด"><i class="fas fa-eye"></i><span class="md:sr-only">ดู</span></a>
                                @can('update', $role)
                                @component('admin.users._row-menu')
                                    <a href="{{ route('admin.roles.edit', $role) }}" class="tr-btn tr-btn-sm tr-btn-ghost" title="แก้ไข"><i class="fas fa-pen"></i><span>แก้ไข</span></a>
                                <a href="{{ route('admin.roles.permissions', $role) }}" class="tr-btn tr-btn-sm tr-btn-ghost" title="จัดการสิทธิ์"><i class="fas fa-key"></i><span>สิทธิ์</span></a>
                                @if($role->users_count == 0 && !$role->is_system_role)
                                    <form action="{{ route('admin.roles.destroy', $role) }}" method="POST" class="inline"
                                          data-confirm="คุณแน่ใจหรือไม่ว่าต้องการลบบทบาทนี้?" data-confirm-ok="ลบบทบาท" data-confirm-tone="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger" title="ลบ"><i class="fas fa-trash"></i><span>ลบ</span></button>
                                    </form>
                                @endif
                                @endcomponent
                                @endcan
</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full">
                            <x-royal.empty title="ยังไม่มีบทบาทในระบบ" text="เริ่มต้นสร้างบทบาทเพื่อกำหนดสิทธิ์ให้กับผู้ใช้" icon="fa-user-shield">
                                @can('create', \App\Models\Role::class)
                                    <a href="{{ route('admin.roles.create') }}" class="tr-btn tr-btn-primary">สร้างบทบาทแรก</a>
                                @endcan
                            </x-royal.empty>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>
</div>
@endsection
