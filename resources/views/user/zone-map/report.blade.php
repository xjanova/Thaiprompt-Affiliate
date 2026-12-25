{{--
 | รายงานเขต (เจ้าของสั่ง 2026-12-25) — เฉพาะไอดี CEO และซูเปอร์แอดมิน
 | ตารางทุกอำเภอทั่วประเทศ: กรองสถานะ (เช่น ว่างอย่างเดียว) ภาค จังหวัด ผู้จัดการ คำค้น · ดูรายเขต/รายจังหวัด/รายผู้จัดการ · พิมพ์ · CSV
 | ข้อมูลจาก ZoneReportController::index · ใบพิมพ์อยู่ที่ resources/views/zone-report/print.blade.php
 --}}
@extends('layouts.user-nova')

@section('title', 'รายงานเขต')

@section('content')
@php
    use App\Services\ZoneMapService;
    use App\Services\ZoneReportPaper;
    use App\Services\ZoneReportService as Report;

    $card = 'rounded-2xl bg-white ring-1 ring-slate-200 shadow-sm dark:bg-[#101b3b] dark:ring-white/10';
    $input = 'min-h-[44px] w-full rounded-xl border-0 bg-slate-50 px-3 text-sm text-slate-900 ring-1 ring-slate-300 focus:ring-2 focus:ring-amber-500 dark:bg-white/5 dark:text-white dark:ring-white/15 [&_option]:text-slate-900 [&_optgroup]:text-slate-900';
    $soft = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl px-4 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 transition hover:bg-slate-50 dark:text-slate-100 dark:ring-white/20 dark:hover:bg-white/5';
    $th = 'whitespace-nowrap px-4 py-3 text-left text-sm font-semibold text-slate-600 dark:text-slate-300';
    $td = 'px-4 py-3 align-top text-sm text-slate-700 dark:text-slate-200';
    $chip = [
        Report::BOOKED => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200',
        Report::PENDING => 'bg-amber-100 text-amber-900 dark:bg-amber-400/20 dark:text-amber-200',
        Report::FREE => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-400/20 dark:text-emerald-200',
    ];
    // ลิงก์ที่คงตัวกรองเดิมไว้ เปลี่ยนเฉพาะค่าที่ส่งมา (null = เอาออก)
    $to = fn (array $change = [], string $route = 'index') => route('user.zone-map.report.'.$route, array_filter(array_merge($query, $route === 'index' && $view !== 'zones' ? ['view' => $view] : [], $change)));
    $num = fn ($n) => number_format((float) $n);
    $tiles = [
        [null, 'ทุกเขต', $allTotals['total'], 'text-slate-900 dark:text-white'],
        [Report::BOOKED, Report::STATUSES[Report::BOOKED], $allTotals['booked'], 'text-indigo-700 dark:text-indigo-300'],
        [Report::PENDING, Report::STATUSES[Report::PENDING], $allTotals['pending'], 'text-amber-700 dark:text-amber-300'],
        [Report::FREE, 'ยังว่าง', $allTotals['free'], 'text-emerald-700 dark:text-emerald-300'],
    ];
@endphp

