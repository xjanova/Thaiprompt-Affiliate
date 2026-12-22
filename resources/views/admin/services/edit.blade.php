@extends('layouts.admin-royal')

@section('title', 'แก้ไขบริการ')

@section('content')
<x-royal.page-header title="แก้ไขบริการ" icon="fa-pen-to-square" :sub="$service->name" :back="route('admin.services.index')">
    @if($service->is_blocked)<x-royal.status value="suspended" label="ถูกบล็อก" />@endif
</x-royal.page-header>

{{-- บริการถูกบล็อก --}}
@if($service->is_blocked)
    <div class="tr-alert is-danger mb-5">
        <i class="fas fa-ban" aria-hidden="true"></i>
        <div>
            <strong>บริการนี้ถูกบล็อกแล้ว</strong>
            <ul>
                <li>เหตุผล: {{ $service->block_reason }}</li>
                <li>บล็อกเมื่อ: {{ $service->blocked_at?->format('d/m/Y H:i') ?? '-' }}</li>
                <li>บล็อกโดย: {{ $service->blockedByUser->name ?? '-' }}</li>
            </ul>
        </div>
    </div>
@endif

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        <form action="{{ route('admin.services.update', $service) }}" method="POST" class="grid gap-5" x-data="serviceForm()" data-once>
            @csrf
            @method('PUT')
            @include('admin.services._form', ['service' => $service])
            <div class="flex flex-wrap justify-end gap-3">
                <a href="{{ route('admin.services.index') }}" class="tr-btn">ยกเลิก</a>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการเปลี่ยนแปลง</button>
            </div>
        </form>

        {{-- บล็อก/ปลดบล็อก: อยู่นอกฟอร์มแก้ไข (ฟอร์มซ้อนกันทำให้ปุ่มส่งผิดฟอร์ม) --}}
        <x-royal.card title="การจัดการสถานะบริการ (Admin)" icon="fa-lock">
            @if($service->is_blocked)
                <form action="{{ route('admin.services.unblock', $service) }}" method="POST" data-confirm="คุณแน่ใจหรือไม่ว่าต้องการปลดบล็อกบริการนี้?">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-lock-open" aria-hidden="true"></i> ปลดบล็อกบริการ</button>
                </form>
            @else
                <form action="{{ route('admin.services.block', $service) }}" method="POST" class="grid gap-3"
                      data-confirm="ระบบจะปิดการแสดงบริการและแจ้งเตือนผู้ให้บริการทันที ยืนยันการบล็อก?" data-confirm-tone="danger" data-confirm-ok="ยืนยันการบล็อก">
                    @csrf
                    <div>
                        <label class="tr-label" for="block_reason">เหตุผลในการบล็อก <span class="req">*</span></label>
                        <textarea id="block_reason" name="block_reason" required rows="3" maxlength="1000" class="tr-textarea" placeholder="เช่น: ข้อมูลไม่ถูกต้อง, บริการไม่เหมาะสม, ละเมิดข้อกำหนด..."></textarea>
                    </div>
                    <div><button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-ban" aria-hidden="true"></i> บล็อกบริการนี้</button></div>
                </form>
            @endif
            <p class="tr-help">เมื่อบล็อกบริการ ระบบจะปิดการแสดงบริการอัตโนมัติและแจ้งเตือนผู้ให้บริการทันที</p>
        </x-royal.card>
    </div>

    <aside class="grid gap-5 min-w-0">
        <x-royal.card title="ผู้ให้บริการ (Provider)" icon="fa-user-tie">
            <dl class="tr-dl">
                <div><dt>ชื่อ</dt><dd>{{ $service->owner->name ?? '-' }}</dd></div>
                <div><dt>อีเมล</dt><dd>{{ $service->owner->email ?? '-' }}</dd></div>
                <div><dt>รหัสผู้ใช้</dt><dd>{{ $service->owner_id ? '#'.$service->owner_id : '-' }}</dd></div>
                <div><dt>การจอง</dt><dd>{{ number_format($service->bookings_count ?? 0) }}</dd></div>
                <div><dt>คะแนน</dt><dd>{{ number_format($service->average_rating ?? 0, 1) }} / 5</dd></div>
            </dl>
        </x-royal.card>

        <x-earnings-calculator itemType="service"
            :price="(float) old('base_price', $service->base_price)"
            :platformFee="(float) old('platform_fee_percentage', $service->platform_fee_percentage ?? 10)"
            :providerPv="(float) old('provider_pv_percentage', $service->provider_pv_percentage ?? 5)"
            :cashback="(float) old('cashback_percentage', $service->cashback_percentage ?? 0)"
            :vat="(float) old('vat_percentage', $service->vat_percentage ?? 7)"
            :pvValue="(float) old('pv_value', $service->pv_value ?? 0)" />
    </aside>
</div>
@endsection
