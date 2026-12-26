@extends('layouts.admin-royal')

@section('title', 'ตั้งค่ายืนยันตัวตน 2 ชั้น (2FA)')

@php
    // ส่งไม่ผ่าน → ยึดค่าที่เพิ่งกรอก (ช่องที่เอาติ๊กออกต้องไม่เด้งกลับเป็นค่าในฐานข้อมูล)
    $on = fn (string $key) => session()->hasOldInput() ? (bool) old($key) : (bool) $settings->{$key};
    $method = old('default_method', $settings->default_method);
    $methodName = ['sms' => 'SMS', 'line' => 'LINE', 'email' => 'อีเมล'];
    // [ฟิลด์, ชื่อ, คำอธิบาย]
    $actions = [
        ['require_on_login', 'เข้าสู่ระบบ', 'ทุกครั้งที่ผู้ใช้ล็อกอิน'],
        ['require_on_withdrawal', 'ถอนเงิน', 'คำขอถอนเงิน'],
        ['require_on_transfer', 'โอนเงิน', 'การโอนเงินในระบบ'],
        ['require_on_profile_change', 'แก้ข้อมูลโปรไฟล์', 'เปลี่ยนข้อมูลส่วนตัว'],
        ['require_on_password_change', 'เปลี่ยนรหัสผ่าน', 'ตั้งรหัสผ่านใหม่'],
        ['require_on_payment_method_change', 'เปลี่ยนช่องทางรับเงิน', 'แก้ข้อมูลการชำระเงิน'],
    ];
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="ยืนยันตัวตน 2 ชั้น (2FA)" icon="fa-user-shield" sub="กำหนดว่าการกระทำใดต้องยืนยันตัวตนเพิ่ม และยืนยันผ่านช่องทางไหน">
        <a href="{{ route('admin.otp.settings') }}" class="tr-btn"><i class="fas fa-gear"></i> ตั้งค่า OTP</a>
        <a href="{{ route('user.two-factor.setup') }}" class="tr-btn"><i class="fas fa-user-shield"></i> หน้าตั้งค่า 2FA ของผู้ใช้</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'ระบบ 2FA', 'value' => $settings->enabled ? 'เปิดใช้' : 'ปิดอยู่', 'icon' => 'fa-power-off', 'tone' => $settings->enabled ? 'success' : 'danger'],
        ['label' => 'ช่องทางเริ่มต้น', 'value' => $methodName[$settings->default_method] ?? $settings->default_method, 'icon' => 'fa-star'],
        ['label' => 'ไม่ถามซ้ำภายใน', 'value' => number_format($settings->grace_period_minutes), 'icon' => 'fa-clock', 'tone' => 'info', 'unit' => 'นาที'],
        ['label' => 'จำอุปกรณ์', 'value' => number_format($settings->remember_device_days), 'icon' => 'fa-laptop', 'tone' => 'info', 'unit' => 'วัน'],
    ]" />

    @cannot('manage-login-security')
        @include('admin.settings._login-security-locked')
    @endcannot

    <form action="{{ route('admin.two-factor.settings') }}" method="POST" data-once>
        @csrf
        <fieldset class="space-y-4 min-w-0" @disabled(! Gate::allows('manage-login-security'))>

        <div class="grid xl:grid-cols-3 gap-4 items-start">
            <div class="xl:col-span-2 space-y-4 min-w-0">
                <x-royal.card title="การเปิดใช้งาน" icon="fa-power-off">
                    <label class="flex items-center justify-between gap-4 cursor-pointer">
                        <span>
                            <span class="block font-semibold">เปิดใช้การยืนยันตัวตน 2 ชั้น</span>
                            <span class="tr-hint">ปิดอยู่ = ไม่มีการถามรหัสยืนยันในทุกการกระทำ</span>
                        </span>
                        <input type="checkbox" class="tr-switch" name="enabled" value="1" @checked($on('enabled'))>
                    </label>
                </x-royal.card>

                <x-royal.card title="การกระทำที่ต้องยืนยัน" icon="fa-lock">
                    <div class="grid md:grid-cols-2 2xl:grid-cols-3 gap-3">
                        @foreach($actions as [$field, $title, $desc])
                            <label class="tr-option justify-between">
                                <span><span class="block font-semibold">{{ $title }}</span><span class="tr-hint">{{ $desc }}</span></span>
                                <input type="checkbox" class="tr-switch" name="{{ $field }}" value="1" @checked($on($field))>
                            </label>
                        @endforeach
                    </div>
                </x-royal.card>

                <x-royal.card title="ความปลอดภัยเพิ่มเติม" icon="fa-shield-halved">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label for="grace" class="tr-label">ไม่ถามซ้ำหลังยืนยันแล้ว (นาที) <span class="req">*</span></label>
                            <input type="number" id="grace" name="grace_period_minutes" class="tr-input" min="0" max="120" required value="{{ old('grace_period_minutes', $settings->grace_period_minutes) }}">
                            <p class="tr-help">0 – 120 นาที</p>
                            @error('grace_period_minutes')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="days" class="tr-label">จำอุปกรณ์ไว้ (วัน) <span class="req">*</span></label>
                            <input type="number" id="days" name="remember_device_days" class="tr-input" min="1" max="365" required value="{{ old('remember_device_days', $settings->remember_device_days) }}">
                            <p class="tr-help">1 – 365 วัน</p>
                            @error('remember_device_days')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="wd" class="tr-label">ยอดถอนที่เริ่มต้องยืนยัน (บาท)</label>
                            <input type="number" id="wd" name="withdrawal_threshold" class="tr-input" min="0" step="0.01" placeholder="0.00" value="{{ old('withdrawal_threshold', $settings->withdrawal_threshold) }}">
                            <p class="tr-help">ยืนยันเมื่อยอดตั้งแต่จำนวนนี้ขึ้นไป (0 หรือเว้นว่าง = ทุกครั้ง)</p>
                            @error('withdrawal_threshold')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="tf" class="tr-label">ยอดโอนที่เริ่มต้องยืนยัน (บาท)</label>
                            <input type="number" id="tf" name="transfer_threshold" class="tr-input" min="0" step="0.01" placeholder="0.00" value="{{ old('transfer_threshold', $settings->transfer_threshold) }}">
                            <p class="tr-help">ยืนยันเมื่อยอดตั้งแต่จำนวนนี้ขึ้นไป (0 หรือเว้นว่าง = ทุกครั้ง)</p>
                            @error('transfer_threshold')<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <label class="flex items-center justify-between gap-4 cursor-pointer mt-4 pt-4 border-t border-tr-line">
                        <span><span class="block font-semibold">ให้ผู้ใช้จำอุปกรณ์ได้</span><span class="tr-hint">อุปกรณ์ที่เชื่อถือแล้วเข้าได้เร็วขึ้น</span></span>
                        <input type="checkbox" class="tr-switch" name="allow_remember_device" value="1" @checked($on('allow_remember_device'))>
                    </label>
                </x-royal.card>
            </div>

            <div class="space-y-4 min-w-0">
                <x-royal.card title="ช่องทางยืนยัน" icon="fa-mobile-screen">
                    <div class="space-y-2">
                        <label class="tr-option justify-between">
                            <span><i class="fas fa-comment-sms text-tr-gold-ink mr-2"></i>SMS ไปที่เบอร์โทร</span>
                            <input type="checkbox" class="tr-switch" name="allow_sms" value="1" @checked($on('allow_sms'))>
                        </label>
                        <label class="tr-option justify-between">
                            <span><i class="fab fa-line text-tr-gold-ink mr-2"></i>ข้อความ LINE OA</span>
                            <input type="checkbox" class="tr-switch" name="allow_line" value="1" @checked($on('allow_line'))>
                        </label>
                        <div class="tr-option justify-between opacity-60">
                            <span><i class="fas fa-envelope mr-2"></i>อีเมล</span>
                            <x-royal.status tone="neutral" icon="fa-hourglass-half" label="ยังไม่เปิดใช้" />
                        </div>
                    </div>
                    <div class="mt-4">
                        <label for="default_method" class="tr-label">ช่องทางเริ่มต้น <span class="req">*</span></label>
                        <select id="default_method" name="default_method" class="tr-select" required>
                            <option value="sms" @selected($method === 'sms')>SMS</option>
                            <option value="line" @selected($method === 'line')>LINE</option>
                            @if($method === 'email')
                                <option value="email" selected>อีเมล (ยังไม่เปิดใช้)</option>
                            @endif
                        </select>
                        @error('default_method')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </x-royal.card>

                <x-royal.card title="ลำดับการตั้งค่า" icon="fa-list-ol">
                    <ol class="list-decimal pl-5 space-y-1 text-tr-muted">
                        <li>ตั้งค่าผู้ให้บริการในหน้า OTP</li>
                        <li>เปิดช่องทางยืนยัน</li>
                        <li>เลือกการกระทำที่ต้องยืนยัน</li>
                        <li>กำหนดความปลอดภัยเพิ่มเติม</li>
                        <li><strong class="text-tr-ink">เปิดใช้ระบบ 2FA</strong></li>
                    </ol>
                </x-royal.card>
            </div>
        </div>

        <div class="tr-card">
            <div class="tr-card-body flex flex-wrap items-center justify-between gap-3">
                <p class="text-tr-muted"><i class="fas fa-circle-info"></i> การเปลี่ยนแปลงมีผลกับผู้ใช้ทุกคนทันที</p>
                @can('manage-login-security')
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึกการตั้งค่า</button>
                @endcan
            </div>
        </div>
        </fieldset>
    </form>
</div>
@endsection
