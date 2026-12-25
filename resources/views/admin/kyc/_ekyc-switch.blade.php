{{-- สวิตช์เปิดปิดการยืนยันตัวตนด้วย AI ในแอป (eKYC) — ปิดอยู่ = ใช้ KYC แบบส่งรูปให้ทีมงานตรวจอย่างเดียว --}}
@php($ekycOn = \App\Services\Ekyc\EkycGate::aiEnabled())
<section class="tr-card" aria-labelledby="ekyc-switch-h">
    <div class="flex flex-wrap items-center justify-between gap-4 p-4 md:p-5">
        <div class="min-w-0 flex-1" style="flex-basis: 16rem;">
            <div class="flex flex-wrap items-center gap-2">
                <h2 id="ekyc-switch-h" class="font-bold">ยืนยันตัวตนด้วย AI ในแอป (eKYC)</h2>
                <x-royal.status :tone="$ekycOn ? 'success' : 'neutral'" :icon="$ekycOn ? 'fa-circle-check' : 'fa-circle-pause'" :label="$ekycOn ? 'เปิดใช้อยู่' : 'ปิดอยู่'" />
            </div>
            <p class="tr-hint mt-1">
                @if($ekycOn)
                    สมาชิกสแกนบัตรกับใบหน้าในแอปได้ และยังส่งรูปให้ทีมงานตรวจบนเว็บได้เหมือนเดิม
                @else
                    สมาชิกส่งรูปบัตรกับเซลฟี่ให้ทีมงานตรวจ อนุมัติแล้วใช้ได้ทุกอย่าง รวมถึงถอนเงิน
                @endif
            </p>
        </div>
        @can('manageEkyc', \App\Models\KycVerification::class)
            <form method="POST" action="{{ route('admin.kyc.ekyc-switch') }}"
                  data-confirm="{{ $ekycOn ? "สมาชิกที่ยังไม่ยืนยันตัวตนจะส่งรูปบัตรกับเซลฟี่ให้ทีมงานตรวจแทน\nคนที่ยืนยันแล้วและเคสที่รอตรวจอยู่ไม่กระทบ" : "สมาชิกจะยืนยันตัวตนด้วย AI ในแอปได้ทันที\nบริการ AI ต้องทำงานอยู่ ไม่อย่างนั้นทุกเคสจะเข้าคิวให้ทีมงานตรวจ" }}"
                  data-confirm-title="{{ $ekycOn ? 'ปิด eKYC?' : 'เปิด eKYC?' }}" data-confirm-ok="{{ $ekycOn ? 'ปิด eKYC' : 'เปิด eKYC' }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="enabled" value="{{ $ekycOn ? 0 : 1 }}">
                <button type="submit" class="tr-btn {{ $ekycOn ? '' : 'tr-btn-primary' }}"><i class="fas fa-power-off" aria-hidden="true"></i> {{ $ekycOn ? 'ปิด eKYC' : 'เปิด eKYC' }}</button>
            </form>
        @endcan
    </div>
</section>
