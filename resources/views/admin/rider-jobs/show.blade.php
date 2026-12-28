{{--
 | รายละเอียดงานไรเดอร์ (admin.rider-jobs.show) — ธีม V4 + OpenStreetMap/Leaflet
 | ตัวแปรจาก Admin\RiderJobController@show:
 |   $job (with rider, customer), $jobData (RiderJob::toApiDetail(null) — timeline/photos/failure/cancellation/cod/rider),
 |   $locationHistory (RiderLocation เก่า→ใหม่), $adminActions (cancel|fail|reassign|redispatch),
 |   $eligibleRiders[{id,full_name,phone,vehicle_type_text,availability,availability_text,distance_to_pickup_km,last_location_update}],
 |   $source{type,id,order_number,url}, $dispatchAttempts, $pageTitle
 | การกระทำ (ฟอร์ม POST ผ่านโมดัลยืนยัน):
 |   cancel → admin.rider-jobs.cancel {reason, redispatch?} · fail (รับของแล้ว) → ใช้ route cancel เดียวกัน (ระบบปิดเป็นส่งไม่สำเร็จ)
 |   reassign → admin.rider-jobs.reassign {rider_id} · redispatch → admin.rider-jobs.redispatch
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายละเอียดงาน')

@section('content')
@include('admin.riders.partials.v4-kit')
@include('admin.riders.partials.leaflet')
@include('admin.riders.partials.doc-viewer')
@php
    $timeline = $jobData['timeline'] ?? [];
    $steps = [
        ['created_at', 'สร้างงาน', 'fa-plus', 'mute'],
        ['accepted_at', 'ไรเดอร์รับงาน', 'fa-handshake', 'info'],
        ['picked_up_at', 'รับของจากร้าน', 'fa-box', 'violet'],
        ['delivered_at', 'ส่งถึงลูกค้า', 'fa-box-open', 'ok'],
        ['completed_at', 'ปิดงาน / จ่ายค่าส่ง', 'fa-circle-check', 'ok'],
        ['cancelled_at', 'ยกเลิก', 'fa-ban', 'bad'],
        ['failed_at', 'ส่งไม่สำเร็จ', 'fa-triangle-exclamation', 'bad'],
    ];
    $photos = collect($jobData['photos'] ?? [])->filter()->map(fn ($url, $key) => [
        'label' => ['pickup' => 'รูปตอนรับของ', 'delivery' => 'รูปตอนส่งของ', 'failure' => 'รูปประกอบส่งไม่สำเร็จ'][$key] ?? $key,
        'url' => $url,
    ])->values()->all();
    $attemptRiderIds = collect($dispatchAttempts)->pluck('rider_id')->filter()->unique()->values()->all();
    $attemptRiders = $attemptRiderIds !== [] ? \App\Models\Rider::withTrashed()->whereIn('id', $attemptRiderIds)->pluck('full_name', 'id') : collect();
    $attemptLabels = [
        'pending' => ['เสนองาน รอตอบ', 'warn'],
        'accepted' => ['รับงาน', 'ok'],
        'rejected' => ['ไม่รับ', 'mute'],
        'expired' => ['หมดเวลาตอบ', 'mute'],
        'released' => ['คืนงาน', 'bad'],
        'admin_assigned' => ['แอดมินมอบหมาย', 'info'],
    ];
    $mapPoints = [
        'pickup' => ($job->pickup_latitude !== null && $job->pickup_longitude !== null) ? [(float) $job->pickup_latitude, (float) $job->pickup_longitude] : null,
        'dropoff' => ($job->delivery_latitude !== null && $job->delivery_longitude !== null) ? [(float) $job->delivery_latitude, (float) $job->delivery_longitude] : null,
        'rider' => ($job->rider && $job->rider->last_latitude !== null && $job->rider->last_longitude !== null && $job->isTrackable())
            ? [(float) $job->rider->last_latitude, (float) $job->rider->last_longitude] : null,
        'path' => $locationHistory->map(fn ($p) => [(float) $p->latitude, (float) $p->longitude])->values()->all(),
    ];
    $hasMap = $mapPoints['pickup'] || $mapPoints['dropoff'] || count($mapPoints['path']) > 0;
    $sourceTypeLabel = ['FreshMarketOrder' => 'ออเดอร์ตลาดไทยพร้อม', 'Order' => 'ออเดอร์ร้านค้า'][$source['type'] ?? ''] ?? ($source['type'] ?? null);
@endphp
<x-royal.page-header :title="'งาน #'.$job->job_number" icon="fa-box" :sub="$job->job_type_text.' · สร้างเมื่อ '.$job->created_at?->thaidate('j M Y').' '.$job->created_at?->format('H:i').' น. · '.$job->title" :back="route('admin.rider-jobs.index')">
    @include('admin.riders.partials.status', ['statusKind' => 'job', 'statusValue' => $job->status, 'statusLabel' => $job->status_text])
    @if ($job->dispatch_type === 'manual_needed' && ! $job->isTerminal())
        @include('admin.riders.partials.pill', ['pillTone' => 'bad', 'pillText' => 'ต้องจัดเอง', 'pillIcon' => 'fa-hand', 'pillTitle' => 'ไม่มีไรเดอร์รับภายในเวลาที่ตั้งไว้'])
    @endif
            @if (! empty($source['url']))
                <a href="{{ $source['url'] }}" class="tr-btn"><i class="fas fa-receipt"></i> {{ $sourceTypeLabel }} {{ $source['order_number'] ? '#'.$source['order_number'] : '' }}</a>
            @endif
            @if (! empty($jobData['tracking_url']))
                <a href="{{ $jobData['tracking_url'] }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-link"></i> ลิงก์ติดตามของลูกค้า</a>
            @endif
            <a href="{{ route('admin.riders.monitor') }}" class="tr-btn"><i class="fas fa-satellite-dish"></i> มอนิเตอร์</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="{ reassignQuery: '' }">

    {{-- ===== สาเหตุยกเลิก / ส่งไม่สำเร็จ ===== --}}
    @if (! empty($jobData['cancellation']))
        <div class="border-l-4 border-l-tr-danger tr-card py-3.5 px-4">
            <div class="font-bold text-sm"><i class="text-tr-danger fas fa-ban"></i> งานถูกยกเลิก
                @if ($jobData['cancellation']['by']) <span class="font-medium text-tr-muted">โดย {{ ['admin' => 'แอดมิน', 'rider' => 'ไรเดอร์', 'customer' => 'ลูกค้า', 'buyer' => 'ผู้ซื้อ', 'seller' => 'ร้านค้า', 'system' => 'ระบบ'][$jobData['cancellation']['by']] ?? $jobData['cancellation']['by'] }}</span>@endif
            </div>
            <div class="text-sm mt-1">{{ $jobData['cancellation']['reason'] ?: 'ไม่ระบุเหตุผล' }}</div>
        </div>
    @endif
    @if (! empty($jobData['failure']))
        <div class="border-l-4 border-l-tr-danger tr-card py-3.5 px-4">
            <div class="font-bold text-sm"><i class="text-tr-danger fas fa-triangle-exclamation"></i> ส่งไม่สำเร็จ: {{ $jobData['failure']['reason_text'] ?? '-' }}</div>
            @if (! empty($jobData['failure']['note']))
                <div class="text-sm mt-1">{{ $jobData['failure']['note'] }}</div>
            @endif
        </div>
    @endif

    @if ($failureReview)
        @include('admin.rider-jobs.partials.failure-review')
    @endif

    <x-royal.stats :items="[
        ['label' => 'ระยะทาง', 'value' => number_format((float) $job->distance_km, 2).' กม.', 'icon' => 'fa-route', 'note' => 'ประมาณ '.(int) $job->estimated_duration_minutes.' นาที'],
        ['label' => 'ค่าส่งที่ลูกค้าจ่าย', 'value' => '฿'.number_format((float) $job->total_fee, 2), 'icon' => 'fa-receipt', 'tone' => 'info', 'note' => 'เริ่มต้น ฿'.number_format((float) $job->base_fee, 2).' + ระยะ ฿'.number_format((float) $job->distance_fee, 2)],
        ['label' => 'ไรเดอร์ได้', 'value' => '฿'.number_format((float) $job->rider_earnings, 2), 'icon' => 'fa-motorcycle', 'tone' => 'success', 'note' => ($jobData['earnings_settled'] ?? false) ? 'จ่ายเข้าวอลเลตแล้ว' : 'ยังไม่จ่าย'],
        ['label' => 'ระบบหัก', 'value' => '฿'.number_format((float) $job->platform_fee, 2), 'icon' => 'fa-building', 'note' => 'แพลตฟอร์มเก็บครึ่งหนึ่ง อีกครึ่งแบ่งต่อเหมือน GP'],
    ]" />
    @if ((float) $job->cod_amount > 0)
        <div class="tr-card p-4 text-sm"><i class="fas fa-hand-holding-dollar text-tr-gold-ink" aria-hidden="true"></i> เก็บเงินปลายทาง (COD) <b class="tr-num">฿{{ number_format((float) $job->cod_amount, 2) }}</b></div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">

        {{-- ================= คอลัมน์หลัก ================= --}}
        <div class="xl:col-span-2 min-w-0 space-y-4 md:space-y-5">
            @if ($tripCost)
                @include('admin.rider-jobs.partials.trip-cost')
            @endif


            {{-- แผนที่ --}}
            @if ($hasMap)
                <div class="tr-card p-0 overflow-hidden">
                    <div class="flex justify-between items-center gap-2.5 py-3 px-4">
                        <div class="text-base font-semibold"><i class="fas fa-map-location-dot"></i> เส้นทาง</div>
                        <div class="flex flex-wrap gap-2.5 text-xs text-tr-muted">
                            <span><span class="bg-tr-warning-fill text-white inline-block w-2.5 h-2.5 rounded-full"></span> จุดรับ</span>
                            <span><span class="bg-tr-info-fill text-white inline-block w-2.5 h-2.5 rounded-full"></span> จุดส่ง</span>
                            @if (count($mapPoints['path']) > 0)<span><span class="bg-tr-gold inline-block w-3.5 h-1 rounded-md"></span> เส้นทางจริง {{ number_format(count($mapPoints['path'])) }} จุด</span>@endif
                            @if ($mapPoints['rider'])<span><span class="bg-tr-info-fill text-white inline-block w-2.5 h-2.5 rounded-full"></span> ไรเดอร์ตอนนี้</span>@endif
                        </div>
                    </div>
                    <div class="w-full min-h-[300px]" id="w1-job-map" style="height:min(52vh, 440px)"></div>
                </div>
            @endif

            {{-- จุดรับ / จุดส่ง --}}
            <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,260px),1fr))] gap-4">
                <div class="tr-card tp-card !p-4 border-t-4 !border-t-tr-warning">
                    <div class="text-base font-semibold mb-2.5"><i class="text-tr-warning fas fa-store"></i> จุดรับของ</div>
                    <div class="font-bold">{{ $jobData['pickup']['name'] ?? '-' }}</div>
                    <div class="text-sm text-tr-muted mt-0.5">{{ $jobData['pickup']['address'] ?? '-' }}</div>
                    @if (! empty($jobData['pickup']['phone']))
                        <a href="tel:{{ $jobData['pickup']['phone'] }}" class="tr-link inline-block mt-1.5"><i class="fas fa-phone"></i> {{ $jobData['pickup']['phone'] }}</a>
                    @endif
                    @if (! empty($jobData['pickup']['notes']))
                        <div class="rounded-lg border border-tr-border bg-tr-sunken py-2 px-2.5 mt-2 text-xs"><i class="fas fa-note-sticky text-tr-muted"></i> {{ $jobData['pickup']['notes'] }}</div>
                    @endif
                </div>
                <div class="tr-card p-4 border-t-4 !border-t-tr-info">
                    <div class="text-base font-semibold mb-2.5"><i class="text-tr-info fas fa-flag-checkered"></i> จุดส่งของ</div>
                    <div class="font-bold">{{ $jobData['dropoff']['name'] ?? ($job->customer?->name ?? '-') }}</div>
                    <div class="text-sm text-tr-muted mt-0.5">{{ $jobData['dropoff']['address'] ?? '-' }}</div>
                    @if (! empty($jobData['dropoff']['phone']))
                        <a href="tel:{{ $jobData['dropoff']['phone'] }}" class="tr-link inline-block mt-1.5"><i class="fas fa-phone"></i> {{ $jobData['dropoff']['phone'] }}</a>
                    @else
                        <div class="text-xs text-tr-muted mt-1.5">เบอร์ลูกค้าถูกซ่อนหลังงานจบเกิน 1 ชั่วโมง</div>
                    @endif
                    @if (! empty($jobData['dropoff']['notes']))
                        <div class="rounded-lg border border-tr-border bg-tr-sunken py-2 px-2.5 mt-2 text-xs"><i class="fas fa-note-sticky text-tr-muted"></i> {{ $jobData['dropoff']['notes'] }}</div>
                    @endif
                    @if (! empty($jobData['customer_live_location']))
                        <div class="text-tr-success text-xs mt-1.5"><i class="fas fa-location-dot"></i> ลูกค้าแชร์ตำแหน่งสดอยู่</div>
                    @endif
                </div>
            </div>

            @if (! empty($jobData['items_summary']) || ! empty($jobData['description']))
                <div class="tr-card p-4">
                    <div class="text-base font-semibold mb-2"><i class="fas fa-basket-shopping"></i> ของที่ต้องส่ง</div>
                    <div class="text-sm whitespace-pre-line">{{ $jobData['description'] ?? $jobData['items_summary'] }}</div>
                </div>
            @endif

            {{-- รูปหลักฐาน --}}
            @if (count($photos) > 0)
                <div class="tr-card p-4">
                    <div class="text-base font-semibold mb-3"><i class="fas fa-camera"></i> รูปหลักฐาน</div>
                    <div class="grid grid-cols-[repeat(auto-fill,minmax(150px,1fr))] gap-3">
                        @foreach ($photos as $photoIndex => $photo)
                            <button class="cursor-zoom-in border-0 p-0 bg-transparent text-left text-tr-ink" type="button" 
                                    @click="$dispatch('w1-doc', @js(['items' => $photos, 'index' => $photoIndex]))">
                                <span class="aspect-[4/3] border border-tr-border bg-tr-sunken block rounded-xl overflow-hidden">
                                    <img class="w-full h-full object-cover block" src="{{ $photo['url'] }}" alt="{{ $photo['label'] }}" loading="lazy">
                                </span>
                                <span class="block text-xs font-semibold mt-1.5">{{ $photo['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- ไรเดอร์รอบ 2: การส่งมอบ (สแกน QR ใส่กัน / รูป 2 รอบ / ร้องเรียน) --}}
            @if (! empty($handover))
                @php
                    $hoRow = $handover['row'];
                    $hoTone = match ($handover['status']) {
                        'completed', 'released' => 'ok',
                        'disputed', 'refunded' => 'bad',
                        'fallback_waiting', 'fallback_pending_release' => 'warn',
                        default => 'info',
                    };
                    $hoAt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone(config('app.timezone'))->thaidate('j M Y H:i:s') : '-';
                @endphp
                <div class="tr-card p-4" style="border-left:4px solid var(--w-{{ $hoTone }})">
                    <div class="flex flex-wrap justify-between items-center gap-2.5 mb-3">
                        <div class="text-base font-semibold"><i class="fas fa-handshake"></i> การส่งมอบของ</div>
                        @include('admin.riders.partials.pill', ['pillTone' => $hoTone, 'pillText' => $handover['status_text'], 'pillIcon' => 'fa-qrcode', 'pillTitle' => null])
                    </div>

                    <div class="gap-x-3 gap-y-1.5 grid grid-cols-[auto_1fr] text-sm">
                        <span class="text-tr-muted">ไรเดอร์ยืนยัน</span>
                        <span>
                            {{ $hoAt($hoRow?->rider_confirmed_at) }}
                            @if ($hoRow?->rider_confirm_distance_m !== null)
                                <span class="text-tr-muted">· ห่างจุดส่ง {{ number_format((int) $hoRow->rider_confirm_distance_m) }} ม.</span>
                            @endif
                        </span>
                        <span class="text-tr-muted">ผู้ซื้อยืนยัน</span>
                        <span>{{ $hoAt($hoRow?->buyer_confirmed_at) }}</span>
                        @if ($handover['method_text'])
                            <span class="text-tr-muted">วิธีปิดงาน</span>
                            <span>{{ $handover['method_text'] }}</span>
                        @endif
                        @if ($hoRow?->arrival_photo_at)
                            <span class="text-tr-muted">ถึงจุดส่ง (รูป 1)</span>
                            <span>{{ $hoAt($hoRow->arrival_photo_at) }} @if ($hoRow->arrival_distance_m !== null)<span class="text-tr-muted">· ห่าง {{ number_format((int) $hoRow->arrival_distance_m) }} ม.</span>@endif</span>
                            <span class="text-tr-muted">รอผู้รับถึง</span>
                            <span>{{ $hoAt($hoRow->wait_until) }}</span>
                        @endif
                        @if ($hoRow?->waited_photo_at)
                            <span class="text-tr-muted">วางของ (รูป 2)</span>
                            <span>{{ $hoAt($hoRow->waited_photo_at) }}</span>
                        @endif
                        @if ($hoRow?->auto_release_at && ! $hoRow->isFinal())
                            <span class="text-tr-muted">ปลดเงินอัตโนมัติ</span>
                            <span>{{ $hoAt($hoRow->auto_release_at) }}</span>
                        @endif
                        @if ($hoRow?->completed_at)
                            <span class="text-tr-muted">ปิดการส่งมอบ</span>
                            <span>{{ $hoAt($hoRow->completed_at) }}</span>
                        @endif
                        @if ((int) ($hoRow?->code_attempts ?? 0) > 0 || $hoRow?->code_locked_until)
                            <span class="text-tr-muted">กรอกรหัสผิด</span>
                            <span>{{ (int) $hoRow->code_attempts }} ครั้ง @if ($hoRow->code_locked_until)<span class="text-tr-danger">· ล็อกถึง {{ $hoAt($hoRow->code_locked_until) }}</span>@endif</span>
                        @endif
                    </div>

                    @if ($hoRow?->disputed_at)
                        <div class="rounded-lg border border-tr-border bg-tr-sunken py-2.5 px-3 mt-3 text-sm">
                            <div class="text-tr-danger font-bold"><i class="fas fa-flag"></i> ผู้ซื้อร้องเรียน: {{ $handover['dispute_reason_text'] }}</div>
                            <div class="text-tr-muted text-xs mt-0.5">เมื่อ {{ $hoAt($hoRow->disputed_at) }}</div>
                            @if ($hoRow->dispute_note)
                                <div class="mt-1.5 whitespace-pre-line">{{ $hoRow->dispute_note }}</div>
                            @endif
                        </div>
                    @endif

                    @if ($hoRow?->resolution)
                        <div class="rounded-lg border border-tr-border bg-tr-sunken py-2.5 px-3 mt-3 text-sm">
                            <div class="font-bold"><i class="fas fa-gavel"></i> ผลการตัดสิน: {{ $hoRow->resolution === 'refund' ? 'คืนเงินผู้ซื้อ' : 'ปล่อยเงิน' }}</div>
                            <div class="text-tr-muted text-xs mt-0.5">โดย {{ $handover['resolved_by_name'] ?? 'แอดมิน' }} · {{ $hoAt($hoRow->resolved_at) }}</div>
                            @if ($hoRow->resolution_note)
                                <div class="mt-1.5 whitespace-pre-line">{{ $hoRow->resolution_note }}</div>
                            @endif
                        </div>
                    @endif

                    @if (count($handover['photos']) > 0)
                        <div class="grid grid-cols-[repeat(auto-fill,minmax(150px,1fr))] gap-3 mt-3.5">
                            @foreach ($handover['photos'] as $hoPhotoIndex => $hoPhoto)
                                <button class="cursor-zoom-in border-0 p-0 bg-transparent text-left text-tr-ink" type="button" 
                                        @click="$dispatch('w1-doc', @js(['items' => $handover['photos'], 'index' => $hoPhotoIndex]))">
                                    <span class="aspect-[4/3] border border-tr-border bg-tr-sunken block rounded-xl overflow-hidden">
                                        <img class="w-full h-full object-cover block" src="{{ $hoPhoto['url'] }}" alt="{{ $hoPhoto['label'] }}" loading="lazy">
                                    </span>
                                    <span class="block text-xs font-semibold mt-1.5">{{ $hoPhoto['label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @if ($handover['can_resolve'])
                        <div class="h-px bg-tr-line my-3.5 mx-0"></div>
                        <div class="text-xs text-tr-muted mb-2.5">เงินผู้ซื้อยังพักอยู่ ร้าน/ไรเดอร์ยังไม่ได้เงิน — ตรวจรูปและเรื่องร้องเรียนก่อนตัดสิน</div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="flex-[1_1_180px] tr-btn tr-btn-primary" 
                                    @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.handover.release', $job), 'title' => 'ปล่อยเงิน งาน #'.$job->job_number, 'message' => "ถือว่าผู้ซื้อได้รับของแล้ว\nงานจะปิดเป็นส่งสำเร็จ ร้านได้รายได้ ไรเดอร์ได้ค่าส่ง และแจ้งผู้ซื้อกับไรเดอร์", 'reason' => 'optional', 'reasonLabel' => 'หมายเหตุ (ไม่บังคับ)', 'confirm' => 'ปล่อยเงิน', 'tone' => 'ok', 'icon' => 'fa-circle-check']))">
                                <i class="fas fa-circle-check"></i> ปล่อยเงิน
                            </button>
                            <button type="button" class="flex-[1_1_180px] text-tr-danger tr-btn" 
                                    @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.handover.refund', $job), 'title' => 'คืนเงินผู้ซื้อ งาน #'.$job->job_number, 'message' => "ยกเลิกออเดอร์และคืนเงินผู้ซื้อเต็มจำนวน (รวมค่าส่ง)\nงานไรเดอร์ปิดเป็นส่งไม่สำเร็จ ไรเดอร์ไม่ได้ค่าส่ง ร้านไม่ได้รายได้", 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่คืนเงิน', 'confirm' => 'คืนเงินผู้ซื้อ', 'tone' => 'bad', 'icon' => 'fa-rotate-left']))">
                                <i class="fas fa-rotate-left"></i> คืนเงินผู้ซื้อ
                            </button>
                        </div>
                    @endif
                </div>
            @endif

            {{-- ประวัติการกระจายงาน --}}
            <div class="tr-card p-0 overflow-hidden">
                <div class="flex justify-between items-center gap-2.5 py-3.5 px-4">
                    <div class="text-base font-semibold"><i class="fas fa-bullhorn"></i> ประวัติการกระจายงาน</div>
                    <span class="text-xs text-tr-muted">
                        รอบที่ {{ (int) $job->dispatch_round }}@if ($job->dispatch_radius_km) · รัศมี {{ (float) $job->dispatch_radius_km }} กม.@endif
                        · แจ้งแล้ว {{ count($job->candidate_riders ?? []) }} คน · คืนงาน {{ (int) $job->release_count }} ครั้ง
                    </span>
                </div>
                @if (count($dispatchAttempts) > 0)
                    <div class="tr-table-wrap">
                        <table class="tr-table">
                            <thead>
                                <tr>
                                    <th>ไรเดอร์</th>
                                    <th>ผล</th>
                                    <th>เหตุผล</th>
                                    <th>เวลา</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (array_reverse($dispatchAttempts) as $attempt)
                                    @php
                                        [$attemptLabel, $attemptTone] = $attemptLabels[$attempt['status'] ?? ''] ?? [(string) ($attempt['status'] ?? '-'), 'mute'];
                                        $attemptAt = $attempt['at'] ?? $attempt['responded_at'] ?? $attempt['sent_at'] ?? null;
                                        $attemptRiderId = (int) ($attempt['rider_id'] ?? 0);
                                    @endphp
                                    <tr>
                                        <td data-label="ไรเดอร์" class="">
                                            @if ($attemptRiderId)
                                                <a href="{{ route('admin.riders.show', $attemptRiderId) }}" class="tr-link">{{ $attemptRiders[$attemptRiderId] ?? '#'.$attemptRiderId }}</a>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td data-label="ผล" class="">@include('admin.riders.partials.pill', ['pillTone' => $attemptTone, 'pillText' => $attemptLabel, 'pillIcon' => null, 'pillTitle' => null])</td>
                                        <td data-label="เหตุผล" class="text-tr-muted">{{ $attempt['reason'] ?? '' }}</td>
                                        <td data-label="เวลา" class="whitespace-nowrap text-tr-muted">{{ $attemptAt ? \Illuminate\Support\Carbon::parse($attemptAt)->timezone(config('app.timezone'))->format('d/m H:i:s') : '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="pt-0 pr-4 pb-4 pl-4 m-0 text-sm text-tr-muted">โหมดแจ้งทุกคนในรัศมี — ไม่มีบันทึกการตอบรับรายคน</p>
                @endif
            </div>
        </div>

        {{-- ================= คอลัมน์ข้าง ================= --}}
        <div class="min-w-0 space-y-4 md:space-y-5">

            {{-- ไทม์ไลน์ --}}
            <div class="tr-card p-4">
                <div class="text-base font-semibold mb-3"><i class="fas fa-timeline"></i> ไทม์ไลน์</div>
                <div class="relative pl-1.5">
                    @foreach ($steps as [$stepKey, $stepLabel, $stepIcon, $stepTone])
                        @php
                            $stepAt = $timeline[$stepKey] ?? null;
                            $isOptional = in_array($stepKey, ['cancelled_at', 'failed_at'], true);
                        @endphp
                        @continue($isOptional && ! $stepAt)
                        <div class="flex gap-3 relative pb-3.5">
                            @if (! $loop->last)
                                <span class="absolute w-0.5" style="left:14px; top:30px; bottom:0; background:var(--tr-border)"></span>
                            @endif
                            <span class="w-[30px] h-[30px] flex-none rounded-full grid text-xs" style="place-items:center; z-index:1; {{ $stepAt ? 'color:var(--w-on); background:var(--w-'.($stepTone === 'mute' ? 'info' : $stepTone).');' : 'color:var(--ink2); box-shadow:var(--inset-sm);' }}">
                                <i class="fas {{ $stepIcon }}"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="text-sm" style="font-weight:{{ $stepAt ? 700 : 500 }}; color:{{ $stepAt ? 'var(--ink)' : 'var(--ink2)' }}">{{ $stepLabel }}</div>
                                <div class="text-xs text-tr-muted">{{ $stepAt ? \Illuminate\Support\Carbon::parse($stepAt)->timezone(config('app.timezone'))->thaidate('j M Y H:i:s') : 'ยังไม่ถึงขั้นนี้' }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- ไรเดอร์ --}}
            <div class="tr-card p-4">
                <div class="text-base font-semibold mb-3"><i class="fas fa-motorcycle"></i> ไรเดอร์</div>
                @if ($job->rider)
                    <div class="flex items-center gap-3">
                        @if ($job->rider->profile_image)
                            <img class="w-[50px] h-[50px] rounded-full object-cover" src="{{ route('admin.riders.document', [$job->rider, 'profile']) }}" alt="" loading="lazy">
                        @else
                            <span class="grid shrink-0 place-items-center border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[50px] h-[50px] rounded-full font-bold text-lg">{{ mb_substr($job->rider->full_name ?: 'R', 0, 1) }}</span>
                        @endif
                        <div class="min-w-0">
                            <a href="{{ route('admin.riders.show', $job->rider) }}" class="tr-link text-sm">{{ $job->rider->full_name }}</a>
                            <div class="text-xs"><a href="tel:{{ $job->rider->phone }}" class="tr-link">{{ $job->rider->phone }}</a></div>
                            <div class="text-xs text-tr-muted">{{ $job->rider->vehicle_type_text }} {{ $job->rider->vehicle_plate }} · <i class="fas fa-star text-tr-gold-ink"></i> {{ number_format((float) $job->rider->rating, 1) }}</div>
                        </div>
                    </div>
                    @if ($job->isTrackable())
                        <div class="flex flex-wrap gap-1.5 mt-2.5">
                            @include('admin.riders.partials.pill', ['pillTone' => ($jobData['gps_active'] ?? false) ? 'ok' : 'bad', 'pillText' => ($jobData['gps_active'] ?? false) ? 'GPS ทำงาน' : 'GPS หาย', 'pillIcon' => 'fa-satellite-dish', 'pillTitle' => null])
                            @if ((int) $job->gps_warning_count > 0)
                                @include('admin.riders.partials.pill', ['pillTone' => 'warn', 'pillText' => 'เตือน GPS '.(int) $job->gps_warning_count.' ครั้ง', 'pillIcon' => null, 'pillTitle' => null])
                            @endif
                        </div>
                    @endif
                @else
                    <div class="text-center text-tr-muted py-3 px-1 text-sm">
                        <i class="fas fa-user-clock text-2xl opacity-50 block mb-2"></i>
                        ยังไม่มีไรเดอร์รับงาน
                    </div>
                @endif
            </div>

            {{-- การจัดการของแอดมิน --}}
            <div class="tr-card p-4">
                <div class="text-base font-semibold mb-3"><i class="fas fa-screwdriver-wrench"></i> การจัดการ</div>
                @if ($adminActions === [])
                    <p class="text-sm text-tr-muted m-0">งานนี้{{ $job->status_text }}แล้ว ไม่มีการจัดการที่ทำได้</p>
                @else
                    <div class="flex flex-col gap-2">
                        @if (in_array('cancel', $adminActions, true))
                            <button type="button" class="text-tr-danger tr-btn w-full" 
                                    @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.cancel', $job), 'title' => 'ยกเลิกงาน #'.$job->job_number, 'message' => 'ไรเดอร์ยังไม่ได้รับของ งานจะถูกยกเลิกและออเดอร์กลับไปรอไรเดอร์ ทุกฝ่ายจะได้รับแจ้ง', 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ยกเลิก', 'confirm' => 'ยกเลิกงาน', 'tone' => 'bad', 'icon' => 'fa-ban', 'checkbox' => ['name' => 'redispatch', 'label' => 'สร้างงานใหม่และหาไรเดอร์คนใหม่ทันที', 'hint' => 'ออเดอร์ยังต้องส่ง แค่เปลี่ยนไรเดอร์', 'checked' => true]]))">
                                <i class="fas fa-ban"></i> ยกเลิกงาน
                            </button>
                        @endif
                        @if (in_array('fail', $adminActions, true))
                            <button type="button" class="text-tr-danger tr-btn w-full" 
                                    @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.cancel', $job), 'title' => 'ปิดงาน (ส่งไม่สำเร็จ)', 'message' => "ไรเดอร์รับของไปแล้ว — งานจะถูกปิดเป็น \"ส่งไม่สำเร็จ\"\nต้องประสานให้ไรเดอร์นำของคืนร้าน หรือมอบหมายไรเดอร์ใหม่แทนถ้ายังส่งต่อได้", 'reason' => 'required', 'reasonLabel' => 'เหตุผล', 'confirm' => 'ปิดงาน (ส่งไม่สำเร็จ)', 'tone' => 'bad', 'icon' => 'fa-triangle-exclamation', 'checkbox' => ['name' => 'redispatch', 'label' => 'สร้างงานใหม่ให้ออเดอร์นี้หลังปิดงาน', 'hint' => 'ใช้เมื่อร้านจะเตรียมของใหม่ให้ส่งอีกรอบ', 'checked' => false]]))">
                                <i class="fas fa-triangle-exclamation"></i> ปิดงาน (ส่งไม่สำเร็จ)
                            </button>
                        @endif
                        {{-- 📦 ยืนยันรับของแทน (มือถือร้านเสีย / ไรเดอร์สแกน QR ที่ร้านไม่ได้) --}}
                        @if (in_array('force_pickup', $adminActions, true))
                            <button type="button" class="tr-btn w-full"
                                    @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.force-pickup', $job), 'title' => 'ยืนยันรับของแทน', 'message' => "ใช้เมื่อมือถือร้านเสียหรือไรเดอร์สแกน QR ที่ร้านไม่ได้\nกรุณาโทรยืนยันกับร้านก่อนว่าไรเดอร์รับของไปแล้วจริง — งานจะเป็น \"รับของแล้ว\" และแจ้งไรเดอร์", 'reason' => 'required', 'reasonLabel' => 'เหตุผล / ยืนยันกับใคร', 'confirm' => 'ยืนยันรับของแทน', 'tone' => 'info', 'icon' => 'fa-box']))">
                                <i class="fas fa-box"></i> ยืนยันรับของแทน
                            </button>
                        @endif
                        @if (in_array('redispatch', $adminActions, true))
                            <button type="button" class="tr-btn tr-btn-primary w-full"
                                    @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.redispatch', $job), 'title' => 'สร้างงานใหม่ให้ออเดอร์', 'message' => 'ระบบจะสร้างงานไรเดอร์ใหม่ให้ออเดอร์เดิม แล้วแจ้งไรเดอร์ใกล้ร้าน', 'reason' => 'none', 'confirm' => 'สร้างงานใหม่', 'tone' => 'gold', 'icon' => 'fa-rotate']))">
                                <i class="fas fa-rotate"></i> สร้างงานใหม่ / หาไรเดอร์ใหม่
                            </button>
                        @endif
                    </div>

                    @if (in_array('reassign', $adminActions, true))
                        <div class="h-px bg-tr-line my-3.5 mx-0"></div>
                        <div class="text-sm font-bold mb-1"><i class="fas fa-user-plus"></i> มอบหมายไรเดอร์{{ $job->rider ? 'คนใหม่' : '' }}</div>
                        <div class="text-xs text-tr-muted mb-2">เฉพาะไรเดอร์ที่อนุมัติแล้ว ไม่มีงานค้าง และไม่ใช่ผู้ซื้อ/ผู้ขาย — เรียงจากใกล้จุดรับ</div>
                        @if (count($eligibleRiders) > 0)
                            <input type="search" x-model="reassignQuery" class="tr-input py-2 px-3 text-xs mb-2" placeholder="ค้นหาชื่อหรือเบอร์">
                            <div class="flex flex-col gap-1.5 max-h-[340px] overflow-y-auto p-0.5">
                                @foreach ($eligibleRiders as $candidate)
                                    <div class="rounded-lg border border-tr-border bg-tr-sunken flex py-2 px-2.5 items-center gap-2.5"
                                         x-show="! reassignQuery || @js(mb_strtolower($candidate['full_name'].' '.$candidate['phone'])).includes(reassignQuery.toLowerCase())">
                                        <div class="flex-1 min-w-0">
                                            <div class="font-bold text-xs overflow-hidden text-ellipsis whitespace-nowrap">{{ $candidate['full_name'] }}</div>
                                            <div class="text-xs text-tr-muted">
                                                {{ $candidate['availability_text'] }} · {{ $candidate['vehicle_type_text'] }}
                                                @if ($candidate['distance_to_pickup_km'] !== null) · ห่างจุดรับ {{ number_format($candidate['distance_to_pickup_km'], 1) }} กม. @endif
                                            </div>
                                        </div>
                                        <button type="button" class="tr-btn tr-btn-sm tr-btn-primary"
                                                @click="$dispatch('w1-action', @js(['url' => route('admin.rider-jobs.reassign', $job), 'title' => 'มอบหมายงานให้ '.$candidate['full_name'], 'message' => ($job->rider ? 'ไรเดอร์คนเดิม ('.$job->rider->full_name.') จะถูกถอดออกจากงาน ' : '').'ระบบจะตรวจงานค้างและวงเงิน COD ของไรเดอร์ใหม่อีกครั้ง แล้วแจ้งทุกฝ่าย', 'reason' => 'none', 'confirm' => 'มอบหมาย', 'tone' => 'info', 'icon' => 'fa-user-check', 'fields' => ['rider_id' => $candidate['id']]]))">
                                            มอบหมาย
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-tr-muted m-0">ตอนนี้ไม่มีไรเดอร์ที่มอบหมายได้</p>
                        @endif
                    @endif
                @endif
            </div>

            {{-- ลูกค้า + ออเดอร์ต้นทาง --}}
            <div class="tr-card p-4">
                <div class="text-base font-semibold mb-2.5"><i class="fas fa-user"></i> ลูกค้า / ออเดอร์</div>
                <div class="gap-x-3 gap-y-1.5 grid grid-cols-[auto_1fr] text-sm">
                    <span class="text-tr-muted">ลูกค้า</span>
                    <span>{{ $job->customer?->name ?? '-' }} @if ($job->customer_id)<span class="text-tr-muted">#{{ $job->customer_id }}</span>@endif</span>
                    <span class="text-tr-muted">ต้นทาง</span>
                    <span>
                        @if (! empty($source['url']))
                            <a href="{{ $source['url'] }}" class="tr-link">{{ $sourceTypeLabel }} {{ $source['order_number'] ? '#'.$source['order_number'] : '#'.$source['id'] }}</a>
                        @elseif (! empty($source['type']))
                            {{ $sourceTypeLabel }} #{{ $source['id'] }}
                        @else
                            งานสร้างตรง (ไม่มีออเดอร์)
                        @endif
                    </span>
                    <span class="text-tr-muted">การกระจาย</span>
                    <span>{{ ['broadcast' => 'แจ้งทุกคนในรัศมี', 'cascade' => 'เสนอทีละคน', 'manual_needed' => 'รอแอดมินจัดเอง', 'manual' => 'แอดมินมอบหมาย', 'locked' => 'ผู้ซื้อล็อกเรียกไรเดอร์'][$job->dispatch_type] ?? ($job->dispatch_type ?: '-') }}</span>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@if ($hasMap)
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const el = document.getElementById('w1-job-map');
            if (!el || !window.W1Map) return;
            const pts = @js($mapPoints);
            const map = W1Map.create(el, { center: pts.pickup || pts.dropoff || W1Map.BANGKOK, zoom: 14 });
            const bounds = [];
            if (pts.path && pts.path.length > 1) {
                L.polyline(pts.path, { color: W1Map.color('gold'), weight: 5, opacity: .85 }).addTo(map);
                pts.path.forEach((p) => bounds.push(p));
            }
            if (pts.pickup && pts.dropoff) {
                L.polyline([pts.pickup, pts.dropoff], { color: W1Map.color('mute'), weight: 2, opacity: .6, dashArray: '6 8' }).addTo(map);
            }
            if (pts.pickup) {
                L.marker(pts.pickup, { icon: W1Map.pin('warn', 'fa-store', { label: 'จุดรับ' }) }).addTo(map);
                bounds.push(pts.pickup);
            }
            if (pts.dropoff) {
                L.marker(pts.dropoff, { icon: W1Map.pin('info', 'fa-flag-checkered', { label: 'จุดส่ง' }) }).addTo(map);
                bounds.push(pts.dropoff);
            }
            if (pts.rider) {
                L.marker(pts.rider, { icon: W1Map.pin('violet', 'fa-motorcycle', { pulse: true, label: 'ไรเดอร์' }), zIndexOffset: 800 }).addTo(map);
                bounds.push(pts.rider);
            }
            if (bounds.length > 1) map.fitBounds(bounds, { padding: [40, 40], maxZoom: 16 });
        });
    </script>
    @endpush
@endif
