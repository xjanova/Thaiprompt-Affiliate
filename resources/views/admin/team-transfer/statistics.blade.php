{{--
    สถิติการย้ายทีม — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: TeamTransferController::statistics ส่ง $byStatus (status, count) · $byDate (date, count)
           $topLosing (old_unilevel_sponsor_id, count, oldSponsor.user — คำขอทุกสถานะ)
           $topGaining (new_unilevel_sponsor_id, count, newSponsor.user — เฉพาะย้ายสำเร็จ) · $startDate · $endDate (Y-m-d)
    นับเฉพาะ "คำขอย้ายทีม" ที่สมาชิกส่งเข้ามา — การย้ายทีมโดยตรงของแอดมินไม่มีแถวคำขอ จึงไม่อยู่ในสถิตินี้
    สิ่งที่เปลี่ยน: ปุ่มช่วงเวลาลัด 7/30/90 วัน · ตัวเลขหลักด้านบน · อัตราสำเร็จ/ปฏิเสธคิดจากคำขอที่จบแล้วเท่านั้น
                   (เดิมหารด้วยคำขอทั้งหมดรวมที่ยังค้าง ทำให้อัตราดูต่ำผิดจริง) · ชื่อแม่ทีมกดไปหน้ารายละเอียดสมาชิกได้
--}}
@extends('layouts.admin-royal')

