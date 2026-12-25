{{-- ฟอร์มร่วมสร้าง/แก้ไขบอท · $bot = null ตอนสร้าง · ครอบด้วย <form> จากหน้าแม่ --}}
@php
    $temperature = old('temperature', $bot?->temperature ?? 0.7);
    $topP = old('top_p', $bot?->top_p ?? 1);
@endphp
<div class="grid xl:grid-cols-3 gap-4 items-start" x-data="{ temperature: @js((string) $temperature), topP: @js((string) $topP), showAdvanced: false }">
    <div class="xl:col-span-2 space-y-4 min-w-0">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <div class="space-y-4">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="bot-name">ชื่อ Bot (Internal) <span class="req">*</span></label>
                        <input id="bot-name" type="text" name="name" class="tr-input" required placeholder="my-chatbot" value="{{ old('name', $bot?->name) }}">
                        <p class="tr-help">ชื่อที่ใช้ภายในระบบ (ภาษาอังกฤษ, ไม่มีช่องว่าง)</p>
                        @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="bot-display">ชื่อแสดง <span class="req">*</span></label>
                        <input id="bot-display" type="text" name="display_name" class="tr-input" required placeholder="แชทบอทของฉัน" value="{{ old('display_name', $bot?->display_name) }}">
                        <p class="tr-help">ชื่อที่แสดงให้ผู้ใช้เห็น</p>
                        @error('display_name')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="tr-label" for="bot-desc">คำอธิบาย</label>
                    <textarea id="bot-desc" name="description" class="tr-textarea" rows="3" placeholder="บอทสำหรับช่วยตอบคำถาม...">{{ old('description', $bot?->description) }}</textarea>
                    <p class="tr-help">อธิบายหน้าที่และความสามารถของ Bot</p>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การตั้งค่า AI" icon="fa-brain">
            <div class="space-y-4">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="provider_select">AI Provider <span class="req">*</span></label>
                        <select name="provider_id" class="tr-select" required onchange="loadModels(this.value)" id="provider_select">
                            <option value="">-- เลือก Provider --</option>
                            @foreach($providers as $provider)
                                <option value="{{ $provider->id }}" @selected(old('provider_id', $bot?->provider_id) == $provider->id)>{{ $provider->display_name }}</option>
                            @endforeach
                            {{-- ผู้ให้บริการของบอทถูกปิดไปแล้ว: ต้องยังเลือกค้างไว้ ไม่งั้นบันทึกไม่ได้ --}}
                            @if($bot?->provider && ! $providers->contains('id', $bot->provider_id))
                                <option value="{{ $bot->provider_id }}" @selected(old('provider_id', $bot->provider_id) == $bot->provider_id)>{{ $bot->provider->display_name }} (ปิดใช้งาน)</option>
                            @endif
                        </select>
                        @error('provider_id')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="model_select">AI Model <span class="req">*</span></label>
                        <select name="model_id" class="tr-select" required id="model_select">
                            <option value="">-- เลือก Model --</option>
                        </select>
                        <p class="tr-help">โมเดลจะโหลดตาม Provider ที่เลือก</p>
                        @error('model_id')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="tr-label" for="bot-prompt">System Prompt</label>
                    <textarea id="bot-prompt" name="system_prompt" class="tr-textarea" rows="10" placeholder="You are a helpful assistant that...">{{ old('system_prompt', $bot ? $bot->system_prompt : 'You are a helpful AI assistant.') }}</textarea>
                    <p class="tr-help">คำสั่งเริ่มต้นที่กำหนดบุคลิกและพฤติกรรมของ Bot</p>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="เชื่อมต่อ LINE Official Account (ตัวเลือก)" icon="fa-comment-dots">
            <div class="space-y-4">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="line-id">LINE Channel ID</label>
                        <input id="line-id" type="text" name="line_oa_channel_id" class="tr-input" placeholder="1234567890" value="{{ old('line_oa_channel_id', $bot?->lineIntegration?->line_channel_id) }}">
                        @error('line_oa_channel_id')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="line-secret">LINE Channel Secret</label>
                        <input id="line-secret" type="password" name="line_oa_channel_secret" class="tr-input" autocomplete="new-password"
                               placeholder="{{ $bot?->lineIntegration?->line_channel_secret ? 'ตั้งไว้แล้ว — เว้นว่างเพื่อใช้ค่าเดิม' : '' }}">
                        @error('line_oa_channel_secret')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="tr-label" for="line-token">LINE Channel Access Token</label>
                    <input id="line-token" type="password" name="line_oa_access_token" class="tr-input" autocomplete="new-password"
                           placeholder="{{ $bot?->lineIntegration?->line_channel_access_token ? 'ตั้งไว้แล้ว — เว้นว่างเพื่อใช้ค่าเดิม' : 'Long-lived Channel Access Token' }}">
                    <p class="tr-help">ใช้สำหรับส่งข้อความตอบกลับผ่าน LINE OA</p>
                    @error('line_oa_access_token')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                @if($bot?->lineIntegration)
                    <label class="tr-option">
                        <input type="checkbox" class="tr-check" name="clear_line_credentials" value="1">
                        <span>ลบค่าเชื่อมต่อ LINE ที่บันทึกไว้ทั้งหมด</span>
                    </label>
                @endif
            </div>
        </x-royal.card>
    </div>

    <div class="space-y-4 min-w-0">
        <x-royal.card title="พารามิเตอร์ขั้นสูง" icon="fa-sliders">
            <div class="space-y-4">
                <div>
                    <label class="tr-label" for="bot-temp">Temperature (ความสร้างสรรค์)</label>
                    <div class="flex items-center gap-3">
                        <input id="bot-temp" type="range" name="temperature" class="flex-1" style="accent-color: var(--tr-gold-line);" min="0" max="2" step="0.05" x-model="temperature">
                        <b class="tr-num w-12 text-right" x-text="temperature"></b>
                    </div>
                    <p class="tr-help">ค่าต่ำ = คำตอบแม่นยำสม่ำเสมอ · ค่าสูง = หลากหลายและสร้างสรรค์</p>
                </div>
                <div>
                    <label class="tr-label" for="bot-max">Max Tokens</label>
                    <input id="bot-max" type="number" name="max_tokens" class="tr-input tr-num" min="1" max="100000" step="1" value="{{ old('max_tokens', $bot?->max_tokens ?? 2000) }}">
                    <p class="tr-help">จำนวน token สูงสุดที่ Bot ตอบกลับได้</p>
                </div>
                <div>
                    <label class="tr-label" for="bot-topp">Top P (Nucleus Sampling)</label>
                    <div class="flex items-center gap-3">
                        <input id="bot-topp" type="range" name="top_p" class="flex-1" style="accent-color: var(--tr-gold-line);" min="0" max="1" step="0.01" x-model="topP">
                        <b class="tr-num w-12 text-right" x-text="topP"></b>
                    </div>
                    <p class="tr-help">ควบคุมความหลากหลายของคำตอบ (แนะนำ: 1.0)</p>
                </div>
                <button type="button" class="tr-btn tr-btn-ghost" @click="showAdvanced = !showAdvanced">
                    <i class="fas" :class="showAdvanced ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
                    <span x-text="showAdvanced ? 'ซ่อนตัวเลือกเพิ่มเติม' : 'แสดงตัวเลือกเพิ่มเติม'"></span>
                </button>
                <div x-show="showAdvanced" x-cloak class="grid md:grid-cols-2 xl:grid-cols-1 gap-4">
                    <div>
                        <label class="tr-label" for="bot-freq">Frequency Penalty</label>
                        <input id="bot-freq" type="number" name="frequency_penalty" class="tr-input tr-num" step="0.01" min="-2" max="2" value="{{ old('frequency_penalty', $bot?->frequency_penalty ?? 0) }}">
                        <p class="tr-help">ลดการซ้ำคำ (-2 ถึง 2)</p>
                    </div>
                    <div>
                        <label class="tr-label" for="bot-pres">Presence Penalty</label>
                        <input id="bot-pres" type="number" name="presence_penalty" class="tr-input tr-num" step="0.01" min="-2" max="2" value="{{ old('presence_penalty', $bot?->presence_penalty ?? 0) }}">
                        <p class="tr-help">เพิ่มความหลากหลายของหัวข้อ (-2 ถึง 2)</p>
                    </div>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ฟีเจอร์และการตั้งค่า" icon="fa-gear">
            <div class="space-y-3">
                {{-- hidden 0 + value 1: ไม่งั้นค่าเป็น "on" ไม่ผ่านกฎ boolean และปิดสวิตช์ไม่ได้ --}}
                @foreach(array_filter([
                    'is_public' => ['เปิดเป็น Public Bot', 'อนุญาตให้ผู้ใช้อื่นเห็นและใช้งาน Bot นี้'],
                    'enable_knowledge_base' => ['เปิดใช้ Knowledge Base', 'เชื่อมต่อกับฐานความรู้เพื่อให้คำตอบแม่นยำขึ้น'],
                    'is_rentable' => $bot ? ['เปิดให้เช่า Bot', 'อนุญาตให้ผู้อื่นเช่าใช้ Bot นี้'] : null,
                ]) as $field => [$label, $hint])
                    <label class="tr-option">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input type="checkbox" class="tr-switch" name="{{ $field }}" value="1" @checked(old($field, $bot?->{$field}))>
                        <span><b class="block">{{ $label }}</b><span class="tr-hint">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </div>
        </x-royal.card>

        <div class="flex gap-2">
            <a href="{{ $cancelUrl }}" class="tr-btn flex-1">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $submitLabel }}</button>
        </div>
    </div>
