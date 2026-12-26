@extends('layouts.admin-royal')

@section('title', 'ตรวจยืนยันตัวตน eKYC')

@section('content')
{{-- 🪪 หน้าตรวจ AI eKYC (ธีม V4) — รูปหน้าจากบัตร ↔ ใบหน้าตอนยืนยัน · คะแนน AI · ข้อมูลจากบัตร · ตัดสิน --}}
@php
    $kyc = $kycVerification;
    $user = $kyc->user;
    $t = $ekyc['thresholds'];

    $thaiMonths = [1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $thaiDate = function ($date) use ($thaiMonths) {
        return $date ? $date->day.' '.$thaiMonths[$date->month].' '.($date->year + 543) : '-';
    };

    // สีตามคะแนน: ผ่านเกณฑ์ = เขียว · ใกล้เกณฑ์ = ทอง · ต่ำ = แดง
    $tone = function ($value, $pass, $warn = null) {
        if ($value === null) {
            return ['var(--tr-muted)'];
        }
        if ($value >= $pass) {
            return ['var(--tr-success)'];
        }
        if ($warn !== null && $value >= $warn) {
            return ['var(--tr-warning)'];
        }

        return ['var(--tr-danger)'];
    };

    $cosine = $ekyc['cosine'];
    $matchDisplay = $ekyc['match_score'] ?? $cosine;
    $matchTone = $tone($cosine, $t['auto_approve_match'], $t['review_match']);
    $liveTone = $tone($ekyc['liveness'], $t['min_liveness']);
    $ocrTone = $tone($ekyc['ocr'], $t['min_ocr']);
    $cardTone = $tone($ekyc['card_real'], $t['min_card_real']);
    $realTone = $tone($ekyc['real'], $t['min_real']);

    $challengeTotal = count($ekyc['challenges']);
    $challengePassed = count(array_filter($ekyc['challenges']));
    $challengeNames = \App\Services\Ekyc\EkycService::CHALLENGE_LABELS;

    // [โทนป้าย, ไอคอน, ข้อความ]
    $statusPill = match ($kyc->status) {
        'pending' => ['warning', 'fa-clock', 'รอตรวจ'],
        'approved' => ['success', 'fa-circle-check', 'อนุมัติแล้ว'],
        'rejected' => ['danger', 'fa-circle-xmark', 'ปฏิเสธ'],
        'retake' => ['info', 'fa-camera', 'ให้ถ่ายใหม่'],
        default => ['neutral', 'fa-circle', $kyc->status],
    };
    $decisionLabel = match ($kyc->ai_decision) {
        'approved' => 'AI อนุมัติเอง',
        'review' => 'AI ส่งให้คนตรวจ',
        'retake' => 'AI ให้ถ่ายใหม่',
        default => 'ยังไม่ประมวลผล',
    };
    $mainReason = $ekyc['reason_texts'][0] ?? null;
    $corrections = $ekyc['corrections'];
    $imgCardFace = $ekyc['has_card_face'] ? route('admin.kyc.image', [$kyc, 'card_face']) : null;
    $imgBest = $ekyc['has_best_frame'] ? route('admin.kyc.image', [$kyc, 'best_frame']) : null;
    $imgCard = $ekyc['has_card'] ? route('admin.kyc.image', [$kyc, 'card']) : null;
    $canManage = auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('manage_kyc');
    $imageCards = [
        ['รูปจากบัตร (AI ตัดอัตโนมัติ)', $imgCardFace, '3/4'],
        ['ใบหน้าตอนยืนยัน (เฟรมที่ดีที่สุด)', $imgBest, '3/4'],
        ['บัตรประชาชน (รูปที่ผู้ใช้ถ่าย)', $imgCard, '16/10'],
    ];
@endphp

@php
    $scores = [
        // [หัวข้อ, ตัวเลขที่โชว์, สี, สัดส่วนแถบ 0-1]
        'match' => ['ใบหน้าตรงกับบัตร', $matchDisplay !== null ? number_format($matchDisplay, 2) : '-', $matchTone[0], $matchDisplay],
        'live' => ['เป็นคนจริง (liveness)', $ekyc['liveness'] !== null ? number_format($ekyc['liveness'], 2) : '-', $liveTone[0], $ekyc['liveness']],
        'ocr' => ['อ่านบัตร (OCR)', $ekyc['ocr'] !== null ? number_format($ekyc['ocr'] * 100).'%' : '-', $ocrTone[0], $ekyc['ocr']],
        'card' => ['บัตรของจริง', $ekyc['card_real'] !== null ? number_format($ekyc['card_real'], 2) : '-', $cardTone[0], $ekyc['card_real']],
    ];
@endphp

<div class="space-y-4 md:space-y-5" x-data="{ reject: @js($errors->has('rejection_reason')), retake: false, zoom: null }" @keydown.escape.window="reject = false; retake = false; zoom = null">

    <x-royal.page-header :title="'ตรวจยืนยันตัวตน · '.($user?->name ?: 'ไม่ระบุชื่อ')" icon="fa-id-card" sub="ผลตรวจจาก AI eKYC — เทียบรูปบัตรกับใบหน้าก่อนตัดสิน" :back="route('admin.kyc.index')">
        <x-royal.status :tone="$statusPill[0]" :icon="$statusPill[1]" :label="$statusPill[2]" />
        <span class="tr-pill">{{ $decisionLabel }}</span>
    </x-royal.page-header>

    @if($kyc->status === 'pending' && $mainReason)
        <x-royal.alert tone="warning">AI ไม่มั่นใจ: {{ $mainReason }}</x-royal.alert>
    @endif
    {{-- เช็คบัตรซ้ำสด ณ ตอนเปิดหน้า (อีกบัญชีอาจยืนยันด้วยบัตรนี้ระหว่างรอตรวจ — อนุมัติซ้ำไม่ได้) --}}
    @if(! empty($ekyc['duplicate_now']))
        <x-royal.alert tone="danger">ตอนนี้เลขบัตรนี้ยืนยันตัวตนกับบัญชีอื่นแล้ว — อนุมัติบัญชีนี้ไม่ได้</x-royal.alert>
    @endif

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <div class="xl:col-span-2 space-y-4 min-w-0">

            {{-- รูป: หน้าจากบัตร · ใบหน้าตอนยืนยัน · บัตร --}}
            <x-royal.card title="รูปสำหรับเทียบ" icon="fa-images">
                <div class="grid sm:grid-cols-3 gap-3">
                    @foreach($imageCards as [$label, $src, $ratio])
                        <div class="min-w-0">
                            <div class="tr-hint mb-2">{{ $label }}</div>
                            @if($src)
                                <button type="button" class="flex w-full items-center justify-center rounded-lg overflow-hidden border border-tr-border bg-tr-sunken cursor-zoom-in" style="aspect-ratio:{{ $ratio }};" @click="zoom = @js($src)">
                                    <img src="{{ $src }}" alt="{{ $label }}" loading="lazy" referrerpolicy="no-referrer" class="max-w-full max-h-full object-contain">
                                </button>
                            @else
                                <div class="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-tr-border text-tr-muted" style="aspect-ratio:{{ $ratio }};">
                                    <i class="fas fa-image" aria-hidden="true"></i> ไม่มีรูปนี้
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                <p class="tr-help mt-3"><i class="fas fa-shield-halved" aria-hidden="true"></i> เปิดดูรูปถูกบันทึกในประวัติการเข้าถึง (PDPA)</p>
            </x-royal.card>

            {{-- คะแนน AI --}}
            <x-royal.card title="คะแนนจาก AI" icon="fa-robot">
                <div class="grid sm:grid-cols-2 gap-x-6 gap-y-5">
                    @foreach($scores as $key => [$label, $value, $color, $ratio])
                        <div class="min-w-0">
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="text-tr-muted">{{ $label }}</span>
                                <b class="tr-num" style="font-size:24px; color:{{ $color }};">{{ $value }}</b>
                            </div>
                            <div class="h-2 rounded-full bg-tr-sunken overflow-hidden my-1"><div class="h-full" style="width:{{ (int) round(max(0, min(1, (float) ($ratio ?? 0))) * 100) }}%; background:{{ $color }};"></div></div>
                            <div class="tr-hint">
                                @if($key === 'match')
                                    cosine {{ $cosine !== null ? number_format($cosine, 3) : '-' }} · อนุมัติเองเมื่อ ≥ {{ number_format($t['auto_approve_match'], 2) }} · ให้ถ่ายใหม่เมื่อ &lt; {{ number_format($t['retake_match'], 2) }}
                                @elseif($key === 'live')
                                    ทำครบ {{ $challengePassed }}/{{ $challengeTotal }} คำสั่ง · หน้าจริง {{ $ekyc['real'] !== null ? number_format($ekyc['real'], 2) : '-' }}
                                    <span style="color:{{ $realTone[0] }};">({{ ($ekyc['real'] ?? 0) >= $t['min_real'] ? 'ไม่พบจอ/กระดาษ' : 'สงสัยรูปจากจอ/กระดาษ' }})</span>
                                @elseif($key === 'ocr')
                                    @if($ekyc['checksum_ok'] === true)
                                        เลข 13 หลักผ่านหลักตรวจสอบ
                                    @elseif($ekyc['checksum_ok'] === false)
                                        <span class="text-tr-danger">เลข 13 หลักไม่ผ่านหลักตรวจสอบ</span>
                                    @else
                                        อ่านเลขบัตรไม่ได้
                                    @endif
                                @else
                                    {{ ($ekyc['card_real'] ?? 0) >= $t['min_card_real'] ? 'ไม่พบแสงจอ/ขอบกระดาษ' : 'สงสัยถ่ายจากจอหรือสำเนา' }}
                                @endif
                            </div>
                            @if($key === 'live' && $challengeTotal > 0)
                                <div class="flex flex-wrap gap-1.5 mt-2">
                                    @foreach($ekyc['challenges'] as $challenge => $passed)
                                        <span class="tr-pill is-{{ $passed ? 'success' : 'danger' }}"><i class="fas {{ $passed ? 'fa-check' : 'fa-xmark' }}" aria-hidden="true"></i>{{ $challengeNames[$challenge] ?? $challenge }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-royal.card>

            {{-- ข้อมูลจากบัตร --}}
            <x-royal.card title="ข้อมูลจากบัตร" icon="fa-address-card">
                <dl class="grid sm:grid-cols-2 2xl:grid-cols-3 gap-x-6 gap-y-4 m-0">
                    <div>
                        <dt class="tr-hint">เอกสารที่ใช้</dt>
                        <dd class="font-bold m-0">{{ $ekyc['document_label'] ?: '-' }}</dd>
                        <dd class="tr-hint m-0">ประเทศผู้ออก: {{ $ekyc['document_country'] ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="tr-hint">ชื่อตามบัตร</dt>
                        <dd class="font-bold m-0">{{ $kyc->name_th ?: '-' }}</dd>
                        @foreach(['name_th', 'name_en'] as $nameField)
                            @if(isset($corrections[$nameField]))
                                <dd class="m-0 text-tr-warning"><i class="fas fa-pen" aria-hidden="true"></i> ผู้ใช้แก้เอง{{ ($corrections[$nameField]['minor'] ?? false) ? ' เล็กน้อย' : '' }} (AI อ่านได้: {{ $corrections[$nameField]['ocr'] ?? '-' }})</dd>
                            @endif
                        @endforeach
                        @if($kyc->name_en)<dd class="tr-hint m-0">{{ $kyc->name_en }}</dd>@endif
                    </div>
                    <div>
                        <dt class="tr-hint">ชื่อบัญชี</dt>
                        <dd class="font-bold m-0">{{ $user?->name ?: '-' }}
                            <span class="text-tr-{{ $ekyc['name_matches_account'] ? 'success' : 'warning' }}">· {{ $ekyc['name_matches_account'] ? 'ตรงกัน' : 'ไม่ตรงกัน' }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="tr-hint">วันเกิด</dt>
                        <dd class="font-bold m-0">{{ $thaiDate($kyc->birth_date) }}</dd>
                        @if(isset($corrections['birth_date']))
                            <dd class="m-0 text-tr-warning"><i class="fas fa-pen" aria-hidden="true"></i> ผู้ใช้แก้เอง (AI อ่านได้: {{ $corrections['birth_date']['ocr'] ?? '-' }})</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="tr-hint">บัตรหมดอายุ</dt>
                        <dd class="font-bold m-0">{{ $ekyc['lifelong'] && ! $kyc->card_expiry ? 'ตลอดชีพ' : $thaiDate($kyc->card_expiry) }}</dd>
                    </div>
                    <div>
                        <dt class="tr-hint">เลขบัตร (ปิดบางส่วน)</dt>
                        <dd class="font-bold m-0 tr-num">{{ $ekyc['id_masked'] ?: '-' }}</dd>
                    </div>
                </dl>
            </x-royal.card>

            {{-- เหตุผลของ AI + ตัวช่วยตรวจตัวตน --}}
            <div class="grid md:grid-cols-2 gap-4">
                <x-royal.card title="เหตุผลจาก AI" icon="fa-comment-dots">
                    @if(empty($ekyc['reason_texts']))
                        <p class="text-tr-muted m-0">ไม่มีข้อสังเกต</p>
                    @else
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($ekyc['reason_texts'] as $text)
                                <span class="tr-pill is-warning">{{ $text }}</span>
                            @endforeach
                        </div>
                    @endif
                    <p class="tr-help mt-3">
                        ประมวลผล {{ $kyc->processed_at ? $kyc->processed_at->format('d/m/Y H:i') : '-' }}
                        · ยินยอม PDPA {{ $kyc->consent_at ? $kyc->consent_at->format('d/m/Y H:i') : '-' }} (ฉบับ {{ $kyc->consent_version ?: '-' }})
                        @if($kyc->ai_model_version) · โมเดล {{ $kyc->ai_model_version }}@endif
                    </p>
                </x-royal.card>

                <x-royal.card title="ชื่อบนบัตรเทียบข้อมูลการเงิน" icon="fa-user-check">
                    <div class="space-y-2">
                        @forelse($identityChecks as $check)
                            @php
                                [$checkTone, $checkIcon] = ['pass' => ['success', 'fa-circle-check'], 'warn' => ['warning', 'fa-triangle-exclamation'], 'fail' => ['danger', 'fa-circle-xmark']][$check['status']] ?? ['gold', 'fa-circle-question'];
                            @endphp
                            <x-royal.alert :tone="$checkTone" :icon="$checkIcon" :title="$check['label']">{{ $check['detail'] }}</x-royal.alert>
                        @empty
                            <p class="text-tr-muted m-0">ไม่มีข้อมูลบัญชีธนาคารหรือสลิปให้เทียบ</p>
                        @endforelse
                    </div>
                </x-royal.card>
            </div>

            {{-- ประวัติการเปิดดูรูป (PDPA) --}}
            <x-royal.card title="ประวัติการเปิดดูรูปล่าสุด" icon="fa-clock-rotate-left">
                <dl class="tr-dl">
                    @forelse($accessLogs as $log)
                        <div>
                            <dt>{{ $log->viewer?->name ?? 'ไม่ทราบ' }} · {{ ['card' => 'รูปบัตร', 'card_face' => 'หน้าจากบัตร', 'best_frame' => 'ใบหน้า'][$log->kind] ?? $log->kind }}</dt>
                            <dd class="tr-num">{{ $log->created_at?->format('d/m/Y H:i') }}</dd>
                        </div>
                    @empty
                        <div><dt>ยังไม่มีการเปิดดู (การเปิดหน้านี้จะถูกบันทึก)</dt></div>
                    @endforelse
                </dl>
            </x-royal.card>
        </div>

        <div class="space-y-4 min-w-0">
            {{-- การดำเนินการ --}}
            <x-royal.card title="การดำเนินการ" icon="fa-gavel">
                @if($kyc->status === 'pending')
                    <div class="space-y-3">
                        <form action="{{ route('admin.kyc.approve', $kyc) }}" method="POST"
                              data-confirm="ยืนยันอนุมัติการยืนยันตัวตนของผู้ใช้นี้?" data-confirm-ok="อนุมัติ">
                            @csrf
                            <input type="hidden" name="return" value="queue">
                            <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-circle-check" aria-hidden="true"></i> อนุมัติ</button>
                        </form>
                        <button type="button" class="tr-btn tr-btn-danger-outline tr-btn-block" @click="reject = true"><i class="fas fa-circle-xmark" aria-hidden="true"></i> ปฏิเสธพร้อมเหตุผล</button>
                        <button type="button" class="tr-btn tr-btn-block" @click="retake = true"><i class="fas fa-camera-rotate" aria-hidden="true"></i> ขอให้ถ่ายหน้าใหม่</button>
                    </div>
                @else
                    <p class="m-0 text-tr-muted">
                        ตัดสินแล้ว{{ $kyc->reviewer ? 'โดย '.$kyc->reviewer->name : 'โดย AI' }}
                        {{ $kyc->reviewed_at ? ' เมื่อ '.$kyc->reviewed_at->format('d/m/Y H:i') : '' }}
                        @if($kyc->rejection_reason) · หมายเหตุ: {{ $kyc->rejection_reason }}@endif
                    </p>
                @endif
            </x-royal.card>

            {{-- คิวตรวจ eKYC --}}
            <x-royal.card title="คิวตรวจ eKYC" icon="fa-list-check" :hint="'('.number_format($queue->count()).' รอตรวจ)'">
                <p class="tr-help mt-0">AI อนุมัติเองวันนี้ {{ number_format($aiApprovedToday) }} ราย · รอคน {{ number_format($queue->count()) }} ราย</p>
                <div class="space-y-2 overflow-y-auto" style="max-height:360px;">
                    @forelse($queue as $item)
                        @php
                            $itemReason = \App\Services\Ekyc\EkycService::reasonTexts((array) ($item->ai_reasons ?? []))[0] ?? 'รอตรวจ';
                        @endphp
                        <a href="{{ route('admin.kyc.show', $item) }}" class="block rounded-lg border p-3 {{ $item->id === $kyc->id ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-border' }}" @if($item->id === $kyc->id) aria-current="page" @endif>
                            <span class="block font-semibold">{{ $item->user?->name ?: 'ไม่ระบุชื่อ' }}</span>
                            <span class="block tr-hint">{{ $itemReason }} · cos {{ $item->ai_face_match !== null ? number_format($item->ai_face_match, 2) : '-' }} · {{ $item->processed_at?->diffForHumans() }}</span>
                        </a>
                    @empty
                        <p class="text-tr-muted m-0">ไม่มีเคสค้างตรวจ</p>
                    @endforelse
                </div>
                <a href="{{ route('admin.kyc.index', ['ai' => 'review']) }}" class="tr-btn tr-btn-block mt-3"><i class="fas fa-filter" aria-hidden="true"></i> ดูทั้งหมดที่ AI ส่งตรวจ</a>
            </x-royal.card>

            {{-- ลบข้อมูล --}}
            @if($canManage)
                <x-royal.card title="ลบข้อมูล" icon="fa-trash">
                    <p class="text-tr-muted mb-3">ลบแถวนี้พร้อมรูปบัตรและใบหน้าที่เข้ารหัสไว้ (ย้อนกลับไม่ได้)</p>
                    <form action="{{ route('admin.kyc.destroy', $kyc) }}" method="POST"
                          data-confirm="ลบข้อมูลการยืนยันตัวตนนี้พร้อมรูปทั้งหมด? การดำเนินการนี้ย้อนกลับไม่ได้"
                          data-confirm-ok="ลบข้อมูล" data-confirm-tone="danger">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบข้อมูลการยืนยันตัวตน</button>
                    </form>
                </x-royal.card>
            @endif
        </div>
    </div>

    {{-- หน้าต่างปฏิเสธ --}}
    <div class="tr-modal" x-show="reject" x-cloak @click.self="reject = false">
        <form class="tr-modal-box" action="{{ route('admin.kyc.reject', $kyc) }}" method="POST" data-once role="dialog" aria-modal="true" aria-labelledby="ekyc-reject-title">
            @csrf
            <input type="hidden" name="return" value="queue">
            <div class="tr-modal-h is-danger"><i class="fas fa-circle-xmark" aria-hidden="true"></i><h2 id="ekyc-reject-title">ปฏิเสธการยืนยันตัวตน</h2></div>
            <div class="tr-modal-b">
                <label for="ekyc_rejection_reason" class="tr-label">เหตุผล (ผู้ใช้จะเห็นข้อความนี้) <span class="req">*</span></label>
                <textarea name="rejection_reason" id="ekyc_rejection_reason" rows="4" required maxlength="1000" placeholder="เช่น บัตรไม่ใช่ของเจ้าของบัญชี" class="tr-textarea">{{ old('rejection_reason') }}</textarea>
                @error('rejection_reason')<p class="tr-error">{{ $message }}</p>@enderror
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="reject = false">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-danger">ปฏิเสธ</button>
            </div>
        </form>
    </div>

    {{-- หน้าต่างขอให้ถ่ายใหม่ --}}
    <div class="tr-modal" x-show="retake" x-cloak @click.self="retake = false">
        <form class="tr-modal-box" action="{{ route('admin.kyc.request-retake', $kyc) }}" method="POST" data-once role="dialog" aria-modal="true" aria-labelledby="ekyc-retake-title">
            @csrf
            <input type="hidden" name="return" value="queue">
            <div class="tr-modal-h"><i class="fas fa-camera-rotate" aria-hidden="true"></i><h2 id="ekyc-retake-title">ขอให้ถ่ายบัตรและใบหน้าใหม่</h2></div>
            <div class="tr-modal-b">
                <label for="ekyc_retake_note" class="tr-label">ข้อความถึงผู้ใช้ (ไม่บังคับ)</label>
                <textarea name="retake_note" id="ekyc_retake_note" rows="3" maxlength="500" placeholder="เช่น ถ่ายในที่สว่างขึ้น และไม่สวมแว่นกันแดด" class="tr-textarea"></textarea>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="retake = false">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-primary">ส่งคำขอ</button>
            </div>
        </form>
    </div>

    {{-- ดูรูปเต็ม --}}
    <div class="tr-modal" x-show="zoom" x-cloak @click="zoom = null">
        <img :src="zoom || null" alt="รูปเต็ม" style="max-width:100%; max-height:92vh; border-radius:12px;">
    </div>
</div>
@endsection
