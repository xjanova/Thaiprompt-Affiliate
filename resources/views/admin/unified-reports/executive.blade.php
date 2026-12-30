{{-- ภาพรวมแพลตฟอร์ม: ขายได้เท่าไร เหลือเป็นของไทยพร้อมเท่าไร และควรทำอะไรต่อ (ข้อมูลจาก PlatformOverview) --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
@include('admin.unified-reports._head', [
    'title' => $pageTitle, 'icon' => 'fa-chart-line', 'type' => 'executive', 'csv' => true,
    'sub' => 'ขายได้เท่าไร เหลือเป็นของไทยพร้อมเท่าไร และควรทำอะไรต่อ',
])

@php
    use App\Services\Analytics\PlatformIncome;
    use App\Services\Analytics\SalesBySource;

    $baht = fn ($v) => ($v < 0 ? '-' : '').'฿'.number_format(abs($v));
    $income = $overview['income'];
    // แท่งยาวเทียบกับรายการที่มากที่สุดในกลุ่มรายได้ ทั้งรายได้และรายจ่ายใช้ไม้บรรทัดเดียวกัน
    $longest = max(array_merge([0.01], $income['by_revenue'], $income['by_cost']));
    $lines = fn (array $values, array $labels) => collect($values)->filter(fn ($v) => abs($v) >= 0.01)->sortDesc()
        ->map(fn ($v, $k) => ['label' => $labels[$k], 'value' => $baht($v), 'share' => max(0, $v / $longest * 100), 'href' => null])->values()->all();
    $earned = $lines($income['by_revenue'], PlatformIncome::REVENUE_LABELS);
    $spent = $lines($income['by_cost'], PlatformIncome::COST_LABELS);

    $sources = collect($overview['sources']);
    $selling = $sources->filter(fn ($s) => $s['net'] != 0 || $s['previous'] != 0 || $s['failed']);
    $quiet = $sources->reject(fn ($s) => $s['net'] != 0 || $s['previous'] != 0 || $s['failed'])->pluck('label');
@endphp

<div class="space-y-4 md:space-y-5">
    @if($overview['failed'] !== [])
        <x-royal.alert tone="warning" title="ยอดด้านล่างยังไม่ครบ">
            อ่านข้อมูล{{ collect($overview['failed'])->map(fn ($k) => SalesBySource::SOURCES[$k]['label'])->join(' ') }}ไม่สำเร็จ ลองเปิดหน้านี้ใหม่อีกครั้ง
        </x-royal.alert>
    @endif

    <div class="an-kpis">
        @foreach($overview['metrics'] as $key => $metric)
            <x-analytics.kpi :metric="$metric" :hero="$key === 'sales'" />
        @endforeach
    </div>

    <x-royal.card title="ควรทำอะไรต่อ" icon="fa-lightbulb" hint="คิดจากข้อมูลจริงในระบบ" flush>
        <x-analytics.insights :items="$overview['insights']" />
    </x-royal.card>

    <x-royal.card title="แนวโน้ม" icon="fa-chart-line">
        <x-analytics.line-chart :open="$period->isOpen()" title="แนวโน้มของแพลตฟอร์ม" :labels="$overview['chart']['labels']" :previous-labels="$overview['chart']['previous_labels']" :series="[
            'sales' => ['label' => 'ยอดขาย', 'unit' => 'baht'] + $overview['chart']['sales'],
            'income' => ['label' => 'รายได้ไทยพร้อม', 'unit' => 'baht'] + $overview['chart']['income'],
            'orders' => ['label' => 'ออเดอร์', 'unit' => 'count'] + $overview['chart']['orders'],
        ]" />
    </x-royal.card>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="ยอดขายมาจากไหน" icon="fa-store" flush>
            @if($selling->isEmpty())
                <x-royal.empty title="ยังไม่มียอดขายในช่วงเวลานี้" icon="fa-store" />
            @else
                <ul class="an-bars">
                    @foreach($selling as $s)
                        <li><a class="an-bar" href="{{ route($s['route']) }}">
                            <span class="an-bar-l">{{ $s['label'] }}</span>
                            <span class="an-bar-v">{{ $s['failed'] ? 'อ่านไม่ได้' : $baht($s['net']) }}</span>
                            <span class="an-track" aria-hidden="true">@if($s['share'] > 0)<i style="width:{{ min(100, $s['share']) }}%"></i>@endif</span>
                            <span class="an-bar-s">{{ number_format($s['share'], $s['share'] < 10 ? 1 : 0) }}% ของทั้งหมด {{ number_format($s['orders']) }} รายการ</span>
                            <span class="an-bar-s"><x-analytics.delta :change="$s['change']" :previous="$s['previous']" /></span>
                        </a></li>
                    @endforeach
                </ul>
            @endif
            <p class="an-foot pt-3">
                @if($overview['refunded'] > 0)คืนเงินลูกค้าไปแล้ว {{ $baht($overview['refunded']) }} ({{ number_format($overview['refund_rate'], 1) }}%) หักออกจากยอดด้านบนแล้ว @endif
                @if($quiet->isNotEmpty() && $selling->isNotEmpty())ไม่มียอดทั้งช่วงนี้และช่วงก่อน: {{ $quiet->join(', ') }}@endif
            </p>
        </x-royal.card>

        <x-royal.card title="เหลือเป็นของไทยพร้อมเท่าไร" icon="fa-scale-balanced" flush>
            <x-slot:actions><a class="tr-link" href="{{ route('admin.platform-revenue.index') }}">รายการเงิน</a></x-slot:actions>
            <p class="an-sub">รายได้</p>
            @if($earned === [])<p class="an-foot">ยังไม่มีรายได้ในช่วงเวลานี้</p>@else<x-analytics.bars :items="$earned" />@endif
            <p class="an-sum"><span>รวมรายได้</span><b>{{ $baht($income['revenue']) }}</b></p>
            <p class="an-sub">จ่ายออก</p>
            @if($spent === [])<p class="an-foot">ยังไม่มีรายจ่ายในช่วงเวลานี้</p>@else<x-analytics.bars :items="$spent" cost />@endif
            <p class="an-sum"><span>รวมจ่ายออก</span><b>{{ $baht($income['cost']) }}</b></p>
            <p class="an-sum"><span>คงเหลือ</span><b class="{{ $income['net'] < 0 ? 'text-tr-danger' : '' }}">{{ $baht($income['net']) }}</b></p>
            <p class="an-foot">ยังไม่หักค่าเซิร์ฟเวอร์ ค่าแรง ภาษี และต้นทุนสินค้าของร้านทางการ</p>
        </x-royal.card>
    </div>

    <x-royal.card title="เงินที่ถือไว้แทนคนอื่น" icon="fa-vault" hint="ยอดตอนนี้ ไม่ใช่รายได้">
        <dl class="tr-dl">
            @foreach($overview['held'] as $row)
                <div><dt>{{ $row['label'] }}</dt><dd class="tr-num">{{ $baht($row['amount']) }}</dd></div>
            @endforeach
        </dl>
    </x-royal.card>

    <p class="tr-hint">คำนวณเมื่อ {{ \Illuminate\Support\Carbon::parse($overview['generated_at'])->timezone(config('app.timezone'))->format('H:i') }} น. คำนวณใหม่ทุก 5 นาที</p>
</div>
@endsection
