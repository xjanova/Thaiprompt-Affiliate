{{-- หน้าฟอร์มแคมเปญการตลาดดูดวง (create + edit ร่วม) --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<div x-data="campaignForm()">
<x-royal.page-header :title="$pageTitle" icon="fa-bullhorn" sub="ตั้งหัวข้อ + เวลา + เป้าหมาย แล้วให้แม่หมอจันทรา (AI) เขียนข้อความเชิญชวนส่งให้ลูกค้าอัตโนมัติ" :back="route('admin.fortune.marketing.index')" />

<form id="campaignFormEl"
      action="{{ $campaign ? route('admin.fortune.marketing.update', $campaign) : route('admin.fortune.marketing.store') }}"
      method="POST" class="space-y-4 md:space-y-5" data-once>
    @csrf
    @if($campaign) @method('PUT') @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
            <x-royal.section title="ข้อมูลแคมเปญ" icon="fa-clipboard-list">
                <div class="space-y-4">
                    <div>
                        <label class="tr-label" for="mk-name">ชื่อแคมเปญ <span class="req">*</span></label>
                        <input type="text" id="mk-name" name="name" required maxlength="255" value="{{ old('name', $campaign?->name) }}" placeholder="เช่น โปรโมชั่นดูดวงปีใหม่" class="tr-input">
                        @error('name')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="mk-topic">หัวข้อ/เรื่อง (สำหรับ AI สร้างข้อความ)</label>
                        <input type="text" id="mk-topic" name="topic" maxlength="255" x-model="topic" value="{{ old('topic', $campaign?->topic) }}" placeholder="เช่น ดวงราศีประจำเดือน, วันวาเลนไทน์, ตรุษจีน" class="tr-input">
                        @error('topic')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="mk-desc">คำอธิบาย (แอดมินเห็น ไม่ได้ส่งให้ผู้ใช้)</label>
                        <textarea id="mk-desc" name="description" rows="2" maxlength="1000" placeholder="คำอธิบายเพิ่มเติม" class="tr-textarea">{{ old('description', $campaign?->description) }}</textarea>
                        @error('description')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="ข้อความที่จะส่ง" icon="fa-comment-dots">
                <div class="space-y-4">
                    <label class="tr-check-row">
                        <input type="checkbox" name="use_ai_generate" value="1" x-model="useAI" class="tr-check" @checked(session()->hasOldInput() ? old('use_ai_generate') : ($campaign?->use_ai_generate ?? true))>
                        ให้ AI สร้างข้อความอัตโนมัติ (จันทราจะเขียนให้)
                    </label>

                    <div x-show="useAI" x-cloak class="space-y-4">
                        <div>
                            <label class="tr-label" for="mk-ai-prompt">Prompt สำหรับ AI (ไม่ใส่ = ใช้ค่าเริ่มต้น)</label>
                            <textarea id="mk-ai-prompt" name="ai_prompt" rows="4" maxlength="2000" class="tr-textarea" placeholder="ปล่อยว่าง = AI จะใช้หัวข้อด้านบนสร้างข้อความการตลาดแบบแม่หมอจันทราอัตโนมัติ&#10;&#10;หรือใส่ prompt เองเพื่อกำหนดรูปแบบข้อความที่ต้องการ...">{{ old('ai_prompt', $campaign?->ai_prompt) }}</textarea>
                            @error('ai_prompt')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                        </div>
                        <button type="button" @click="previewAI()" :disabled="generating" class="tr-btn">
                            <i class="fas" :class="generating ? 'fa-spinner fa-spin' : 'fa-wand-magic-sparkles'" aria-hidden="true"></i>
                            <span x-text="generating ? 'AI กำลังสร้าง...' : 'ทดสอบ AI สร้างข้อความ'">ทดสอบ AI สร้างข้อความ</span>
                        </button>
                        <div x-show="aiPreview" x-cloak class="rounded-lg border border-tr-border p-3">
                            <span class="tr-hint">ตัวอย่างจาก AI</span>
                            <p class="break-words" style="white-space:pre-wrap;" x-text="aiPreview"></p>
                        </div>
                        @if($campaign?->ai_generated_message)
                            <div class="rounded-lg border border-tr-gold-line p-3">
                                <span class="tr-hint">ข้อความ AI ที่สร้างไว้</span>
                                <p class="break-words" style="white-space:pre-wrap;">{{ $campaign->ai_generated_message }}</p>
                            </div>
                        @endif
                    </div>

                    <div x-show="!useAI" x-cloak>
                        <label class="tr-label" for="mk-message">ข้อความที่ต้องการส่ง <span class="req">*</span></label>
                        <textarea id="mk-message" name="message_template" rows="6" maxlength="2000" class="tr-textarea" placeholder="พิมพ์ข้อความที่ต้องการส่งถึงผู้ใช้...">{{ old('message_template', $campaign?->message_template) }}</textarea>
                        @error('message_template')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-royal.section>
        </div>

        <div class="space-y-4 md:space-y-5 min-w-0">
            <x-royal.section title="เป้าหมาย" icon="fa-bullseye">
                <div class="space-y-4">
                    <div>
                        <label class="tr-label" for="mk-audience">กลุ่มเป้าหมาย</label>
                        <select id="mk-audience" name="target_audience" class="tr-select">
                            @foreach(['all' => 'ทุกคนที่เคยดูดวง', 'paid' => 'ลูกค้าจ่ายเงิน', 'recent' => 'ดูดวงภายใน 7 วัน', 'new' => 'ผู้ใช้ใหม่ (ดู 1 ครั้ง)'] as $v => $label)
                                <option value="{{ $v }}" @selected(old('target_audience', $campaign?->target_audience) === $v)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('target_audience')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="mk-platform">Platform</label>
                        {{-- (2026-09-13) ตัวส่งแคมเปญเรียก FortuneChannelManager::getPlatform() ซึ่งรู้จัก telegram แล้ว --}}
                        <select id="mk-platform" name="target_platform" class="tr-select">
                            @foreach(['all' => 'ทุก Platform', 'facebook' => 'Facebook', 'line' => 'LINE', 'telegram' => 'Telegram'] as $v => $label)
                                <option value="{{ $v }}" @selected(old('target_platform', $campaign?->target_platform) === $v)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('target_platform')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="mk-limit">จำนวนสูงสุดที่ส่ง</label>
                        <input type="number" id="mk-limit" name="target_limit" min="1" max="10000" value="{{ old('target_limit', $campaign?->target_limit) }}" placeholder="ไม่จำกัด" class="tr-input">
                        <p class="tr-help">ปล่อยว่าง = ส่งทุกคนในกลุ่ม</p>
                        @error('target_limit')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="ตั้งเวลาส่ง" icon="fa-clock">
                <div class="space-y-4">
                    <div>
                        <label class="tr-label" for="mk-type">ประเภท</label>
                        <select id="mk-type" name="schedule_type" x-model="scheduleType" class="tr-select">
                            @foreach(['once' => 'ส่งครั้งเดียว', 'daily' => 'ส่งทุกวัน (AI สร้างใหม่ทุกวัน)', 'weekly' => 'ส่งทุกสัปดาห์ (AI สร้างใหม่ทุกสัปดาห์)'] as $v => $label)
                                <option value="{{ $v }}" @selected(old('schedule_type', $campaign?->schedule_type) === $v)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('schedule_type')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="mk-at" x-text="scheduleType === 'once' ? 'วัน-เวลาที่ส่ง' : 'เริ่มส่งตั้งแต่'">วัน-เวลาที่ส่ง</label>
                        <input type="datetime-local" id="mk-at" name="scheduled_at" value="{{ old('scheduled_at', $campaign?->scheduled_at?->format('Y-m-d\TH:i')) }}" class="tr-input">
                        @error('scheduled_at')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                    <p class="tr-hint" x-show="scheduleType === 'daily'" x-cloak>จะส่งทุกวันตามเวลาที่ตั้ง และ AI จะสร้างข้อความใหม่ทุกครั้ง (อ้างอิงดวงประจำวัน)</p>
                    <p class="tr-hint" x-show="scheduleType === 'weekly'" x-cloak>จะส่งทุกสัปดาห์ตามเวลาที่ตั้ง และ AI จะสร้างข้อความใหม่ทุกครั้ง</p>
                </div>
            </x-royal.section>
        </div>
    </div>

    <x-royal.savebar>
        <a href="{{ route('admin.fortune.marketing.index') }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $campaign ? 'อัปเดตแคมเปญ' : 'สร้างแคมเปญ' }}</button>
    </x-royal.savebar>
</form>
</div>
@endsection

@push('scripts')
<script>
    // ===== Alpine component: ฟอร์มแคมเปญการตลาด (create + edit) =====
    // จัดการ toggle AI + สลับโหมดตั้งเวลา + พรีวิว AI ผ่าน AJAX (endpoint/payload เดิม 100%)
    function campaignForm() {
        return {
            // ค่าเริ่มต้นอ้างอิง old() เพื่อให้ state ตรงหลัง validation fail
            useAI: {{ old('use_ai_generate', $campaign?->use_ai_generate ?? true) ? 'true' : 'false' }},
            topic: @js(old('topic', $campaign?->topic ?? '')),
            scheduleType: @js(old('schedule_type', $campaign?->schedule_type ?? 'once')),
            aiPreview: '',
            generating: false,

            // เรียก AI สร้างตัวอย่างข้อความ (AJAX POST ไป endpoint preview เดิม)
            async previewAI() {
                if (this.generating) return;
                this.generating = true;
                this.aiPreview = '';

                try {
                    const response = await fetch(@js(route('admin.fortune.marketing.preview')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || @js(csrf_token()),
                        },
                        body: JSON.stringify({
                            topic: this.topic || 'ดูดวงฟรี',
                            ai_prompt: document.querySelector('[name="ai_prompt"]')?.value || '',
                        })
                    });

                    const data = await response.json();
                    if (data.success) {
                        this.aiPreview = data.message;
                    } else {
                        this.aiPreview = 'ไม่สำเร็จ: ' + (data.error || 'เกิดข้อผิดพลาด');
                        this.$dispatch('notify', { type: 'error', message: data.error || 'AI สร้างข้อความไม่สำเร็จ' });
                    }
                } catch (e) {
                    this.aiPreview = 'ไม่สามารถเชื่อมต่อ AI ได้: ' + e.message;
                    this.$dispatch('notify', { type: 'error', message: 'เชื่อมต่อ AI ไม่ได้: ' + e.message });
                } finally {
                    this.generating = false;
                }
            }
        }
    }
</script>
@endpush
