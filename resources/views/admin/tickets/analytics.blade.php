{{-- สถิติตั๋ว: ลูกค้ารอนานไหม ตอบทันกำหนดไหม เรื่องอะไรมากสุด (ข้อมูลจาก TicketService::analytics) --}}
@extends('layouts.admin-royal')

@section('title', 'สถิติตั๋วช่วยเหลือ')

@section('content')
@php
    use App\Support\Analytics\Metric;

    // นาทีเป็นข้อความที่คนอ่านแล้วเห็นภาพ
    $time = fn (?int $minutes) => match (true) {
        $minutes === null => 'ยังไม่มีข้อมูล', $minutes < 60 => number_format($minutes).' นาที',
        $minutes < 2880 => number_format($minutes / 60, 1).' ชั่วโมง', default => number_format($minutes / 1440, 1).' วัน',
    };
    $statusLabels = ['open' => 'เปิด', 'in_progress' => 'กำลังดูแล', 'waiting_customer' => 'รอลูกค้า', 'resolved' => 'แก้แล้ว', 'closed' => 'ปิดแล้ว'];
    $priorityLabels = ['critical' => 'วิกฤต', 'high' => 'สูง', 'medium' => 'ปานกลาง', 'low' => 'ต่ำ'];
    $bars = fn (array $counts, array $labels = []) => collect($counts)->map(fn ($n, $key) => ['label' => $labels[$key] ?? $key, 'value' => number_format($n), 'share' => $n / max(1, $now['total']) * 100, 'href' => null])->values()->all();
    $done = $now['total'] > 0 ? round($now['done'] / $now['total'] * 100, 1) : 0.0;
    $busiest = $now['hours'] === [] ? 0 : max($now['hours']);
    $tips = [];
    if ($now['overdue'] > 0) {
        $tips[] = ['tone' => 'bad', 'icon' => 'fa-clock', 'title' => 'มีตั๋วเลยกำหนดตอบ '.number_format($now['overdue']).' ใบ', 'why' => 'ยังไม่มีใครตอบลูกค้าเลยและเลยเวลาที่ตั้งไว้แล้ว', 'action' => 'ดูรายการ', 'href' => route('admin.tickets.index', ['overdue' => 1])];
    }
    if ($now['waiting'] > 0) {
        $tips[] = ['tone' => 'warn', 'icon' => 'fa-comment-dots', 'title' => 'ลูกค้ารอคำตอบอยู่ '.number_format($now['waiting']).' ใบ', 'why' => 'ข้อความล่าสุดเป็นของลูกค้า และตั๋วยังไม่ปิด', 'action' => 'ดูรายการ', 'href' => route('admin.tickets.index')];
    }