<div class="mx-auto w-full min-w-0 max-w-7xl space-y-5 pb-10">

    <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white sm:text-3xl">รายงานเขตผู้จัดการเขต</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">จองแล้ว {{ $allTotals['percent'] }}% ของทั้งประเทศ โดยผู้จัดการเขต {{ $num($allTotals['managers']) }} คน · เห็นเฉพาะ CEO และผู้ดูแลระบบสูงสุด</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('user.zone-map.index') }}" class="{{ $soft }}"><i class="fa-solid fa-map"></i> แผนที่เขต</a>
            <a href="{{ route('user.zone-appointments.index') }}" class="{{ $soft }}"><i class="fa-solid fa-certificate"></i> แต่งตั้งผู้จัดการเขต</a>
        </div>
    </header>

    {{-- ===== ยอดรวม: กดเพื่อกรองสถานะ ===== --}}
    <nav data-tour="network.zone-report.status" class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="กรองตามสถานะ">
        @foreach ($tiles as [$key, $name, $count, $tone])
            <a href="{{ $to(['status' => $key]) }}" @if ($filters['status'] === $key) aria-current="true" @endif
               class="{{ $card }} block p-4 transition hover:-translate-y-0.5 hover:shadow-md {{ $filters['status'] === $key ? '!ring-2 !ring-amber-500' : '' }}">
                <span class="block text-sm text-slate-600 dark:text-slate-300">@if ($key)<span aria-hidden="true">{{ Report::MARKS[$key] }}</span> @endif{{ $name }}</span>
                <span class="mt-1 block text-3xl font-bold tabular-nums {{ $tone }}">{{ $num($count) }}</span>
            </a>
        @endforeach
    </nav>

    {{-- ===== ตัวกรอง ===== --}}
    <form method="GET" action="{{ route('user.zone-map.report.index') }}" x-data data-tour="network.zone-report.filter" class="{{ $card }} grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
        @if ($view !== 'zones')<input type="hidden" name="view" value="{{ $view }}">@endif
        <label class="text-sm font-semibold text-slate-700 dark:text-slate-200 sm:col-span-2">ค้นหา
            <span class="mt-1 flex gap-2">
                <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="60" placeholder="อำเภอ จังหวัด ชื่อ เบอร์ หรือรหัสสมาชิก" class="{{ $input }} font-normal">
                <button class="min-h-[44px] shrink-0 rounded-xl bg-[#14224d] px-4 text-sm font-semibold text-white hover:bg-[#1c2f68] dark:bg-indigo-500">ค้นหา</button>
            </span>
        </label>
        <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">สถานะ
            <select name="status" @change="$el.form.submit()" class="{{ $input }} mt-1 font-normal">
                <option value="">ทุกสถานะ</option>
                @foreach (Report::STATUSES as $key => $name)
                    <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $key === Report::FREE ? 'ว่างอย่างเดียว' : $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">ภาค
            <select name="region" @change="$refs.province.value = ''; $el.form.submit()" class="{{ $input }} mt-1 font-normal">
                <option value="">ทุกภาค</option>
                @foreach (ZoneMapService::REGIONS as $key => $name)
                    <option value="{{ $key }}" @selected($filters['region'] === $key)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">จังหวัด
            <select name="province" x-ref="province" @change="$el.form.submit()" class="{{ $input }} mt-1 font-normal">
                <option value="">ทุกจังหวัด</option>
                @foreach ($provinceOptions as $region => $list)
                    @continue($filters['region'] && $filters['region'] !== $region)
                    <optgroup label="{{ ZoneMapService::REGIONS[$region] ?? $region }}">
                        @foreach ($list as $code => $name)
                            <option value="{{ $code }}" @selected((string) $code === $filters['province'])>{{ $name }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">ผู้จัดการเขต
            <select name="manager" @change="$el.form.submit()" class="{{ $input }} mt-1 font-normal">
                <option value="">ทุกคน</option>
                @foreach ($managerOptions as $m)
                    <option value="{{ $m['manager']['id'] }}" @selected($filters['manager'] === $m['manager']['id'])>{{ $m['manager']['name'] }} ({{ $m['zones'] }})</option>
                @endforeach
            </select>
        </label>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3 dark:border-white/10 sm:col-span-2 lg:col-span-6">
            <p class="text-sm text-slate-700 dark:text-slate-200" role="status">
                พบ <b>{{ $num($totals['total']) }}</b> เขต
                @if ($query) · มีผู้ดูแล {{ $num($totals['booked']) }} · รออนุมัติ {{ $num($totals['pending']) }} · ว่าง {{ $num($totals['free']) }}
                    <a href="{{ route('user.zone-map.report.index', $view !== 'zones' ? ['view' => $view] : []) }}" class="ml-2 inline-flex min-h-[32px] items-center font-semibold text-indigo-700 hover:underline dark:text-indigo-300">ล้างตัวกรอง</a>
                @endif
            </p>
            @if ($view === 'zones')
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">เรียง
                    <select name="sort" @change="$el.form.submit()" class="{{ $input }} !w-auto pr-9">
                        @foreach (Report::SORTS as $key => $name)
                            <option value="{{ $key === 'province' ? '' : $key }}" @selected(($filters['sort'] ?? 'province') === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
        </div>
    </form>

    {{-- ===== พิมพ์ / ดาวน์โหลด: ใช้ตัวกรองที่เลือกอยู่ ===== --}}
    @if ($totals['total'])
        <section data-tour="network.zone-report.print" class="{{ $card }} p-4" aria-labelledby="zr-print-h">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="zr-print-h" class="font-bold text-slate-900 dark:text-white"><i class="fa-solid fa-print mr-1.5 text-amber-600 dark:text-amber-300"></i>พิมพ์ {{ $num($totals['total']) }} เขตที่เลือกอยู่</h2>
                <a href="{{ $to([], 'csv') }}" class="{{ $soft }}"><i class="fa-solid fa-file-csv text-emerald-600 dark:text-emerald-300"></i> ดาวน์โหลดไฟล์ Excel (CSV)</a>
            </div>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                @foreach (ZoneReportPaper::LAYOUTS as $key => [$name, $about])
                    <a href="{{ $to(['layout' => $key], 'print') }}" target="_blank" rel="noopener"
                       class="group flex items-center gap-4 rounded-2xl p-4 ring-1 transition {{ $key === 'save' ? 'bg-amber-50 ring-amber-300 hover:bg-amber-100 dark:bg-amber-400/10 dark:ring-amber-300/40 dark:hover:bg-amber-400/20' : 'ring-slate-200 hover:bg-slate-50 dark:ring-white/15 dark:hover:bg-white/5' }}">
                        <span class="w-14 shrink-0 text-center"><b class="block text-2xl leading-none tabular-nums text-slate-900 dark:text-white">{{ $num($sheets[$key]) }}</b><span class="text-xs text-slate-600 dark:text-slate-300">หน้า A4</span></span>
                        <span class="min-w-0"><b class="block text-slate-900 dark:text-white">{{ $name }}</b><span class="block text-sm text-slate-600 dark:text-slate-300">{{ $about }}</span></span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ===== มุมมอง ===== --}}
    <nav data-tour="network.zone-report.view" class="flex gap-1 rounded-2xl bg-slate-200/60 p-1 dark:bg-white/5 sm:inline-flex" aria-label="มุมมองรายงาน">
        @foreach ($views as $key => $name)
            <a href="{{ $to(['view' => $key === 'zones' ? null : $key]) }}" @if ($view === $key) aria-current="page" @endif
               class="flex min-h-[44px] flex-1 items-center justify-center whitespace-nowrap rounded-xl px-4 text-sm font-semibold transition sm:flex-none {{ $view === $key ? 'bg-white text-slate-900 shadow-sm dark:bg-indigo-500 dark:text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white' }}">{{ $name }}</a>
        @endforeach
    </nav>

    @if (! $totals['total'])
        <section class="{{ $card }} px-6 py-14 text-center">
            <p class="text-lg font-bold text-slate-900 dark:text-white">ไม่พบเขตที่ตรงกับตัวกรองนี้</p>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">ลองเปลี่ยนคำค้นหรือเอาตัวกรองบางอย่างออก</p>
            <a href="{{ route('user.zone-map.report.index') }}" class="{{ $soft }} mt-5">ดูทุกเขต</a>
        </section>

    @elseif ($view === 'zones')
        <section class="{{ $card }} overflow-hidden">
            <div class="relative overflow-x-auto">
                {{-- มือถือ: แต่ละแถวเรียงเป็นการ์ด · จอกลางขึ้นไป: ตารางปกติ --}}
                <table class="block w-full md:table">
                    <thead class="hidden bg-slate-50 dark:bg-white/5 md:table-header-group">
                        <tr>
                            @foreach (['อำเภอ', 'สถานะ', 'ผู้จัดการเขต', 'ติดต่อ', 'จองเมื่อ', 'ร้านในระบบ', ''] as $head)
                                <th scope="col" class="{{ $th }} {{ $head === 'ร้านในระบบ' ? '!text-right' : '' }}">{!! $head !== '' ? e($head) : '<span class="sr-only">เปิดดู</span>' !!}</th>
                            @endforeach
                        </tr>
                    </thead>
                    @foreach ($zones as $z)
                        @php
                            $m = $z['manager'];
                            $past = $history[$z['code']] ?? [];
                        @endphp
                        <tbody x-data="{ open: false }" class="block border-t border-slate-100 dark:border-white/10 md:table-row-group">
                            <tr class="grid grid-cols-[1fr_auto] gap-x-3 px-4 py-3 md:table-row md:p-0 md:hover:bg-slate-50 dark:md:hover:bg-white/5">
                                <td class="{{ $td }} !p-0 md:!px-4 md:!py-3">
                                    <b class="text-base text-slate-900 dark:text-white md:text-sm">{{ $z['title'] }}</b>
                                    <span class="block text-slate-600 dark:text-slate-300">{{ $z['province'] }}</span>
                                </td>
                                <td class="{{ $td }} !p-0 md:!px-4 md:!py-3"><span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold {{ $chip[$z['status']] }}"><span aria-hidden="true">{{ Report::MARKS[$z['status']] }}</span>{{ Report::STATUSES[$z['status']] }}</span></td>
                                <td class="{{ $td }} col-span-2 !p-0 md:!px-4 md:!py-3 {{ $m ? 'mt-2 md:mt-0' : 'hidden md:table-cell' }}">
                                    @if ($m)
                                        <b class="text-slate-900 dark:text-white">{{ $m['name'] }}</b>
                                        <span class="block text-slate-600 dark:text-slate-300">{{ collect([$m['account'] !== $m['name'] ? $m['account'] : '', $m['code']])->filter()->implode(' · ') }}</span>
                                    @else
                                        <span class="text-slate-400">–</span>
                                    @endif
                                </td>
                                <td class="{{ $td }} col-span-2 whitespace-nowrap !p-0 md:!px-4 md:!py-3 {{ $m ? '' : 'hidden md:table-cell' }}">
                                    @if ($m && $m['phone'])
                                        <a href="tel:{{ preg_replace('/[^\d+]/', '', $m['phone']) }}" class="inline-flex min-h-[32px] items-center font-semibold text-indigo-700 hover:underline dark:text-indigo-300">{{ $m['phone'] }}</a>
                                    @elseif ($m)
                                        <span class="text-slate-500 dark:text-slate-400">ไม่มีเบอร์</span>
                                    @endif
                                </td>
                                <td class="{{ $td }} whitespace-nowrap !p-0 md:!px-4 md:!py-3 {{ $m ? '' : 'hidden md:table-cell' }}">@if ($m)<span class="md:hidden">จองเมื่อ </span>{{ Report::thaiDate($z['since']) }}@endif</td>
                                <td class="{{ $td }} whitespace-nowrap !p-0 tabular-nums md:!px-4 md:!py-3 md:text-right {{ $z['shops'] ? '' : 'hidden md:table-cell' }}">{{ $z['shops'] ? $num($z['shops']) : '–' }}<span class="md:hidden"> ร้าน</span></td>
                                <td class="{{ $td }} col-span-2 !p-0 md:!px-4 md:!py-2">
                                    <span class="flex flex-wrap items-center gap-x-4 md:flex-nowrap md:justify-end">
                                        <a href="{{ route('user.zone-map.index', ['zone' => $z['code']]) }}" class="inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap font-semibold text-indigo-700 hover:underline dark:text-indigo-300"><i class="fa-solid fa-location-dot"></i>แผนที่</a>
                                        @if ($m && $m['id'] !== auth()->id())
                                            <a href="{{ route('user.zone-map.index', ['chat' => $m['id']]) }}" class="inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap font-semibold text-indigo-700 hover:underline dark:text-indigo-300"><i class="fa-solid fa-comment-dots"></i>แชท</a>
                                        @endif
                                        @if ($past || ($m && $m['office']))
                                            <button type="button" @click="open = !open" :aria-expanded="open" class="inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap font-semibold text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white"><i class="fa-solid fa-chevron-down text-xs transition-transform" :class="open && 'rotate-180'"></i>เพิ่มเติม</button>
                                        @endif
                                    </span>
                                </td>
                            </tr>
                            @if ($past || ($m && $m['office']))
                                <tr x-show="open" x-cloak class="block md:table-row">
                                    <td colspan="7" class="block bg-slate-50 px-4 py-3 text-sm text-slate-700 dark:bg-white/5 dark:text-slate-200 md:table-cell">
                                        @if ($m && $m['office'])<p><b>ออฟฟิศ</b> {{ $m['office'] }}</p>@endif
                                        @if ($past)
                                            <p class="mt-1 font-bold">ผู้ดูแลก่อนหน้า</p>
                                            <ul class="mt-0.5 space-y-0.5">
                                                @foreach ($past as $p)
                                                    <li>{{ $p['name'] }} · {{ $p['from'] }} – {{ $p['to'] }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    @endforeach
                </table>
            </div>
            @if ($zones->hasPages())
                <nav class="flex items-center justify-between gap-3 border-t border-slate-100 p-4 dark:border-white/10" aria-label="เปลี่ยนหน้า">
                    @if ($zones->onFirstPage())<span></span>@else<a href="{{ $zones->previousPageUrl() }}" class="{{ $soft }}"><i class="fa-solid fa-chevron-left"></i> ก่อนหน้า</a>@endif
                    <span class="text-sm tabular-nums text-slate-600 dark:text-slate-300">หน้า {{ $zones->currentPage() }} จาก {{ $zones->lastPage() }}</span>
                    @if ($zones->hasMorePages())<a href="{{ $zones->nextPageUrl() }}" class="{{ $soft }}">ถัดไป <i class="fa-solid fa-chevron-right"></i></a>@else<span></span>@endif
                </nav>
            @endif
        </section>

    @elseif ($view === 'provinces')
        <section class="{{ $card }} relative overflow-x-auto">
            <table class="w-full min-w-[40rem]">
                <thead class="bg-slate-50 dark:bg-white/5">
                    <tr>
                        <th scope="col" class="{{ $th }}">จังหวัด</th>
                        @foreach (['ทั้งหมด', 'มีผู้ดูแล', 'รออนุมัติ', 'ว่าง'] as $head)<th scope="col" class="{{ $th }} !text-right">{{ $head }}</th>@endforeach
                        <th scope="col" class="{{ $th }}">จองแล้ว</th>
                        <th scope="col" class="{{ $th }}"><span class="sr-only">พิมพ์</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($provinces as $p)
                        @if ($loop->first || $provinces[$loop->index - 1]['region'] !== $p['region'])
                            <tr><th scope="colgroup" colspan="7" class="border-t border-slate-100 px-4 pb-1 pt-4 text-left text-sm font-bold text-amber-700 dark:border-white/10 dark:text-amber-300">{{ ZoneMapService::REGIONS[$p['region']] ?? $p['region'] }}</th></tr>
                        @endif
                        <tr class="border-t border-slate-100 hover:bg-slate-50 dark:border-white/10 dark:hover:bg-white/5">
                            <th scope="row" class="px-4 text-left text-sm"><a href="{{ $to(['view' => null, 'province' => $p['code']]) }}" class="inline-flex min-h-[44px] items-center font-bold text-slate-900 hover:underline dark:text-white">{{ $p['name'] }}</a></th>
                            @foreach (['total', 'booked', 'pending', 'free'] as $key)<td class="px-4 text-right text-sm tabular-nums text-slate-700 dark:text-slate-200">{{ $p['totals'][$key] ?: '–' }}</td>@endforeach
                            <td class="px-4">
                                <span class="flex items-center gap-2">
                                    <span class="h-2 w-24 overflow-hidden rounded-full bg-slate-200 dark:bg-white/10" aria-hidden="true"><span class="block h-full rounded-full bg-indigo-500" style="width: {{ $p['totals']['percent'] }}%"></span></span>
                                    <span class="text-sm tabular-nums text-slate-700 dark:text-slate-200">{{ round($p['totals']['percent']) }}%</span>
                                </span>
                            </td>
                            <td class="px-4 text-right"><a href="{{ $to(['province' => $p['code'], 'layout' => 'province'], 'print') }}" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"><i class="fa-solid fa-print"></i>พิมพ์จังหวัดนี้</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

    @elseif (! $managers)
        <section class="{{ $card }} px-6 py-14 text-center text-slate-600 dark:text-slate-300">เขตที่เลือกอยู่ยังไม่มีผู้จัดการเขต</section>

    @else
        <section class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($managers as $row)
                @php $m = $row['manager']; @endphp
                <article class="{{ $card }} flex flex-col p-4">
                    <div class="flex items-start gap-3">
                        @if ($m['photo'])<img src="{{ $m['photo'] }}" alt="" loading="lazy" class="h-12 w-12 shrink-0 rounded-xl object-cover">@endif
                        <div class="min-w-0 flex-1">
                            <h3 class="break-words font-bold text-slate-900 dark:text-white">{{ $m['name'] }}</h3>
                            <p class="text-sm text-slate-600 dark:text-slate-300">{{ collect([$m['account'] !== $m['name'] ? $m['account'] : '', $m['code'], $m['phone']])->filter()->implode(' · ') }}</p>
                        </div>
                        <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $chip[$m['approved'] ? Report::BOOKED : Report::PENDING] }}">{{ $m['approved'] ? 'อนุมัติแล้ว' : 'รออนุมัติ' }}</span>
                    </div>
                    <p class="mt-3 text-sm text-slate-700 dark:text-slate-200"><b>{{ $num($row['zones']) }} เขต</b> · ร้านในระบบ {{ $num($row['shops']) }} ร้าน · เริ่ม {{ Report::thaiDate($row['since']) }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ collect($row['provinces'])->map(fn ($n, $name) => $name.' '.$n)->implode(' · ') }}</p>
                    <div class="mt-auto flex gap-4 pt-2 text-sm">
                        <a href="{{ $to(['view' => null, 'manager' => $m['id']]) }}" class="inline-flex min-h-[44px] items-center font-semibold text-indigo-700 hover:underline dark:text-indigo-300">ดูเขตที่ดูแล</a>
                        @if ($m['id'] !== auth()->id())<a href="{{ route('user.zone-map.index', ['chat' => $m['id']]) }}" class="inline-flex min-h-[44px] items-center font-semibold text-indigo-700 hover:underline dark:text-indigo-300">แชท</a>@endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif
</div>
@endsection
