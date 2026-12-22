{{-- แก้ไขการทำนาย — โครง "ฟอร์ม" · action/@method(PUT)/ชื่อ field เดิมทุกตัว --}}
@extends('layouts.admin-royal')

@section('title', 'แก้ไขการทำนาย #'.$reading->id)

@section('content')
@php
    $cancellationLabel = $reading->getCancellationReasonLabelOrNull();
    $cancellationReason = data_get($reading->conversation_state, 'cancellation_reason');
    $cancelledAt = data_get($reading->conversation_state, 'cancelled_at');
@endphp

<x-royal.page-header :title="'แก้ไขการทำนาย #'.$reading->id" icon="fa-pen"
    :sub="'ลูกค้า: '.($reading->facebook_user_name ?? 'ไม่ระบุ').' · บิล: '.($reading->bill_reference ?? '-')"
    :back="route('admin.fortune.readings.show', $reading)" />

<div class="space-y-4 md:space-y-5">
    @if($cancellationLabel)
        <div class="tr-alert is-danger">
            <i class="fas fa-circle-xmark" aria-hidden="true"></i>
            <div>
                <strong>{{ $cancellationLabel }}</strong>
                <p>เหตุผล: <code class="tr-code">{{ $cancellationReason }}</code>@if($cancelledAt) · เวลายกเลิก: {{ \Carbon\Carbon::parse($cancelledAt)->format('Y-m-d H:i') }}@endif</p>
            </div>
        </div>
    @endif

    <form action="{{ route('admin.fortune.readings.update', $reading) }}" method="POST" data-once data-confirm="ยืนยันการแก้ไขการทำนายนี้?">
        @csrf
        @method('PUT')

        <div class="space-y-4 md:space-y-5">
            <section class="tr-card">
                <x-royal.section title="สถานะบิล" icon="fa-money-bill-wave">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="tr-label" for="f-status">สถานะ Conversation</label>
                            {{-- ใช้ชื่อสถานะชุดเดียวกับ Warroom + ใส่สถานะปัจจุบันเสมอ ไม่งั้นเบราว์เซอร์เลือกตัวแรกให้เองแล้วบิลหลุดขั้นตอนเงียบ ๆ --}}
                            @php
                                $statusOptions = \App\Support\FortuneFunnelStage::STATUS_NAMES
                                    + [\App\Support\FortuneFunnelStage::REJECTED_STATUS => 'ยกเลิก (ปฏิเสธจากแอป)'];
                                if (! array_key_exists((string) $reading->conversation_status, $statusOptions)) {
                                    $statusOptions[(string) $reading->conversation_status] = (string) $reading->conversation_status;
                                }
                            @endphp
                            <select id="f-status" name="conversation_status" class="tr-select">
                                @foreach($statusOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('conversation_status', $reading->conversation_status) === $value)>{{ $label }} ({{ $value }})</option>
                                @endforeach
                            </select>
                            @error('conversation_status')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="f-paid">ชำระเงินแล้ว?</label>
                            <select id="f-paid" name="is_paid" class="tr-select">
                                <option value="0" @selected(old('is_paid', $reading->is_paid) == false)>ยังไม่ชำระ</option>
                                <option value="1" @selected(old('is_paid', $reading->is_paid) == true)>ชำระแล้ว</option>
                            </select>
                        </div>
                        <div>
                            <label class="tr-label" for="f-amount">จำนวนเงิน (฿)</label>
                            <input id="f-amount" type="number" name="amount_paid" step="0.01" min="0" value="{{ old('amount_paid', $reading->amount_paid) }}" class="tr-input">
                            @error('amount_paid')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="f-paidat">วันที่ชำระ</label>
                            <input id="f-paidat" type="datetime-local" name="paid_at" value="{{ old('paid_at', $reading->paid_at?->format('Y-m-d\TH:i')) }}" class="tr-input">
                            <p class="tr-help">ถ้าเลือก "ชำระแล้ว" แต่ปล่อยว่าง → ระบบใช้เวลาปัจจุบัน</p>
                        </div>
                    </div>
                </x-royal.section>
            </section>

            <section class="tr-card">
                <x-royal.section title="ข้อมูลลูกค้า" icon="fa-user-pen" hint="ใช้กรณีลูกค้ากรอกผิด/ค้าง — แอดมินแก้แทนได้ทั้งวันเกิด คำถาม และจับไพ่">
                    <div class="space-y-4">
                        <div class="grid md:grid-cols-2 gap-4">
                            <div>
                                <label class="tr-label" for="f-bdate">วันเกิด (ค.ศ.)</label>
                                <input id="f-bdate" type="date" name="birth_date" value="{{ old('birth_date', $reading->birth_date?->format('Y-m-d')) }}" class="tr-input">
                                <p class="tr-help">ปัจจุบัน: {{ $reading->birth_date ? $reading->birth_date->format('d M Y (ค.ศ.)') : 'ยังไม่กรอก' }}</p>
                                @error('birth_date')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="tr-label" for="f-btime">เวลาเกิด (ถ้าทราบ)</label>
                                <input id="f-btime" type="time" name="birth_time" value="{{ old('birth_time', $reading->birthTimeIsKnown() ? substr((string) $reading->birth_time, 0, 5) : '') }}" class="tr-input">
                                <p class="tr-help">ปัจจุบัน: {{ substr((string) ($reading->birth_time ?: '12:00'), 0, 5) }} น. {{ $reading->birthTimeIsKnown() ? '(เจ้าชะตาบอกเอง)' : '— ไม่ทราบเวลาเกิด ระบบจะยกจันทร์ลัคน์ตามตำราแทน' }} · ลัคนา/ภพจะคำนวณใหม่ทันทีที่บันทึก (คำทำนายที่ส่งไปแล้วไม่เปลี่ยน — กด "สร้างใหม่" ถ้าต้องการ)</p>
                                @error('birth_time')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <div>
                            <label class="tr-label" for="f-prov">จังหวัดที่เกิด (ถ้าทราบ)</label>
                            <select id="f-prov" name="birth_province" class="tr-select">
                                <option value="">— ไม่ทราบ (ใช้พิกัดกรุงเทพฯ เป็นค่ากลาง) —</option>
                                @foreach(\App\Support\ThaiProvinces::all() as $province)
                                    <option value="{{ $province }}" @selected(old('birth_province', $reading->birth_province) === $province)>{{ $province }}</option>
                                @endforeach
                            </select>
                            <p class="tr-help">
                                ปัจจุบัน:
                                @if($reading->birthProvinceIfKnown())
                                    {{-- ต้องใช้บล็อก php แบบเปิด-ปิด — coords()/match() มีวงเล็บซ้อน แบบวงเล็บจะพัง --}}
                                @php
                                    $coords = \App\Support\ThaiProvinces::coords($reading->birth_province);
                                    $provSrc = match ($reading->birth_province_source) {
                                        'admin' => 'แอดมินกรอก',
                                        'inherited' => 'ยืมจากบิลเก่าของลูกค้าคนนี้',
                                        default => 'เจ้าชะตาบอกเอง',
                                    };
                                    $lmt = \App\Support\ThaiProvinces::localMeanTimeOffsetMinutes($reading->birth_province);
                                    // ⚠️ ประกอบสตริงในนี้ให้จบ — directive ที่ติดหลังตัวอักษร (เช่น "°E" ตามด้วย if)
                                    //    Blade จะไม่คอมไพล์ให้ (ต้องมีขอบเขตคำหน้า @) แล้วตัวปิดจะไปจับผิดคู่ = หน้าพัง
                                    $coordText = '';
                                    if ($coords) {
                                        $coordText = number_format($coords['lat'], 2).'°N '.number_format($coords['lon'], 2).'°E';
                                        if ($lmt !== null) {
                                            $coordText .= ' · เวลาอัตโนมัติ '.($lmt > 0 ? '+' : '').$lmt.' นาที';
                                        }
                                        $coordText = '('.$coordText.')';
                                    }
                                @endphp
                                <strong>{{ $reading->birth_province }}</strong>
                                    {{ $coordText }} · {{ $provSrc }}
                                @else
                                    ยังไม่ทราบ — ผูกลัคนาด้วยพิกัดกรุงเทพฯ เป็นค่ากลาง
                                @endif
                                <br>จังหวัดเกิดทำให้ลัคนาแม่นขึ้น — เหนือสุดกับใต้สุดของไทยต่างกันได้ถึง ~9° (ข้ามราศีได้ถ้าเกิดต้น/ท้ายราศี) · บันทึกแล้วผังคำนวณใหม่ทันที
                            </p>
                        </div>

                        <div>
                            <label class="tr-label" for="f-q">คำถาม (1 บรรทัด / 1 คำถาม)</label>
                            @php
                                $currentQuestions = is_array($reading->questions) ? $reading->questions : [];
                                $questionsText = implode("\n", $currentQuestions);
                                $tarotCards = $reading->getCollectedTarotCards();
                            @endphp
                            <textarea id="f-q" name="questions_input" rows="5" class="tr-textarea" placeholder="ดวงความรักปีนี้จะเป็นยังไง&#10;งานจะมั่นคงไหม&#10;การเงินช่วงนี้">{{ old('questions_input', $questionsText) }}</textarea>
                            <p class="tr-help">ปัจจุบัน: {{ count($currentQuestions) }} คำถาม</p>
                        </div>

                        <div>
                            <span class="tr-label">ไพ่ที่จับ</span>
                            @if(count($tarotCards) > 0)
                                <ol class="space-y-1">
                                    @foreach($tarotCards as $idx => $card)
                                        <li class="flex flex-wrap items-center gap-2 rounded-lg border border-tr-border px-3 py-2">
                                            <span class="tr-num text-tr-gold-ink">#{{ $idx + 1 }}</span>
                                            <b>{{ $card['card_name_th'] ?? '?' }}</b>
                                            <span class="tr-hint">({{ $card['card_name_en'] ?? '?' }})</span>
                                            @if(! empty($card['is_reversed']))<span class="tr-pill is-warning">กลับหัว</span>@endif
                                        </li>
                                    @endforeach
                                </ol>
                            @else
                                <p class="tr-hint mb-2">ยังไม่ได้จับไพ่</p>
                                <label class="tr-option">
                                    <input type="checkbox" class="tr-check" name="pick_tarot_random" value="1">
                                    <span>จับไพ่ random ให้ตอน save (admin manual pick)</span>
                                </label>
                            @endif
                        </div>

                        @if($reading->is_paid && empty($reading->deep_response))
                            <div class="tr-alert"><i class="fas fa-circle-info" aria-hidden="true"></i><div><strong>หลังบันทึกข้อมูลครบ</strong> (วันเกิด + คำถาม + ไพ่) → กลับไปหน้ารายละเอียดแล้วกดปุ่ม <strong>"สร้างคำทำนายเชิงลึก"</strong> เพื่อ trigger AI</div></div>
                        @endif
                    </div>
                </x-royal.section>
            </section>

            <section class="tr-card">
                <x-royal.section title="คำทำนาย" icon="fa-wand-magic-sparkles">
                    <div class="space-y-4">
                        <div>
                            <label class="tr-label" for="f-deep">คำทำนายเชิงลึก (Deep Response) <span class="tr-hint">— คำทำนายที่ลูกค้าจ่ายเงินซื้อ</span></label>
                            <textarea id="f-deep" name="deep_response" rows="20" class="tr-textarea">{{ old('deep_response', $reading->deep_response) }}</textarea>
                            <p class="tr-help">ความยาวปัจจุบัน: {{ mb_strlen($reading->deep_response ?? '') }} ตัวอักษร (สูงสุด 50,000)</p>
                            @error('deep_response')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="tr-label" for="f-basic">คำทำนายพื้นฐาน (Basic Response)</label>
                            <textarea id="f-basic" name="basic_response" rows="8" class="tr-textarea">{{ old('basic_response', $reading->basic_response) }}</textarea>
                        </div>
                        <div>
                            <label class="tr-label" for="f-ai">AI Response (legacy)</label>
                            <textarea id="f-ai" name="ai_response" rows="6" class="tr-textarea">{{ old('ai_response', $reading->ai_response) }}</textarea>
                        </div>
                    </div>
                </x-royal.section>
            </section>

            <section class="tr-card">
                <x-royal.section title="บันทึกการแก้ไข" icon="fa-clipboard" hint="เก็บใน audit log พร้อมชื่อแอดมินที่แก้ + เวลา">
                    <label class="tr-label" for="f-note">หมายเหตุ</label>
                    <input id="f-note" type="text" name="admin_note" maxlength="500" class="tr-input" placeholder="เช่น: แก้คำทำนายเรื่องเงินตามที่ลูกค้าร้องเรียน, อัพเดทสถานะบิลจริง">
                </x-royal.section>
            </section>
        </div>

        <x-royal.savebar label="บันทึกการแก้ไข" :cancel="route('admin.fortune.readings.show', $reading)" />
    </form>

    @php $audits = $reading->getConversationState('admin_edits', []); @endphp
    @if(! empty($audits))
        <x-royal.card title="ประวัติการแก้ไข" icon="fa-clock-rotate-left">
            <ul class="space-y-2">
                @foreach(array_reverse($audits) as $audit)
                    <li class="rounded-lg border border-tr-border px-3 py-2">
                        <span class="tr-num tr-hint">{{ \Carbon\Carbon::parse($audit['edited_at'])->format('d/m/Y H:i:s') }}</span> — โดย <b>{{ $audit['edited_by'] }}</b>
                        @if(! empty($audit['note']))<div class="tr-hint">{{ $audit['note'] }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </x-royal.card>
    @endif
</div>
@endsection
