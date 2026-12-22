@extends('layouts.admin-v3')

@section('title', 'รายละเอียดบทบาท')

@section('content')
<div class="space-y-6">
    {{-- Back Link --}}
    <div>
        <a href="{{ route('admin.roles.index') }}" class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-sunken rounded-lg transition-all text-tr-ink bg-tr-sunken">
            <i class="fas fa-arrow-left"></i>
            กลับไปรายการบทบาท
        </a>
    </div>

    {{-- Premium Hero Header (Purple-Pink-Red for View) --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Orbs --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 right-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface"></div>
            <div class="absolute bottom-0 left-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface" style="animation-delay: 0.5s"></div>
        </div>

        {{-- Floating Icons --}}
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            <div class="absolute text-white/10 text-8xl top-10 right-20" style="animation: float 6s ease-in-out infinite">
                <i class="fas fa-user-shield"></i>
            </div>
        </div>

        {{-- Header Content --}}
        <div class="relative z-10">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <div class="p-4 tr-card">
                        <i class="fas fa-user-shield text-4xl text-tr-ink drop-shadow-lg"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white drop-shadow-lg">{{ $role->display_name }}</h1>
                        <p class="text-white/85 text-lg mt-1">รายละเอียดบทบาทและสิทธิ์การเข้าถึง</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.roles.permissions', $role) }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 hover:bg-white/20 text-white rounded-xl transition-all duration-200 bg-white/15">
                        <i class="fas fa-shield-alt"></i>
                        จัดการสิทธิ์
                    </a>
                    <a href="{{ route('admin.roles.edit', $role) }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 hover:bg-white/20 text-white rounded-xl transition-all duration-200 bg-white/15">
                        <i class="fas fa-edit"></i>
                        แก้ไข
                    </a>
                </div>
            </div>
        </div>
    </div>

<div class="max-w-5xl mx-auto">

    {{-- Stats Cards with Gradients --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
        {{-- Total Permissions Card (Indigo-Purple) --}}
        <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
            <div class="absolute -right-8 -top-8 opacity-10">
                <i class="fas fa-shield-alt text-9xl text-white"></i>
            </div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-5xl">🔐</span>
                    <div class="p-2 rounded-lg bg-white/15">
                        <i class="fas fa-shield-alt text-white text-xl"></i>
                    </div>
                </div>
                <p class="text-3xl font-bold text-white mb-1">{{ $role->permissions->count() }}</p>
                <p class="text-sm text-white/85">สิทธิ์ทั้งหมด</p>
            </div>
        </div>

        {{-- Total Users Card (Green-Emerald) --}}
        <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
            <div class="absolute -right-8 -top-8 opacity-10">
                <i class="fas fa-users text-9xl text-white"></i>
            </div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-5xl">👥</span>
                    <div class="p-2 rounded-lg bg-white/15">
                        <i class="fas fa-users text-white text-xl"></i>
                    </div>
                </div>
                <p class="text-3xl font-bold text-white mb-1">{{ $role->users->count() }}</p>
                <p class="text-sm text-white/85">ผู้ใช้ที่มีบทบาทนี้</p>
            </div>
        </div>

        {{-- Role Type Card (Amber-Orange) --}}
        <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
            <div class="absolute -right-8 -top-8 opacity-10">
                <i class="fas fa-cog text-9xl text-white"></i>
            </div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-5xl">⚙️</span>
                    <div class="p-2 rounded-lg bg-white/15">
                        <i class="fas fa-cog text-white text-xl"></i>
                    </div>
                </div>
                <div class="mt-2">
                    @if($role->is_system_role)
                        <p class="text-2xl font-bold text-white mb-1">ระบบ</p>
                        <p class="text-sm text-white/85">บทบาทระบบหลัก</p>
                    @else
                        <p class="text-2xl font-bold text-white mb-1">กำหนดเอง</p>
                        <p class="text-sm text-white/85">บทบาทที่กำหนดเอง</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Basic Info --}}
    <div class="border border-tr-border rounded-xl p-8 mb-6 bg-tr-surface">
        <h3 class="text-xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <i class="fas fa-info-circle text-tr-info"></i>
            ข้อมูลพื้นฐาน
        </h3>
        <div class="space-y-4">
            <div class="flex items-start gap-3 p-4 rounded-xl bg-tr-sunken">
                <div class="flex-shrink-0 mt-1">
                    <i class="fas fa-tag text-tr-info"></i>
                </div>
                <div class="flex-1">
                    <span class="text-sm font-medium text-tr-muted block mb-1">ชื่อบทบาท (ระบบ)</span>
                    <span class="font-semibold text-tr-ink">{{ $role->name }}</span>
                </div>
            </div>
            <div class="flex items-start gap-3 p-4 rounded-xl bg-tr-sunken">
                <div class="flex-shrink-0 mt-1">
                    <i class="fas fa-heading text-tr-gold-ink"></i>
                </div>
                <div class="flex-1">
                    <span class="text-sm font-medium text-tr-muted block mb-1">ชื่อที่แสดง</span>
                    <span class="font-semibold text-tr-ink">{{ $role->display_name }}</span>
                </div>
            </div>
            @if($role->description)
            <div class="flex items-start gap-3 p-4 rounded-xl bg-tr-sunken">
                <div class="flex-shrink-0 mt-1">
                    <i class="fas fa-align-left text-tr-gold-ink"></i>
                </div>
                <div class="flex-1">
                    <span class="text-sm font-medium text-tr-muted block mb-1">คำอธิบาย</span>
                    <p class="text-tr-ink">{{ $role->description }}</p>
                </div>
            </div>
            @endif
        </div>
    </div>

    {{-- Permissions --}}
    <div class="border border-tr-border rounded-xl p-8 mb-6 bg-tr-surface">
        <h3 class="text-xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <i class="fas fa-shield-alt text-tr-info"></i>
            สิทธิ์การเข้าถึง
        </h3>
        @if($role->permissions->count() > 0)
            @php
                $groupedPermissions = $role->permissions->groupBy('category');
            @endphp
            <div class="space-y-4">
                @foreach($groupedPermissions as $category => $categoryPermissions)
                    <div class="border-2 border-tr-border rounded-xl p-6 shadow-sm bg-tr-sunken">
                        <h4 class="font-bold text-tr-ink mb-4 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-tr-info-fill"></span>
                            {{ \App\Models\Permission::getCategoryDisplayName($category) }}
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                            @foreach($categoryPermissions as $permission)
                                <div class="flex items-start gap-3 p-3 rounded-lg hover:bg-tr-sunken transition-all bg-tr-sunken">
                                    <div class="flex-shrink-0 mt-0.5">
                                        <i class="fas fa-check-circle text-tr-success text-lg"></i>
                                    </div>
                                    <div class="flex-1">
                                        <div class="text-sm font-semibold text-tr-ink">
                                            {{ $permission->display_name }}
                                        </div>
                                        @if($permission->description)
                                            <div class="text-xs text-tr-muted mt-1">
                                                {{ $permission->description }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="text-center py-8">
                <i class="fas fa-shield-alt text-5xl text-tr-muted mb-3"></i>
                <p class="text-tr-muted">บทบาทนี้ยังไม่มีสิทธิ์ใดๆ</p>
            </div>
        @endif
    </div>

    {{-- Users with this role --}}
    <div class="border border-tr-border rounded-xl p-8 bg-tr-surface">
        <h3 class="text-xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <i class="fas fa-users text-tr-success"></i>
            ผู้ใช้ที่มีบทบาทนี้
        </h3>
        @if($role->users->count() > 0)
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-tr-line">
                    <thead class="bg-tr-sunken">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">
                                <i class="fas fa-user mr-2 text-tr-info"></i>
                                ชื่อ
                            </th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">
                                <i class="fas fa-envelope mr-2 text-tr-gold-ink"></i>
                                อีเมล
                            </th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">
                                <i class="fas fa-calendar mr-2 text-tr-gold-ink"></i>
                                วันที่สร้าง
                            </th>
                            <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase tracking-wider">
                                จัดการ
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line bg-tr-sunken">
                        @foreach($role->users as $user)
                            <tr class="hover:bg-tr-sunken transition-all">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="text-sm font-semibold text-tr-ink">{{ $user->name }}</div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-tr-muted">{{ $user->email }}</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-tr-muted">{{ $user->created_at->format('d/m/Y') }}</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                                    <a href="{{ route('admin.users.show', $user) }}"
                                       class="inline-flex items-center gap-2 px-4 py-2 rounded-lg transition-all duration-200 bg-tr-primary text-tr-on-primary">
                                        <i class="fas fa-eye"></i>
                                        ดูรายละเอียด
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-8">
                <i class="fas fa-users text-5xl text-tr-muted mb-3"></i>
                <p class="text-tr-muted">ยังไม่มีผู้ใช้ที่มีบทบาทนี้</p>
            </div>
        @endif
    </div>
</div>
</div>
@endsection
