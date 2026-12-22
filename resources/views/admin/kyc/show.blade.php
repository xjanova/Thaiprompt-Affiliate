@extends('layouts.admin-royal')

@section('title', 'ตรวจสอบการยืนยันตัวตน')

@php
    $kycUser = $kycVerification->user;
    $statusMap = [
        'pending' => ['warning', 'fa-clock', 'รอตรวจสอบ'],
        'approved' => ['success', 'fa-circle-check', 'อนุมัติแล้ว'],
        'rejected' => ['danger', 'fa-circle-xmark', 'ปฏิเสธ'],
        'retake' => ['info', 'fa-camera', 'ให้ถ่ายใหม่'],
        'superseded' => ['neutral', 'fa-circle-check', 'ยืนยันด้วย eKYC แล้ว'],
    ];
    [$tone, $icon, $label] = $statusMap[$kycVerification->status] ?? ['neutral', 'fa-circle', $kycVerification->status];
    $isLicense = ($kycVerification->extracted_data['document_type'] ?? null) === 'driver_license';
    $docName = $isLicense ? 'ใบขับขี่' : 'บัตรประชาชน';
    $images = [
        ['รูป' . $docName, 'fa-id-card', $kycVerification->idCardImageUrl('admin'), $kycVerification->id_card_image, 'ID Document'],
        ['รูปถ่ายตัวเองพร้อม' . $docName, 'fa-circle-user', $kycVerification->selfieImageUrl('admin'), $kycVerification->selfie_image, 'Selfie with ID Card'],
    ];
@endphp

