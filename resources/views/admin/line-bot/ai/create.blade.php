@extends('layouts.admin-v3')

@section('title', 'สร้างการตั้งค่า LINE Bot AI')

@section('own-errors', '1')

@section('content')
@php
    // 🧹 (2026-11-04) รายชื่อรุ่นมาจาก AiApiKey::MODELS_BY_PROVIDER ที่เดียว (เดิม hardcode gpt-3.5 / gemini-1.5 ที่ปิดไปแล้ว)
    $lineBotModels = collect(['openai', 'deepseek', 'anthropic', 'gemini'])
        ->mapWithKeys(fn ($p) => [$p => array_values(array_filter(
            \App\Models\AiApiKey::MODELS_BY_PROVIDER[$p] ?? [],
            fn ($m) => ! str_starts_with($m, 'tts-') && ! str_contains($m, '-tts')
        ))])
        ->put('custom', [])
        ->all();
    $lineBotDefaults = collect($lineBotModels)->map(fn ($list) => $list[0] ?? '')->all();
@endphp
<div class="" x-data="{
    provider: '{{ old('provider', 'openai') }}',
    model: '{{ old('model', $lineBotDefaults['openai']) }}',
    isActive: {{ old('is_active', false) ? 'true' : 'false' }},
    enableFallback: {{ old('enable_fallback', true) ? 'true' : 'false' }},
    enableHistory: {{ old('enable_conversation_history', true) ? 'true' : 'false' }},
    testMessage: '',
    testResponse: '',
    testLoading: false,
    previewMessages: [
        { type: 'user', text: 'สวัสดีครับ', time: '14:30' },
        { type: 'bot', text: 'สวัสดีค่ะ! ยินดีต้อนรับสู่ระบบ Affiliate 😊 มีอะไรให้ช่วยไหมคะ?', time: '14:30' }
    ],
    models: {{ json_encode($lineBotModels) }},
    get modelOptions() {
        return this.models[this.provider] || [];
    },
    updateModel() {
        const defaults = {{ json_encode($lineBotDefaults) }};
        this.model = defaults[this.provider] || '';
    },
    addPreviewMessage(type, text) {
        this.previewMessages.push({
            type,
            text,
            time: new Date().toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' })
        });
    }
}">

    <!-- LINE-Themed Header -->
    <div class="mb-8">
        <div class="flex items-center gap-4 mb-4">
            <a href="{{ route('admin.line-bot.ai.index') }}"
               class="flex items-center justify-center w-10 h-10 transition-all duration-300 group tr-card">
                <svg class="w-5 h-5 text-tr-muted group-hover:text-[#00B900] transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <div class="flex-1">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-12 h-12 rounded-xl from-[#00B900] to-[#00E600] flex items-center justify-center">
                        <svg class="w-7 h-7 text-tr-ink" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold from-[#00B900] to-[#00E600] text-tr-ink">
                            สร้าง LINE Bot AI ใหม่
                        </h1>
                        <p class="text-tr-muted mt-1">
                            ตั้งค่า AI เพื่อตอบกลับข้อความอัตโนมัติบน LINE
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($errors->any())
        <div class="mb-6 rounded-xl border-2 border-tr-danger p-6 bg-tr-danger-soft">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <svg class="w-6 h-6 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-lg font-bold text-tr-danger mb-2">พบข้อผิดพลาด</h3>
                    <ul class="space-y-1 text-sm text-tr-danger">
                        @foreach($errors->all() as $error)
                            <li class="flex items-start gap-2">
                                <span class="text-tr-danger mt-0.5">•</span>
                                <span>{{ $error }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.line-bot.ai.store') }}" class="space-y-6">
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Main Form (Left - 2 columns) -->
            <div class="lg:col-span-2 space-y-6">

                <!-- ข้อมูลพื้นฐาน -->
                <div class="overflow-hidden transition-all duration-300 tr-card">
                    <div class="from-[#00B900] to-[#00E600] px-6 py-5">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 flex items-center justify-center tr-card">
                                <svg class="w-6 h-6 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <h3 class="text-xl font-bold text-tr-ink">ข้อมูลพื้นฐาน</h3>
                        </div>
                    </div>
                    <div class="p-6 space-y-5">
                        <!-- ชื่อการตั้งค่า -->
                        <div class="group">
                            <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                                <svg class="w-5 h-5 text-[#00B900]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                                </svg>
                                ชื่อการตั้งค่า
                                <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text" name="name" value="{{ old('name') }}" required
                                   placeholder="เช่น: AI ตอบคำถามทั่วไป"
                                   class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-[#00B900] transition-all duration-300 tr-card @error('name') border-tr-danger @enderror">
                            <p class="mt-2 text-xs text-tr-muted flex items-center gap-1">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                ตั้งชื่อที่จำง่ายเพื่อระบุการตั้งค่านี้
                            </p>
                            @error('name')
                                <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- AI Provider -->
                        <div>
                            <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                                <svg class="w-5 h-5 text-[#00B900]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/>
                                </svg>
                                ผู้ให้บริการ AI
                                <span class="text-tr-danger">*</span>
                            </label>
                            <select name="provider" x-model="provider" @change="updateModel()" required
                                    class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-[#00B900] transition-all duration-300 tr-card">
                                <option value="openai">OpenAI (GPT-3.5, GPT-4)</option>
                                <option value="deepseek">DeepSeek</option>
                                <option value="anthropic">Anthropic (Claude)</option>
                                <option value="gemini">Google Gemini</option>
                                <option value="custom">กำหนดเอง</option>
                            </select>
                        </div>

                        <!-- Model -->
                        <div>
                            <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                                <svg class="w-5 h-5 text-[#00B900]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"/>
                                </svg>
                                โมเดล AI
                                <span class="text-tr-danger">*</span>
                            </label>
                            <div x-show="provider !== 'custom'">
                                <select x-model="model" required
                                        class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-[#00B900] transition-all duration-300 tr-card">
                                    <template x-for="modelOption in modelOptions" :key="modelOption">
                                        <option :value="modelOption" x-text="modelOption"></option>
                                    </template>
                                </select>
                            </div>
                            <div x-show="provider === 'custom'" x-cloak>
                                <input type="text" x-model="model" placeholder="ชื่อโมเดลของคุณ"
                                       class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-[#00B900] transition-all duration-300 tr-card">
                            </div>
                            <input type="hidden" name="model" :value="model">
                        </div>

                        <!-- API Key -->
                        <div>
                            <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                                <svg class="w-5 h-5 text-[#00B900]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                </svg>
                                API Key
                                <span class="text-tr-danger">*</span>
                            </label>
                            <input type="password" name="api_key" value="{{ old('api_key') }}" required
                                   placeholder="sk-..."
                                   class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-[#00B900] transition-all duration-300 font-mono text-sm tr-card">
                        </div>

                        <!-- Custom Endpoint -->
                        <div x-show="provider === 'custom'" x-cloak>
                            <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                                <svg class="w-5 h-5 text-[#00B900]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                </svg>
                                API Endpoint URL
                            </label>
                            <input type="url" name="api_endpoint" value="{{ old('api_endpoint') }}"
                                   placeholder="https://api.example.com/v1/chat/completions"
                                   class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-[#00B900] transition-all duration-300 tr-card">
                        </div>
                    </div>
                </div>

                <!-- พารามิเตอร์ AI -->
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-5 bg-tr-navy">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 flex items-center justify-center tr-card">
                                <svg class="w-6 h-6 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                                </svg>
                            </div>
                            <h3 class="text-xl font-bold text-white">พารามิเตอร์ AI</h3>
                        </div>
                    </div>
                    <div class="p-6 space-y-5">
                        <!-- Temperature -->
                        <div>
                            <label class="flex items-center justify-between text-sm font-bold text-tr-ink mb-3">
                                <span class="flex items-center gap-2">
                                    <svg class="w-5 h-5 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                    </svg>
                                    ความสร้างสรรค์ (Temperature)
                                </span>
                                <span id="temp-value" class="px-3 py-1 text-tr-info rounded-full font-mono text-sm bg-tr-info-soft">{{ old('temperature', 0.7) }}</span>
                            </label>
                            <input type="range" name="temperature" min="0" max="2" step="0.1" value="{{ old('temperature', 0.7) }}"
                                   oninput="document.getElementById('temp-value').textContent = this.value"
                                   class="w-full h-3 rounded-full appearance-none cursor-pointer accent-tr-info bg-tr-sunken">
                            <div class="flex justify-between text-xs text-tr-muted mt-2">
                                <span>เน้นความแม่นยำ</span>
                                <span>สมดุล</span>
                                <span>สร้างสรรค์</span>
                            </div>
                        </div>

                        <!-- Max Tokens -->
                        <div>
                            <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                                <svg class="w-5 h-5 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/>
                                </svg>
                                จำนวน Token สูงสุด
                            </label>
                            <input type="number" name="max_tokens" value="{{ old('max_tokens', 1000) }}" min="100" max="4000" step="100"
                                   class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 tr-card">
                            <p class="mt-2 text-xs text-tr-muted">ความยาวสูงสุดของคำตอบ (100-4000)</p>
                        </div>

                        <!-- Memory Limit -->
                        <div>
                            <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                                <svg class="w-5 h-5 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                จำนวนข้อความที่จำได้
                            </label>
                            <input type="number" name="conversation_memory_limit" value="{{ old('conversation_memory_limit', 10) }}" min="1" max="50"
                                   class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 tr-card">
                            <p class="mt-2 text-xs text-tr-muted">จำนวนข้อความที่ AI จะจดจำในบทสนทนา</p>
                        </div>

                        <!-- Enable History -->
                        <div class="flex items-center justify-between p-4 rounded-xl border-2 border-tr-info bg-tr-info-soft">
                            <div>
                                <h4 class="font-bold text-tr-ink">จดจำบทสนทนา</h4>
                                <p class="text-sm text-tr-muted mt-1">เปิดใช้งานความจำบทสนทนา</p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="enable_conversation_history" value="1" class="sr-only peer"
                                       {{ old('enable_conversation_history', true) ? 'checked' : '' }} x-model="enableHistory">
                                <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-7 peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:bg-tr-info-fill border border-tr-border bg-tr-border"></div>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- System Prompt -->
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-5 bg-tr-navy">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 flex items-center justify-center tr-card">
                                <svg class="w-6 h-6 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                                </svg>
                            </div>
                            <h3 class="text-xl font-bold text-white">คำสั่ง System Prompt</h3>
                        </div>
                    </div>
                    <div class="p-6">
                        <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                            <svg class="w-5 h-5 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                            </svg>
                            ตั้งค่าบุคลิกภาพและหน้าที่ของ AI
                        </label>
                        <textarea name="system_prompt" rows="8"
                                  placeholder="คุณคือผู้ช่วยที่เป็นมิตรและมีประโยชน์สำหรับระบบแอฟฟิลิเอต..."
                                  class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 font-mono text-sm tr-card">{{ old('system_prompt', 'คุณคือผู้ช่วยที่เป็นมิตรและมีประโยชน์ คุณช่วยเหลือผู้ใช้เกี่ยวกับคำถามเกี่ยวกับบริการของเรา') }}</textarea>

                        <div class="mt-4 p-4 rounded-xl border-2 border-tr-gold-line bg-tr-raised">
                            <h4 class="font-bold text-tr-gold-ink mb-2 flex items-center gap-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                                </svg>
                                เคล็ดลับการเขียน Prompt
                            </h4>
                            <ul class="space-y-2 text-sm text-tr-gold-ink">
                                <li class="flex items-start gap-2">
                                    <svg class="w-4 h-4 text-tr-gold-ink mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                    </svg>
                                    <span>ระบุบทบาทและความเชี่ยวชาญของ AI ให้ชัดเจน</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <svg class="w-4 h-4 text-tr-gold-ink mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                    </svg>
                                    <span>กำหนดน้ำเสียงและสไตล์การพูดคุย</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <svg class="w-4 h-4 text-tr-gold-ink mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                    </svg>
                                    <span>เพิ่มข้อมูลเกี่ยวกับธุรกิจและบริการ</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Fallback Message -->
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-5 bg-tr-navy">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 flex items-center justify-center tr-card">
                                <svg class="w-6 h-6 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                </svg>
                            </div>
                            <h3 class="text-xl font-bold text-white">ข้อความสำรอง</h3>
                        </div>
                    </div>
                    <div class="p-6">
                        <div class="mb-4">
                            <label class="flex items-center justify-between">
                                <span class="flex items-center gap-2 text-sm font-bold text-tr-ink">
                                    <svg class="w-5 h-5 text-tr-warning" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                    </svg>
                                    เปิดใช้ข้อความสำรอง
                                </span>
                                <input type="checkbox" name="enable_fallback" value="1"
                                       {{ old('enable_fallback', true) ? 'checked' : '' }} x-model="enableFallback"
                                       class="w-5 h-5 text-tr-warning border-tr-field rounded focus:ring-tr-gold-line focus:ring-2 bg-tr-sunken">
                            </label>
                        </div>
                        <div x-show="enableFallback">
                            <label class="flex items-center gap-2 text-sm font-bold text-tr-ink mb-2">
                                ข้อความเมื่อ AI ไม่สามารถตอบได้
                            </label>
                            <textarea name="fallback_message" rows="4"
                                      placeholder="ขออภัยค่ะ ขณะนี้ระบบไม่สามารถตอบคำถามได้ กรุณาติดต่อเจ้าหน้าที่..."
                                      class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 tr-card">{{ old('fallback_message', 'ขออภัยค่ะ ขณะนี้ฉันไม่สามารถตอบคำถามนี้ได้ กรุณาลองใหม่อีกครั้งหรือติดต่อเจ้าหน้าที่ค่ะ') }}</textarea>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Sidebar (Right - 1 column) -->
            <div class="lg:col-span-1 space-y-6">

                <!-- สถานะ -->
                <div class="overflow-hidden sticky top-6 tr-card" hover:scale-105 transition-transform>
                    <div class="from-[#00B900] to-[#00E600] px-6 py-5">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 flex items-center justify-center tr-card">
                                <svg class="w-6 h-6 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <h3 class="text-xl font-bold text-tr-ink">สถานะ</h3>
                        </div>
                    </div>
                    <div class="p-6">
                        <div class="flex items-center justify-between mb-6">
                            <div>
                                <h4 class="text-base font-bold text-tr-ink">เปิดใช้งาน</h4>
                                <p class="text-sm text-tr-muted mt-1">ใช้การตั้งค่านี้</p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="is_active" value="1" class="sr-only peer"
                                       {{ old('is_active', false) ? 'checked' : '' }} x-model="isActive">
                                <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-7 peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:from-[#00B900] peer-checked:to-[#00E600] border border-tr-border bg-tr-border"></div>
                            </label>
                        </div>

                        <div class="p-4 rounded-xl border-2 border-tr-warning bg-tr-warning-soft">
                            <div class="flex items-start gap-2">
                                <svg class="w-5 h-5 text-tr-warning mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                </svg>
                                <p class="text-sm text-tr-warning">
                                    สามารถเปิดใช้งานได้เพียง 1 การตั้งค่าเท่านั้น
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Chat Preview -->
                <div class="overflow-hidden tr-card">
                    <div class="from-[#00B900] to-[#00E600] px-6 py-5">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 flex items-center justify-center tr-card">
                                <svg class="w-6 h-6 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                            </div>
                            <h3 class="text-xl font-bold text-tr-ink">ตัวอย่างแชท</h3>
                        </div>
                    </div>
                    <div class="h-96 p-4 overflow-y-auto bg-tr-sunken">
                        <div class="space-y-3">
                            <template x-for="(msg, index) in previewMessages" :key="index">
                                <div :class="msg.type === 'user' ? 'flex justify-end' : 'flex justify-start'">
                                    <div :class="msg.type === 'user' ? 'bg-[#00B900] text-tr-ink' : 'text-tr-ink tr-card' border border-white/20 dark:border-white/10"
                                         class="max-w-[80%] rounded-xl px-4 py-3">
                                        <div class="flex items-start gap-2">
                                            <div x-show="msg.type === 'bot'" class="w-6 h-6 rounded-full bg-[#00B900] flex items-center justify-center flex-shrink-0">
                                                <svg class="w-4 h-4 text-tr-ink" fill="currentColor" viewBox="0 0 20 20">
                                                    <path d="M2 5a2 2 0 012-2h7a2 2 0 012 2v4a2 2 0 01-2 2H9l-3 3v-3H4a2 2 0 01-2-2V5z"/>
                                                    <path d="M15 7v2a4 4 0 01-4 4H9.828l-1.766 1.767c.28.149.599.233.938.233h2l3 3v-3h2a2 2 0 002-2V9a2 2 0 00-2-2h-1z"/>
                                                </svg>
                                            </div>
                                            <div class="flex-1">
                                                <p class="text-sm" x-text="msg.text"></p>
                                                <p class="text-xs opacity-70 mt-1" x-text="msg.time"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                    <div class="p-4 border-t tr-card">
                        <div class="flex gap-2">
                            <input type="text" x-model="testMessage" placeholder="พิมพ์ข้อความ..."
                                   @keyup.enter="addPreviewMessage('user', testMessage); testMessage = ''"
                                   class="flex-1 px-4 py-2 border-2 border-tr-field text-tr-ink rounded-full focus:ring-2 focus:ring-[#00B900] focus:border-[#00B900] tr-card">
                            <button type="button" @click="addPreviewMessage('user', testMessage); testMessage = ''"
                                    class="w-10 h-10 from-[#00B900] to-[#00E600] text-tr-ink rounded-full flex items-center justify-center transition-all duration-300">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- คู่มือการใช้งาน -->
                <div class="rounded-xl border-2 border-tr-success p-6 bg-tr-success-soft">
                    <div class="flex items-center gap-3 mb-4">
                        <div class="w-10 h-10 rounded-xl bg-[#00B900] flex items-center justify-center">
                            <svg class="w-6 h-6 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </div>
                        <h3 class="font-bold text-tr-ink">คู่มือการตั้งค่า</h3>
                    </div>

                    <div class="space-y-3 text-sm text-tr-ink">
                        <div class="flex items-start gap-2">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full bg-[#00B900] text-tr-ink text-xs flex items-center justify-center font-bold">1</span>
                            <p>เลือก AI Provider ที่เหมาะสม</p>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full bg-[#00B900] text-tr-ink text-xs flex items-center justify-center font-bold">2</span>
                            <p>รับ API Key จาก Dashboard ของ Provider</p>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full bg-[#00B900] text-tr-ink text-xs flex items-center justify-center font-bold">3</span>
                            <p>ปรับ Temperature และ Max Tokens</p>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full bg-[#00B900] text-tr-ink text-xs flex items-center justify-center font-bold">4</span>
                            <p>เขียน System Prompt ที่ชัดเจน</p>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full bg-[#00B900] text-tr-ink text-xs flex items-center justify-center font-bold">5</span>
                            <p>ทดสอบก่อนเปิดใช้งานจริง</p>
                        </div>
                    </div>
                </div>

                <!-- วิธีขอ API Key แบบละเอียด -->
                <div class="overflow-hidden tr-card" x-data="{ openTab: '' }">
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                            </svg>
                            วิธีขอ API Key
                        </h3>
                    </div>
                    <div class="p-4 space-y-2">
                        <!-- OpenAI -->
                        <div class="border border-tr-border rounded-xl overflow-hidden">
                            <button @click="openTab = openTab === 'openai' ? '' : 'openai'"
                                    class="w-full px-4 py-3 flex items-center justify-between hover:bg-tr-sunken transition-colors bg-tr-sunken">
                                <span class="flex items-center gap-2 font-medium text-tr-ink">
                                    <span class="w-2 h-2 rounded-full bg-tr-success-fill"></span>
                                    OpenAI (ChatGPT)
                                </span>
                                <svg class="w-5 h-5 text-tr-muted transition-transform" :class="openTab === 'openai' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                            <div x-show="openTab === 'openai'" x-collapse class="px-4 py-3 text-sm space-y-2 bg-tr-surface">
                                <p class="text-tr-muted">1. ไปที่ <a href="https://platform.openai.com/api-keys" target="_blank" class="text-tr-info hover:underline">platform.openai.com/api-keys</a></p>
                                <p class="text-tr-muted">2. ล็อกอินหรือสมัครบัญชี</p>
                                <p class="text-tr-muted">3. กด "Create new secret key"</p>
                                <p class="text-tr-muted">4. คัดลอก API Key (รูปแบบ: sk-...)</p>
                                <p class="text-xs text-tr-warning mt-2">* Key จะแสดงครั้งเดียว อย่าลืมคัดลอก!</p>
                            </div>
                        </div>

                        <!-- Anthropic -->
                        <div class="border border-tr-border rounded-xl overflow-hidden">
                            <button @click="openTab = openTab === 'anthropic' ? '' : 'anthropic'"
                                    class="w-full px-4 py-3 flex items-center justify-between hover:bg-tr-sunken transition-colors bg-tr-sunken">
                                <span class="flex items-center gap-2 font-medium text-tr-ink">
                                    <span class="w-2 h-2 rounded-full bg-tr-warning-fill"></span>
                                    Anthropic (Claude)
                                </span>
                                <svg class="w-5 h-5 text-tr-muted transition-transform" :class="openTab === 'anthropic' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                            <div x-show="openTab === 'anthropic'" x-collapse class="px-4 py-3 text-sm space-y-2 bg-tr-surface">
                                <p class="text-tr-muted">1. ไปที่ <a href="https://console.anthropic.com/" target="_blank" class="text-tr-info hover:underline">console.anthropic.com</a></p>
                                <p class="text-tr-muted">2. ล็อกอินหรือสมัครบัญชี</p>
                                <p class="text-tr-muted">3. ไปที่ API Keys แล้วกด "Create Key"</p>
                                <p class="text-tr-muted">4. คัดลอก API Key (รูปแบบ: sk-ant-...)</p>
                            </div>
                        </div>

                        <!-- Gemini -->
                        <div class="border border-tr-border rounded-xl overflow-hidden">
                            <button @click="openTab = openTab === 'gemini' ? '' : 'gemini'"
                                    class="w-full px-4 py-3 flex items-center justify-between hover:bg-tr-sunken transition-colors bg-tr-sunken">
                                <span class="flex items-center gap-2 font-medium text-tr-ink">
                                    <span class="w-2 h-2 rounded-full bg-tr-info-fill"></span>
                                    Google Gemini
                                </span>
                                <svg class="w-5 h-5 text-tr-muted transition-transform" :class="openTab === 'gemini' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                            <div x-show="openTab === 'gemini'" x-collapse class="px-4 py-3 text-sm space-y-2 bg-tr-surface">
                                <p class="text-tr-muted">1. ไปที่ <a href="https://aistudio.google.com/app/apikey" target="_blank" class="text-tr-info hover:underline">aistudio.google.com/app/apikey</a></p>
                                <p class="text-tr-muted">2. ล็อกอินด้วย Google Account</p>
                                <p class="text-tr-muted">3. กด "Create API Key"</p>
                                <p class="text-tr-muted">4. คัดลอก API Key (รูปแบบ: AIza...)</p>
                                <p class="text-xs text-tr-success mt-2">* มี Free tier ให้ใช้งาน!</p>
                            </div>
                        </div>

                        <!-- DeepSeek -->
                        <div class="border border-tr-border rounded-xl overflow-hidden">
                            <button @click="openTab = openTab === 'deepseek' ? '' : 'deepseek'"
                                    class="w-full px-4 py-3 flex items-center justify-between hover:bg-tr-sunken transition-colors bg-tr-sunken">
                                <span class="flex items-center gap-2 font-medium text-tr-ink">
                                    <span class="w-2 h-2 rounded-full bg-tr-navy"></span>
                                    DeepSeek
                                </span>
                                <svg class="w-5 h-5 text-tr-muted transition-transform" :class="openTab === 'deepseek' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                            <div x-show="openTab === 'deepseek'" x-collapse class="px-4 py-3 text-sm space-y-2 bg-tr-surface">
                                <p class="text-tr-muted">1. ไปที่ <a href="https://platform.deepseek.com/" target="_blank" class="text-tr-info hover:underline">platform.deepseek.com</a></p>
                                <p class="text-tr-muted">2. ล็อกอินหรือสมัครบัญชี</p>
                                <p class="text-tr-muted">3. ไปที่ API Keys แล้วกด Create</p>
                                <p class="text-tr-muted">4. คัดลอก API Key (รูปแบบ: sk-...)</p>
                                <p class="text-xs text-tr-success mt-2">* ราคาถูกมาก!</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Provider Links -->
                <div class="p-6 tr-card" hover:scale-105 transition-transform>
                    <h3 class="font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <svg class="w-5 h-5 text-[#00B900]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                        </svg>
                        ลิงก์ผู้ให้บริการ
                    </h3>
                    <div class="space-y-2 text-sm">
                        <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener"
                           class="flex items-center gap-2 p-3 hover:bg-tr-sunken rounded-xl transition-all duration-300 group">
                            <div class="w-8 h-8 rounded-xl flex items-center justify-center transition-transform bg-tr-success-soft">
                                <svg class="w-4 h-4 text-tr-success" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                </svg>
                            </div>
                            <span class="text-tr-ink">OpenAI API Keys</span>
                        </a>
                        <a href="https://platform.deepseek.com/" target="_blank" rel="noopener"
                           class="flex items-center gap-2 p-3 hover:bg-tr-sunken rounded-xl transition-all duration-300 group">
                            <div class="w-8 h-8 rounded-xl flex items-center justify-center transition-transform bg-tr-info-soft">
                                <svg class="w-4 h-4 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                </svg>
                            </div>
                            <span class="text-tr-ink">DeepSeek Platform</span>
                        </a>
                        <a href="https://console.anthropic.com/" target="_blank" rel="noopener"
                           class="flex items-center gap-2 p-3 hover:bg-tr-sunken rounded-xl transition-all duration-300 group">
                            <div class="w-8 h-8 rounded-xl flex items-center justify-center transition-transform bg-tr-warning-soft">
                                <svg class="w-4 h-4 text-tr-warning" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                </svg>
                            </div>
                            <span class="text-tr-ink">Anthropic Console</span>
                        </a>
                        <a href="https://makersuite.google.com/app/apikey" target="_blank" rel="noopener"
                           class="flex items-center gap-2 p-3 hover:bg-tr-sunken rounded-xl transition-all duration-300 group">
                            <div class="w-8 h-8 rounded-xl flex items-center justify-center transition-transform bg-tr-raised">
                                <svg class="w-4 h-4 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                </svg>
                            </div>
                            <span class="text-tr-ink">Google AI Studio</span>
                        </a>
                    </div>
                </div>

            </div>
        </div>

        <!-- Submit Button -->
        <div class="mt-8">
            <div class="p-6 tr-card" hover:scale-105 transition-transform>
                <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                    <a href="{{ route('admin.line-bot.ai.index') }}"
                       class="text-tr-muted hover:text-tr-ink transition-colors flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                        </svg>
                        กลับไปหน้ารายการ
                    </a>
                    <button type="submit"
                            class="px-8 py-4 from-[#00B900] to-[#00E600] text-tr-ink rounded-xl transition-all duration-300 transform font-bold text-lg flex items-center gap-3">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        สร้างการตั้งค่า LINE Bot AI
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<style>
[x-cloak] { display: none !important; }

/* Custom scrollbar for chat preview */
.overflow-y-auto::-webkit-scrollbar {
    width: 6px;
}

.overflow-y-auto::-webkit-scrollbar-track {
    @apply bg-gray-100/50 dark:bg-gray-800/50 dark:bg-slate-800 rounded-full;
}

.overflow-y-auto::-webkit-scrollbar-thumb {
    @apply bg-gray-300 dark:bg-slate-600 rounded-full hover:bg-gray-400 dark:hover:bg-slate-500;
}
</style>
@endsection
