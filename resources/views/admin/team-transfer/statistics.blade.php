{{--
    สถิติการย้ายทีม — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: TeamTransferController::statistics ส่ง $byStatus (status, count) · $byDate (date, count)
           $topLosing (old_unilevel_sponsor_id, count, oldSponsor.user — คำขอทุกสถานะ)
           $topGaining (new_unilevel_sponsor_id, count, newSponsor.user — เฉพาะย้ายสำเร็จ) · $startDate · $endDate (Y-m-d)
    นับเฉพาะ "คำขอย้ายทีม" ที่สมาชิกส่งเข้ามา — การย้ายทีมโดยตรงของแอดมินไม่มีแถวคำขอ จึงไม่อยู่ในสถิตินี้
    สิ่งที่เปลี่ยน: ปุ่มช่วงเวลาลัด 7/30/90 วัน · ตัวเลขหลักด้านบน · อัตราสำเร็จ/ปฏิเสธคิดจากคำขอที่จบแล้วเท่านั้น
                   (เดิมหารด้วยคำขอทั้งหมดรวมที่ยังค้าง ทำให้อัตราดูต่ำผิดจริง) · ชื่อแม่ทีมกดไปหน้ารายละเอียดสมาชิกได้
--}}
@extends('layouts.admin-v4')

