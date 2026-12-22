@extends('layouts.admin-royal')

@section('title', 'เทคโอเวอร์: ' . ($reading->facebook_user_name ?? 'ไม่ระบุชื่อ'))

@section('content')
{{--
    ห้องแชทเทคโอเวอร์: บทสนทนา + ช่องพิมพ์ (ซ้าย) · สถานะ/ลูกค้า/แบน (ขวา — บนมือถืออยู่บน)
    🔴 live-chat + polling — คง endpoint/payload/interval เดิม
--}}
@php
    $tpPfName = $reading->platform === 'line' ? 'LINE' : ($reading->platform === 'telegram' ? 'Telegram' : 'Facebook Messenger');
    $tpUid = $reading->platform_user_id ?: $reading->facebook_user_id;
    // ป้ายจากระบบมีอีโมจินำหน้า — ตัดออกตอนแสดง
    $tpClean = fn ($t) => trim((string) preg_replace('/[\p{So}\p{Sk}\x{FE0F}\x{200D}]+/u', '', (string) $t));
    $tpLogs = $reading->takeoverLogs->sortBy([['created_at', 'asc'], ['id', 'asc']]);
@endphp
<div x-data="takeoverPanel({
        readingId: {{ $reading->id }},
        isActive: {{ $reading->isAdminTakenOver() ? 'true' : 'false' }},
        remainingSeconds: {{ $reading->takeoverRemainingSeconds() }},
        defaultMinutes: {{ $settings->getTakeoverDefaultMinutes() }},
        statusUrl: @js(route('admin.fortune.takeover.status', $reading)),
        takeoverUrl: @js(route('admin.fortune.takeover.takeover', $reading)),
        resumeUrl: @js(route('admin.fortune.takeover.resume', $reading)),
        extendUrl: @js(route('admin.fortune.takeover.extend', $reading)),
        sendMessageUrl: @js(route('admin.fortune.takeover.send-message', $reading)),
        csrfToken: @js(csrf_token()),
     })"
     x-init="init()">

