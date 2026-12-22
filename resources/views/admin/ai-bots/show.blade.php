@extends('layouts.admin-royal')
@section('title', $bot->display_name ?: $bot->name)

@section('content')
<div x-data="botDetail()">
    <x-royal.page-header :title="$bot->display_name ?: $bot->name" icon="fa-robot" :sub="$bot->name" :back="route('admin.ai-bots.index')">
        <x-royal.status :value="$bot->is_active ? 'active' : 'inactive'" :label="$bot->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
        @if($bot->is_public)<x-royal.status tone="info" icon="fa-globe" label="Public" />@endif
        @if($bot->line_oa_channel_id)<x-royal.status tone="success" icon="fa-comment-dots" label="LINE OA" />@endif
        @if($bot->owner_id === Auth::id())
            <a href="{{ route('admin.knowledge-bases.index', $bot->id) }}" class="tr-btn"><i class="fas fa-book" aria-hidden="true"></i> คลังความรู้</a>
            <a href="{{ route('admin.ai-bots.edit', $bot->id) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
        @endif
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-4">
        <x-royal.kpi label="บทสนทนา" :value="number_format($stats['total_conversations'])" icon="fa-comments" />
        <x-royal.kpi label="ข้อความ" :value="number_format($stats['total_messages'])" icon="fa-paper-plane" />
        <x-royal.kpi label="โทเคนที่ใช้" :value="number_format($stats['total_tokens'])" icon="fa-microchip" />
        <x-royal.kpi label="ค่าใช้จ่ายรวม" :value="'$' . number_format($stats['total_cost'], 4)" icon="fa-dollar-sign" />
    </div>

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <div class="xl:col-span-2 space-y-4 min-w-0">
            <x-royal.card title="ทดสอบ Bot" icon="fa-vial">
                <div x-show="messages.length" x-cloak class="space-y-2 mb-3 overflow-y-auto" style="max-height: 400px;" x-ref="history">
                    <template x-for="(m, i) in messages" :key="i">
                        <div class="rounded-lg p-3 whitespace-pre-line break-words"
                             :class="m.type === 'user' ? 'bg-tr-sunken ml-8' : (m.type === 'error' ? 'bg-tr-danger-soft text-tr-danger mr-8' : 'bg-tr-raised border border-tr-border mr-8')"
                             x-text="m.text"></div>
                    </template>
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    <textarea x-model="testMessage" class="tr-textarea flex-1" style="min-width: 220px;" rows="3" maxlength="1000" placeholder="พิมพ์ข้อความที่ต้องการทดสอบ..." @keydown.ctrl.enter="testBot()"></textarea>
                    <button type="button" class="tr-btn tr-btn-primary" @click="testBot()" :disabled="testing || !testMessage">
                        <i class="fas" :class="testing ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i> ส่ง
                    </button>
                </div>
                <p class="tr-help">กด Ctrl + Enter เพื่อส่งข้อความ</p>
            </x-royal.card>

            @if($bot->system_prompt)
                <x-royal.card title="System Prompt" icon="fa-terminal">
                    <div class="tr-code whitespace-pre-wrap bg-tr-sunken rounded-lg p-4 overflow-y-auto" style="max-height: 420px;">{{ $bot->system_prompt }}</div>
                </x-royal.card>
            @endif
        </div>

        <div class="space-y-4 min-w-0">
            <x-royal.card title="ข้อมูล Bot" icon="fa-circle-info">
                <dl class="tr-dl">
                    @if($bot->description)<div><dt>คำอธิบาย</dt><dd>{{ $bot->description }}</dd></div>@endif
                    <div><dt>AI Provider</dt><dd>{{ $bot->provider?->display_name ?? '-' }}</dd></div>
                    <div><dt>AI Model</dt><dd>{{ $bot->model?->display_name ?? '-' }}</dd></div>
                    <div><dt>เจ้าของ</dt><dd>{{ $bot->owner?->name ?? '-' }}</dd></div>
                    <div><dt>สร้างเมื่อ</dt><dd>{{ $bot->created_at->format('d M Y H:i') }}</dd></div>
                    <div><dt>อัปเดตล่าสุด</dt><dd>{{ $bot->updated_at->diffForHumans() }}</dd></div>
                </dl>
            </x-royal.card>

            <x-royal.card title="พารามิเตอร์และประสิทธิภาพ" icon="fa-sliders">
                <dl class="tr-dl">
                    <div><dt>Temperature</dt><dd class="tr-num">{{ $bot->temperature ?? '0.7' }}</dd></div>
                    <div><dt>Max Tokens</dt><dd class="tr-num">{{ number_format($bot->max_tokens ?? 2000) }}</dd></div>
                    <div><dt>Top P</dt><dd class="tr-num">{{ $bot->top_p ?? '1.0' }}</dd></div>
                    @if($bot->frequency_penalty || $bot->presence_penalty)
                        <div><dt>Frequency Penalty</dt><dd class="tr-num">{{ $bot->frequency_penalty ?? '0' }}</dd></div>
                        <div><dt>Presence Penalty</dt><dd class="tr-num">{{ $bot->presence_penalty ?? '0' }}</dd></div>
                    @endif
                    <div><dt>เวลาตอบเฉลี่ย</dt><dd class="tr-num">{{ number_format($stats['avg_response_time'] ?? 0) }} ms</dd></div>
                    <div><dt>อัตราสำเร็จ</dt><dd class="tr-num">{{ number_format($stats['success_rate'] ?? 0, 1) }}%</dd></div>
                </dl>
            </x-royal.card>

            @if($bot->owner_id === Auth::id())
                <x-royal.card title="การจัดการ" icon="fa-bolt">
                    <div class="grid gap-2">
                        <button type="button" class="tr-btn {{ $bot->is_active ? 'tr-btn-danger-outline' : 'tr-btn-success' }}" @click="send(@js(route('admin.ai-bots.toggle', $bot->id)), 'POST')">
                            <i class="fas fa-power-off" aria-hidden="true"></i> {{ $bot->is_active ? 'ปิดใช้งาน Bot' : 'เปิดใช้งาน Bot' }}
                        </button>
                        <button type="button" class="tr-btn" @click="send(@js(route('admin.ai-bots.duplicate', $bot->id)), 'POST')"><i class="fas fa-copy" aria-hidden="true"></i> คัดลอก Bot</button>
                        <button type="button" class="tr-btn tr-btn-danger" @click="deleting = { name: @js($bot->display_name ?: $bot->name) }"><i class="fas fa-trash" aria-hidden="true"></i> ลบ Bot</button>
                    </div>
                </x-royal.card>
            @endif

            @if($bot->line_oa_channel_id)
                <x-royal.card title="LINE OA" icon="fa-comment-dots">
                    <dl class="tr-dl"><div><dt>Channel ID</dt><dd class="tr-code">{{ $bot->line_oa_channel_id }}</dd></div></dl>
                </x-royal.card>
            @endif
        </div>
    </div>

    @include('admin.ai-bots._delete-dialog')
