{{--
    NFC Transaction Detail - Admin Panel

    หน้าแสดงรายละเอียดธุรกรรม NFC
    - ข้อมูลธุรกรรมครบถ้วน
    - ข้อมูลบัตร NFC และผู้ใช้
    - ข้อมูลเครื่องอ่านและสถานที่
    - รายละเอียดการชำระเงิน
    - ข้อมูลทางเทคนิค (IP, Device, Metadata)

    @version 3.0.0
    @since 2025-11-23
--}}

@extends('layouts.admin-v3')

@section('title', 'รายละเอียดธุรกรรม NFC')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="mb-8">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">
                    📜 รายละเอียดธุรกรรม NFC
                </h1>
                <p class="text-tr-muted mt-2">
                    ข้อมูลธุรกรรม #{{ $nfcTransaction->id }}
                </p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('admin.nfc-transactions.index') }}"
                   class="px-6 py-3 text-tr-ink rounded-xl transition-all duration-300 border border-tr-border bg-tr-surface">
                    <i class="fas fa-arrow-left mr-2"></i>
                    กลับรายการ
                </a>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Content --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Transaction Overview --}}
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center gap-2">
                        <i class="fas fa-receipt"></i>
                        ข้อมูลธุรกรรม
                    </h2>
                </div>

                <div class="p-6 space-y-4">
                    {{-- Transaction ID --}}
                    <div class="flex justify-between items-start border-b border-tr-border pb-4">
                        <div class="flex-1">
                            <p class="text-sm text-tr-muted mb-1">Transaction ID</p>
                            <p class="text-lg font-mono font-bold text-tr-ink">{{ $nfcTransaction->transaction_id }}</p>
                        </div>
                        <div class="flex-shrink-0">
                            @php
                                $statusConfig = [
                                    'pending' => ['color' => 'yellow', 'icon' => 'fa-clock', 'label' => 'รอดำเนินการ'],
                                    'processing' => ['color' => 'blue', 'icon' => 'fa-spinner', 'label' => 'กำลังดำเนินการ'],
                                    'completed' => ['color' => 'green', 'icon' => 'fa-check-circle', 'label' => 'สำเร็จ'],
                                    'failed' => ['color' => 'red', 'icon' => 'fa-times-circle', 'label' => 'ล้มเหลว'],
                                    'cancelled' => ['color' => 'gray', 'icon' => 'fa-ban', 'label' => 'ยกเลิก'],
                                    'refunded' => ['color' => 'purple', 'icon' => 'fa-undo-alt', 'label' => 'คืนเงินแล้ว'],
                                ];
                                $statusConf = $statusConfig[$nfcTransaction->status] ?? ['color' => 'gray', 'icon' => 'fa-question', 'label' => $nfcTransaction->status];
                            @endphp
                            <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-bold bg-{{ $statusConf['color'] }}-100  dark:bg-{{ $statusConf['color'] }}-900/30  text-{{ $statusConf['color'] }}-700  dark:text-{{ $statusConf['color'] }}-400 ">
                                <i class="fas {{ $statusConf['icon'] }}"></i>
                                {{ $statusConf['label'] }}
                            </span>
                        </div>
                    </div>

                    {{-- Receipt Number --}}
                    @if($nfcTransaction->receipt_number)
                        <div class="border-b border-tr-border pb-4">
                            <p class="text-sm text-tr-muted mb-1">เลขที่ใบเสร็จ</p>
                            <p class="text-lg font-mono font-semibold text-tr-ink">{{ $nfcTransaction->receipt_number }}</p>
                        </div>
                    @endif

                    {{-- Type & Amount --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 border-b border-tr-border pb-4">
                        <div>
                            <p class="text-sm text-tr-muted mb-1">ประเภทธุรกรรม</p>
                            @php
                                $typeConfig = [
                                    'payment' => ['icon' => 'fa-shopping-cart', 'color' => 'blue', 'label' => 'ชำระเงิน'],
                                    'topup' => ['icon' => 'fa-plus-circle', 'color' => 'green', 'label' => 'เติมเงิน'],
                                    'refund' => ['icon' => 'fa-undo', 'color' => 'yellow', 'label' => 'คืนเงิน'],
                                    'transfer' => ['icon' => 'fa-exchange-alt', 'color' => 'purple', 'label' => 'โอนเงิน'],
                                    'verification' => ['icon' => 'fa-check-circle', 'color' => 'teal', 'label' => 'ยืนยันบัตร'],
                                ];
                                $typeConf = $typeConfig[$nfcTransaction->type] ?? ['icon' => 'fa-question', 'color' => 'gray', 'label' => $nfcTransaction->type];
                            @endphp
                            <span class="inline-flex items-center gap-2 px-3 py-2 rounded-lg text-sm font-bold bg-{{ $typeConf['color'] }}-100  dark:bg-{{ $typeConf['color'] }}-900/30  text-{{ $typeConf['color'] }}-700  dark:text-{{ $typeConf['color'] }}-400 ">
                                <i class="fas {{ $typeConf['icon'] }}"></i>
                                {{ $typeConf['label'] }}
                            </span>
                        </div>
                        <div>
                            <p class="text-sm text-tr-muted mb-1">จำนวนเงิน</p>
                            <p class="text-2xl font-bold {{ in_array($nfcTransaction->type, ['payment']) ? 'text-tr-danger' : 'text-tr-success' }}">
                                {{ in_array($nfcTransaction->type, ['payment']) ? '-' : '+' }}฿{{ number_format($nfcTransaction->amount, 2) }}
                            </p>
                        </div>
                    </div>

                    {{-- Balance --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 border-b border-tr-border pb-4">
                        <div>
                            <p class="text-sm text-tr-muted mb-1">ยอดคงเหลือก่อนทำรายการ</p>
                            <p class="text-lg font-semibold text-tr-ink">฿{{ number_format($nfcTransaction->balance_before, 2) }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-tr-muted mb-1">ยอดคงเหลือหลังทำรายการ</p>
                            <p class="text-lg font-semibold text-tr-ink">฿{{ number_format($nfcTransaction->balance_after, 2) }}</p>
                        </div>
                    </div>

                    {{-- Description --}}
                    @if($nfcTransaction->description)
                        <div class="border-b border-tr-border pb-4">
                            <p class="text-sm text-tr-muted mb-1">รายละเอียด</p>
                            <p class="text-tr-ink">{{ $nfcTransaction->description }}</p>
                        </div>
                    @endif

                    {{-- Status Message --}}
                    @if($nfcTransaction->status_message)
                        <div class="border-b border-tr-border pb-4">
                            <p class="text-sm text-tr-muted mb-1">ข้อความสถานะ</p>
                            <p class="text-tr-ink">{{ $nfcTransaction->status_message }}</p>
                        </div>
                    @endif

                    {{-- Error Message --}}
                    @if($nfcTransaction->error_message)
                        <div class="border border-tr-danger rounded-lg p-4 bg-tr-danger-soft">
                            <p class="text-sm text-tr-danger font-medium mb-1">
                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                ข้อความข้อผิดพลาด
                            </p>
                            <p class="text-tr-danger">{{ $nfcTransaction->error_message }}</p>
                        </div>
                    @endif

                    {{-- Notes --}}
                    @if($nfcTransaction->notes)
                        <div class="border border-tr-info rounded-lg p-4 bg-tr-info-soft">
                            <p class="text-sm text-tr-info font-medium mb-1">
                                <i class="fas fa-sticky-note mr-1"></i>
                                หมายเหตุ
                            </p>
                            <p class="text-tr-info">{{ $nfcTransaction->notes }}</p>
                        </div>
                    @endif

                    {{-- Timestamps --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4">
                        <div>
                            <p class="text-sm text-tr-muted mb-1">วันที่สร้าง</p>
                            <p class="text-tr-ink">
                                <i class="fas fa-calendar mr-1"></i>
                                {{ $nfcTransaction->created_at->format('d/m/Y H:i:s') }}
                            </p>
                        </div>
                        @if($nfcTransaction->completed_at)
                            <div>
                                <p class="text-sm text-tr-muted mb-1">วันที่สำเร็จ</p>
                                <p class="text-tr-success">
                                    <i class="fas fa-check-circle mr-1"></i>
                                    {{ $nfcTransaction->completed_at->format('d/m/Y H:i:s') }}
                                </p>
                            </div>
                        @endif
                        @if($nfcTransaction->failed_at)
                            <div>
                                <p class="text-sm text-tr-muted mb-1">วันที่ล้มเหลว</p>
                                <p class="text-tr-danger">
                                    <i class="fas fa-times-circle mr-1"></i>
                                    {{ $nfcTransaction->failed_at->format('d/m/Y H:i:s') }}
                                </p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Location & Device Info --}}
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-xl font-bold text-white flex items-center gap-2">
                        <i class="fas fa-map-marker-alt"></i>
                        ข้อมูลสถานที่และอุปกรณ์
                    </h2>
                </div>

                <div class="p-6 space-y-4">
                    @if($nfcTransaction->location)
                        <div class="border-b border-tr-border pb-4">
                            <p class="text-sm text-tr-muted mb-1">สถานที่</p>
                            <p class="text-tr-ink">
                                <i class="fas fa-map-marker-alt text-tr-danger mr-2"></i>
                                {{ $nfcTransaction->location }}
                            </p>
                        </div>
                    @endif

                    @if($nfcTransaction->ip_address)
                        <div class="border-b border-tr-border pb-4">
                            <p class="text-sm text-tr-muted mb-1">IP Address</p>
                            <p class="text-tr-ink font-mono">{{ $nfcTransaction->ip_address }}</p>
                        </div>
                    @endif

                    @if($nfcTransaction->user_agent)
                        <div class="border-b border-tr-border pb-4">
                            <p class="text-sm text-tr-muted mb-1">User Agent</p>
                            <p class="text-tr-ink text-sm break-all">{{ $nfcTransaction->user_agent }}</p>
                        </div>
                    @endif

                    @if($nfcTransaction->device_info)
                        <div>
                            <p class="text-sm text-tr-muted mb-2">ข้อมูลอุปกรณ์</p>
                            <div class="rounded-lg p-4 bg-tr-sunken">
                                <pre class="text-xs text-tr-ink overflow-x-auto">{{ json_encode($nfcTransaction->device_info, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Security & Verification --}}
            @if($nfcTransaction->encryption_verified || $nfcTransaction->verification_signature)
                <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                    <div class="px-6 py-4 bg-tr-navy">
                        <h2 class="text-xl font-bold text-white flex items-center gap-2">
                            <i class="fas fa-shield-alt"></i>
                            ความปลอดภัยและการตรวจสอบ
                        </h2>
                    </div>

                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-tr-border pb-4">
                            <div>
                                <p class="text-sm text-tr-muted mb-1">การเข้ารหัสถูกตรวจสอบ</p>
                                <p class="text-lg font-semibold {{ $nfcTransaction->encryption_verified ? 'text-tr-success' : 'text-tr-muted' }}">
                                    <i class="fas fa-{{ $nfcTransaction->encryption_verified ? 'check-circle' : 'times-circle' }} mr-2"></i>
                                    {{ $nfcTransaction->encryption_verified ? 'ตรวจสอบแล้ว' : 'ยังไม่ได้ตรวจสอบ' }}
                                </p>
                            </div>
                            @if($nfcTransaction->verification_attempts)
                                <div class="text-right">
                                    <p class="text-sm text-tr-muted mb-1">จำนวนครั้งที่พยายาม</p>
                                    <p class="text-lg font-semibold text-tr-ink">{{ $nfcTransaction->verification_attempts }}</p>
                                </div>
                            @endif
                        </div>

                        @if($nfcTransaction->verification_signature)
                            <div>
                                <p class="text-sm text-tr-muted mb-2">ลายเซ็นการตรวจสอบ</p>
                                <div class="rounded-lg p-4 bg-tr-sunken">
                                    <p class="text-xs font-mono text-tr-ink break-all">{{ $nfcTransaction->verification_signature }}</p>
                                </div>
                            </div>
                        @endif

                        @if($nfcTransaction->card_data_hash)
                            <div>
                                <p class="text-sm text-tr-muted mb-2">Hash ข้อมูลบัตร</p>
                                <div class="rounded-lg p-4 bg-tr-sunken">
                                    <p class="text-xs font-mono text-tr-ink break-all">{{ $nfcTransaction->card_data_hash }}</p>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Metadata --}}
            @if($nfcTransaction->metadata)
                <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                    <div class="px-6 py-4 bg-tr-navy">
                        <h2 class="text-xl font-bold text-white flex items-center gap-2">
                            <i class="fas fa-database"></i>
                            ข้อมูลเพิ่มเติม (Metadata)
                        </h2>
                    </div>

                    <div class="p-6">
                        <div class="rounded-lg p-4 bg-tr-sunken">
                            <pre class="text-xs text-tr-ink overflow-x-auto">{{ json_encode($nfcTransaction->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Sidebar --}}
        <div class="lg:col-span-1 space-y-6">
            {{-- NFC Card Info --}}
            @if($nfcTransaction->nfcCard)
                <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center gap-2">
                            <i class="fas fa-credit-card"></i>
                            บัตร NFC
                        </h3>
                    </div>

                    <div class="p-6 space-y-4">
                        <div>
                            <p class="text-sm text-tr-muted mb-1">หมายเลขบัตร</p>
                            <p class="text-lg font-mono font-bold text-tr-ink">{{ $nfcTransaction->nfcCard->card_number }}</p>
                        </div>

                        @if($nfcTransaction->nfcCard->card_name)
                            <div>
                                <p class="text-sm text-tr-muted mb-1">ชื่อบัตร</p>
                                <p class="text-tr-ink">{{ $nfcTransaction->nfcCard->card_name }}</p>
                            </div>
                        @endif

                        <div class="pt-4 border-t border-tr-border">
                            <a href="{{ route('admin.nfc-cards.show', $nfcTransaction->nfcCard) }}"
                               class="block text-center px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-eye mr-2"></i>
                                ดูข้อมูลบัตร
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            {{-- User Info --}}
            @if($nfcTransaction->user)
                <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center gap-2">
                            <i class="fas fa-user"></i>
                            ผู้ใช้
                        </h3>
                    </div>

                    <div class="p-6 space-y-4">
                        <div>
                            <p class="text-sm text-tr-muted mb-1">ชื่อ</p>
                            <p class="text-lg font-semibold text-tr-ink">{{ $nfcTransaction->user->name }}</p>
                        </div>

                        @if($nfcTransaction->user->email)
                            <div>
                                <p class="text-sm text-tr-muted mb-1">อีเมล</p>
                                <p class="text-tr-ink">{{ $nfcTransaction->user->email }}</p>
                            </div>
                        @endif

                        <div class="pt-4 border-t border-tr-border">
                            <a href="{{ route('admin.users.show', $nfcTransaction->user) }}"
                               class="block text-center px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-user mr-2"></i>
                                ดูข้อมูลผู้ใช้
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            {{-- NFC Reader Info --}}
            @if($nfcTransaction->nfcReader)
                <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center gap-2">
                            <i class="fas fa-tablet-alt"></i>
                            เครื่องอ่าน NFC
                        </h3>
                    </div>

                    <div class="p-6 space-y-4">
                        <div>
                            <p class="text-sm text-tr-muted mb-1">ชื่อเครื่องอ่าน</p>
                            <p class="text-lg font-semibold text-tr-ink">{{ $nfcTransaction->nfcReader->name }}</p>
                        </div>

                        @if($nfcTransaction->nfcReader->location)
                            <div>
                                <p class="text-sm text-tr-muted mb-1">สถานที่ติดตั้ง</p>
                                <p class="text-tr-ink">{{ $nfcTransaction->nfcReader->location }}</p>
                            </div>
                        @endif

                        <div class="pt-4 border-t border-tr-border">
                            <a href="{{ route('admin.nfc-readers.show', $nfcTransaction->nfcReader) }}"
                               class="block text-center px-4 py-2 hover:opacity-90 text-white rounded-lg transition bg-tr-success-fill">
                                <i class="fas fa-tablet-alt mr-2"></i>
                                ดูข้อมูลเครื่องอ่าน
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Related Transactions --}}
            @if($nfcTransaction->paymentTransaction || $nfcTransaction->walletTransaction)
                <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center gap-2">
                            <i class="fas fa-link"></i>
                            ธุรกรรมที่เกี่ยวข้อง
                        </h3>
                    </div>

                    <div class="p-6 space-y-4">
                        @if($nfcTransaction->paymentTransaction)
                            <div class="border-b border-tr-border pb-4">
                                <p class="text-sm text-tr-muted mb-1">Payment Transaction</p>
                                <p class="text-sm font-mono text-tr-ink">#{{ $nfcTransaction->payment_transaction_id }}</p>
                            </div>
                        @endif

                        @if($nfcTransaction->walletTransaction)
                            <div>
                                <p class="text-sm text-tr-muted mb-1">Wallet Transaction</p>
                                <p class="text-sm font-mono text-tr-ink">#{{ $nfcTransaction->wallet_transaction_id }}</p>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
