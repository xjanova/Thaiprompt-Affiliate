@extends('layouts.admin-v3')

@section('title', 'แก้ไข Email Provider')

@section('content')
<div class="space-y-6" x-data="providerForm()">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">แก้ไข Email Provider</h1>
            <p class="mt-1 text-sm text-tr-muted">แก้ไขการตั้งค่าผู้ให้บริการส่งอีเมล</p>
        </div>
        <a href="{{ route('admin.email.providers') }}" class="px-4 py-2 rounded-lg hover:bg-tr-sunken bg-tr-surface border border-tr-border text-tr-ink">
            ← กลับ
        </a>
    </div>

    <!-- Form -->
    <form action="{{ route('admin.email.providers.update', $provider) }}" method="POST" class="rounded-lg p-6 space-y-6 bg-tr-surface">
        @csrf
        @method('PUT')

        <!-- Basic Info -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อ Provider
                </label>
                <input type="text" value="{{ $provider->name }}" disabled
                       class="w-full rounded-md border-tr-field text-tr-muted bg-tr-sunken">
                <p class="mt-1 text-xs text-tr-muted">ชื่อไม่สามารถเปลี่ยนแปลงได้</p>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อแสดง <span class="text-tr-danger">*</span>
                </label>
                <input type="text" name="display_name" value="{{ old('display_name', $provider->display_name) }}"
                       class="w-full rounded-md border-tr-field @error('display_name') border-tr-danger @enderror"
                       required>
                @error('display_name')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <!-- Type (read-only) -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                ประเภท Provider
            </label>
            <input type="text" value="{{ ucfirst($provider->type) }}" disabled
                   class="w-full rounded-md border-tr-field text-tr-muted bg-tr-sunken">
            <p class="mt-1 text-xs text-tr-muted">ประเภทไม่สามารถเปลี่ยนแปลงได้</p>
        </div>

        <!-- Priority & Limits -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ลำดับความสำคัญ
                </label>
                <input type="number" name="priority" value="{{ old('priority', $provider->priority) }}" min="0" max="100"
                       class="w-full rounded-md border-tr-field">
                <p class="mt-1 text-xs text-tr-muted">0-100 (เลขสูง = ใช้ก่อน)</p>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    จำกัดรายวัน
                </label>
                <input type="number" name="daily_limit" value="{{ old('daily_limit', $provider->daily_limit) }}" min="1"
                       class="w-full rounded-md border-tr-field">
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    จำกัดรายชั่วโมง
                </label>
                <input type="number" name="hourly_limit" value="{{ old('hourly_limit', $provider->hourly_limit) }}" min="1"
                       class="w-full rounded-md border-tr-field">
            </div>
        </div>

        <!-- Configuration: SMTP -->
        @if($provider->type === 'smtp')
        <div class="space-y-4">
            <h3 class="text-lg font-semibold text-tr-ink border-b pb-2">
                🔧 การตั้งค่า SMTP
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        SMTP Host <span class="text-tr-danger">*</span>
                    </label>
                    <input type="text" name="configuration[host]" value="{{ old('configuration.host', $provider->configuration['host'] ?? '') }}"
                           class="w-full rounded-md border-tr-field">
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Port <span class="text-tr-danger">*</span>
                    </label>
                    <input type="number" name="configuration[port]" value="{{ old('configuration.port', $provider->configuration['port'] ?? 587) }}"
                           class="w-full rounded-md border-tr-field">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Username <span class="text-tr-danger">*</span>
                    </label>
                    <input type="text" name="configuration[username]" value="{{ old('configuration.username', $provider->configuration['username'] ?? '') }}"
                           class="w-full rounded-md border-tr-field">
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Password / App Password
                    </label>
                    <input type="password" name="configuration[password]" value="{{ old('configuration.password', $provider->configuration['password'] ?? '') }}"
                           placeholder="ไม่เปลี่ยนแปลงหากไม่กรอก"
                           class="w-full rounded-md border-tr-field">
                    <p class="mt-1 text-xs text-tr-muted">เว้นว่างไว้หากไม่ต้องการเปลี่ยน</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Encryption
                    </label>
                    <select name="configuration[encryption]" class="w-full rounded-md border-tr-field">
                        <option value="tls" {{ ($provider->configuration['encryption'] ?? 'tls') === 'tls' ? 'selected' : '' }}>TLS</option>
                        <option value="ssl" {{ ($provider->configuration['encryption'] ?? 'tls') === 'ssl' ? 'selected' : '' }}>SSL</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        From Email
                    </label>
                    <input type="email" name="configuration[from_email]" value="{{ old('configuration.from_email', $provider->configuration['from_email'] ?? '') }}"
                           class="w-full rounded-md border-tr-field">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    From Name
                </label>
                <input type="text" name="configuration[from_name]" value="{{ old('configuration.from_name', $provider->configuration['from_name'] ?? '') }}"
                       class="w-full rounded-md border-tr-field">
            </div>
        </div>
        @endif

        <!-- Configuration: Gmail API -->
        @if($provider->type === 'api')
        <div class="space-y-4">
            <h3 class="text-lg font-semibold text-tr-ink border-b pb-2">
                🔧 การตั้งค่า Gmail API
            </h3>

            <div class="border border-tr-info rounded-lg p-4 bg-tr-info-soft">
                <p class="text-sm text-tr-info">
                    💡 <strong>ขั้นตอนการตั้งค่า Gmail API:</strong><br>
                    ดูคู่มือละเอียด: <code class="px-1 rounded bg-tr-info-soft">docs/EMAIL_SETUP_GUIDE.md</code>
                </p>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    Client ID <span class="text-tr-danger">*</span>
                </label>
                <input type="text" name="configuration[client_id]" value="{{ old('configuration.client_id', $provider->configuration['client_id'] ?? '') }}"
                       class="w-full rounded-md border-tr-field">
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    Client Secret
                </label>
                <input type="password" name="configuration[client_secret]" value="{{ old('configuration.client_secret', $provider->configuration['client_secret'] ?? '') }}"
                       placeholder="ไม่เปลี่ยนแปลงหากไม่กรอก"
                       class="w-full rounded-md border-tr-field">
                <p class="mt-1 text-xs text-tr-muted">เว้นว่างไว้หากไม่ต้องการเปลี่ยน</p>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    Redirect URI <span class="text-tr-danger">*</span>
                </label>
                <input type="text" name="configuration[redirect_uri]" value="{{ old('configuration.redirect_uri', $provider->configuration['redirect_uri'] ?? '') }}"
                       class="w-full rounded-md border-tr-field">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        From Email
                    </label>
                    <input type="email" name="configuration[from_email]" value="{{ old('configuration.from_email', $provider->configuration['from_email'] ?? '') }}"
                           class="w-full rounded-md border-tr-field">
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        From Name
                    </label>
                    <input type="text" name="configuration[from_name]" value="{{ old('configuration.from_name', $provider->configuration['from_name'] ?? '') }}"
                           class="w-full rounded-md border-tr-field">
                </div>
            </div>
        </div>
        @endif

        <!-- Usage Statistics -->
        <div class="rounded-lg p-4 bg-tr-raised">
            <h4 class="text-sm font-semibold text-tr-ink mb-2">📊 สถิติการใช้งาน</h4>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                <div>
                    <span class="text-tr-muted">ส่งวันนี้:</span>
                    <strong class="ml-1 text-tr-ink">{{ $provider->sent_today }}</strong>
                </div>
                <div>
                    <span class="text-tr-muted">ส่งชั่วโมงนี้:</span>
                    <strong class="ml-1 text-tr-ink">{{ $provider->sent_this_hour }}</strong>
                </div>
                <div>
                    <span class="text-tr-muted">สำเร็จ:</span>
                    <strong class="ml-1 text-tr-success">{{ $provider->success_count }}</strong>
                </div>
                <div>
                    <span class="text-tr-muted">ล้มเหลว:</span>
                    <strong class="ml-1 text-tr-danger">{{ $provider->failed_count }}</strong>
                </div>
            </div>
        </div>

        <!-- Status -->
        <div class="flex items-center space-x-6">
            <label class="flex items-center">
                <input type="checkbox" name="is_active" value="1" {{ old('is_active', $provider->is_active) ? 'checked' : '' }}
                       class="rounded border-tr-field text-tr-info focus:ring-tr-gold-line">
                <span class="ml-2 text-sm text-tr-ink">เปิดใช้งาน</span>
            </label>

            <label class="flex items-center">
                <input type="checkbox" name="is_default" value="1" {{ old('is_default', $provider->is_default) ? 'checked' : '' }}
                       class="rounded border-tr-field text-tr-info focus:ring-tr-gold-line">
                <span class="ml-2 text-sm text-tr-ink">ตั้งเป็น Default Provider</span>
            </label>
        </div>

        <!-- Buttons -->
        <div class="flex justify-between pt-4 border-t">
            <!-- Delete Button -->
            @if(!$provider->is_default)
            <form action="{{ route('admin.email.providers.destroy', $provider) }}" method="POST"
                  onsubmit="return confirm('คุณแน่ใจหรือไม่ที่จะลบ Provider นี้?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-6 py-2 text-white rounded-lg hover:opacity-90 bg-tr-danger-fill">
                    🗑️ ลบ Provider
                </button>
            </form>
            @else
            <div class="text-sm text-tr-muted">
                ⚠️ ไม่สามารถลบ Default Provider ได้
            </div>
            @endif

            <!-- Save Buttons -->
            <div class="flex space-x-3">
                <a href="{{ route('admin.email.providers') }}" class="px-6 py-2 border border-tr-border text-tr-ink rounded-lg hover:bg-tr-sunken">
                    ยกเลิก
                </a>
                <button type="submit" class="px-6 py-2 rounded-lg bg-tr-primary text-tr-on-primary">
                    💾 บันทึกการเปลี่ยนแปลง
                </button>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
function providerForm() {
    return {
        // Provider form logic can be added here if needed
    }
}
</script>
@endpush
@endsection
