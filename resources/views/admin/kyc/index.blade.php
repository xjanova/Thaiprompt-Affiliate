@extends('layouts.admin-royal')

@section('title', 'จัดการการยืนยันตัวตน (KYC)')

@php
    // สถานะคำขอ → [โทนป้าย, ไอคอน, ข้อความ]
    $statusMap = [
        'pending' => ['warning', 'fa-clock', 'รอตรวจสอบ'],
        'approved' => ['success', 'fa-circle-check', 'อนุมัติแล้ว'],
        'rejected' => ['danger', 'fa-circle-xmark', 'ปฏิเสธ'],
        'retake' => ['info', 'fa-camera', 'ให้ถ่ายใหม่'],
        'superseded' => ['neutral', 'fa-circle-check', 'ยืนยันด้วย eKYC แล้ว'],
    ];
    $aiOnly = request('ai') === 'review';
    $tab = fn (string $label, string $icon, string $key, int $count, bool $hot = false) => [
        'label' => $label, 'icon' => $icon, 'count' => $count, 'hot' => $hot,
        'active' => ! $aiOnly && $status === $key,
        'href' => route('admin.kyc.index', $key === 'pending' ? [] : ['status' => $key]),
    ];
    $tabs = [
        $tab('รอตรวจสอบ', 'fa-clock', 'pending', $stats['pending'], true),
        ['label' => 'AI ส่งตรวจ', 'icon' => 'fa-robot', 'count' => $stats['ai_review'], 'active' => $aiOnly, 'href' => route('admin.kyc.index', ['ai' => 'review'])],
        $tab('อนุมัติแล้ว', 'fa-circle-check', 'approved', $stats['approved']),
        $tab('ปฏิเสธ', 'fa-circle-xmark', 'rejected', $stats['rejected']),
        $tab('ให้ถ่ายใหม่', 'fa-camera', 'retake', $stats['retake']),
        $tab('ทั้งหมด', 'fa-list', 'all', $stats['total']),
    ];
@endphp

