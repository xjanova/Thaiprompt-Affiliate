@extends('layouts.admin-royal')

@section('title', 'ยอดเข้าห้องแม่หมอ (FB → เว็บ)')

@php
    // 📈 (2026-11-14) ตัวนับเส้นทางลูกค้า แชทเพจ FB → ห้องแม่หมอบนเว็บจันทรา
    $funnel = $report['funnel'];
    $top = max(1, (int) ($funnel[0]['people'] ?? 0));
    $hasData = $report['ready'] && ($report['totals']['boxes'] > 0 || collect($funnel)->sum('people') > 0 || $report['totals']['dead'] > 0);

    // % เทียบขั้นหลักก่อนหน้า (ขั้นย่อย "กดปุ่มเอง" เทียบกับขั้นได้กล่อง)
    $prevMain = null;
    foreach ($funnel as $i => $step) {
        $base = ! empty($step['sub']) ? ($funnel[0]['people'] ?? 0) : $prevMain;
        $funnel[$i]['pct'] = ($base !== null && $base > 0) ? round($step['people'] * 100 / $base) : null;
        if (empty($step['sub'])) {
            $prevMain = $step['people'];
        }
    }

    $query = fn (array $extra) => array_filter(array_merge(['page' => $pageId], $extra), fn ($v) => $v !== null && $v !== '');
@endphp

@section('content')
<x-royal.page-header title="ยอดเข้าห้องจากเฟซบุ๊ก" icon="fa-filter"
    :sub="'ยอดเข้าห้องแม่หมอ: ลูกค้าจากแชทเพจ FB เดินไปถึงขั้นไหน · '.\Carbon\Carbon::parse($report['from'])->format('d/m/Y').' – '.\Carbon\Carbon::parse($report['to'])->format('d/m/Y')" />