@section('title', 'สถิติการย้ายทีม')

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
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-right-left" :back="route('admin.team-transfer.index')" class="!mb-0" title="สถิติการย้ายทีม">
        <x-slot:sub>นับจากคำขอย้ายทีมที่สมาชิกส่งเข้ามา ช่วง {{ $thDate($startDate) }} – {{ $thDate($endDate) }} · การย้ายทีมโดยตรงของแอดมินไม่มีคำขอ จึงไม่นับในหน้านี้</x-slot:sub>
    </x-royal.page-header>

    {{-- ===== ช่วงเวลา ===== --}}
    <div class="tr-card tr-card-body">
        <form method="GET" action="{{ route('admin.team-transfer.statistics') }}" class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
            <label class="flex flex-col gap-1.5 min-w-0">
                <span class="tr-label">ตั้งแต่วันที่</span>
                <input type="date" name="start_date" value="{{ $startDate }}" max="{{ $today }}" class="tr-input" required>
            </label>
            <label class="flex flex-col gap-1.5 min-w-0">
                <span class="tr-label">ถึงวันที่ (รวมทั้งวัน)</span>
                <input type="date" name="end_date" value="{{ $endDate }}" max="{{ $today }}" class="tr-input" required>
            </label>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass"></i> ดูสถิติ</button>
            </div>
        </form>
        <nav class="tr-tabs mt-3" aria-label="ช่วงเวลาลัด">
            @foreach($presets as $days => $label)
                @php
                    $from = now()->subDays($days - 1)->toDateString();
                    $on = $startDate === $from && $endDate === $today;
                @endphp
                <a href="{{ route('admin.team-transfer.statistics', ['start_date' => $from, 'end_date' => $today]) }}" class="tr-tab" @if($on) aria-current="page" @endif>
                    <i class="fas fa-calendar-day"></i> {{ $label }}ล่าสุด
                </a>
            @endforeach
        </nav>
    </div>

    {{-- ===== ตัวเลขหลัก ===== --}}
    <x-royal.stats :items="collect([
        ['คำขอในช่วงนี้', number_format($total), 'fa-list', '[--tc:var(--tr-info-fill)]', 'ทุกสถานะ'],
        ['ย้ายสำเร็จ', number_format($completed), 'fa-circle-check', '[--tc:var(--tr-success-fill)]', $closed > 0 ? 'อัตราสำเร็จ '.$pct($completed, $closed).'% ของคำขอที่จบแล้ว' : 'ยังไม่มีคำขอที่จบ'],
        ['ปฏิเสธ', number_format($rejected), 'fa-circle-xmark', '[--tc:var(--tr-warning)]', $closed > 0 ? $pct($rejected, $closed).'% ของคำขอที่จบแล้ว' : 'ยังไม่มีคำขอที่จบ'],
        ['ยังค้างอยู่', number_format($total - $closed), 'fa-hourglass-half', '[--tc:var(--tr-violet-fill)]', 'รออนุมัติ '.number_format($counts->get('pending', 0)).' · รอแอดมินย้าย '.number_format($counts->get('paid', 0))],
    ])->map(fn ($r) => ['label' => $r[0], 'value' => $r[1], 'icon' => $r[2], 'note' => $r[4]])->all()" />

    <div class="grid gap-4 lg:grid-cols-2 items-start">
        {{-- ===== ตามสถานะ ===== --}}
        <section class="tr-card tr-card-body" aria-labelledby="ts-status-h">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="ts-status-h"><i class="fas fa-chart-bar"></i> แยกตามสถานะ</span><small>{{ number_format($total) }} คำขอ</small></div>
            @if($total > 0)
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                    @foreach($statusMeta as $key => [$label, $tone, $icon, $bar])
                        @continue(! $counts->has($key))
                        @php $share = $pct($counts[$key], $total); @endphp
                        <li class="is-stack">
                            <div class="flex items-center justify-between gap-2.5">
                                <span class="tr-pill {{ ['ok' => 'is-success', 'pv' => 'is-success', 'warn' => 'is-warning', 'bad' => 'is-danger', 'info' => 'is-info', 'mg' => 'is-info', 'km' => 'is-info', 'ceo' => 'is-info'][$tone] ?? '' }}"><i class="fas {{ $icon }}"></i> {{ $label }}</span>
                                <span class="amt">{{ number_format($counts[$key]) }} <small>{{ $share }}%</small></span>
                            </div>
                            <div class="h-2.5 rounded-full overflow-hidden bg-tr-sunken [&>span]:block [&>span]:h-full [&>span]:rounded-full [&>span]:w-[var(--p)] [&>span]:bg-[var(--bc,var(--tr-success-fill))] [&.is-warn]:[--bc:var(--tr-warning)] [&.is-bad]:[--bc:var(--tr-danger)] [&.is-pv]:[--bc:var(--tr-success-fill)] [&.is-mg]:[--bc:var(--tr-violet-fill)] [&.is-info]:[--bc:var(--tr-info-fill)] [&.is-off]:[--bc:var(--tr-muted)] {{ $bar }}" role="progressbar" aria-valuenow="{{ $share }}" aria-valuemin="0" aria-valuemax="100" aria-label="สัดส่วน{{ $label }}">
                                <span style="--p: {{ $share }}%"></span>{{-- ความกว้างส่งผ่านตัวแปร CSS (แบบเดียวกับหน้ารายละเอียดสมาชิก) --}}
                            </div>
                        </li>
                    @endforeach
                    {{-- สถานะที่ไม่รู้จัก (ข้อมูลเก่า) — ยังนับรวมให้เห็น --}}
                    @foreach($counts->except(array_keys($statusMeta)) as $key => $n)
                        <li><span class="tr-pill">{{ $key ?: 'ไม่ระบุ' }}</span><span class="amt">{{ number_format($n) }}</span></li>
                    @endforeach
                </ul>
            @else
                <p class="text-center text-tr-muted py-4 px-2">ไม่มีคำขอย้ายทีมในช่วงนี้</p>
            @endif
        </section>

        {{-- ===== รายวัน ===== --}}
        <section class="tr-card tr-card-body" aria-labelledby="ts-day-h">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                <span id="ts-day-h"><i class="fas fa-calendar-days"></i> คำขอรายวัน</span>
                @if($byDate->isNotEmpty())
                    <small>เฉลี่ย {{ number_format((float) $byDate->avg('count'), 1) }} · สูงสุด {{ number_format($maxDay) }} ต่อวัน</small>
                @endif
            </div>
            @if($byDate->isNotEmpty())
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted max-h-[360px] overflow-y-auto pr-1">
                    @foreach($byDate->sortByDesc('date') as $day)
                        @php $w = $maxDay > 0 ? round($day->count / $maxDay * 100, 1) : 0; @endphp
                        <li>
                            <span class="whitespace-nowrap">{{ $thDate($day->date, 'D j M y') }}</span>
                            <div class="h-2.5 rounded-full overflow-hidden bg-tr-sunken [&>span]:block [&>span]:h-full [&>span]:rounded-full [&>span]:w-[var(--p)] [&>span]:bg-[var(--bc,var(--tr-success-fill))] [&.is-warn]:[--bc:var(--tr-warning)] [&.is-bad]:[--bc:var(--tr-danger)] [&.is-pv]:[--bc:var(--tr-success-fill)] [&.is-mg]:[--bc:var(--tr-violet-fill)] [&.is-info]:[--bc:var(--tr-info-fill)] [&.is-off]:[--bc:var(--tr-muted)] is-info flex-1 min-w-0" aria-hidden="true"><span style="--p: {{ $w }}%"></span></div>
                            <span class="amt">{{ number_format($day->count) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="text-xs text-tr-muted mt-3">แสดงเฉพาะวันที่มีคำขอ · ใหม่สุดอยู่บน</p>
            @else
                <p class="text-center text-tr-muted py-4 px-2">ไม่มีคำขอย้ายทีมในช่วงนี้</p>
            @endif
        </section>
    </div>

    <div class="grid gap-4 lg:grid-cols-2 items-start">
        @foreach([
            ['ts-lose-h', 'fa-arrow-right-from-bracket', 'แม่ทีมที่ลูกทีมขอย้ายออกมากที่สุด', 'นับคำขอทุกสถานะ', $topLosing, 'oldSponsor', 'คำขอ', 'is-warning'],
            ['ts-gain-h', 'fa-arrow-right-to-bracket', 'แม่ทีมที่รับลูกทีมย้ายเข้ามากที่สุด', 'นับเฉพาะที่ย้ายสำเร็จ', $topGaining, 'newSponsor', 'คน', 'is-success'],
        ] as [$hid, $icon, $title, $note, $rows, $rel, $unit, $tag])
            <section class="tr-card tr-card-body" aria-labelledby="{{ $hid }}">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="{{ $hid }}"><i class="fas {{ $icon }}"></i> {{ $title }}</span><small>{{ $note }} · 10 อันดับ</small></div>
                @if($rows->isNotEmpty())
                    <div class="flex flex-col gap-2.5">
                        @foreach($rows as $i => $row)
                            @php
                                $sponsor = $row->{$rel};
                                $name = $sponsor ? ($sponsor->user?->name ?: 'ไม่พบบัญชีผู้ใช้') : 'สมาชิกถูกลบไปแล้ว';
                            @endphp
                            <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line">
                                <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] {{ $sponsor?->isBusiness() ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]' }}" aria-hidden="true">{{ $i + 1 }}</span>
                                <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted">
                                    @if($sponsor)
                                        <b><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.members.show', $sponsor) }}">{{ $name }}</a></b>
                                    @else
                                        <b>{{ $name }}</b>
                                    @endif
                                    <small>{{ $sponsor?->member_code ?? '-' }}</small>
                                </div>
                                <span class="tr-pill {{ $tag }}">{{ number_format($row->count) }} {{ $unit }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-center text-tr-muted py-4 px-2">ไม่มีข้อมูลในช่วงนี้</p>
                @endif
            </section>
        @endforeach
    </div>
</div>
@endsection
