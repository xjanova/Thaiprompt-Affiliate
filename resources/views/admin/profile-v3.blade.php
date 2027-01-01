@extends('layouts.admin-royal')

@section('title', 'แก้ไขโปรไฟล์')

@php $me = auth()->user(); @endphp

@section('content')
<div class="space-y-5" x-data="profileManager()">
    <x-royal.page-header title="โปรไฟล์ของฉัน" icon="fa-circle-user" sub="จัดการข้อมูลส่วนตัวและความปลอดภัย" />

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <div class="tr-card">
            <div class="tr-card-body text-center">
                <img :src="avatarPreview || @js($me->profile_picture_url)" src="{{ $me->profile_picture_url }}" alt="{{ $me->name ?? 'Admin' }}"
                     class="mx-auto rounded-full object-cover border border-tr-gold-line" style="width:128px; height:128px;">
                <label for="avatar-upload" class="tr-btn mt-4"><i class="fas fa-camera"></i> เปลี่ยนรูปโปรไฟล์</label>
                <input type="file" id="avatar-upload" accept="image/jpeg,image/png,image/gif,image/webp" class="hidden" @change="handleAvatarChange($event)">
                <p class="tr-help">JPG, PNG, GIF หรือ WebP ขนาดไม่เกิน 5MB · แปลงเป็น WebP อัตโนมัติ (กด "บันทึก" เพื่อใช้รูปใหม่)</p>

                <div class="text-lg font-bold mt-3">{{ $me->name ?? 'Admin' }}</div>
                <div class="text-tr-muted break-all">{{ $me->email }}</div>
                <div class="mt-2"><x-royal.status tone="info" icon="fa-shield-halved" label="Admin" /></div>

                <dl class="tr-dl text-left mt-4">
                    <div><dt>สมัครเมื่อ</dt><dd class="tr-num">{{ $me->created_at?->format('d/m/Y') ?? '-' }}</dd></div>
                    <div><dt>เข้าสู่ระบบล่าสุด</dt><dd>{{ $me->last_login_at?->diffForHumans() ?? '-' }}</dd></div>
                </dl>
            </div>
        </div>

        <div class="xl:col-span-2 space-y-4 min-w-0">
            <x-royal.card title="ข้อมูลส่วนตัว" icon="fa-id-card">
                <form @submit.prevent="savePersonalInfo()">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div><label class="tr-label" for="p-name">ชื่อ <span class="req">*</span></label><input type="text" id="p-name" x-model="form.name" class="tr-input" required maxlength="255" placeholder="กรอกชื่อ"></div>
                        <div><label class="tr-label" for="p-email">อีเมล <span class="req">*</span></label><input type="email" id="p-email" x-model="form.email" class="tr-input" required maxlength="255" placeholder="กรอกอีเมล"></div>
                        <div><label class="tr-label" for="p-phone">เบอร์โทร</label><input type="tel" id="p-phone" x-model="form.phone" class="tr-input" maxlength="20" placeholder="กรอกเบอร์โทร"></div>
                        <div><label class="tr-label" for="p-position">ตำแหน่ง</label><input type="text" id="p-position" x-model="form.position" class="tr-input" maxlength="255" placeholder="กรอกตำแหน่ง"></div>
                    </div>
                    <div class="flex justify-end gap-2 mt-4">
                        <button type="button" class="tr-btn" @click="resetPersonalForm()"><i class="fas fa-rotate-left"></i> รีเซ็ต</button>
                        <button type="submit" class="tr-btn tr-btn-primary" :disabled="saving"><i class="fas fa-floppy-disk"></i> <span x-text="saving ? 'กำลังบันทึก...' : 'บันทึก'">บันทึก</span></button>
                    </div>
                </form>
            </x-royal.card>

            <x-royal.card title="เปลี่ยนรหัสผ่าน" icon="fa-lock">
                <form @submit.prevent="changePassword()">
                    <div class="grid md:grid-cols-3 gap-4">
                        <div><label class="tr-label" for="pw-current">รหัสผ่านปัจจุบัน</label><input type="password" id="pw-current" x-model="passwordForm.current_password" autocomplete="current-password" class="tr-input"></div>
                        <div><label class="tr-label" for="pw-new">รหัสผ่านใหม่</label><input type="password" id="pw-new" x-model="passwordForm.new_password" autocomplete="new-password" class="tr-input"><p class="tr-help">อย่างน้อย 8 ตัวอักษร</p></div>
                        <div><label class="tr-label" for="pw-confirm">ยืนยันรหัสผ่านใหม่</label><input type="password" id="pw-confirm" x-model="passwordForm.new_password_confirmation" autocomplete="new-password" class="tr-input"></div>
                    </div>
                    <div class="flex justify-end gap-2 mt-4">
                        <button type="button" class="tr-btn" @click="resetPasswordForm()"><i class="fas fa-rotate-left"></i> รีเซ็ต</button>
                        <button type="submit" class="tr-btn tr-btn-primary" :disabled="savingPassword"><i class="fas fa-lock"></i> <span x-text="savingPassword ? 'กำลังเปลี่ยน...' : 'เปลี่ยนรหัสผ่าน'">เปลี่ยนรหัสผ่าน</span></button>
                    </div>
                </form>
            </x-royal.card>
        </div>
    </div>
