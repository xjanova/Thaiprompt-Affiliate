@extends('layouts.admin-royal')

@section('title', 'จัดการบทบาทและสิทธิ์')

@php
    use App\Support\MemberDirectory;
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="บทบาทและสิทธิ์" icon="fa-user-shield" sub="บทบาทกำหนดว่าบัญชีเข้าใช้งานส่วนไหนของระบบได้">
        <a href="{{ route('admin.users.staff') }}" class="tr-btn"><i class="fas fa-user-tie"></i> ทีมงานหลังบ้าน</a>
        @can('create', \App\Models\Role::class)
            <a href="{{ route('admin.roles.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> สร้างบทบาทใหม่</a>
        @endcan
    </x-royal.page-header>

    @cannot('create', \App\Models\Role::class)
        @include('admin.roles._locked')
    @endcannot

    <x-royal.card title="บทบาททั้งหมด" icon="fa-user-tag" flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>บทบาท</th><th>เข้าใช้งานได้</th><th class="num">ผู้ใช้</th><th>สิทธิ์ที่มีผลจริง</th><th>ชนิด</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($roles as $role)
                        <tr>
                            <td data-label="บทบาท">
                                <div class="min-w-0">
                                <a href="{{ route('admin.roles.show', $role) }}" class="tr-link font-semibold">{{ $role->display_name }}</a>
                                <span class="sub">{{ $role->name }}</span>
                                </div>
                            </td>
                            <td data-label="เข้าใช้งานได้">{{ $role->accessSummary() }}</td>
                            <td data-label="ผู้ใช้" class="num">
                                @if($role->users_count)
                                    <a href="{{ route('admin.users.index', ['role' => $role->name]) }}" class="tr-link">{{ number_format($role->users_count) }}</a>
                                @else
                                    0
                                @endif
                            </td>
                            <td data-label="สิทธิ์ที่มีผลจริง">
                                <div class="min-w-0">
                                @if($role->name === 'super_admin')
                                    ทั้งหมด
                                    <span class="sub">บัญชีที่ได้สิทธิ์สูงสุดจริง {{ number_format($superAdmins) }} คน</span>
                                @elseif($role->opensBackOffice())
                                    {{ number_format($role->enforced_count) }} จาก {{ count(\App\Support\AdminPermissionCatalog::ENFORCED) }}
                                @else
                                    <span class="tr-hint">ไม่ใช้</span>
                                @endif
                                </div>
                            </td>
                            <td data-label="ชนิด">
                                @if($role->isLegacy())
                                    <x-royal.status tone="neutral" icon="fa-box-archive" label="รุ่นเก่า" />
                                @else
                                    <x-royal.status :tone="$role->is_system_role ? 'warning' : 'info'" :icon="$role->is_system_role ? 'fa-lock' : 'fa-sliders'" :label="$role->is_system_role ? 'ระบบ' : 'สร้างเอง'" />
                                @endif
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.roles.show', $role) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด"><i class="fas fa-eye"></i><span class="md:sr-only">ดู</span></a>
                                @can('update', $role)
                                    @component('admin.users._row-menu')
                                        <a href="{{ route('admin.roles.edit', $role) }}" class="tr-btn tr-btn-sm tr-btn-ghost" title="แก้ไข"><i class="fas fa-pen"></i><span>แก้ไข</span></a>
                                        <a href="{{ route('admin.roles.permissions', $role) }}" class="tr-btn tr-btn-sm tr-btn-ghost" title="จัดการสิทธิ์"><i class="fas fa-key"></i><span>สิทธิ์</span></a>
                                        @if($role->users_count == 0 && !$role->is_system_role)
                                            <form action="{{ route('admin.roles.destroy', $role) }}" method="POST" class="inline"
                                                  data-confirm="ลบบทบาทนี้?" data-confirm-ok="ลบบทบาท" data-confirm-tone="danger">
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
                        <tr><td colspan="6" class="full"><x-royal.empty title="ยังไม่มีบทบาทในระบบ" icon="fa-user-shield" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>

    {{-- ประเภทสมาชิกไม่ใช่บทบาท: คนเดียวเป็นได้หลายประเภท และได้มาจากการสมัครหรือแต่งตั้ง --}}
    <x-royal.card title="ประเภทสมาชิก" icon="fa-users" hint="ได้จากการสมัครหรือแต่งตั้ง ไม่ต้องเปลี่ยนบทบาท">
        <div class="flex flex-wrap gap-2">
            @foreach(MemberDirectory::TYPES as $key => [$label, $icon])
                <a href="{{ route('admin.users.index', ['type' => $key]) }}" class="tr-btn tr-btn-sm"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }} <b class="tr-num">{{ number_format($typeCounts[$key]) }}</b></a>
            @endforeach
        </div>
    </x-royal.card>
</div>
@endsection
