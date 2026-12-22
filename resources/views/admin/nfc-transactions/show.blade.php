@extends('layouts.admin-royal')

@section('title', 'รายละเอียดธุรกรรม NFC')

@section('content')
@php $tx = $nfcTransaction; @endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="รายละเอียดธุรกรรม NFC" icon="fa-receipt" :sub="'ธุรกรรม #'.$tx->id" :back="route('admin.nfc-transactions.index')" class="!mb-0">
        @include('admin.nfc._tx-status')
    </x-royal.page-header>

    @if($tx->error_message)
        <x-royal.alert tone="danger"><b>ข้อความข้อผิดพลาด:</b> {{ $tx->error_message }}</x-royal.alert>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ข้อมูลธุรกรรม" icon="fa-receipt" class="xl:col-span-2">
            <dl class="tr-dl">
                <div><dt>รหัสธุรกรรม</dt><dd><span class="tr-code break-all">{{ $tx->transaction_id }}</span></dd></div>
                @if($tx->receipt_number)<div><dt>เลขที่ใบเสร็จ</dt><dd><span class="tr-code">{{ $tx->receipt_number }}</span></dd></div>@endif
                <div><dt>ประเภทธุรกรรม</dt><dd>@include('admin.nfc._tx-type')</dd></div>
                <div><dt>จำนวนเงิน</dt><dd>@include('admin.nfc._tx-amount')</dd></div>
                <div><dt>ยอดก่อนทำรายการ</dt><dd>฿{{ number_format($tx->balance_before, 2) }}</dd></div>
                <div><dt>ยอดหลังทำรายการ</dt><dd>฿{{ number_format($tx->balance_after, 2) }}</dd></div>
                @if($tx->description)<div><dt>รายละเอียด</dt><dd>{{ $tx->description }}</dd></div>@endif
                @if($tx->status_message)<div><dt>ข้อความสถานะ</dt><dd>{{ $tx->status_message }}</dd></div>@endif
                @if($tx->notes)<div><dt>หมายเหตุ</dt><dd>{{ $tx->notes }}</dd></div>@endif
                <div><dt>วันที่สร้าง</dt><dd>{{ $tx->created_at->format('d/m/Y H:i:s') }}</dd></div>
                @if($tx->completed_at)<div><dt>วันที่สำเร็จ</dt><dd>{{ $tx->completed_at->format('d/m/Y H:i:s') }}</dd></div>@endif
                @if($tx->failed_at)<div><dt>วันที่ล้มเหลว</dt><dd>{{ $tx->failed_at->format('d/m/Y H:i:s') }}</dd></div>@endif
                @if($tx->paymentTransaction)<div><dt>Payment Transaction</dt><dd>#{{ $tx->payment_transaction_id }}</dd></div>@endif
                @if($tx->walletTransaction)<div><dt>Wallet Transaction</dt><dd>#{{ $tx->wallet_transaction_id }}</dd></div>@endif
            </dl>
        </x-royal.card>

        <div class="space-y-4 md:space-y-5">
            @if($tx->nfcCard)
                <x-royal.card title="บัตร NFC" icon="fa-credit-card">
                    <b class="tr-code block">{{ $tx->nfcCard->card_number }}</b>
                    @if($tx->nfcCard->card_name)<span class="block">{{ $tx->nfcCard->card_name }}</span>@endif
                    <a href="{{ route('admin.nfc-cards.show', $tx->nfcCard) }}" class="tr-btn tr-btn-block mt-3"><i class="fas fa-eye" aria-hidden="true"></i> ดูข้อมูลบัตร</a>
                </x-royal.card>
            @endif
            @if($tx->user)
                <x-royal.card title="ผู้ใช้" icon="fa-user">
                    <b class="block">{{ $tx->user->name }}</b><span class="tr-hint block break-all">{{ $tx->user->email }}</span>
                    <a href="{{ route('admin.users.show', $tx->user) }}" class="tr-btn tr-btn-block mt-3"><i class="fas fa-eye" aria-hidden="true"></i> ดูข้อมูลผู้ใช้</a>
                </x-royal.card>
            @endif
            @if($tx->nfcReader)
                <x-royal.card title="เครื่องอ่าน NFC" icon="fa-tower-broadcast">
                    <b class="block">{{ $tx->nfcReader->name }}</b>
                    @if($tx->nfcReader->location)<span class="tr-hint block">{{ $tx->nfcReader->location }}</span>@endif
                    <a href="{{ route('admin.nfc-readers.show', $tx->nfcReader) }}" class="tr-btn tr-btn-block mt-3"><i class="fas fa-eye" aria-hidden="true"></i> ดูข้อมูลเครื่องอ่าน</a>
                </x-royal.card>
            @endif
        </div>

        @if($tx->location || $tx->ip_address || $tx->user_agent || $tx->device_info)
            <x-royal.card title="สถานที่และอุปกรณ์" icon="fa-location-dot" class="xl:col-span-2">
                <dl class="tr-dl">
                    @if($tx->location)<div><dt>สถานที่</dt><dd>{{ $tx->location }}</dd></div>@endif
                    @if($tx->ip_address)<div><dt>IP Address</dt><dd><span class="tr-code">{{ $tx->ip_address }}</span></dd></div>@endif
                    @if($tx->user_agent)<div><dt>User Agent</dt><dd class="break-all">{{ $tx->user_agent }}</dd></div>@endif
                </dl>
                @if($tx->device_info)
                    <p class="tr-label mt-3 mb-1">ข้อมูลอุปกรณ์</p>
                    <pre class="tr-code block whitespace-pre-wrap break-all m-0">{{ json_encode($tx->device_info, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                @endif
            </x-royal.card>
        @endif

        @if($tx->encryption_verified || $tx->verification_signature)
            <x-royal.card title="ความปลอดภัยและการตรวจสอบ" icon="fa-shield-halved">
                @if($tx->encryption_verified)<x-royal.status tone="success" icon="fa-circle-check" label="ตรวจสอบการเข้ารหัสแล้ว" />
                @else<x-royal.status tone="neutral" icon="fa-circle-xmark" label="ยังไม่ได้ตรวจสอบการเข้ารหัส" />@endif
                @if($tx->verification_attempts)<p class="tr-hint">พยายาม {{ $tx->verification_attempts }} ครั้ง</p>@endif
                @if($tx->verification_signature)<p class="tr-label mt-3 mb-1">ลายเซ็นการตรวจสอบ</p><span class="tr-code block break-all">{{ $tx->verification_signature }}</span>@endif
                @if($tx->card_data_hash)<p class="tr-label mt-3 mb-1">Hash ข้อมูลบัตร</p><span class="tr-code block break-all">{{ $tx->card_data_hash }}</span>@endif
            </x-royal.card>
        @endif

        @if($tx->metadata)
            <x-royal.card title="ข้อมูลเพิ่มเติม (Metadata)" icon="fa-database" class="xl:col-span-2">
                <pre class="tr-code block whitespace-pre-wrap break-all m-0">{{ json_encode($tx->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
            </x-royal.card>
        @endif
    </div>
</div>
@endsection