<div class="space-y-4 md:space-y-5">
    {{-- ===== ช่วงเวลาสำเร็จรูป + ช่วงวันที่เอง + สาขา ===== --}}
    <div class="tr-card">
        <x-royal.tabs :items="collect($presets)->map(fn ($label, $n) => [
            'label' => $label,
            'href' => route('admin.fortune.web-funnel.index', $query(['days' => $n])),
            'active' => $days === $n,
        ])->values()->all()" />
        <form method="GET" action="{{ route('admin.fortune.web-funnel.index') }}" class="tr-toolbar">
            <label class="flex items-center gap-2 text-sm">
                ตั้งแต่วันที่
                <input type="date" name="from" value="{{ $days === null ? $report['from'] : '' }}" max="{{ now()->toDateString() }}" class="tr-input w-auto">
            </label>
            <label class="flex items-center gap-2 text-sm">
                ถึงวันที่
                <input type="date" name="to" value="{{ $days === null ? $report['to'] : '' }}" max="{{ now()->toDateString() }}" class="tr-input w-auto">
            </label>
            @if($pages->isNotEmpty())
                <select name="page" class="tr-select" aria-label="สาขา (เพจ)">
                    <option value="">ทุกสาขา</option>
                    @foreach($pages as $p)
                        <option value="{{ $p->id }}" @selected($pageId === $p->id)>{{ $p->name }}</option>
                    @endforeach
                </select>
            @endif
            @if($days !== null)
                <input type="hidden" name="days" value="{{ $days }}">
            @endif
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-filter" aria-hidden="true"></i> ดูยอด</button>
        </form>
    </div>

    @if(! $report['ready'])
        <div class="tr-card p-4">
            <p class="font-semibold text-tr-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ยังไม่มีตารางตัวนับ</p>
            <p class="tr-hint mt-1">รัน <code>php artisan migrate</code> บนเซิร์ฟเวอร์ก่อน (ตาราง fortune_web_funnel_events)</p>
        </div>
    @elseif(! $hasData)
        <div class="tr-card p-4">
            <p class="font-semibold"><i class="fas fa-circle-info text-tr-warning" aria-hidden="true"></i> ช่วงนี้ยังไม่มียอด</p>
            <p class="tr-hint mt-1">ตัวนับเริ่มเก็บ{{ $report['since'] ? 'ตั้งแต่ '.\Carbon\Carbon::parse($report['since'])->format('d/m/Y H:i') : 'ตั้งแต่วันที่ติดตั้ง' }} — ก่อนหน้านั้นไม่มีข้อมูลในหน้านี้ · ลองเลือกช่วงวันอื่นหรือทุกสาขา</p>
        </div>
    @endif

    <div class="tr-report">
        <x-royal.card title="เดินไปถึงขั้นไหน (นับเป็นคน)" icon="fa-filter">
            <div class="space-y-3">
                @foreach($funnel as $step)
                    @php
                        $w = max(2, (int) round($step['people'] * 100 / $top));
                        $isSub = ! empty($step['sub']);
                    @endphp
                    <div class="{{ $isSub ? 'pl-6' : '' }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <span class="font-semibold text-tr-ink {{ $isSub ? 'text-sm' : '' }}">{{ $isSub ? '└ ' : '' }}{{ $step['label'] }}</span>
                            <span class="flex items-baseline gap-2">
                                <b class="num {{ $isSub ? 'text-lg' : 'text-xl' }}">{{ number_format($step['people']) }}</b>
                                <span class="tr-hint">คน</span>
                                @if($step['pct'] !== null)<span class="tr-pill">{{ $step['pct'] }}%</span>@endif
                            </span>
                        </div>
                        <div class="w-full h-2 mt-1 rounded-full bg-tr-sunken overflow-hidden" aria-hidden="true">
                            <div class="h-2 rounded-full {{ $isSub ? 'bg-tr-info-fill' : 'bg-tr-navy' }}" style="width: {{ $w }}%"></div>
                        </div>
                        <div class="tr-hint mt-1">{{ $step['hint'] }}</div>
                    </div>
                @endforeach
            </div>
            <p class="tr-hint mt-4">
                % = เทียบกับขั้นก่อนหน้า (ขั้นย่อยเทียบกับคนที่ได้กล่อง) · แต่ละขั้นนับคนที่ทำขั้นนั้นภายในช่วงวันที่เลือก
                · ขั้นบนเว็บนับเฉพาะลูกค้าที่เคยแตะลิงก์จากแชทเพจ
            </p>
        </x-royal.card>

        <x-royal.card title="ตัวเลขรวม" icon="fa-sack-dollar">
            <p class="tr-hero"><span>ยอดซื้อคำทำนาย</span><b>฿{{ number_format($report['totals']['paid_amount'], 2) }}</b></p>
            <dl class="tr-dl">
                <div><dt>กล่องลิงก์ที่ส่ง</dt><dd class="tr-num">{{ number_format($report['totals']['boxes']) }} ครั้ง</dd></div>
                <div><dt>บิลคำทำนาย</dt><dd class="tr-num">{{ number_format($report['totals']['bills']) }} บิล</dd></div>
                <div><dt>แตะลิงก์แต่เข้าไม่ได้</dt><dd class="tr-num">{{ number_format($report['totals']['dead']) }} ครั้ง</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <div class="grid gap-4 md:gap-5 xl:grid-cols-2">
        {{-- ===== กล่องมาจากไหน ===== --}}
        <section class="tr-card">
            <div class="tr-card-h pb-3"><i class="fas fa-paper-plane" aria-hidden="true"></i><h2>กล่องลิงก์มาจากจุดไหน</h2></div>
            <p class="tr-hint px-4 pb-2">"เข้าเว็บได้" = คนที่ได้กล่องจากจุดนี้ แล้วแตะลิงก์เข้าเว็บได้ในช่วงเดียวกัน</p>
            @if(empty($report['sources']))
                <x-royal.empty title="ยังไม่มีข้อมูล" icon="fa-paper-plane" />
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>จุดที่ส่ง</th><th class="num">ครั้ง</th><th class="num">คน</th><th class="num">เข้าเว็บได้</th></tr></thead>
                        <tbody>
                            @foreach($report['sources'] as $s)
                                <tr>
                                    <td data-label="จุดที่ส่ง" title="{{ $s['source'] }}">{{ $s['label'] }}</td>
                                    <td data-label="ครั้ง" class="num">{{ $s['boxes'] }}</td>
                                    <td data-label="คน" class="num">{{ $s['people'] }}</td>
                                    <td data-label="เข้าเว็บได้" class="num">{{ $s['opened'] }}@if($s['people'] > 0) <span class="tr-hint">({{ round($s['opened'] * 100 / $s['people']) }}%)</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- ===== ลิงก์ที่เข้าไม่ได้ ===== --}}
        <x-royal.card title="แตะลิงก์แต่เข้าไม่ได้ เพราะอะไร" icon="fa-link-slash">
            <p class="tr-hint mb-3">ลูกค้าเจอหน้า "ลิงก์ใช้ไม่ได้" ซึ่งมีปุ่มขอลิงก์ใหม่เข้าแชท</p>
            @if(empty($report['dead']))
                <p class="tr-hint">ไม่มีลิงก์ที่เข้าไม่ได้</p>
            @else
                <dl class="tr-dl">
                    @foreach($report['dead'] as $r)
                        <div><dt>{{ $r['label'] }}</dt><dd class="tr-num">{{ $r['count'] }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </x-royal.card>
    </div>

    {{-- ===== รายวัน ===== --}}
    <section class="tr-card">
        <div class="tr-card-h pb-3"><i class="fas fa-calendar-days" aria-hidden="true"></i><h2>รายวัน</h2></div>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>วันที่</th><th class="num">กล่อง (ครั้ง)</th><th class="num">ได้กล่อง (คน)</th><th class="num">กดปุ่มเอง</th>
                        <th class="num">เข้าเว็บได้</th><th class="num">ลิงก์ตัน</th><th class="num">คุยกับแม่หมอ</th><th class="num">ซื้อ (คน)</th><th class="num">ยอด (บาท)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['daily'] as $d)
                        <tr>
                            <td data-label="วันที่" class="font-semibold">{{ \Carbon\Carbon::parse($d['date'])->format('d/m/Y') }}</td>
                            <td data-label="กล่อง (ครั้ง)" class="num">{{ $d['boxes'] ?: '–' }}</td>
                            <td data-label="ได้กล่อง (คน)" class="num">{{ $d['box_people'] ?: '–' }}</td>
                            <td data-label="กดปุ่มเอง" class="num">{{ $d['pressed'] ?: '–' }}</td>
                            <td data-label="เข้าเว็บได้" class="num font-semibold">{{ $d['opened'] ?: '–' }}</td>
                            <td data-label="ลิงก์ตัน" class="num text-tr-muted">{{ $d['dead'] ?: '–' }}</td>
                            <td data-label="คุยกับแม่หมอ" class="num">{{ $d['chatted'] ?: '–' }}</td>
                            <td data-label="ซื้อ (คน)" class="num">{{ $d['paid'] ?: '–' }}</td>
                            <td data-label="ยอด (บาท)" class="num">{{ $d['amount'] > 0 ? '฿'.number_format($d['amount'], 2) : '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
