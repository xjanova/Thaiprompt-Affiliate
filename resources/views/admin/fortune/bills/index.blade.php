@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
{{-- 🧾 ศูนย์รวมบิลดูดวง — ยุบ billing + readings + celtic-cross list มาไว้ที่เดียว
     ทุกปุ่มยิงไปที่ route เดิมทั้งหมด ไม่มี endpoint ใหม่ --}}
@php
    $tpQ = fn (array $over = []) => request()->fullUrlWithQuery(array_merge($over, ['page' => null, 'open' => null]));
    // ป้ายจากโมเดลมีอีโมจินำหน้า — ตัดออกตอนแสดง (ป้ายใช้ไอคอนแทน)
    $tpClean = fn ($t) => trim((string) preg_replace('/[\p{So}\p{Sk}\x{FE0F}\x{200D}]+/u', '', (string) $t));
    $tpStatus = (string) ($filters['status'] ?? '');
    $tpStatuses = [
        '' => 'ทุกบิล',
        'paid' => 'จ่ายแล้ว',
        'pending_fresh' => 'รอชำระ ใหม่ ≤7 วัน (ยังลุ้นได้เงิน)',
        'pending_stale' => 'ค้างเก่า เกิน 7 วัน (ซากบิล)',
        'pending' => 'รอชำระ (ทั้งหมด)',
        'unpaid' => 'ยังไม่จ่าย (ทั้งหมด)',
        'cancelled' => 'ยกเลิก',
        'abandoned' => 'ปิดเงียบ (ออกบิลแล้วไม่จ่าย)',
        'no_bill' => 'ไม่เคยออกบิล (แชทอย่างเดียว)',
        'floating' => 'บิลลอย (เงินเข้าไม่รู้เจ้าของ)',
        'stuck_celtic' => 'Celtic ค้าง (จ่ายแล้ว ไพ่ไม่ครบ)',
        'stuck_deep' => 'Deep ค้าง (จ่ายแล้ว ไม่มีคำทำนาย)',
        'free' => 'ฟรี',
    ];
    // ป้ายสถานะ/ช่องทางของแต่ละบิล คำนวณครั้งเดียว ใช้ทั้งตารางและแผงรายละเอียด
    $tpView = [];
    foreach ($bills as $bill) {
        $isCeltic = $bill->reading_type === \App\Models\FortuneReading::READING_TYPE_CELTIC_CROSS;
        $isDeep = $bill->reading_type === \App\Models\FortuneReading::READING_TYPE_DEEP;
        $isPaid = (bool) $bill->is_paid;
        $cStatus = (string) $bill->conversation_status;

        // ✈️ (2026-09-13) + telegram — ไม่งั้นบิล Telegram ขึ้นป้าย "อื่น ๆ / เว็บ"
        $pfKey = in_array($bill->platform, ['facebook', 'line', 'telegram'], true) ? $bill->platform : 'other';
        $pf = $platforms[$pfKey];

        $tpNeverBilled = $bill->isNeverBilled();

        if ($bill->is_floating) {
            $pill = ['warning', 'fa-money-bill-wave', 'บิลลอย'];
        } elseif ($tpNeverBilled) {
            // 💬 (2026-09-13) แถวแชทที่ไม่เคยมีบิล — ต้องเช็คก่อน isCancelled()
            //   ไม่งั้นคนที่ปฏิเสธตั้งแต่เมนูขึ้น "❌ ยกเลิก" เหมือนมีบิลถูกยกเลิก
            if ($bill->isCancelled()) {
                $pill = ['neutral', 'fa-comment-slash', 'ปฏิเสธที่เมนู (ไม่เคยออกบิล)'];
            } elseif ($cStatus === \App\Models\FortuneReading::STATUS_COMPLETED) {
                $pill = ['neutral', 'fa-comment', 'คุยแล้วหายไป (ไม่เคยออกบิล)'];
            } else {
                $pill = ['warning', 'fa-comments', 'กำลังคุย (ยังไม่ออกบิล)'];
            }
        } elseif ($bill->isCancelled()) {
            $pill = ['danger', 'fa-circle-xmark', $tpClean($bill->getCancellationReasonLabelOrNull())];
        } elseif (! $isPaid && $cStatus === \App\Support\FortuneFunnelStage::REJECTED_STATUS) {
            // ❌ (2026-09-13) สถานะดิบ 'cancelled' = แอป SMS Checker กดปฏิเสธบิล
            //   เดิมตกไปขึ้น "💬 กำลังคุย" — ป้ายเดียวกับ FortuneFunnelStage (ยกเลิกโดยระบบ)
            $pill = ['danger', 'fa-circle-xmark', 'ยกเลิกโดยระบบ (ปฏิเสธจากแอป)'];
        } elseif ($cStatus === \App\Models\FortuneReading::STATUS_COMPLETED) {
            // 🩹 (2026-08-07) แยก "ออกบิลแล้วไม่จ่าย" ออกจาก "คุยแล้วหายไปก่อนออกบิล"
            //   เดิมเหมารวมเป็น "ปิดเงียบ" หมด → prod โชว์ 8,258 ใบ
            //   ทั้งที่เคยออกบิลจริงแค่ 309 ใบ = ดูเหมือนเสียบิลเกินจริง ~26 เท่า
            //   (2026-09-13) แถวไม่เคยออกบิลคัดไปข้างบนแล้ว — แพคเกจเสียเงินที่เหลือมีร่องรอยบิลเสมอ
            if ($isPaid) {
                $pill = ['success', 'fa-circle-check', 'จบแล้ว'];
            } elseif ((float) $bill->amount_paid > 0 || in_array($bill->reading_type, \App\Models\FortuneReading::BILLABLE_READING_TYPES, true)) {
                $pill = ['neutral', 'fa-circle-minus', 'ปิดเงียบ (ออกบิลแล้วไม่จ่าย)'];
            } else {
                $pill = ['success', 'fa-gift', 'ฟรี'];
            }
        } elseif (in_array($cStatus, \App\Models\FortuneReading::PENDING_DISPLAY_STATUSES, true)) {
            $pill = ['warning', 'fa-clock', 'รอชำระ'];
        } else {
            $pill = $isPaid
                ? ['info', 'fa-wand-magic-sparkles', 'กำลังใช้บริการ']
                : ['warning', 'fa-comments', 'กำลังคุย'];
        }

        $tpView[$bill->id] = compact('isCeltic', 'isDeep', 'isPaid', 'cStatus', 'pf', 'tpNeverBilled', 'pill')
            + ['tpRef' => $bill->bill_reference ?? '#'.$bill->id];
    }
