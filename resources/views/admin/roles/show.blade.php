@extends('layouts.admin-royal')

@section('title', 'รายละเอียดบทบาท')

@php
    $plain = fn ($c) => preg_replace('/^[^\p{Thai}A-Za-z0-9]+/u', '', \App\Models\Permission::getCategoryDisplayName($c));
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header :title="$role->display_name" icon="fa-user-shield" :sub="$role->accessSummary()" :back="route('admin.roles.index')">
        @can('update', $role)
            <a href="{{ route('admin.roles.permissions', $role) }}" class="tr-btn"><i class="fas fa-key"></i> จัดการสิทธิ์</a>
            <a href="{{ route('admin.roles.edit', $role) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen"></i> แก้ไข</a>
        @endcan
    </x-royal.page-header>

    @cannot('update', $role)
        @include('admin.roles._locked')
    @endcannot

    <x-royal.stats :items="[
        ['label' => 'สิทธิ์ที่มีผลจริง', 'value' => $role->name === 'super_admin' ? 'ทั้งหมด' : number_format($role->opensBackOffice() ? $role->permissions->filter(fn ($p) => \App\Support\AdminPermissionCatalog::isEnforced($p->name))->count() : 0), 'icon' => 'fa-shield-halved'],
        ['label' => 'ผู้ใช้ที่มีบทบาทนี้', 'value' => number_format($users->total()), 'icon' => 'fa-users', 'tone' => 'success', 'href' => route('admin.users.index', ['role' => $role->name])],
        ['label' => 'ชนิดบทบาท', 'value' => $role->isLegacy() ? 'รุ่นเก่า' : ($role->is_system_role ? 'ระบบ' : 'สร้างเอง'), 'icon' => 'fa-gear', 'tone' => 'warning'],
    ]" />

    @include('admin.roles._scope-note')

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>ชื่อบทบาท (ระบบ)</dt><dd>{{ $role->name }}</dd></div>
                <div><dt>ชื่อที่แสดง</dt><dd>{{ $role->display_name }}</dd></div>
                @if($role->description)<div><dt>คำอธิบาย</dt><dd>{{ $role->description }}</dd></div>@endif
            </dl>
        </x-royal.card>

        <x-royal.card title="สิทธิ์การเข้าถึง" icon="fa-shield-halved" class="xl:col-span-2">
            @forelse($role->permissions->groupBy('category') as $category => $categoryPermissions)
                <div class="py-3 border-t border-tr-line first:border-0 first:pt-0">
                    <h3 class="font-semibold mb-2">{{ $plain((string) $category) }}</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach($categoryPermissions as $permission)
                            <span class="tr-pill" title="{{ $permission->description }}"><i class="fas fa-check text-tr-success"></i>{{ $permission->display_name }}</span>
                        @endforeach
                    </div>
                </div>
            @empty
                <x-royal.empty title="บทบาทนี้ยังไม่มีสิทธิ์ใดๆ" icon="fa-shield-halved" />
            @endforelse
        </x-royal.card>
    </div>

    <x-royal.card title="ผู้ใช้ที่มีบทบาทนี้" icon="fa-users" flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ชื่อ</th><th>อีเมล</th><th>วันที่สร้าง</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td data-label="ชื่อ" class="font-semibold">{{ $user->name }}</td>
                            <td data-label="อีเมล" class="text-tr-muted break-all">{{ $user->email }}</td>
                            <td data-label="วันที่สร้าง" class="tr-num">{{ optional($user->created_at)->format('d/m/Y') }}</td>
                            <td class="act"><a href="{{ route('admin.users.show', $user) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye"></i> ดูรายละเอียด</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="full"><x-royal.empty title="ยังไม่มีผู้ใช้ที่มีบทบาทนี้" icon="fa-users" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($users->hasPages())
            <div class="p-4 flex justify-center">{{ $users->links('components.royal.pagination') }}</div>
        @endif
    </x-royal.card>
</div>
@endsection
