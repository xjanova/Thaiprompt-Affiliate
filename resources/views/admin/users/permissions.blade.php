@extends('layouts.admin-royal')

@section('title', 'จัดการสิทธิ์ผู้ใช้ - ' . $user->name)

@php
    // ป้ายชื่อของสิทธิ์ทุกตัวใน User::availablePermissions() — ต้องแสดงครบ
    // เพราะการบันทึกเขียนทับรายการทั้งชุด สิทธิ์ที่ไม่มีช่องติ๊กจะหายไป
    $permissionGroups = [
        'ระบบหลัก' => [
            'view_dashboard' => ['ดูแดชบอร์ด', 'อนุญาตให้เข้าถึงและดูข้อมูลในหน้าแดชบอร์ด'],
            'view_reports' => ['ดูรายงาน', 'สามารถดูรายงานและสถิติต่างๆ ของระบบ'],
        ],
        'การจัดการผู้ใช้' => [
            'manage_users' => ['จัดการผู้ใช้', 'สร้าง แก้ไข และลบผู้ใช้ในระบบ'],
            'manage_permissions' => ['จัดการสิทธิ์', 'ตั้งค่าสิทธิ์การเข้าถึงของผู้ใช้อื่น'],
        ],
        'การตั้งค่าระบบ' => [
            'manage_settings' => ['จัดการการตั้งค่า', 'แก้ไขการตั้งค่าทั่วไปของระบบ'],
            'manage_branding' => ['จัดการโลโก้และธีม', 'อัพโหลดโลโก้, favicon และปรับแต่งสีธีม'],
        ],
        'กระเป๋าเงิน' => [
            'manage_wallets' => ['จัดการกระเป๋าเงิน', null],
            'approve_withdrawals' => ['อนุมัติการถอนเงิน', null],
            'view_all_wallets' => ['ดูกระเป๋าเงินทั้งหมด', null],
            'manage_wallet_settings' => ['ตั้งค่ากระเป๋าเงิน', null],
        ],
        'ยศ (Rank)' => [
            'manage_ranks' => ['จัดการยศ', null],
            'approve_rank_promotions' => ['อนุมัติการเลื่อนยศ', null],
            'view_rank_analytics' => ['ดูสถิติยศ', null],
        ],
        'ยืนยันตัวตน (KYC)' => [
            'view_kyc_verifications' => ['ดูคำขอ KYC', null],
            'approve_kyc' => ['อนุมัติ KYC', null],
            'manage_kyc' => ['จัดการ KYC', null],
        ],
        'คริปโต' => [
            'manage_crypto_wallets' => ['จัดการกระเป๋าคริปโต', null],
            'approve_crypto_withdrawals' => ['อนุมัติการถอนคริปโต', null],
            'view_all_crypto_wallets' => ['ดูกระเป๋าคริปโตทั้งหมด', null],
            'manage_crypto_settings' => ['ตั้งค่าคริปโต', null],
            'manage_crypto_currencies' => ['จัดการสกุลคริปโต', null],
        ],
    ];

    // สิทธิ์ที่ model เพิ่มภายหลังแต่ยังไม่มีป้าย → แสดงชื่อรหัส กันหายตอนบันทึก
    $labelled = array_merge(...array_values(array_map('array_keys', $permissionGroups)));
    foreach (array_diff($availablePermissions, $labelled) as $extra) {
        $permissionGroups['อื่น ๆ'][$extra] = [$extra, null];
    }

    $totalPermissions = count($availablePermissions);
    $userPermissions = $user->permissions ?? [];
    $grantedPermissions = $user->is_super_admin ? $totalPermissions : count(array_intersect($userPermissions, $availablePermissions));
    $isDisabled = (bool) $user->is_super_admin;
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="จัดการสิทธิ์การเข้าถึง" icon="fa-shield-halved" :sub="$user->name . ' · ' . $user->email" :back="route('admin.users.index')" />

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="สิทธิ์ที่ได้รับ" :value="$grantedPermissions" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="สิทธิ์ทั้งหมด" :value="$totalPermissions" icon="fa-list" />
        <x-royal.kpi label="ระดับการเข้าถึง" :value="($totalPermissions ? round($grantedPermissions / $totalPermissions * 100) : 0) . '%'" icon="fa-percent" tone="info" />
        <x-royal.kpi label="ประเภทบัญชี" :value="$user->is_super_admin ? 'Super Admin' : $user->getRoleDisplayName()" :icon="$user->is_super_admin ? 'fa-crown' : 'fa-user'" />
    </div>

    @if($isDisabled)
        <div class="tr-alert is-warning">
            <i class="fas fa-crown" aria-hidden="true"></i>
            <div><strong>บัญชีนี้เป็น Super Admin</strong> มีสิทธิ์เข้าถึงทุกฟีเจอร์โดยอัตโนมัติและไม่สามารถแก้ไขได้ — สิทธิ์ด้านล่างแสดงเพื่อให้เห็นเท่านั้น</div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.users.permissions.update', $user) }}" data-once>
        @csrf
        @method('PUT')

        <div class="grid md:grid-cols-2 2xl:grid-cols-3 gap-4 items-start">
            @foreach($permissionGroups as $groupName => $permissions)
                <x-royal.card :title="$groupName" icon="fa-folder-open">
                    <div class="space-y-2">
                        @foreach($permissions as $permission => [$label, $description])
                            <label class="tr-option">
                                <input type="checkbox" name="permissions[]" value="{{ $permission }}" class="tr-check"
                                       @checked($isDisabled || in_array($permission, $userPermissions)) @disabled($isDisabled)>
                                <span class="min-w-0">
                                    <span class="block font-semibold">{{ $label }}</span>
                                    @if($description)<span class="tr-hint block">{{ $description }}</span>@endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </x-royal.card>
            @endforeach
        </div>

        <div class="flex flex-wrap justify-end gap-2 mt-5">
            <a href="{{ route('admin.users.index') }}" class="tr-btn">กลับ</a>
            @if(!$isDisabled)
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึกการตั้งค่า</button>
            @endif
        </div>
    </form>
</div>
@endsection
