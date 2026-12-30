{{-- สถิติบริการเรียกช่าง: เรียกแล้วได้คนไหม รอนานแค่ไหน อาชีพไหนขาดคน (ข้อมูลจาก ServiceJobs และ SalesBySource) --}}
@extends('layouts.admin-royal')

@section('title', 'สถิติบริการเรียกช่าง')

@section('content')
@php
    use App\Services\Analytics\ServiceJobs;

    $most = max(1, (int) $trades->max('calls'));
    $statusItems = collect($now['statuses'])->map(fn ($n, $status) => [
        'label' => ServiceJobs::statusLabel($status), 'value' => number_format($n), 'share' => $n / max(1, $now['calls']) * 100, 'href' => route('admin.service-bookings.index', ['status' => $status]),
    ])->values()->all();
@endphp
<x-royal.page-header title="สถิติบริการเรียกช่าง" icon="fa-chart-line" sub="เรียกแล้วได้คนไหม รอนานแค่ไหน และอาชีพไหนขาดคน" :back="route('admin.service-bookings.index')">
    <a href="{{ route('admin.service-bookings.analytics', ['export' => 'csv'] + $period->query()) }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-analytics.period :period="$period" />

    <div class="an-kpis is-five">
        @foreach($metrics as $metric)
            <x-analytics.kpi :metric="$metric" :hero="$loop->first" />
        @endforeach
    </div>

    @if($insights !== [])
        <x-royal.card title="ควรทำอะไรต่อ" icon="fa-lightbulb" hint="คิดจากข้อมูลจริงในระบบ" flush><x-analytics.insights :items="$insights" /></x-royal.card>
    @endif

    <x-royal.card title="แนวโน้ม" icon="fa-chart-line">
        @php
            $series = ['calls' => ['label' => 'งานที่ถูกเรียก', 'unit' => 'count', 'now' => array_values($now['buckets']), 'before' => array_values($before['buckets'])]];
            if ($paid && $paidBefore) {
                $series['paid'] = ['label' => 'ลูกค้าจ่าย', 'unit' => 'baht', 'now' => array_column($paid['buckets'], 'net'), 'before' => array_column($paidBefore['buckets'], 'net')];
            }
        @endphp
        <x-analytics.line-chart :open="$period->isOpen()" title="แนวโน้มงานบริการ" :labels="array_values($period->buckets())" :previous-labels="array_values($period->buckets(true))" :series="$series" />
    </x-royal.card>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="อาชีพที่ถูกเรียก" icon="fa-screwdriver-wrench" hint="แถบยิ่งยาวยิ่งถูกเรียกมาก" flush>
            @if($trades->isEmpty())
                <x-royal.empty title="ยังไม่มีงานในช่วงเวลานี้" icon="fa-screwdriver-wrench" />
            @else
                <x-analytics.bars :items="$trades->map(fn ($t) => [
                    'label' => $t->name, 'value' => number_format($t->calls).' งาน', 'share' => $t->calls / $most * 100, 'href' => null,
                    'left' => $t->match_rate === null ? 'กำลังหาคนอยู่' : 'ได้คน '.number_format($t->match_rate, 0).'%',
                    'right' => $t->unmatched > 0 ? 'ไม่ได้คน '.number_format($t->unmatched).' งาน' : 'จบ '.number_format($t->completed).' งาน',
                ])->all()" />
            @endif
        </x-royal.card>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="คุณภาพบริการ" icon="fa-star">
                <dl class="tr-dl">
                    <div><dt>รอจนมีคนรับ เฉลี่ย</dt><dd class="tr-num">{{ $now['wait'] === null ? 'ยังไม่มีข้อมูล' : number_format($now['wait'], 1).' นาที' }}</dd></div>
                    <div><dt>คะแนนจากลูกค้า</dt><dd class="tr-num">{{ $now['rating'] === null ? 'ยังไม่มีคนให้คะแนน' : number_format($now['rating'], 1).' จาก '.number_format($now['rated']).' งาน' }}</dd></div>
                    <div><dt>ค่างานที่ตกลงกันของงานที่จบ</dt><dd class="tr-num">฿{{ number_format($now['agreed']) }}</dd></div>
                </dl>
                <p class="tr-hint mt-2">ค่างานที่ตกลงกันรวมงานที่ลูกค้าจ่ายช่างโดยตรงด้วย จึงไม่ใช่เงินที่ผ่านแพลตฟอร์มทั้งหมด</p>
            </x-royal.card>
            <x-royal.card title="สถานะของงาน" icon="fa-list-check" flush>
                @if($statusItems === [])<x-royal.empty title="ยังไม่มีงานในช่วงเวลานี้" />@else<x-analytics.bars :items="$statusItems" />@endif
            </x-royal.card>
        </div>
    </div>

    <x-royal.card title="ผู้ให้บริการที่ทำงานจบมากสุด" icon="fa-trophy" flush>
        @if($topProviders->isEmpty())
            <x-royal.empty title="ยังไม่มีงานที่มีคนรับในช่วงเวลานี้" icon="fa-trophy" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>#</th><th>ผู้ให้บริการ</th><th class="num">รับงาน</th><th class="num">จบงาน</th><th class="num">คะแนน</th></tr></thead>
                <tbody>
                    @foreach($topProviders as $item)
                        <tr>
                            <td data-label="อันดับ">{{ $loop->iteration }}</td>
                            <td data-label="ผู้ให้บริการ"><b>{{ $item->provider->name ?? 'ไม่ระบุ' }}</b></td>
                            <td class="num" data-label="รับงาน">{{ number_format($item->jobs) }}</td>
                            <td class="num" data-label="จบงาน">{{ number_format($item->completed) }}</td>
                            <td class="num" data-label="คะแนน">{{ $item->rating === null ? 'ยังไม่มี' : number_format($item->rating, 1) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>
</div>
@endsection
