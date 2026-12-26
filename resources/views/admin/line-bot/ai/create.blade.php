@extends('layouts.admin-royal')

@section('title', 'สร้างการตั้งค่า LINE Bot AI')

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
<div class="space-y-4 md:space-y-5" x-data="{
    provider: @js(old('provider', 'openai')),
    model: @js(old('model', $lineBotDefaults[old('provider', 'openai')] ?? $lineBotDefaults['openai'])),
    enableFallback: {{ old('enable_fallback', true) ? 'true' : 'false' }},
    temperature: @js(old('temperature', 0.7)),
    models: @js($lineBotModels),
    defaults: @js($lineBotDefaults),
    get modelOptions() { return this.models[this.provider] || []; },
    updateModel() { this.model = this.defaults[this.provider] || ''; }
}">
    <x-royal.page-header title="สร้าง LINE Bot AI" icon="fa-robot" sub="ตั้งค่า AI ตอบข้อความอัตโนมัติบน LINE" :back="route('admin.line-bot.ai.index')" />

    <form method="POST" action="{{ route('admin.line-bot.ai.store') }}" class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
        @csrf

        <div class="xl:col-span-2 space-y-4 md:space-y-5">
            <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="tr-label" for="ai-name">ชื่อการตั้งค่า <span class="req">*</span></label>
                        <input id="ai-name" type="text" name="name" value="{{ old('name') }}" required maxlength="255" placeholder="เช่น AI ตอบคำถามทั่วไป" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="ai-provider">ผู้ให้บริการ AI <span class="req">*</span></label>
                        <select id="ai-provider" name="provider" x-model="provider" @change="updateModel()" required class="tr-select">
                            <option value="openai">OpenAI (GPT)</option>
                            <option value="deepseek">DeepSeek</option>
                            <option value="anthropic">Anthropic (Claude)</option>
                            <option value="gemini">Google Gemini</option>
                            <option value="custom">กำหนดเอง</option>
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="ai-model">โมเดล AI <span class="req">*</span></label>
                        <select id="ai-model" x-show="provider !== 'custom'" x-model="model" class="tr-select">
                            <template x-for="option in modelOptions" :key="option">
                                <option :value="option" x-text="option" :selected="option === model"></option>
                            </template>
                        </select>
                        <input type="text" x-show="provider === 'custom'" x-cloak x-model="model" placeholder="ชื่อโมเดลของคุณ" class="tr-input" aria-label="ชื่อโมเดล">
                        <input type="hidden" name="model" :value="model">
                    </div>
                    <div class="md:col-span-2">
                        <label class="tr-label" for="ai-key"><i class="fas fa-key text-tr-gold-ink" aria-hidden="true"></i> API Key <span class="req">*</span></label>
                        <input id="ai-key" type="password" name="api_key" required placeholder="sk-..." class="tr-input tr-code" autocomplete="new-password">
                    </div>
                    <div class="md:col-span-2" x-show="provider === 'custom'" x-cloak>
                        <label class="tr-label" for="ai-endpoint">API Endpoint URL</label>
                        <input id="ai-endpoint" type="url" name="api_endpoint" value="{{ old('api_endpoint') }}" placeholder="https://api.example.com/v1/chat/completions" class="tr-input">
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="พารามิเตอร์ AI" icon="fa-sliders">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="tr-label" for="ai-temp">ความสร้างสรรค์ (Temperature): <b class="tr-num" x-text="temperature"></b></label>
                        <input id="ai-temp" type="range" name="temperature" min="0" max="2" step="0.1" x-model="temperature" value="{{ old('temperature', 0.7) }}" class="w-full accent-tr-primary">
                        <div class="flex justify-between tr-hint"><span>เน้นแม่นยำ</span><span>สมดุล</span><span>สร้างสรรค์</span></div>
                    </div>
                    <div>
                        <label class="tr-label" for="ai-tokens">จำนวน Token สูงสุด</label>
                        <input id="ai-tokens" type="number" name="max_tokens" value="{{ old('max_tokens', 1000) }}" min="100" max="4000" step="100" class="tr-input">
                        <p class="tr-help">ความยาวสูงสุดของคำตอบ (100–4000)</p>
                    </div>
                    <div>
                        <label class="tr-label" for="ai-memory">จำนวนข้อความที่จำได้</label>
                        <input id="ai-memory" type="number" name="conversation_memory_limit" value="{{ old('conversation_memory_limit', 10) }}" min="1" max="50" class="tr-input">
                        <p class="tr-help">จำนวนข้อความที่ AI จำได้ในบทสนทนา</p>
                    </div>
                    <label class="tr-option md:col-span-2">
                        {{-- ส่ง 0 เมื่อไม่ติ๊ก ไม่งั้นฐานข้อมูลใช้ค่าเริ่มต้น (เปิด) --}}
                        <input type="hidden" name="enable_conversation_history" value="0">
                        <input type="checkbox" class="tr-switch" name="enable_conversation_history" value="1" @checked(old('enable_conversation_history', true))>
                        <span><b>จดจำบทสนทนา</b><span class="block tr-hint">ให้ AI จำข้อความก่อนหน้า</span></span>
                    </label>
                </div>
            </x-royal.card>

            <x-royal.card title="คำสั่ง System Prompt" icon="fa-wand-magic-sparkles">
                <label class="tr-label" for="ai-prompt">บุคลิกและหน้าที่ของ AI</label>
                <textarea id="ai-prompt" name="system_prompt" rows="8" class="tr-textarea" placeholder="คุณคือผู้ช่วยที่เป็นมิตรสำหรับระบบแอฟฟิลิเอต...">{{ old('system_prompt', 'คุณคือผู้ช่วยที่เป็นมิตรและมีประโยชน์ คุณช่วยเหลือผู้ใช้เกี่ยวกับคำถามเกี่ยวกับบริการของเรา') }}</textarea>
                <p class="tr-help">ระบุบทบาทและความเชี่ยวชาญให้ชัด · กำหนดน้ำเสียง · ใส่ข้อมูลธุรกิจและบริการ</p>
            </x-royal.card>

            <x-royal.card title="ข้อความสำรอง" icon="fa-life-ring">
                <label class="flex items-center gap-3 mb-3">
                    <input type="hidden" name="enable_fallback" value="0">
                    <input type="checkbox" class="tr-switch" name="enable_fallback" value="1" x-model="enableFallback" @checked(old('enable_fallback', true))>
                    เปิดใช้ข้อความสำรอง
                </label>
                <div x-show="enableFallback">
                    <label class="tr-label" for="ai-fallback">ข้อความเมื่อ AI ตอบไม่ได้</label>
                    <textarea id="ai-fallback" name="fallback_message" rows="3" class="tr-textarea">{{ old('fallback_message', 'ขออภัยค่ะ ขณะนี้ฉันไม่สามารถตอบคำถามนี้ได้ กรุณาลองใหม่อีกครั้งหรือติดต่อเจ้าหน้าที่ค่ะ') }}</textarea>
                </div>
            </x-royal.card>
        </div>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="สถานะ" icon="fa-toggle-on">
                <label class="flex items-center gap-3">
                    <input type="checkbox" class="tr-switch" name="is_active" value="1" @checked(old('is_active'))>
                    เปิดใช้การตั้งค่านี้
                </label>
                <div class="tr-alert is-warning mt-3"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>เปิดใช้งานได้เพียง 1 การตั้งค่าเท่านั้น</div></div>
                <div class="grid gap-2 mt-4">
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> สร้างการตั้งค่า LINE Bot AI</button>
                    <a href="{{ route('admin.line-bot.ai.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
                </div>
            </x-royal.card>

            <x-royal.card title="วิธีขอ API Key" icon="fa-key">
                <dl class="tr-dl">
                    @foreach([
                        ['OpenAI', 'https://platform.openai.com/api-keys', 'Create new secret key · sk-...'],
                        ['Anthropic', 'https://console.anthropic.com/', 'API Keys → Create Key · sk-ant-...'],
                        ['Google Gemini', 'https://aistudio.google.com/app/apikey', 'Create API Key · AIza... (มี Free tier)'],
                        ['DeepSeek', 'https://platform.deepseek.com/', 'API Keys → Create · sk-...'],
                    ] as [$label, $url, $how])
                        <div><dt><a href="{{ $url }}" target="_blank" rel="noopener" class="tr-link">{{ $label }} <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a></dt><dd class="tr-hint">{{ $how }}</dd></div>
                    @endforeach
                </dl>
                <p class="tr-help mb-0">คัดลอก Key ทันทีหลังสร้าง บางผู้ให้บริการแสดงครั้งเดียว</p>
            </x-royal.card>
        </div>
    </form>
</div>
@endsection
