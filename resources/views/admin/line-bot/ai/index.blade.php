@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าแชทบอท AI - LINE Official Account')

@section('content')
@php($providerIcon = ['openai' => 'fa-brain', 'deepseek' => 'fa-magnifying-glass', 'anthropic' => 'fa-robot', 'gemini' => 'fa-gem'])
<div class="space-y-4 md:space-y-5" x-data="lineAiTest()">
    <x-royal.page-header title="แชทบอท AI" icon="fa-robot" sub="ตั้งค่า AI ตอบลูกค้าอัตโนมัติบน LINE">
        <a href="{{ route('admin.line-bot.ai.analytics') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> สถิติ</a>
        <a href="{{ route('admin.line-bot.ai.conversations') }}" class="tr-btn"><i class="fas fa-comments" aria-hidden="true"></i> บทสนทนา</a>
        <a href="{{ route('admin.line-bot.ai.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม AI ใหม่</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="การตั้งค่า AI ทั้งหมด" :value="number_format($aiSettings->count())" icon="fa-robot" />
        <x-royal.kpi label="AI ที่เปิดใช้งาน" :value="number_format($aiSettings->where('is_active', true)->count())" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ฐานความรู้" :value="number_format($aiSettings->sum(fn ($s) => $s->knowledgeBases->count()))" icon="fa-book" tone="info" />
        <x-royal.kpi label="บทสนทนาวันนี้" :value="number_format($todayConversations)" icon="fa-comments" tone="warning" />
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 md:gap-5">
        @forelse($aiSettings as $setting)
            <x-royal.card :title="$setting->name" :icon="$providerIcon[$setting->provider] ?? 'fa-gear'" :hint="strtoupper($setting->provider)">
                <x-slot:actions>
                    @if($setting->is_active)<x-royal.status value="active" label="เปิดใช้งาน" />@else<x-royal.status value="inactive" />@endif
                </x-slot:actions>
                <dl class="tr-dl">
                    <div><dt><i class="fas fa-microchip" aria-hidden="true"></i> โมเดล</dt><dd class="tr-code break-all">{{ $setting->model }}</dd></div>
                    <div><dt><i class="fas fa-temperature-half" aria-hidden="true"></i> Temperature</dt><dd class="tr-num">{{ $setting->temperature }}</dd></div>
                    <div><dt><i class="fas fa-ruler" aria-hidden="true"></i> Token สูงสุด</dt><dd class="tr-num">{{ number_format($setting->max_tokens) }}</dd></div>
                    <div><dt><i class="fas fa-book" aria-hidden="true"></i> ฐานความรู้</dt><dd class="tr-num">{{ $setting->knowledgeBases->count() }}</dd></div>
                    <div><dt><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> จำข้อความ</dt><dd class="tr-num">{{ $setting->conversation_memory_limit ?? 10 }}</dd></div>
                    <div><dt><i class="fas fa-key" aria-hidden="true"></i> API Key</dt><dd class="tr-code break-all">{{ $setting->getMaskedApiKey() }}</dd></div>
                </dl>
                <div class="flex flex-wrap gap-2 mt-4">
                    <a href="{{ route('admin.line-bot.ai.knowledge.index', $setting->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-book" aria-hidden="true"></i> ฐานความรู้</a>
                    <button type="button" class="tr-btn tr-btn-sm" @click="open({{ $setting->id }})"><i class="fas fa-vial" aria-hidden="true"></i> ทดสอบ</button>
                    <a href="{{ route('admin.line-recruitment.settings') }}" class="tr-btn tr-btn-sm"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าระบบรับสมัคร</a>
                    <form method="POST" action="{{ route('admin.line-bot.ai.destroy', $setting->id) }}" class="ml-auto"
                          data-confirm="ลบการตั้งค่า AI “{{ $setting->name }}” ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                    </form>
                </div>
            </x-royal.card>
        @empty
            <x-royal.card class="md:col-span-2 xl:col-span-3">
                <x-royal.empty icon="fa-robot" title="ยังไม่มีการตั้งค่า AI" text="เริ่มจากสร้างการตั้งค่า AI ตัวแรก">
                    <a href="{{ route('admin.line-bot.ai.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างการตั้งค่า AI</a>
                </x-royal.empty>
            </x-royal.card>
        @endforelse
    </div>

    {{-- ทดสอบการเชื่อมต่อ (เรียกผู้ให้บริการ AI จริง) --}}
    <div class="tr-modal" x-show="aiId" x-cloak x-transition.opacity @click.self="aiId = null" @keydown.escape.window="aiId = null">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="test-title">
            <div class="tr-modal-h"><i class="fas fa-vial" aria-hidden="true"></i><h2 id="test-title">ทดสอบการเชื่อมต่อ AI</h2></div>
            <form @submit.prevent="run()">
                <div class="tr-modal-b space-y-3">
                    <div>
                        <label class="tr-label" for="test-message">ข้อความทดสอบ</label>
                        <textarea id="test-message" rows="3" class="tr-textarea" x-model="message" required></textarea>
                    </div>
                    <div class="tr-alert is-success" x-show="result" x-cloak><i class="fas fa-robot" aria-hidden="true"></i><div class="whitespace-pre-wrap" x-text="result"></div></div>
                    <div class="tr-alert is-danger" x-show="error" x-cloak role="alert"><i class="fas fa-circle-xmark" aria-hidden="true"></i><div x-text="error"></div></div>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" @click="aiId = null">ปิด</button>
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="testing">
                        <i class="fas" :class="testing ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i>
                        <span x-text="testing ? 'กำลังทดสอบ...' : 'เริ่มทดสอบ'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function lineAiTest() {
    const testUrl = @js(route('admin.line-bot.ai.test', 0));
    return {
        aiId: null, message: 'สวัสดีค่ะ ช่วยแนะนำตัวหน่อย', result: '', error: '', testing: false,
        open(id) { this.aiId = id; this.result = ''; this.error = ''; },
        async run() {
            if (this.testing) return;
            this.testing = true; this.result = ''; this.error = '';
            try {
                const res = await fetch(testUrl.replace('/0/', `/${this.aiId}/`), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ message: this.message }),
                });
                // controller คืน message = คำตอบของ AI, error = สาเหตุเมื่อพลาด
                const data = await res.json();
                if (data.success) this.result = data.message;
                else this.error = data.error || data.message || 'ทดสอบไม่สำเร็จ';
            } catch (e) {
                this.error = 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ';
            }
            this.testing = false;
        },
    };
}
</script>
@endpush
