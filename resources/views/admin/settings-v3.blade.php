@extends('layouts.admin-royal')

@section('title', 'การตั้งค่าระบบ')

@php
    $links = [
        ['admin.mlm.settings.index', 'fa-sitemap', 'การตั้งค่าสายงาน', 'คอมมิชชั่น, ระดับ, แผนการตลาด'],
        ['admin.security.index', 'fa-shield-halved', 'ความปลอดภัย', 'Turnstile, IP Ban, Rate Limit'],
        ['admin.cloudflare.index', 'fa-cloud', 'Cloudflare CDN', 'Cache, Optimization, API'],
        ['admin.cache.index', 'fa-database', 'ระบบแคช', 'Cache Driver และการล้างแคช'],
        ['admin.two-factor.settings', 'fa-user-shield', 'ยืนยันตัวตน 2 ชั้น', 'การกระทำที่ต้องยืนยันเพิ่ม'],
        ['admin.otp.settings', 'fa-comment-sms', 'OTP', 'ผู้ให้บริการ SMS และกติกา'],
    ];
@endphp

@section('content')
<div class="space-y-5" x-data="settingsManager()">
    <x-royal.page-header title="การตั้งค่าระบบ" icon="fa-gears" sub="จัดการการตั้งค่าทั่วไปของระบบ" />

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="การตั้งค่าทั่วไป" icon="fa-sliders">
            <form @submit.prevent="saveSettings()" class="space-y-4">
                <div>
                    <label for="app_name" class="tr-label">ชื่อแอปพลิเคชัน</label>
                    <input type="text" id="app_name" x-model="form.app_name" maxlength="255" class="tr-input" placeholder="TP-Affiliate">
                </div>
                <div class="flex gap-2 justify-end">
                    <button type="button" class="tr-btn" @click="location.reload()"><i class="fas fa-rotate-left"></i> รีเซ็ต</button>
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="saving">
                        <i class="fas fa-floppy-disk"></i> <span x-text="saving ? 'กำลังบันทึก...' : 'บันทึกการตั้งค่า'">บันทึกการตั้งค่า</span>
                    </button>
                </div>
            </form>
        </x-royal.card>

        <div class="xl:col-span-2 grid md:grid-cols-2 gap-3">
            @foreach($links as [$route, $icon, $title, $desc])
                <a href="{{ route($route) }}" class="tr-card">
                    <div class="tr-card-body flex items-center gap-3">
                        <i class="fas {{ $icon }} text-2xl text-tr-gold-ink w-8 text-center"></i>
                        <span class="flex-1 min-w-0">
                            <span class="block font-semibold">{{ $title }}</span>
                            <span class="tr-hint">{{ $desc }}</span>
                        </span>
                        <i class="fas fa-chevron-right text-tr-muted"></i>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
</div>

<script>
function settingsManager() {
    const say = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));

    return {
        saving: false,
        form: { app_name: @js(\App\Models\Setting::get('app_name', 'TP-Affiliate')) },

        async saveSettings() {
            this.saving = true;

            try {
                const response = await fetch(@js(route('admin.settings.update')), {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': @js(csrf_token()),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(this.form),
                });
                const data = await response.json();

                if (response.ok && data.success) {
                    say('success', data.message || 'บันทึกการตั้งค่าสำเร็จ');
                } else {
                    say('error', data.message || 'บันทึกการตั้งค่าไม่สำเร็จ');
                }
            } catch (error) {
                say('error', 'เกิดข้อผิดพลาดในการบันทึก: ' + error.message);
            } finally {
                this.saving = false;
            }
        },
    };
}
</script>
@endsection