@endphp
<x-royal.page-header title="ศูนย์รวมบิล" icon="fa-receipt" sub="บิลดูดวงทุกแพคเกจ ทุกช่องทาง — Deep 39฿ · Celtic 99฿ · ไพ่ฟรี · พื้นฐาน">
    @if(Route::has('admin.fortune.celtic-cross.emergency-recover'))
        <a href="{{ route('admin.fortune.celtic-cross.emergency-recover') }}" class="tr-btn"><i class="fas fa-kit-medical" aria-hidden="true"></i> กู้บิลด่วน</a>
    @endif
    @if(Route::has('admin.fortune.billing.floating-bills'))
        <a href="{{ route('admin.fortune.billing.floating-bills') }}" class="tr-btn">
            <i class="fas fa-clipboard-list" aria-hidden="true"></i> บิลลอย
            @if(($stats['floating'] ?? 0) > 0)<span class="tr-count is-hot">{{ number_format($stats['floating']) }}</span>@endif
        </a>
    @endif
    @if(Route::has('admin.fortune.bills.export'))
        <a href="{{ route('admin.fortune.bills.export', request()->query()) }}" class="tr-btn tr-btn-primary"><i class="fas fa-file-export" aria-hidden="true"></i> Export CSV</a>
    @endif
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        // 🧾 (2026-09-13) นับเฉพาะบิลจริง — แถวแชทที่ไม่เคยออกบิลแยกไปบอกเหนือตาราง
        ['label' => 'บิลทั้งหมดในขอบเขต', 'value' => number_format($stats['total']), 'icon' => 'fa-layer-group', 'href' => $tpQ(['status' => null])],
        // ⏱️ ตัวเลขหลักคือ 'ยังลุ้นได้เงิน' เท่านั้น ของค้างเก่าแยกไปอีกแท็บ (กันตัวเลขหลอกตา)
        ['label' => 'รอชำระ (ใหม่ ≤7 วัน)', 'value' => number_format($stats['pending_fresh']), 'icon' => 'fa-hourglass-half', 'tone' => 'warning', 'href' => $tpQ(['status' => 'pending_fresh'])],
        ['label' => 'จ่ายแล้ว', 'value' => number_format($stats['paid']), 'icon' => 'fa-circle-check', 'tone' => 'success', 'href' => $tpQ(['status' => 'paid'])],
        ['label' => 'รายได้จริง', 'value' => '฿'.number_format($stats['revenue'], 2), 'icon' => 'fa-coins', 'href' => $tpQ(['status' => 'paid'])],
    ]" />

    <x-royal.desk :ids="$bills->pluck('id')" title="รายละเอียดบิล" icon="fa-receipt">
        <section class="tr-card">
            <x-royal.tabs label="สถานะบิล" :items="[
                ['label' => 'ทุกบิล', 'href' => $tpQ(['status' => null]), 'active' => $tpStatus === '', 'count' => $stats['total'], 'icon' => 'fa-list'],
                ['label' => 'รอชำระใหม่', 'href' => $tpQ(['status' => 'pending_fresh']), 'active' => $tpStatus === 'pending_fresh', 'count' => $stats['pending_fresh'], 'icon' => 'fa-clock', 'hot' => true],
                ['label' => 'ค้างเก่า', 'href' => $tpQ(['status' => 'pending_stale']), 'active' => $tpStatus === 'pending_stale', 'count' => $stats['pending'] - $stats['pending_fresh'], 'icon' => 'fa-ghost'],
                ['label' => 'จ่ายแล้ว', 'href' => $tpQ(['status' => 'paid']), 'active' => $tpStatus === 'paid', 'count' => $stats['paid'], 'icon' => 'fa-circle-check'],
                ['label' => 'บิลลอย', 'href' => $tpQ(['status' => 'floating']), 'active' => $tpStatus === 'floating', 'count' => $stats['floating'], 'icon' => 'fa-money-bill-wave', 'hot' => true],
            ]" />

            <x-royal.toolbar :action="route('admin.fortune.bills.index')" search="search" placeholder="ชื่อ / เลขบิล / PSID / LINE id / tg_ id / #id">
                @if(($filters['category'] ?? '') !== '')<input type="hidden" name="category" value="{{ $filters['category'] }}">@endif
                <select name="status" class="tr-select" aria-label="สถานะ">
                    @foreach($tpStatuses as $sKey => $sLabel)
                        <option value="{{ $sKey }}" @selected($tpStatus === (string) $sKey)>{{ $sLabel }}</option>
                    @endforeach
                </select>
                <select name="package" class="tr-select" aria-label="แพคเกจ">
                    <option value="">ทุกแพคเกจ</option>
                    @foreach($packages as $pkgKey => $pkg)
                        <option value="{{ $pkgKey }}" @selected(($filters['package'] ?? '') === $pkgKey)>{{ $pkg[0] }}</option>
                    @endforeach
                </select>
                <select name="platform" class="tr-select" aria-label="ช่องทางที่ลูกค้าเข้ามา">
                    <option value="">ทุกช่องทาง</option>
                    @foreach($platforms as $pfKey => $pf)
                        <option value="{{ $pfKey }}" @selected(($filters['platform'] ?? '') === $pfKey)>{{ $pf[0] }}</option>
                    @endforeach
                </select>
                {{-- 🏬 (2026-08-10) สาขา/เพจ — โชว์เฉพาะตอนมีมากกว่า 1 สาขา จะได้ไม่รกตอนใช้เพจเดียว --}}
                @if(($fortunePages ?? collect())->count() > 1)
                    <select name="fortune_page" class="tr-select" aria-label="สาขา / เพจต้นทาง">
                        <option value="">ทุกสาขา</option>
                        @foreach($fortunePages as $fp)
                            <option value="{{ $fp->id }}" @selected((string) ($filters['fortune_page'] ?? '') === (string) $fp->id)>{{ $fp->display_label }}{{ $fp->is_active ? '' : ' (ปิด)' }}</option>
                        @endforeach
                        {{-- แถวเก่าที่ backfill ไม่ถึง / งานที่รันจากคอนโซล — ต้องมองเห็นได้ ไม่ใช่หายเงียบ --}}
                        <option value="none" @selected(($filters['fortune_page'] ?? '') === 'none')>ไม่ระบุสาขา</option>
                    </select>
                @elseif(($filters['fortune_page'] ?? '') !== '')
                    <input type="hidden" name="fortune_page" value="{{ $filters['fortune_page'] }}">
                @endif
                <select name="ai_provider" class="tr-select" aria-label="AI provider">
                    <option value="">ทุก AI provider</option>
                    @foreach($aiProviders as $ap)
                        <option value="{{ $ap }}" @selected(($filters['ai_provider'] ?? '') === $ap)>{{ $ap }}</option>
                    @endforeach
                </select>
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
                <x-slot:actions>
                    @if(Route::has('admin.fortune.billing.export-revenue'))
                        <a href="{{ route('admin.fortune.billing.export-revenue', ['date_from' => $filters['date_from'] ?? null, 'date_to' => $filters['date_to'] ?? null]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-chart-line" aria-hidden="true"></i> Export รายได้</a>
                    @endif
                    @if(Route::has('admin.fortune.celtic-cross.index'))
                        <a href="{{ route('admin.fortune.celtic-cross.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า Celtic</a>
                    @endif
                </x-slot:actions>
            </x-royal.toolbar>

            <div class="px-4 md:px-5 py-2 border-b border-tr-border tr-hint">
                พบ {{ number_format($bills->total()) }} รายการ
                {{-- 💬 (2026-09-13) บอกว่าซ่อนแถวแชทที่ไม่เคยออกบิลไปกี่แถว + ลิงก์ไปดู — ซ่อนได้ แต่ห้ามซ่อนเงียบ --}}
                @if(in_array($tpStatus, ['', 'unpaid'], true) && ($stats['never_billed'] ?? 0) > 0)
                    · <a href="{{ $tpQ(['status' => 'no_bill']) }}" class="tr-link" title="แถวที่บอทสร้างไว้เก็บสถานะแชทตอนโชว์เมนูแพคเกจ — ลูกค้ายังไม่เคยได้บิล จึงไม่นับเป็นบิล">ไม่รวมแชทที่ไม่เคยออกบิล {{ number_format($stats['never_billed']) }} รายการ · ดู</a>
                @endif
            </div>

            @if($bills->isEmpty())
                <x-royal.empty icon="fa-receipt" title="ไม่พบบิลตามเงื่อนไขที่กรอง" />
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead>
                            <tr><th>บิล</th><th>ลูกค้า</th><th>แพคเกจ</th><th>สถานะ</th><th class="num">ค่าครู</th><th>เวลา</th></tr>
                        </thead>
                        <tbody>
                            @foreach($bills as $bill)
                                @php
                                    extract($tpView[$bill->id]);
                                    $tpMoney = $isPaid ? (float) ($bill->amount_received ?? $bill->amount_paid) : (float) $bill->amount_paid;
                                @endphp
                                <tr data-row="{{ $bill->id }}">
                                    <td data-label="บิล">
                                        <button type="button" class="tr-rowlink tr-code" data-open="{{ $bill->id }}">{{ $tpRef }}</button>
                                        <span class="sub"><i class="{{ $pf[2] }}" aria-hidden="true"></i> {{ $pf[0] }}@if($bill->fortunePage) · {{ $bill->fortunePage->display_label }}@endif</span>
                                    </td>
                                    <td data-label="ลูกค้า">{{ $bill->facebook_user_name ?? '—' }}</td>
                                    <td data-label="แพคเกจ">{{ $tpClean($bill->getReadingTypeLabel()) }}</td>
                                    <td data-label="สถานะ"><x-royal.status :tone="$pill[0]" :icon="$pill[1]" :label="$pill[2]" title="{{ $cStatus }}" class="!whitespace-normal" /></td>
                                    <td data-label="ค่าครู" class="num">{{ $isPaid || $tpMoney > 0 ? '฿'.number_format($tpMoney, 2) : '—' }}</td>
                                    <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $bill->created_at?->format('d/m/Y') }}<span class="sub">{{ $bill->created_at?->format('H:i') }} น.</span></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        <div class="mt-4">{{ $bills->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($bills as $bill)
                @php
                    extract($tpView[$bill->id]);
                    $tpWaiting = ! $isPaid && in_array($cStatus, \App\Models\FortuneReading::PENDING_DISPLAY_STATUSES, true) && $bill->created_at;
                    $tpAgeDays = $tpWaiting ? (int) $bill->created_at->diffInDays(now()) : 0;
                @endphp
                <div data-detail="{{ $bill->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-start justify-between gap-3 flex-wrap">
                            <button type="button" class="tr-rowlink tr-code" title="คลิกเพื่อคัดลอกเลขบิล" onclick="tpCopy(this, @js($tpRef))">{{ $tpRef }} <i class="fas fa-copy" aria-hidden="true"></i></button>
                            <x-royal.status :tone="$pill[0]" :icon="$pill[1]" :label="$pill[2]" class="!whitespace-normal" />
                        </div>

                        <div class="tr-total">
                            <span class="text-tr-muted">{{ $isPaid ? 'ค่าครูที่ได้รับ' : 'ยอดบิล' }}</span>
                            <b>{{ $isPaid ? '฿'.number_format((float) ($bill->amount_received ?? $bill->amount_paid), 2) : ($bill->amount_paid > 0 ? '฿'.number_format((float) $bill->amount_paid, 2) : '—') }}</b>
                            <span class="tr-hint">
                                @if($isPaid)
                                    {{-- เทียบยอดบิลเฉพาะตอนมียอดบิลจริง — บิลเก่าบางใบ amount_paid=0 แต่ได้เงินจริง --}}
                                    @if($bill->amount_paid > 0 && $bill->amount_received !== null && abs((float) $bill->amount_received - (float) $bill->amount_paid) >= 0.01)
                                        บิล ฿{{ number_format((float) $bill->amount_paid, 2) }}
                                    @else
                                        ชำระแล้ว
                                    @endif
                                @elseif($tpNeverBilled)
                                    ไม่มีบิล
                                @elseif($bill->isCancelled() || $cStatus === \App\Models\FortuneReading::STATUS_COMPLETED || $cStatus === \App\Support\FortuneFunnelStage::REJECTED_STATUS)
                                    ไม่ได้ชำระ
                                @else
                                    รอชำระ
                                @endif
                                @if($tpWaiting)
                                    {{-- ⏱️ อายุบิลที่ยังรอเงิน — แอดมินจะได้รู้ว่าใบไหนควรตามก่อน --}}
                                    · <span class="{{ $tpAgeDays >= 3 ? 'text-tr-danger' : ($tpAgeDays >= 1 ? 'text-tr-warning' : 'text-tr-success') }}">รอมา {{ $tpAgeDays > 0 ? $tpAgeDays.' วัน' : 'วันนี้' }}</span>
                                @endif
                            </span>
                        </div>

                        <dl class="tr-dl">
                            <div><dt>ลูกค้า</dt><dd>{{ $bill->facebook_user_name ?? '—' }}</dd></div>
                            <div><dt>ช่องทาง</dt><dd><i class="{{ $pf[2] }}" aria-hidden="true"></i> {{ $pf[0] }}</dd></div>
                            <div><dt>สาขา / เพจ</dt><dd>{{ $bill->fortunePage?->display_label ?? 'ไม่ระบุ' }}</dd></div>
                            <div><dt>แพคเกจ</dt><dd>{{ $tpClean($bill->getReadingTypeLabel()) }}</dd></div>
                            <div><dt>สถานะในระบบ</dt><dd class="tr-code">{{ $cStatus ?: '—' }}</dd></div>
                            <div><dt>สร้างเมื่อ</dt><dd>{{ $bill->created_at?->format('d/m/Y H:i') }}</dd></div>
                            @if($bill->slipok_verified_at)
                                {{-- SlipOK ตัดให้เอง — ต่างจากบิลที่แอดมิน/SMS จับคู่ให้ --}}
                                <div><dt>SlipOK ตรวจผ่าน</dt><dd>{{ $bill->slipok_verified_at->format('d/m/Y H:i') }}</dd></div>
                            @endif
                            @if(data_get($bill->conversation_state, 'black_magic_mode'))
                                <div><dt>โหมดพิเศษ</dt><dd><x-royal.status tone="info" icon="fa-hand-sparkles" label="คุณไสย" /></dd></div>
                            @endif
                        </dl>

                        {{-- เครื่องมือรอง --}}
                        <div class="flex flex-wrap gap-2">
                            @if(Route::has('admin.fortune.readings.show'))
                                <a href="{{ route('admin.fortune.readings.show', $bill) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a>
                            @endif
                            @if(Route::has('admin.fortune.readings.edit'))
                                <a href="{{ route('admin.fortune.readings.edit', $bill) }}" class="tr-btn tr-btn-sm" title="แก้ไขข้อมูล reading"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                            @endif
                            @if($isCeltic && Route::has('admin.fortune.celtic-cross.show'))
                                {{-- เครื่องมือ Celtic ครบชุด (reset / ต่อเวลา / คืนแชท / อนุมัติ) อยู่ในหน้านั้น --}}
                                <a href="{{ route('admin.fortune.celtic-cross.show', $bill) }}" class="tr-btn tr-btn-sm"><i class="fas fa-wand-sparkles" aria-hidden="true"></i> จัดการ Celtic</a>
                            @endif
                            {{-- 💬 (2026-09-14) แถวที่ไม่เคยออกบิล ไม่มีปุ่มเงิน (สลับแพคเกจ / ยืนยันชำระ / อนุมัติ)
                                 เคยกดอนุมัติแถวแบบนี้ผิดจริง 2 ใบ (Celtic 3739, 4106 ต้อง void ทีหลัง) --}}
                            @if(! $isPaid && ! $tpNeverBilled && Route::has('admin.fortune.debug-tools.index'))
                                <a href="{{ route('admin.fortune.debug-tools.index', ['bill' => $bill->bill_reference ?? $bill->id]) }}" class="tr-btn tr-btn-sm" title="สลับแพคเกจ Deep 39 ↔ Celtic 99"><i class="fas fa-right-left" aria-hidden="true"></i> เปลี่ยนแพคเกจ</a>
                            @endif
                            @if($bill->is_floating && Route::has('admin.fortune.billing.floating-bills'))
                                <a href="{{ route('admin.fortune.billing.floating-bills', ['search' => $bill->sender_info]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-user-plus" aria-hidden="true"></i> ระบุเจ้าของ</a>
                            @endif
                        </div>
                    </div>

                    {{-- ปุ่มตัดสิน/การเงิน — เงื่อนไขเดิมทุกข้อ --}}
                    <div class="tr-desk-f" style="grid-auto-flow: row;">
                        {{-- ⚠️ manualConfirm ไม่รองรับ Celtic (ไม่มี getCollectedQuestions) — Celtic ต้องใช้ force-approve --}}
                        @if(! $isPaid && ! $isCeltic && ! $tpNeverBilled && Route::has('admin.fortune.billing.manual-confirm'))
                            <button type="button" class="tr-btn tr-btn-success" onclick="tpBillConfirm(@js(route('admin.fortune.billing.manual-confirm', $bill)), {{ (float) $bill->amount_paid }}, @js($tpRef))"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันชำระ</button>
                        @endif
                        @if(! $isPaid && $isCeltic && ! $tpNeverBilled && Route::has('admin.fortune.celtic-cross.force-approve'))
                            <form action="{{ route('admin.fortune.celtic-cross.force-approve', $bill) }}" method="POST" data-once
                                  data-confirm="อนุมัติบิล {{ $tpRef }} ว่าชำระแล้ว? ระบบจะเริ่มเปิดไพ่ให้ลูกค้าทันที" data-confirm-ok="อนุมัติ">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-check-double" aria-hidden="true"></i> อนุมัติ</button>
                            </form>
                        @endif
                        @if($isPaid && $isDeep && empty($bill->deep_response) && ! empty($bill->getCollectedQuestions()) && Route::has('admin.fortune.billing.retry-fortune'))
                            <form action="{{ route('admin.fortune.billing.retry-fortune', $bill) }}" method="POST" data-once data-confirm="ส่งคำทำนายให้ลูกค้าอีกครั้ง?" data-confirm-ok="ส่งคำทำนาย">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-gold"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> ส่งคำทำนาย</button>
                            </form>
                        @endif
                        @if($isPaid && ! $isCeltic && ! $bill->is_floating && Route::has('admin.fortune.billing.void'))
                            <form action="{{ route('admin.fortune.billing.void', $bill) }}" method="POST" data-once
                                  data-confirm="ยกเลิกบิล {{ $tpRef }} ที่ชำระแล้ว?" data-confirm-ok="ยกเลิกบิล" data-confirm-tone="danger">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-ban" aria-hidden="true"></i> ยกเลิกบิล</button>
                            </form>
                        @endif
                        @if($isPaid && $isCeltic && Route::has('admin.fortune.celtic-cross.void-approval'))
                            @php $tpConsumed = ($bill->getCelticPickedCount() > 0) || ((int) ($bill->celtic_questions_used ?? 0) > 0); @endphp
                            <form action="{{ route('admin.fortune.celtic-cross.void-approval', $bill) }}" method="POST" data-once
                                  data-confirm="ยกเลิกการอนุมัติบิล {{ $tpRef }} ? คืนเป็นยังไม่จ่าย + ดึงคืนคอมมิชชั่น{{ $tpConsumed ? ' (ลูกค้าเปิดไพ่/ถามไปแล้ว)' : '' }}" data-confirm-ok="ยกเลิกอนุมัติ" data-confirm-tone="danger">
                                @csrf
                                @if($tpConsumed)<input type="hidden" name="force" value="1">@endif
                                <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-ban" aria-hidden="true"></i> ยกเลิกอนุมัติ</button>
                            </form>
                        @endif
                        @if($bill->payment_method === \App\Models\FortuneReading::PAYMENT_METHOD_STRIPE)
                            {{-- เครื่องมือ Stripe ครบชุดในหน้านี้ (หน้า billing เดิม redirect มาที่นี่) --}}
                            @if($isPaid && Route::has('admin.fortune.billing.stripe-refund'))
                                <button type="button" class="tr-btn tr-btn-danger-outline" onclick="tpStripeRefund(@js(route('admin.fortune.billing.stripe-refund', $bill)), @js($tpRef))"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> คืนเงิน Stripe</button>
                            @endif
                            @if(! $isPaid && Route::has('admin.fortune.billing.stripe-expire'))
                                <form action="{{ route('admin.fortune.billing.stripe-expire', $bill) }}" method="POST" data-once
                                      data-confirm="ปิด Stripe session ของบิล {{ $tpRef }} ? ลูกค้าจะจ่ายลิงก์เดิมไม่ได้อีก" data-confirm-ok="ปิด session" data-confirm-tone="danger">
                                    @csrf
                                    <button type="submit" class="tr-btn"><i class="fas fa-link-slash" aria-hidden="true"></i> ปิด session</button>
                                </form>
                            @endif
                            @if(Route::has('admin.fortune.billing.stripe-resync'))
                                <form action="{{ route('admin.fortune.billing.stripe-resync', $bill) }}" method="POST" data-once
                                      data-confirm="ดึงสถานะล่าสุดจาก Stripe? (ใช้ตอน webhook ตกแล้วลูกค้าจ่ายแล้วระบบไม่รู้)">
                                    @csrf
                                    <button type="submit" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> sync Stripe</button>
                                </form>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
</div>

{{-- ===== หน้าต่าง: ยืนยันชำระด้วยตนเอง ===== --}}
<div id="tpBillConfirmModal" class="tr-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="tpBillConfirmTitle">
    <div class="tr-modal-box">
        <div class="tr-modal-h"><i class="fas fa-circle-check" aria-hidden="true"></i><h2 id="tpBillConfirmTitle">ยืนยันการชำระเงินด้วยตนเอง</h2></div>
        <form id="tpBillConfirmForm" method="POST" data-once>
            @csrf
            <div class="tr-modal-b space-y-4">
                <p class="tr-hint">บิล <span id="tpBillConfirmRef" class="tr-code"></span></p>
                <div>
                    <label class="tr-label" for="tpBillConfirmAmount">ยอดเงินที่ได้รับ (บาท)</label>
                    <input type="number" name="amount" id="tpBillConfirmAmount" step="0.01" required class="tr-input">
                </div>
                <div>
                    <label class="tr-label" for="tpBillConfirmNote">หมายเหตุ (ถ้ามี)</label>
                    <input type="text" name="note" id="tpBillConfirmNote" maxlength="500" class="tr-input" placeholder="เช่น ลูกค้าโอนผิดบัญชี ตรวจแล้วเงินเข้าจริง">
                </div>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" onclick="tpBillConfirmClose()">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-check" aria-hidden="true"></i> ยืนยัน</button>
            </div>
        </form>
    </div>
</div>

{{-- ===== หน้าต่าง: คืนเงิน Stripe ===== --}}
<div id="tpStripeRefundModal" class="tr-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="tpStripeRefundTitle">
    <div class="tr-modal-box">
        <div class="tr-modal-h is-danger"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i><h2 id="tpStripeRefundTitle">คืนเงิน Stripe</h2></div>
        <form id="tpStripeRefundForm" method="POST" data-once>
            @csrf
            <div class="tr-modal-b space-y-4">
                <x-royal.alert tone="danger">คืนเงินแล้วย้อนกลับไม่ได้ — ตรวจให้แน่ใจก่อน</x-royal.alert>
                <p class="tr-hint">บิล <span id="tpStripeRefundRef" class="tr-code"></span></p>
                <div>
                    <label class="tr-label" for="tpStripeRefundAmount">จำนวนเงิน (เว้นว่าง = คืนเต็มจำนวน)</label>
                    <input type="number" name="amount" id="tpStripeRefundAmount" step="0.01" min="0.01" class="tr-input">
                </div>
                <div>
                    <label class="tr-label" for="tpStripeRefundReason">เหตุผล <span class="req">*</span></label>
                    <textarea name="reason" id="tpStripeRefundReason" required rows="3" maxlength="500" class="tr-textarea" placeholder="เช่น ลูกค้าขอเงินคืนเพราะ..."></textarea>
                </div>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" onclick="document.getElementById('tpStripeRefundModal').style.display='none'">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> ยืนยันคืนเงิน</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function tpStripeRefund(action, ref) {
        document.getElementById('tpStripeRefundForm').action = action;
        document.getElementById('tpStripeRefundRef').textContent = ref;
        document.getElementById('tpStripeRefundModal').style.display = 'flex';
    }

    function tpCopy(el, text) {
        navigator.clipboard.writeText(text).then(function () {
            window.dispatchEvent(new CustomEvent('notify', { detail: { message: 'คัดลอกแล้ว ' + text, type: 'success' } }));
        });
    }

    function tpBillConfirm(action, amount, ref) {
        document.getElementById('tpBillConfirmForm').action = action;
        document.getElementById('tpBillConfirmAmount').value = amount > 0 ? amount : '';
        document.getElementById('tpBillConfirmRef').textContent = ref;
        document.getElementById('tpBillConfirmModal').style.display = 'flex';
    }

    function tpBillConfirmClose() {
        document.getElementById('tpBillConfirmModal').style.display = 'none';
    }
</script>
@endpush
@endsection
