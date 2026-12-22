@extends('layouts.admin-royal')

@section('title', 'แก้ไขผู้ให้บริการอีเมล')

@section('content')
<x-royal.page-header title="แก้ไขผู้ให้บริการอีเมล" icon="fa-plug" :sub="$provider->name" :back="route('admin.email.providers')" />

<form action="{{ route('admin.email.providers.update', $provider) }}" method="POST" class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
    @csrf
    @method('PUT')

    <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label">ชื่อ Provider</label>
                    <input type="text" value="{{ $provider->name }}" disabled class="tr-input w-full">
                    <p class="tr-hint mt-1">ชื่อไม่สามารถเปลี่ยนแปลงได้</p>
                </div>
                <div>
                    <label class="tr-label">ชื่อแสดง <span class="req">*</span></label>
                    <input type="text" name="display_name" value="{{ old('display_name', $provider->display_name) }}" required class="tr-input w-full">
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label">ประเภท Provider</label>
                    <input type="text" value="{{ $provider->type === 'api' ? 'API' : 'SMTP' }}" disabled class="tr-input w-full">
                    <p class="tr-hint mt-1">ประเภทไม่สามารถเปลี่ยนแปลงได้</p>
                </div>
            </div>
        </x-royal.card>

        @if($provider->type === 'smtp')
        <fieldset class="min-w-0">
          <x-royal.card title="การตั้งค่า SMTP" icon="fa-gear">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label">SMTP Host <span class="req">*</span></label>
                    <input type="text" name="configuration[host]" value="{{ old('configuration.host', $provider->configuration['host'] ?? '') }}" placeholder="smtp.gmail.com หรือ mail.example.com" class="tr-input w-full">
                    <p class="tr-hint mt-1">Gmail: smtp.gmail.com | Office365: smtp.office365.com</p>
                </div>
                <div>
                    <label class="tr-label">Port <span class="req">*</span></label>
                    <input type="number" name="configuration[port]" value="{{ old('configuration.port', $provider->configuration['port'] ?? 587) }}"  class="tr-input w-full">
                    <p class="tr-hint mt-1">587 (TLS) หรือ 465 (SSL)</p>
                </div>
                <div>
                    <label class="tr-label">Username <span class="req">*</span></label>
                    <input type="text" name="configuration[username]" value="{{ old('configuration.username', $provider->configuration['username'] ?? '') }}" placeholder="your-email@gmail.com" autocomplete="off" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">Password / App Password</label>
                    <input type="password" name="configuration[password]" autocomplete="new-password" class="tr-input w-full">
                    <p class="tr-hint mt-1">เว้นว่างไว้ = ใช้ค่าเดิม</p>
                </div>
                <div>
                    <label class="tr-label">Encryption</label>
                    <select name="configuration[encryption]" class="tr-select w-full">
                        <option value="tls" @selected(old('configuration.encryption', $provider->configuration['encryption'] ?? 'tls') === 'tls')>TLS (แนะนำ)</option>
                        <option value="ssl" @selected(old('configuration.encryption', $provider->configuration['encryption'] ?? 'tls') === 'ssl')>SSL</option>
                    </select>
                </div>
                <div>
                    <label class="tr-label">From Email</label>
                    <input type="email" name="configuration[from_email]" value="{{ old('configuration.from_email', $provider->configuration['from_email'] ?? '') }}" placeholder="noreply@example.com" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">From Name</label>
                    <input type="text" name="configuration[from_name]" value="{{ old('configuration.from_name', $provider->configuration['from_name'] ?? '') }}" placeholder="ThaiPrompt Affiliate" class="tr-input w-full">
                </div>
            </div>
          </x-royal.card>
        </fieldset>
        @endif

        @if($provider->type === 'api')
        <fieldset class="min-w-0">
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
                    <input type="text" name="configuration[client_id]" value="{{ old('configuration.client_id', $provider->configuration['client_id'] ?? '') }}" placeholder="xxxxx.apps.googleusercontent.com" autocomplete="off" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">Client Secret</label>
                    <input type="password" name="configuration[client_secret]" autocomplete="new-password" class="tr-input w-full">
                    <p class="tr-hint mt-1">เว้นว่างไว้ = ใช้ค่าเดิม</p>
                </div>
                <div>
                    <label class="tr-label">Redirect URI</label>
                    <input type="text" name="configuration[redirect_uri]" value="{{ old('configuration.redirect_uri', $provider->configuration['redirect_uri'] ?? '') }}"  class="tr-input w-full">
                    <p class="tr-hint mt-1">ยังไม่มีผลใช้งาน (ดูคำเตือนด้านบน)</p>
                </div>
                <div>
                    <label class="tr-label">From Email</label>
                    <input type="email" name="configuration[from_email]" value="{{ old('configuration.from_email', $provider->configuration['from_email'] ?? '') }}" placeholder="your-email@gmail.com" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">From Name</label>
                    <input type="text" name="configuration[from_name]" value="{{ old('configuration.from_name', $provider->configuration['from_name'] ?? '') }}" placeholder="ThaiPrompt Affiliate" class="tr-input w-full">
                </div>
            </div>
          </x-royal.card>
        </fieldset>
        @endif
    </div>

    <div class="space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="ลำดับและขีดจำกัด" icon="fa-gauge-high">
            <div class="space-y-4">
                <div>
                    <label class="tr-label">ลำดับความสำคัญ</label>
                    <input type="number" name="priority" value="{{ old('priority', $provider->priority) }}" min="0" max="100" class="tr-input w-full">
                    <p class="tr-hint mt-1">0-100 (เลขสูง = ใช้ก่อน)</p>
                </div>
                <div>
                    <label class="tr-label">จำกัดรายวัน</label>
                    <input type="number" name="daily_limit" value="{{ old('daily_limit', $provider->daily_limit) }}" min="1" class="tr-input w-full">
                </div>
                <div>
                    <label class="tr-label">จำกัดรายชั่วโมง</label>
                    <input type="number" name="hourly_limit" value="{{ old('hourly_limit', $provider->hourly_limit) }}" min="1" class="tr-input w-full">
                </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="tr-check" @checked($errors->any() ? old('is_active') : old('is_active', $provider->is_active))> <span>เปิดใช้งาน</span></label>
                <label class="flex items-center gap-2"><input type="checkbox" name="is_default" value="1" class="tr-check" @checked($errors->any() ? old('is_default') : old('is_default', $provider->is_default))> <span>ตั้งเป็น Default Provider</span></label>
            </div>
        </x-royal.card>
        <x-royal.card title="สถิติการใช้งาน" icon="fa-chart-simple">
            <dl class="tr-dl">
                <div><dt>ส่งวันนี้</dt><dd class="tr-num">{{ number_format($provider->sent_today ?? 0) }}</dd></div>
                <div><dt>ส่งชั่วโมงนี้</dt><dd class="tr-num">{{ number_format($provider->sent_this_hour ?? 0) }}</dd></div>
                <div><dt>ส่งล่าสุด</dt><dd>{{ $provider->last_sent_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
            </dl>
        </x-royal.card>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการเปลี่ยนแปลง</button>
            <a href="{{ route('admin.email.providers') }}" class="tr-btn">ยกเลิก</a>
        </div>
        @if(!$provider->is_default)
            {{-- ฟอร์มลบอยู่นอกฟอร์มแก้ไข (ฟอร์มซ้อนกันไม่ได้) จึงผูกปุ่มด้วย form= --}}
            <button type="submit" form="delete-provider" class="tr-btn tr-btn-danger w-full"><i class="fas fa-trash-can" aria-hidden="true"></i> ลบ Provider</button>
        @else
            <p class="tr-hint">ไม่สามารถลบ Default Provider ได้</p>
        @endif
    </div>
</form>

@if(!$provider->is_default)
    <form id="delete-provider" action="{{ route('admin.email.providers.destroy', $provider) }}" method="POST"
          data-confirm="คุณแน่ใจหรือไม่ที่จะลบ Provider นี้?" data-confirm-tone="danger">
        @csrf
        @method('DELETE')
    </form>
@endif
@endsection
