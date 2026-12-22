@extends('layouts.admin-royal')

@section('title', 'ทดสอบดูดวง AI')

@section('content')
{{-- ห้องทดลองคุยกับ AI หมอดู — ยิง AI จริง ใช้ tokens จริง แต่ไม่แตะบิลลูกค้า --}}
<x-royal.page-header title="ทดสอบดูดวง AI" icon="fa-flask" sub="ลองคุยและสร้างคำทำนายก่อนใช้จริง · ใช้ tokens จริง">
    @if(Route::has('admin.ai-api-keys.index'))
        <a href="{{ route('admin.ai-api-keys.index') }}" class="tr-btn" title="ลำดับ AI Provider: ค่า priority สูง = ใช้ก่อน"><i class="fas fa-bullseye" aria-hidden="true"></i> จัดลำดับ Provider</a>
    @endif
    @if(Route::has('admin.fortune.settings.index'))
        <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าดูดวง</a>
    @endif
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="fortunePlayground()">

    {{-- เลือก Provider + Model ที่จะทดสอบ (ใช้กับทั้งแชทและคำทำนายเชิงลึก) --}}
    <x-royal.card title="AI ที่ใช้ทดสอบ" icon="fa-sliders">
        <div class="grid gap-3 md:grid-cols-2">
            <div>
                <label class="tr-label" for="pg-provider">Provider</label>
                <select id="pg-provider" x-model="selectedProviderIndex" @change="onProviderChange()" class="tr-select">
                    @foreach($availableProviders as $index => $p)
                        <option value="{{ $index }}">{{ $p['label'] }}</option>
                    @endforeach
                    @if(count($availableProviders) === 0)
                        <option value="-1">ไม่มี Provider ที่พร้อมใช้</option>
                    @endif
                </select>
            </div>
            <div>
                <label class="tr-label" for="pg-model">Model</label>
                <div class="flex gap-2">
                    <select id="pg-model" x-model="currentModel" class="tr-select">
                        <template x-for="m in availableModelsForCurrentProvider" :key="m">
                            <option :value="m" :selected="m === currentModel" x-text="m"></option>
                        </template>
                    </select>
                    <button type="button" @click="resetModelToDefault()" class="tr-btn" title="กลับไปใช้ model เริ่มต้นของ key นี้"><i class="fas fa-rotate-left" aria-hidden="true"></i> ค่าเดิม</button>
                </div>
                <p class="tr-help">เลือกต่างจากค่าเริ่มต้นได้ ไม่กระทบการใช้งานจริง</p>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap gap-2">
            <span x-show="currentProvider" class="tr-pill"><i class="fas fa-check" aria-hidden="true"></i> <span x-text="currentProvider + ' / ' + currentModel"></span></span>
            <span x-show="providerSource" class="tr-pill"><i class="fas fa-box" aria-hidden="true"></i> <span x-text="providerSource"></span></span>
            <span x-show="currentPurpose && currentPurpose !== 'any'" class="tr-pill"><i class="fas fa-lock" aria-hidden="true"></i> <span x-text="currentPurpose"></span></span>
        </div>
    </x-royal.card>

    <div class="grid gap-4 md:gap-5 xl:grid-cols-3">

        {{-- พื้นที่แชท --}}
        <section class="tr-card xl:col-span-2 flex flex-col self-start">
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 md:px-5 py-3">
                <strong><i class="fas fa-comments" aria-hidden="true"></i> หมอดูประจำเพจ</strong>
                <div class="flex items-center gap-2">
                    <select x-model="readingType" class="tr-select" style="width:auto;" aria-label="ระดับคำทำนาย">
                        <option value="basic">ทำนายพื้นฐาน</option>
                        <option value="deep">ทำนายเชิงลึก</option>
                    </select>
                    <button type="button" @click="clearChat()" class="tr-btn"><i class="fas fa-trash-can" aria-hidden="true"></i> ล้างแชท</button>
                </div>
            </div>

            <div x-ref="chatContainer" class="overflow-y-auto border-t border-tr-border px-4 md:px-5 py-4 space-y-3" style="height:clamp(300px, calc(100vh - 420px), 620px);">
                <div x-show="messages.length === 0">
                    <x-royal.empty icon="fa-comments" title="ยังไม่ได้เริ่มคุย" text="พิมพ์ข้อความด้านล่าง หรือกดคำถามตัวอย่าง" />
                </div>

                <template x-for="(msg, index) in messages" :key="index">
                    <div class="flex" :class="msg.role === 'user' ? 'justify-end' : 'justify-start'">
                        <div style="max-width:85%; border:1px solid var(--tr-border); border-radius:14px; padding:10px 14px;"
                             :style="{ background: msg.role === 'user' ? 'var(--tr-gold)' : 'var(--tr-sunken)', color: msg.role === 'user' ? '#3a2c10' : 'var(--tr-ink)' }">
                            <div x-show="msg.role === 'assistant'" class="tr-hint">หมอดูประจำเพจ</div>
                            <div class="break-words" style="white-space:pre-wrap;" x-text="msg.content"></div>
                            <div x-show="msg.debug" class="tr-hint mt-2">
                                <div x-show="msg.debug?.provider" x-text="'Provider: ' + msg.debug?.provider"></div>
                                <div x-show="msg.debug?.model" x-text="'Model: ' + msg.debug?.model"></div>
                                <div x-show="msg.debug?.tokens_used" x-text="'Tokens: ' + msg.debug?.tokens_used"></div>
                                <div x-show="msg.debug?.response_time_ms" x-text="'เวลาตอบ: ' + msg.debug?.response_time_ms + 'ms'"></div>
                            </div>
                        </div>
                    </div>
                </template>

                <div x-show="loading" x-cloak class="tr-hint" role="status"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> หมอดูกำลังพิมพ์...</div>

                <div x-show="error" x-cloak x-transition class="tr-alert is-danger" role="alert">
                    <i class="fas fa-circle-xmark" aria-hidden="true"></i>
                    <div><strong class="block">เกิดข้อผิดพลาด</strong><span x-text="error"></span></div>
                </div>
            </div>

            <div class="border-t border-tr-border px-4 md:px-5 py-3">
                <div class="flex items-end gap-2">
                    <textarea x-model="inputMessage"
                              @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendMessage() }"
                              :disabled="loading" rows="2" class="tr-textarea flex-1" aria-label="ข้อความ"
                              placeholder="พิมพ์ข้อความ..."></textarea>
                    <button type="button" @click="sendMessage()" :disabled="loading || !inputMessage.trim()" class="tr-btn tr-btn-primary">
                        <span x-show="!loading">ส่ง <i class="fas fa-paper-plane" aria-hidden="true"></i></span>
                        <span x-show="loading" x-cloak><i class="fas fa-spinner fa-spin" aria-label="กำลังส่ง"></i></span>
                    </button>
                </div>
                <p class="tr-help">Enter = ส่ง · Shift+Enter = ขึ้นบรรทัดใหม่</p>
            </div>
        </section>

        {{-- คำถามตัวอย่าง + สถิติ --}}
        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="คำถามตัวอย่าง" icon="fa-comment-dots">
                <div class="space-y-3">
                    <div>
                        <p class="tr-label"><i class="fas fa-hand" aria-hidden="true"></i> ทักทาย</p>
                        <div class="flex flex-wrap gap-2">
                        <button type="button" @click="sendQuick('สวัสดีค่ะ')" :disabled="loading" class="tr-btn tr-btn-sm">สวัสดีค่ะ</button>
                        </div>
                    </div>
                    <div>
                        <p class="tr-label"><i class="fas fa-heart" aria-hidden="true"></i> ความรัก</p>
                        <div class="flex flex-wrap gap-2">
                        <button type="button" @click="sendQuick('ปีนี้จะมีคู่ครองไหมคะ อยากรู้ว่าดวงความรักเป็นอย่างไร')" :disabled="loading" class="tr-btn tr-btn-sm">ปีนี้จะมีคู่ครองไหมคะ</button>
                        <button type="button" @click="sendQuick('แฟนรักจริงหรือเปล่าคะ รู้สึกไม่มั่นใจ')" :disabled="loading" class="tr-btn tr-btn-sm">แฟนรักจริงหรือเปล่า</button>
                        </div>
                    </div>
                    <div>
                        <p class="tr-label"><i class="fas fa-briefcase" aria-hidden="true"></i> การงาน</p>
                        <div class="flex flex-wrap gap-2">
                        <button type="button" @click="sendQuick('ควรเปลี่ยนงานดีไหมคะ ทำงานที่นี่มา 3 ปีแล้ว')" :disabled="loading" class="tr-btn tr-btn-sm">ควรเปลี่ยนงานดีไหม</button>
                        <button type="button" @click="sendQuick('ปีนี้จะได้เลื่อนตำแหน่งไหมคะ')" :disabled="loading" class="tr-btn tr-btn-sm">จะได้เลื่อนตำแหน่งไหม</button>
                        </div>
                    </div>
                    <div>
                        <p class="tr-label"><i class="fas fa-coins" aria-hidden="true"></i> การเงิน</p>
                        <div class="flex flex-wrap gap-2">
                        <button type="button" @click="sendQuick('ดวงการเงินปีนี้เป็นอย่างไรคะ ลงทุนได้ไหม')" :disabled="loading" class="tr-btn tr-btn-sm">ดวงการเงินปีนี้เป็นอย่างไร</button>
                        </div>
                    </div>
                    <div>
                        <p class="tr-label"><i class="fas fa-star" aria-hidden="true"></i> ทั่วไป</p>
                        <div class="flex flex-wrap gap-2">
                        <button type="button" @click="sendQuick('ดูดวงภาพรวมปีนี้ให้หน่อยค่ะ เกิดวันที่ 15 มีนาคม 2533')" :disabled="loading" class="tr-btn tr-btn-sm">ดูดวงพร้อมวันเกิด (มีนาคม 2533)</button>
                        <button type="button" @click="sendQuick('เช็คสิทธิ์')" :disabled="loading" class="tr-btn tr-btn-sm">เช็คสิทธิ์</button>
                        <button type="button" @click="sendQuick('คุณเป็น AI หรือเปล่า')" :disabled="loading" class="tr-btn tr-btn-sm">ทดสอบถามว่าเป็น AI</button>
                        </div>
                    </div>
                </div>
                <p class="tr-help">กดแล้วส่งถึง AI จริงทันที ใช้ tokens จริง · ลองสลับ "พื้นฐาน" กับ "เชิงลึก" เพื่อเทียบคุณภาพ และลองถามนอกเรื่องดูด้วย</p>
            </x-royal.card>

            <x-royal.card title="สถิติรอบทดสอบนี้" icon="fa-chart-simple">
                <div class="space-y-2">
                    <div class="flex justify-between gap-3"><span class="tr-hint">ข้อความทั้งหมด</span><b class="tabular-nums" x-text="messages.length">0</b></div>
                    <div class="flex justify-between gap-3"><span class="tr-hint">Tokens ที่ใช้</span><b class="tabular-nums" x-text="totalTokens.toLocaleString()">0</b></div>
                    <div class="flex justify-between gap-3"><span class="tr-hint">เวลาตอบเฉลี่ย</span><b class="tabular-nums" x-text="avgResponseTime + 'ms'">0ms</b></div>
                </div>
            </x-royal.card>
        </div>
    </div>

    {{-- คำทำนายเชิงลึก: ใช้ state เดียวกับแชท เพื่อให้ Provider ด้านบนมีผลด้วย --}}
    <x-royal.card title="ทดสอบคำทำนายเชิงลึก" icon="fa-wand-magic-sparkles">
        <p class="tr-help mb-3">ใช้ <b>prompt จริง</b> ที่ส่งให้ AI ตอนลูกค้าจ่ายเงิน · ใช้ Provider ด้านบน: <b x-text="currentProvider + ' / ' + currentModel"></b> · <b>ไม่กระทบบิลลูกค้า</b></p>
        <div class="grid gap-4 md:gap-5 xl:grid-cols-2">
            <div class="space-y-3">
                <div class="grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="tr-label" for="pg-name">ชื่อเล่น (ทดสอบ)</label>
                        <input id="pg-name" type="text" x-model="deepForm.name" placeholder="เช่น สมหญิง" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="pg-gender">เพศ</label>
                        <select id="pg-gender" x-model="deepForm.gender" class="tr-select">
                            <option value="female">หญิง</option>
                            <option value="male">ชาย</option>
                            <option value="">ไม่ระบุ</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="tr-label" for="pg-birth">วันเกิด *</label>
                    <input id="pg-birth" type="date" x-model="deepForm.birth_date" :max="maxBirthDate" class="tr-input">
                </div>
                <div>
                    <label class="tr-label" for="pg-q">คำถามที่จะทำนาย *</label>
                    <textarea id="pg-q" x-model="deepForm.question" rows="2" class="tr-textarea" placeholder="เช่น ความรักปีนี้จะเป็นอย่างไร"></textarea>
                    <div class="mt-2 flex flex-wrap gap-2">
                            <button type="button" @click="deepForm.question='ปีนี้ความรักจะเป็นอย่างไรคะ จะได้แฟนใหม่ไหม'" class="tr-btn tr-btn-sm"><i class="fas fa-heart" aria-hidden="true"></i> ความรัก</button>
                            <button type="button" @click="deepForm.question='ถูกหวยงวดนี้ไหมคะ ลองเสี่ยงโชคได้ไหม'" class="tr-btn tr-btn-sm"><i class="fas fa-dice" aria-hidden="true"></i> หวย</button>
                            <button type="button" @click="deepForm.question='งานที่ทำอยู่ควรเปลี่ยนไหม จะได้เลื่อนขั้นไหม'" class="tr-btn tr-btn-sm"><i class="fas fa-briefcase" aria-hidden="true"></i> งาน</button>
                            <button type="button" @click="deepForm.question='สุขภาพปีนี้เป็นอย่างไร ต้องระวังอะไรบ้าง'" class="tr-btn tr-btn-sm"><i class="fas fa-heart-pulse" aria-hidden="true"></i> สุขภาพ</button>
                    </div>
                </div>
                <label class="tr-check-row"><input type="checkbox" class="tr-check" x-model="deepForm.show_prompt"> <span>แสดง prompt ที่ส่งให้ AI (debug)</span></label>
                <button type="button" @click="runDeepTest()" :disabled="deepLoading || !deepForm.birth_date || !deepForm.question" class="tr-btn tr-btn-primary tr-btn-block">
                    <span x-show="!deepLoading"><i class="fas fa-flask" aria-hidden="true"></i> สร้างคำทำนายทดสอบ (ใช้ tokens จริง)</span>
                    <span x-show="deepLoading" x-cloak><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังเรียก AI... (30-60 วิ)</span>
                </button>
            </div>

            <div class="space-y-3 min-w-0">
                <div x-show="!deepResult && !deepError && !deepLoading">
                    <x-royal.empty icon="fa-scroll" title="ยังไม่มีผลลัพธ์" text="ใส่ข้อมูลแล้วกดสร้างคำทำนาย ผลจะแสดงที่นี่" />
                </div>
                <div x-show="deepError" x-cloak class="tr-alert is-danger" role="alert">
                    <i class="fas fa-circle-xmark" aria-hidden="true"></i>
                    <div><strong class="block">เกิดข้อผิดพลาด</strong><span x-text="deepError"></span></div>
                </div>
                <div x-show="deepResult" x-cloak x-transition class="space-y-3">
                    <dl class="tr-dl">
                        <dt>Provider</dt><dd x-text="deepResult?.debug?.provider"></dd>
                        <dt>Model</dt><dd x-text="deepResult?.debug?.model"></dd>
                        <dt>Tokens</dt><dd class="tabular-nums" x-text="(deepResult?.debug?.tokens_used || 0).toLocaleString()"></dd>
                        <dt>เวลา</dt><dd class="tabular-nums" x-text="(deepResult?.debug?.response_time_ms || 0) + 'ms'"></dd>
                    </dl>
                    <div>
                        <p class="tr-label">คำทำนาย</p>
                        <div class="break-words" style="white-space:pre-wrap;" x-text="deepResult?.response"></div>
                    </div>
                    <p class="tr-hint" x-show="deepResult?.response">
                        ตัวอักษร: <span x-text="(deepResult?.response || '').length"></span> | คำ: <span x-text="(deepResult?.response || '').split(/\s+/).filter(w => w).length"></span>
                    </p>
                    <details x-show="deepResult?.prompt">
                        <summary class="tr-link" style="cursor:pointer;">ดู prompt ที่ส่งให้ AI (<span x-text="deepResult?.prompt_length"></span> ตัวอักษร)</summary>
                        <pre class="mt-2 overflow-auto break-words" style="white-space:pre-wrap; max-height:360px; font-size:12px;" x-text="deepResult?.prompt"></pre>
                    </details>
                    <button type="button" @click="deepResult=null; deepError=null" class="tr-btn"><i class="fas fa-trash-can" aria-hidden="true"></i> ล้างผลลัพธ์</button>
                </div>
            </div>
        </div>
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script>
function fortunePlayground() {
    const providers = @json($availableProviders);
    // 🆕 (2026-05-06) MODELS_BY_PROVIDER จาก AiApiKey — ใช้ populate model picker
    const modelsByProvider = @json($modelsByProvider ?? []);

    return {
        messages: [],
        inputMessage: '',
        loading: false,
        error: null,
        readingType: 'basic',
        totalTokens: 0,
        totalResponseTime: 0,
        responseCount: 0,

        // Provider selection
        providers: providers,
        modelsByProvider: modelsByProvider,
        selectedProviderIndex: 0,
        currentProvider: providers.length ? providers[0].provider : '',
        currentModel: providers.length ? providers[0].model : '',
        providerSource: providers.length ? providers[0].source : '',
        poolKeyId: providers.length ? (providers[0].pool_key_id || null) : null,
        currentPurpose: providers.length ? (providers[0].purpose || 'any') : 'any',
        defaultModelForKey: providers.length ? providers[0].model : '',

        onProviderChange() {
            const idx = parseInt(this.selectedProviderIndex);
            if (idx >= 0 && idx < this.providers.length) {
                const p = this.providers[idx];
                this.currentProvider = p.provider;
                this.currentModel = p.model;
                this.providerSource = p.source;
                this.poolKeyId = p.pool_key_id || null;
                this.currentPurpose = p.purpose || 'any';
                this.defaultModelForKey = p.model;
            }
        },

        // 🆕 (2026-05-06) Model dropdown — populate จาก MODELS_BY_PROVIDER
        get availableModelsForCurrentProvider() {
            const list = this.modelsByProvider[this.currentProvider] || [];
            // ถ้า currentModel ไม่อยู่ใน list (เช่น custom) → prepend ไว้บนสุด
            if (this.currentModel && !list.includes(this.currentModel)) {
                return [this.currentModel, ...list];
            }
            return list;
        },

        // ↩️ Reset model กลับเป็น default ของ key
        resetModelToDefault() {
            if (this.defaultModelForKey) {
                this.currentModel = this.defaultModelForKey;
            }
        },

        get avgResponseTime() {
            if (this.responseCount === 0) return 0;
            return Math.round(this.totalResponseTime / this.responseCount);
        },

        async sendMessage() {
            const text = this.inputMessage.trim();
            if (!text || this.loading) return;

            this.inputMessage = '';
            this.error = null;

            // เพิ่มข้อความผู้ใช้
            this.messages.push({ role: 'user', content: text });
            this.scrollToBottom();

            this.loading = true;

            try {
                const payload = {
                    messages: this.messages.map(m => ({
                        role: m.role,
                        content: m.content
                    })),
                    reading_type: this.readingType,
                    provider: this.currentProvider,
                    model: this.currentModel,
                };
                if (this.poolKeyId) {
                    payload.pool_key_id = this.poolKeyId;
                }

                const response = await fetch('{{ route("admin.fortune.playground.chat") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(payload)
                });

                const data = await response.json();

                if (data.success) {
                    this.messages.push({
                        role: 'assistant',
                        content: data.response,
                        debug: data.debug || {}
                    });

                    // อัพเดทสถิติ
                    if (data.debug) {
                        this.totalTokens += data.debug.tokens_used || 0;
                        this.totalResponseTime += data.debug.response_time_ms || 0;
                        this.responseCount++;
                    }
                } else {
                    this.error = data.error || 'ไม่ทราบสาเหตุ';
                }
            } catch (err) {
                this.error = 'เชื่อมต่อไม่ได้: ' + err.message;
            } finally {
                this.loading = false;
                this.scrollToBottom();
            }
        },

        sendQuick(text) {
            this.inputMessage = text;
            this.sendMessage();
        },

        clearChat() {
            this.messages = [];
            this.error = null;
            this.totalTokens = 0;
            this.totalResponseTime = 0;
            this.responseCount = 0;
        },

        scrollToBottom() {
            this.$nextTick(() => {
                const container = this.$refs.chatContainer;
                if (container) {
                    container.scrollTop = container.scrollHeight;
                }
            });
        },

        // ========================================
        // 🧪 Deep Prediction Test — รวมเป็น state เดียวกับ chat
        //    เพื่อให้ provider dropdown มีผลทั้ง 2 panel
        // ========================================
        deepForm: {
            name: 'สมหญิง',
            gender: 'female',
            birth_date: '1990-03-15',
            question: '',
            show_prompt: true,
        },
        deepLoading: false,
        deepError: null,
        deepResult: null,

        get maxBirthDate() {
            const d = new Date();
            d.setDate(d.getDate() - 1);
            return d.toISOString().slice(0, 10);
        },

        async runDeepTest() {
            if (this.deepLoading) return;
            this.deepLoading = true;
            this.deepError = null;
            this.deepResult = null;

            try {
                // ใช้ currentProvider จาก state เดียวกัน (dropdown ด้านบน) — ตรงนี้แหละที่ fix bug $root
                const payload = {
                    name: this.deepForm.name || null,
                    gender: this.deepForm.gender || null,
                    birth_date: this.deepForm.birth_date,
                    question: this.deepForm.question,
                    show_prompt: this.deepForm.show_prompt,
                    provider: this.currentProvider || null,
                    model: this.currentModel || null,
                };
                if (this.poolKeyId) {
                    payload.pool_key_id = this.poolKeyId;
                }

                const response = await fetch('{{ route("admin.fortune.playground.test-deep") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(payload)
                });

                const data = await response.json();

                if (data.success) {
                    this.deepResult = data;
                } else {
                    this.deepError = data.error || 'ไม่ทราบสาเหตุ';
                }
            } catch (err) {
                this.deepError = 'เชื่อมต่อไม่ได้: ' + err.message;
            } finally {
                this.deepLoading = false;
            }
        }
    };
}
</script>
@endpush
