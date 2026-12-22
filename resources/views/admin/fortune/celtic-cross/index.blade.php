{{-- Celtic Cross Tarot Mode — โครง "ฟอร์มและตั้งค่า" (ฟอร์มเดียว แบ่งแท็บ) · รายการบิลอยู่ที่ศูนย์รวมบิล --}}
@extends('layouts.admin-royal')

@section('title', 'Celtic Cross')

@section('content')
<x-royal.page-header title="Celtic Cross" icon="fa-clover" sub="เปิด/ปิดบริการ ค่าครู กติกาก่อนสร้างบิล และคำสั่ง AI ของโหมดไพ่ Celtic Cross">
    @if(Route::has('admin.fortune.celtic-cross.emergency-recover'))
        <a href="{{ route('admin.fortune.celtic-cross.emergency-recover') }}" class="tr-btn"><i class="fas fa-kit-medical" aria-hidden="true"></i> กู้บิลด่วน</a>
    @endif
    @if(Route::has('admin.fortune.settings.index'))
        <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าดูดวง</a>
    @endif
    <a href="{{ route('admin.fortune.bills.index', ['package' => 'celtic', 'status' => 'stuck_celtic']) }}" class="tr-btn"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Celtic ค้าง (ไพ่ไม่ครบ)</a>
    <a href="{{ route('admin.fortune.bills.index', ['package' => 'celtic']) }}" class="tr-btn"><i class="fas fa-receipt" aria-hidden="true"></i> บิล Celtic ทั้งหมด</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="{ tab: 'service' }">
    {{-- 🧾 รายการบิลย้ายไปศูนย์รวมบิลแล้ว — ตัวเลขกดแล้วไปดูที่นั่น --}}
    <x-royal.stats :items="[
        ['label' => 'บิลทั้งหมด', 'value' => number_format($stats['total_readings']), 'icon' => 'fa-layer-group', 'href' => route('admin.fortune.bills.index', ['package' => 'celtic'])],
        ['label' => 'ชำระแล้ว', 'value' => number_format($stats['paid_readings']), 'icon' => 'fa-circle-check', 'tone' => 'success', 'note' => 'เริ่มทำนายวันนี้ '.number_format($stats['answered_today'])],
        ['label' => 'รอชำระ', 'value' => number_format($stats['pending_readings']), 'icon' => 'fa-clock', 'tone' => 'warning', 'href' => route('admin.fortune.bills.index', ['package' => 'celtic', 'status' => 'pending'])],
        ['label' => 'รายได้รวม', 'value' => '฿'.number_format($stats['total_revenue'], 0), 'icon' => 'fa-coins', 'note' => number_format($stats['total_questions']).' คำถาม'],
    ]" />

    <form action="{{ route('admin.fortune.celtic-cross.settings.update') }}" method="POST" data-once>
        @csrf
        @method('PUT')

        <section class="tr-card">
            <div class="tr-tabs" role="tablist" aria-label="กลุ่มการตั้งค่า">
                @foreach(['service' => ['fa-power-off', 'บริการและกติกา'], 'price' => ['fa-coins', 'ราคาและเวลา'], 'bot' => ['fa-robot', 'พฤติกรรมบอท'], 'prompt' => ['fa-wand-magic-sparkles', 'คำสั่ง AI']] as $key => [$icon, $label])
                    <button type="button" role="tab" class="tr-tab" :aria-selected="tab === '{{ $key }}' ? 'true' : 'false'" @click="tab = '{{ $key }}'"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</button>
                @endforeach
            </div>

            {{-- @invalid: ช่องที่ไม่ผ่านการตรวจอยู่แท็บไหน ให้เปิดแท็บนั้น --}}
            <div x-show="tab === 'service'" @invalid.capture="tab = 'service'">
                <x-royal.section title="สถานะระบบ" icon="fa-sliders">
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="enable_celtic_cross" value="0">
                        <input type="checkbox" name="enable_celtic_cross" value="1" class="tr-switch" @checked($settings->enable_celtic_cross)>
                        <span>
                            <span class="block font-semibold">เปิดบริการ Celtic Cross Tarot Mode</span>
                            <span class="tr-help block">เมื่อเปิด — ลูกค้าจะเลือกเมนูนี้ได้ตอนทำนายเสร็จพื้นฐาน หรือพิมพ์ "celtic cross" เพื่อเริ่ม</span>
                        </span>
                    </label>
                </div>
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="celtic_cross_proactive_enabled" value="0">
                        <input type="checkbox" name="celtic_cross_proactive_enabled" value="1" class="tr-switch" @checked($settings->celtic_cross_proactive_enabled)>
                        <span>
                            <span class="block font-semibold">AI เชิญชวนเองเมื่อลูกค้าทุกข์มาก</span>
                            <span class="tr-help block">AI จะแนะนำ Celtic Cross เมื่อตรวจพบสัญญาณความทุกข์ในแชทปกติ (throttled — เสนอครั้งเดียวต่อ session)</span>
                        </span>
                    </label>
                </div>
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="enable_celtic_black_magic_mode" value="0">
                        <input type="checkbox" name="enable_celtic_black_magic_mode" value="1" class="tr-switch" @checked($settings->enable_celtic_black_magic_mode ?? true)>
                        <span>
                            <span class="block font-semibold">เปิดโหมดดูคุณไสย์ / มนต์ดำ (99฿)</span>
                            <span class="tr-help block">เปิด — ลูกค้าเห็นปุ่ม "ดูคุณไสย 99฿" ตอนเลือกแพคเกจ + แอดมินสลับโหมดได้ที่หน้า Admin Ask AI ของแต่ละบิล (AI ล็อกคำตอบเทเรื่องของ/มนต์ดำ ตรงตามไพ่ ไม่มั่ว ไม่ตอบหมวดอื่น). ปิด — ซ่อนปุ่ม + ปิดโหมดทุกที่</span>
                        </span>
                    </label>
                </div>
                </x-royal.section>
                <x-royal.section title="กติกาก่อนสร้างบิล" icon="fa-file-contract" hint="กล่องกติกา รหัสเสียง และแบบสอบถามยืนยันเจตนา">
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="consent_gate_bypass" value="0">
                        <input type="checkbox" name="consent_gate_bypass" value="1" class="tr-switch" @checked($settings->consent_gate_bypass ?? false)>
                        <span>
                            <span class="block font-semibold">ข้ามกล่องกติกาทั้งหมด → สร้างบิลทันที</span>
                            <span class="tr-help block">เปิด — เลือกแพคเกจแล้ว<b>ข้ามกล่องกติกา + รหัสเสียงทั้งหมด</b> ออก QR/บิลทันที (flow ลื่นสุด). <b>มีศักดิ์เหนือทุกตัวเลือกด้านล่าง</b> (เปิดอันนี้ = การตั้งค่าเสียง/รหัสด้านล่างไม่ทำงาน). ปิด — กล่องกติกาทำงานปกติ</span>
                        </span>
                    </label>
                </div>
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="enable_consent_audio_code" value="0">
                        <input type="checkbox" name="enable_consent_audio_code" value="1" class="tr-switch" @checked($settings->enable_consent_audio_code ?? false)>
                        <span>
                            <span class="block font-semibold">บังคับฟังเสียงกติกา + กรอกรหัสยืนยัน (ก่อนสร้างบิล)</span>
                            <span class="tr-help block">เปิด — ตอนกล่องกติกา ระบบส่ง "เสียงกติกา + รหัส 4 หลักท้ายคลิป" (สุ่มต่อครั้ง) ลูกค้าต้องฟังให้จบแล้วพิมพ์รหัสจึงจะออก QR. มี fallback กันลูกค้าติด (พิมพ์ผิด 3 ครั้ง / "ไม่ได้ยิน-ทำไม่เป็น" → เฉลยรหัสให้). ปิด — กล่องกติกาปกติ (ไม่ต้องกรอกรหัส)</span>
                        </span>
                    </label>
                    <div class="flex flex-wrap items-center gap-2 mt-2 pl-4">
                        <label for="f-voice" class="text-sm">โมเดลเสียงที่ใช้เจน "รหัส"</label>
                        @php $bmVp = $settings->consent_audio_code_voice_provider ?? 'minimax'; @endphp
                        <select id="f-voice" name="consent_audio_code_voice_provider" class="tr-select" style="width:auto">
                            <option value="minimax" @selected($bmVp === 'minimax')>MiniMax (32kHz — แนะนำ ตรงกับเสียงกติกา)</option>
                            <option value="openai_tts" @selected($bmVp === 'openai_tts')>OpenAI TTS</option>
                            <option value="google_tts" @selected($bmVp === 'google_tts')>Google Cloud TTS</option>
                            <option value="gtts" @selected($bmVp === 'gtts')>gTTS (ฟรี 24kHz)</option>
                        </select>
                        <span class="tr-hint">ffmpeg รวมไฟล์ให้เนียน — เลือก provider ไหนก็ได้</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 mt-2 pl-4">
                        <label for="f-consent_audio_code_min_unpaid_bills" class="text-sm">บังคับเฉพาะคนที่มีบิลค้างไม่จ่าย ≥</label>
                        <input id="f-consent_audio_code_min_unpaid_bills" type="number" name="consent_audio_code_min_unpaid_bills" min="0" max="99" step="1" class="tr-input" style="width:100px" value="{{ (int) ($settings->consent_audio_code_min_unpaid_bills ?? 0) }}">
                        <span class="text-sm">บิล</span>
                        <span class="tr-hint">0 = บังคับทุกบิลทุกคน / เช่น 2 = เฉพาะคนเคยสร้างบิลแล้วไม่จ่าย ≥ 2 บิล — ลูกค้าใหม่/ดีไม่ต้องกรอก</span>
                    </div>
                </div>
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="enable_consent_quiz" value="0">
                        <input type="checkbox" name="enable_consent_quiz" value="1" class="tr-switch" @checked($settings->enable_consent_quiz ?? false)>
                        <span>
                            <span class="block font-semibold">แบบสอบถามยืนยันเจตนา 5 ข้อ ก่อนสร้างบิล (กันคน "สร้างบิลไม่จ่าย")</span>
                            <span class="tr-help block">เปิด — คนที่เข้าเกณฑ์ "บิลค้างไม่จ่าย" จะต้องตอบ <b>ใช่/ไม่ใช่ 5 ข้อ</b> เชิงจิตวิทยา (ตั้งใจดูดวงจริง / เข้าใจว่าต้องจ่าย / <b>ยอมรับว่าถ้าไม่จ่าย = งดใช้งานเพจ N วัน</b>) จึงจะออกบิล. ตอบ "ไม่ใช่" = ปิดเงียบ ไม่สร้างบิล ไม่แบน. ยอมรับครบแล้วยังไม่จ่าย → แบนอัตโนมัติ N วัน (หมดอายุเอง). ปิด — ไม่ถาม (กล่องกติกาปกติ)</span>
                        </span>
                    </label>
                    <div class="flex flex-wrap items-center gap-2 mt-2 pl-4">
                        <label for="f-consent_quiz_min_unpaid_bills" class="text-sm">บังคับเฉพาะคนที่มีบิลค้างไม่จ่าย ≥</label>
                        <input id="f-consent_quiz_min_unpaid_bills" type="number" name="consent_quiz_min_unpaid_bills" min="0" max="99" step="1" class="tr-input" style="width:100px" value="{{ (int) ($settings->consent_quiz_min_unpaid_bills ?? 2) }}">
                        <span class="text-sm">บิล</span>
                        <span class="tr-hint">0 = ทุกคน / เช่น 2 = เฉพาะคนเคยสร้างบิลแล้วไม่จ่าย ≥ 2 บิล</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 mt-2 pl-4">
                        <label for="f-consent_quiz_ban_days" class="text-sm">ยอมรับแล้วไม่จ่าย → แบน</label>
                        <input id="f-consent_quiz_ban_days" type="number" name="consent_quiz_ban_days" min="1" max="365" step="1" class="tr-input" style="width:100px" value="{{ (int) ($settings->consent_quiz_ban_days ?? 7) }}">
                        <span class="text-sm">วัน</span>
                        <span class="tr-hint">เลขนี้จะโชว์ในคำถามข้อ 5 ด้วย — แบนหมดอายุเองอัตโนมัติ</span>
                    </div>
                    <div class="tr-alert is-warning mt-2"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>การแบนอัตโนมัติใช้ระบบเดียวกับ "แบนคนสร้างบิลเล่นๆ" (<span class="tr-code">enable_bill_troll_ban</span>) — ถ้าปิดระบบแบนนั้น คำถามจะยังถามได้แต่จะไม่แบนจริง</div></div>
                </div>
                </x-royal.section>
            </div>

            <div x-show="tab === 'price'" x-cloak @invalid.capture="tab = 'price'">
                <x-royal.section title="ราคาและเงื่อนไข" icon="fa-coins">
                    <div class="grid md:grid-cols-3 gap-4">
                    <div>
                        <label class="tr-label" for="f-celtic_cross_price">ค่าครู (บาท)</label>
                        <input id="f-celtic_cross_price" type="number" name="celtic_cross_price" class="tr-input" value="{{ $settings->celtic_cross_price ?? 99 }}" min="1" max="9999" step="0.01">
                    </div>
                    <div>
                        <label class="tr-label" for="f-celtic_cross_max_questions">จำนวนคำถาม/บิล (0 = ไม่จำกัด)</label>
                        <input id="f-celtic_cross_max_questions" type="number" name="celtic_cross_max_questions" class="tr-input" value="{{ $settings->celtic_cross_max_questions ?? 0 }}" min="0" max="50">
                        <p class="tr-help">บังคับ enforcement (2026-05-03) — ครบโควต้าจะจบ session ให้คำตอบสุดท้าย</p>
                    </div>
                    <div>
                        <label class="tr-label" for="f-celtic_cross_qa_window_minutes">เวลาถามต่อ (นาที)</label>
                        <input id="f-celtic_cross_qa_window_minutes" type="number" name="celtic_cross_qa_window_minutes" class="tr-input" value="{{ $settings->celtic_cross_qa_window_minutes ?? 15 }}" min="5" max="1440">
                        <p class="tr-help">นับจากคำทำนายแรก — ครบเวลาแล้ว <b>ส่งบทสรุป</b> (default 15 นาที — 2026-05-23 v3)</p>
                    </div>
                    </div>
                </x-royal.section>
                <x-royal.section title="รอลูกค้าพิมพ์จบก่อนตอบ" icon="fa-hourglass-half" hint="ลูกค้าบางคนเล่าเรื่องยาวเป็นชิ้น ๆ ห่างกัน 15-47 วินาที ถ้าหน้าต่างสั้นเกินไป บอทจะตอบคำทำนายเต็มทุกชิ้น (เคสจริง FTU-260902-V9628 ตอบ 9 ครั้งใน 25 นาที) — ระบบจะจับว่าลูกค้าพิมพ์กลับเร็วกว่าที่จะอ่านคำตอบจบ แล้วขยายเวลารอให้เอง">
                    <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="f-celtic_qa_settle_seconds">รอปกติ — Celtic (วินาที)</label>
                        <input id="f-celtic_qa_settle_seconds" type="number" name="celtic_qa_settle_seconds" class="tr-input" value="{{ $settings->celtic_qa_settle_seconds ?? 10 }}" min="0" max="120">
                        <p class="tr-help">ถามข้อเดียวแล้วหยุด (0 = ปิดการรอ ตอบทันที)</p>
                    </div>
                    <div>
                        <label class="tr-label" for="f-pro_session_settle_seconds">รอปกติ — คุยต่อ/ดูดวง 39 (วินาที)</label>
                        <input id="f-pro_session_settle_seconds" type="number" name="pro_session_settle_seconds" class="tr-input" value="{{ $settings->pro_session_settle_seconds ?? 10 }}" min="0" max="120">
                        <p class="tr-help">ใช้กับช่วงคุยต่อหลังบทสรุป + Deep 39</p>
                    </div>
                    <div>
                        <label class="tr-label" for="f-qa_settle_ramble_seconds">รอคนเล่ายาว (วินาที)</label>
                        <input id="f-qa_settle_ramble_seconds" type="number" name="qa_settle_ramble_seconds" class="tr-input" value="{{ $settings->qa_settle_ramble_seconds ?? 50 }}" min="0" max="300">
                        <p class="tr-help">จับได้ว่ายังเล่าไม่จบ → ขยายเป็นเท่านี้ (0 = ไม่ขยาย)</p>
                    </div>
                    <div>
                        <label class="tr-label" for="f-qa_settle_max_seconds">เพดานรวม (วินาที)</label>
                        <input id="f-qa_settle_max_seconds" type="number" name="qa_settle_max_seconds" class="tr-input" value="{{ $settings->qa_settle_max_seconds ?? 180 }}" min="30" max="600">
                        <p class="tr-help">พิมพ์ไม่หยุดก็ต้องตอบ — นับจากข้อความแรกในชุด</p>
                    </div>
                    </div>
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="qa_ramble_brief_reply" value="0">
                        <input type="checkbox" name="qa_ramble_brief_reply" value="1" class="tr-switch" @checked($settings->qa_ramble_brief_reply ?? true)>
                        <span>
                            <span class="block font-semibold">ตอบสั้นแบบรับฟังระหว่างที่ยังเล่าไม่จบ</span>
                            <span class="tr-help block">แม่หมอตอบ 2-3 บรรทัดแสดงว่าฟังอยู่ ชวนให้เล่าต่อ — <b>คำวิเคราะห์เต็มรอตอนเธอหยุดเล่า</b> หรือในบทสรุปท้าย (ซึ่งรวบทุกเรื่องให้อยู่แล้ว) · ระหว่างนิ่งรอ ลูกค้าเห็นแค่จุดสามจุดกำลังพิมพ์ ไม่มีข้อความเพิ่ม</span>
                        </span>
                    </label>
                </div>
                </x-royal.section>
                <x-royal.section title="คุยต่อหลังบทสรุป" icon="fa-handshake">
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="celtic_aftercare_enabled" value="0">
                        <input type="checkbox" name="celtic_aftercare_enabled" value="1" class="tr-switch" @checked($settings->celtic_aftercare_enabled ?? true)>
                        <span>
                            <span class="block font-semibold">ส่งบทสรุปแล้วยังคุยต่อได้ (ไม่วางสายทันที)</span>
                            <span class="tr-help block">เปิด — ครบ "เวลาถามต่อ" แม่หมอส่งบทสรุปตามเดิม <b>แต่ยังอยู่ในสาย</b> ให้ถามต่อเรื่องการทำนายรอบเดิมได้ จนกว่าจะครบเพดานรวม / เงียบนานเกิน / ลูกค้าพิมพ์ "ขอบคุณ" (แล้วแม่หมอกล่าวลา+อวยพร). ปิด — ส่งบทสรุปแล้ววางสายทันทีแบบเดิม</span>
                        </span>
                    </label>
                </div>
                    <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="f-celtic_aftercare_total_minutes">เพดานรวมทั้งรอบ (นาที)</label>
                        <input id="f-celtic_aftercare_total_minutes" type="number" name="celtic_aftercare_total_minutes" class="tr-input" value="{{ $settings->celtic_aftercare_total_minutes ?? 30 }}" min="5" max="1440">
                        <p class="tr-help">นับจากคำถามแรก — ต้อง<b>มากกว่า</b>"เวลาถามต่อ" ถึงจะมีช่วงคุยต่อ (เช่น 15 → 30 = คุยต่อได้อีก 15 นาที)</p>
                    </div>
                    <div>
                        <label class="tr-label" for="f-celtic_aftercare_idle_minutes">เงียบกี่นาทีถึงกล่าวลา</label>
                        <input id="f-celtic_aftercare_idle_minutes" type="number" name="celtic_aftercare_idle_minutes" class="tr-input" value="{{ $settings->celtic_aftercare_idle_minutes ?? 10 }}" min="1" max="120">
                        <p class="tr-help">อย่าตั้งต่ำกว่า 7 — จากบิลจริงลูกค้าเว้นช่วงกลางวง 4-5 นาทีเป็นเรื่องปกติ (จะโดนตัดบทกลางคิด)</p>
                    </div>
                    </div>
                </x-royal.section>
            </div>

            <div x-show="tab === 'bot'" x-cloak>
                <x-royal.section title="สวิตช์พฤติกรรมบอท" icon="fa-robot" hint="ปิดสวิตช์ = บอทหยุดทำพฤติกรรมนั้น (default เปิดทั้งหมด = เหมือนเดิม)">
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="enable_sales_pitch" value="0">
                        <input type="checkbox" name="enable_sales_pitch" value="1" class="tr-switch" @checked($settings->enable_sales_pitch ?? true)>
                        <span>
                            <span class="block font-semibold">กระตุ้นการขาย (AI เสนอเริ่มดูดวงเอง)</span>
                            <span class="tr-help block">เปิด — AI ชวนลูกค้าเริ่มดูดวงเองหลังคุยสร้างความสนิท. ปิด — AI ตอบตามที่ลูกค้าถาม ไม่ชวนขาย</span>
                        </span>
                    </label>
                </div>
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="enable_bill_payment_nudge" value="0">
                        <input type="checkbox" name="enable_bill_payment_nudge" value="1" class="tr-switch" @checked($settings->enable_bill_payment_nudge ?? true)>
                        <span>
                            <span class="block font-semibold">กระตุ้นจ่ายบิล (เตือนบิลค้าง + nudge "กดพร้อมบูชาครู")</span>
                            <span class="tr-help block">เปิด — เตือนลูกค้าที่มีบิลค้างเป็นระยะ + กระตุ้นให้กดยืนยันตอนเงียบ. ปิด — ไม่ทวง/ไม่กระตุ้น (บิลยังหมดอายุเองตามปกติ)</span>
                        </span>
                    </label>
                </div>
                <div>
                    <label class="tr-option">
                        <input type="hidden" name="fortune_consent_cancel_enabled" value="0">
                        <input type="checkbox" name="fortune_consent_cancel_enabled" value="1" class="tr-switch" @checked($settings->fortune_consent_cancel_enabled ?? true)>
                        <span>
                            <span class="block font-semibold">ถามก่อนยกเลิกบิล (เตือนสติตอนลูกค้ายกเลิก)</span>
                            <span class="tr-help block">เปิด — ตอนลูกค้ากดยกเลิก ส่งรูป+ข้อความเตือนสติ (แยกเจตนาเบี้ยว vs ติดขัดจริง). ปิด — ยกเลิกได้เลย ไม่เตือน. (สวิตช์เดียวกับหน้า "กล่องกติกา")</span>
                        </span>
                    </label>
                </div>
                </x-royal.section>
            </div>

            <div x-show="tab === 'prompt'" x-cloak>
                <x-royal.section title="AI Prompts (ขั้นสูง)" icon="fa-wand-magic-sparkles" hint="เว้นว่างเพื่อใช้ default — แก้ที่นี่ถ้าอยากปรับโทน/สไตล์ AI">
                    <div class="tr-alert is-info">
                        <i class="fas fa-circle-info" aria-hidden="true"></i>
                        <div>
                            ตัวแปรที่ใช้ได้: <span class="tr-code">&#123;question&#125; &#123;cards&#125; &#123;brand_name&#125; &#123;sequence&#125;</span>
                            <br>แม่หมอจันทรา ไม่ใช้วันเกิด — ใช้พลังจักรวาล + จิตเจ้าชะตาเท่านั้น
                        </div>
                    </div>
                    <div>
                        <label class="tr-label" for="f-main">Main Prompt — Q1 (full storytelling)</label>
                        <textarea id="f-main" name="celtic_cross_main_prompt" rows="12" class="tr-textarea tr-code"
                                  placeholder="เว้นว่างใช้ default — แต่งคำสั่ง AI ที่นี่ ใช้ตัวแปร &#123;question&#125;, &#123;cards&#125;, &#123;brand_name&#125;">{{ $settings->celtic_cross_main_prompt }}</textarea>
                    </div>
                    <div>
                        <label class="tr-label" for="f-follow">Followup Prompt — Q2/Q3 (no card explain)</label>
                        <textarea id="f-follow" name="celtic_cross_followup_prompt" rows="10" class="tr-textarea tr-code" placeholder="เว้นว่างใช้ default">{{ $settings->celtic_cross_followup_prompt }}</textarea>
                    </div>
                </x-royal.section>
            </div>
        </section>

        <x-royal.savebar />
    </form>
</div>
@endsection
