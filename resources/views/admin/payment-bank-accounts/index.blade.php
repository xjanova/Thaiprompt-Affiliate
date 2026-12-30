@extends('layouts.admin-royal')

@section('title', 'บัญชีธนาคาร & SMS Payment')

@section('content')
<x-royal.page-header title="บัญชีธนาคาร & SMS Payment" icon="fa-building-columns" sub="จัดการบัญชีรับชำระเงิน, PromptPay และ SMS Checker">
    <a href="{{ route('admin.payment-bank-accounts.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบัญชี</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'บัญชีทั้งหมด', 'value' => $stats['total'], 'icon' => 'fa-building-columns'],
        ['label' => 'เปิดใช้งาน', 'value' => $stats['active'], 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'SMS Checker', 'value' => $stats['sms_enabled'], 'icon' => 'fa-mobile-screen', 'tone' => 'info'],
        ['label' => 'PromptPay', 'value' => $stats['promptpay'], 'icon' => 'fa-qrcode'],
    ]" />

    @if($silentIds)
        <x-royal.alert tone="warning" title="มี {{ count($silentIds) }} บัญชีที่เงินเข้าแล้วเว็บอาจไม่เห็น">
            หยิบมือถือที่ลง SMS Checker แล้วเช็กว่าเครื่องเปิดอยู่และมีเน็ต ได้รับ SMS หรือแจ้งเตือนแอปธนาคารของบัญชีนั้น
            และเปิดตรวจจับแจ้งเตือนธนาคารในแอปแล้ว ระหว่างนี้หน้าชำระเงินจะขอสลิปจากลูกค้าถ้าไม่มีเครื่องไหนได้ยินบัญชีนั้น
            บัญชีที่ไม่ได้ใช้รับเงินแล้วให้ปิด SMS Checker หรือปิดบัญชี
        </x-royal.alert>
    @endif

    {{-- รายการบัญชีธนาคาร --}}
    <section class="tr-card">
        @include('admin.payment-gateways._tabs')
        <div class="tr-table-wrap">
            <table class="tr-table">
                @if($accounts->count() > 0)
                    <thead>
                        <tr>
                            <th>ธนาคาร</th>
                            <th>บัญชี</th>
                            <th>ช่องทาง</th>
                            <th>สถานะ</th>
                            <th class="act">จัดการ</th>
                        </tr>
                    </thead>
                @endif
                <tbody>
                    @forelse($accounts as $account)
                        <tr class="{{ !$account->is_active ? 'text-tr-muted' : '' }}">
                            <td data-label="ธนาคาร">
                                <span>
                                    <b>{{ $account->bank_name }}</b>
                                    @if($account->is_default)
                                        <x-royal.status tone="warning" icon="fa-star" label="หลัก" />
                                    @endif
                                    <span class="sub tr-code">{{ $account->bank_code }}</span>
                                </span>
                            </td>
                            <td data-label="บัญชี">
                                <span>{{ $account->account_name }}
                                    <span class="block tr-num">{{ $account->account_number }}</span>
                                    @if($account->branch)
                                        <span class="sub">สาขา {{ $account->branch }}</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="ช่องทาง">
                                <span>
                                    @if($account->hasPromptpay())
                                        <span class="block"><i class="fas fa-qrcode text-tr-gold-ink" aria-hidden="true"></i> PromptPay: <span class="tr-num">{{ $account->masked_promptpay_id }}</span></span>
                                    @endif
                                    @if($account->sms_checker_enabled)
                                        <span class="block"><i class="fas fa-mobile-screen text-tr-gold-ink" aria-hidden="true"></i> SMS Checker</span>
                                    @endif
                                    @if($account->qr_image)
                                        <span class="block"><i class="fas fa-image text-tr-gold-ink" aria-hidden="true"></i> QR Code</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="สถานะ">
                                @if($account->is_active)
                                    <x-royal.status tone="success" icon="fa-circle-check" label="เปิดใช้งาน" />
                                @else
                                    <x-royal.status tone="neutral" icon="fa-circle-minus" label="ปิดใช้งาน" />
                                @endif
                                @include('admin.payment-bank-accounts._listening', ['watch' => $listening->get($account->id)])
                            </td>
                            <td class="act">
                                @if(!$account->is_default && $account->is_active)
                                    <form method="POST" action="{{ route('admin.payment-bank-accounts.set-default', $account) }}" class="inline-block">
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-star" aria-hidden="true"></i> ตั้งหลัก</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.payment-bank-accounts.toggle', $account) }}" class="inline-block">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm {{ $account->is_active ? '' : 'tr-btn-success' }}">
                                        <i class="fas fa-power-off" aria-hidden="true"></i> {{ $account->is_active ? 'ปิด' : 'เปิด' }}
                                    </button>
                                </form>
                                <a href="{{ route('admin.payment-bank-accounts.edit', $account) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                <form method="POST" action="{{ route('admin.payment-bank-accounts.destroy', $account) }}" class="inline-block"
                                      data-confirm="ต้องการลบบัญชีนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="full">
                                <x-royal.empty icon="fa-building-columns" title="ยังไม่มีบัญชีธนาคาร">
                                    <a href="{{ route('admin.payment-bank-accounts.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบัญชีธนาคารตอนนี้</a>
                                </x-royal.empty>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- อุปกรณ์ SMS Checker --}}
    <x-royal.card title="อุปกรณ์ SMS Checker" icon="fa-mobile-screen">
        <x-slot:actions>
            <a href="{{ route('admin.smschecker.devices') }}" class="tr-btn tr-btn-sm">จัดการอุปกรณ์ <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </x-slot:actions>

        @if($smsDevices->count() > 0)
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                @foreach($smsDevices as $device)
                    <div class="flex items-center gap-3 p-3 rounded-xl border border-tr-border">
                        <i class="fas fa-mobile-screen text-xl text-tr-gold-ink" aria-hidden="true"></i>
                        <div class="flex-1 min-w-0">
                            <p class="m-0 font-medium truncate">{{ $device->device_name ?? $device->device_id }}</p>
                            <p class="m-0 flex flex-wrap items-center gap-2 tr-hint">
                                <x-royal.status tone="success" icon="fa-circle-check" label="ใช้งาน" />
                                @if($device->last_active_at)
                                    <span>{{ $device->last_active_at->diffForHumans() }}</span>
                                @endif
                            </p>
                        </div>
                        <a href="{{ route('admin.smschecker.device-show', $device) }}" class="tr-btn tr-btn-sm"><i class="fas fa-qrcode" aria-hidden="true"></i> QR</a>
                    </div>
                @endforeach
            </div>
        @else
            <x-royal.empty icon="fa-mobile-screen" title="ยังไม่มีอุปกรณ์ SMS Checker ที่ active">
                <a href="{{ route('admin.smschecker.device-create') }}" class="tr-btn"><i class="fas fa-plus" aria-hidden="true"></i> สร้างอุปกรณ์ใหม่</a>
            </x-royal.empty>
        @endif

        {{-- คำอธิบาย SMS Checker --}}
        <x-royal.alert class="mt-4" title="ทำไมต้องใช้ SMS Checker?">
            SMS Checker เป็นแอพ Android ที่ตรวจจับ SMS จากธนาคาร เมื่อลูกค้าโอนเงินเข้าบัญชี
            ระบบจะจับคู่ยอดเงินอัตโนมัติ ไม่ต้องรอแอดมินยืนยัน
            ยอดโอนจะมีจุดทศนิยม (เช่น ฿500.37) เพื่อระบุรายการได้อย่างแม่นยำ
        </x-royal.alert>
    </x-royal.card>

    {{-- คำอธิบายลูกค้า --}}
    <x-royal.card title="ข้อความอธิบายลูกค้า" icon="fa-lightbulb">
        <p class="tr-help mt-0 mb-3">ข้อความนี้จะแสดงให้ลูกค้าเห็นในหน้าชำระเงิน อธิบายว่าทำไมยอดโอนมีจุดทศนิยม</p>
        @include('components.sms-payment-explanation')
    </x-royal.card>
</div>
@endsection
