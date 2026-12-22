{{--
    Rich Menu Editor — Thaiprompt OA หลัก
    จัดการ Rich Menu แบบ Config mode + Custom mode
    Pattern เดียวกับ Fortune Rich Menu Editor
--}}

@extends('layouts.admin-royal')

@section('title', 'Rich Menu Editor - ไทยพร๊อม OA')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="thaipromptRichMenuEditor()" x-init="loadConfig()">
    <x-royal.page-header title="Rich Menu ไทยพร๊อม OA" icon="fa-table-cells-large" sub="แก้ไขและเผยแพร่เมนูของ LINE OA หลัก">
        <a href="{{ route('admin.line-bot.rich-menu.index') }}" class="tr-btn"><i class="fas fa-list" aria-hidden="true"></i> Rich Menu ทั้งหมด</a>
    </x-royal.page-header>

    <div class="tr-tabs" role="tablist">
        <button type="button" class="tr-tab" :class="activeTab === 'config' && 'is-active'" @click="activeTab = 'config'"><i class="fas fa-sliders" aria-hidden="true"></i> ตั้งค่าปุ่ม</button>
        <button type="button" class="tr-tab" :class="activeTab === 'custom' && 'is-active'" @click="activeTab = 'custom'"><i class="fas fa-file-arrow-up" aria-hidden="true"></i> อัปโหลดภาพเอง</button>
    </div>

    <div class="tr-alert" :class="statusSuccess ? 'is-success' : 'is-danger'" x-show="statusMessage" x-cloak role="status">
        <i class="fas" :class="statusSuccess ? 'fa-circle-check' : 'fa-circle-xmark'" aria-hidden="true"></i><div x-text="statusMessage"></div>
    </div>

    <div x-show="activeTab === 'config'" x-cloak>
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
            <div class="space-y-4 md:space-y-5 min-w-0">
                <x-royal.card title="สีพื้นหลัง" icon="fa-palette">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <span class="tr-label">สีบน</span>
                            <div class="flex items-center gap-2">
                                <input type="color" x-model="config.theme.bg_gradient_start" class="w-10 h-10 shrink-0 rounded cursor-pointer" aria-label="สีบน">
                                <input type="text" x-model="config.theme.bg_gradient_start" class="tr-input tr-code min-w-0 flex-1" aria-label="สีบน (รหัสสี)">
                            </div>
                        </div>
                        <div>
                            <span class="tr-label">สีล่าง</span>
                            <div class="flex items-center gap-2">
                                <input type="color" x-model="config.theme.bg_gradient_end" class="w-10 h-10 shrink-0 rounded cursor-pointer" aria-label="สีล่าง">
                                <input type="text" x-model="config.theme.bg_gradient_end" class="tr-input tr-code min-w-0 flex-1" aria-label="สีล่าง (รหัสสี)">
                            </div>
                        </div>
                    </div>
                </x-royal.card>

                <template x-for="(btn, i) in config.buttons" :key="i">
                    <section class="tr-card p-4">
                        <h3 class="font-bold mb-3"><i class="fas fa-hand-pointer text-tr-gold-ink" aria-hidden="true"></i> <span x-text="'ปุ่ม ' + (i + 1) + ': ' + btn.label"></span></h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div><label class="tr-label">ข้อความ</label><input type="text" x-model="btn.label" class="tr-input"></div>
                            <div><label class="tr-label">คำอธิบาย</label><input type="text" x-model="btn.subtitle" class="tr-input"></div>
                            <div>
                                <label class="tr-label">ประเภท Action</label>
                                <select x-model="btn.action_type" class="tr-select">
                                    <option value="uri">URI (เปิดลิงก์)</option>
                                    <option value="message">Message (ส่งข้อความ)</option>
                                    <option value="postback">Postback</option>
                                </select>
                            </div>
                            <div><label class="tr-label">Action Data</label><input type="text" x-model="btn.action_data" class="tr-input tr-code"></div>
                            <div>
                            <span class="tr-label">สีข้อความ</span>
                            <div class="flex items-center gap-2">
                                <input type="color" x-model="btn.text_color" class="w-10 h-10 shrink-0 rounded cursor-pointer" aria-label="สีข้อความ">
                                <input type="text" x-model="btn.text_color" class="tr-input tr-code min-w-0 flex-1" aria-label="สีข้อความ (รหัสสี)">
                            </div>
                        </div>
                            <div>
                            <span class="tr-label">สีคำอธิบาย</span>
                            <div class="flex items-center gap-2">
                                <input type="color" x-model="btn.subtitle_color" class="w-10 h-10 shrink-0 rounded cursor-pointer" aria-label="สีคำอธิบาย">
                                <input type="text" x-model="btn.subtitle_color" class="tr-input tr-code min-w-0 flex-1" aria-label="สีคำอธิบาย (รหัสสี)">
                            </div>
                        </div>
                        </div>
                    </section>
                </template>
            </div>

            <div class="xl:sticky xl:top-20 min-w-0">
                <x-royal.card title="ตัวอย่าง" icon="fa-eye">
                    <div x-show="previewUrl" class="mb-4">
                        <img :src="previewUrl" alt="ตัวอย่าง Rich Menu" class="w-full rounded-xl border border-tr-border">
                    </div>

                    {{-- ตัวอย่างใช้สีจริงของเมนูจาก config --}}
                    <div x-show="!previewUrl" class="rounded-xl overflow-hidden border border-tr-border"
                         :style="'background: linear-gradient(to bottom, ' + config.theme.bg_gradient_start + ', ' + config.theme.bg_gradient_end + ')'">
                        <div class="grid grid-cols-3 aspect-[2500/1686]">
                            <template x-for="(btn, i) in config.buttons" :key="'preview-' + i">
                                <div class="flex flex-col items-center justify-center p-2 border text-center min-w-0" :style="'border-color: ' + config.theme.grid_line_color">
                                    <span class="font-bold text-xs sm:text-sm" :style="'color: ' + btn.text_color" x-text="btn.label"></span>
                                    <span class="text-xs mt-1 opacity-80" :style="'color: ' + btn.subtitle_color" x-text="btn.subtitle"></span>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- 🎨 (2026-12-19) ใช้ค่าเริ่มต้น: ค่าที่บันทึกไว้อาจเป็นข้อความ/สีชุดเก่า — กดแล้วแก้แค่ในหน้านี้ ยังไม่ Deploy --}}
                    <div class="grid gap-2 mt-4">
                        <button type="button" @click="resetToDefault()" :disabled="deploying" class="tr-btn tr-btn-block">
                            <i class="fas fa-rotate-left" aria-hidden="true"></i> ใช้ข้อความและสีค่าเริ่มต้น (ยังไม่ Deploy)
                        </button>
                        {{-- ถามยืนยันก่อน: เผยแพร่ขึ้น LINE จริง --}}
                        <form @submit.prevent="deploy()" data-confirm="เมนูนี้จะขึ้น LINE OA จริง ลูกค้าทุกคนจะเห็นเมนูใหม่ ยืนยันหรือไม่?" data-confirm-ok="Deploy">
                            <button type="submit" :disabled="deploying" class="tr-btn tr-btn-primary tr-btn-block">
                                <i class="fas" :class="deploying ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i>
                                <span x-text="deploying ? 'กำลัง Deploy...' : 'Deploy ไป LINE API'"></span>
                            </button>
                        </form>
                    </div>
                </x-royal.card>
            </div>
        </div>
    </div>

    <div x-show="activeTab === 'custom'" x-cloak>
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
            <x-royal.card title="อัปโหลดภาพ Rich Menu" icon="fa-file-arrow-up">
                <p class="text-tr-muted">ภาพ PNG/JPEG ขนาด 2500×1686 พิกเซล ไม่เกิน 2MB ระบบใช้ตำแหน่งกด 6 ปุ่มตามค่าเริ่มต้น</p>
                <label class="tr-label" for="custom-image-input">เลือกภาพ</label>
                <input type="file" accept="image/png,image/jpeg" @change="uploadCustomImage($event)" id="custom-image-input" class="tr-input">
            </x-royal.card>

            <div x-show="customImageUrl" x-cloak>
                <x-royal.card title="ภาพที่อัปโหลด" icon="fa-eye">
                    <img :src="customImageUrl" alt="ภาพ Rich Menu ที่อัปโหลด" class="w-full rounded-xl border border-tr-border">
                    <form @submit.prevent="deployCustom()" class="mt-4" data-confirm="เมนูนี้จะขึ้น LINE OA จริง ลูกค้าทุกคนจะเห็นเมนูใหม่ ยืนยันหรือไม่?" data-confirm-ok="Deploy">
                        <button type="submit" :disabled="deploying" class="tr-btn tr-btn-primary tr-btn-block">
                            <i class="fas" :class="deploying ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i>
                            <span x-text="deploying ? 'กำลัง Deploy...' : 'Deploy ภาพนี้ไป LINE API'"></span>
                        </button>
                    </form>
                </x-royal.card>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function thaipromptRichMenuEditor() {
    return {
        activeTab: 'config',
        config: @json($defaultConfig),
        defaultConfig: @json($defaultConfig),
        previewUrl: null,
        deploying: false,
        statusMessage: '',
        statusSuccess: false,
        customImageUrl: null,
        customImagePath: null,

        async loadConfig() {
            try {
                const res = await fetch('{{ route("admin.line-bot.rich-menu.thaiprompt.config") }}');
                const data = await res.json();
                if (data.success && data.config) {
                    this.config = data.config;
                    if (data.image_url) this.previewUrl = data.image_url;
                }
            } catch (e) {
                console.warn('โหลด config ไม่สำเร็จ, ใช้ default');
            }
        },

        resetToDefault() {
            this.config = JSON.parse(JSON.stringify(this.defaultConfig));
            this.statusSuccess = true;
            this.statusMessage = 'ใช้ค่าเริ่มต้นแล้ว ตรวจข้อความแล้วกด Deploy เพื่อเผยแพร่';
        },

        async deploy() {
            this.deploying = true;
            this.statusMessage = '';

            try {
                const res = await fetch('{{ route("admin.line-bot.rich-menu.thaiprompt.deploy") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({
                        editor_mode: 'config',
                        config: this.config,
                    }),
                });

                const data = await res.json();
                this.statusSuccess = data.success;
                this.statusMessage = data.success ? data.message : (data.error || 'เกิดข้อผิดพลาด');
                if (data.image_url) this.previewUrl = data.image_url;
            } catch (e) {
                this.statusSuccess = false;
                this.statusMessage = 'เกิดข้อผิดพลาด: ' + e.message;
            }

            this.deploying = false;
        },

        async uploadCustomImage(event) {
            const file = event.target.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('image', file);

            try {
                const res = await fetch('{{ route("admin.line-bot.rich-menu.thaiprompt.upload-image") }}', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: formData,
                });

                const data = await res.json();
                if (data.success) {
                    this.customImageUrl = data.url;
                    this.customImagePath = data.path;
                } else {
                    this.statusMessage = data.error || data.message || 'อัปโหลดภาพไม่สำเร็จ';
                    this.statusSuccess = false;
                }
            } catch (e) {
                this.statusMessage = 'อัปโหลดภาพไม่สำเร็จ: ' + e.message;
                this.statusSuccess = false;
            }
        },

        async deployCustom() {
            if (!this.customImagePath) return;
            this.deploying = true;
            this.statusMessage = '';

            try {
                const res = await fetch('{{ route("admin.line-bot.rich-menu.thaiprompt.deploy") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({
                        editor_mode: 'custom',
                        custom_image_path: this.customImagePath,
                    }),
                });

                const data = await res.json();
                this.statusSuccess = data.success;
                this.statusMessage = data.success ? data.message : (data.error || 'เกิดข้อผิดพลาด');
            } catch (e) {
                this.statusSuccess = false;
                this.statusMessage = 'เกิดข้อผิดพลาด: ' + e.message;
            }

            this.deploying = false;
        },
    };
}
</script>
@endpush
