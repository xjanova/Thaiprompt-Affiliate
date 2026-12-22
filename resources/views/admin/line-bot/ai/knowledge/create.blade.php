@extends('layouts.admin-v3')

@section('title', 'เพิ่มฐานความรู้ - LINE AI Bot')

@section('content')
<div class="" x-data="{
    knowledgeType: 'text',
    sourceType: 'upload',
    fileSelected: false,
    previewContent: ''
}">
    <!-- Beautiful LINE-Themed Header -->
    <div class="mb-8 relative overflow-hidden rounded-xl from-[#00B900] via-[#00E600] to-[#00C900] p-10">
        <!-- Animated Background Pattern -->
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 left-0 w-96 h-96 rounded-full -translate-x-48 -translate-y-48 animate-pulse tr-card"></div>
            <div class="absolute bottom-0 right-0 w-64 h-64 rounded-full translate-x-32 translate-y-32 animate-pulse tr-card" style="animation-delay: 0.5s"></div>
        </div>

        <!-- Floating Knowledge Icons -->
        <div class="absolute inset-0 pointer-events-none">
            <div class="absolute top-10 right-20" style="animation-delay: 0.2s">
                <i class="fas fa-book text-tr-muted text-6xl"></i>
            </div>
            <div class="absolute bottom-10 left-20" style="animation-delay: 0.8s">
                <i class="fas fa-brain text-tr-muted text-5xl"></i>
            </div>
        </div>

        <div class="relative">
            <div class="flex items-center gap-4 mb-4">
                <div class="w-16 h-16 flex items-center justify-center tr-card">
                    <i class="fas fa-book-open text-tr-ink text-3xl drop-shadow-lg"></i>
                </div>
                <div class="flex-1">
                    <h1 class="text-2xl font-bold text-tr-ink mb-2 drop-shadow-lg tracking-tight">📚 เพิ่มฐานความรู้ใหม่</h1>
                    <p class="text-tr-muted text-lg font-medium">สร้างแหล่งความรู้เพื่อให้ AI ตอบคำถามได้แม่นยำยิ่งขึ้น</p>
                </div>
            </div>

            <!-- AI Setting Info -->
            <div class="mt-6 flex items-center gap-3 px-4 py-3 tr-card">
                <i class="fas fa-robot text-tr-ink text-xl"></i>
                <div class="flex-1">
                    <p class="text-tr-muted text-xs font-semibold uppercase tracking-wide">AI Setting</p>
                    <p class="text-tr-ink text-lg font-bold">{{ $setting->name }}</p>
                </div>
                <span class="px-4 py-2 text-tr-ink font-bold tr-card">
                    {{ strtoupper($setting->provider) }}
                </span>
            </div>
        </div>
    </div>

    <!-- Main Form Card -->
    <div class="overflow-hidden tr-card">
        <form action="{{ route('admin.line-bot.ai.knowledge.store', $setting->id) }}" method="POST" enctype="multipart/form-data" class="p-8 space-y-8">
            @csrf

            <!-- Knowledge Type Selection -->
            <div class="space-y-4">
                <label class="flex items-center gap-2 text-lg font-bold text-tr-ink">
                    <i class="fas fa-layer-group text-[#00B900]"></i>
                    ประเภทฐานความรู้
                    <span class="text-tr-danger">*</span>
                </label>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <!-- Text Type -->
                    <button type="button" @click="knowledgeType = 'text'"
                            :class="knowledgeType === 'text' ? 'from-[#00B900] to-[#00E600] text-tr-ink scale-105 border-transparent' : 'text-tr-ink hover:border-tr-success tr-card'"
                            class="group relative overflow-hidden border-2 rounded-xl p-6 transition-all duration-300">
                        <div class="relative z-10 flex flex-col items-center gap-3">
                            <div class="w-16 h-16 rounded-xl flex items-center justify-center"
                                 :class="knowledgeType === 'text' ? 'tr-card' : 'group-hover:bg-tr-success-soft bg-tr-sunken' border border-white/20 dark:border-white/10">
                                <i class="fas fa-align-left text-3xl" :class="knowledgeType === 'text' ? 'text-tr-ink' : 'text-[#00B900]'"></i>
                            </div>
                            <div class="text-center">
                                <p class="font-bold text-lg">ข้อความ</p>
                                <p class="text-xs opacity-80 mt-1">ใส่ข้อความโดยตรง</p>
                            </div>
                        </div>
                        <div x-show="knowledgeType === 'text'"
                             x-transition
                             class="absolute top-2 right-2 w-6 h-6 rounded-full flex items-center justify-center tr-card">
                            <i class="fas fa-check text-[#00B900] text-sm"></i>
                        </div>
                    </button>

                    <!-- URL Type -->
                    <button type="button" @click="knowledgeType = 'url'"
                            :class="knowledgeType === 'url' ? 'text-white scale-105 border-transparent bg-tr-navy' : 'text-tr-ink hover:border-tr-info tr-card'"
                            class="group relative overflow-hidden border-2 rounded-xl p-6 transition-all duration-300">
                        <div class="relative z-10 flex flex-col items-center gap-3">
                            <div class="w-16 h-16 rounded-xl flex items-center justify-center"
                                 :class="knowledgeType === 'url' ? 'tr-card' : 'group-hover:bg-tr-info-soft bg-tr-sunken' border border-white/20 dark:border-white/10">
                                <i class="fas fa-globe text-3xl" :class="knowledgeType === 'url' ? 'text-tr-ink' : 'text-tr-info'"></i>
                            </div>
                            <div class="text-center">
                                <p class="font-bold text-lg">URL ลิงก์</p>
                                <p class="text-xs opacity-80 mt-1">ดึงข้อมูลจากเว็บ</p>
                            </div>
                        </div>
                        <div x-show="knowledgeType === 'url'"
                             x-transition
                             class="absolute top-2 right-2 w-6 h-6 rounded-full flex items-center justify-center tr-card">
                            <i class="fas fa-check text-tr-info text-sm"></i>
                        </div>
                    </button>

                    <!-- File Type -->
                    <button type="button" @click="knowledgeType = 'file'"
                            :class="knowledgeType === 'file' ? 'text-white scale-105 border-transparent bg-tr-navy' : 'text-tr-ink hover:border-tr-gold-line tr-card'"
                            class="group relative overflow-hidden border-2 rounded-xl p-6 transition-all duration-300">
                        <div class="relative z-10 flex flex-col items-center gap-3">
                            <div class="w-16 h-16 rounded-xl flex items-center justify-center"
                                 :class="knowledgeType === 'file' ? 'tr-card' : 'group-hover:bg-tr-raised bg-tr-sunken' border border-white/20 dark:border-white/10">
                                <i class="fas fa-file-upload text-3xl" :class="knowledgeType === 'file' ? 'text-tr-ink' : 'text-tr-gold-ink'"></i>
                            </div>
                            <div class="text-center">
                                <p class="font-bold text-lg">ไฟล์</p>
                                <p class="text-xs opacity-80 mt-1">อัพโหลดเอกสาร</p>
                            </div>
                        </div>
                        <div x-show="knowledgeType === 'file'"
                             x-transition
                             class="absolute top-2 right-2 w-6 h-6 rounded-full flex items-center justify-center tr-card">
                            <i class="fas fa-check text-tr-gold-ink text-sm"></i>
                        </div>
                    </button>

                    <!-- Internal Type -->
                    <button type="button" @click="knowledgeType = 'internal'"
                            :class="knowledgeType === 'internal' ? 'text-white scale-105 border-transparent bg-tr-warning-fill' : 'text-tr-ink hover:border-tr-warning tr-card'"
                            class="group relative overflow-hidden border-2 rounded-xl p-6 transition-all duration-300">
                        <div class="relative z-10 flex flex-col items-center gap-3">
                            <div class="w-16 h-16 rounded-xl flex items-center justify-center"
                                 :class="knowledgeType === 'internal' ? 'tr-card' : 'group-hover:bg-tr-warning-soft bg-tr-sunken' border border-white/20 dark:border-white/10">
                                <i class="fas fa-database text-3xl" :class="knowledgeType === 'internal' ? 'text-tr-ink' : 'text-tr-warning'"></i>
                            </div>
                            <div class="text-center">
                                <p class="font-bold text-lg">ภายใน</p>
                                <p class="text-xs opacity-80 mt-1">ข้อมูลในระบบ</p>
                            </div>
                        </div>
                        <div x-show="knowledgeType === 'internal'"
                             x-transition
                             class="absolute top-2 right-2 w-6 h-6 rounded-full flex items-center justify-center tr-card">
                            <i class="fas fa-check text-tr-warning text-sm"></i>
                        </div>
                    </button>
                </div>
                <input type="hidden" name="type" x-model="knowledgeType">
            </div>

            <!-- Knowledge Name -->
            <div class="space-y-3">
                <label class="flex items-center gap-2 text-sm font-bold text-tr-ink">
                    <i class="fas fa-tag text-[#00B900]"></i>
                    ชื่อฐานความรู้
                    <span class="text-tr-danger">*</span>
                </label>
                <input type="text" name="name" required
                       placeholder="เช่น: คู่มือการใช้งานสินค้า, คำถามที่พบบ่อย, นโยบายบริษัท"
                       class="w-full px-6 py-4 text-lg border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-[#00B900] transition-all duration-300 placeholder-tr-muted tr-card">
                @error('name')
                    <p class="mt-2 text-sm text-tr-danger flex items-center gap-2">
                        <i class="fas fa-exclamation-circle"></i>{{ $message }}
                    </p>
                @enderror
            </div>

            <!-- Dynamic Content Fields -->
            <div class="space-y-6">
                <!-- Text Content -->
                <div x-show="knowledgeType === 'text'" x-transition class="space-y-3">
                    <label class="flex items-center gap-2 text-sm font-bold text-tr-ink">
                        <i class="fas fa-edit text-[#00B900]"></i>
                        เนื้อหาความรู้
                        <span class="text-tr-danger">*</span>
                    </label>
                    <textarea name="content" rows="12"
                              placeholder="ใส่เนื้อหาความรู้ที่ต้องการให้ AI เรียนรู้... เช่น ข้อมูลสินค้า, คำถามที่พบบ่อย, ขั้นตอนการใช้งาน"
                              class="w-full px-6 py-4 text-base border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-[#00B900] transition-all duration-300 placeholder-tr-muted font-mono tr-card"></textarea>
                    <div class="flex items-center justify-between text-xs text-tr-muted">
                        <span><i class="fas fa-info-circle mr-1"></i>รองรับ Markdown สำหรับจัดรูปแบบข้อความ</span>
                        <span><i class="fas fa-keyboard mr-1"></i>ใส่รายละเอียดมากที่สุดเพื่อความแม่นยำ</span>
                    </div>
                </div>

                <!-- URL Source -->
                <div x-show="knowledgeType === 'url'" x-transition class="space-y-3">
                    <label class="flex items-center gap-2 text-sm font-bold text-tr-ink">
                        <i class="fas fa-link text-tr-info"></i>
                        URL ที่ต้องการดึงข้อมูล
                        <span class="text-tr-danger">*</span>
                    </label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-6 flex items-center pointer-events-none">
                            <i class="fas fa-globe text-tr-muted"></i>
                        </div>
                        <input type="url" name="source"
                               placeholder="https://example.com/knowledge-base"
                               class="w-full pl-14 pr-6 py-4 text-lg border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 placeholder-tr-muted tr-card">
                    </div>
                    <div class="border-2 border-tr-info rounded-xl p-4 bg-tr-info-soft">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-lightbulb text-tr-info text-xl mt-0.5"></i>
                            <div class="flex-1 text-sm text-tr-info">
                                <p class="font-semibold mb-1">💡 คำแนะนำ:</p>
                                <ul class="list-disc list-inside space-y-1 opacity-90">
                                    <li>ระบบจะดึงข้อมูลจาก URL และแปลงเป็นความรู้</li>
                                    <li>รองรับหน้าเว็บทั่วไป, บทความ, และเอกสารออนไลน์</li>
                                    <li>ควรเป็น URL ที่เข้าถึงได้แบบสาธารณะ</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- File Upload -->
                <div x-show="knowledgeType === 'file'" x-transition class="space-y-3">
                    <label class="flex items-center gap-2 text-sm font-bold text-tr-ink">
                        <i class="fas fa-cloud-upload-alt text-tr-gold-ink"></i>
                        อัพโหลดไฟล์เอกสาร
                        <span class="text-tr-danger">*</span>
                    </label>
                    <div class="relative border-2 border-dashed border-tr-border rounded-xl p-8 hover:border-tr-gold-line transition-all duration-300 bg-tr-raised">
                        <input type="file" name="file" accept=".pdf,.txt,.doc,.docx,.csv"
                               @change="fileSelected = true"
                               class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                        <div class="text-center">
                            <div class="w-20 h-20 rounded-full mx-auto mb-4 flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                <i class="fas fa-cloud-upload-alt text-tr-gold-ink text-3xl"></i>
                            </div>
                            <p class="text-lg font-bold text-tr-ink mb-2">คลิกหรือลากไฟล์มาที่นี่</p>
                            <p class="text-sm text-tr-muted">รองรับ: PDF, TXT, DOC, DOCX, CSV (สูงสุด 10MB)</p>
                            <div x-show="fileSelected" class="mt-4 text-tr-success font-semibold flex items-center justify-center gap-2">
                                <i class="fas fa-check-circle"></i>
                                <span>เลือกไฟล์แล้ว</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Internal Source -->
                <div x-show="knowledgeType === 'internal'" x-transition class="space-y-3">
                    <label class="flex items-center gap-2 text-sm font-bold text-tr-ink">
                        <i class="fas fa-database text-tr-warning"></i>
                        แหล่งข้อมูลภายใน
                        <span class="text-tr-danger">*</span>
                    </label>
                    <input type="text" name="source"
                           placeholder="เช่น: products, faqs, policies"
                           class="w-full px-6 py-4 text-lg border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 placeholder-tr-muted tr-card">
                    <div class="border-2 border-tr-warning rounded-xl p-4 bg-tr-warning-soft">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-tr-warning text-xl mt-0.5"></i>
                            <div class="flex-1 text-sm text-tr-warning">
                                <p class="font-semibold mb-1">ℹ️ ข้อมูลภายในระบบ:</p>
                                <p class="opacity-90">ระบุแหล่งข้อมูลที่ต้องการดึงจากฐานข้อมูลของระบบ เช่น ข้อมูลสินค้า, บทความ, หรือ FAQ</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Priority Setting -->
            <div class="space-y-3">
                <label class="flex items-center gap-2 text-sm font-bold text-tr-ink">
                    <i class="fas fa-sort-amount-up text-[#00B900]"></i>
                    ระดับความสำคัญ
                </label>
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                    @foreach([0 => 'ปกติ', 1 => 'ค่อนข้างสำคัญ', 2 => 'สำคัญ', 3 => 'สำคัญมาก', 4 => 'สำคัญที่สุด'] as $value => $label)
                        <label class="relative cursor-pointer">
                            <input type="radio" name="priority" value="{{ $value }}" {{ $value === 0 ? 'checked' : '' }}
                                   class="peer sr-only">
                            <div class="border-2 peer-checked:border-[#00B900] peer-checked:from-[#00B900] peer-checked:to-[#00E600] p-3 transition-all duration-300 peer-checked:scale-105 tr-card">
                                <div class="text-center">
                                    <div class="font-bold mb-1 peer-checked:text-tr-ink text-tr-ink">
                                        @for($i = 0; $i <= $value; $i++)
                                            <i class="fas fa-star text-xs"></i>
                                        @endfor
                                    </div>
                                    <p class="text-xs font-semibold peer-checked:text-tr-ink text-tr-muted">{{ $label }}</p>
                                </div>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <!-- Active Status -->
            <div class="border-2 border-tr-success rounded-xl p-6 bg-tr-success-soft">
                <label class="flex items-center gap-4 cursor-pointer group">
                    <input type="checkbox" name="is_active" value="1" checked
                           class="w-6 h-6 text-[#00B900] border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line transition-all duration-300 tr-card">
                    <div class="flex-1">
                        <p class="text-base font-bold text-tr-ink group-hover:text-[#00B900] dark:group-hover:text-[#00E600] transition-colors">
                            <i class="fas fa-toggle-on mr-2"></i>เปิดใช้งานฐานความรู้นี้ทันที
                        </p>
                        <p class="text-sm text-tr-muted mt-1">AI จะสามารถใช้ความรู้นี้ในการตอบคำถามได้ทันที</p>
                    </div>
                </label>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center gap-4 pt-6 border-t-2 border-tr-border">
                <a href="{{ route('admin.line-bot.ai.knowledge.index', $setting->id) }}"
                   class="flex-1 px-8 py-4 text-tr-ink rounded-xl hover:bg-tr-sunken transition-all duration-300 text-center text-lg font-bold flex items-center justify-center gap-2 bg-tr-sunken">
                    <i class="fas fa-arrow-left"></i>
                    <span>ยกเลิก</span>
                </a>
                <button type="submit"
                        class="flex-1 px-8 py-4 from-[#00B900] to-[#00E600] text-tr-ink rounded-xl transition-all duration-300 transform text-center text-lg font-bold flex items-center justify-center gap-2">
                    <i class="fas fa-plus-circle"></i>
                    <span>เพิ่มฐานความรู้</span>
                </button>
            </div>
        </form>
    </div>
</div>

<style>
@keyframes bounce {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-20px); }
}

[x-cloak] { display: none !important; }
</style>
@endsection