</div>

@push('scripts')
<script>
async function loadModels(providerId) {
    const select = document.getElementById('model_select');
    const only = (text) => select.replaceChildren(new Option(text, ''));
    if (!providerId) { only('-- เลือก Model --'); return; }

    only('กำลังโหลด...');
    select.disabled = true;
    try {
        const response = await fetch(`/admin/ai-bots/providers/${providerId}/models`);
        if (!response.ok) throw new Error('HTTP ' + response.status);
        const data = await response.json();
        if (!data.success || !data.data) throw new Error('รูปแบบข้อมูลไม่ถูกต้อง');

        only(data.data.length ? '-- เลือก Model --' : '-- ไม่มีโมเดลสำหรับ Provider นี้ --');
        data.data.forEach((model) => {
            const context = model.context_window ? ` (${model.context_window.toLocaleString()} tokens)` : '';
            select.add(new Option(model.display_name + context, model.id));
        });
        const wanted = @js((string) old('model_id', $bot?->model_id));
        if (wanted && [...select.options].some((o) => o.value === wanted)) select.value = wanted;
    } catch (error) {
        only('-- เกิดข้อผิดพลาด กรุณาลองใหม่ --');
        window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'ไม่สามารถโหลดรายการ Model ได้: ' + error.message } }));
    } finally {
        select.disabled = false;
    }
}
document.addEventListener('DOMContentLoaded', () => {
    const provider = document.getElementById('provider_select');
    if (provider.value) loadModels(provider.value);
});
</script>
@endpush
