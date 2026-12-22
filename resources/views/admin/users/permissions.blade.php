@extends('layouts.admin-v3')

@section('title', 'จัดการสิทธิ์ผู้ใช้ - ' . $user->name)

@section('content')
<div class="space-y-6">
    {{-- Back Link --}}
    <div>
        <a href="{{ route('admin.users.index') }}" class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-sunken rounded-lg transition-all text-tr-ink bg-tr-sunken">
            <i class="fas fa-arrow-left"></i>
            กลับไปรายการผู้ใช้
        </a>
    </div>

    {{-- Premium Hero Header (Purple-Pink-Red for Permissions Management) --}}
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

        {{-- User Profile with Permissions Info --}}
        <div class="relative z-10">
            <div class="flex items-center gap-6">
                @if($user->profile_picture_url)
                    <img src="{{ $user->profile_picture_url }}"
                         alt="{{ $user->name }}"
                         class="h-24 w-24 rounded-xl object-cover ring-4 ring-tr-border">
                @else
                    <div class="h-24 w-24 flex items-center justify-center text-3xl font-bold text-tr-ink ring-4 ring-tr-border tr-card">
                        {{ strtoupper(substr($user->name, 0, 2)) }}
                    </div>
                @endif
                <div>
                    <h1 class="text-2xl font-bold text-white drop-shadow-lg">{{ $user->name }}</h1>
                    <p class="text-white/85 text-lg mt-1">{{ $user->email }}</p>
                    <div class="mt-2">
                        @if($user->is_super_admin)
                            <span class="inline-flex items-center gap-2 px-4 py-2 text-tr-gold rounded-lg font-semibold bg-tr-warning-fill">
                                <i class="fas fa-crown"></i>
                                Super Admin
                            </span>
                        @else
                            <span class="inline-flex items-center gap-2 px-4 py-2 text-white rounded-lg font-semibold bg-white/15">
                                <i class="fas fa-user"></i>
                                {{ ucfirst($user->role) }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Permission Summary Stats Cards --}}
    @php
        $totalPermissions = 8;
        $userPermissions = $user->permissions ?? [];
        $grantedPermissions = $user->is_super_admin ? $totalPermissions : count($userPermissions);
        $accessPercentage = round(($grantedPermissions / $totalPermissions) * 100);
    @endphp

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        {{-- Granted Permissions Card (Blue-Indigo) --}}
        <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
            <div class="absolute -right-8 -top-8 opacity-10">
                <i class="fas fa-check-circle text-9xl text-white"></i>
            </div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-5xl">✅</span>
                    <div class="p-2 rounded-lg bg-white/15">
                        <i class="fas fa-check-circle text-white text-xl"></i>
                    </div>
                </div>
                <p class="text-3xl font-bold text-white mb-1">{{ $grantedPermissions }}</p>
                <p class="text-sm text-white/85">สิทธิ์ที่ได้รับ</p>
            </div>
        </div>

        {{-- Total Permissions Card (Gray) --}}
        <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
            <div class="absolute -right-8 -top-8 opacity-10">
                <i class="fas fa-list text-9xl text-white"></i>
            </div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-5xl">📋</span>
                    <div class="p-2 rounded-lg bg-white/15">
                        <i class="fas fa-list text-white text-xl"></i>
                    </div>
                </div>
                <p class="text-3xl font-bold text-white mb-1">{{ $totalPermissions }}</p>
                <p class="text-sm text-white/80">สิทธิ์ทั้งหมด</p>
            </div>
        </div>

        {{-- Access Level Card (Green-Emerald) --}}
        <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
            <div class="absolute -right-8 -top-8 opacity-10">
                <i class="fas fa-percentage text-9xl text-white"></i>
            </div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-5xl">📊</span>
                    <div class="p-2 rounded-lg bg-white/15">
                        <i class="fas fa-percentage text-white text-xl"></i>
                    </div>
                </div>
                <p class="text-3xl font-bold text-white mb-1">{{ $accessPercentage }}%</p>
                <p class="text-sm text-white/85">ระดับการเข้าถึง</p>
            </div>
        </div>

        {{-- User Type Card (Purple-Pink) --}}
        <div class="group relative overflow-hidden rounded-xl p-6 transform transition-all duration-300 cursor-pointer bg-tr-navy">
            <div class="absolute -right-8 -top-8 opacity-10">
                <i class="fas fa-{{ $user->is_super_admin ? 'crown' : 'user' }} text-9xl text-white"></i>
            </div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-5xl">{{ $user->is_super_admin ? '👑' : '👤' }}</span>
                    <div class="p-2 rounded-lg bg-white/15">
                        <i class="fas fa-{{ $user->is_super_admin ? 'crown' : 'user' }} text-white text-xl"></i>
                    </div>
                </div>
                <p class="text-3xl font-bold text-white mb-1">{{ $user->is_super_admin ? 'Admin' : 'User' }}</p>
                <p class="text-sm text-white/85">{{ $user->is_super_admin ? 'Super Admin' : 'Regular User' }}</p>
            </div>
        </div>
    </div>

    {{-- Super Admin Notice --}}
    @if($user->is_super_admin)
        <div class="border-l-4 border-tr-warning rounded-xl p-6 bg-tr-warning-soft">
            <div class="flex items-start gap-3">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-triangle text-tr-warning text-2xl"></i>
                </div>
                <div>
                    <h3 class="font-bold text-tr-warning text-lg mb-2 flex items-center gap-2">
                        <i class="fas fa-crown"></i>
                        Super Admin Account
                    </h3>
                    <p class="text-tr-warning">
                        บัญชีนี้เป็น Super Admin มีสิทธิ์เข้าถึงทุกฟีเจอร์โดยอัตโนมัติและไม่สามารถแก้ไขได้
                    </p>
                    <p class="text-tr-warning text-sm mt-1">
                        สิทธิ์ด้านล่างแสดงเพื่อให้เห็นเท่านั้น
                    </p>
                </div>
            </div>
        </div>
    @endif

    {{-- Permissions Management Form --}}
    <div class="border border-tr-border rounded-xl p-8 bg-tr-surface">
        <div class="mb-8">
            <h2 class="text-2xl font-bold text-tr-ink flex items-center gap-2">
                <i class="fas fa-shield-alt text-tr-gold-ink"></i>
                จัดการสิทธิ์การเข้าถึง
            </h2>
            <p class="text-tr-muted mt-2">กำหนดสิทธิ์การเข้าถึงฟีเจอร์ต่างๆ ของระบบ</p>
        </div>

        <form method="POST" action="{{ route('admin.users.permissions.update', $user) }}">
            @csrf
            @method('PUT')

            @php
                $permissionGroups = [
                    'ระบบหลัก' => [
                        'view_dashboard' => [
                            'label' => 'ดูแดชบอร์ด',
                            'description' => 'อนุญาตให้เข้าถึงและดูข้อมูลในหน้าแดชบอร์ด',
                            'icon' => '📊'
                        ],
                        'view_reports' => [
                            'label' => 'ดูรายงาน',
                            'description' => 'สามารถดูรายงานและสถิติต่างๆ ของระบบ',
                            'icon' => '📈'
                        ],
                    ],
                    'การจัดการผู้ใช้' => [
                        'manage_users' => [
                            'label' => 'จัดการผู้ใช้',
                            'description' => 'สร้าง แก้ไข และลบผู้ใช้ในระบบ',
                            'icon' => '👥'
                        ],
                        'manage_permissions' => [
                            'label' => 'จัดการสิทธิ์',
                            'description' => 'ตั้งค่าสิทธิ์การเข้าถึงของผู้ใช้อื่น',
                            'icon' => '🔐'
                        ],
                    ],
                    'Affiliate & Commission' => [
                        'manage_affiliates' => [
                            'label' => 'จัดการ Affiliates',
                            'description' => 'จัดการข้อมูล Affiliate, ดู Tree และสายงาน',
                            'icon' => '🌐'
                        ],
                        'manage_commissions' => [
                            'label' => 'จัดการคอมมิชชั่น',
                            'description' => 'อนุมัติ ปฏิเสธ และจัดการคอมมิชชั่น',
                            'icon' => '💰'
                        ],
                    ],
                    'การตั้งค่าระบบ' => [
                        'manage_settings' => [
                            'label' => 'จัดการการตั้งค่า',
                            'description' => 'แก้ไขการตั้งค่าทั่วไปของระบบ',
                            'icon' => '⚙️'
                        ],
                        'manage_branding' => [
                            'label' => 'จัดการโลโก้และธีม',
                            'description' => 'อัพโหลดโลโก้, favicon และปรับแต่งสีธีม',
                            'icon' => '🎨'
                        ],
                    ],
                ];

                $isDisabled = $user->is_super_admin;
            @endphp

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                @foreach($permissionGroups as $groupName => $permissions)
                    <div class="space-y-4">
                        <h3 class="text-lg font-bold text-tr-ink pb-3 border-b-2 border-gradient-to-r flex items-center gap-2">
                            <i class="fas fa-folder-open text-tr-gold-ink"></i>
                            {{ $groupName }}
                        </h3>

                        @foreach($permissions as $permission => $info)
                            <div class="border-2 border-tr-border rounded-xl p-5 hover:bg-tr-sunken transition-all duration-200 bg-tr-sunken {{ $isDisabled ? 'opacity-75' : '' }}">
                                <div class="flex items-start gap-4">
                                    <div class="flex items-center h-6 mt-1">
                                        <input type="checkbox"
                                               name="permissions[]"
                                               value="{{ $permission }}"
                                               id="permission_{{ $permission }}"
                                               {{ in_array($permission, $userPermissions) ? 'checked' : '' }}
                                               {{ $isDisabled ? 'disabled' : '' }}
                                               class="rounded border-tr-field text-tr-gold-ink focus:ring-tr-gold-line h-6 w-6 {{ $isDisabled ? 'cursor-not-allowed' : 'cursor-pointer' }}">
                                    </div>
                                    <div class="flex-1">
                                        <label for="permission_{{ $permission }}" class="font-semibold text-tr-ink flex items-center gap-2 {{ $isDisabled ? 'cursor-not-allowed' : 'cursor-pointer' }}">
                                            <span class="text-2xl">{{ $info['icon'] }}</span>
                                            {{ $info['label'] }}
                                        </label>
                                        <p class="text-sm text-tr-muted mt-1 ml-8">
                                            {{ $info['description'] }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>

            {{-- Action Buttons --}}
            <div class="flex items-center justify-between pt-8 mt-8 border-t border-tr-border">
                <a href="{{ route('admin.users.index') }}"
                   class="px-5 py-2.5 text-tr-ink border border-tr-border rounded-xl hover:bg-tr-sunken transition-all duration-200 bg-tr-sunken">
                    <i class="fas fa-arrow-left mr-2"></i>
                    กลับ
                </a>

                @if(!$user->is_super_admin)
                    <button type="submit"
                            style="background: var(--arrow-x-primary-gradient)"
                            class="px-6 py-2.5 text-tr-ink font-semibold rounded-xl focus:outline-none transition-all duration-200 transform">
                        <i class="fas fa-save mr-2"></i>
                        บันทึกการตั้งค่า
                    </button>
                @endif
            </div>
        </form>
    </div>
</div>

@push('styles')
<style>
@keyframes float {
    0%, 100% {
        transform: translateY(0px);
    }
    50% {
        transform: translateY(-20px);
    }
}
</style>
@endpush
@endsection
