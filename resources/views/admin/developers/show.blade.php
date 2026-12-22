@extends('layouts.admin-v3')

@section('title', 'รายละเอียดนักพัฒนา - ' . $developer->display_name)

@section('content')
<div class="container-fluid" x-data="{
    showApproveModal: false,
    showRejectModal: false,
    showSuspendModal: false,
    rejectReason: '',
    suspendReason: ''
}">
    {{-- Header --}}
    <div class="flex justify-between items-center mb-8">
        <div>
            <a href="{{ route('admin.developers.index') }}"
               class="text-tr-info hover:underline mb-2 inline-block">
                ← กลับไปรายการนักพัฒนา
            </a>
            <h1 class="text-2xl font-bold text-tr-ink">
                รายละเอียดนักพัฒนา
            </h1>
        </div>

        {{-- Action Buttons --}}
        @if($developer->status === 'pending')
            <div class="flex gap-3">
                <button @click="showApproveModal = true"
                        class="px-6 py-3 hover:opacity-90 text-white rounded-lg transition bg-tr-success-fill">
                    ✅ อนุมัติ
                </button>
                <button @click="showRejectModal = true"
                        class="px-6 py-3 hover:opacity-90 text-white rounded-lg transition bg-tr-danger-fill">
                    ❌ ปฏิเสธ
                </button>
            </div>
        @elseif($developer->status === 'approved')
            <button @click="showSuspendModal = true"
                    class="px-6 py-3 hover:opacity-90 text-white rounded-lg transition bg-tr-warning-fill">
                ⏸️ ระงับบัญชี
            </button>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Info --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Basic Information --}}
            <div class="rounded-lg overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white">ข้อมูลพื้นฐาน</h2>
                </div>

                <div class="p-6 space-y-4">
                    <div class="flex items-center gap-4">
                        @if($developer->avatar_url)
                            <img src="{{ $developer->avatar_url }}"
                                 alt="{{ $developer->display_name }}"
                                 class="w-24 h-24 rounded-full object-cover">
                        @else
                            <div class="w-24 h-24 rounded-full flex items-center justify-center text-white font-bold text-3xl bg-tr-navy">
                                {{ strtoupper(substr($developer->display_name, 0, 1)) }}
                            </div>
                        @endif

                        <div class="flex-1">
                            <h3 class="text-2xl font-bold text-tr-ink">
                                {{ $developer->display_name }}
                            </h3>
                            <p class="text-tr-muted">{{ $developer->user->name }}</p>
                            <p class="text-sm text-tr-muted">
                                สมัครเมื่อ {{ $developer->created_at->format('d/m/Y H:i') }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-6">
                        <div class="border-l-4 border-tr-info pl-4">
                            <div class="text-sm text-tr-muted">อีเมล</div>
                            <div class="font-medium text-tr-ink">{{ $developer->email }}</div>
                        </div>

                        @if($developer->phone)
                            <div class="border-l-4 border-tr-success pl-4">
                                <div class="text-sm text-tr-muted">เบอร์โทร</div>
                                <div class="font-medium text-tr-ink">{{ $developer->phone }}</div>
                            </div>
                        @endif

                        @if($developer->line_id)
                            <div class="border-l-4 border-tr-success pl-4">
                                <div class="text-sm text-tr-muted">LINE ID</div>
                                <div class="font-medium text-tr-ink">{{ $developer->line_id }}</div>
                            </div>
                        @endif

                        @if($developer->facebook_profile)
                            <div class="border-l-4 border-tr-info pl-4">
                                <div class="text-sm text-tr-muted">Facebook</div>
                                <a href="{{ $developer->facebook_profile }}"
                                   target="_blank"
                                   class="font-medium text-tr-info hover:underline">
                                    ดูโปรไฟล์ →
                                </a>
                            </div>
                        @endif
                    </div>

                    @if($developer->bio)
                        <div class="mt-6 p-4 rounded-lg bg-tr-sunken">
                            <div class="text-sm font-medium text-tr-muted mb-2">ประวัติ/ผลงาน</div>
                            <p class="text-tr-ink whitespace-pre-wrap">{{ $developer->bio }}</p>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Company/Business Info --}}
            @if($developer->company_name || $developer->company_address || $developer->tax_id)
                <div class="rounded-lg overflow-hidden bg-tr-surface">
                    <div class="px-6 py-4 bg-tr-navy">
                        <h2 class="text-xl font-bold text-white">ข้อมูลบริษัท/ธุรกิจ</h2>
                    </div>

                    <div class="p-6 space-y-4">
                        @if($developer->company_name)
                            <div class="border-l-4 border-tr-gold-line pl-4">
                                <div class="text-sm text-tr-muted">ชื่อบริษัท</div>
                                <div class="font-medium text-tr-ink">{{ $developer->company_name }}</div>
                            </div>
                        @endif

                        @if($developer->tax_id)
                            <div class="border-l-4 border-tr-gold-line pl-4">
                                <div class="text-sm text-tr-muted">เลขประจำตัวผู้เสียภาษี</div>
                                <div class="font-medium text-tr-ink">{{ $developer->tax_id }}</div>
                            </div>
                        @endif

                        @if($developer->company_address)
                            <div class="border-l-4 border-tr-gold-line pl-4">
                                <div class="text-sm text-tr-muted">ที่อยู่บริษัท</div>
                                <div class="font-medium text-tr-ink whitespace-pre-wrap">{{ $developer->company_address }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- KYC Documents --}}
            <div class="rounded-lg overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white">เอกสาร KYC</h2>
                </div>

                <div class="p-6">
                    @if($developer->id_card_image)
                        <div class="border-2 border-tr-border rounded-lg p-4">
                            <div class="text-sm font-medium text-tr-muted mb-3">บัตรประชาชน/Passport</div>
                            <img src="{{ Storage::url($developer->id_card_image) }}"
                                 alt="ID Card"
                                 class="max-w-full h-auto rounded cursor-pointer"
                                 onclick="window.open('{{ Storage::url($developer->id_card_image) }}', '_blank')">
                            <p class="text-xs text-tr-muted mt-2">คลิกเพื่อดูรูปขนาดเต็ม</p>
                        </div>
                    @else
                        <div class="text-center py-8 text-tr-muted">
                            ไม่มีเอกสาร KYC
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            {{-- Status Card --}}
            <div class="rounded-lg p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4">สถานะ</h3>

                @php
                    $statusConfig = [
                        'pending' => [
                            'class' => 'text-tr-warning border-tr-warning bg-tr-warning-soft',
                            'icon' => '⏳',
                            'text' => 'รออนุมัติ'
                        ],
                        'approved' => [
                            'class' => 'text-tr-success border-tr-success bg-tr-success-soft',
                            'icon' => '✅',
                            'text' => 'อนุมัติแล้ว'
                        ],
                        'rejected' => [
                            'class' => 'text-tr-danger border-tr-danger bg-tr-danger-soft',
                            'icon' => '❌',
                            'text' => 'ปฏิเสธ'
                        ],
                        'suspended' => [
                            'class' => 'text-tr-ink border-tr-border bg-tr-sunken',
                            'icon' => '⏸️',
                            'text' => 'ระงับ'
                        ],
                    ];
                    $config = $statusConfig[$developer->status] ?? $statusConfig['pending'];
                @endphp

                <div class="border-l-4 {{ $config['class'] }} p-4 rounded">
                    <div class="text-3xl mb-2">{{ $config['icon'] }}</div>
                    <div class="font-bold text-lg">{{ $config['text'] }}</div>
                </div>

                @if($developer->approved_at)
                    <div class="mt-4 text-sm text-tr-muted">
                        อนุมัติเมื่อ: {{ $developer->approved_at->format('d/m/Y H:i') }}
                    </div>
                @endif
            </div>

            {{-- Commission Rate --}}
            <div class="rounded-lg p-6 text-white bg-tr-navy">
                <h3 class="font-bold mb-2">อัตราค่าคอมมิชชั่น</h3>
                <div class="text-4xl font-bold">{{ number_format($developer->commission_rate, 2) }}%</div>
                <p class="text-sm opacity-90 mt-2">นักพัฒนาได้รับจากการขาย</p>
            </div>

            {{-- Stats --}}
            <div class="rounded-lg p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4">สถิติ</h3>

                <div class="space-y-3">
                    <div class="flex justify-between items-center pb-3 border-b border-tr-border">
                        <span class="text-tr-muted">จำนวนสินค้า</span>
                        <span class="font-bold text-tr-ink">0</span>
                    </div>
                    <div class="flex justify-between items-center pb-3 border-b border-tr-border">
                        <span class="text-tr-muted">ยอดขายรวม</span>
                        <span class="font-bold text-tr-ink">฿0.00</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-tr-muted">รายได้รวม</span>
                        <span class="font-bold text-tr-success">฿0.00</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Approve Modal --}}
    <div x-show="showApproveModal"
         x-cloak
         class="fixed inset-0 bg-opacity-50 flex items-center justify-center z-50 bg-tr-navy"
         @click.self="showApproveModal = false">
        <div class="rounded-lg max-w-md w-full mx-4 bg-tr-surface">
            <div class="px-6 py-4 rounded-t-lg bg-tr-success-fill">
                <h3 class="text-xl font-bold text-white">✅ ยืนยันการอนุมัติ</h3>
            </div>

            <form method="POST" action="{{ route('admin.developers.approve', $developer) }}" class="p-6">
                @csrf
                <p class="text-tr-muted mb-6">
                    คุณต้องการอนุมัติบัญชีนักพัฒนาของ <strong>{{ $developer->display_name }}</strong> ใช่หรือไม่?
                </p>

                <div class="flex justify-end gap-3">
                    <button type="button"
                            @click="showApproveModal = false"
                            class="px-4 py-2 hover:bg-tr-sunken rounded transition bg-tr-surface border border-tr-border text-tr-ink">
                        ยกเลิก
                    </button>
                    <button type="submit"
                            class="px-4 py-2 hover:opacity-90 text-white rounded transition bg-tr-success-fill">
                        ยืนยันการอนุมัติ
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Reject Modal --}}
    <div x-show="showRejectModal"
         x-cloak
         class="fixed inset-0 bg-opacity-50 flex items-center justify-center z-50 bg-tr-navy"
         @click.self="showRejectModal = false">
        <div class="rounded-lg max-w-md w-full mx-4 bg-tr-surface">
            <div class="px-6 py-4 rounded-t-lg bg-tr-danger-fill">
                <h3 class="text-xl font-bold text-white">❌ ยืนยันการปฏิเสธ</h3>
            </div>

            <form method="POST" action="{{ route('admin.developers.reject', $developer) }}" class="p-6">
                @csrf
                <p class="text-tr-muted mb-4">
                    คุณต้องการปฏิเสธบัญชีนักพัฒนาของ <strong>{{ $developer->display_name }}</strong> ใช่หรือไม่?
                </p>

                <div class="mb-6">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        เหตุผลในการปฏิเสธ
                    </label>
                    <textarea name="reason"
                              x-model="rejectReason"
                              rows="4"
                              required
                              class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line"
                              placeholder="กรุณาระบุเหตุผล..."></textarea>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="button"
                            @click="showRejectModal = false"
                            class="px-4 py-2 hover:bg-tr-sunken rounded transition bg-tr-surface border border-tr-border text-tr-ink">
                        ยกเลิก
                    </button>
                    <button type="submit"
                            class="px-4 py-2 hover:opacity-90 text-white rounded transition bg-tr-danger-fill">
                        ยืนยันการปฏิเสธ
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Suspend Modal --}}
    <div x-show="showSuspendModal"
         x-cloak
         class="fixed inset-0 bg-opacity-50 flex items-center justify-center z-50 bg-tr-navy"
         @click.self="showSuspendModal = false">
        <div class="rounded-lg max-w-md w-full mx-4 bg-tr-surface">
            <div class="px-6 py-4 rounded-t-lg bg-tr-warning-fill">
                <h3 class="text-xl font-bold text-white">⏸️ ยืนยันการระงับบัญชี</h3>
            </div>

            <form method="POST" action="{{ route('admin.developers.suspend', $developer) }}" class="p-6">
                @csrf
                <p class="text-tr-muted mb-4">
                    คุณต้องการระงับบัญชีนักพัฒนาของ <strong>{{ $developer->display_name }}</strong> ใช่หรือไม่?
                </p>

                <div class="mb-6">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        เหตุผลในการระงับ
                    </label>
                    <textarea name="reason"
                              x-model="suspendReason"
                              rows="4"
                              required
                              class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line"
                              placeholder="กรุณาระบุเหตุผล..."></textarea>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="button"
                            @click="showSuspendModal = false"
                            class="px-4 py-2 hover:bg-tr-sunken rounded transition bg-tr-surface border border-tr-border text-tr-ink">
                        ยกเลิก
                    </button>
                    <button type="submit"
                            class="px-4 py-2 hover:opacity-90 text-white rounded transition bg-tr-warning-fill">
                        ยืนยันการระงับ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    [x-cloak] { display: none !important; }
</style>
@endsection
