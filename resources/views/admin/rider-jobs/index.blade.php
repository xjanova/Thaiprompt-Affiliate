{{--
 | งานไรเดอร์ทั้งหมด (admin.rider-jobs.index) — ธีม V4
 | ตัวแปรจาก Admin\RiderJobController@index: $jobs (paginator), $stats{total,pending,manual_needed,in_progress,completed,cancelled,failed,total_earnings,awaiting_release,disputed,handover_review}, $riders (อนุมัติแล้ว id/full_name), $pageTitle
 | ตัวกรอง GET: search, status (enum จริง 10 ค่า), manual_needed=1, handover_review=1 (ร้องเรียน + รอปลดเงิน), disputed=1, job_type, rider_id, date_from, date_to
 | ปุ่มยกเลิก → POST admin.rider-jobs.cancel {reason, redispatch?} (รับของแล้ว = ปิดงานเป็นส่งไม่สำเร็จ)
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'งานไรเดอร์')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $jobStatuses = [
        'pending' => 'รอไรเดอร์รับงาน',
        'accepted' => 'ไรเดอร์รับงานแล้ว',
        'picking_up' => 'กำลังไปรับของ',
        'picked_up' => 'รับของแล้ว',
        'delivering' => 'กำลังจัดส่ง',
        'delivered' => 'ส่งแล้ว',
        'awaiting_release' => 'วางของแล้ว รอปลดเงิน',
        'completed' => 'เสร็จสิ้น',
        'cancelled' => 'ยกเลิก',
        'failed' => 'ส่งไม่สำเร็จ',
    ];
    $jobTypes = [
        'fresh_market' => 'ส่งของตลาดไทยพร้อม',
        'shop_delivery' => 'ส่งสินค้าร้านค้า',
        'delivery' => 'ส่งของ',
        'food' => 'ส่งอาหาร',
        'document' => 'ส่งเอกสาร',
        'service' => 'ให้บริการ',
        'pickup' => 'รับของ',
        'brand_errand' => 'ฝากซื้อของ',
    ];
    $hasFilter = request()->hasAny(['search', 'status', 'manual_needed', 'handover_review', 'failure_review', 'disputed', 'job_type', 'rider_id', 'date_from', 'date_to']);
@endphp
<x-royal.page-header title="งานส่งของ" icon="fa-box" sub="ติดตามทุกงานส่ง มอบหมายไรเดอร์ ยกเลิก หรือสร้างงานใหม่ให้ออเดอร์">
    <a href="{{ route('admin.rider-jobs.statistics') }}" class="tr-btn"><i class="fas fa-chart-column" aria-hidden="true"></i> สถิติ</a>
    <a href="{{ route('admin.riders.monitor') }}" class="tr-btn tr-btn-primary"><i class="fas fa-satellite-dish" aria-hidden="true"></i> มอนิเตอร์สด</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="{}">

    @if (($stats['manual_needed'] ?? 0) > 0)
        <a href="{{ route('admin.rider-jobs.index', ['manual_needed' => 1]) }}" class="border-l-4 border-l-tr-danger tr-card hover:border-tr-gold-line py-3.5 px-4 no-underline text-tr-ink flex items-center gap-3"
>
            <span class="bg-tr-danger-fill text-white animate-pulse w-2.5 h-2.5 rounded-full flex-none"></span>
            <span class="flex-1 text-sm"><b class="tr-num">{{ number_format($stats['manual_needed']) }}</b> งานไม่มีไรเดอร์รับ ต้องมอบหมายเอง — กดเพื่อดูรายการ</span>
            <i class="fas fa-chevron-right text-tr-muted"></i>
        </a>
    @endif

    {{-- ไรเดอร์รอบ 2: เงินพักที่รอแอดมิน (ผู้ซื้อร้องเรียน / วางของรอปลดเงิน) --}}
    @if (($stats['handover_review'] ?? 0) > 0)
        <a href="{{ route('admin.rider-jobs.index', ['handover_review' => 1]) }}" class="tr-card hover:border-tr-gold-line py-3.5 px-4 no-underline text-tr-ink flex items-center gap-3"
           style="border-left:4px solid var(--w-{{ ($stats['disputed'] ?? 0) > 0 ? 'bad' : 'warn' }})">
            <span class="w-2.5 h-2.5 rounded-full flex-none" style="background:var(--w-{{ ($stats['disputed'] ?? 0) > 0 ? 'bad' : 'warn' }}); {{ ($stats['disputed'] ?? 0) > 0 ? 'animation:tpPulse 1.2s infinite;' : '' }}"></span>
            <span class="flex-1 text-sm">
                <b class="tr-num">{{ number_format($stats['disputed'] ?? 0) }}</b> เรื่องร้องเรียนการส่งมอบรอตัดสิน ·
                <b class="tr-num">{{ number_format($stats['awaiting_release'] ?? 0) }}</b> งานวางของรอปลดเงิน — กดเพื่อดูรายการ
            </span>
            <i class="fas fa-chevron-right text-tr-muted"></i>
        </a>
    @endif

    <x-royal.stats :items="[
        ['label' => 'งานทั้งหมด', 'value' => number_format($stats['total'] ?? 0), 'icon' => 'fa-layer-group', 'href' => route('admin.rider-jobs.index')],
        ['label' => 'กำลังดำเนินการ', 'value' => number_format($stats['in_progress'] ?? 0), 'icon' => 'fa-truck-fast', 'tone' => 'info', 'note' => 'รับงาน → กำลังส่ง'],
        ['label' => 'ส่งมอบรอแอดมิน', 'value' => number_format($stats['handover_review'] ?? 0), 'icon' => 'fa-scale-balanced', 'tone' => ($stats['disputed'] ?? 0) > 0 ? 'bad' : 'warn', 'href' => route('admin.rider-jobs.index', ['handover_review' => 1]), 'note' => 'ร้องเรียน '.number_format($stats['disputed'] ?? 0).' · รอปลดเงิน '.number_format($stats['awaiting_release'] ?? 0)],
        ['label' => 'ค่าส่งรวม (งานสำเร็จ)', 'value' => '฿'.number_format($stats['total_earnings'] ?? 0, 2), 'icon' => 'fa-coins', 'tone' => 'info', 'href' => route('admin.rider-jobs.statistics')],
    ]" />

    <section class="tr-card tp-card !p-0">
        @php
            $trTabs = [['label' => 'ทั้งหมด', 'href' => route('admin.rider-jobs.index'), 'active' => ! request()->hasAny(['status', 'manual_needed', 'handover_review', 'failure_review']), 'count' => $stats['total'] ?? 0, 'icon' => 'fa-list']];
            $trTabs[] = ['label' => 'รอไรเดอร์รับ', 'href' => route('admin.rider-jobs.index', ['status' => 'pending']), 'active' => request('status') === 'pending', 'count' => $stats['pending'] ?? 0, 'icon' => 'fa-hourglass-half'];
            $trTabs[] = ['label' => 'ต้องจัดเอง', 'href' => route('admin.rider-jobs.index', ['manual_needed' => 1]), 'active' => request()->boolean('manual_needed'), 'count' => $stats['manual_needed'] ?? 0, 'icon' => 'fa-hand', 'hot' => true];
            $trTabs[] = ['label' => 'ส่งไม่สำเร็จ รอตัดสิน', 'href' => route('admin.rider-jobs.index', ['failure_review' => 1]), 'active' => request()->boolean('failure_review'), 'count' => $stats['failure_review'] ?? 0, 'icon' => 'fa-scale-balanced', 'hot' => true];
            foreach (['completed' => ['เสร็จสิ้น', 'fa-circle-check'], 'cancelled' => ['ยกเลิก', 'fa-ban'], 'failed' => ['ส่งไม่สำเร็จ', 'fa-triangle-exclamation']] as $v => [$l, $ic]) {
                $trTabs[] = ['label' => $l, 'href' => route('admin.rider-jobs.index', ['status' => $v]), 'active' => request('status') === $v, 'count' => $stats[$v] ?? 0, 'icon' => $ic];
            }
        @endphp
        <x-royal.tabs label="สถานะงาน" :items="$trTabs" />
        <x-royal.toolbar :action="route('admin.rider-jobs.index')" search="search" placeholder="เลขงาน ชื่องาน หรือชื่อไรเดอร์">
            <select name="status" class="tr-select" aria-label="สถานะงาน">
                <option value="">ทุกสถานะ</option>
                @foreach ($jobStatuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="job_type" class="tr-select" aria-label="ประเภทงาน">
                <option value="">ทุกประเภท</option>
                @foreach ($jobTypes as $value => $label)
                    <option value="{{ $value }}" @selected(request('job_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="rider_id" class="tr-select" aria-label="ไรเดอร์">
                <option value="">ไรเดอร์ทุกคน</option>
                @foreach ($riders as $riderOption)
                    <option value="{{ $riderOption->id }}" @selected((string) request('rider_id') === (string) $riderOption->id)>{{ $riderOption->full_name }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
            <label class="tr-check-row"><input type="checkbox" class="tr-check" name="manual_needed" value="1" @checked(request()->boolean('manual_needed'))> เฉพาะงานที่ต้องจัดเอง</label>
            <label class="tr-check-row"><input type="checkbox" class="tr-check" name="handover_review" value="1" @checked(request()->boolean('handover_review'))> ส่งมอบรอแอดมิน (ร้องเรียน / รอปลดเงิน)</label>
            @if (request()->boolean('disputed'))<input type="hidden" name="disputed" value="1">@endif
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>งาน</th>
                        <th>ลูกค้า / ไรเดอร์</th>
                        <th>เส้นทาง</th>
                        <th class="num">ค่าส่ง</th>
                        <th>สถานะ</th>
                        <th>สร้างเมื่อ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($jobs as $job)
                        @php
                            $holdsGoods = in_array($job->status, ['picked_up', 'delivering'], true);
                            $canCancel = in_array($job->status, ['pending', 'accepted', 'picking_up'], true);
                            $isManual = $job->dispatch_type === 'manual_needed' && ! $job->isTerminal();
                        @endphp
                        <tr>
                            <td data-label="งาน">
                                <a href="{{ route('admin.rider-jobs.show', $job) }}" class="tr-link tr-num">#{{ $job->job_number }}</a>
                                <div class="text-xs text-tr-muted">{{ $job->job_type_text }}</div>
                                @if ($isManual)
                                    <div class="mt-1">@include('admin.riders.partials.pill', ['pillTone' => 'bad', 'pillText' => 'ต้องจัดเอง', 'pillIcon' => 'fa-hand', 'pillTitle' => null])</div>
                                @endif
                            </td>
                            <td data-label="ลูกค้า / ไรเดอร์">
                                <div><i class="fas fa-user text-tr-muted w-3.5"></i> {{ $job->customer?->name ?? $job->delivery_contact_name ?? '-' }}</div>
                                <div class="mt-0.5">
                                    <i class="fas fa-motorcycle text-tr-muted w-3.5"></i>
                                    @if ($job->rider)
                                        <a href="{{ route('admin.riders.show', $job->rider) }}" class="tr-link">{{ $job->rider->full_name }}</a>
                                    @else
                                        <span class="text-tr-muted">ยังไม่มีไรเดอร์</span>
                                    @endif
                                </div>
                            </td>
                            <td data-label="เส้นทาง" class="max-w-[300px]">
                                <div class="overflow-hidden text-ellipsis whitespace-nowrap"><i class="fas fa-store text-tr-muted w-3.5"></i> {{ $job->pickup_contact_name ?: ($job->pickup_address ?: '-') }}</div>
                                <div class="overflow-hidden text-ellipsis whitespace-nowrap text-tr-muted"><i class="fas fa-flag-checkered w-3.5"></i> {{ $job->delivery_address ?: '-' }}</div>
                                <div class="text-xs text-tr-muted">{{ number_format((float) $job->distance_km, 1) }} กม.</div>
                            </td>
                            <td data-label="ค่าส่ง" class="num">
                                <div class="tr-num font-bold">฿{{ number_format((float) $job->total_fee, 2) }}</div>
                                <div class="text-xs text-tr-muted">ไรเดอร์ ฿{{ number_format((float) $job->rider_earnings, 2) }}</div>
                                @if ((float) $job->cod_amount > 0)
                                    <div class="mt-0.5">@include('admin.riders.partials.pill', ['pillTone' => 'gold', 'pillText' => 'COD ฿'.number_format((float) $job->cod_amount, 2), 'pillIcon' => null, 'pillTitle' => null])</div>
                                @endif
                            </td>
                            <td data-label="สถานะ">@include('admin.riders.partials.status', ['statusKind' => 'job', 'statusValue' => $job->status, 'statusLabel' => $job->status_text])</td>
                            <td data-label="สร้างเมื่อ" class="whitespace-nowrap">
                                {{ $job->created_at?->thaidate('j M Y') }}
                                <div class="text-xs">{{ $job->created_at?->format('H:i') }} น.</div>
                            </td>
                            <td class="act">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ route('admin.rider-jobs.show', $job) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                    @if ($canCancel)
                                        <button type="button" class="text-tr-danger tr-btn tr-btn-sm w-[34px] h-[34px]"  title="ยกเลิกงาน" aria-label="ยกเลิกงาน"
                                                @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.cancel', $job), 'title' => 'ยกเลิกงาน #'.$job->job_number, 'message' => 'ไรเดอร์ยังไม่ได้รับของ งานจะถูกยกเลิกและออเดอร์กลับไปรอไรเดอร์', 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ยกเลิก', 'confirm' => 'ยกเลิกงาน', 'tone' => 'bad', 'icon' => 'fa-ban', 'checkbox' => ['name' => 'redispatch', 'label' => 'สร้างงานใหม่และหาไรเดอร์คนใหม่ทันที', 'hint' => 'ใช้เมื่อยกเลิกเพราะไรเดอร์คนเดิมมีปัญหา แต่ออเดอร์ยังต้องส่ง', 'checked' => false]]))">
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    @elseif ($holdsGoods)
                                        <button type="button" class="text-tr-danger tr-btn tr-btn-sm w-[34px] h-[34px]"  title="ปิดงาน (ส่งไม่สำเร็จ)" aria-label="ปิดงาน (ส่งไม่สำเร็จ)"
                                                @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.cancel', $job), 'title' => 'ปิดงาน #'.$job->job_number.' เป็นส่งไม่สำเร็จ', 'message' => "ไรเดอร์รับของไปแล้ว — งานจะถูกปิดเป็น \"ส่งไม่สำเร็จ\"\nต้องประสานให้ไรเดอร์นำของคืนร้าน", 'reason' => 'required', 'reasonLabel' => 'เหตุผล', 'confirm' => 'ปิดงาน (ส่งไม่สำเร็จ)', 'tone' => 'bad', 'icon' => 'fa-triangle-exclamation']))">
                                            <i class="fas fa-triangle-exclamation"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty :title="$hasFilter ? 'ไม่พบงานตามเงื่อนไขที่เลือก' : 'ยังไม่มีงานไรเดอร์ในระบบ'" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $jobs->links('components.royal.pagination') }}
</div>
@endsection