@endphp
<x-royal.page-header title="สถิติตั๋วช่วยเหลือ" icon="fa-chart-line" sub="ลูกค้ารอนานไหม ตอบทันกำหนดไหม และเรื่องอะไรเข้ามามากสุด">
    <a href="{{ route('admin.tickets.analytics', ['export' => 'csv'] + $period->query()) }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <div class="tr-card">@include('admin.tickets._tabs', ['current' => 'analytics'])</div>
    <x-analytics.period :period="$period" />

    <div class="an-kpis is-three">
        <x-analytics.kpi hero :metric="Metric::make('ตั๋วที่เปิดเข้ามา', $now['total'], $before['total'], 'count', false)" />
        <x-analytics.kpi :metric="Metric::make('แก้เสร็จแล้ว', $done, $before['total'] > 0 ? round($before['done'] / $before['total'] * 100, 1) : null, 'percent', note: number_format($now['done']).' ใบ')" />
        @if($now['on_time_rate'] !== null)
            <x-analytics.kpi :metric="Metric::make('ตอบทันกำหนด', $now['on_time_rate'], $before['on_time_rate'], 'percent', note: 'ไม่ทัน '.number_format($now['late']).' ใบ')" />
        @else
            <x-analytics.kpi :metric="Metric::make('ลูกค้ารอคำตอบอยู่ตอนนี้', $now['waiting'], null, 'count', false)" />
        @endif
    </div>

    @if($tips !== [])
        <x-royal.card title="ควรทำอะไรต่อ" icon="fa-lightbulb" hint="ยอดตอนนี้ ไม่ขึ้นกับช่วงเวลา" flush><x-analytics.insights :items="$tips" /></x-royal.card>
    @endif

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="แนวโน้ม" icon="fa-chart-line">
            <x-analytics.line-chart :open="$period->isOpen()" title="ตั๋วที่เปิดเข้ามา" :labels="array_values($period->buckets())" :previous-labels="array_values($period->buckets(true))" :series="['total' => ['label' => 'ตั๋วที่เปิด', 'unit' => 'count', 'now' => array_values($now['buckets']), 'before' => array_values($before['buckets'])]]" />
        </x-royal.card>
        <x-royal.card title="ลูกค้ารอนานแค่ไหน" icon="fa-hourglass-half">
            <dl class="tr-dl">
                <div><dt>รอคำตอบแรก เฉลี่ย</dt><dd class="tr-num">{{ $time($now['response']) }}</dd></div>
                <div><dt>ช่วงก่อนหน้า</dt><dd class="tr-num">{{ $time($before['response']) }}</dd></div>
                <div><dt>รอจนแก้เสร็จ เฉลี่ย</dt><dd class="tr-num">{{ $time($now['resolution']) }}</dd></div>
                <div><dt>ช่วงก่อนหน้า</dt><dd class="tr-num">{{ $time($before['resolution']) }}</dd></div>
                <div><dt>คะแนนจากลูกค้า</dt><dd class="tr-num">{{ $now['rating'] === null ? 'ยังไม่มีคนให้คะแนน' : number_format($now['rating'], 1).' จาก '.number_format($now['rated']).' คน' }}</dd></div>
            </dl>
            @if($now['on_time_rate'] === null)<p class="tr-hint mt-2">ยังบอกไม่ได้ว่าตอบทันกำหนดไหม เพราะตั๋วช่วงนี้ไม่มีกำหนดเวลา <a class="tr-link" href="{{ route('admin.tickets.sla-policies.index') }}">ตั้งกำหนดเวลาตอบ</a></p>@endif
        </x-royal.card>
    </div>

    @if($now['total'] === 0)
        <x-royal.card><x-royal.empty title="ยังไม่มีตั๋วในช่วงเวลานี้" text="ลองเลือกช่วงเวลาที่ยาวขึ้น" icon="fa-ticket" /></x-royal.card>
    @else
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 md:gap-5 items-start">
            <x-royal.card title="เรื่องที่ถามมากสุด" icon="fa-folder" flush><x-analytics.bars :items="$bars($now['categories'])" /></x-royal.card>
            <x-royal.card title="สถานะ" icon="fa-list-check" flush><x-analytics.bars :items="$bars($now['statuses'], $statusLabels)" /></x-royal.card>
            <x-royal.card title="ความสำคัญ" icon="fa-flag" flush><x-analytics.bars :items="$bars($now['priorities'], $priorityLabels)" /></x-royal.card>
        </div>

        <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
            <x-royal.card title="ลูกค้าเปิดตั๋วตอนกี่โมง" icon="fa-clock" hint="ช่องยิ่งเข้มยิ่งมาก ใช้จัดเวรตอบ">
                <div class="an-heat" style="grid-template-columns: repeat(6, minmax(0, 1fr));">
                    @for($h = 0; $h < 24; $h++)
                        <div class="an-night"><small>{{ sprintf('%02d:00', $h) }}</small><x-analytics.heat :share="$busiest > 0 ? ($now['hours'][$h] ?? 0) / $busiest * 100 : 0">{{ $now['hours'][$h] ?? 0 }}</x-analytics.heat></div>
                    @endfor
                </div>
            </x-royal.card>
            <x-royal.card title="เจ้าหน้าที่ที่ปิดงานมากสุด" icon="fa-trophy" flush>
                @if($now['agents']->isEmpty())
                    <x-royal.empty title="ยังไม่มีตั๋วที่ปิดงานในช่วงเวลานี้" icon="fa-trophy" />
                @else
                    <x-analytics.bars :items="$now['agents']->map(fn ($a) => ['label' => $a->assignedTo->name ?? 'ไม่ระบุ', 'value' => number_format($a->resolved_count).' ใบ', 'share' => $a->resolved_count / max(1, $now['agents'][0]->resolved_count) * 100, 'href' => null])->all()" />
                @endif
            </x-royal.card>
        </div>
    @endif
</div>
@endsection