</div>
@endsection

@push('scripts')
<script>
function botDetail() {
    return {
        testing: false, testMessage: '', messages: [], deleting: null,
        notify(message, type = 'success') { window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } })); },
        add(text, type) {
            this.messages.push({ text, type });
            this.$nextTick(() => { this.$refs.history.scrollTop = this.$refs.history.scrollHeight; });
        },
        async testBot() {
            if (!this.testMessage || this.testing) return;
            this.testing = true;
            const message = this.testMessage;
            this.add(message, 'user');
            this.testMessage = '';
            try {
                const res = await fetch(@js(route('admin.ai-bots.test', $bot->id)), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ message }),
                });
                const data = await res.json();
                if (data.success) this.add(data.message, 'bot');
                else this.add('เกิดข้อผิดพลาด: ' + (data.error || data.message || res.status), 'error');
            } catch (e) {
                this.add('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.testing = false;
        },
        async send(url, method, after = null) {
            try {
                const res = await fetch(url, { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) } });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.success === false) { this.notify(data.error || data.message || 'เกิดข้อผิดพลาด', 'error'); return; }
                this.notify(data.message || 'บันทึกแล้ว');
                const next = data.redirect || after;
                setTimeout(() => next ? window.location.href = next : location.reload(), 900);
            } catch (e) {
                this.notify('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
        },
        confirmDelete() {
            this.deleting = null;
            this.send(@js(route('admin.ai-bots.destroy', $bot->id)), 'DELETE', @js(route('admin.ai-bots.index')));
        },
    };
}
</script>
@endpush
