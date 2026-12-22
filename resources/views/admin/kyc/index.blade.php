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
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="การยืนยันตัวตน (KYC)" icon="fa-id-card" sub="ตรวจสอบเอกสารและอนุมัติการยืนยันตัวตนของสมาชิก">
        @if(($stats['ai_review'] ?? 0) > 0)
            <a href="{{ route('admin.kyc.index', ['ai' => 'review']) }}" class="tr-btn tr-btn-primary"><i class="fas fa-robot"></i> AI ส่งตรวจ {{ number_format($stats['ai_review']) }} รายการ</a>
        @endif
        @if($stats['pending'] > 0)
            <a href="{{ route('admin.kyc.index', ['status' => 'pending']) }}" class="tr-btn"><i class="fas fa-clock"></i> รอตรวจสอบ {{ number_format($stats['pending']) }} รายการ</a>
        @endif
    </x-royal.page-header>

    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3 md:gap-4">
        <x-royal.kpi label="ทั้งหมด" :value="number_format($stats['total'])" icon="fa-layer-group" />
        <x-royal.kpi label="รอตรวจสอบ" :value="number_format($stats['pending'])" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="อนุมัติแล้ว" :value="number_format($stats['approved'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="AI ส่งตรวจ" :value="number_format($stats['ai_review'] ?? 0)" icon="fa-robot" tone="info"
            :note="'AI อนุมัติเองวันนี้ ' . number_format($stats['ai_approved_today'] ?? 0)" :href="route('admin.kyc.index', ['ai' => 'review'])" />
        <x-royal.kpi label="ปฏิเสธ" :value="number_format($stats['rejected'])" icon="fa-circle-xmark" tone="danger" />
    </div>

    <div class="tr-card overflow-hidden">
        <form method="GET" action="{{ route('admin.kyc.index') }}" class="tr-filter md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_180px_170px_210px_110px_auto]">
            <div>
                <label for="f-search" class="tr-label">ค้นหา (ชื่อ / อีเมล)</label>
                <input type="search" id="f-search" name="search" value="{{ request('search') }}" placeholder="ชื่อ หรือ อีเมลสมาชิก" class="tr-input">
            </div>
            <div>
                <label for="f-status" class="tr-label">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="pending" @selected(request('status') === 'pending')>รอตรวจสอบ</option>
                    <option value="approved" @selected(request('status') === 'approved')>อนุมัติแล้ว</option>
                    <option value="rejected" @selected(request('status') === 'rejected')>ปฏิเสธ</option>
                    <option value="retake" @selected(request('status') === 'retake')>ให้ถ่ายใหม่ (eKYC)</option>
                </select>
            </div>
            <div>
                <label for="f-ai" class="tr-label">ช่องทาง</label>
                <select id="f-ai" name="ai" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="review" @selected(request('ai') === 'review')>AI ส่งตรวจ</option>
                </select>
            </div>
            <div>
                <label for="f-method" class="tr-label">วิธียืนยัน</label>
                <select id="f-method" name="method" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="ekyc" @selected(request('method') === 'ekyc')>AI eKYC (บัตร + ใบหน้า)</option>
                    <option value="manual" @selected(request('method') === 'manual')>แบบเดิม (อัปโหลดรูป)</option>
                </select>
            </div>
            <div>
                <label for="f-per" class="tr-label">ต่อหน้า</label>
                <select id="f-per" name="per_page" class="tr-select">
                    @foreach([15, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" @selected(request('per_page') == $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass"></i> กรอง</button>
                <a href="{{ route('admin.kyc.index') }}" class="tr-btn" title="ล้างตัวกรอง" aria-label="ล้างตัวกรอง"><i class="fas fa-rotate-left"></i></a>
            </div>
        </form>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>ผู้ใช้</th><th>วันที่ส่ง</th><th>เอกสาร</th><th>สถานะ</th><th>ผู้ตรวจสอบ</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($kycVerifications as $kyc)
                        @php
                            $isEkycRow = $kyc->isEkyc();
                            $hasIdCard = $isEkycRow ? false : $kyc->hasIdCardImage();
                            $hasSelfie = $isEkycRow ? false : $kyc->hasSelfieImage();
                            [$tone, $icon, $label] = $statusMap[$kyc->status] ?? ['neutral', 'fa-circle', $kyc->status];
                        @endphp
                        <tr>
                            <td data-label="ผู้ใช้">
                                <span class="font-semibold">{{ $kyc->user?->name ?: 'ไม่ระบุชื่อ' }}</span>
                                <span class="sub break-all">{{ $kyc->user?->email ?: '-' }}</span>
                            </td>
                            <td data-label="วันที่ส่ง" class="tr-num">
                                {{ $kyc->submitted_at?->format('d/m/Y') ?? '-' }}
                                @if($kyc->submitted_at)<span class="sub">{{ $kyc->submitted_at->format('H:i') }}</span>@endif
                            </td>
                            {{-- เอกสาร — เตือนตั้งแต่หน้ารายการว่าไฟล์เปิดไม่ขึ้น --}}
                            <td data-label="เอกสาร">
                                @if($isEkycRow)
                                    @php
                                        $ekycCos = $kyc->ai_face_match !== null ? number_format($kyc->ai_face_match, 2) : '-';
                                        $ekycDecision = ['approved' => 'AI อนุมัติ', 'review' => 'AI ส่งตรวจ', 'retake' => 'AI ให้ถ่ายใหม่'][$kyc->ai_decision] ?? 'AI';
                                    @endphp
                                    <span class="tr-pill is-info" title="ใบหน้าตรงกับบัตร (cosine)"><i class="fas fa-robot"></i>{{ $ekycDecision }} · cos {{ $ekycCos }}</span>
                                @elseif($hasIdCard && $hasSelfie)
                                    <span class="tr-pill is-success"><i class="fas fa-images"></i>ครบ 2 รูป</span>
                                @elseif($hasIdCard || $hasSelfie)
                                    <span class="tr-pill is-warning" title="มีรูปเดียว อีกรูปไม่พบไฟล์"><i class="fas fa-triangle-exclamation"></i>มี 1 รูป</span>
                                @else
                                    <span class="tr-pill is-danger" title="ไม่พบไฟล์รูปภาพบนเซิร์ฟเวอร์"><i class="fas fa-image"></i>ไม่พบไฟล์</span>
                                @endif
                            </td>
                            <td data-label="สถานะ"><x-royal.status :tone="$tone" :icon="$icon" :label="$label" /></td>
                            <td data-label="ผู้ตรวจสอบ" class="text-tr-muted">{{ $kyc->reviewer->name ?? '-' }}</td>
                            <td class="act"><a href="{{ route('admin.kyc.show', $kyc) }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-eye"></i> ดูรายละเอียด</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty title="ไม่พบข้อมูลการยืนยันตัวตน" icon="fa-id-card" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($kycVerifications->hasPages())
            <div class="p-4 flex justify-center">{{ $kycVerifications->appends(request()->query())->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
