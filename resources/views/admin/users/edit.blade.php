@extends('layouts.admin-royal')

@section('title', 'แก้ไขผู้ใช้ - ' . $user->name)

@php
    // ยึดคอลัมน์ role ซึ่งเป็นค่าที่ด่านเข้าระบบใช้จริง (role_id ว่างอยู่เกือบทุกบัญชี)
    $currentRoleId = $roles->firstWhere('name', $user->role)?->id;
    $emailReal = \App\Support\AccountEmail::isDeliverable($user->email);
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="แก้ไขผู้ใช้" icon="fa-user-pen" :sub="$user->name" :back="route('admin.users.show', $user)" />

    @include('admin.users._issues')

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <form action="{{ route('admin.users.update', $user) }}" method="POST" class="xl:col-span-2 min-w-0" data-once>
                @csrf
                @method('PUT')
            <section class="tr-card">
            <x-royal.section title="ข้อมูลผู้ใช้" icon="fa-pen-to-square">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label for="name" class="tr-label">ชื่อ <span class="req">*</span></label>
                        <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required class="tr-input" @error('name') aria-invalid="true" @enderror>
                        @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="email" class="tr-label">อีเมล <span class="req">*</span></label>
                        <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}" required class="tr-input" @error('email') aria-invalid="true" @enderror>
                        @unless($emailReal)<p class="tr-help">ระบบตั้งอีเมลนี้ให้ ใช้รับจดหมายไม่ได้ เปลี่ยนเป็นอีเมลจริงได้</p>@endunless
                        @error('email')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    @include('admin.users._role-field', [
                        'current' => $currentRoleId,
                        'keepLabel' => $currentRoleId ? null : ($user->role ?: 'ไม่ระบุ'),
                        'locked' => $user->is_super_admin || Gate::denies('changeRole', $user),
                    ])
                </div>

            </x-royal.section>
            <x-royal.section title="เปลี่ยนรหัสผ่าน (ถ้าต้องการ)" icon="fa-key">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label for="password" class="tr-label">รหัสผ่านใหม่</label>
                            <input type="password" id="password" name="password" autocomplete="new-password" class="tr-input" @error('password') aria-invalid="true" @enderror>
                            <p class="tr-help">ปล่อยว่างไว้ถ้าไม่ต้องการเปลี่ยนรหัสผ่าน</p>
                            @error('password')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="password_confirmation" class="tr-label">ยืนยันรหัสผ่านใหม่</label>
                            <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" class="tr-input">
                        </div>
                    </div>
            </x-royal.section>
            </section>
                <x-royal.savebar label="บันทึกการเปลี่ยนแปลง" :cancel="route('admin.users.show', $user)" />
            </form>

        <div class="space-y-4">
            <div class="tr-card tr-card-body flex items-center gap-4">
                @include('admin.users._avatar', ['user' => $user])
                <div class="min-w-0">
                    <div class="font-semibold text-base break-words">{{ $user->name }}</div>
                    <div class="text-tr-muted break-all">{{ $user->email }}</div>
                    <x-royal.status class="mt-1" tone="neutral" icon="fa-user-shield" :label="$user->getRoleDisplayName()" />
                </div>
            </div>

            @if(! $user->is_super_admin && Gate::allows('delete', $user))
                <x-royal.card title="โซนอันตราย" icon="fa-triangle-exclamation">
                    <p class="font-semibold text-tr-danger">ลบผู้ใช้</p>
                    <p class="text-tr-muted mt-1">ข้อมูลส่วนบุคคลจะถูกปกปิดถาวร ประวัติออเดอร์และการเงินยังเก็บไว้ ถ้าแค่ต้องการหยุดการใช้งาน ให้ระงับบัญชีแทน</p>
                    @if($user->mlmMembers()->exists())
                        <p class="text-tr-danger font-medium mt-2"><i class="fas fa-triangle-exclamation"></i> ผู้ใช้นี้เป็นสมาชิกสายงาน การลบมีผลกับคนในสายงานใต้เขา</p>
                    @endif
                    <form action="{{ route('admin.users.destroy', $user) }}" method="POST" class="mt-4"
                          data-confirm="คุณแน่ใจหรือไม่ที่จะลบผู้ใช้นี้? การกระทำนี้ไม่สามารถย้อนกลับได้!"
                          data-confirm-title="ลบผู้ใช้" data-confirm-ok="ลบผู้ใช้" data-confirm-tone="danger">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-trash"></i> ลบผู้ใช้</button>
                    </form>
                </x-royal.card>
            @elseif($user->is_super_admin)
                <div class="tr-alert is-info">
                    <i class="fas fa-circle-info" aria-hidden="true"></i>
                    <div>ไม่สามารถเปลี่ยนบทบาทหรือลบบัญชี Super Admin ได้ เพื่อความปลอดภัยของระบบ</div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