</div>

<script src="{{ asset('assets/js/avatar-crop.js') }}" defer></script>
<script>
function profileManager() {
    const say = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));

    return {
        saving: false,
        savingPassword: false,
        avatarPreview: null,
        avatarFile: null,
        form: {
            name: @js(auth()->user()->name ?? ''),
            email: @js(auth()->user()->email ?? ''),
            phone: @js(auth()->user()->phone ?? ''),
            position: @js(auth()->user()->position ?? '')
        },
        passwordForm: {
            current_password: '',
            new_password: '',
            new_password_confirmation: ''
        },

        /**
         * จัดการเมื่อเลือกไฟล์ avatar ใหม่
         */
        async handleAvatarChange(event) {
            let file = event.target.files[0];

            if (!file) {
                return;
            }

            // ตรวจสอบประเภทไฟล์
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                say('error', 'กรุณาเลือกไฟล์รูปภาพ (JPG, PNG, GIF, WebP) เท่านั้น');
                event.target.value = '';
                return;
            }

            // ตรวจสอบขนาดไฟล์ (5MB max)
            if (file.size > 5 * 1024 * 1024) {
                say('error', 'ขนาดไฟล์ต้องไม่เกิน 5MB');
                event.target.value = '';
                return;
            }

            // เก็บไฟล์และแสดง preview
            try {
                file = await window.cropAvatarInput(event.target);
            } catch {
                say('error', 'เปิดรูปนี้ไม่ได้ กรุณาเลือกรูปใหม่');
                file = null;
            }
            if (!file) {
                this.avatarPreview = null;
                this.avatarFile = null;
                return;
            }
            this.avatarFile = file;
            const reader = new FileReader();
            reader.onload = (e) => {
                this.avatarPreview = e.target.result;
            };
            reader.readAsDataURL(file);
        },

        resetPersonalForm() {
            this.avatarPreview = null;
            this.avatarFile = null;
            location.reload();
        },

        async savePersonalInfo() {
            this.saving = true;

            try {
                // ใช้ FormData เพื่อส่งไฟล์ได้
                const formData = new FormData();
                formData.append('name', this.form.name);
                formData.append('email', this.form.email);
                formData.append('phone', this.form.phone || '');
                formData.append('position', this.form.position || '');

                // เพิ่ม avatar ถ้ามีการเปลี่ยน
                if (this.avatarFile) {
                    formData.append('profile_picture', this.avatarFile);
                }

                const response = await fetch('{{ route('admin.profile.update') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: formData
                });

                const data = await response.json();

                if (response.ok) {
                    say('success', 'บันทึกข้อมูลส่วนตัวสำเร็จ');
                    setTimeout(() => location.reload(), 1200);
                } else {
                    // แสดง validation errors
                    if (data.errors) {
                        const errorMessages = Object.values(data.errors).flat().join('\n');
                        say('error', errorMessages);
                    } else {
                        say('error', data.message || 'บันทึกไม่สำเร็จ');
                    }
                }
            } catch (error) {
                console.error('Error saving profile:', error);
                say('error', 'เกิดข้อผิดพลาดในการบันทึก');
            } finally {
                this.saving = false;
            }
        },

        resetPasswordForm() {
            this.passwordForm = {
                current_password: '',
                new_password: '',
                new_password_confirmation: ''
            };
        },

        async changePassword() {
            // Validate
            if (!this.passwordForm.current_password || !this.passwordForm.new_password) {
                say('warning', 'กรุณากรอกข้อมูลให้ครบถ้วน');
                return;
            }

            if (this.passwordForm.new_password !== this.passwordForm.new_password_confirmation) {
                say('warning', 'รหัสผ่านใหม่ไม่ตรงกัน');
                return;
            }

            if (this.passwordForm.new_password.length < 8) {
                say('warning', 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร');
                return;
            }

            this.savingPassword = true;

            try {
                const response = await fetch('{{ route('admin.profile.change-password') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(this.passwordForm)
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    say('success', 'เปลี่ยนรหัสผ่านสำเร็จ');
                    this.resetPasswordForm();
                } else {
                    // จัดการ error message
                    let errorMsg = data.message || '';

                    // ถ้ามี validation errors ให้แสดงด้วย
                    if (data.errors) {
                        const errors = Object.values(data.errors).flat();
                        errorMsg = errors.join('\n');
                    }

                    say('error', errorMsg || 'เกิดข้อผิดพลาดที่ไม่ทราบสาเหตุ');
                }
            } catch (error) {
                console.error('Error changing password:', error);
                say('error', 'เกิดข้อผิดพลาดในการเชื่อมต่อ กรุณาลองใหม่อีกครั้ง');
            } finally {
                this.savingPassword = false;
            }
        }
    }
}
</script>
@endsection
