@extends('layouts.admin-royal')

@section('title', 'เพิ่มผู้ให้บริการอีเมล')

@section('content')
<x-royal.page-header title="เพิ่มผู้ให้บริการอีเมล" icon="fa-plug-circle-plus" sub="เพิ่มผู้ให้บริการส่งอีเมลใหม่" :back="route('admin.email.providers')" />

<form action="{{ route('admin.email.providers.store') }}" method="POST" x-data="{ providerType: @js(old('type', '')) }" class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
    @csrf

    <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label">ชื่อ Provider <span class="req">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" placeholder="gmail_smtp" required class="tr-input w-full">
                    <p class="tr-hint mt-1">ระบบส่งได้เฉพาะชื่อ gmail_smtp, smtp หรือ gmail_api เท่านั้น (ชื่อซ้ำไม่ได้)</p>
                </div>
                <div>
                    <label class="tr-label">ชื่อแสดง <span class="req">*</span></label>
                    <input type="text" name="display_name" value="{{ old('display_name') }}" placeholder="Gmail SMTP (Primary)" required class="tr-input w-full">
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label">ประเภท Provider <span class="req">*</span></label>
                    <select name="type" x-model="providerType" class="tr-select w-full" required>
                        <option value="">-- เลือกประเภท --</option>
                        <option value="smtp">SMTP (Gmail SMTP หรือเซิร์ฟเวอร์ SMTP ทั่วไป)</option>
                        <option value="api">API (Gmail API)</option>
                    </select>
                </div>
            </div>
        </x-royal.card>

        {{-- ปิด fieldset ที่ไม่ได้เลือก ไม่ให้ค่าว่างของอีกประเภทไปทับ from_email / from_name --}}
        <fieldset x-show="providerType === 'smtp'" x-cloak :disabled="providerType !== 'smtp'" class="min-w-0">
          <x-royal.card title="การตั้งค่า SMTP" icon="fa-gear">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label">SMTP Host <span class="req">*</span></label>
                    <input type="text" name="configuration[host]" value="{{ old('configuration.host') }}" placeholder="smtp.gmail.com หรือ mail.example.com" class="tr-input w-full">
                    <p class="tr-hint mt-1">Gmail: smtp.gmail.com | Office365: smtp.office365.com</p>
                </div>
                <div>
                    <label class="tr-label">Port <span class="req">*</span></label>
                    <input type="number" name="configuration[port]" value="{{ old('configuration.port', 587) }}"  class="tr-input w-full">
                    <p class="tr-hint mt-1">587 (TLS) หรือ 465 (SSL)</p>
                </div>
                <div>
                    <label class="tr-label">Username <span class="req">*</span></label>
                    <input type="text" name="configuration[username]" value="{{ old('configuration.username') }}" placeholder="your-email@gmail.com" autocomplete="off" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">Password / App Password <span class="req">*</span></label>
                    <input type="password" name="configuration[password]" autocomplete="new-password" class="tr-input w-full">
                    <p class="tr-hint mt-1">สำหรับ Gmail ต้องใช้ App Password (ไม่ใช่รหัสผ่านปกติ)</p>
                </div>
                <div>
                    <label class="tr-label">Encryption</label>
                    <select name="configuration[encryption]" class="tr-select w-full">
                        <option value="tls" @selected(old('configuration.encryption', 'tls') === 'tls')>TLS (แนะนำ)</option>
                        <option value="ssl" @selected(old('configuration.encryption', 'tls') === 'ssl')>SSL</option>
                    </select>
                </div>
                <div>
                    <label class="tr-label">From Email</label>
                    <input type="email" name="configuration[from_email]" value="{{ old('configuration.from_email') }}" placeholder="noreply@example.com" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">From Name</label>
                    <input type="text" name="configuration[from_name]" value="{{ old('configuration.from_name') }}" placeholder="ThaiPrompt Affiliate" class="tr-input w-full">
                </div>
            </div>
          </x-royal.card>
        </fieldset>
        <fieldset x-show="providerType === 'api'" x-cloak :disabled="providerType !== 'api'" class="min-w-0">
          <x-royal.card title="การตั้งค่า Gmail API" icon="fa-gear">
            <div class="tr-alert is-warning mb-4">
                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                <div>
                    <strong>ระบบยังไม่รองรับการอนุญาต Gmail API (OAuth)</strong>
                    <p>ยังไม่มีหน้ารับ callback จาก Google จึงเชื่อมบัญชีจากหน้านี้ไม่ได้ และไม่ต้องนำ URL ของระบบไปตั้งค่าใน Google Cloud Console — แนะนำให้ใช้ประเภท SMTP (Gmail SMTP + App Password)</p>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label">Client ID <span class="req">*</span></label>
                    <input type="text" name="configuration[client_id]" value="{{ old('configuration.client_id') }}" placeholder="xxxxx.apps.googleusercontent.com" autocomplete="off" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">Client Secret</label>
                    <input type="password" name="configuration[client_secret]" autocomplete="new-password" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">Redirect URI</label>
                    <input type="text" name="configuration[redirect_uri]" value="{{ old('configuration.redirect_uri') }}"  class="tr-input w-full">
                    <p class="tr-hint mt-1">ยังไม่มีผลใช้งาน (ดูคำเตือนด้านบน)</p>
                </div>
                <div>
                    <label class="tr-label">From Email</label>
                    <input type="email" name="configuration[from_email]" value="{{ old('configuration.from_email') }}" placeholder="your-email@gmail.com" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">From Name</label>
                    <input type="text" name="configuration[from_name]" value="{{ old('configuration.from_name') }}" placeholder="ThaiPrompt Affiliate" class="tr-input w-full">
                </div>
            </div>
          </x-royal.card>
        </fieldset>
    </div>

    <div class="space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="ลำดับและขีดจำกัด" icon="fa-gauge-high">
            <div class="space-y-4">
                <div>
                    <label class="tr-label">ลำดับความสำคัญ</label>
                    <input type="number" name="priority" value="{{ old('priority', 50) }}" min="0" max="100" class="tr-input w-full">
                    <p class="tr-hint mt-1">0-100 (เลขสูง = ใช้ก่อน)</p>
                </div>
                <div>
                    <label class="tr-label">จำกัดรายวัน</label>
                    <input type="number" name="daily_limit" value="{{ old('daily_limit', 500) }}" min="1" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">จำกัดรายชั่วโมง</label>
                    <input type="number" name="hourly_limit" value="{{ old('hourly_limit', 50) }}" min="1" class="tr-input w-full">
                </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="tr-check" @checked($errors->any() ? old('is_active') : old('is_active', true))> <span>เปิดใช้งาน</span></label>
                <label class="flex items-center gap-2"><input type="checkbox" name="is_default" value="1" class="tr-check" @checked($errors->any() ? old('is_default') : old('is_default'))> <span>ตั้งเป็น Default Provider</span></label>
            </div>
        </x-royal.card>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก Provider</button>
            <a href="{{ route('admin.email.providers') }}" class="tr-btn">ยกเลิก</a>
        </div>
    </div>
</form>
@endsection