@section('title', 'สถิติการย้ายทีม')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    // ชื่อ/สีสถานะ ชุดเดียวกับหน้ารายการคำขอ (MlmTeamTransferRequest::status_label)
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warn', 'fa-hourglass-half', 'is-warn'],
        'approved' => ['อนุมัติแล้ว', 'info', 'fa-thumbs-up', 'is-info'],
        'paid' => ['ชำระเงินแล้ว', 'mg', 'fa-wallet', 'is-mg'],
        'processing' => ['กำลังดำเนินการ', 'info', 'fa-gears', 'is-info'],
        'completed' => ['เสร็จสมบูรณ์', 'ok', 'fa-circle-check', ''],
        'rejected' => ['ปฏิเสธ', 'bad', 'fa-circle-xmark', 'is-bad'],
        'cancelled' => ['ยกเลิก', 'off', 'fa-ban', 'is-off'],
    ];
    $counts = $byStatus->pluck('count', 'status')->map(fn ($n) => (int) $n);
    $total = (int) $counts->sum();
    $completed = $counts->get('completed', 0);
    $rejected = $counts->get('rejected', 0);
    // คำขอที่จบแล้ว (สำเร็จ/ปฏิเสธ/ยกเลิก) — ใช้เป็นตัวหารของอัตรา
    $closed = $completed + $rejected + $counts->get('cancelled', 0);
    $pct = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100, 1) : 0;

    $maxDay = (int) $byDate->max('count');
    $thDate = fn ($d, string $fmt = 'j M y') => \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt);
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));

    // ปุ่มช่วงเวลาลัด — ลงท้ายวันนี้เสมอ
    $today = now()->toDateString();
    $presets = [7 => '7 วัน', 30 => '30 วัน', 90 => '90 วัน', 365 => '1 ปี'];
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ย้ายทีม · สถิติ</div>
            <h1 class="mld-title">สถิติการย้ายทีม 📊</h1>
            <p class="mld-sub">นับจากคำขอย้ายทีมที่สมาชิกส่งเข้ามา ช่วง {{ $thDate($startDate) }} – {{ $thDate($endDate) }} · การย้ายทีมโดยตรงของแอดมินไม่มีคำขอ จึงไม่นับในหน้านี้</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.team-transfer.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> รายการคำขอ</a>
        </div>
    </div>

    {{-- ===== ช่วงเวลา ===== --}}
    <div class="tp-card mld-card">
        <form method="GET" action="{{ route('admin.team-transfer.statistics') }}" class="mld-form">
            <label class="mld-field">
                <span class="mld-label">ตั้งแต่วันที่</span>
                <input type="date" name="start_date" value="{{ $startDate }}" max="{{ $today }}" class="mld-input" required>
            </label>
            <label class="mld-field">
                <span class="mld-label">ถึงวันที่ (รวมทั้งวัน)</span>
                <input type="date" name="end_date" value="{{ $endDate }}" max="{{ $today }}" class="mld-input" required>
            </label>
            <div class="mld-actions">
                <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-magnifying-glass"></i> ดูสถิติ</button>
            </div>
        </form>
        <nav class="mld-tabs mld-gap-t" aria-label="ช่วงเวลาลัด">
            @foreach($presets as $days => $label)
                @php
                    $from = now()->subDays($days - 1)->toDateString();
                    $on = $startDate === $from && $endDate === $today;
                @endphp
                <a href="{{ route('admin.team-transfer.statistics', ['start_date' => $from, 'end_date' => $today]) }}" class="{{ $on ? 'is-on' : '' }}" @if($on) aria-current="page" @endif>
                    <i class="fas fa-calendar-day"></i> {{ $label }}ล่าสุด
                </a>
            @endforeach
        </nav>
    </div>

    {{-- ===== ตัวเลขหลัก ===== --}}
    <div class="mld-kpis">
        @foreach([
            ['คำขอในช่วงนี้', number_format($total), 'fa-list', 'mld-tc-info', 'ทุกสถานะ'],
            ['ย้ายสำเร็จ', number_format($completed), 'fa-circle-check', 'mld-tree-pv', $closed > 0 ? 'อัตราสำเร็จ '.$pct($completed, $closed).'% ของคำขอที่จบแล้ว' : 'ยังไม่มีคำขอที่จบ'],
            ['ปฏิเสธ', number_format($rejected), 'fa-circle-xmark', 'mld-tc-warn', $closed > 0 ? $pct($rejected, $closed).'% ของคำขอที่จบแล้ว' : 'ยังไม่มีคำขอที่จบ'],
            ['ยังค้างอยู่', number_format($total - $closed), 'fa-hourglass-half', 'mld-tree-mg', 'รออนุมัติ '.number_format($counts->get('pending', 0)).' · รอแอดมินย้าย '.number_format($counts->get('paid', 0))],
        ] as [$label, $val, $icon, $tone, $sub])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val">{{ $val }}</div><div class="mld-kpi__sub">{{ $sub }}</div></div>
            </div>
        @endforeach
    </div>

    <div class="mld-two">
        {{-- ===== ตามสถานะ ===== --}}
        <section class="tp-card mld-card" aria-labelledby="ts-status-h">
            <div class="mld-h"><span id="ts-status-h"><i class="fas fa-chart-bar"></i> แยกตามสถานะ</span><small>{{ number_format($total) }} คำขอ</small></div>
            @if($total > 0)
                <ul class="mld-rows">
                    @foreach($statusMeta as $key => [$label, $tone, $icon, $bar])
                        @continue(! $counts->has($key))
                        @php $share = $pct($counts[$key], $total); @endphp
                        <li class="is-stack">
                            <div class="mld-row-head">
                                <span class="mld-tag mld-tag--{{ $tone }}"><i class="fas {{ $icon }}"></i> {{ $label }}</span>
                                <span class="amt">{{ number_format($counts[$key]) }} <small>{{ $share }}%</small></span>
                            </div>
                            <div class="mld-bar {{ $bar }}" role="progressbar" aria-valuenow="{{ $share }}" aria-valuemin="0" aria-valuemax="100" aria-label="สัดส่วน{{ $label }}">
                                <span style="--p: {{ $share }}%"></span>{{-- ความกว้างส่งผ่านตัวแปร CSS (แบบเดียวกับหน้ารายละเอียดสมาชิก) --}}
                            </div>
                        </li>
                    @endforeach
                    {{-- สถานะที่ไม่รู้จัก (ข้อมูลเก่า) — ยังนับรวมให้เห็น --}}
                    @foreach($counts->except(array_keys($statusMeta)) as $key => $n)
                        <li><span class="mld-tag mld-tag--off">{{ $key ?: 'ไม่ระบุ' }}</span><span class="amt">{{ number_format($n) }}</span></li>
                    @endforeach
                </ul>
            @else
                <p class="mld-empty">ไม่มีคำขอย้ายทีมในช่วงนี้</p>
            @endif
        </section>

        {{-- ===== รายวัน ===== --}}
        <section class="tp-card mld-card" aria-labelledby="ts-day-h">
            <div class="mld-h">
                <span id="ts-day-h"><i class="fas fa-calendar-days"></i> คำขอรายวัน</span>
                @if($byDate->isNotEmpty())
                    <small>เฉลี่ย {{ number_format((float) $byDate->avg('count'), 1) }} · สูงสุด {{ number_format($maxDay) }} ต่อวัน</small>
                @endif
            </div>
            @if($byDate->isNotEmpty())
                <ul class="mld-rows mld-scroll-y">
                    @foreach($byDate->sortByDesc('date') as $day)
                        @php $w = $maxDay > 0 ? round($day->count / $maxDay * 100, 1) : 0; @endphp
                        <li>
                            <span class="mld-nowrap">{{ $thDate($day->date, 'D j M y') }}</span>
                            <div class="mld-bar is-info mld-grow" aria-hidden="true"><span style="--p: {{ $w }}%"></span></div>
                            <span class="amt">{{ number_format($day->count) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mld-muted mld-gap-t">แสดงเฉพาะวันที่มีคำขอ · ใหม่สุดอยู่บน</p>
            @else
                <p class="mld-empty">ไม่มีคำขอย้ายทีมในช่วงนี้</p>
            @endif
        </section>
    </div>

    <div class="mld-two">
        @foreach([
            ['ts-lose-h', 'fa-arrow-right-from-bracket', 'แม่ทีมที่ลูกทีมขอย้ายออกมากที่สุด', 'นับคำขอทุกสถานะ', $topLosing, 'oldSponsor', 'คำขอ', 'mld-tag--warn'],
            ['ts-gain-h', 'fa-arrow-right-to-bracket', 'แม่ทีมที่รับลูกทีมย้ายเข้ามากที่สุด', 'นับเฉพาะที่ย้ายสำเร็จ', $topGaining, 'newSponsor', 'คน', 'mld-tag--ok'],
        ] as [$hid, $icon, $title, $note, $rows, $rel, $unit, $tag])
            <section class="tp-card mld-card" aria-labelledby="{{ $hid }}">
                <div class="mld-h"><span id="{{ $hid }}"><i class="fas {{ $icon }}"></i> {{ $title }}</span><small>{{ $note }} · 10 อันดับ</small></div>
                @if($rows->isNotEmpty())
                    <div class="mld-people">
                        @foreach($rows as $i => $row)
                            @php
                                $sponsor = $row->{$rel};
                                $name = $sponsor ? ($sponsor->user?->name ?: 'ไม่พบบัญชีผู้ใช้') : 'สมาชิกถูกลบไปแล้ว';
                            @endphp
                            <div class="mld-person">
                                <span class="mld-av {{ $sponsor?->isBusiness() ? 'mld-av--mg' : 'mld-av--pv' }}" aria-hidden="true">{{ $i + 1 }}</span>
                                <div class="mld-person__txt">
                                    @if($sponsor)
                                        <b><a class="mld-link" href="{{ route('admin.mlm.members.show', $sponsor) }}">{{ $name }}</a></b>
                                    @else
                                        <b>{{ $name }}</b>
                                    @endif
                                    <small>{{ $sponsor?->member_code ?? '-' }}</small>
                                </div>
                                <span class="mld-tag {{ $tag }}">{{ number_format($row->count) }} {{ $unit }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="mld-empty">ไม่มีข้อมูลในช่วงนี้</p>
                @endif
            </section>
        @endforeach
    </div>
</div>
@endsection
