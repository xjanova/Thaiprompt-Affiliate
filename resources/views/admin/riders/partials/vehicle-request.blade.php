{{-- คำขอเปลี่ยนรถที่รออนุมัติ (ตัวแปร: $rider, $vehicleRequest, $vehicleRequestMissing, $activeJob) --}}
@php
    $vrDocs = collect(\App\Models\RiderVehicleRequest::DOCUMENT_COLUMNS)
        ->filter(fn ($column) => ! empty($vehicleRequest->{$column}))
        ->map(fn ($column, $type) => [
            'label' => \App\Services\RiderAccountService::DOCUMENT_TYPES[$type]['label'].' (คันใหม่)',
            'url' => route('admin.riders.vehicle-request.document', [$vehicleRequest, $type]),
            'expires_at' => \App\Services\Rider\VehicleDocuments::expiresAt($vehicleRequest, $type),
        ])->values()->all();
@endphp
<div class="border-l-4 border-l-tr-warning tr-card py-3.5 px-4">
    <div class="flex flex-wrap gap-3 items-start justify-between">
        <div>
            <div class="font-bold text-sm"><i class="text-tr-warning fas fa-motorcycle"></i> ขอเปลี่ยนรถ รออนุมัติ</div>
            <div class="text-xs text-tr-muted mt-0.5">ส่งเมื่อ {{ $vehicleRequest->created_at?->thaidate('j M Y H:i') }} — ระหว่างนี้ไรเดอร์ใช้คันเดิมรับงานได้</div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="tr-btn tr-btn-sm tr-btn-primary" @disabled($vehicleRequestMissing !== '' || $activeJob)
                    @click="$dispatch('w1-action', @js(['url' => route('admin.riders.vehicle-request.approve', $vehicleRequest), 'title' => 'อนุมัติรถคันใหม่', 'message' => 'ข้อมูลรถของไรเดอร์จะเปลี่ยนเป็นคันใหม่ทันที กรุณาเทียบรูปรถและป้ายทะเบียนกับเอกสารรถและใบขับขี่ก่อน', 'reason' => 'none', 'confirm' => 'อนุมัติ', 'tone' => 'info', 'icon' => 'fa-circle-check']))">
                <i class="fas fa-circle-check"></i> อนุมัติ
            </button>
            <button type="button" class="tr-btn tr-btn-sm"
                    @click="$dispatch('w1-action', @js(['url' => route('admin.riders.vehicle-request.reject', $vehicleRequest), 'title' => 'ไม่อนุมัติรถคันใหม่', 'message' => 'ไรเดอร์ยังใช้คันเดิมต่อได้ และจะเห็นเหตุผลนี้', 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ไม่อนุมัติ', 'confirm' => 'ไม่อนุมัติ', 'tone' => 'danger', 'icon' => 'fa-circle-xmark']))">
                <i class="fas fa-circle-xmark"></i> ไม่อนุมัติ
            </button>
        </div>
    </div>
    @if ($vehicleRequestMissing !== '')
        <div class="text-xs text-tr-danger mt-2"><i class="fas fa-triangle-exclamation"></i> ยังอนุมัติไม่ได้ รอไรเดอร์แนบ{{ $vehicleRequestMissing }}ของรถคันใหม่</div>
    @elseif ($activeJob)
        <div class="text-xs text-tr-danger mt-2"><i class="fas fa-triangle-exclamation"></i> ไรเดอร์กำลังส่งงานด้วยคันเดิม อนุมัติได้หลังส่งงานเสร็จ</div>
    @endif
    <div class="tr-table-wrap mt-3">
        <table class="tr-table">
            <thead><tr><th>ข้อมูล</th><th>คันเดิม</th><th>คันใหม่</th></tr></thead>
            <tbody>
                @foreach ($vehicleRequest->comparison() as $row)
                    <tr>
                        <td data-label="ข้อมูล">{{ $row['label'] }}</td>
                        <td data-label="คันเดิม" class="text-tr-muted">{{ $row['from'] ?? '-' }}</td>
                        <td data-label="คันใหม่" class="{{ $row['changed'] ? 'font-bold' : '' }}">{{ $row['to'] ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($vrDocs !== [])
        <div class="flex flex-wrap gap-2 mt-3">
            @foreach ($vrDocs as $i => $doc)
                <button type="button" class="tr-btn tr-btn-sm" @click="$dispatch('w1-doc', @js(['items' => $vrDocs, 'index' => $i]))"><i class="fas fa-image"></i> {{ $doc['label'] }}@if($doc['expires_at']) · หมดอายุ {{ $doc['expires_at'] }}@endif</button>
            @endforeach
        </div>
    @endif
</div>
