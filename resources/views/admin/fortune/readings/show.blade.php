{{-- ประวัติการทำนาย — โครง "รายละเอียด" --}}
@extends('layouts.admin-royal')

@section('title', 'รายละเอียดการทำนาย #'.$reading->id)

@section('content')
@php
    // เหตุผลยกเลิกจาก conversation_state
    $cancellationLabel = $reading->getCancellationReasonLabelOrNull();
    $cancellationReason = data_get($reading->conversation_state, 'cancellation_reason');

    // สถานะ = ขั้นในกรวยชุดเดียวกับ Warroom (App\Support\FortuneFunnelStage)
    $funnelStage = \App\Support\FortuneFunnelStage::of($reading);
    $funnelMeta = \App\Support\FortuneFunnelStage::meta($funnelStage);
    $funnelDetail = \App\Support\FortuneFunnelStage::detail($reading);
    $funnelPath = \App\Support\FortuneFunnelStage::path($reading);
    $funnelIndex = array_search($funnelStage, $funnelPath, true);

    // บล็อกจัดการคำทำนายเชิงลึกแบบ manual
    $showDeepActions = $reading->reading_type === 'deep'
        && ($reading->is_paid || ! empty($reading->deep_response) || $reading->conversation_status === 'paid');

    // ตอนนี้ AI กำลังสร้าง (paid แต่ยังไม่มี deep_response)
    $aiProcessing = $reading->conversation_status === 'paid' && empty($reading->deep_response);
    $paidElapsedSec = $aiProcessing ? (int) ($reading->updated_at?->diffInSeconds(now(), true) ?? 0) : 0;
    $primaryProvider = $aiProcessing
        ? strtoupper(\App\Models\FortuneTellingSetting::getSettings()->ai_provider ?? 'gemini')
        : '';
@endphp

