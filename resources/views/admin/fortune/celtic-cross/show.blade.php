{{-- Celtic Cross — รายละเอียด reading · โครง "รายละเอียด" --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
@php
    $pickedCount = $reading->getCelticPickedCount();
    $allPicked = $pickedCount >= 10;
    // 🔲 ป้ายขั้นชุดเดียวกับ Warroom แทนรหัสดิบ
    $stageLabel = \App\Support\FortuneFunnelStage::meta(\App\Support\FortuneFunnelStage::of($reading))['label'];
    $stageDetail = \App\Support\FortuneFunnelStage::detail($reading);

    // ⏰ เวลาคงเหลือของ Pro Session ปัจจุบัน
    $proActive = (bool) $reading->getConversationState('pro_session_active', false);
    $proStartedAt = $reading->getConversationState('pro_session_started_at');
    $proWindowMin = (int) $reading->getConversationState('pro_session_window_minutes', $settings->celtic_cross_qa_window_minutes ?? 15);
    $proRemainingMin = 0;
    if ($proActive && ! empty($proStartedAt)) {
        try {
            $elapsed = (int) \Carbon\Carbon::parse($proStartedAt)->diffInMinutes(now(), true);
            $proRemainingMin = max(0, $proWindowMin - $elapsed);
        } catch (\Throwable $e) {
            $proRemainingMin = 0;
        }
    }
    $proLive = $proActive && $proRemainingMin > 0;

    $askAiUrl = route('admin.fortune.celtic-cross.ask-ai', $reading);
    // 🪬 โหมดคุณไสย์ — master setting + สถานะของ reading นี้
    $bmCurrent = (bool) $reading->getConversationState('black_magic_mode', false);

    $received = $reading->amount_received;
    $billed = $reading->amount_paid;
@endphp

<x-royal.page-header :title="'Celtic Cross #'.$reading->id" icon="fa-clover" :sub="($reading->bill_reference ?? '-').' · '.($reading->facebook_user_name ?? '-')"
    :back="route('admin.fortune.celtic-cross.index')">
    <x-royal.status :tone="$reading->is_paid ? 'success' : 'warning'" :icon="$reading->is_paid ? 'fa-circle-check' : 'fa-clock'" :label="$reading->is_paid ? 'ชำระแล้ว' : 'รอชำระ'" />
    @if($reading->celtic_summary_image_path)
        <a href="{{ asset('storage/'.$reading->celtic_summary_image_path) }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-image" aria-hidden="true"></i> เปิดภาพ Spread</a>
    @endif
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
        {{-- 🤖 Admin Ask AI — sync เห็นผลในหน้านี้ --}}
        @if($reading->is_paid && $allPicked)
            @php
                $totalQuestionsAsked = $reading->celticQuestions()->count();
                $customerCanStillAsk = $reading->canAskMoreCeltic();
                $bmGateOn = (bool) (\App\Models\FortuneTellingSetting::getSettings()->enable_celtic_black_magic_mode ?? true);
            @endphp
            <x-royal.card title="Admin Ask AI" icon="fa-robot" hint="พิมพ์คำถาม → AI ทำนาย (30-60 วินาที) → ส่งให้ลูกค้าและแสดงผลที่นี่">
                <x-slot:actions>
                    <a href="{{ route('admin.fortune.debug-tools.index') }}" target="_blank" class="tr-btn tr-btn-sm"><i class="fas fa-bug" aria-hidden="true"></i> Debug Tools</a>
                </x-slot:actions>
                <div x-data="adminAskAi()">
                    <p class="tr-hint mb-3">ถามมาแล้ว {{ $totalQuestionsAsked }} ครั้ง @if(! $customerCanStillAsk) · ลูกค้าใช้ quota หมด/เลยเวลา (แอดมินใช้ได้) @endif</p>
                    <form @submit.prevent="run()" class="space-y-3"
                          :data-confirm="'ยืนยันส่งคำถามให้ AI ทำนาย?\n\nคำถาม: ' + question.substring(0, 200) + '\n\nไม่ตัดโควต้าลูกค้า\nAI สำเร็จ ส่งให้ลูกค้าทาง LINE/FB อัตโนมัติ\nรอ 30-60 วินาที'"
                          data-confirm-ok="ส่งให้ AI">
                        <div>
                            <label class="tr-label" for="f-q">คำถามที่จะส่งให้ AI ทำนาย (สูงสุด 1000 ตัวอักษร)</label>
                            <textarea id="f-q" x-model="question" :disabled="running" rows="3" maxlength="1000" class="tr-textarea" placeholder="เช่น: ความรักของฉันในเดือนนี้จะเป็นอย่างไร?"></textarea>
                        </div>
                        @if($bmGateOn)
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" x-model="blackMagicMode">
                                <span>
                                    <span class="block font-semibold">โหมดดูคุณไสย์ / มนต์ดำ</span>
                                    <span class="tr-help block">เปิด = AI ล็อกคำตอบเทเรื่องของ/คุณไสย์ 100% ทั้งรอบ (โดนอะไร/ใครทำ/วิธีแก้ ตรงตามไพ่ ไม่มั่ว ไม่ตอบหมวดอื่น) — ติดถาวรกับบิลนี้จนปิด ใช้กับคำถามที่ลูกค้าถามเองด้วย</span>
                                </span>
                            </label>
                        @endif
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span class="tr-hint"><span x-text="question.length">0</span>/1000 ตัวอักษร · ไม่ตัดโควต้าลูกค้า · AI ใช้บริบทไพ่ 10 ใบ</span>
                            <button type="submit" class="tr-btn tr-btn-primary" :disabled="running || question.trim().length < 3">
                                <i class="fas" :class="running ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i>
                                <span x-text="running ? 'AI กำลังทำนาย... ' + elapsedDisplay : 'ส่งให้ AI ทำนาย + แจ้งลูกค้า'"></span>
                            </button>
                        </div>
                    </form>

                    <div x-show="result" x-cloak class="tr-alert mt-4" :class="result?.success ? 'is-success' : 'is-danger'">
                        <i class="fas" :class="result?.success ? 'fa-circle-check' : 'fa-circle-xmark'" aria-hidden="true"></i>
                        <div>
                            <strong x-text="result?.success ? 'AI ทำนายสำเร็จ' : 'ล้มเหลว'"></strong>
                            <div class="tr-hint">
                                <span x-show="result?.sequence">Q<span x-text="result?.sequence"></span> · </span>
                                <span x-show="result?.ai_provider"><span x-text="result?.ai_provider"></span> / <span x-text="result?.ai_model"></span> · </span>
                                <span x-show="result?.tokens_used"><span x-text="result?.tokens_used"></span> tokens · </span>
                                <span x-show="result?.elapsed_ms"><span x-text="result?.elapsed_ms"></span>ms · </span>
                                <span x-text="result?.pushed ? 'ส่งถึงลูกค้าแล้ว' : 'ยังไม่ได้ส่งถึงลูกค้า'"></span>
                            </div>
                            <p x-show="result?.message"><strong>Error:</strong> <span x-text="result?.message"></span></p>
                            <div x-show="result?.response_full">
                                <p class="mt-2 font-semibold">คำตอบที่ส่งให้ลูกค้า:</p>
                                <p class="whitespace-pre-wrap" x-text="result?.response_full"></p>
                            </div>
                        </div>
                    </div>
                </div>
            </x-royal.card>
        @endif

        <x-royal.card title="ไพ่ทั้ง 10 ใบ" icon="fa-clone">
            @if(empty($cards))
                <x-royal.empty title="ยังไม่ได้เลือกไพ่" />
            @else
                <div class="grid grid-cols-2 md:grid-cols-3 2xl:grid-cols-5 gap-3">
                    @for($pos = 1; $pos <= 10; $pos++)
                        @php $card = $cards[$pos] ?? null; @endphp
                        <div class="rounded-xl border border-tr-border p-3 text-center">
                            <p class="tr-hint">[{{ $pos }}] {{ $positions[$pos]['name'] ?? '?' }}</p>
                            @if($card)
                                @if(! empty($card['image_url']))
                                    <img src="{{ $card['image_url'] }}" alt="{{ $card['card_name_th'] ?? '' }}" class="mx-auto my-2 rounded-lg" style="max-height:190px;" loading="lazy">
                                @endif
                                <p class="font-semibold">{{ $card['card_name_th'] ?? '?' }}</p>
                                <p class="tr-hint">{{ $card['card_name_en'] ?? '' }}</p>
                                <p class="text-sm">{{ ! empty($card['is_reversed']) ? 'กลับหัว' : 'ตั้งตรง' }}</p>
                            @else
                                <p class="tr-hint my-4">ยังไม่เลือก</p>
                            @endif
                        </div>
                    @endfor
                </div>
            @endif
        </x-royal.card>

        @if($reading->celtic_summary_image_path)
            <x-royal.card title="Celtic Cross Spread" icon="fa-image">
                <img src="{{ asset('storage/'.$reading->celtic_summary_image_path) }}" alt="Celtic Cross Spread" class="max-w-full mx-auto rounded-lg">
            </x-royal.card>
        @endif

        <x-royal.card title="คำถามและคำตอบ" icon="fa-comments">
            @forelse($reading->celticQuestions as $q)
                <div class="rounded-xl border border-tr-border p-4 mb-3">
                    <div class="flex flex-wrap justify-between gap-2">
                        <span class="tr-pill">Q{{ $q->sequence }} {{ $q->sequence === 1 ? '(Main)' : '(Follow-up)' }}</span>
                        <span class="tr-hint">
                            {{ $q->answered_at?->format('d/m/Y H:i:s') ?? 'รอ' }}
                            @if($q->ai_response_time_ms) · {{ round($q->ai_response_time_ms / 1000, 1) }}s @endif
                            @if($q->ai_tokens_used) · {{ number_format($q->ai_tokens_used) }} tokens @endif
                        </span>
                    </div>
                    <p class="font-semibold mt-2"><i class="fas fa-circle-question text-tr-gold-ink" aria-hidden="true"></i> {{ $q->question }}</p>
                    @if($q->response)
                        <p class="whitespace-pre-wrap mt-2">{{ $q->response }}</p>
                    @else
                        <p class="tr-hint mt-2">ยังไม่มีคำตอบ (อาจ AI ล้มเหลว)</p>
                    @endif
                    @if($q->ai_provider)<p class="tr-hint mt-2">via {{ $q->ai_provider }} · {{ $q->ai_model }}</p>@endif
                </div>
            @empty
                <x-royal.empty title="ยังไม่มีคำถาม" />
            @endforelse
        </x-royal.card>
    </div>

    <div class="space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="สรุป" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>สถานะ</dt><dd title="{{ $reading->conversation_status }}">{{ $stageLabel }}@if($stageDetail)<span class="tr-hint block">{{ $stageDetail }}</span>@endif<span class="tr-hint block tr-code">{{ $reading->conversation_status }}</span></dd></div>
                <div><dt>ค่าครู (รับจริง)</dt><dd class="tr-num">
                    @if($reading->is_paid)
                        ฿{{ number_format((float) ($received ?? $billed), 2) }}
                        @if($received !== null && abs((float) $received - (float) $billed) >= 0.01)
                            <span class="tr-hint block">ตั้งบิล ฿{{ number_format((float) $billed, 2) }}@if((float) $received > (float) $billed) (เกิน ฿{{ number_format((float) $received - (float) $billed, 2) }})@endif</span>
                        @endif
                    @else
                        รอ
                    @endif
                </dd></div>
                <div><dt>คำถามใช้ไป</dt><dd class="tr-num">{{ $reading->celtic_questions_used }}/{{ $maxQuestions > 0 ? $maxQuestions : 'ไม่จำกัด' }}</dd></div>
                <div><dt>Q1 ตอบเมื่อ</dt><dd>{{ $reading->celtic_first_answered_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
                <div><dt>สร้างบิล</dt><dd>{{ $reading->created_at->format('d/m/Y H:i') }} น.</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="การจัดการ" icon="fa-screwdriver-wrench">
            <div class="space-y-2">
            @if($reading->is_paid)
                @if($allPicked)
                    <div x-data="{ open: false, minutes: 30, mode: 'add', notify: true, custom: false }">
                        <button type="button" class="tr-btn tr-btn-primary tr-btn-block" @click="open = true">
                            <i class="fas fa-clock" aria-hidden="true"></i> เพิ่มเวลา ({{ $proLive ? 'เหลือ '.$proRemainingMin.' นาที' : 'session ปิด' }})
                        </button>
                        <div class="tr-modal" x-show="open" x-cloak @click.self="open = false" @keydown.escape.window="open = false">
                            <div class="tr-modal-box" role="dialog" aria-modal="true">
                                <div class="tr-modal-h"><i class="fas fa-clock" aria-hidden="true"></i><h3>เพิ่มเวลาคุยกับแม่หมอ</h3></div>
                                <form action="{{ route('admin.fortune.celtic-cross.extend', $reading) }}" method="POST" data-once>
                                    @csrf
                                    <div class="tr-modal-b space-y-4">
                                        <div class="tr-alert {{ $proLive ? 'is-success' : '' }}">
                                            <i class="fas {{ $proLive ? 'fa-circle-play' : 'fa-circle-stop' }}" aria-hidden="true"></i>
                                            <div>
                                                @if($proLive)
                                                    <strong>Session กำลังใช้งาน</strong> — เหลือ {{ $proRemainingMin }} นาที
                                                    <span class="tr-hint block">window {{ $proWindowMin }}m · started {{ \Carbon\Carbon::parse($proStartedAt)->format('H:i:s') }}</span>
                                                @else
                                                    <strong>Session ปิด/หมดเวลา</strong> — กดเพิ่มเวลาเพื่อเปิด session ใหม่
                                                    <span class="tr-hint block">status: {{ $reading->conversation_status }}</span>
                                                @endif
                                            </div>
                                        </div>
                                        <div>
                                            <span class="tr-label">จำนวนนาทีที่จะเพิ่ม</span>
                                            <div class="flex flex-wrap gap-2">
                                                @foreach([10, 30, 60, 120] as $preset)
                                                    <button type="button" class="tr-btn tr-btn-sm" :class="!custom && minutes === {{ $preset }} && 'tr-btn-primary'" @click="minutes = {{ $preset }}; custom = false">+{{ $preset }} นาที</button>
                                                @endforeach
                                            </div>
                                            <div class="flex items-center gap-2 mt-2">
                                                <label class="inline-flex items-center gap-2"><input type="checkbox" class="tr-check" x-model="custom"> กำหนดเอง</label>
                                                <input type="number" name="minutes" x-model.number="minutes" :readonly="!custom" min="1" max="300" required class="tr-input" style="width:110px" aria-label="จำนวนนาที">
                                                <span class="tr-hint">นาที (1-300)</span>
                                            </div>
                                        </div>
                                        @if($proLive)
                                            <div class="space-y-2">
                                                <label class="tr-option"><input type="radio" class="tr-check" name="mode" value="add" x-model="mode">
                                                    <span><b class="block">เพิ่มต่อเวลาเดิม</b><span class="tr-help block">เวลาเหลือ {{ $proRemainingMin }}m → <span x-text="{{ $proRemainingMin }} + minutes"></span>m</span></span></label>
                                                <label class="tr-option"><input type="radio" class="tr-check" name="mode" value="reset" x-model="mode">
                                                    <span><b class="block">เริ่มเวลาใหม่</b><span class="tr-help block">รีเซ็ตเวลาเหลือเป็น <span x-text="minutes"></span>m (started=now)</span></span></label>
                                            </div>
                                        @else
                                            <input type="hidden" name="mode" value="add">
                                            <p class="tr-hint">จะเปิด Pro Session ใหม่ ให้ลูกค้าคุยกับแม่หมอ <span x-text="minutes"></span> นาที</p>
                                        @endif
                                        <label class="tr-option"><input type="checkbox" class="tr-check" name="notify" value="1" x-model="notify">
                                            <span>แจ้งลูกค้าทันที (แม่หมอจะส่งข้อความ "ได้เวลาเพิ่ม")</span></label>
                                    </div>
                                    <div class="tr-modal-f">
                                        <button type="button" class="tr-btn" @click="open = false">ยกเลิก</button>
                                        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-clock" aria-hidden="true"></i> ยืนยัน +<span x-text="minutes"></span> นาที</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- คืนสถานะ "กำลังดู" ให้ลูกค้าคุยต่อ --}}
                    <form action="{{ route('admin.fortune.celtic-cross.restore', $reading) }}" method="POST"
                          data-confirm="ยืนยันคืนสถานะ &quot;กำลังดูอยู่&quot; ให้ #{{ $reading->id }}?&#10;&#10;ลูกค้าจะกลับมาคุยกับแม่หมอต่อได้ตามเวลาที่เหลือ&#10;(ถ้าหมดเวลาแล้ว ระบบจะ reset window ใหม่)">
                        @csrf
                        <input type="hidden" name="notify" value="1">
                        <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-rotate" aria-hidden="true"></i> คืนสถานะกำลังดู + แจ้งลูกค้า</button>
                    </form>
                @endif

                <form action="{{ route('admin.fortune.celtic-cross.reset', $reading) }}" method="POST" data-confirm-tone="danger"
                      data-confirm="ยืนยัน reset reading #{{ $reading->id }}?&#10;&#10;จะล้างไพ่ + Q&amp;A ทั้งหมด แล้วให้ลูกค้าเริ่มเปิดไพ่ใหม่ (ไม่ต้องจ่ายซ้ำ)">
                    @csrf
                    <input type="hidden" name="notify" value="1">
                    <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-rotate-left" aria-hidden="true"></i> Reset + แจ้งลูกค้า</button>
                </form>
            @else
                {{-- 🚀 ลูกค้าโอนยอดไม่ตรง → มาร์คจ่ายแล้วให้เริ่มเปิดไพ่ --}}
                <div x-data="{ open: false, amount: '{{ $reading->amount_paid ?? 99 }}' }">
                    <button type="button" class="tr-btn tr-btn-primary tr-btn-block" @click="open = true"><i class="fas fa-rocket" aria-hidden="true"></i> Force Approve (โอนไม่ตรงยอด)</button>
                    <div class="tr-modal" x-show="open" x-cloak @click.self="open = false" @keydown.escape.window="open = false">
                        <div class="tr-modal-box" role="dialog" aria-modal="true">
                            <div class="tr-modal-h"><i class="fas fa-rocket" aria-hidden="true"></i><h3>Force Approve บิล {{ $reading->bill_reference ?? '#'.$reading->id }}</h3></div>
                            <form action="{{ route('admin.fortune.celtic-cross.force-approve', $reading) }}" method="POST"
                                  data-confirm="ยืนยัน? ระบบจะมาร์คบิลจ่ายแล้ว + ส่งให้ลูกค้าเริ่มเปิดไพ่ — ย้อนกลับไม่ได้">
                                @csrf
                                <div class="tr-modal-b space-y-3">
                                    <p>ใช้กรณีลูกค้าโอนยอดไม่ตรง (เช่น 99 แทน 99.37) → SMS app จับคู่ไม่ได้<br>ระบบจะ <strong>มาร์คบิลจ่ายแล้ว</strong> + <strong>ส่งให้ลูกค้าเริ่มเปิดไพ่ทันที</strong></p>
                                    <div>
                                        <label class="tr-label" for="f-amt">จำนวนเงินที่ลูกค้าโอนจริง (บาท)</label>
                                        <input id="f-amt" type="number" name="actual_amount" x-model="amount" step="0.01" min="0.01" max="9999" required class="tr-input">
                                        <p class="tr-help">ยอดบิลที่ตั้งไว้: ฿{{ number_format($reading->amount_paid ?? 99, 2) }}</p>
                                    </div>
                                </div>
                                <div class="tr-modal-f">
                                    <button type="button" class="tr-btn" @click="open = false">ยกเลิก</button>
                                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-rocket" aria-hidden="true"></i> ยืนยัน Force Approve</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- ยกเลิกบิลที่ยังไม่จ่าย --}}
                @if((int) ($reading->celtic_questions_used ?? 0) === 0)
                    <form action="{{ route('admin.fortune.celtic-cross.cancel', $reading) }}" method="POST" data-confirm-tone="danger"
                          data-confirm="ยืนยันยกเลิกบิล {{ $reading->bill_reference ?? '#'.$reading->id }}?&#10;&#10;จะปลด UPA + ปิด conversation (ปลอดภัยเพราะยังไม่จ่าย)">
                        @csrf
                        <input type="hidden" name="notify" value="1">
                        <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ยกเลิกบิล + แจ้งลูกค้า</button>
                    </form>
                @endif
            @endif
            </div>
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
<script>
function adminAskAi() {
    return {
        question: '',
        blackMagicMode: {{ ($bmCurrent ?? false) ? 'true' : 'false' }}, // 🪬 (2026-06-24) โหมดคุณไสย์ — sync จากสถานะ reading (ใช้ ?? false เพราะ push-block อยู่นอก if-block ที่นิยาม bmCurrent กัน undefined เมื่อ reading ยังไม่จ่าย/ไพ่ไม่ครบ 10)
        running: false,
        result: null,
        startedAt: null,
        elapsedDisplay: '0s',
        timerInterval: null,

        async run() {
            if (this.running || this.question.trim().length < 3) return;

            this.running = true;
            this.result = null;
            this.startedAt = Date.now();
            this.elapsedDisplay = '0s';
            this.timerInterval = setInterval(() => {
                const s = Math.floor((Date.now() - this.startedAt) / 1000);
                this.elapsedDisplay = s + 's';
            }, 1000);

            try {
                const res = await fetch('{{ $askAiUrl ?? '' }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ question: this.question, black_magic_mode: this.blackMagicMode }),
                });

                if (!res.ok) {
                    const errBody = await res.json().catch(() => ({ message: 'HTTP ' + res.status }));
                    this.result = {
                        success: false,
                        message: errBody.message || ('HTTP ' + res.status),
                    };
                } else {
                    this.result = await res.json();
                    if (this.result.success) {
                        this.question = '';
                    }
                }
            } catch (e) {
                this.result = {
                    success: false,
                    message: 'Network error: ' + e.message,
                };
            } finally {
                this.running = false;
                if (this.timerInterval) {
                    clearInterval(this.timerInterval);
                    this.timerInterval = null;
                }
            }
        },
    };
}
</script>
@endpush
