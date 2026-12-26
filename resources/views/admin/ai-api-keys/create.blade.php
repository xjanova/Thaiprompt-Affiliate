@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<div x-data="createApiKey()">

    <x-royal.page-header :title="$pageTitle" icon="fa-key" sub="เพิ่มคีย์ของผู้ให้บริการ AI เข้าระบบ" :back="route('admin.ai-api-keys.index')" />

    <form @submit.prevent="submitForm()">
        <section class="tr-card">
            <x-royal.section title="ข้อมูลคีย์" icon="fa-key" hint="API Key ถูกเข้ารหัสก่อนบันทึก">
                <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">
                    ชื่อ Key <span class="text-tr-danger">*</span>
                </label>
                <input type="text" x-model="form.name" required
                       placeholder="เช่น Grok Key #1, Production Key"
                       class="tr-input w-full">
            </div>
            <div>
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">
                    Provider <span class="text-tr-danger">*</span>
                </label>
                <select x-model="form.provider" @change="onProviderChange()" required class="tr-select w-full">
                    <option value="">-- เลือก Provider --</option>
                    @foreach($providers as $key => $name)
                    <option value="{{ $key }}" {{ $provider === $key ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="form.provider && availableModels.length > 0" x-cloak>
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">
                    Model <span class="text-tr-muted font-normal text-xs">(ค่า default ของ provider จะใช้ตัวแรก)</span>
                </label>
                <select x-model="form.model" class="tr-select w-full">
                    <option value="">-- ใช้ค่า default ของ provider --</option>
                    <template x-for="m in availableModels" :key="m">
                        <option :value="m" x-text="(modelLabels[form.provider] || {})[m] || m"></option>
                    </template>
                </select>
                <p class="text-tr-muted mt-1.5 text-xs">
                    เลือก model ที่จะใช้กับ key นี้ — ถ้าไม่เลือก จะใช้ตัวแรก:
                    <span class="font-mono text-tr-ink" x-text="availableModels[0] || '—'"></span>
                </p>
            </div>
            <div x-show="form.provider" x-cloak>
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">
                    Custom Base URL
                    <span class="text-tr-muted font-normal text-xs">(เลือกใช้ — ปล่อยว่างเพื่อใช้ default)</span>
                </label>
                {{-- ช่องนี้อยู่ติดก่อนช่อง API Key เบราว์เซอร์จึงเดาว่าเป็นช่องอีเมล — readonly จนกว่าจะคลิก กันเติมอัตโนมัติตอนเปิดหน้า --}}
                <input type="url" x-model="form.base_url"
                       autocomplete="off" data-lpignore="true" data-1p-ignore
                       readonly @focus="$el.readOnly = false"
                       :placeholder="defaultBaseUrl || 'https://api.example.com/v1'"
                       class="tr-input w-full font-mono text-sm">
                <p class="text-tr-muted mt-1.5 text-xs">
                    Default ของ provider:
                    <span class="font-mono text-tr-ink" x-text="defaultBaseUrl || '—'"></span>
                </p>
            </div>
                </div>
            <div>
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">
                    API Key <span class="text-tr-danger">*</span>
                </label>
                <div class="relative">
                    <input :type="showApiKey ? 'text' : 'password'" x-model="form.api_key" required
                           autocomplete="new-password" data-lpignore="true" data-1p-ignore
                           readonly @focus="$el.readOnly = false"
                           placeholder="sk-xxxx... หรือ gsk_xxxx..."
                           class="tr-input w-full pr-10 font-mono text-sm">
                    {{-- ปุ่มตา: แสดง/ซ่อน api key --}}
                    <button class="absolute right-3 top-1/2 -translate-y-1/2 bg-transparent border-0 cursor-pointer text-tr-muted" type="button" @click="showApiKey = !showApiKey"
                            aria-label="แสดง/ซ่อน API Key" title="แสดง/ซ่อน API Key">
                        <i class="fas" :class="showApiKey ? 'fa-eye-slash' : 'fa-eye'"></i>
                    </button>
                </div>
                <p class="text-tr-muted mt-1.5 text-xs">API Key จะถูกเข้ารหัสก่อนบันทึก</p>
            </div>
            </x-royal.section>

            <x-royal.section title="การเลือกใช้" icon="fa-sliders" hint="ลำดับและงานที่คีย์นี้รับ">
            <div>
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">Priority</label>
                <input type="number" x-model="form.priority" min="0" max="100"
                       placeholder="0-100 (สูง = ใช้ก่อน)"
                       class="tr-input w-full">
                <p class="text-tr-muted mt-1.5 text-xs">ค่า priority สูงจะถูกเลือกใช้ก่อนในโหมด Priority และ Failover</p>
            </div>
            <p x-show="form.provider === 'elevenlabs'" x-cloak class="tr-hint m-0">คีย์ ElevenLabs ใช้กับเสียงพากย์เท่านั้น ระบบตั้งวัตถุประสงค์ให้เอง · เลือกโมเดลและเสียงที่ <a href="{{ route('admin.fortune.character-voices.index') }}" class="tr-link">หน้าเสียงตัวละคร</a></p>
            <div x-show="form.provider !== 'elevenlabs'">
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">
                    วัตถุประสงค์ (Purpose)
                </label>
                <select x-model="form.purpose" class="tr-select w-full">
                    {{-- (2026-05-24) ลบ 'any' ออกจาก PURPOSES — บังคับ admin เลือก purpose เจาะจง --}}
                    <option value="">— กรุณาเลือกวัตถุประสงค์ —</option>
                    @foreach(\App\Models\AiApiKey::PURPOSES as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
                {{-- บล็อกอธิบาย Hierarchy การเลือก key --}}
                <div class="border border-tr-border bg-tr-sunken rounded-xl p-3 mt-2">
                    <p class="text-tr-muted m-0 text-xs leading-relaxed">
                        <strong class="text-tr-ink">Hierarchy การเลือก key</strong> (เจาะจง → ทั่วไป):<br>
                        <strong class="text-tr-ink">prediction_celtic</strong> → Celtic 99฿ ก่อน, fallback → prediction<br>
                        <strong class="text-tr-ink">prediction_deep</strong> → Deep 39฿ ก่อน, fallback → prediction<br>
                        <strong class="text-tr-ink">prediction</strong> = legacy — ใช้ทั้ง Deep + Celtic (ถ้าไม่อยากแยก)<br>
                        <strong class="text-tr-ink">free_card</strong> → ทำนายฟรี (boost +1000 — สงวน paid keys)<br>
                        <strong class="text-tr-ink">chat</strong> → แชทสนทนา (FREE) — ไม่กระทบ pool ทำนาย<br>
                        <span class="text-tr-ink"><strong>chat_paid</strong> → แชทพิเศษ (สีฟ้า, paid) — LAST RESORT หลัง free หมด</span><br>
                        <strong class="text-tr-ink">sensitive</strong> = STRICT — Pro Session (Bill / Celtic Premium) ไม่ fallback<br>
                        <strong class="text-tr-ink">tts</strong> = STRICT — เฉพาะสังเคราะห์เสียง<br>
                        <strong class="text-tr-ink">Priority</strong> สูง = เลือกก่อนใน purpose เดียวกัน (100 = สูงสุด)
                    </p>
                </div>
            </div>
            </x-royal.section>

            <x-royal.section title="ขีดจำกัด" icon="fa-gauge-high" hint="เว้นว่าง = ไม่จำกัด">
            <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3.5">
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Daily Token Limit</label>
                    <input type="number" x-model="form.tokens_limit_daily" min="0"
                           placeholder="ว่าง = ไม่จำกัด"
                           class="tr-input w-full">
                </div>
                <div>
                    <label class="block font-bold text-sm mb-1.5 text-tr-ink">Monthly Token Limit</label>
                    <input type="number" x-model="form.tokens_limit_monthly" min="0"
                           placeholder="ว่าง = ไม่จำกัด"
                           class="tr-input w-full">
                </div>
            </div>
            <div>
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">Rate Limit (requests/minute)</label>
                <input type="number" x-model="form.rate_limit_per_minute" min="0"
                       placeholder="ว่าง = ไม่จำกัด"
                       class="tr-input w-full">
            </div>
            </x-royal.section>

            <x-royal.section title="หมายเหตุ" icon="fa-note-sticky">
            <div>
                <label class="block font-bold text-sm mb-1.5 text-tr-ink">หมายเหตุ</label>
                <textarea x-model="form.notes" rows="3"
                          placeholder="หมายเหตุเพิ่มเติม..."
                          class="tr-textarea w-full resize-y"></textarea>
            </div>
            </x-royal.section>
        </section>

        <x-royal.savebar label="บันทึก API Key" :cancel="route('admin.ai-api-keys.index')" />
    </form>
</div>
@endsection

{{-- scripts stack: Alpine createApiKey logic (คง state/method/endpoint/payload เดิม 100%) --}}
@push('scripts')
<script>
function createApiKey() {
    return {
        showApiKey: false,
        submitting: false,
        // (2026-05-01) provider → models map (cascading dropdown)
        modelsByProvider: @json($modelsByProvider),
        modelLabels: @json($modelLabels),
        defaultBaseUrls: @json($defaultBaseUrls),
        availableModels: [],
        defaultBaseUrl: '',
        form: {
            name: '',
            provider: '{{ $provider ?? '' }}',
            model: '',
            base_url: '',
            api_key: '',
            priority: 0,
            purpose: '',
            tokens_limit_daily: '',
            tokens_limit_monthly: '',
            rate_limit_per_minute: '',
            notes: ''
        },

        init() {
            this.onProviderChange();
        },

        onProviderChange() {
            const p = this.form.provider;
            this.availableModels = this.modelsByProvider[p] || [];
            this.defaultBaseUrl = this.defaultBaseUrls[p] || '';
            // ถ้า model ที่เลือกอยู่ ไม่อยู่ใน list ใหม่ → reset
            if (this.form.model && !this.availableModels.includes(this.form.model)) {
                this.form.model = '';
            }
        },

        async submitForm() {
            if (!this.form.name || !this.form.provider || !this.form.api_key) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'กรุณากรอกข้อมูลที่จำเป็น' } }));
                return;
            }
            // ปุ่มบันทึกอยู่ในแถบกลาง จึงกันกดซ้ำตรงนี้
            if (this.submitting) return;

            this.submitting = true;
            try {
                const response = await fetch('{{ route('admin.ai-api-keys.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify(this.form)
                });
                const data = await response.json();

                if (data.success) {
                    // ทดสอบไม่ผ่าน/มีคำเตือน — ค้างให้อ่านก่อน เดิมเปลี่ยนหน้าทันทีจนไม่มีใครเห็น
                    const warn = !data.data.test_passed || data.data.test_message;
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: warn ? 'error' : 'success', message: data.message } }));
                    await new Promise((r) => setTimeout(r, warn ? 5000 : 900));
                    window.location.href = '{{ route('admin.ai-api-keys.provider', '') }}/' + this.form.provider;
                } else {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: data.message || 'เกิดข้อผิดพลาด' } }));
                }
            } catch (error) {
                console.error('Error:', error);
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'เกิดข้อผิดพลาดในการบันทึก' } }));
            } finally {
                this.submitting = false;
            }
        }
    };
}
</script>
@endpush
