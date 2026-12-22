@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<div x-data="editApiKey()">

    <x-royal.page-header :title="$pageTitle" icon="fa-key" sub="แก้ค่าการใช้งานของคีย์ เว้นช่อง API Key ว่างถ้าไม่เปลี่ยน" :back="route('admin.ai-api-keys.provider', $key->provider)" />

    <div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'Tokens วันนี้', 'value' => number_format($key->tokens_used_today), 'icon' => 'fa-coins', 'note' => 'เดือนนี้ '.number_format($key->tokens_used_month)],
        ['label' => 'Tokens รวม', 'value' => number_format($key->tokens_used_total), 'icon' => 'fa-database'],
        ['label' => 'Requests วันนี้', 'value' => number_format($key->requests_today), 'icon' => 'fa-arrow-trend-up'],
        ['label' => 'RPM ปัจจุบัน', 'value' => number_format($key->current_rpm), 'icon' => 'fa-gauge-high', 'note' => $key->rate_limit_per_minute ? 'จำกัด '.$key->rate_limit_per_minute : null],
        ['label' => 'กำลังประมวลผล', 'value' => number_format($key->current_inflight), 'icon' => 'fa-arrows-rotate'],
    ]" />

    @if($key->is_critical)
    <div class="tr-card border border-tr-danger p-5">
        <div class="flex items-start gap-3.5">
            <div class="grid shrink-0 place-items-center border border-tr-gold-line text-tr-gold-ink w-11 h-11 rounded-xl text-lg bg-tr-danger-fill flex-none">
                <i class="fas fa-triangle-exclamation"></i>
            </div>
            <div class="flex-1 min-w-0">
                <h4 class="m-0 font-bold text-tr-danger text-base">Critical State</h4>
                <p class="text-tr-muted mt-1.5 text-sm leading-normal">
                    Key นี้ติด critical (3 strikes) — ระบบไม่ใช้อัตโนมัติ
                    ถ้าตรวจสอบแล้วใช้ได้ กดปุ่ม "ปลด Critical" เพื่อเปิดกลับ
                </p>
                @if($key->last_error)
                <div class="border border-tr-border bg-tr-sunken rounded-lg py-2.5 px-3 mt-2.5">
                    <span class="text-tr-muted text-xs font-bold">Last error: </span>
                    <span class="tr-num text-xs text-tr-muted break-all">{{ Str::limit($key->last_error, 200) }}</span>
                </div>
                @endif
                <button type="button" @click="clearCritical()" class="tr-btn tr-btn-sm tr-btn-danger-outline mt-3">
                    <i class="fas fa-unlock"></i>
                    <span>ปลด Critical</span>
                </button>
            </div>
        </div>
    </div>
    @endif

    <form @submit.prevent="submitForm()">
        <section class="tr-card">
            <x-royal.section title="ข้อมูลคีย์" icon="fa-key">
                <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">
                    ชื่อ Key <span class="text-tr-danger">*</span>
                </label>
                <input type="text" x-model="form.name" required class="tr-input w-full">
            </div>
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">Provider</label>
                <input type="text" value="{{ $key->provider_name }}" readonly class="tr-input w-full text-tr-muted">
            </div>
            @if(!empty($modelsByProvider[$key->provider]))
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">
                    Model <span class="text-tr-muted font-normal text-xs">(ค่า default = ตัวแรก)</span>
                </label>
                <select x-model="form.model" class="tr-select w-full">
                    <option value="">-- ใช้ค่า default ของ provider --</option>
                    @foreach($modelsByProvider[$key->provider] as $m)
                        <option value="{{ $m }}" {{ $key->model === $m ? 'selected' : '' }}>{{ $modelLabels[$key->provider][$m] ?? $m }}</option>
                    @endforeach
                </select>
                <p class="text-tr-muted mt-1.5 text-xs">
                    Default: <span class="tr-num text-tr-ink">{{ $modelsByProvider[$key->provider][0] ?? '—' }}</span>
                </p>
            </div>
            @endif
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">
                    Custom Base URL <span class="text-tr-muted font-normal text-xs">(เลือกใช้)</span>
                </label>
                {{-- ช่องนี้อยู่ติดก่อนช่อง API Key เบราว์เซอร์จึงเดาว่าเป็นช่องอีเมล — readonly จนกว่าจะคลิก กันเติมอัตโนมัติตอนเปิดหน้า --}}
                <input type="url" x-model="form.base_url"
                       autocomplete="off" data-lpignore="true" data-1p-ignore
                       readonly @focus="$el.readOnly = false"
                       placeholder="{{ $defaultBaseUrls[$key->provider] ?? 'https://api.example.com/v1' }}"
                       class="tr-input w-full text-sm">
                <p class="text-tr-muted mt-1.5 text-xs">
                    Default: <span class="tr-num text-tr-ink">{{ $defaultBaseUrls[$key->provider] ?? '—' }}</span>
                </p>
            </div>
                </div>
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">API Key</label>
                <div class="relative">
                    {{-- new-password + readonly จนกว่าจะคลิก กันเบราว์เซอร์เติมรหัสผ่านลงช่องนี้ตอนแก้ฟิลด์อื่น --}}
                    <input :type="showApiKey ? 'text' : 'password'" x-model="form.api_key"
                           autocomplete="new-password" data-lpignore="true" data-1p-ignore
                           readonly @focus="$el.readOnly = false"
                           placeholder="ปล่อยว่างถ้าไม่ต้องการเปลี่ยน"
                           class="tr-input w-full pr-10 text-sm">
                    <button class="absolute right-3 top-1/2 -translate-y-1/2 bg-transparent border-0 cursor-pointer text-tr-muted" type="button" @click="showApiKey = !showApiKey"
                            aria-label="แสดง/ซ่อน API Key" title="แสดง/ซ่อน API Key">
                        <i :class="showApiKey ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                    </button>
                </div>
                <p class="text-tr-muted mt-1.5 text-xs">Key ปัจจุบัน: {{ $key->masked_key }}</p>
            </div>
            <div class="flex items-center gap-2.5">
                <input type="checkbox" x-model="form.is_active" id="is_active" class="tr-switch">
                <label for="is_active" class="text-tr-muted text-sm font-bold cursor-pointer">เปิดใช้งาน</label>
            </div>
            </x-royal.section>

            <x-royal.section title="การเลือกใช้" icon="fa-sliders" hint="ลำดับและงานที่คีย์นี้รับ">
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">Priority</label>
                <input type="number" x-model="form.priority" min="0" max="100" class="tr-input w-full">
            </div>
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">
                    วัตถุประสงค์ (Purpose)
                </label>
                {{-- (2026-05-24) ลบ 'any' ออกจาก PURPOSES — บังคับ admin เลือก purpose เจาะจง
                     key เก่าที่เคย purpose='any' จะแสดง blank — admin ต้องเลือกใหม่ก่อนบันทึก --}}
                <select x-model="form.purpose" class="tr-select w-full">
                    <option value="">— กรุณาเลือกวัตถุประสงค์ —</option>
                    @foreach(\App\Models\AiApiKey::PURPOSES as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
                @if($key->purpose === 'any')
                <p class="mt-1.5 text-xs font-bold text-tr-danger">
                    Key นี้ใช้ <code>purpose='any'</code> ซึ่งถูกยกเลิกแล้ว — Pool จะไม่เลือก key นี้
                    จนกว่าจะตั้งวัตถุประสงค์ใหม่
                </p>
                @endif
                <div class="border border-tr-border bg-tr-sunken rounded-xl py-3 px-3.5 mt-2.5">
                    <p class="text-tr-muted m-0 text-xs leading-relaxed">
                        <strong>Hierarchy การเลือก key</strong> (เจาะจง → ทั่วไป):<br>
                        <strong>prediction_celtic</strong> → Celtic 99฿ ก่อน, fallback → prediction<br>
                        <strong>prediction_deep</strong> → Deep 39฿ ก่อน, fallback → prediction<br>
                        <strong>prediction</strong> = legacy — ใช้ทั้ง Deep + Celtic (ถ้าไม่อยากแยก)<br>
                        <strong>free_card</strong> → ทำนายฟรี (boost +1000 — สงวน paid keys)<br>
                        <strong>chat</strong> → แชทสนทนา (FREE) — ไม่กระทบ pool ทำนาย<br>
                        <span class="text-tr-ink"><strong>chat_paid</strong> → แชทพิเศษ (สีฟ้า, paid) — LAST RESORT หลัง free หมด</span><br>
                        <strong>sensitive</strong> = STRICT — Pro Session (Bill / Celtic Premium) ไม่ fallback<br>
                        <strong>tts</strong> = STRICT — เฉพาะสังเคราะห์เสียง<br>
                        <strong>Priority</strong> สูง = เลือกก่อนใน purpose เดียวกัน (100 = สูงสุด)
                    </p>
                </div>
            </div>
            </x-royal.section>

            <x-royal.section title="ขีดจำกัด" icon="fa-gauge-high" hint="เว้นว่าง = ไม่จำกัด">
            <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3.5">
                <div>
                    <label class="text-tr-muted block text-sm font-bold mb-1.5">Daily Token Limit</label>
                    <input type="number" x-model="form.tokens_limit_daily" min="0"
                           placeholder="ว่าง = ไม่จำกัด" class="tr-input w-full">
                </div>
                <div>
                    <label class="text-tr-muted block text-sm font-bold mb-1.5">Monthly Token Limit</label>
                    <input type="number" x-model="form.tokens_limit_monthly" min="0"
                           placeholder="ว่าง = ไม่จำกัด" class="tr-input w-full">
                </div>
            </div>
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">Rate Limit (requests/minute)</label>
                <input type="number" x-model="form.rate_limit_per_minute" min="0"
                       placeholder="ว่าง = ไม่จำกัด" class="tr-input w-full">
            </div>
            </x-royal.section>

            <x-royal.section title="หมายเหตุ" icon="fa-note-sticky">
            <div>
                <label class="text-tr-muted block text-sm font-bold mb-1.5">หมายเหตุ</label>
                <textarea x-model="form.notes" rows="3" class="tr-textarea w-full resize-y"></textarea>
            </div>
            </x-royal.section>
        </section>

        <x-royal.savebar label="บันทึก" :cancel="route('admin.ai-api-keys.provider', $key->provider)" />
    </form>
    </div>
</div>
@endsection

{{-- scripts stack: Alpine logic (คง endpoint/payload/method เดิม 100%) --}}
@push('scripts')
<script>
function editApiKey() {
    return {
        showApiKey: false,
        submitting: false,
        form: {
            name: @json($key->name),
            model: @json($key->model ?? ''),
            base_url: @json($key->base_url ?? ''),
            api_key: '',
            is_active: {{ $key->is_active ? 'true' : 'false' }},
            priority: {{ $key->priority ?? 0 }},
            purpose: @json($key->purpose === 'any' ? '' : ($key->purpose ?? '')),
            tokens_limit_daily: {{ $key->tokens_limit_daily ?? 'null' }},
            tokens_limit_monthly: {{ $key->tokens_limit_monthly ?? 'null' }},
            rate_limit_per_minute: {{ $key->rate_limit_per_minute ?? 'null' }},
            notes: @json($key->notes ?? '')
        },

        async clearCritical() {
            if (! await trAsk('ปลด critical state? Key จะกลับมาใช้งานได้', { title: 'ปลดสถานะ Critical', ok: 'ปลดสถานะ' })) return;
            try {
                const response = await fetch('{{ route('admin.ai-api-keys.clear-critical', $key->id) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });
                const data = await response.json();
                if (data.success) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'success', message: data.message } }));
                    await new Promise(r => setTimeout(r, 1500));
                    window.location.reload();
                } else {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: data.message || 'เกิดข้อผิดพลาด' } }));
                }
            } catch (e) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'เกิดข้อผิดพลาด: ' + e.message } }));
            }
        },

        async submitForm() {
            // ปุ่มบันทึกอยู่ในแถบกลาง จึงกันกดซ้ำตรงนี้
            if (this.submitting) return;
            if (!this.form.name) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'กรุณากรอกชื่อ Key' } }));
                return;
            }

            // เขียนทับ key ที่ใช้งานอยู่ — ต้องให้แอดมินเห็นก่อนเสมอ เผื่อเบราว์เซอร์เติมค่าลงช่องนี้เอง
            if (this.form.api_key && ! await trAsk('กำลังเปลี่ยน API Key ของรายการนี้\nถ้าไม่ได้ตั้งใจเปลี่ยน ให้กดยกเลิกแล้วล้างช่อง API Key ก่อนบันทึก', { title: 'เปลี่ยน API Key', ok: 'เปลี่ยนและบันทึก', tone: 'danger' })) {
                return;
            }

            this.submitting = true;
            try {
                const response = await fetch('{{ route('admin.ai-api-keys.update', $key->id) }}', {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify(this.form)
                });
                const data = await response.json();

                if (data.success) {
                    if (data.warning) {
                        window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'warning', message: data.message } }));
                        await new Promise(r => setTimeout(r, 2500));
                    }
                    window.location.href = '{{ route('admin.ai-api-keys.provider', $key->provider) }}';
                } else {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: data.message || 'เกิดข้อผิดพลาด' } }));
                    if (data.api_key_rejected) {
                        this.form.api_key = '';
                    }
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