@section('content')
<div class="space-y-5" x-data="{ reject: @js($errors->has('rejection_reason')), zoom: null }" @keydown.escape.window="reject = false; zoom = null">

    <x-royal.page-header title="ตรวจสอบการยืนยันตัวตน" icon="fa-id-card" sub="ตรวจสอบเอกสารแล้วอนุมัติหรือปฏิเสธการยืนยันตัวตน" :back="route('admin.kyc.index')">
        <x-royal.status :tone="$tone" :icon="$icon" :label="$label" />
    </x-royal.page-header>

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <div class="xl:col-span-2 space-y-4 min-w-0">

            {{-- เอกสารที่ส่ง --}}
            <x-royal.card title="เอกสารที่ส่ง" icon="fa-images">
                <div class="grid md:grid-cols-2 gap-4">
                    @foreach($images as [$title, $ic, $url, $path, $alt])
                        <div>
                            <div class="font-semibold mb-2"><i class="fas {{ $ic }} text-tr-gold-ink mr-1"></i> {{ $title }}</div>
                            @if($url)
                                <button type="button" class="block w-full rounded-lg overflow-hidden border border-tr-border bg-tr-sunken cursor-zoom-in" @click="zoom = @js($url)">
                                    <span class="flex items-center justify-center" style="aspect-ratio:4/3;">
                                        <img src="{{ $url }}" alt="{{ $alt }}" class="max-w-full max-h-full object-contain">
                                    </span>
                                </button>
                                <p class="tr-help text-center"><i class="fas fa-magnifying-glass-plus"></i> คลิกเพื่อขยายดูภาพเต็ม</p>
                            @else
                                {{-- ไม่มีไฟล์จริงบนดิสก์ — บอกสาเหตุให้ชัด แทนไอคอนรูปแตกที่ไม่บอกอะไรเลย --}}
                                <x-kyc-missing-image :path="$path" />
                            @endif
                        </div>
                    @endforeach
                </div>
                <p class="tr-help mt-4"><i class="fas fa-circle-info"></i> <strong>รูปแบบไฟล์:</strong> รูปภาพถูกบันทึกในรูปแบบ WebP เพื่อประหยัดพื้นที่จัดเก็บและรักษาคุณภาพ</p>
            </x-royal.card>

            {{-- ผลตรวจอัตโนมัติชั้นที่ 1 (KycAutoCheckService) --}}
            @if(!empty($autoChecks))
                <x-royal.card title="ผลตรวจอัตโนมัติ" icon="fa-clipboard-check">
                    <div class="mb-3">
                        @if($autoChecks['all_green'])
                            <x-royal.status tone="success" icon="fa-circle-check" label="ผ่านทุกข้อ — กดอนุมัติได้เลย" />
                        @elseif($autoChecks['fail'] > 0)
                            <x-royal.status tone="danger" icon="fa-circle-xmark" :label="'ไม่ผ่าน ' . $autoChecks['fail'] . ' ข้อ — ตรวจละเอียดก่อน'" />
                        @else
                            <x-royal.status tone="warning" icon="fa-triangle-exclamation" label="มีข้อที่ต้องตรวจเอง" />
                        @endif
                    </div>
                    <div class="grid md:grid-cols-2 gap-3">
                        @foreach($autoChecks['checks'] as $check)
                            @php
                                [$cls, $ci] = match ($check['status']) {
                                    'pass' => ['is-success', 'fa-circle-check'],
                                    'warn' => ['is-warning', 'fa-triangle-exclamation'],
                                    'fail' => ['is-danger', 'fa-circle-xmark'],
                                    default => ['', 'fa-circle-question'],
                                };
                            @endphp
                            <div class="tr-alert {{ $cls }}">
                                <i class="fas {{ $ci }}" aria-hidden="true"></i>
                                <div><strong class="block">{{ $check['label'] }}</strong><span class="tr-hint">{{ $check['detail'] }}</span></div>
                            </div>
                        @endforeach
                    </div>
                    <p class="tr-help mt-3">ตัวช่วยตัดสินใจเท่านั้น — การอนุมัติสุดท้ายเป็นดุลยพินิจของแอดมิน (ข้อ "ผู้โอนในสลิป" คือชื่อจากธนาคารจริงตอนลูกค้าจ่ายค่าดูดวง ปลอมยากที่สุด)</p>
                </x-royal.card>
            @endif

            {{-- ข้อมูลที่ตรวจจับได้จากบัตร (OCR) --}}
            <x-royal.card title="ข้อมูลที่ตรวจจับได้จากบัตร (OCR)" icon="fa-robot">
                @if(!empty($kycVerification->extracted_data))
                    @php
                        $ocr = $kycVerification->extracted_data;
                        // ฟิลด์ที่จะโชว์: [key, label, เต็มแถวไหม]
            $ocrFields = [
                ['license_number',     'เลขที่ใบอนุญาต',   false],
                ['id_card_number',     'เลขบัตรประชาชน',   false],
                ['thai_first_name',    'ชื่อ (ไทย)',        false],
                ['thai_last_name',     'นามสกุล (ไทย)',    false],
                ['english_first_name', 'First Name',        false],
                ['english_last_name',  'Last Name',         false],
                ['birth_date',         'วันเกิด',           false],
                ['religion',           'ศาสนา',             false],
                ['issue_date',         'วันออกบัตร',        false],
                ['expiry_date',        'วันหมดอายุ',        false],
                ['address',            'ที่อยู่',            true],
                ['license_type',       'ประเภทรถที่สามารถขับได้', true],
            ];
                    @endphp
                    @if(!empty($ocr['document_type']))
                        <div class="mb-3"><x-royal.status tone="info" :icon="$isLicense ? 'fa-id-card-clip' : 'fa-id-card'" :label="$docName" /></div>
                    @endif
                    <dl class="grid md:grid-cols-2 2xl:grid-cols-3 gap-x-6">
                        @foreach($ocrFields as [$key, $fieldLabel, $fullWidth])
                            @if(!empty($ocr[$key]))
                                <div class="py-2 border-b border-tr-line {{ $fullWidth ? 'col-span-full' : '' }}">
                                    <dt class="tr-hint">{{ $fieldLabel }}</dt>
                                    <dd class="font-semibold break-words">{{ $ocr[$key] }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                    <div class="tr-alert is-warning mt-4">
                        <i class="fas fa-circle-info" aria-hidden="true"></i>
                        <div><strong>หมายเหตุ:</strong> ข้อมูลนี้ถูกตรวจจับโดยระบบ OCR อัตโนมัติ กรุณาตรวจสอบความถูกต้องก่อนอนุมัติ</div>
                    </div>
                @else
                    <x-royal.empty title="ไม่สามารถตรวจจับข้อมูลจากบัตรประชาชนได้" text="กรุณาตรวจสอบข้อมูลจากภาพด้านบน" icon="fa-robot" />
                @endif
            </x-royal.card>
        </div>

        <div class="space-y-4 min-w-0">
            {{-- การดำเนินการ (เฉพาะรายการที่รอตรวจสอบ) --}}
            @if($kycVerification->status === 'pending')
                <x-royal.card title="การดำเนินการ" icon="fa-gavel">
                    <div class="space-y-3">
                        <form action="{{ route('admin.kyc.approve', $kycVerification) }}" method="POST"
                              data-confirm="คุณแน่ใจหรือไม่ว่าต้องการอนุมัติการยืนยันตัวตนนี้?" data-confirm-ok="อนุมัติ">
                            @csrf
                            <input type="hidden" name="return" value="queue">
                            <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-circle-check"></i> อนุมัติการยืนยันตัวตน</button>
                        </form>
                        <button type="button" class="tr-btn tr-btn-danger tr-btn-block" @click="reject = true"><i class="fas fa-circle-xmark"></i> ปฏิเสธการยืนยันตัวตน</button>
                    </div>
                </x-royal.card>
            @endif

            <x-royal.card title="ข้อมูลผู้ใช้" icon="fa-user">
                <div class="font-semibold text-base">{{ $kycUser?->name ?? 'ไม่ระบุชื่อ' }}</div>
                <div class="text-tr-muted break-all mb-2">{{ $kycUser?->email ?? '-' }}</div>
                <dl class="tr-dl">
                    <div><dt>User ID</dt><dd class="tr-num">{{ $kycUser?->id ?? '-' }}</dd></div>
                    <div><dt>บทบาท</dt><dd>{{ $kycUser?->getRoleDisplayName() ?? '-' }}</dd></div>
                    <div><dt>วันที่สมัคร</dt><dd class="tr-num">{{ $kycUser?->created_at?->format('d/m/Y') ?? '-' }}</dd></div>
                </dl>
                @if($kycUser)
                    <a href="{{ route('admin.users.show', $kycUser) }}" class="tr-link inline-block mt-2">ดูข้อมูลผู้ใช้ →</a>
                @endif
            </x-royal.card>

            <x-royal.card title="สถานะการยืนยัน" icon="fa-clipboard-check">
                <dl class="tr-dl">
                    <div><dt>สถานะ</dt><dd><x-royal.status :tone="$tone" :icon="$icon" :label="$label" /></dd></div>
                    <div><dt>วันที่ส่ง</dt><dd class="tr-num">{{ $kycVerification->submitted_at?->format('d/m/Y H:i') ?? '-' }}</dd></div>
                    @if($kycVerification->reviewed_at)
                        <div><dt>วันที่ตรวจสอบ</dt><dd class="tr-num">{{ $kycVerification->reviewed_at->format('d/m/Y H:i') }}</dd></div>
                    @endif
                    @if($kycVerification->reviewer)
                        <div><dt>ตรวจสอบโดย</dt><dd>{{ $kycVerification->reviewer->name }}</dd></div>
                    @endif
                </dl>
                @if($kycVerification->status === 'rejected' && $kycVerification->rejection_reason)
                    <div class="tr-alert is-danger mt-3">
                        <i class="fas fa-circle-xmark" aria-hidden="true"></i>
                        <div><strong class="block">เหตุผลในการปฏิเสธ</strong>{{ $kycVerification->rejection_reason }}</div>
                    </div>
                @endif
            </x-royal.card>

            <x-royal.card title="นโยบายการจัดเก็บข้อมูล" icon="fa-shield-halved">
                <ul class="space-y-2 text-tr-muted">
                    <li class="flex gap-2"><i class="fas fa-check text-tr-success mt-1"></i><span>รูปภาพเอกสารถูกบันทึกในรูปแบบ <strong>WebP</strong> คุณภาพสูงเพื่อประหยัดพื้นที่จัดเก็บ</span></li>
                    <li class="flex gap-2"><i class="fas fa-check text-tr-success mt-1"></i><span>ข้อมูล KYC จะถูก <strong>เก็บรักษาอย่างปลอดภัย</strong> ตามมาตรฐานความปลอดภัยของระบบ</span></li>
                    <li class="flex gap-2"><i class="fas fa-trash-can text-tr-danger mt-1"></i><span><strong>สำคัญ:</strong> เมื่อผู้ใช้ลบบัญชี รูปภาพ KYC และข้อมูลที่เกี่ยวข้อง <strong>จะถูกลบออกโดยอัตโนมัติ</strong> เพื่อปกป้องความเป็นส่วนตัว</span></li>
                    <li class="flex gap-2"><i class="fas fa-eye-slash text-tr-info mt-1"></i><span>รูปภาพและข้อมูลส่วนตัวจะ <strong>ไม่ถูกเปิดเผย</strong> ต่อบุคคลภายนอกโดยไม่ได้รับอนุญาต</span></li>
                </ul>
            </x-royal.card>

            {{-- ลบข้อมูล (เฉพาะแอดมินที่มีสิทธิ์ manage_kyc) --}}
            @if(auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('manage_kyc'))
                <x-royal.card title="ลบข้อมูล" icon="fa-trash">
                    <p class="text-tr-muted mb-3">การลบข้อมูลการยืนยันตัวตนนี้จะไม่สามารถกู้คืนได้ (ไฟล์รูปจะถูกลบออกจากเซิร์ฟเวอร์ด้วย)</p>
                    <form action="{{ route('admin.kyc.destroy', $kycVerification) }}" method="POST"
                          data-confirm="คุณแน่ใจหรือไม่ว่าต้องการลบข้อมูลการยืนยันตัวตนนี้? การดำเนินการนี้ไม่สามารถย้อนกลับได้"
                          data-confirm-ok="ลบข้อมูล" data-confirm-tone="danger">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash"></i> ลบข้อมูลการยืนยันตัวตน</button>
                    </form>
                </x-royal.card>
            @endif
        </div>
    </div>

    {{-- หน้าต่างปฏิเสธ --}}
    <div class="tr-modal" x-show="reject" x-cloak @click.self="reject = false">
        <form class="tr-modal-box" action="{{ route('admin.kyc.reject', $kycVerification) }}" method="POST" data-once role="dialog" aria-modal="true" aria-labelledby="reject-title">
            @csrf
            <input type="hidden" name="return" value="queue">
            <div class="tr-modal-h is-danger">
                <i class="fas fa-circle-xmark" aria-hidden="true"></i>
                <h2 id="reject-title">ปฏิเสธการยืนยันตัวตน</h2>
            </div>
            <div class="tr-modal-b">
                <label for="rejection_reason" class="tr-label">เหตุผลในการปฏิเสธ <span class="req">*</span></label>
                <textarea name="rejection_reason" id="rejection_reason" rows="4" required maxlength="1000" placeholder="กรุณาระบุเหตุผลในการปฏิเสธ..." class="tr-textarea">{{ old('rejection_reason') }}</textarea>
                @error('rejection_reason')<p class="tr-error">{{ $message }}</p>@enderror
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="reject = false">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-danger">ปฏิเสธ</button>
            </div>
        </form>
    </div>

    {{-- ดูภาพเต็ม --}}
    <div class="tr-modal" x-show="zoom" x-cloak @click="zoom = null">
        <img :src="zoom" alt="ภาพเต็ม" style="max-width:100%; max-height:92vh; border-radius:12px;">
    </div>
</div>
@endsection
