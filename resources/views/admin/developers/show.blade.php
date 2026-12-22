@extends('layouts.admin-royal')

@section('title', 'รายละเอียดนักพัฒนา - ' . $developer->display_name)

@section('content')
@php
    $statusTexts = ['pending' => 'รออนุมัติ', 'approved' => 'อนุมัติแล้ว', 'rejected' => 'ปฏิเสธ', 'suspended' => 'ระงับ'];
    $statusClasses = ['pending' => 'text-tr-warning bg-tr-warning-soft', 'approved' => 'text-tr-success bg-tr-success-soft', 'rejected' => 'text-tr-danger bg-tr-danger-soft', 'suspended' => 'text-tr-ink bg-tr-sunken'];
    // ลิงก์ที่ผู้สมัครกรอกเอง เปิดได้เฉพาะ http/https (กัน javascript:)
    $facebook = preg_match('#^https?://#i', (string) $developer->facebook_profile) ? $developer->facebook_profile : null;
@endphp
<div class="space-y-4 md:space-y-5" x-data="{ showApproveModal: false, showRejectModal: false, showSuspendModal: false, rejectReason: '', suspendReason: '' }">
    <x-royal.page-header title="รายละเอียดนักพัฒนา" icon="fa-code" :sub="$developer->display_name" :back="route('admin.developers.index')">
        @if($developer->status === 'pending')
            <button type="button" @click="showApproveModal = true" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i>อนุมัติ</button>
            <button type="button" @click="showRejectModal = true" class="tr-btn tr-btn-danger"><i class="fas fa-xmark" aria-hidden="true"></i>ปฏิเสธ</button>
        @elseif($developer->status === 'approved')
            <button type="button" @click="showSuspendModal = true" class="tr-btn tr-btn-danger"><i class="fas fa-pause" aria-hidden="true"></i>ระงับบัญชี</button>
        @elseif($developer->status === 'suspended')
            <form method="POST" action="{{ route('admin.developers.unsuspend', $developer) }}" data-confirm="ยกเลิกการระงับบัญชีนี้ และกลับเป็นสถานะอนุมัติแล้ว?">
                @csrf
                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-play" aria-hidden="true"></i>ยกเลิกการระงับ</button>
            </form>
        @endif
    </x-royal.page-header>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <div class="xl:col-span-2 space-y-4">
            <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-user">
                <div class="flex items-center gap-4">
                    @if($developer->avatar_url)
                        <img src="{{ $developer->avatar_url }}" alt="{{ $developer->display_name }}" class="w-20 h-20 rounded-full object-cover">
                    @else
                        <div class="w-20 h-20 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-3xl bg-tr-raised border border-tr-gold-line flex-shrink-0">{{ mb_strtoupper(mb_substr($developer->display_name, 0, 1)) }}</div>
                    @endif
                    <div class="min-w-0">
                        <p class="text-xl font-bold text-tr-ink">{{ $developer->display_name }}</p>
                        <p class="text-tr-muted">{{ $developer->user?->name }}</p>
                        <p class="text-sm text-tr-muted">สมัครเมื่อ {{ $developer->created_at?->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-4 gap-4 mt-5">
                    <div><div class="text-sm text-tr-muted">อีเมล</div><div class="font-medium text-tr-ink break-words">{{ $developer->email }}</div></div>
                    @if($developer->phone)
                    <div><div class="text-sm text-tr-muted">เบอร์โทร</div><div class="font-medium text-tr-ink break-words">{{ $developer->phone }}</div></div>
                    @endif
                    @if($developer->line_id)
                    <div><div class="text-sm text-tr-muted">LINE ID</div><div class="font-medium text-tr-ink break-words">{{ $developer->line_id }}</div></div>
                    @endif
                    @if($facebook)
                    <div><div class="text-sm text-tr-muted">Facebook</div><div class="font-medium text-tr-ink break-words"><a href="{{ $facebook }}" target="_blank" rel="noopener noreferrer" class="text-tr-info hover:underline">ดูโปรไฟล์</a></div></div>
                    @endif
                </div>
                @if($developer->bio)
                    <div class="mt-5 p-4 rounded-lg bg-tr-sunken">
                        <div class="text-sm font-medium text-tr-muted mb-2">ประวัติ/ผลงาน</div>
                        <p class="text-tr-ink whitespace-pre-wrap break-words">{{ $developer->bio }}</p>
                    </div>
                @endif
            </x-royal.card>

            @if($developer->company_name || $developer->company_address || $developer->tax_id)
            <x-royal.card title="ข้อมูลบริษัท/ธุรกิจ" icon="fa-building">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @if($developer->company_name)
                    <div><div class="text-sm text-tr-muted">ชื่อบริษัท</div><div class="font-medium text-tr-ink break-words">{{ $developer->company_name }}</div></div>
                    @endif
                    @if($developer->tax_id)
                    <div><div class="text-sm text-tr-muted">เลขประจำตัวผู้เสียภาษี</div><div class="font-medium text-tr-ink break-words">{{ $developer->tax_id }}</div></div>
                    @endif
                    @if($developer->company_address)
                    <div class="sm:col-span-2"><div class="text-sm text-tr-muted">ที่อยู่บริษัท</div><div class="font-medium text-tr-ink whitespace-pre-wrap">{{ $developer->company_address }}</div></div>
                    @endif
                </div>
            </x-royal.card>
            @endif

            <x-royal.card title="เอกสาร KYC" icon="fa-id-card">
                @if($developer->id_card_image)
                    <p class="text-sm text-tr-muted mb-2">บัตรประชาชน/Passport</p>
                    <a href="{{ Storage::url($developer->id_card_image) }}" target="_blank" rel="noopener">
                        <img src="{{ Storage::url($developer->id_card_image) }}" alt="บัตรประชาชน/Passport" class="max-w-full max-h-96 rounded-lg border border-tr-border">
                    </a>
                    <p class="text-xs text-tr-muted mt-2">คลิกเพื่อดูรูปขนาดเต็ม</p>
                @else
                    <x-royal.empty icon="fa-id-card" title="ไม่มีเอกสาร KYC" />
                @endif
            </x-royal.card>
        </div>

        <div class="space-y-4">
            <x-royal.card title="สถานะ" icon="fa-circle-info">
                <span class="px-3 py-1 inline-flex text-sm font-semibold rounded-full {{ $statusClasses[$developer->status] ?? '' }}">{{ $statusTexts[$developer->status] ?? $developer->status }}</span>
                @if($developer->approved_at)
                    <p class="mt-3 text-sm text-tr-muted">อนุมัติเมื่อ: {{ $developer->approved_at->format('d/m/Y H:i') }}</p>
                @endif
                @if($developer->rejection_reason)
                    <p class="mt-3 text-sm text-tr-muted">เหตุผล</p>
                    <p class="text-tr-ink whitespace-pre-wrap break-words">{{ $developer->rejection_reason }}</p>
                @endif
            </x-royal.card>

            <x-royal.kpi label="อัตราค่าคอมมิชชั่น (นักพัฒนาได้รับจากการขาย)" icon="fa-percent" :value="number_format($developer->commission_rate, 2).'%'" />

            <x-royal.card title="สถิติ" icon="fa-chart-simple">
                <div class="divide-y divide-tr-line">
                    <div class="flex justify-between py-2"><span class="text-tr-muted">จำนวนสินค้า</span><span class="font-bold text-tr-ink">{{ number_format($developer->products->count()) }}</span></div>
                    <div class="flex justify-between py-2"><span class="text-tr-muted">จำนวนการขาย</span><span class="font-bold text-tr-ink">{{ number_format($developer->total_sales ?? 0) }}</span></div>
                    <div class="flex justify-between py-2"><span class="text-tr-muted">รายได้รวม</span><span class="font-bold text-tr-success">฿{{ number_format($developer->total_earnings ?? 0, 2) }}</span></div>
                </div>
            </x-royal.card>
        </div>
    </div>

    <div x-show="showApproveModal" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4" @click.self="showApproveModal = false" @keydown.escape.window="showApproveModal = false">
        <div class="tr-card max-w-md w-full p-5" role="dialog" aria-modal="true">
            <h2 class="text-lg font-bold text-tr-ink mb-3"><i class="fas fa-check mr-2" aria-hidden="true"></i>ยืนยันการอนุมัติ</h2>
            <form method="POST" action="{{ route('admin.developers.approve', $developer) }}" data-once>
                @csrf
                <p class="text-tr-muted">คุณต้องการอนุมัติบัญชีนักพัฒนาของ <strong>{{ $developer->display_name }}</strong> ใช่หรือไม่?</p>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" @click="showApproveModal = false" class="tr-btn">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-success">ยืนยันการอนุมัติ</button>
                </div>
            </form>
        </div>
    </div>

    <div x-show="showRejectModal" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4" @click.self="showRejectModal = false" @keydown.escape.window="showRejectModal = false">
        <div class="tr-card max-w-md w-full p-5" role="dialog" aria-modal="true">
            <h2 class="text-lg font-bold text-tr-ink mb-3"><i class="fas fa-xmark mr-2" aria-hidden="true"></i>ยืนยันการปฏิเสธ</h2>
            <form method="POST" action="{{ route('admin.developers.reject', $developer) }}" data-once>
                @csrf
                <p class="text-tr-muted">คุณต้องการปฏิเสธบัญชีนักพัฒนาของ <strong>{{ $developer->display_name }}</strong> ใช่หรือไม่?</p>
                <label class="tr-label mt-3" for="rejection_reason">เหตุผลในการปฏิเสธ</label>
                <textarea id="rejection_reason" name="rejection_reason" x-model="rejectReason" rows="4" required maxlength="1000" class="tr-textarea" placeholder="กรุณาระบุเหตุผล..."></textarea>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" @click="showRejectModal = false" class="tr-btn">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-danger">ยืนยันการปฏิเสธ</button>
                </div>
            </form>
        </div>
    </div>

    <div x-show="showSuspendModal" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4" @click.self="showSuspendModal = false" @keydown.escape.window="showSuspendModal = false">
        <div class="tr-card max-w-md w-full p-5" role="dialog" aria-modal="true">
            <h2 class="text-lg font-bold text-tr-ink mb-3"><i class="fas fa-pause mr-2" aria-hidden="true"></i>ยืนยันการระงับบัญชี</h2>
            <form method="POST" action="{{ route('admin.developers.suspend', $developer) }}" data-once>
                @csrf
                <p class="text-tr-muted">คุณต้องการระงับบัญชีนักพัฒนาของ <strong>{{ $developer->display_name }}</strong> ใช่หรือไม่?</p>
                <label class="tr-label mt-3" for="suspension_reason">เหตุผลในการระงับ</label>
                <textarea id="suspension_reason" name="suspension_reason" x-model="suspendReason" rows="4" required maxlength="1000" class="tr-textarea" placeholder="กรุณาระบุเหตุผล..."></textarea>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" @click="showSuspendModal = false" class="tr-btn">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-danger">ยืนยันการระงับ</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
