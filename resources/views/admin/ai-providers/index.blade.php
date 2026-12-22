@extends('layouts.admin-royal')

@section('title', 'AI Providers')

@section('content')
@php
    // ส่งให้ JS เฉพาะค่าที่จำเป็น — ห้าม json ทั้งโมเดล เพราะ config มี API key เต็ม
    $forJs = $providers->keyBy('id')->map(fn ($p) => [
        'display_name' => $p->display_name,
        'api_endpoint' => $p->api_endpoint,
        'is_active' => $p->is_active,
        'has_key' => ! empty($p->config['api_key']),
        'models' => $p->models->map(fn ($m) => ['id' => $m->id, 'display_name' => $m->display_name, 'is_active' => $m->is_active])->values(),
    ]);
@endphp
<div x-data="aiDashboard()">
    <x-royal.page-header title="AI Providers" icon="fa-brain" sub="จัดการผู้ให้บริการ โมเดล และทดสอบการทำงาน">
        <button type="button" class="tr-btn" @click="location.reload()"><i class="fas fa-rotate" aria-hidden="true"></i> รีเฟรช</button>
        <a href="{{ route('admin.ai-monitoring.index') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> Monitoring</a>
    </x-royal.page-header>

    @if($providers->count() > 0)
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-4">
            <x-royal.kpi label="ผู้ให้บริการทั้งหมด" :value="$providers->count()" icon="fa-server" />
            <x-royal.kpi label="เปิดใช้งาน" :value="$providers->where('is_active', true)->count()" icon="fa-circle-check" tone="success" />
            <x-royal.kpi label="โมเดลทั้งหมด" :value="$providers->sum(fn ($p) => $p->models->count())" icon="fa-robot" />
            <x-royal.kpi label="ตั้งค่า API Key แล้ว" :value="$providers->filter(fn ($p) => ! empty($p->config['api_key']))->count()" icon="fa-key" tone="info" />
        </div>

        <div class="grid 2xl:grid-cols-2 gap-4 items-start">
            @foreach($providers as $provider)
            <article class="tr-card tr-card-body min-w-0" x-data="{ open: false }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="tr-page-ic overflow-hidden" aria-hidden="true">
                            @php($logo = $providerLogos[$provider->name] ?? $provider->config['logo_url'] ?? null)
                            @if($logo)
                                {{-- พื้นขาวคงที่: โลโก้แบรนด์เป็นสีดำ ต้องเห็นในโหมดมืดด้วย --}}
                                <span class="w-full h-full grid place-items-center rounded-lg p-1 bg-white">
                                    <img src="{{ $logo }}" alt="" class="max-w-full max-h-full" onerror="this.parentElement.outerHTML='<i class=&quot;fas fa-cloud&quot;></i>'">
                                </span>
                            @else
                                <i class="fas {{ $provider->provider_type === 'cloud' ? 'fa-cloud' : 'fa-server' }}"></i>
                            @endif
                        </span>
                        <div class="min-w-0">
                            <h2 class="m-0 text-lg font-semibold">{{ $provider->display_name }}</h2>
                            <div class="flex flex-wrap items-center gap-2 tr-hint">
                                <span class="tr-pill">{{ strtoupper($provider->provider_type) }}</span>
                                <span>{{ $provider->models->count() }} โมเดล · เปิดอยู่ {{ $provider->models->where('is_active', true)->count() }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="checkbox" class="tr-switch" :checked="providers[{{ $provider->id }}].is_active" @checked($provider->is_active)
                               @change.prevent="toggleProvider({{ $provider->id }}, $el)" aria-label="เปิด/ปิด {{ $provider->display_name }}">
                        <button type="button" class="tr-btn" @click="testConnection({{ $provider->id }})" title="ทดสอบการเชื่อมต่อ" aria-label="ทดสอบการเชื่อมต่อ"><i class="fas fa-plug" aria-hidden="true"></i></button>
                        @if($provider->models->where('is_active', true)->count() > 0)
                            <button type="button" class="tr-btn" @click="openTestChat({{ $provider->id }})" title="ทดสอบแชท" aria-label="ทดสอบแชท"><i class="fas fa-comments" aria-hidden="true"></i></button>
                        @endif
                        <button type="button" class="tr-btn" @click="openConfig({{ $provider->id }})"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า</button>
                    </div>
                </div>

                <dl class="tr-dl mt-3">
                    <div><dt>API Endpoint</dt><dd class="tr-code">{{ $provider->api_endpoint ?? 'N/A' }}</dd></div>
                    <div><dt>API Key</dt><dd>
                        @if(! empty($provider->config['api_key']))
                            <x-royal.status tone="success" icon="fa-circle-check" label="ตั้งค่าแล้ว" />
                        @elseif($provider->provider_type === 'self-hosted')
                            <x-royal.status tone="info" icon="fa-circle-info" label="ไม่ต้องใช้" />
                        @else
                            <x-royal.status tone="danger" icon="fa-circle-xmark" label="ยังไม่ได้ตั้งค่า" />
                        @endif
                    </dd></div>
                    <div><dt>ราคา</dt><dd>
                        @if($provider->provider_type === 'self-hosted')
                            ฟรี (Self-hosted)
                        @elseif(isset($provider->pricing['input']))
                            ${{ $provider->pricing['input'] ?? 0 }}/{{ $provider->pricing['output'] ?? 0 }} per 1M
                        @else
                            -
                        @endif
                    </dd></div>
                </dl>

                <button type="button" class="tr-btn tr-btn-ghost mt-2" @click="open = !open" :aria-expanded="open">
                    <i class="fas" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
                    โมเดล ({{ $provider->models->count() }})
                </button>
                <div x-show="open" x-cloak>
                    @forelse($provider->models as $model)
                        <div class="flex items-center justify-between gap-3 py-3 border-t border-tr-line">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <b>{{ $model->display_name }}</b>
                                    @if($model->supports_vision)<span class="tr-pill"><i class="fas fa-eye" aria-hidden="true"></i>Vision</span>@endif
                                    @if($model->supports_functions)<span class="tr-pill"><i class="fas fa-code" aria-hidden="true"></i>Functions</span>@endif
                                </div>
                                <div class="tr-code text-tr-muted">{{ $model->model_identifier }}</div>
                                @if($model->description)<div class="tr-hint">{{ Str::limit($model->description, 100) }}</div>@endif
                                <div class="tr-hint">
                                    @if($model->context_window){{ number_format($model->context_window) }} context @endif
                                    @if($model->max_output_tokens)· {{ number_format($model->max_output_tokens) }} max output @endif
                                </div>
                            </div>
                            <input type="checkbox" class="tr-switch" @checked($model->is_active) @change.prevent="toggleModel({{ $model->id }}, $el)" aria-label="เปิด/ปิด {{ $model->display_name }}">
                        </div>
                    @empty
                        <x-royal.empty title="ไม่มีโมเดล" />
                    @endforelse
                </div>
            </article>
            @endforeach
        </div>
    @else
        <x-royal.card>
            <x-royal.empty title="ยังไม่มี AI Providers" text="รันคำสั่งนี้เพื่อเพิ่มผู้ให้บริการ" icon="fa-robot">
                <code class="tr-code bg-tr-sunken rounded-lg px-4 py-3 inline-block">php artisan db:seed --class=AiProvidersSeeder</code>
            </x-royal.empty>
        </x-royal.card>
    @endif

    {{-- ตั้งค่า Provider --}}
    <div class="tr-modal" x-show="config.show" x-cloak @keydown.escape.window="config.show = false" @click.self="config.show = false">
        <form class="tr-modal-box" @submit.prevent="saveConfig()" role="dialog" aria-modal="true" aria-label="ตั้งค่า Provider">
            <div class="tr-modal-h"><i class="fas fa-gear" aria-hidden="true"></i><h2>ตั้งค่า <span x-text="config.name"></span></h2></div>
            <div class="tr-modal-b space-y-4">
                <div>
                    <label class="tr-label" for="cfg-endpoint">API Endpoint</label>
                    <input id="cfg-endpoint" type="url" x-model="config.api_endpoint" class="tr-input" placeholder="https://api.example.com">
                </div>
                <div>
                    <label class="tr-label" for="cfg-key">API Key</label>
                    <input id="cfg-key" type="password" x-model="config.api_key" class="tr-input" autocomplete="new-password"
                           :placeholder="config.has_key ? 'ตั้งไว้แล้ว — เว้นว่างเพื่อใช้ค่าเดิม' : 'sk-...'">
                </div>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="config.show = false">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
            </div>
        </form>
    </div>

    {{-- ทดสอบแชท --}}
    <div class="tr-modal" x-show="chat.show" x-cloak @keydown.escape.window="chat.show = false" @click.self="chat.show = false">
        <div class="tr-modal-box" style="width: min(600px, 100%);" role="dialog" aria-modal="true" aria-label="ทดสอบ AI Chat">
            <div class="tr-modal-h">
                <i class="fas fa-comments" aria-hidden="true"></i>
                <h2>ทดสอบแชท · <span x-text="chat.name"></span></h2>
                <button type="button" class="tr-btn tr-btn-ghost" @click="chat.show = false" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="tr-modal-b space-y-3">
                <select x-model="chat.model" class="tr-select" aria-label="เลือกโมเดล">
                    <option value="">เลือก Model</option>
                    <template x-for="m in chat.models" :key="m.id"><option :value="m.id" x-text="m.display_name" :selected="m.id == chat.model"></option></template>
                </select>
                <div class="overflow-y-auto space-y-2 bg-tr-sunken rounded-lg p-3" style="height: 300px;" x-ref="messages">
                    <template x-for="(msg, i) in chat.messages" :key="i">
                        <div class="rounded-lg p-3 whitespace-pre-line break-words border border-tr-border"
                             :class="msg.role === 'user' ? 'bg-tr-raised ml-8' : (msg.role === 'error' ? 'bg-tr-danger-soft text-tr-danger mr-8' : 'bg-tr-surface mr-8')">
                            <span x-text="msg.content"></span>
                            <span class="block tr-hint" x-show="msg.meta" x-text="msg.meta"></span>
                        </div>
                    </template>
                    <p class="tr-hint m-0" x-show="chat.loading"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังรอคำตอบ...</p>
                </div>
                <form class="flex gap-2" @submit.prevent="sendTestMessage()">
                    <input type="text" x-model="chat.input" class="tr-input" placeholder="พิมพ์ข้อความทดสอบ..." maxlength="1000" :disabled="chat.loading">
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="chat.loading || !chat.model" aria-label="ส่ง"><i class="fas fa-paper-plane" aria-hidden="true"></i></button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function aiDashboard() {
    return {
        providers: @js($forJs->isEmpty() ? (object) [] : $forJs),
        config: { show: false, id: null, name: '', api_endpoint: '', api_key: '', has_key: false },
        chat: { show: false, id: null, name: '', models: [], model: '', messages: [], input: '', loading: false },

        notify(message, type = 'success') { window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } })); },
        async post(url, body) {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                body: body ? JSON.stringify(body) : undefined,
            });
            return res.json();
        },

        async toggle(url, el, apply) {
            try {
                const data = await this.post(url);
                if (!data.success) throw new Error(data.message);
                el.checked = data.is_active;
                apply(data.is_active);
                this.notify(data.message);
            } catch (e) {
                el.checked = !el.checked;
                this.notify('เกิดข้อผิดพลาด', 'error');
            }
        },
        toggleProvider(id, el) { this.toggle(`/admin/ai-providers/${id}/toggle`, el, (on) => this.providers[id].is_active = on); },
        toggleModel(id, el) {
            this.toggle(`/admin/ai-providers/models/${id}/toggle`, el, (on) => {
                Object.values(this.providers).forEach((p) => p.models.forEach((m) => { if (m.id === id) m.is_active = on; }));
            });
        },

        async testConnection(id) {
            this.notify('กำลังทดสอบการเชื่อมต่อ...', 'info');
            try {
                const data = await this.post(`/admin/ai-providers/${id}/test`);
                this.notify(data.message, data.success ? 'success' : 'error');
            } catch (e) {
                this.notify('เกิดข้อผิดพลาด', 'error');
            }
        },

        openConfig(id) {
            const p = this.providers[id];
            this.config = { show: true, id, name: p.display_name, api_endpoint: p.api_endpoint || '', api_key: '', has_key: p.has_key };
        },
        async saveConfig() {
            // ส่งเฉพาะช่องที่กรอก: ค่าว่างจะไม่ผ่านการตรวจ และ key ว่าง = ใช้ค่าเดิม
            const body = {};
            if (this.config.api_endpoint) body.api_endpoint = this.config.api_endpoint;
            if (this.config.api_key) body.api_key = this.config.api_key;
            try {
                const data = await this.post(`/admin/ai-providers/${this.config.id}/config`, body);
                if (!data.success) { this.notify(data.message || 'บันทึกไม่สำเร็จ', 'error'); return; }
                this.notify(data.message);
                this.config.show = false;
                setTimeout(() => location.reload(), 1200);
            } catch (e) {
                this.notify('เกิดข้อผิดพลาด', 'error');
            }
        },

        openTestChat(id) {
            const p = this.providers[id];
            const models = p.models.filter((m) => m.is_active);
            this.chat = { show: true, id, name: p.display_name, models, model: models[0]?.id || '', messages: [], input: '', loading: false };
        },
        scrollChat() { this.$nextTick(() => { this.$refs.messages.scrollTop = this.$refs.messages.scrollHeight; }); },
        async sendTestMessage() {
            const message = this.chat.input.trim();
            if (!message || !this.chat.model || this.chat.loading) return;
            this.chat.messages.push({ role: 'user', content: message });
            this.chat.input = '';
            this.chat.loading = true;
            this.scrollChat();
            try {
                const data = await this.post(`/admin/ai-providers/${this.chat.id}/test-chat`, { message, model_id: this.chat.model });
                this.chat.messages.push(data.success
                    ? { role: 'ai', content: data.response, meta: `${data.model} · ${data.response_time_ms}ms · ${data.usage?.total_tokens || 0} tokens` }
                    : { role: 'error', content: data.message || 'ไม่สำเร็จ' });
            } catch (e) {
                this.chat.messages.push({ role: 'error', content: 'เกิดข้อผิดพลาดในการเชื่อมต่อ' });
            }
            this.chat.loading = false;
            this.scrollChat();
        },
    };
}
</script>
@endpush
