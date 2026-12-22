@extends('layouts.admin-v3')

@section('title', 'จัดการบทบาทและสิทธิ์')

@section('content')
<div class="space-y-6">
    {{-- Premium Hero Header --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Orbs --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 right-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface"></div>
            <div class="absolute bottom-0 left-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface" style="animation-delay: 0.5s"></div>
        </div>

        {{-- Floating Icons --}}
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            <div class="absolute text-white/10 text-8xl top-10 right-20" style="animation: float 6s ease-in-out infinite">
                <i class="fas fa-shield-alt"></i>
            </div>
        </div>

        {{-- Header Content --}}
        <div class="relative z-10">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                <div class="flex items-center gap-4">
                    <div class="p-4 tr-card">
                        <i class="fas fa-user-shield text-4xl text-tr-ink drop-shadow-lg"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white drop-shadow-lg">จัดการบทบาทและสิทธิ์</h1>
                        <p class="text-white/85 text-lg mt-1">กำหนดและจัดการบทบาทและสิทธิ์ของผู้ใช้ในระบบ</p>
                    </div>
                </div>
                <div>
                    <a href="{{ route('admin.roles.create') }}"
                       class="hover:bg-white/20 text-white px-6 py-3 rounded-xl text-sm font-semibold flex items-center gap-2 transition-all duration-300 border border-white/30 group bg-white/15">
                        <i class="fas fa-plus transition-transform duration-300"></i>
                        สร้างบทบาทใหม่
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div>
        <h2 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-2">
            <i class="fas fa-chart-bar" style="color: var(--arrow-x-primary-start)"></i>
            สถิติภาพรวม
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            {{-- Total Roles --}}
            <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
                <div class="absolute -right-8 -top-8 opacity-10">
                    <i class="fas fa-user-tag text-9xl text-white"></i>
                </div>
                <div class="relative z-10">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-5xl">🔐</span>
                        <span class="px-2 py-1 rounded-lg text-xs font-semibold text-white bg-white/15">Total</span>
                    </div>
                    <p class="text-white/85 text-sm mb-1">จำนวนบทบาท</p>
                    <p class="text-3xl font-bold text-white">{{ $roles->count() }}</p>
                    <p class="text-xs text-white/85 mt-2">Total Roles</p>
                </div>
            </div>

            {{-- System Roles --}}
            <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
                <div class="absolute -right-8 -top-8 opacity-10">
                    <i class="fas fa-cog text-9xl text-white"></i>
                </div>
                <div class="relative z-10">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-5xl">⚙️</span>
                        <span class="px-2 py-1 rounded-lg text-xs font-semibold text-white bg-white/15">System</span>
                    </div>
                    <p class="text-white/85 text-sm mb-1">บทบาทระบบ</p>
                    <p class="text-3xl font-bold text-white">{{ $roles->where('is_system_role', true)->count() }}</p>
                    <p class="text-xs text-white/85 mt-2">System Roles</p>
                </div>
            </div>

            {{-- Total Users --}}
            <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
                <div class="absolute -right-8 -top-8 opacity-10">
                    <i class="fas fa-users text-9xl text-white"></i>
                </div>
                <div class="relative z-10">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-5xl">👥</span>
                        <span class="px-2 py-1 rounded-lg text-xs font-semibold text-white bg-white/15">Users</span>
                    </div>
                    <p class="text-white/85 text-sm mb-1">ผู้ใช้ทั้งหมด</p>
                    <p class="text-3xl font-bold text-white">{{ $roles->sum('users_count') }}</p>
                    <p class="text-xs text-white/85 mt-2">Total Users</p>
                </div>
            </div>
        </div>
    </div>

<div class="max-w-7xl mx-auto">

    <!-- Roles List -->
    <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            บทบาท
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            คำอธิบาย
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            สิทธิ์
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ผู้ใช้
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ประเภท
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line tr-card">
                    @forelse($roles as $role)
                    <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <span class="text-tr-gold-ink font-bold text-lg">{{ substr($role->display_name, 0, 1) }}</span>
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-tr-ink">{{ $role->display_name }}</div>
                                    <div class="text-xs text-tr-muted">{{ $role->name }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-sm text-tr-muted">
                                {{ $role->description ?? '-' }}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-info bg-tr-info-soft">
                                {{ $role->permissions_count }} สิทธิ์
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-success bg-tr-success-soft">
                                {{ $role->users_count }} คน
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($role->is_system_role)
                            <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-warning bg-tr-warning-soft">
                                ระบบ
                            </span>
                            @else
                            <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-ink bg-tr-sunken">
                                กำหนดเอง
                            </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('admin.roles.show', $role) }}"
                                   class="text-tr-info hover:text-tr-info"
                                   title="ดูรายละเอียด">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                    </svg>
                                </a>
                                <a href="{{ route('admin.roles.edit', $role) }}"
                                   class="text-tr-info hover:text-tr-info"
                                   title="แก้ไข">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                    </svg>
                                </a>
                                <a href="{{ route('admin.roles.permissions', $role) }}"
                                   class="text-tr-gold-ink hover:text-tr-gold-ink"
                                   title="จัดการสิทธิ์">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                                    </svg>
                                </a>
                                @if($role->users_count == 0 && !$role->is_system_role)
                                <form action="{{ route('admin.roles.destroy', $role) }}" method="POST" class="inline-block"
                                      onsubmit="return confirm('คุณแน่ใจหรือไม่ว่าต้องการลบบทบาทนี้?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-tr-danger hover:text-tr-danger" title="ลบ">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <span class="text-6xl mb-4">🔐</span>
                                <p class="text-tr-muted text-lg mb-2">ยังไม่มีบทบาทในระบบ</p>
                                <p class="text-tr-muted text-sm mb-4">เริ่มต้นสร้างบทบาทเพื่อกำหนดสิทธิ์ให้กับผู้ใช้</p>
                                <a href="{{ route('admin.roles.create') }}"
                                   class="px-4 py-2 rounded-xl transition-all duration-200 bg-tr-primary text-tr-on-primary">
                                    สร้างบทบาทแรก
                                </a>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if(session('success'))
    <div class="mt-4 border border-tr-success text-tr-success px-4 py-3 rounded-xl bg-tr-success-soft">
        {{ session('success') }}
    </div>
    @endif

    @if(session('error'))
    <div class="mt-4 border border-tr-danger text-tr-danger px-4 py-3 rounded-xl bg-tr-danger-soft">
        {{ session('error') }}
    </div>
    @endif
</div>
</div>
@endsection