<x-royal.page-header :title="$reading->facebook_user_name ?? 'ไม่ระบุชื่อ'" icon="fa-headset" :back="route('admin.fortune.takeover.index')"
                     :sub="$tpPfName.' · '.$tpUid.($reading->bill_reference ? ' · บิล '.$reading->bill_reference : '')" />

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    {{-- ===== ควบคุมและข้อมูลลูกค้า ===== --}}
    <div class="space-y-4 min-w-0 xl:order-2">
        <section class="tr-card">
            <div class="tr-card-h">
                <i class="fas fa-headset" aria-hidden="true"></i>
                <h2 x-text="isActive ? 'กำลังเทคโอเวอร์' : 'AI กำลังทำงาน'">{{ $reading->isAdminTakenOver() ? 'กำลังเทคโอเวอร์' : 'AI กำลังทำงาน' }}</h2>
            </div>
            <div class="tr-card-body space-y-3">
                <template x-if="isActive">
                    <div class="tr-total">
                        <span class="text-tr-muted">เวลาที่เหลือ</span>
                        <b x-text="formatRemaining()"></b>
                    </div>
                </template>
                <template x-if="! isActive">
                    <p class="tr-hint">กดปุ่มด้านล่างเพื่อเทคโอเวอร์ AI จะหยุดตอบให้แอดมินคุยเอง</p>
                </template>

                <template x-if="! isActive">
                    <div class="space-y-3">
                        <div>
                            <label class="tr-label" for="tk-minutes">ระยะเวลา (นาที)</label>
                            <input id="tk-minutes" type="number" x-model.number="minutesInput" min="1" max="1440" class="tr-input">
                        </div>
                        <button type="button" @click="doTakeover()" :disabled="busy" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-hand" aria-hidden="true"></i> เทคโอเวอร์ — หยุด AI</button>
                    </div>
                </template>

                <template x-if="isActive">
                    <div class="space-y-3">
                        <div class="flex gap-2">
                            <input type="number" x-model.number="extendInput" min="1" max="1440" placeholder="นาที" aria-label="จำนวนนาทีที่ต่อ" class="tr-input flex-1 min-w-0">
                            <button type="button" @click="doExtend()" :disabled="busy" class="tr-btn"><i class="fas fa-clock" aria-hidden="true"></i> ต่อเวลา</button>
                        </div>
                        <form @submit.prevent="doResume()" data-confirm="ให้ AI กลับมาทำงานตอนนี้?">
                            <button type="submit" :disabled="busy" class="tr-btn tr-btn-block"><i class="fas fa-robot" aria-hidden="true"></i> ให้ AI กลับมาทำงาน</button>
                        </form>
                    </div>
                </template>

                <div x-show="flashMessage" x-transition x-cloak class="tr-alert" :class="flashType === 'success' ? 'is-success' : 'is-danger'" style="white-space:pre-line;" role="status">
                    <span x-text="flashMessage"></span>
                </div>
            </div>
        </section>

        <section class="tr-card">
            <div class="tr-card-h"><i class="fas fa-user" aria-hidden="true"></i><h2>ข้อมูลลูกค้า</h2></div>
            <div class="tr-card-body">
                {{-- (2026-09-13) ป้ายชุดเดียวกับ Warroom — รหัสดิบอยู่ใน title --}}
                @php $takeoverStageDetail = \App\Support\FortuneFunnelStage::detail($reading); @endphp
                <dl class="tr-dl">
                    <div><dt>สถานะบทสนทนา</dt><dd title="{{ $reading->conversation_status }}">{{ $tpClean(\App\Support\FortuneFunnelStage::label($reading)) }}@if($takeoverStageDetail)<span class="block tr-hint">{{ $tpClean($takeoverStageDetail) }}</span>@endif</dd></div>
                    @if($reading->birth_date)<div><dt>วันเกิด</dt><dd>{{ $reading->birth_date->format('d/m/Y') }}</dd></div>@endif
                    @if($reading->is_paid)<div><dt>ชำระแล้ว</dt><dd class="tr-num">฿{{ number_format($reading->amount_paid, 2) }}</dd></div>@endif
                    <div><dt>สร้างเมื่อ</dt><dd>{{ $reading->created_at->format('d/m/Y H:i') }}</dd></div>
                    @if($reading->takeoverAdmin)
                        <div><dt>เทคโอเวอร์ล่าสุดโดย</dt><dd>{{ $reading->takeoverAdmin->name }}
                            @if($reading->admin_takeover_reason)
                                <span class="block tr-hint">เหตุผล: {{ match($reading->admin_takeover_reason) { 'manual' => 'กดเทคเอง', 'auto_reply' => 'แอดมินพิมพ์ตอบ', 'customer_request' => 'ลูกค้าขอ', default => $reading->admin_takeover_reason } }}</span>
                            @endif
                        </dd></div>
                    @endif
                </dl>
            </div>
        </section>

        {{-- 🚫 (2026-05-23) แบน user — พับไว้ กันกดพลาด --}}
        <details class="tr-card">
            <summary class="tr-card-h pb-3 cursor-pointer"><i class="fas fa-ban" aria-hidden="true"></i><h2 class="text-tr-danger">แบน user คนนี้</h2></summary>
            <form method="POST" action="{{ route('admin.fortune.takeover.ban', $reading) }}" class="tr-card-body space-y-3" data-once
                  data-confirm="ยืนยันการแบน user คนนี้?" data-confirm-tone="danger" data-confirm-ok="ยืนยันแบน">
                @csrf
                <input type="hidden" name="from" value="show">
                <p class="tr-hint">บอทจะไม่ตอบ user คนนี้อีก (admin ยังคุยผ่าน Page Inbox / LINE OA ได้)</p>
                <div>
                    <label class="tr-label" for="ban-duration">ระยะเวลาแบน</label>
                    <select id="ban-duration" name="duration" class="tr-select">
                        @foreach(['10m' => '10 นาที — เตือนสั้นๆ', '1h' => '1 ชั่วโมง', '24h' => '24 ชั่วโมง', '7d' => '7 วัน', 'permanent' => 'ถาวร'] as $v => $l)
                            <option value="{{ $v }}" @selected($v === 'permanent')>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-ban" aria-hidden="true"></i> ยืนยันแบน user คนนี้</button>
            </form>
        </details>
    </div>

    {{-- ===== ห้องแชท ===== --}}
    <div class="xl:col-span-2 xl:order-1 space-y-4 min-w-0">
        <section class="tr-card flex flex-col">
            <div class="tr-card-h pb-3"><i class="fas fa-comments" aria-hidden="true"></i><h2>บทสนทนาและประวัติเทคโอเวอร์</h2></div>
            <div x-ref="chat" class="overflow-y-auto border-t border-tr-border px-4 md:px-5 py-4 space-y-3" style="height:clamp(280px, calc(100vh - 500px), 720px);">
                @if(! empty($reading->questions))
                    <div class="mr-auto max-w-[85%] rounded-xl border border-tr-border px-4 py-3">
                        <span class="block tr-hint">คำถามของลูกค้า</span>
                        <ul class="list-disc pl-5">
                            @foreach($reading->questions as $question)
                                <li class="break-words">{{ is_string($question) ? $question : json_encode($question, JSON_UNESCAPED_UNICODE) }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @foreach(['basic_response' => 'คำทำนายพื้นฐาน', 'deep_response' => 'คำทำนายเชิงลึก'] as $tpField => $tpTitle)
                    @if($reading->{$tpField})
                        <details class="ml-auto max-w-[85%] rounded-xl border border-tr-gold-line px-4 py-3">
                            <summary class="cursor-pointer font-semibold"><i class="fas fa-wand-magic-sparkles text-tr-gold-ink" aria-hidden="true"></i> {{ $tpTitle }}</summary>
                            <div class="mt-2 break-words" style="white-space:pre-wrap;">{{ $reading->{$tpField} }}</div>
                        </details>
                    @endif
                @endforeach

                @foreach($tpLogs as $log)
                    @if($log->message)
                        <div class="ml-auto max-w-[85%] rounded-xl border border-tr-gold-line px-4 py-3">
                            <span class="block tr-hint">{{ $log->user?->name ?? 'ระบบ' }} · {{ $tpClean($log->getActionLabel()) }} · {{ $log->created_at->format('d/m/Y H:i') }} น.</span>
                            <div class="break-words" style="white-space:pre-wrap;">{{ $log->message }}</div>
                        </div>
                    @else
                        <p class="tr-hint text-center">
                            {{ $tpClean($log->getActionLabel()) }} · {{ $log->user?->name ?? 'ระบบ' }}@if($log->reason) · {{ $tpClean($log->getReasonLabel()) }}@endif @if($log->duration_minutes) · {{ $log->duration_minutes }} นาที @endif · {{ $log->created_at->format('d/m/Y H:i') }} น.
                        </p>
                    @endif
                @endforeach

                <template x-for="(m, i) in sent" :key="i">
                    <div class="ml-auto max-w-[85%] rounded-xl border border-tr-gold-line px-4 py-3">
                        <span class="block tr-hint">เพิ่งส่ง</span>
                        <div class="break-words" style="white-space:pre-wrap;" x-text="m"></div>
                    </div>
                </template>

                @if(empty($reading->questions) && ! $reading->basic_response && ! $reading->deep_response && $tpLogs->isEmpty())
                    <div x-show="sent.length === 0"><x-royal.empty icon="fa-comments" title="ยังไม่มีข้อความ" /></div>
                @endif
            </div>

            <div class="border-t border-tr-gold-line p-4 md:px-5 space-y-2">
                <textarea x-model="messageText" rows="3" class="tr-textarea" aria-label="ข้อความถึงลูกค้า" placeholder="พิมพ์ข้อความที่อยากส่ง..."></textarea>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="tr-hint flex-1 min-w-[220px]">ส่งผ่าน {{ $tpPfName }} — ถ้ายังไม่ได้เทคโอเวอร์ ระบบจะเทคโอเวอร์ให้อัตโนมัติก่อนส่ง · <span x-text="`${messageText.length} / 2000`"></span></p>
                    <button type="button" @click="doSendMessage()" :disabled="busy || messageText.trim().length === 0 || messageText.length > 2000" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งข้อความ</button>
                </div>
            </div>
        </section>
    </div>
</div>
</div>
@endsection

@push('scripts')
{{--
    Alpine Component — ⚠️ คง logic การส่ง/รับข้อความ (endpoint/payload/poll 15s/countdown 1s)
--}}
<script>
function takeoverPanel(config) {
    return {
        // State
        isActive: config.isActive,
        remainingSeconds: config.remainingSeconds,
        minutesInput: config.defaultMinutes,
        extendInput: 15,
        messageText: '',
        sent: [],
        busy: false,
        flashMessage: '',
        flashType: 'success',
        pollTimer: null,
        countdownTimer: null,

        // URLs
        statusUrl: config.statusUrl,
        takeoverUrl: config.takeoverUrl,
        resumeUrl: config.resumeUrl,
        extendUrl: config.extendUrl,
        sendMessageUrl: config.sendMessageUrl,
        csrfToken: config.csrfToken,

        init() {
            // เปิดมาให้เห็นข้อความล่าสุดก่อน
            this.$nextTick(() => { if (this.$refs.chat) this.$refs.chat.scrollTop = this.$refs.chat.scrollHeight; });

            // นับถอยหลังทุก 1 วิ
            this.countdownTimer = setInterval(() => {
                if (this.isActive && this.remainingSeconds > 0) {
                    this.remainingSeconds--;
                    if (this.remainingSeconds <= 0) {
                        this.refreshStatus();
                    }
                }
            }, 1000);

            // Poll server ทุก 15 วิ (กรณีแอดมินคนอื่นเทคเอง/AI reply)
            this.pollTimer = setInterval(() => this.refreshStatus(), 15000);

            // Alpine 3 cleanup — เรียกเมื่อ component teardown (SPA/Livewire nav, page unload)
            const self = this;
            this.$cleanup = () => {
                if (self.countdownTimer) clearInterval(self.countdownTimer);
                if (self.pollTimer) clearInterval(self.pollTimer);
            };
            // Fallback สำหรับกรณี full page reload
            window.addEventListener('beforeunload', this.$cleanup, { once: true });
        },

        formatRemaining() {
            const s = Math.max(0, this.remainingSeconds);
            const m = Math.floor(s / 60);
            const sec = s % 60;
            return `${m}:${String(sec).padStart(2, '0')}`;
        },

        async refreshStatus() {
            try {
                const res = await fetch(this.statusUrl);
                const data = await res.json();
                this.isActive = data.is_active;
                this.remainingSeconds = data.remaining_seconds;
            } catch (e) {
                console.error('status fetch failed', e);
            }
        },

        flash(message, type = 'success') {
            this.flashMessage = message;
            this.flashType = type;
            setTimeout(() => this.flashMessage = '', 4000);
        },

        async postJson(url, body = {}) {
            this.busy = true;
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(body),
                });
                const data = await res.json();
                if (! res.ok) {
                    throw new Error(data.message || 'เกิดข้อผิดพลาด');
                }
                return data;
            } finally {
                this.busy = false;
            }
        },

        async doTakeover() {
            try {
                const data = await this.postJson(this.takeoverUrl, { minutes: this.minutesInput });
                this.isActive = true;
                this.remainingSeconds = data.data.remaining_seconds;
                this.flash(data.message);
            } catch (e) {
                this.flash(e.message, 'error');
            }
        },

        async doResume() {
            try {
                const data = await this.postJson(this.resumeUrl);
                this.isActive = false;
                this.remainingSeconds = 0;
                this.flash(data.message);
            } catch (e) {
                this.flash(e.message, 'error');
            }
        },

        async doExtend() {
            try {
                const data = await this.postJson(this.extendUrl, { minutes: this.extendInput });
                this.remainingSeconds = data.data.remaining_seconds;
                this.flash(data.message);
            } catch (e) {
                this.flash(e.message, 'error');
            }
        },

        async doSendMessage() {
            const msg = this.messageText.trim();
            if (! msg) return;
            try {
                const data = await this.postJson(this.sendMessageUrl, { message: msg });
                this.sent.push(msg);
                this.$nextTick(() => { if (this.$refs.chat) this.$refs.chat.scrollTop = this.$refs.chat.scrollHeight; });
                this.messageText = '';
                // อัพเดต state (ส่งข้อความจะเทคโอเวอร์อัตโนมัติถ้ายังไม่ active)
                await this.refreshStatus();
                this.flash(data.message);
            } catch (e) {
                this.flash(e.message, 'error');
            }
        },

        destroy() {
            if (this.pollTimer) clearInterval(this.pollTimer);
            if (this.countdownTimer) clearInterval(this.countdownTimer);
        },
    };
}
</script>
@endpush