@section('content')
<x-royal.page-header title="การยืนยันตัวตน (KYC)" icon="fa-id-card" sub="ตรวจสอบเอกสารและอนุมัติการยืนยันตัวตนของสมาชิก" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รอตรวจสอบ', 'value' => number_format($stats['pending']), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'AI ส่งตรวจ', 'value' => number_format($stats['ai_review']), 'unit' => 'รายการ', 'icon' => 'fa-robot', 'href' => route('admin.kyc.index', ['ai' => 'review'])],
        ['label' => 'AI อนุมัติเองวันนี้', 'value' => number_format($stats['ai_approved_today']), 'unit' => 'ราย', 'icon' => 'fa-wand-magic-sparkles'],
        ['label' => 'อนุมัติแล้วทั้งหมด', 'value' => number_format($stats['approved']), 'unit' => 'ราย', 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ]" />

    @include('admin.kyc._ekyc-switch')

    @if($kycVerifications->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอยืนยันตัวตน" :items="$tabs" />
            @include('admin.kyc._filters')
            <x-royal.empty title="ไม่พบข้อมูลการยืนยันตัวตน" icon="fa-id-card" />
        </section>
        {{ $kycVerifications->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$kycVerifications->pluck('id')" title="สรุปคำขอ" icon="fa-id-card">
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอยืนยันตัวตน" :items="$tabs" />
            @include('admin.kyc._filters')
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th>เอกสาร</th><th>สถานะ</th><th>วันที่ส่ง</th></tr></thead>
                    <tbody>
                        @foreach($kycVerifications as $kyc)
                            @php
                                [$tone, $icon, $label] = $statusMap[$kyc->status] ?? ['neutral', 'fa-circle', $kyc->status];
                            @endphp
                            <tr data-row="{{ $kyc->id }}">
                                <td data-label="ผู้ใช้"><span><button type="button" class="tr-rowlink" data-open="{{ $kyc->id }}">{{ $kyc->user?->name ?: 'ไม่ระบุชื่อ' }}</button><span class="sub break-all">{{ $kyc->user?->email ?: '-' }}</span></span></td>
                                {{-- เอกสาร — เตือนตั้งแต่หน้ารายการว่าไฟล์เปิดไม่ขึ้น --}}
                                <td data-label="เอกสาร">
                                    @if($kyc->isEkyc())
                                        @php
                                            $ekycDecision = ['approved' => 'AI อนุมัติ', 'review' => 'AI ส่งตรวจ', 'retake' => 'AI ให้ถ่ายใหม่'][$kyc->ai_decision] ?? 'AI';
                                        @endphp
                                        <span class="tr-pill is-info" title="ใบหน้าตรงกับบัตร (cosine)"><i class="fas fa-robot" aria-hidden="true"></i>{{ $ekycDecision }} · cos {{ $kyc->ai_face_match !== null ? number_format($kyc->ai_face_match, 2) : '-' }}</span>
                                    @else
                                        @php
                                            $hasIdCard = $kyc->hasIdCardImage();
                                            $hasSelfie = $kyc->hasSelfieImage();
                                        @endphp
                                        @if($hasIdCard && $hasSelfie)
                                            <span class="tr-pill is-success"><i class="fas fa-images" aria-hidden="true"></i>ครบ 2 รูป</span>
                                        @elseif($hasIdCard || $hasSelfie)
                                            <span class="tr-pill is-warning" title="มีรูปเดียว อีกรูปไม่พบไฟล์"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i>มี 1 รูป</span>
                                        @else
                                            <span class="tr-pill is-danger" title="ไม่พบไฟล์รูปภาพบนเซิร์ฟเวอร์"><i class="fas fa-image" aria-hidden="true"></i>ไม่พบไฟล์</span>
                                        @endif
                                    @endif
                                </td>
                                <td data-label="สถานะ"><x-royal.status :tone="$tone" :icon="$icon" :label="$label" /></td>
                                <td data-label="วันที่ส่ง" class="whitespace-nowrap">
                                    @if($kyc->submitted_at)<span>{{ $kyc->submitted_at->format('d/m/Y') }}<span class="sub">{{ $kyc->submitted_at->format('H:i') }} น.</span></span>@else - @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $kycVerifications->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($kycVerifications as $kyc)
                @php
                    [$tone, $icon, $label] = $statusMap[$kyc->status] ?? ['neutral', 'fa-circle', $kyc->status];
                    $isLicense = ($kyc->extracted_data['document_type'] ?? null) === 'driver_license';
                    $ocrName = trim(($kyc->extracted_data['thai_first_name'] ?? '').' '.($kyc->extracted_data['thai_last_name'] ?? ''));
                    $reasons = $kyc->isEkyc() ? \App\Services\Ekyc\EkycService::reasonTexts((array) ($kyc->ai_reasons ?? [])) : [];
                    $docUrls = $kyc->isEkyc() ? [] : array_filter([
                        $kyc->hasIdCardImage() ? $kyc->idCardImageUrl('admin') : null,
                        $kyc->hasSelfieImage() ? $kyc->selfieImageUrl('admin') : null,
                    ]);
                @endphp
                <div data-detail="{{ $kyc->id }}" hidden x-data="{ showDocs: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">#{{ $kyc->id }}</b>
                            <x-royal.status :tone="$tone" :icon="$icon" :label="$label" />
                        </div>

                        <dl class="tr-dl">
                            <div><dt>ผู้ใช้</dt><dd>{{ $kyc->user?->name ?: 'ไม่ระบุชื่อ' }}<span class="block tr-hint">{{ $kyc->user?->email ?: '-' }}</span></dd></div>
                            <div><dt>วิธียืนยัน</dt><dd>{{ $kyc->isEkyc() ? 'AI eKYC (บัตร + ใบหน้า)' : 'แบบเดิม (อัปโหลดรูป)' }}</dd></div>
                            @if($kyc->isEkyc())
                                <div><dt>ชื่อตามบัตร</dt><dd>{{ $kyc->name_th ?: '-' }}</dd></div>
                                <div><dt>ใบหน้าตรงกับบัตร</dt><dd class="tr-num">{{ $kyc->ai_face_match !== null ? number_format($kyc->ai_face_match, 2) : '-' }}</dd></div>
                            @else
                                <div><dt>เอกสาร</dt><dd>{{ $isLicense ? 'ใบขับขี่' : 'บัตรประชาชน' }}</dd></div>
                                <div><dt>ชื่อที่อ่านจากบัตร</dt><dd>{{ $ocrName !== '' ? $ocrName : '-' }}</dd></div>
                            @endif
                            <div><dt>วันที่ส่ง</dt><dd>{{ $kyc->submitted_at?->format('d/m/Y H:i') ?? '-' }}</dd></div>
                            @if($kyc->reviewer)<div><dt>ผู้ตรวจสอบ</dt><dd>{{ $kyc->reviewer->name }}</dd></div>@endif
                        </dl>

                        @if($reasons && $kyc->status === 'pending')
                            <x-royal.alert tone="warning" title="AI ส่งให้ตรวจเพราะ">{{ implode(' · ', $reasons) }}</x-royal.alert>
                        @endif
                        @if($kyc->status === 'rejected' && $kyc->rejection_reason)
                            <x-royal.alert tone="danger" title="เหตุผลในการปฏิเสธ">{{ $kyc->rejection_reason }}</x-royal.alert>
                        @endif

                        {{-- รูปเอกสารเป็นข้อมูลอ่อนไหว: โหลดเมื่อแอดมินกดดูเท่านั้น (การเปิดดูถูกบันทึกทุกครั้ง) --}}
                        @if($docUrls)
                            @can('viewImages', $kyc)
                                <button type="button" class="tr-btn tr-btn-block" x-show="! showDocs" @click="showDocs = true"><i class="fas fa-eye" aria-hidden="true"></i> แสดงรูปเอกสาร (บันทึกการเปิดดู)</button>
                                <template x-if="showDocs && open === '{{ $kyc->id }}'">
                                    <div class="space-y-2">
                                        @foreach($docUrls as $url)
                                            <button type="button" class="block w-full min-h-[120px] rounded-lg overflow-hidden border border-tr-border bg-tr-sunken cursor-zoom-in" @click="$dispatch('desk-zoom', @js($url))" aria-label="ขยายรูปเอกสาร">
                                                <img src="{{ $url }}" alt="รูปเอกสาร" class="w-full object-contain" style="max-height:260px;">
                                            </button>
                                        @endforeach
                                    </div>
                                </template>
                            @endcan
                        @endif
                    </div>
                    <div class="tr-desk-f">
                        <a href="{{ route('admin.kyc.show', $kyc) }}" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> {{ $kyc->status === 'pending' ? 'เปิดหน้าตรวจเต็ม' : 'ดูรายละเอียด' }}</a>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @include('admin.partials.desk-zoom')
    @endif
</div>
@endsection
