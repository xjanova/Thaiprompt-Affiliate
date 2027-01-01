{{-- ใช้รถไม่ตรงกับที่ลงทะเบียน: บันทึก + ประวัติ (ตัวแปร: $rider, $vehicleViolations, $nextVehiclePenalty) --}}
@php
    $vvBan = $nextVehiclePenalty === \App\Models\RiderVehicleViolation::PENALTY_BAN;
    $vvLatestId = $vehicleViolations->firstWhere('cancelled_at', null)?->id;
    $vvDays = \App\Services\Rider\VehicleViolationService::BLOCK_DAYS;
@endphp
<div class="tr-card p-5">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <div class="text-base font-semibold"><i class="fas fa-motorcycle"></i> ใช้รถไม่ตรงกับที่ลงทะเบียน</div>
        @if ($rider->status === 'approved' && ! $rider->isWorkBlocked())
            <button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline"
                    @click="$dispatch('w1-action', @js(['url' => route('admin.riders.vehicle-violations.store', $rider), 'title' => $vvBan ? 'ตรวจพบครั้งที่สอง: แบนบัญชีไรเดอร์' : 'ตรวจพบครั้งแรก: ปิดรับงาน '.$vvDays.' วัน', 'message' => $vvBan ? 'เคยถูกลงโทษเรื่องนี้แล้ว บัญชีไรเดอร์จะถูกระงับไม่มีกำหนดทันที งานที่ยังไม่รับของจะคืนเข้าคิว' : 'ไรเดอร์จะรับงานใหม่ไม่ได้ '.$vvDays.' วัน แล้วระบบเปิดให้เอง งานที่รับไว้แล้วส่งต่อจนจบได้', 'fields' => ['expected_penalty' => $nextVehiclePenalty], 'reason' => 'required', 'reasonLabel' => 'สิ่งที่ตรวจพบ (ไรเดอร์จะเห็น)', 'placeholder' => 'เช่น มารับของด้วยรถทะเบียน 9กข 999 ไม่ตรงกับที่ลงทะเบียน', 'confirm' => $vvBan ? 'แบนบัญชีไรเดอร์' : 'ปิดรับงาน '.$vvDays.' วัน', 'tone' => 'bad', 'icon' => 'fa-ban']))">
                <i class="fas fa-triangle-exclamation"></i> บันทึกว่าตรวจพบ
            </button>
        @endif
    </div>
    <p class="text-xs text-tr-muted">{{ \App\Services\Rider\VehicleViolationService::RULE }}</p>
    @forelse ($vehicleViolations as $violation)
        <div class="border-t border-tr-line mt-3 pt-3 flex flex-wrap items-start justify-between gap-2 text-sm">
            <div class="min-w-0">
                <div class="font-semibold {{ $violation->cancelled_at ? 'line-through text-tr-muted' : '' }}">
                    {{ $violation->penalty === \App\Models\RiderVehicleViolation::PENALTY_BAN ? 'แบนบัญชีไรเดอร์' : 'ปิดรับงานถึง '.$violation->blocked_until?->thaidate('j M Y H:i') }}
                </div>
                <div class="break-words">{{ $violation->note ?? '-' }}</div>
                <div class="text-xs text-tr-muted">
                    {{ $violation->created_at?->thaidate('j M Y H:i') }} · โดย {{ $violation->recorder?->name ?? '-' }} · รถที่ลงทะเบียน {{ $violation->registered_vehicle ?: '-' }}
                    @if ($violation->cancelled_at) · ยกเลิกเมื่อ {{ $violation->cancelled_at->thaidate('j M Y H:i') }} @endif
                </div>
            </div>
            @if ($violation->id === $vvLatestId)
                <button type="button" class="tr-btn tr-btn-sm"
                        @click="$dispatch('w1-action', @js(['url' => route('admin.riders.vehicle-violations.cancel', $violation), 'title' => 'ยกเลิกรายการนี้', 'message' => 'ใช้เมื่อบันทึกผิดเท่านั้น รายการนี้จะไม่ถูกนับโทษ และไรเดอร์กลับมารับงานได้', 'reason' => 'none', 'confirm' => 'ยกเลิกรายการ', 'tone' => 'info', 'icon' => 'fa-rotate-left']))">
                    <i class="fas fa-rotate-left"></i> ยกเลิก
                </button>
            @endif
        </div>
    @empty
        <p class="text-sm text-tr-muted mt-2">ยังไม่เคยตรวจพบ</p>
    @endforelse
</div>
