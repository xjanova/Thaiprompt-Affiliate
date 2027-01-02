{{--
 | รายละเอียดไรเดอร์ (admin.riders.show) — ธีม V4
 | ตัวแปรจาก Admin\RiderController@show:
 |   $rider (with user), $jobStats{total,completed,cancelled,failed,earnings}, $recentJobs, $services,
 |   $documents[{type,label,uploaded,required,url}] (url = admin.riders.document — private disk), $missingDocuments, $missingDocumentLabels,
 |   $vehicleRequest, $vehicleRequestMissing, $vehicleEngineText (คำขอเปลี่ยนรถ),
 |   $canApprove, $documentsChangedAt, $activeJob, $walletBalance, $lastLocation{latitude,longitude,updated_at,updated_ago,is_stale}|null,
 |   $riderData (RiderAccountService::statusPayload), $pageTitle
 |   $depositRecords, $depositRefundBlock, $depositCollected, $codOwed (เงินประกัน)
 |   $vehicleViolations, $nextVehiclePenalty (ใช้รถไม่ตรงกับที่ลงทะเบียน), $kycVerification
 | การกระทำ (ฟอร์ม POST ผ่านโมดัลยืนยัน): approve, reject{reason}, suspend{reason}, toggle-active (ยกเลิกระงับ), documents-reviewed
 |   ฟอร์มในการ์ดเงินประกัน: deposit.record{amount,method,reference,note}, deposit.refund{amount,method,reference,note}
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายละเอียดไรเดอร์')

@section('content')
@include('admin.riders.partials.v4-kit')
@include('admin.riders.partials.doc-viewer')
@if ($lastLocation)
    @include('admin.riders.partials.leaflet')
@endif
@php
    $actorIds = array_values(array_filter([$rider->approved_by, $rider->rejected_by, $rider->suspended_by]));
    $actorNames = $actorIds !== [] ? \App\Models\User::withTrashed()->whereIn('id', $actorIds)->pluck('name', 'id') : collect();
    $viewerItems = collect($documents)->filter(fn ($d) => ! empty($d['url']))->map(fn ($d) => ['label' => $d['label'], 'url' => $d['url']])->values()->all();
    $blockReason = $riderData['block_reason'] ?? null;
    $permissions = $riderData['permissions'] ?? [];
    $deposit = $riderData['deposit'] ?? [];
    $kyc = $riderData['kyc'] ?? [];
    $infoRows = [
        ['เลขบัตรประชาชน', $riderData['id_card_number_masked'] ?? '-'],
        ['วันเกิด', $rider->birth_date?->thaidate('j M Y') ?? '-'],
        ['ที่อยู่', $rider->address ?: '-'],
        ['พื้นที่', collect([$rider->district, $rider->province])->filter()->implode(', ') ?: '-'],
        ['ยานพาหนะ', $rider->vehicle_type_text.($rider->vehicle_brand ? ' · '.$rider->vehicle_brand : '').($rider->vehicle_color ? ' · สี'.$rider->vehicle_color : '')],
        ['ทะเบียนรถ', $rider->vehicle_plate ?: '-'],
        ['เครื่องยนต์และเชื้อเพลิง', $vehicleEngineText ?? (\App\Services\Rider\VehicleSpec::isMotor($rider->vehicle_type) ? 'ยังไม่ได้กรอก' : '-')],
        ['ประเภท', $rider->rider_type_text],
        ['สมัครเมื่อ', $rider->created_at?->thaidate('j M Y H:i') ?? '-'],
        ['อนุมัติเมื่อ', $rider->approved_at ? $rider->approved_at->thaidate('j M Y H:i').($rider->approved_by ? ' โดย '.($actorNames[$rider->approved_by] ?? '#'.$rider->approved_by) : '') : '-'],
        ['ยินยอมแชร์ตำแหน่งให้ลูกค้า', $rider->share_location_consent_at ? $rider->share_location_consent_at->thaidate('j M Y H:i') : 'ยังไม่ยินยอม (รับงานแรกไม่ได้)'],
    ];
@endphp
<x-royal.page-header :title="$rider->full_name" icon="fa-motorcycle" :sub="'ไรเดอร์ #'.$rider->id" :back="route('admin.riders.index')">
    @include('admin.riders.partials.status', ['statusKind' => 'rider', 'statusValue' => $rider->status, 'statusLabel' => null])
    @include('admin.riders.partials.status', ['statusKind' => 'availability', 'statusValue' => $rider->availability, 'statusLabel' => null])
    @if ($canApprove)
                <button type="button" class="tr-btn tr-btn-primary" 
                        @click="$dispatch('w1-action', @js(['url' => route('admin.riders.approve', $rider), 'title' => 'อนุมัติ '.$rider->full_name, 'message' => 'เอกสารที่บังคับครบแล้ว ไรเดอร์จะได้รับแจ้งเตือนในแอปทันที', 'reason' => 'none', 'confirm' => 'อนุมัติ', 'tone' => 'ok', 'icon' => 'fa-circle-check']))">
                    <i class="fas fa-check"></i> อนุมัติ
                </button>
            @endif
    @if (in_array($rider->status, ['pending', 'inactive'], true))
                <button type="button" class="tr-btn tr-btn-danger-outline" 
                        @click="$dispatch('w1-action', @js(['url' => route('admin.riders.reject', $rider), 'title' => 'ปฏิเสธใบสมัคร', 'message' => 'ไรเดอร์จะเห็นเหตุผลในแอป และแก้ไขแล้วส่งใหม่ได้', 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ไม่อนุมัติ', 'placeholder' => 'เช่น รูปป้ายทะเบียนไม่ชัด กรุณาถ่ายใหม่', 'confirm' => 'ปฏิเสธ', 'tone' => 'bad', 'icon' => 'fa-circle-xmark']))">
                    <i class="fas fa-xmark"></i> ปฏิเสธ
                </button>
            @endif
            @if ($rider->status === 'approved')
                <button type="button" class="tr-btn tr-btn-danger-outline" 
                        @click="$dispatch('w1-action', @js(['url' => route('admin.riders.suspend', $rider), 'title' => 'ระงับไรเดอร์', 'message' => "ไรเดอร์จะถูกบังคับออฟไลน์ทันที\nงานที่ยังไม่รับของจะคืนเข้าคิว — งานที่รับของแล้วต้องมอบหมายไรเดอร์ใหม่หรือปิดงาน", 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ระงับ (ไรเดอร์จะเห็น)', 'confirm' => 'ระงับ', 'tone' => 'bad', 'icon' => 'fa-ban']))">
                    <i class="fas fa-ban"></i> ระงับ
                </button>
            @elseif ($rider->status === 'suspended')
                <button type="button" class="tr-btn tr-btn-primary" 
                        @click="$dispatch('w1-action', @js(['url' => route('admin.riders.toggle-active', $rider), 'title' => 'ยกเลิกการระงับ', 'message' => 'บัญชีกลับเป็น "อนุมัติแล้ว" แต่ยังออฟไลน์ ไรเดอร์ต้องกดเปิดรับงานเอง', 'reason' => 'none', 'confirm' => 'ยกเลิกการระงับ', 'tone' => 'ok', 'icon' => 'fa-unlock']))">
                    <i class="fas fa-unlock"></i> ยกเลิกการระงับ
                </button>
            @endif
    @component('admin.users._row-menu', ['small' => false])
        <a href="{{ route('admin.riders.locations', $rider) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-location-crosshairs" aria-hidden="true"></i><span>ตำแหน่ง GPS</span></a>
        <a href="{{ route('admin.rider-jobs.index', ['rider_id' => $rider->id]) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-list-check" aria-hidden="true"></i><span>งานทั้งหมด</span></a>
        @if ($rider->user)
            <a href="{{ route('admin.id-card.view-user', ['user' => $rider->user, 'type' => 'rider']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-id-card" aria-hidden="true"></i><span>บัตรไรเดอร์</span></a>
        @endif
    @endcomponent
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="{}">
    @if (! empty($approvalBlockers ?? []))
        <div class="tr-card p-4 text-sm"><i class="fas fa-triangle-exclamation text-tr-danger" aria-hidden="true"></i> ยังอนุมัติไม่ได้: <b>{{ implode(' · ', $approvalBlockers) }}</b></div>
    @endif

    {{-- ===== แถบแจ้งเตือนสถานะสำคัญ ===== --}}
    @if ($rider->status === 'rejected' && $rider->rejection_reason)
        <div class="border-l-4 border-l-tr-danger tr-card py-3.5 px-4">
            <div class="font-bold text-sm"><i class="text-tr-danger fas fa-circle-xmark"></i> ใบสมัครถูกปฏิเสธ</div>
            <div class="text-sm mt-1">{{ $rider->rejection_reason }}</div>
            <div class="text-xs text-tr-muted mt-1">
                {{ $rider->rejected_at?->thaidate('j M Y H:i') }}
                @if ($rider->rejected_by) · โดย {{ $actorNames[$rider->rejected_by] ?? '#'.$rider->rejected_by }} @endif
            </div>
        </div>
    @endif
    @if ($rider->suspended_at || $rider->status === 'suspended')
        <div class="border-l-4 border-l-tr-danger tr-card py-3.5 px-4">
            <div class="font-bold text-sm"><i class="text-tr-danger fas fa-ban"></i> บัญชีถูกระงับ</div>
            <div class="text-sm mt-1">{{ $rider->suspension_reason ?: 'ไม่ระบุเหตุผล' }}</div>
            <div class="text-xs text-tr-muted mt-1">
                {{ $rider->suspended_at?->thaidate('j M Y H:i') }}
                @if ($rider->suspended_by) · โดย {{ $actorNames[$rider->suspended_by] ?? '#'.$rider->suspended_by }} @endif
            </div>
        </div>
    @endif
    @if ($vehicleRequest)
        @include('admin.riders.partials.vehicle-request')
    @endif
    @if ($documentsChangedAt)
        <div class="border-l-4 border-l-tr-info tr-card py-3.5 px-4 flex flex-wrap gap-3 items-center justify-between">
            <div>
                <div class="font-bold text-sm"><i class="text-tr-info fas fa-file-circle-exclamation"></i> ไรเดอร์เปลี่ยนเอกสาร/ยานพาหนะหลังอนุมัติ</div>
                <div class="text-xs text-tr-muted mt-0.5">เปลี่ยนเมื่อ {{ $documentsChangedAt->thaidate('j M Y H:i') }} — ระหว่างนี้ไรเดอร์รับงานไม่ได้จนกว่าจะตรวจ</div>
            </div>
            <button type="button" class="tr-btn tr-btn-sm tr-btn-primary"
                    @click="$dispatch('w1-action', @js(['url' => route('admin.riders.documents-reviewed', $rider), 'title' => 'ยืนยันว่าตรวจเอกสารใหม่แล้ว', 'message' => 'ไรเดอร์จะกลับมารับงานได้ทันที กรุณาดูเอกสารทุกใบให้ครบก่อนกดยืนยัน', 'reason' => 'none', 'confirm' => 'ตรวจแล้ว ใช้งานต่อได้', 'tone' => 'info', 'icon' => 'fa-file-circle-check']))">
                <i class="fas fa-file-circle-check"></i> ตรวจเอกสารแล้ว
            </button>
        </div>
    @endif
    @if ($rider->status === 'approved' && $blockReason)
        <div class="border-l-4 border-l-tr-warning tr-card py-3 px-4 text-sm">
            <i class="text-tr-warning fas fa-circle-info"></i>
            ตอนนี้ไรเดอร์ยังรับงานใหม่ไม่ได้: <b>{{ $blockReason['message'] ?? '-' }}</b>
        </div>
    @endif

    <x-royal.stats class="tp-card" :items="[
        ['label' => 'งานทั้งหมด', 'value' => number_format($jobStats['total']), 'icon' => 'fa-box', 'href' => route('admin.rider-jobs.index', ['rider_id' => $rider->id])],
        ['label' => 'ส่งสำเร็จ', 'value' => number_format($jobStats['completed']), 'icon' => 'fa-circle-check', 'tone' => 'success', 'href' => route('admin.rider-jobs.index', ['rider_id' => $rider->id, 'status' => 'completed']), 'note' => $jobStats['total'] > 0 ? 'อัตราสำเร็จ '.number_format($jobStats['completed'] / $jobStats['total'] * 100, 1).'%' : null],
        ['label' => 'รายได้จากงานสำเร็จ', 'value' => '฿'.number_format($jobStats['earnings'], 2), 'icon' => 'fa-coins', 'tone' => 'info'],
        ['label' => 'ยอดวอลเลต', 'value' => '฿'.number_format($walletBalance, 2), 'icon' => 'fa-wallet', 'tone' => 'info', 'note' => 'วงเงินรับงาน COD ฿'.number_format((float) ($riderData['cod_credit_available'] ?? 0), 2)],
        ['label' => 'คะแนนเฉลี่ย', 'value' => number_format((float) $rider->rating, 2), 'icon' => 'fa-star', 'note' => number_format((int) $rider->rating_count).' รีวิว'],
    ]" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 min-w-0 space-y-4 md:space-y-5">

        {{-- ===== โปรไฟล์ ===== --}}
        <div class="tr-card tp-card !p-5">
            <div class="flex items-center gap-3.5 mb-3.5">
                @if ($rider->profile_image)
                    <button class="cursor-zoom-in border-0 p-0 bg-transparent" type="button" 
                            @click="$dispatch('w1-doc', @js(['items' => $viewerItems, 'index' => max(0, count($viewerItems) - 1)]))">
                        <img class="w-16 h-16 rounded-full object-cover" src="{{ route('admin.riders.document', [$rider, 'profile']) }}" alt="">
                    </button>
                @else
                    <span class="grid shrink-0 place-items-center border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-16 h-16 rounded-full text-2xl font-bold">{{ mb_substr($rider->full_name ?: 'R', 0, 1) }}</span>
                @endif
                <div class="min-w-0">
                    <div class="font-bold text-base">{{ $rider->full_name }}</div>
                    <div class="text-sm"><a href="tel:{{ $rider->phone }}" class="tr-link">{{ $rider->phone }}</a></div>
                    <div class="text-xs text-tr-muted overflow-hidden text-ellipsis">{{ $rider->user?->email ?? '-' }} · ผู้ใช้ #{{ $rider->user_id }}</div>
                </div>
            </div>
            <div class="h-px bg-tr-line mt-1 mb-3"></div>
            <div class="grid grid-cols-[minmax(110px,auto)_1fr] gap-x-4 gap-y-2 text-sm">
                @foreach ($infoRows as [$infoLabel, $infoValue])
                    <span class="text-tr-muted">{{ $infoLabel }}</span>
                    <span class="font-semibold break-words">{{ $infoValue }}</span>
                @endforeach
            </div>
        </div>

        {{-- ===== เอกสาร (ตัวดูในหน้า) ===== --}}
        <div class="tr-card p-5">
            <div class="flex items-center justify-between gap-2 mb-3">
                <div class="text-base font-semibold"><i class="fas fa-id-card"></i> เอกสารและรูปรถ</div>
                @if ($missingDocuments === [])
                    @include('admin.riders.partials.pill', ['pillTone' => 'ok', 'pillText' => 'ครบ', 'pillIcon' => 'fa-circle-check', 'pillTitle' => null])
                @else
                    @include('admin.riders.partials.pill', ['pillTone' => 'bad', 'pillText' => 'ขาด '.count($missingDocuments), 'pillIcon' => 'fa-triangle-exclamation', 'pillTitle' => $missingDocumentLabels])
                @endif
            </div>
            <div class="text-sm mb-3">
                <i class="fas fa-address-card text-tr-muted"></i> บัตรประชาชนและรูปถ่ายคู่กับบัตรใช้ของ KYC:
                @if ($kycVerification)
                    <a href="{{ route('admin.kyc.show', $kycVerification) }}" class="tr-link">{{ ! empty($kyc['verified']) ? 'ผ่านแล้ว' : 'ยังไม่ผ่าน' }} · เปิดดู KYC #{{ $kycVerification->id }}</a>
                @else
                    {{ ! empty($kyc['verified']) ? 'ผ่านแล้ว (ไม่มีไฟล์คำขอ)' : 'ยังไม่ส่ง KYC' }}
                @endif
            </div>
            <div class="grid grid-cols-2 gap-2.5">
                @foreach ($documents as $doc)
                    @if ($doc['url'])
                        @php
                            $docIndex = collect($viewerItems)->search(fn ($d) => $d['url'] === $doc['url']);
                            $docIndex = $docIndex === false ? 0 : (int) $docIndex;
                        @endphp
                        <button class="cursor-zoom-in border-0 p-0 text-left bg-transparent text-tr-ink" type="button"
                                
                                @click="$dispatch('w1-doc', @js(['items' => $viewerItems, 'index' => $docIndex]))">
                            <span class="border border-tr-border bg-tr-sunken aspect-[4/3] block rounded-xl overflow-hidden">
                                <img class="w-full h-full object-cover block" src="{{ $doc['url'] }}" alt="{{ $doc['label'] }}" loading="lazy">
                            </span>
                            <span class="flex items-center gap-1.5 text-xs font-semibold mt-1.5">
                                <i class="fas fa-magnifying-glass-plus text-tr-muted"></i> {{ $doc['label'] }}
                            </span>
                            @if ($doc['expires_at'])
                                <span class="block text-xs {{ $doc['uploaded'] ? 'text-tr-muted' : 'text-tr-danger' }}">หมดอายุ {{ $doc['expires_at'] }}</span>
                            @endif
                        </button>
                    @else
                        <div>
                            <div class="rounded-xl border border-dashed border-tr-border aspect-[4/3] flex flex-col items-center justify-center gap-1.5 text-xs text-center p-2 {{ $doc['required'] ? 'text-tr-danger' : 'text-tr-muted' }}">
                                <i class="fas {{ $doc['required'] ? 'fa-file-circle-exclamation' : 'fa-file' }} text-xl"></i>
                                {{ $doc['required'] ? 'ยังไม่อัปโหลด (บังคับ)' : 'ไม่มีไฟล์ (ไม่บังคับ)' }}
                            </div>
                            <div class="text-xs font-semibold mt-1.5">{{ $doc['label'] }}</div>
                        </div>
                    @endif
                @endforeach
            </div>
            <p class="text-xs text-tr-muted mt-3"><i class="fas fa-lock"></i> ไฟล์เก็บแบบส่วนตัว เปิดได้เฉพาะแอดมินที่ล็อกอิน และทุกครั้งที่เปิดจะถูกบันทึกไว้</p>
        </div>

        @include('admin.riders.partials.vehicle-violations')

        @include('admin.riders.partials.recent-jobs')
    </div>

        {{-- ===== งานปัจจุบัน + ตำแหน่ง ===== --}}
        <div class="min-w-0 space-y-4 md:space-y-5">
            @if ($activeJob)
                <div class="tr-card border-l-4 border-l-tr-info p-4">
                    <div class="flex justify-between gap-2 items-center">
                        <div class="text-base font-semibold"><i class="fas fa-truck-fast"></i> งานที่กำลังทำ</div>
                        @include('admin.riders.partials.status', ['statusKind' => 'job', 'statusValue' => $activeJob->status, 'statusLabel' => null])
                    </div>
                    <div class="tr-num font-bold mt-2">#{{ $activeJob->job_number }}</div>
                    <div class="text-xs text-tr-muted mt-1"><i class="fas fa-store"></i> {{ $activeJob->pickup_address ?: '-' }}</div>
                    <div class="text-xs text-tr-muted"><i class="fas fa-flag-checkered"></i> {{ $activeJob->delivery_address ?: '-' }}</div>
                    <a href="{{ route('admin.rider-jobs.show', $activeJob) }}" class="tr-btn tr-btn-block mt-3"><i class="fas fa-eye" aria-hidden="true"></i> ดูงานนี้</a>
                </div>
            @endif

            <div class="tr-card p-4">
                <div class="flex justify-between gap-2 items-center mb-2.5">
                    <div class="text-base font-semibold"><i class="fas fa-location-dot"></i> ตำแหน่งล่าสุด</div>
                    @if ($lastLocation)
                        @include('admin.riders.partials.pill', ['pillTone' => $lastLocation['is_stale'] ? 'warn' : 'ok', 'pillText' => $lastLocation['is_stale'] ? 'สัญญาณเงียบ' : 'สด', 'pillIcon' => $lastLocation['is_stale'] ? 'fa-signal' : 'fa-satellite-dish', 'pillTitle' => null])
                    @endif
                </div>
                @if ($lastLocation)
                    <div class="border border-tr-border bg-tr-sunken h-[220px] rounded-xl overflow-hidden" id="w1-rider-mini-map"></div>
                    <div class="text-xs text-tr-muted mt-2">
                        อัปเดต {{ $lastLocation['updated_ago'] ?? '-' }} ·
                        <span class="tr-num">{{ number_format($lastLocation['latitude'], 5) }}, {{ number_format($lastLocation['longitude'], 5) }}</span>
                    </div>
                    <div class="flex gap-2 mt-2.5 flex-wrap">
                        <a href="{{ route('admin.riders.locations', $rider) }}" class="tr-btn tr-btn-sm flex-1"><i class="fas fa-route"></i> เส้นทาง 24 ชม.</a>
                        <a href="{{ route('admin.riders.playback', $rider) }}" class="tr-btn tr-btn-sm flex-1"><i class="fas fa-circle-play"></i> เล่นย้อนหลัง</a>
                    </div>
                @else
                    <div class="text-center text-tr-muted py-6 px-2 text-sm">
                        <i class="fas fa-location-crosshairs text-2xl opacity-50 block mb-2"></i>
                        ยังไม่เคยส่งตำแหน่ง GPS
                    </div>
                @endif
            </div>

            <div class="tr-card p-4">
                <div class="text-base font-semibold mb-2.5"><i class="fas fa-shield-halved"></i> สิทธิ์ / มัดจำ / KYC</div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach (['gps' => 'GPS', 'camera' => 'กล้อง', 'notification' => 'แจ้งเตือน', 'location_consent' => 'แชร์ตำแหน่งให้ลูกค้า'] as $permKey => $permLabel)
                        @include('admin.riders.partials.pill', ['pillTone' => ! empty($permissions[$permKey]) ? 'ok' : 'mute', 'pillText' => $permLabel, 'pillIcon' => ! empty($permissions[$permKey]) ? 'fa-check' : 'fa-xmark', 'pillTitle' => null])
                    @endforeach
                </div>
                <div class="h-px bg-tr-line my-3 mx-0"></div>
                <div class="gap-x-3 gap-y-1.5 grid grid-cols-[auto_1fr] text-sm">
                    <span class="text-tr-muted">เงินประกัน</span>
                    <span>
                        @if (! empty($deposit['required']) || ! empty($deposit['installment']['enabled']) || ($deposit['amount'] ?? 0) > 0)
                            {{-- ครบแล้ว = สีเขียว --}}
                            <span @class(['text-tr-success font-semibold' => ! empty($deposit['complete'])])>{{ $rider->deposit_status_text }}</span>
                            @if (($deposit['target'] ?? 0) > 0)
                                {{-- ผ่อนจากค่าวิ่ง: สะสมแล้ว / ยอดทั้งหมด --}}
                                · ฿{{ number_format((float) ($deposit['amount'] ?? 0), 2) }} / ฿{{ number_format((float) $deposit['target'], 2) }}
                                @if (($deposit['remaining'] ?? 0) > 0) (ขาดอีก ฿{{ number_format((float) $deposit['remaining'], 2) }}) @endif
                                @if (! empty($deposit['per_bill'])) · หักบิลละ ฿{{ number_format((float) $deposit['per_bill'], 2) }} @endif
                                @if (($deposit['order_cap'] ?? null) !== null) · รับบิลได้ไม่เกิน ฿{{ number_format((float) $deposit['order_cap'], 2) }} @endif
                            @elseif (($deposit['amount'] ?? 0) > 0)
                                · ฿{{ number_format((float) $deposit['amount'], 2) }}
                            @endif
                        @else
                            ไม่บังคับ (ปิดอยู่ในตั้งค่า)
                        @endif
                    </span>
                    <span class="text-tr-muted">KYC</span>
                    <span>{{ ! empty($kyc['verified']) ? 'ยืนยันตัวตนแล้ว' : 'ยังไม่ยืนยัน (ถอนรายได้ไม่ได้)' }}</span>
                </div>

                {{-- ===== 🛡️ เงินประกัน: บันทึกเงินก้อนที่รับนอกระบบ / คืนเงินประกันตอนเลิก (2026-12-19) ===== --}}
                <div class="h-px bg-tr-line my-3 mx-0"></div>
                <div class="flex flex-col gap-2.5 text-sm" x-data="{ open: '' }">
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" class="tr-btn tr-btn-sm" @click="open = open === 'record' ? '' : 'record'">
                            <i class="fas fa-hand-holding-dollar"></i> บันทึกเงินประกันที่รับ
                        </button>
                        @if ($depositCollected > 0 && $rider->deposit_status !== 'refunded')
                            <button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline" @click="open = open === 'refund' ? '' : 'refund'">
                                <i class="fas fa-rotate-left"></i> คืนเงินประกัน
                            </button>
                        @endif
                    </div>

                    <form class="flex flex-col gap-2" x-show="open === 'record'" x-cloak method="POST" action="{{ route('admin.riders.deposit.record', $rider) }}"
                          data-confirm="บันทึกว่ารับเงินประกันจากไรเดอร์คนนี้แล้ว?&#10;ระบบไม่ขยับเงินในกระเป๋า แค่บวกยอดเงินประกันสะสม"
                         >
                        @csrf
                        <div class="text-tr-muted">ใช้เมื่อไรเดอร์จ่ายเงินประกันเป็นก้อนนอกระบบ (เงินสด/โอน) · ระบบบวกยอดสะสม ครบยอดรวมแล้วจะขึ้นสีเขียว
                            @if ($rider->deposit_status === 'refunded') · ไรเดอร์คนนี้เคยคืนเงินประกันแล้ว ยอดจะเริ่มนับใหม่ @endif
                        </div>
                        <label>ยอดที่รับ (บาท)
                            <input type="number" name="amount" min="1" step="0.01" required class="tr-input w-full">
                        </label>
                        <label>ช่องทาง
                            <select name="method" required class="tr-select w-full">
                                <option value="transfer">โอนเงิน</option>
                                <option value="cash">เงินสด</option>
                            </select>
                        </label>
                        <label>เลขอ้างอิง / สลิป (ถ้ามี)
                            <input type="text" name="reference" maxlength="100" class="tr-input w-full">
                        </label>
                        <label>หมายเหตุ (ถ้ามี)
                            <input type="text" name="note" maxlength="500" class="tr-input w-full">
                        </label>
                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-check"></i> บันทึก</button>
                    </form>

                    @if ($depositCollected > 0 && $rider->deposit_status !== 'refunded')
                        <form class="flex flex-col gap-2" x-show="open === 'refund'" x-cloak method="POST" action="{{ route('admin.riders.deposit.refund', $rider) }}"
                              data-confirm="คืนเงินประกันให้ไรเดอร์คนนี้?&#10;ทำแล้วย้อนกลับไม่ได้ ไรเดอร์จะหยุดถูกหักงวด และถ้าเปิดบังคับเงินประกันอยู่ จะรับงานไม่ได้จนกว่าจะวางใหม่" data-confirm-tone="danger"
                             >
                            @csrf
                            <div class="text-tr-muted">
                                กติกา: คืนเฉพาะไรเดอร์ที่สะสมเงินประกันครบยอดแล้ว · ไรเดอร์วางไว้ ฿{{ number_format($depositCollected, 2) }}
                                @if ($codOwed > 0) · <span class="text-tr-danger">ยังต้องนำส่งเงินเก็บปลายทาง ฿{{ number_format($codOwed, 2) }}</span> @endif
                            </div>
                            @if ($depositRefundBlock)
                                <div class="text-tr-danger">{{ $depositRefundBlock['message'] }}</div>
                            @else
                                <label>ยอดที่คืน (บาท) · ไม่เกิน ฿{{ number_format($depositCollected, 2) }}
                                    <input type="number" name="amount" min="0.01" max="{{ $depositCollected }}" step="0.01" required class="tr-input w-full">
                                </label>
                                <label>คืนทาง
                                    <select name="method" required class="tr-select w-full">
                                        <option value="wallet">เข้ากระเป๋าในระบบ (ไรเดอร์ถอนเอง)</option>
                                        <option value="transfer">โอนให้แล้วนอกระบบ (บันทึกอย่างเดียว)</option>
                                        <option value="cash">จ่ายเงินสดแล้ว (บันทึกอย่างเดียว)</option>
                                    </select>
                                </label>
                                <label>เลขอ้างอิง / สลิป (ถ้ามี)
                                    <input type="text" name="reference" maxlength="100" class="tr-input w-full">
                                </label>
                                <label>เหตุผล (ต้องใส่ถ้าคืนไม่เต็มยอด)
                                    <input type="text" name="note" maxlength="500" class="tr-input w-full">
                                </label>
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-rotate-left"></i> ยืนยันคืนเงินประกัน</button>
                            @endif
                        </form>
                    @endif

                    @if ($depositRecords->isNotEmpty())
                        <div>
                            <div class="text-tr-muted mb-1">ประวัติที่แอดมินบันทึก</div>
                            @foreach ($depositRecords as $record)
                                <div class="flex justify-between gap-2 py-1 px-0 border-b border-tr-line">
                                    <span>
                                        {{ $record->type_text }} ฿{{ number_format((float) $record->amount, 2) }} · {{ $record->method_text }}
                                        @if ((float) $record->withheld > 0) · ไม่คืน ฿{{ number_format((float) $record->withheld, 2) }} @endif
                                        @if ($record->reference) · อ้างอิง {{ $record->reference }} @endif
                                        @if ($record->note) <div class="text-tr-muted">{{ $record->note }}</div> @endif
                                    </span>
                                    <span class="text-tr-muted whitespace-nowrap">
                                        {{ $record->created_at?->thaidate('j M y H:i') }}
                                        @if ($record->creator) · {{ $record->creator->name }} @endif
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            @if (count($services) > 0)
                <div class="tr-card p-4">
                    <div class="text-base font-semibold mb-2.5"><i class="fas fa-screwdriver-wrench"></i> บริการที่รับ</div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($services as $service)
                            <span class="tr-pill">{{ $service->name }}</span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

</div>
@endsection

@if ($lastLocation)
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const el = document.getElementById('w1-rider-mini-map');
            if (!el || !window.W1Map) return;
            const point = @js([$lastLocation['latitude'], $lastLocation['longitude']]);
            const map = W1Map.create(el, { center: point, zoom: 15, scrollWheelZoom: false });
            L.marker(point, { icon: W1Map.pin(@js($lastLocation['is_stale'] ? 'warn' : 'ok'), 'fa-motorcycle', { symbol: @js($rider->vehicle_symbol), pulse: @js(! $lastLocation['is_stale']) }) })
                .addTo(map)
                .bindPopup(W1Map.esc(@js($rider->full_name)) + '<br>' + W1Map.esc(@js('อัปเดต '.($lastLocation['updated_ago'] ?? '-'))));
        });
    </script>
    @endpush
@endif
