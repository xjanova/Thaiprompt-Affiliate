{{-- เครื่องมือดีบักสำหรับแอดมิน: ดู laravel.log · ทดสอบ AI · สลับแพ็กเกจบิล --}}
@extends('layouts.admin-royal')

@section('title', 'เครื่องมือตรวจปัญหา')

@section('content')
<div x-data="debugTools()">
<x-royal.page-header title="เครื่องมือตรวจปัญหา" icon="fa-bug" :sub="Gate::allows('view-system-log') ? 'ดู laravel.log และทดสอบ AI ได้ในหน้านี้ ไม่ต้อง SSH เข้าเซิร์ฟเวอร์' : 'ทดสอบ AI และสลับแพ็กเกจบิลได้ในหน้านี้'" />

<div class="space-y-4 md:space-y-5">
    {{-- ===== ส่วนที่ 1 — Tail laravel.log (เฉพาะ Super Admin) ===== --}}
    @can('view-system-log')
    <x-royal.card title="Tail laravel.log" icon="fa-scroll">
        <div class="space-y-3">
            <p class="tr-hint font-mono break-all"><i class="fas fa-folder-open" aria-hidden="true"></i> {{ $logPath }}</p>

            <div class="flex flex-wrap items-center gap-2">
                <input type="text" x-model="log.filter" @keydown.enter="fetchLog()" aria-label="ตัวกรอง log"
                       placeholder="filter (regex หรือ keyword) — เช่น celtic|fortune ask" class="tr-input flex-1 min-w-[240px]">
                <select x-model.number="log.limit" @change="fetchLog()" aria-label="จำนวนบรรทัด" class="tr-select w-auto">
                    <option value="50">50 บรรทัด</option>
                    <option value="100">100 บรรทัด</option>
                    <option value="200">200 บรรทัด</option>
                    <option value="500">500 บรรทัด</option>
                </select>
                <label class="flex items-center gap-2 cursor-pointer text-sm">
                    <input type="checkbox" x-model="autoRefresh" class="tr-check"> auto-refresh 3 วินาที
                </label>
                <button @click="fetchLog()" type="button" :disabled="log.loading" class="tr-btn tr-btn-primary">
                    <i class="fas" :class="log.loading ? 'fa-spinner fa-spin' : 'fa-rotate'" aria-hidden="true"></i>
                    <span x-text="log.loading ? 'กำลังโหลด...' : 'รีเฟรช'">รีเฟรช</span>
                </button>
            </div>

            {{-- ตัวกรองด่วน --}}
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-tr-muted">ตัวกรองด่วน:</span>
                <template x-for="preset in ['fortune:celtic-admin-ask', 'celtic admin', 'askQuestionAsAdmin', 'FortuneAIService', 'AiApiKeyPool', 'ERROR']" :key="preset">
                    <button @click="log.filter = preset; fetchLog()" type="button" class="tr-btn tr-btn-sm" x-text="preset"></button>
                </template>
                <button @click="log.filter = ''; fetchLog()" type="button" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-xmark" aria-hidden="true"></i> ล้าง</button>
            </div>

            <p x-show="log.count !== null" x-cloak class="tr-hint">
                แสดง <strong x-text="log.count"></strong> บรรทัด • ขนาดไฟล์ <strong x-text="formatBytes(log.size_bytes)"></strong>
                <span x-show="log.fetched_at"> • ดึงเมื่อ <span x-text="log.fetched_at ? log.fetched_at.substring(11, 19) : ''"></span> น.</span>
            </p>

            {{-- จอ log: พื้นเข้มคงที่ทั้งโหมดสว่าง/มืด เพื่อให้สีระดับ log อ่านออก --}}
            <div x-show="!log.error" class="rounded-tr overflow-hidden">
                <pre class="m-0 max-h-96 overflow-auto p-4 font-mono text-xs leading-relaxed" style="background:#0B1530;color:#C7D2E5;"><template x-for="(line, idx) in log.lines" :key="idx"><span :style="{
                    color: (line.includes('ERROR') || line.includes('exception')) ? '#FF9DA1'
                         : (line.includes('WARNING') || line.includes('warn')) ? '#F3C46C'
                         : (line.includes('INFO')) ? '#8CC4FF'
                         : '#C7D2E5'
                 }" x-text="line + '\n'"></span></template></pre>
            </div>

            <p x-show="log.error" x-cloak class="text-sm text-tr-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <span x-text="log.error"></span></p>
            <p x-show="!log.error && log.count === 0" x-cloak class="text-sm text-tr-warning"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ไม่เจอ log ที่ตรง filter — ลองเปลี่ยน keyword หรือเพิ่มจำนวนบรรทัด</p>
        </div>
    </x-royal.card>

    @else
    <div class="tr-alert is-info">
        <i class="fas fa-lock" aria-hidden="true"></i>
        <div>{{ \App\Policies\SystemSecurityPolicy::SYSTEM_LOG_DENIED_MESSAGE }}</div>
    </div>
    @endcan

    {{-- ===== ส่วนที่ 2 — ทดสอบ AI ทำนาย (sync) ===== --}}
    <x-royal.card title="ทดสอบ AI ทำนาย (sync)" icon="fa-flask">
        <p class="tr-hint mb-4">เรียก AI ตรงๆ ไม่ผ่าน background — เห็น response/error ในหน้านี้ทันที</p>

        <form class="space-y-4" @submit.prevent="runTestAi()"
              :data-confirm="test.push_to_customer ? 'ยืนยันส่งคำตอบ AI ให้ลูกค้าจริง?\nลูกค้าจะเห็น [DEBUG TEST] นำหน้า' : null"
              data-confirm-tone="danger">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="dbg_reading">Reading (เลือก reading ที่จะทดสอบ)</label>
                    <select id="dbg_reading" x-model.number="test.reading_id" class="tr-select w-full">
                        <option value="">— เลือก —</option>
                        @foreach($recentReadings as $r)
                            <option value="{{ $r->id }}">
                                #{{ $r->id }} • {{ $r->reading_type }} • {{ $r->facebook_user_name ?? '-' }} •
                                {{ $r->is_paid ? '✓paid' : 'unpaid' }} • {{ $r->conversation_status }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <span class="tr-label">Options</span>
                    <label class="flex items-center gap-2 cursor-pointer text-sm py-2">
                        <input type="checkbox" x-model="test.push_to_customer" class="tr-check">
                        <span><i class="fas fa-triangle-exclamation text-tr-danger" aria-hidden="true"></i> ส่งคำตอบให้ลูกค้าจริง (มี prefix <code>[DEBUG TEST]</code>)</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="tr-label" for="dbg_question">คำถามทดสอบ</label>
                <textarea id="dbg_question" x-model="test.question" rows="2" maxlength="500" placeholder="ทดสอบคำถาม" class="tr-textarea w-full"></textarea>
            </div>

            <button type="submit" :disabled="!test.reading_id || test.question.trim().length < 3 || test.running" class="tr-btn tr-btn-primary">
                <i class="fas" :class="test.running ? 'fa-spinner fa-spin' : 'fa-flask'" aria-hidden="true"></i>
                <span x-text="test.running ? 'กำลังเรียก AI... (30-60s)' : 'ทดสอบ AI'">ทดสอบ AI</span>
            </button>
        </form>

        <div x-show="test.result" x-cloak class="mt-5 space-y-3">
            <h3 class="font-semibold text-tr-ink">
                ผลทดสอบ
                <i x-show="test.result?.success" class="fas fa-circle-check text-tr-success" aria-label="สำเร็จ"></i>
                <i x-show="test.result?.success === false" class="fas fa-circle-xmark text-tr-danger" aria-label="ไม่สำเร็จ"></i>
            </h3>

            <template x-for="(step, idx) in test.result?.steps || []" :key="idx">
                <div class="rounded-tr border p-3" :class="step.success ? 'border-tr-success' : 'border-tr-danger'">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <strong class="text-sm" x-text="step.name"></strong>
                        <span class="flex items-center gap-2 text-xs text-tr-muted">
                            <span x-show="step.elapsed_ms !== undefined"><span x-text="step.elapsed_ms"></span>ms</span>
                            <span x-show="step.skipped" class="tr-pill">skipped</span>
                        </span>
                    </div>
                    <pre x-show="step" x-text="JSON.stringify(stepDetails(step), null, 2)" class="mt-2 overflow-x-auto rounded-tr p-3 font-mono text-xs" style="background:#0B1530;color:#C7D2E5;"></pre>
                </div>
            </template>

            <div x-show="test.result?.ai_response_full">
                <p class="tr-label">AI Response (full):</p>
                <pre class="whitespace-pre-wrap rounded-tr p-3 font-mono text-xs" style="background:#0B1530;color:#8CC4FF;" x-text="test.result?.ai_response_full"></pre>
            </div>

            <div x-show="test.result?.error" class="text-sm text-tr-danger">
                <strong><i class="fas fa-circle-xmark" aria-hidden="true"></i> Exception:</strong> <span x-text="test.result?.error"></span>
                <pre x-show="test.result?.trace" class="mt-2 overflow-x-auto rounded-tr p-3 font-mono text-xs" style="background:#0B1530;color:#FF9DA1;" x-text="test.result?.trace"></pre>
            </div>
        </div>
    </x-royal.card>

    {{-- ===== ส่วนที่ 3 — สลับแพ็กเกจบิล Deep 39 กับ Celtic 99 ===== --}}
    <x-royal.card title="สลับแพ็กเกจบิล — Deep 39 กับ Celtic 99" icon="fa-right-left">
        <p class="tr-hint mb-4">
            แก้เคสลูกค้าเปิดผิดแพ็กเกจ / จ่ายไม่ตรงราคา — เปลี่ยนใน DB อย่างเดียว
            <strong>ไม่ส่งข้อความหาลูกค้า</strong> (แจ้งลูกค้าเอง)
        </p>

        <div class="flex flex-wrap gap-2 mb-4">
            <input type="text" x-model="sw.bill" @keydown.enter="loadBill()" aria-label="เลขบิลหรือ reading id"
                   placeholder="เลขบิล (เช่น FTU-260703-D2776) หรือ reading id" class="tr-input flex-1 min-w-[240px]">
            <button @click="loadBill()" type="button" :disabled="sw.loading || !sw.bill.trim()" class="tr-btn tr-btn-primary">
                <i class="fas" :class="sw.loading ? 'fa-spinner fa-spin' : 'fa-magnifying-glass'" aria-hidden="true"></i> โหลดบิล
            </button>
        </div>

        <p x-show="sw.error" x-cloak class="mb-3 text-sm text-tr-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <span x-text="sw.error"></span></p>

        <template x-if="sw.reading">
            <div class="space-y-4">
                <div class="flex flex-wrap gap-x-5 gap-y-2 rounded-tr border border-tr-border p-3 text-sm">
                    <span>บิล: <strong x-text="sw.reading.bill_reference || ('#' + sw.reading.id)"></strong></span>
                    <span>แพ็กเกจ: <strong :class="sw.reading.reading_type==='celtic_cross' ? 'text-tr-warning' : 'text-tr-success'" x-text="sw.reading.reading_type==='celtic_cross' ? 'Celtic 99' : (sw.reading.reading_type==='deep' ? 'Deep 39' : sw.reading.reading_type)"></strong></span>
                    <span>จ่าย: <strong :class="sw.reading.is_paid ? 'text-tr-success' : 'text-tr-danger'" x-text="sw.reading.is_paid ? 'จ่ายแล้ว' : 'ยังไม่จ่าย'"></strong></span>
                    <span>เงินรับจริง: <strong x-text="'฿' + Number(sw.reading.money_in).toFixed(2)"></strong></span>
                    <span>สถานะ: <strong x-text="sw.reading.conversation_status"></strong></span>
                    <span x-show="sw.reading.celtic_cards>0">ไพ่: <strong x-text="sw.reading.celtic_cards + '/10'"></strong></span>
                    <span x-show="sw.reading.has_deep_response" class="text-tr-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> มีคำทำนาย Deep แล้ว</span>
                </div>

                <form class="space-y-4" @submit.prevent="doSwitch(false)"
                      data-confirm="ยืนยันสลับแพ็กเกจบิลนี้?&#10;ระบบจะเปลี่ยนใน DB อย่างเดียว — ไม่ส่งข้อความหาลูกค้า">
                    <fieldset>
                        <legend class="tr-label">สลับเป็น</legend>
                        <div class="flex flex-wrap gap-2 mt-1">
                            <label class="flex flex-1 min-w-[160px] items-center gap-2 rounded-tr border p-3 cursor-pointer" :class="sw.target==='deep' ? 'border-tr-gold' : 'border-tr-border'">
                                <input type="radio" value="deep" x-model="sw.target" class="tr-check">
                                <span><i class="fas fa-gem text-tr-success" aria-hidden="true"></i> Deep เจาะลึก (39฿)</span>
                            </label>
                            <label class="flex flex-1 min-w-[160px] items-center gap-2 rounded-tr border p-3 cursor-pointer" :class="sw.target==='celtic_cross' ? 'border-tr-gold' : 'border-tr-border'">
                                <input type="radio" value="celtic_cross" x-model="sw.target" class="tr-check">
                                <span><i class="fas fa-wand-sparkles text-tr-warning" aria-hidden="true"></i> Celtic ไพ่ยิปซี (99฿)</span>
                            </label>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="tr-label">ถ้าราคาปลายทาง "แพงกว่า" ยอดที่ลูกค้าจ่ายมาแล้ว</legend>
                        <div class="flex flex-wrap gap-2 mt-1">
                            <label class="flex flex-1 min-w-[190px] items-center gap-2 rounded-tr border border-tr-border p-3 cursor-pointer text-sm">
                                <input type="radio" value="charge" x-model="sw.pay_mode" class="tr-check">
                                ออกบิลเก็บส่วนต่าง (ลูกค้าโอนเพิ่ม)
                            </label>
                            <label class="flex flex-1 min-w-[190px] items-center gap-2 rounded-tr border border-tr-border p-3 cursor-pointer text-sm">
                                <input type="radio" value="free" x-model="sw.pay_mode" class="tr-check">
                                อัปเกรดฟรี (ถือว่าจ่ายครบ)
                            </label>
                        </div>
                    </fieldset>

                    <button type="submit" :disabled="sw.running || !sw.target || sw.target===sw.reading.reading_type" class="tr-btn tr-btn-primary">
                        <i class="fas" :class="sw.running ? 'fa-spinner fa-spin' : 'fa-right-left'" aria-hidden="true"></i>
                        <span x-text="sw.running ? 'กำลังสลับ...' : 'สลับแพ็กเกจ (ไม่แจ้งลูกค้า)'">สลับแพ็กเกจ (ไม่แจ้งลูกค้า)</span>
                    </button>
                </form>
                <p x-show="sw.target && sw.target===sw.reading.reading_type" x-cloak class="text-sm text-tr-warning">
                    <i class="fas fa-circle-info" aria-hidden="true"></i> บิลนี้เป็นแพ็กเกจนี้อยู่แล้ว — เลือกอีกแพ็กเกจ
                </p>

                {{-- needs_confirm (บิลมีความคืบหน้า) --}}
                <div x-show="sw.needsConfirm" x-cloak class="rounded-tr border border-tr-border p-3">
                    <p class="mb-2 text-sm text-tr-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <span x-text="sw.result?.message"></span></p>
                    <button @click="doSwitch(true)" type="button" :disabled="sw.running" class="tr-btn tr-btn-sm tr-btn-danger">
                        <i class="fas fa-check" aria-hidden="true"></i> ยืนยันสลับ (แม้มีความคืบหน้า)
                    </button>
                </div>

                <div x-show="sw.result && sw.result.ok" x-cloak class="rounded-tr border border-tr-success p-3 space-y-3">
                    <p class="font-semibold text-sm"><i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> <span x-text="sw.result?.message"></span></p>
                    {{-- before → after --}}
                    <template x-if="sw.result?.before && sw.result?.after">
                        <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 text-xs">
                            <div class="rounded-tr border border-tr-border p-2">
                                <div class="text-tr-muted">ก่อน</div>
                                <div x-text="sw.result.before.reading_type + ' • ' + (sw.result.before.is_paid ? 'จ่ายแล้ว' : 'ยังไม่จ่าย')"></div>
                                <div class="text-tr-muted" x-text="sw.result.before.conversation_status"></div>
                            </div>
                            <i class="fas fa-arrow-right text-tr-gold-strong" aria-hidden="true"></i>
                            <div class="rounded-tr border border-tr-border p-2">
                                <div class="text-tr-muted">หลัง</div>
                                <div x-text="sw.result.after.reading_type + ' • ' + (sw.result.after.is_paid ? 'จ่ายแล้ว' : 'ยังไม่จ่าย')"></div>
                                <div class="text-tr-muted" x-text="sw.result.after.conversation_status"></div>
                            </div>
                        </div>
                    </template>
                    {{-- ข้อความให้แอดมิน copy ไปแจ้งลูกค้า --}}
                    <template x-if="sw.result?.customer_hint">
                        <div>
                            <p class="tr-label">บอกลูกค้า (copy ไปส่งเอง):</p>
                            <div class="flex items-start gap-2 rounded-tr border border-tr-border p-2">
                                <span class="flex-1 text-sm" x-text="sw.result.customer_hint"></span>
                                <button @click="copyHint(sw.result.customer_hint)" type="button" class="tr-btn tr-btn-sm whitespace-nowrap"><i class="fas fa-copy" aria-hidden="true"></i> copy</button>
                            </div>
                        </div>
                    </template>
                </div>

                <p x-show="sw.result && !sw.result.ok && !sw.needsConfirm" x-cloak class="text-sm text-tr-danger">
                    <i class="fas fa-circle-xmark" aria-hidden="true"></i> <span x-text="sw.result?.message"></span>
                </p>
            </div>
        </template>
    </x-royal.card>
</div>
</div>
@endsection

@push('scripts')
<script>
/* Alpine component สำหรับ Debug Tools — คงลอจิก/endpoint/payload/interval เดิมเป๊ะ */
function debugTools() {
    return {
        canViewLog: @js(Gate::allows('view-system-log')),
        autoRefresh: false,
        refreshTimer: null,
        log: {
            filter: '',
            limit: 100,   // จำนวนบรรทัดที่ขอ — ห้ามใช้ชื่อ lines ซ้ำกับผลลัพธ์ (คีย์ซ้ำทำให้ตัวเลือกพัง)
            loading: false,
            lines: [],
            count: null,
            size_bytes: 0,
            fetched_at: null,
            error: null,
        },
        test: {
            reading_id: '',
            question: 'ทดสอบ — ความรักของฉันเดือนนี้จะเป็นยังไง',
            push_to_customer: false,
            running: false,
            result: null,
        },
        // 🔀 สลับแพ็กเกจบิล 39 ↔ 99
        sw: {
            // 🔗 (2026-08-07) รับเลขบิลจาก ?bill= — ให้ลิงก์ "เปลี่ยนแพคเกจ" จากหน้าศูนย์รวมบิล
            //    เด้งมาแล้วโหลดบิลให้เลย ไม่ต้องพิมพ์เลขบิลซ้ำ
            bill: @js((string) (is_string(request()->query('bill')) ? request()->query('bill') : '')),
            loading: false,
            error: null,
            reading: null,
            target: '',
            pay_mode: 'charge',
            running: false,
            result: null,
            needsConfirm: false,
        },

        init() {
            this.fetchLog();
            this.$watch('autoRefresh', (v) => {
                if (v) this.startAutoRefresh();
                else this.stopAutoRefresh();
            });
            // 🔗 มาจากลิงก์ที่แนบเลขบิลมา → โหลดบิลให้อัตโนมัติ
            if (this.sw.bill && this.sw.bill.trim()) {
                this.loadBill();
            }
        },

        startAutoRefresh() {
            this.refreshTimer = setInterval(() => this.fetchLog(), 3000);
        },
        stopAutoRefresh() {
            if (this.refreshTimer) {
                clearInterval(this.refreshTimer);
                this.refreshTimer = null;
            }
        },

        async fetchLog() {
            if (!this.canViewLog) return;
            this.log.loading = true;
            this.log.error = null;
            try {
                const params = new URLSearchParams({
                    lines: this.log.limit,
                    filter: this.log.filter,
                });
                const res = await fetch('{{ route("admin.fortune.debug-tools.logs") }}?' + params, {
                    headers: { 'Accept': 'application/json' },
                });
                const data = await res.json();
                if (data.success) {
                    this.log.lines = data.lines;
                    this.log.count = data.count;
                    this.log.size_bytes = data.size_bytes;
                    this.log.fetched_at = data.fetched_at;
                } else {
                    this.log.error = data.message;
                }
            } catch (e) {
                this.log.error = e.message;
            } finally {
                this.log.loading = false;
            }
        },

        async runTestAi() {
            if (!this.test.reading_id || this.test.question.trim().length < 3) return;

            this.test.running = true;
            this.test.result = null;

            try {
                const res = await fetch('{{ route("admin.fortune.debug-tools.test-ai") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        reading_id: this.test.reading_id,
                        question: this.test.question,
                        push_to_customer: this.test.push_to_customer,
                    }),
                });
                this.test.result = await res.json();
                // Refresh log to show new entries
                setTimeout(() => this.fetchLog(), 500);
            } catch (e) {
                this.test.result = { success: false, error: e.message };
            } finally {
                this.test.running = false;
            }
        },

        stepDetails(step) {
            const { name, success, elapsed_ms, skipped, ...rest } = step;
            return rest;
        },

        /* 🔀 โหลดสถานะบิลก่อนสลับ */
        async loadBill() {
            if (!this.sw.bill.trim()) return;
            this.sw.loading = true;
            this.sw.error = null;
            this.sw.reading = null;
            this.sw.result = null;
            this.sw.needsConfirm = false;
            try {
                const params = new URLSearchParams({ bill: this.sw.bill.trim() });
                const res = await fetch('{{ route("admin.fortune.debug-tools.bill-info") }}?' + params, {
                    headers: { 'Accept': 'application/json' },
                });
                const data = await res.json();
                if (data.success) {
                    this.sw.reading = data.reading;
                    // default target = แพ็กเกจตรงข้าม
                    this.sw.target = data.reading.reading_type === 'celtic_cross' ? 'deep'
                        : (data.reading.reading_type === 'deep' ? 'celtic_cross' : '');
                } else {
                    this.sw.error = data.message;
                }
            } catch (e) {
                this.sw.error = e.message;
            } finally {
                this.sw.loading = false;
            }
        },

        /* 🔀 สลับแพ็กเกจ (force=true เมื่อยืนยันแม้บิลมีความคืบหน้า) */
        async doSwitch(force) {
            if (!this.sw.reading || !this.sw.target) return;
            if (this.sw.target === this.sw.reading.reading_type) return;
            this.sw.running = true;
            this.sw.result = null;
            this.sw.needsConfirm = false;
            try {
                const res = await fetch('{{ route("admin.fortune.debug-tools.switch-package") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        bill: this.sw.bill.trim(),
                        target: this.sw.target,
                        pay_mode: this.sw.pay_mode,
                        force: !!force,
                    }),
                });
                const data = await res.json();
                this.sw.result = data;
                if (data.needs_confirm) {
                    this.sw.needsConfirm = true;
                } else if (data.ok && data.after) {
                    // อัปเดตสถานะในหน้าให้ตรงผลลัพธ์ (ไม่ reload เพื่อคง result ที่แสดง)
                    this.sw.reading.reading_type = data.after.reading_type;
                    this.sw.reading.conversation_status = data.after.conversation_status;
                    this.sw.reading.is_paid = data.after.is_paid;
                    this.sw.reading.amount_paid = data.after.amount_paid;
                    this.sw.reading.partial_paid_total = data.after.partial_paid_total;
                }
            } catch (e) {
                this.sw.result = { ok: false, message: e.message };
            } finally {
                this.sw.running = false;
            }
        },

        /* 📋 copy ข้อความบอกลูกค้า */
        copyHint(text) {
            try { navigator.clipboard.writeText(text); } catch (e) {}
        },

        formatBytes(bytes) {
            if (!bytes) return '0 B';
            const units = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(1024));
            return (bytes / Math.pow(1024, i)).toFixed(1) + ' ' + units[i];
        },
    };
}
</script>
@endpush