<x-royal.page-header :title="'การทำนาย #'.$reading->id" icon="fa-wand-magic-sparkles"
    :sub="($reading->bill_reference ?? '-').' · '.($reading->facebook_user_name ?? 'ไม่ระบุ')"
    :back="route('admin.fortune.bills.index')">
    <a href="{{ route('admin.fortune.readings.edit', $reading) }}" class="tr-btn"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
    <form action="{{ route('admin.fortune.readings.destroy', $reading) }}" method="POST"
          data-confirm="ยืนยันลบการทำนาย #{{ $reading->id }} หรือไม่? การลบไม่สามารถย้อนกลับได้" data-confirm-tone="danger">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
    </form>
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="คำถาม" icon="fa-circle-question">
            @if(is_iterable($reading->questions) && count($reading->questions) > 0)
                <ol class="list-decimal pl-5 space-y-1">
                    @foreach($reading->questions as $question)
                        <li>{{ $question }}</li>
                    @endforeach
                </ol>
            @else
                <x-royal.empty title="ไม่มีคำถาม" />
            @endif
        </x-royal.card>

        @if($reading->user_image_url)
            <x-royal.card title="รูปภาพจากผู้ใช้" icon="fa-image">
                <img src="{{ $reading->user_image_url }}" alt="รูปจากผู้ใช้" class="max-w-full rounded-lg" style="max-height:24rem;" loading="lazy">
            </x-royal.card>
        @endif

        <x-royal.card title="คำทำนาย" icon="fa-wand-magic-sparkles">
            <x-slot:actions>
                <span class="tr-pill">{{ strtoupper((string) $reading->ai_provider) }} / {{ $reading->ai_model }}</span>
                @if($reading->tokens_used)<span class="tr-pill">{{ number_format($reading->tokens_used) }} tokens</span>@endif
            </x-slot:actions>

            <div class="whitespace-pre-wrap">{{ $reading->ai_response }}</div>

            @if($reading->basic_response && $reading->basic_response !== $reading->ai_response)
                <hr class="tr-divider">
                <h3 class="font-semibold mb-2">คำทำนายพื้นฐาน</h3>
                <div class="whitespace-pre-wrap text-tr-muted">{{ \Illuminate\Support\Str::limit($reading->basic_response, 500) }}</div>
            @endif

            @if($reading->deep_response)
                <hr class="tr-divider">
                <div x-data="{ expanded: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <h3 class="font-semibold">คำทำนายเชิงลึก <span class="tr-hint">({{ number_format(mb_strlen($reading->deep_response)) }} ตัวอักษร)</span></h3>
                        <div class="flex gap-2">
                            <button type="button" class="tr-btn tr-btn-sm" @click="expanded = !expanded">
                                <i class="fas" :class="expanded ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
                                <span x-text="expanded ? 'ย่อกลับ' : 'อ่านเต็ม'"></span>
                            </button>
                            <button type="button" class="tr-btn tr-btn-sm"
                                    @click="navigator.clipboard.writeText($refs.deepText.textContent); $dispatch('notify', { type:'success', message:'คัดลอกคำทำนายแล้ว' })">
                                <i class="fas fa-copy" aria-hidden="true"></i> คัดลอก
                            </button>
                        </div>
                    </div>
                    <div x-show="!expanded">
                        <div class="whitespace-pre-wrap text-tr-muted">{{ \Illuminate\Support\Str::limit($reading->deep_response, 500) }}</div>
                        @if(mb_strlen($reading->deep_response) > 500)
                            <button type="button" class="tr-btn tr-btn-ghost tr-btn-sm mt-2" @click="expanded = true">อ่านส่วนที่เหลือ ({{ number_format(mb_strlen($reading->deep_response) - 500) }} ตัวอักษร)</button>
                        @endif
                    </div>
                    <div x-show="expanded" x-cloak>
                        <div x-ref="deepText" class="whitespace-pre-wrap overflow-y-auto pr-2" style="max-height:600px;">{{ $reading->deep_response }}</div>
                    </div>
                </div>
            @endif
        </x-royal.card>

        @if($showDeepActions)
            <x-royal.card title="จัดการคำทำนายเชิงลึก (Manual)" icon="fa-screwdriver-wrench">
                <div class="space-y-3">
                    {{-- Pay-First: ลูกค้าจ่ายแล้วแต่ยังไม่กรอกข้อมูล --}}
                    @if($reading->is_paid && empty($reading->birth_date))
                        <div class="tr-alert is-warning">
                            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                            <div>
                                <strong>รอข้อมูลจากลูกค้า — ยังสร้างคำทำนายไม่ได้</strong>
                                <p>ลูกค้า<strong>จ่าย {{ number_format($reading->amount_paid ?? 39, 0) }}฿ แล้ว</strong> (Pay-First Deep) แต่ยังไม่กรอก <strong>วันเดือนปีเกิด</strong> → AI ทำนายไม่ได้</p>
                                <ul class="list-disc pl-5">
                                    <li>วันเกิด: {{ $reading->birth_date ? $reading->birth_date->format('d/m/Y') : 'ยังไม่กรอก' }}</li>
                                    <li>เวลาเกิด: {{ $reading->birthTimeIsKnown() ? substr((string) $reading->birth_time, 0, 5).' น.' : 'ไม่ทราบ (ยกจันทร์ลัคน์ตามตำรา)' }}</li>
                                    <li>จังหวัดเกิด: {{ $reading->birthProvinceIfKnown() ?? 'ไม่ทราบ (ใช้พิกัดกรุงเทพฯ)' }}</li>
                                    <li>คำถาม: {{ is_array($reading->questions) && count($reading->questions) > 0 ? count($reading->questions).' คำถาม' : 'ยังไม่ถาม' }}</li>
                                </ul>
                                <p>ใช้ปุ่ม <strong>"ส่งขอวันเกิดใหม่"</strong> ด้านล่างเพื่อ push message ให้ลูกค้ากรอกข้อมูล</p>
                            </div>
                        </div>
                    @endif

                    {{-- ชำระแล้วแต่ AI สร้างคำทำนายไม่สำเร็จ --}}
                    @if($reading->is_paid && $reading->conversation_status === 'completed' && empty($reading->deep_response) && ! empty($reading->birth_date))
                        <div class="tr-alert is-danger">
                            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                            <div>
                                <strong>ลูกค้าชำระเงินแล้วแต่ยังไม่มีคำทำนายเชิงลึก!</strong>
                                <p>อาจเกิดจาก: AI API quota หมด, API key หมดอายุ, หรือ provider ล่ม กรุณากดปุ่ม "สร้างคำทำนายเชิงลึก" ด้านล่าง</p>
                                <p class="tr-hint">ตรวจสอบ log: <code class="tr-code">storage/logs/fortune-deep-{{ $reading->id }}.log</code></p>
                            </div>
                        </div>
                    @endif

                    @if($aiProcessing)
                        <div id="ai-processing-banner" class="tr-alert">
                            <i class="fas fa-spinner fa-spin" aria-hidden="true"></i>
                            <div class="flex-1 min-w-0">
                                <strong>AI กำลังสร้างคำทำนาย</strong> <span class="tr-pill">{{ $primaryProvider }}</span>
                                <p>ระบบกำลังประมวลผลคำทำนายเชิงลึก — <b>แอดมินไม่ต้องทำอะไร</b> หน้าจะรีเฟรชอัตโนมัติเมื่อเสร็จ</p>
                                <p class="tr-hint">รอมาแล้ว <span id="ai-elapsed">{{ $paidElapsedSec }}</span> วินาที (ปกติใช้ 30-60 วินาที)</p>
                                <div class="tr-share mt-2"><i id="ai-progress-bar" style="width:5%;--c:var(--tr-gold-line);"></i></div>
                            </div>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-3">
                        @if(empty($reading->deep_response))
                            @if($reading->is_paid && empty($reading->birth_date))
                                <form action="{{ route('admin.fortune.readings.recover-pay-first', $reading) }}" method="POST" data-once
                                      data-confirm="ส่งข้อความ 'ขอวันเกิด' ให้ลูกค้าใหม่หรือไม่?&#10;&#10;ระบบจะ push message ผ่าน POST_PURCHASE_UPDATE — ลูกค้าจะได้รับใน Messenger/LINE">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งขอวันเกิดใหม่</button>
                                </form>
                                <p class="tr-hint">ยังสร้างคำทำนายไม่ได้ — รอลูกค้ากรอกวันเกิดก่อน</p>
                            @else
                                <form action="{{ route('admin.fortune.readings.retry-deep', $reading) }}" method="POST" data-once
                                      data-confirm="ต้องการสร้างคำทำนายเชิงลึกและส่งให้ลูกค้าหรือไม่?&#10;&#10;ระบบจะสร้างคำทำนายใหม่โดย AI และส่งให้ลูกค้าอัตโนมัติ (ใช้เวลา 30-60 วินาที)">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-rotate" aria-hidden="true"></i> สร้างคำทำนายเชิงลึก + ส่งให้ลูกค้า</button>
                                </form>
                            @endif
                        @else
                            <form action="{{ route('admin.fortune.readings.resend-deep', $reading) }}" method="POST" data-once data-confirm="ส่งคำทำนายที่มีอยู่ให้ลูกค้าซ้ำหรือไม่?">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งคำทำนายซ้ำให้ลูกค้า</button>
                            </form>
                            <form action="{{ route('admin.fortune.readings.retry-deep', $reading) }}" method="POST" data-once data-confirm-tone="danger"
                                  data-confirm="ต้องการสร้างคำทำนายเชิงลึกใหม่ทั้งหมดหรือไม่?&#10;&#10;คำทำนายเดิมจะถูกลบ และระบบจะสร้างคำทำนายใหม่โดย AI (ใช้เวลา 30-60 วินาที)">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-rotate" aria-hidden="true"></i> สร้างคำทำนายใหม่</button>
                            </form>
                        @endif
                    </div>
                </div>
            </x-royal.card>
        @endif

        {{-- Admin Ask AI — เลน Deep 39 (คู่แฝดหน้า Celtic) --}}
        @if($reading->reading_type === 'deep' && $reading->is_paid && ! empty($reading->deep_response) && ! empty($reading->birth_date))
            @php $deepAskAiUrl = route('admin.fortune.readings.ask-ai', $reading); @endphp
            <x-royal.card title="Admin Ask AI (ดูดวง 39฿)" icon="fa-robot" hint="แอดมินพิมพ์คำถามแทนลูกค้า → แม่หมอตอบจากดวงจริง + ไพ่ + คำทำนายเดิมของบิลนี้ → ส่งให้ลูกค้าทันที · ไม่ตัดเวลา/โควตาลูกค้า · ไม่เปิดหรือต่อ session">
                <div x-data="adminAskAiDeep()">
                    <p class="tr-hint mb-3">
                        @if($reading->birthTimeIsKnown())
                            ผูกลัคนาจากเวลาเกิด <strong>{{ substr((string) $reading->birth_time, 0, 5) }} น.</strong> (เจ้าชะตาบอกเอง)
                        @else
                            <strong>ยกจันทร์ลัคน์</strong> (ยังไม่ทราบเวลาเกิด — ไม่ผูกลัคนามั่ว)
                        @endif
                        · พิกัด: <strong>{{ $reading->birthProvinceIfKnown() ?? 'กรุงเทพฯ' }}</strong>{{ $reading->birthProvinceIfKnown() ? '' : ' (ค่ากลาง — ยังไม่ได้บอกจังหวัด)' }}
                    </p>
                    <form @submit.prevent="run()" data-confirm-ok="ส่งให้แม่หมอตอบ"
                          :data-confirm="'ส่งคำถามนี้ให้แม่หมอตอบแทนลูกค้า?\n\nคำถาม: ' + question.substring(0, 200) + '\n\nไม่ตัดเวลา/โควตาลูกค้า\nตอบเสร็จส่งถึงลูกค้าทาง LINE/FB อัตโนมัติ\nรอ 30-60 วินาที'">
                        <label class="tr-label" for="f-ask">คำถามที่จะส่งให้แม่หมอตอบ (สูงสุด 1000 ตัวอักษร)</label>
                        <textarea id="f-ask" x-model="question" rows="3" maxlength="1000" :disabled="running" class="tr-textarea" placeholder="เช่น ปีนี้จะได้ย้ายงานไหม / ความรักช่วงนี้เป็นยังไง"></textarea>
                        <div class="flex flex-wrap items-center gap-3 mt-3">
                            <button type="submit" class="tr-btn tr-btn-primary" :disabled="running || question.trim().length < 3">
                                <i class="fas" :class="running ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i>
                                <span x-text="running ? 'แม่หมอกำลังตอบ… ' + elapsedDisplay : 'ส่งให้แม่หมอตอบ + ส่งถึงลูกค้า'"></span>
                            </button>
                            <span class="tr-hint">รอ 30-60 วินาที</span>
                        </div>
                    </form>
                    <div x-show="result" x-cloak class="tr-alert mt-4" :class="result?.success ? 'is-success' : 'is-danger'">
                        <i class="fas" :class="result?.success ? 'fa-circle-check' : 'fa-circle-xmark'" aria-hidden="true"></i>
                        <div>
                            <div x-show="result?.success">
                                <strong x-text="'ตอบแล้ว ' + (result?.pushed ? '· ส่งถึงลูกค้าแล้ว (' + (result?.platform || '') + ')' : '· ส่งถึงลูกค้าไม่สำเร็จ')"></strong>
                                <span class="tr-hint" x-text="'· ' + (result?.response_len || 0) + ' ตัวอักษร · ' + Math.round((result?.elapsed_ms || 0)/1000) + 's'"></span>
                                <p class="whitespace-pre-wrap" x-text="result?.response_full"></p>
                            </div>
                            <p x-show="result && !result.success" x-text="result?.message || 'ไม่สำเร็จ'"></p>
                        </div>
                    </div>
                </div>
            </x-royal.card>
        @endif
    </div>

    <div class="space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="การชำระเงิน" icon="fa-money-bill-wave">
            <div class="flex flex-wrap items-center gap-2 mb-3">
                @if($reading->is_paid)
                    <x-royal.status tone="success" icon="fa-circle-check" label="ชำระแล้ว" />
                @elseif($reading->conversation_status === 'pending_payment')
                    <x-royal.status tone="warning" icon="fa-clock" label="รอชำระ" />
                @elseif($cancellationLabel)
                    <span title="reason key: {{ $cancellationReason }}"><x-royal.status tone="danger" icon="fa-circle-xmark" :label="$cancellationLabel" /></span>
                @elseif($reading->reading_type === 'deep' && $reading->amount_paid > 0)
                    <x-royal.status tone="warning" icon="fa-clock" label="รอชำระ" />
                @else
                    <x-royal.status tone="neutral" icon="fa-gift" label="ฟรี" />
                @endif
                @if($reading->reading_type === 'deep' && ! $reading->is_paid && $reading->amount_paid > 0)
                    <span title="ลูกค้าต้องจ่ายก่อนถึงจะได้รับคำทำนาย — UPA หมดอายุ 30 นาที"><x-royal.status tone="info" icon="fa-circle-info" label="จ่ายก่อนดู" /></span>
                @endif
            </div>
            <dl class="tr-dl">
                <div><dt>จำนวนเงิน</dt><dd class="tr-num">฿{{ number_format($reading->amount_paid, 2) }}</dd></div>
                <div><dt>วันที่ชำระ</dt><dd>{{ $reading->paid_at ? $reading->paid_at->format('d/m/Y H:i') : '-' }}</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="ข้อมูลผู้ใช้" icon="fa-user">
            <dl class="tr-dl">
                <div><dt>ชื่อ</dt><dd>{{ $reading->facebook_user_name ?? 'ไม่ระบุ' }}</dd></div>
                {{-- คอลัมน์ชื่อ facebook_user_id แต่เก็บ id ของทุกช่องทาง — ป้ายต้องบอกช่องทางจริง --}}
                <div><dt>{{ $reading->platform === 'telegram' ? 'Telegram ID' : ($reading->platform === 'line' ? 'LINE ID' : 'Facebook ID') }}</dt><dd class="tr-code break-all">{{ $reading->facebook_user_id }}</dd></div>
                <div><dt>วันที่</dt><dd>{{ $reading->created_at->format('d/m/Y H:i:s') }}</dd></div>
                <div><dt>ช่องทาง</dt><dd>{{ $reading->response_type === 'comment' ? 'Comment' : 'Private Message' }}</dd></div>
                <div><dt>ประเภทคำทำนาย</dt><dd>{{ $reading->getReadingTypeLabel() }}</dd></div>
                @if($reading->birth_date)
                    <div><dt>วันเกิด</dt><dd>
                        {{ $reading->birth_date->format('d/m/Y') }}
                        @if($reading->birthTimeIsKnown())
                            {{ substr((string) $reading->birth_time, 0, 5) }} น.
                        @elseif($reading->birth_time)
                            <span class="tr-hint">{{ substr((string) $reading->birth_time, 0, 5) }} น. (ค่ามาตรฐาน)</span>
                        @else
                            <span class="tr-hint">ไม่ทราบเวลา (ยกจันทร์ลัคน์ตามตำรา)</span>
                        @endif
                    </dd></div>
                    <div><dt>จังหวัดเกิด</dt><dd>
                        @if($reading->birthProvinceIfKnown())
                            {{-- ต้องใช้บล็อก php แบบเปิด-ปิด — match() มีวงเล็บซ้อน แบบวงเล็บ Blade จะพัง --}}
                            @php
                                $provSrc = match ($reading->birth_province_source) {
                                    'admin' => 'แอดมินกรอก',
                                    'inherited' => 'จากบิลเก่าของลูกค้าคนนี้',
                                    default => 'เจ้าชะตาบอกเอง',
                                };
                            @endphp
                            {{ $reading->birth_province }} <span class="tr-hint">({{ $provSrc }})</span>
                        @else
                            <span class="tr-hint">ไม่ทราบจังหวัด (ใช้พิกัดกรุงเทพฯ)</span>
                        @endif
                    </dd></div>
                @endif
                @if(! empty($reading->categories))
                    <div><dt>หมวดหมู่</dt><dd class="flex flex-wrap gap-1 justify-end">@foreach($reading->categories as $cat)<span class="tr-pill">{{ $cat }}</span>@endforeach</dd></div>
                @endif
                @if($reading->bill_reference)
                    <div><dt>เลขที่บิล</dt><dd class="tr-code">{{ $reading->bill_reference }}</dd></div>
                @endif
            </dl>
        </x-royal.card>

        <x-royal.card title="สถานะ Conversation" icon="fa-list-check" hint="ชุดเดียวกับ Warroom">
            <p class="font-semibold">{{ $funnelMeta['label'] }}</p>
            @if($funnelDetail)<p class="tr-hint">{{ $funnelDetail }}</p>@endif
            <p class="tr-code tr-hint">{{ $reading->conversation_status ?? '—' }}</p>
            <ul class="mt-3 space-y-2">
                @foreach($funnelPath as $i => $stepKey)
                    @php
                        $isCurrent = $i === $funnelIndex;
                        $isPast = $funnelIndex !== false && $i < $funnelIndex;
                    @endphp
                    <li class="flex items-center gap-2 {{ $isCurrent ? 'font-semibold' : ($isPast ? 'text-tr-success' : 'text-tr-muted') }}">
                        <i class="fa-fw {{ $isPast ? 'fas fa-circle-check' : ($isCurrent ? 'fas fa-circle-dot text-tr-gold-ink' : 'far fa-circle') }}" aria-hidden="true"></i>
                        <span>{{ \App\Support\FortuneFunnelStage::meta($stepKey)['label'] }}</span>
                        @if($isCurrent)<span class="tr-pill ml-auto">ปัจจุบัน</span>@endif
                    </li>
                @endforeach
            </ul>
        </x-royal.card>

        @if($reading->reading_image_url)
            <x-royal.card title="Birth Chart" icon="fa-chart-pie" hint="ภาพดวงดาวที่ส่งให้ผู้ใช้">
                <img src="{{ $reading->reading_image_url }}" alt="Birth Chart" class="max-w-full mx-auto rounded-lg" style="max-height:20rem;" loading="lazy">
            </x-royal.card>
        @endif

        <x-royal.card title="สถิติ" icon="fa-chart-simple">
            <dl class="tr-dl">
                <div><dt>จำนวนการดู</dt><dd class="tr-num">{{ number_format($reading->view_count) }}</dd></div>
                <div><dt>คะแนน</dt><dd>{{ $reading->rating ? $reading->getRatingStars() : '-' }}</dd></div>
                <div><dt>ตอบกลับเมื่อ</dt><dd>{{ $reading->responded_at ? $reading->responded_at->format('d/m/Y H:i') : 'ยังไม่ตอบ' }}</dd></div>
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
@if($aiProcessing)
<script>
    (function () {
        // 🔗 endpoint สถานะ + element references
        const statusUrl       = '{{ route('admin.fortune.readings.status', $reading) }}';
        const progressBar     = document.getElementById('ai-progress-bar');
        const banner          = document.getElementById('ai-processing-banner');
        const elapsedDisplay  = document.getElementById('ai-elapsed');
        const initialElapsed  = {{ $paidElapsedSec ?? 0 }};
        const startedAt       = Date.now();
        const maxWaitMs       = 180 * 1000; // 3 นาที

        const tick = setInterval(async () => {
            const elapsedSec   = (Date.now() - startedAt) / 1000;
            const totalElapsed = Math.round(initialElapsed + elapsedSec);

            // อัพเดท elapsed counter ทุก 1 วินาที
            if (elapsedDisplay) {
                elapsedDisplay.textContent = totalElapsed;
            }

            // อัพเดท progress bar (visual only)
            if (progressBar) {
                const progress = Math.min(95, (totalElapsed / 60) * 100);
                progressBar.style.width = progress + '%';
            }

            // ตรวจ timeout
            if (Date.now() - startedAt > maxWaitMs) {
                clearInterval(tick);
                if (banner) {
                    banner.innerHTML = '<p class="font-semibold">AI ใช้เวลานานกว่าปกติ — กรุณารีเฟรชหน้าด้วยตัวเอง หรือกดปุ่มสร้างคำทำนายใหม่</p>';
                }
                return;
            }

            // เช็ค status (silent — ไม่รบกวน UI)
            try {
                const res = await fetch(statusUrl, {
                    headers: { 'Accept': 'application/json' },
                    cache: 'no-store',
                });
                if (!res.ok) return;
                const data = await res.json();
                if (data.ready) {
                    clearInterval(tick);
                    if (progressBar) progressBar.style.width = '100%';
                    if (banner) {
                        banner.innerHTML = '<p class="font-semibold text-tr-success">คำทำนายเสร็จแล้ว — กำลังโหลดผล...</p>';
                    }
                    // หน่วงสั้น ๆ ให้ user เห็น "เสร็จแล้ว" ก่อน reload
                    setTimeout(() => window.location.reload(), 600);
                }
            } catch (e) {
                // เงียบ — รอบหน้าจะลองใหม่
            }
        }, 3000);
    })();
</script>
@endif
<script>
// 🤖 (2026-09-02) Admin Ask AI — เลน Deep 39 (โครงเดียวกับ adminAskAi ของหน้า Celtic)
function adminAskAiDeep() {
    return {
        question: '',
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
                this.elapsedDisplay = Math.floor((Date.now() - this.startedAt) / 1000) + 's';
            }, 1000);

            try {
                const res = await fetch('{{ $deepAskAiUrl ?? '' }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ question: this.question }),
                });

                if (!res.ok) {
                    const errBody = await res.json().catch(() => ({ message: 'HTTP ' + res.status }));
                    this.result = { success: false, message: errBody.message || ('HTTP ' + res.status) };
                } else {
                    this.result = await res.json();
                    if (this.result.success) this.question = '';
                }
            } catch (e) {
                this.result = { success: false, message: 'Network error: ' + e.message };
            } finally {
                this.running = false;
                if (this.timerInterval) { clearInterval(this.timerInterval); this.timerInterval = null; }
            }
        },
    };
}
</script>
@endpush
