@extends('layouts.admin-royal')

@section('title', 'รายละเอียดบัตร NFC')

@section('content')
@php
    $type = ['standard' => ['neutral', 'fa-star', 'มาตรฐาน'], 'premium' => ['info', 'fa-gem', 'พรีเมียม'], 'vip' => ['warning', 'fa-crown', 'วีไอพี']][$nfcCard->card_type] ?? ['neutral', 'fa-credit-card', $nfcCard->card_type];
    $state = ['active' => ['success', 'fa-circle-check', 'ใช้งานอยู่'], 'inactive' => ['neutral', 'fa-circle-xmark', 'ไม่ใช้งาน'], 'blocked' => ['danger', 'fa-ban', 'บล็อก'], 'suspended' => ['warning', 'fa-circle-pause', 'พักการใช้งาน'], 'expired' => ['warning', 'fa-clock', 'หมดอายุ'], 'pending' => ['warning', 'fa-clock', 'รอเปิดใช้งาน']][$nfcCard->status] ?? ['neutral', 'fa-circle', $nfcCard->status];
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="รายละเอียดบัตร NFC" icon="fa-credit-card" :sub="$nfcCard->card_number" :back="route('admin.nfc-cards.index')" class="!mb-0">
        <a href="{{ route('admin.nfc-cards.edit', $nfcCard) }}" class="tr-btn"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
        <a href="{{ route('admin.nfc-cards.topup-form', $nfcCard) }}" class="tr-btn"><i class="fas fa-money-bill-wave" aria-hidden="true"></i> เติมเงิน</a>
        @if(!$nfcCard->is_paired)
            <a href="{{ route('admin.nfc-cards.pair-form', $nfcCard) }}" class="tr-btn"><i class="fas fa-link" aria-hidden="true"></i> จับคู่กับผู้ใช้</a>
        @endif
        <a href="{{ route('admin.nfc-cards.pair-and-write', $nfcCard) }}" class="tr-btn tr-btn-primary"><i class="fas fa-wifi" aria-hidden="true"></i> อ่าน/เขียน NFC</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ยอดเงินคงเหลือ" :value="'฿'.number_format($nfcCard->balance, 2)" icon="fa-wallet"
                     :note="$nfcCard->credit_limit > 0 ? 'วงเงินเครดิต ฿'.number_format($nfcCard->credit_limit, 2) : null" />
        <x-royal.kpi label="ธุรกรรมทั้งหมด" :value="number_format($statistics['total_transactions'] ?? 0)" icon="fa-right-left"
                     :note="'สำเร็จ '.number_format($statistics['completed_transactions'] ?? 0)" />
        <x-royal.kpi label="ใช้จ่ายรวม" :value="'฿'.number_format($statistics['total_spent'] ?? 0, 2)" icon="fa-arrow-up" tone="warning" />
        <x-royal.kpi label="เติมเงินรวม" :value="'฿'.number_format($statistics['total_topped_up'] ?? 0, 2)" icon="fa-arrow-down" tone="success" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ข้อมูลบัตร" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>เลขบัตร</dt><dd><span class="tr-code">{{ $nfcCard->card_number }}</span>
                    <button type="button" class="tr-btn tr-btn-sm ml-2" title="คัดลอก" aria-label="คัดลอกเลขบัตร" x-data
                            @click="navigator.clipboard.writeText(@js($nfcCard->card_number)).then(() => $dispatch('notify', { type: 'success', message: 'คัดลอกแล้ว' }))"><i class="fas fa-copy" aria-hidden="true"></i></button></dd></div>
                <div><dt>ชื่อบัตร</dt><dd>{{ $nfcCard->card_name ?? '-' }}</dd></div>
                <div><dt>ประเภทบัตร</dt><dd><x-royal.status :tone="$type[0]" :icon="$type[1]" :label="$type[2]" /></dd></div>
                <div><dt>สถานะ</dt><dd><x-royal.status :tone="$state[0]" :icon="$state[1]" :label="$state[2]" /></dd></div>
                <div><dt>การจับคู่</dt><dd>@if($nfcCard->is_paired)<x-royal.status tone="info" icon="fa-link" label="จับคู่แล้ว" />@else<x-royal.status tone="neutral" icon="fa-link-slash" label="ยังไม่ได้จับคู่" />@endif</dd></div>
                <div><dt>วันที่ออกบัตร</dt><dd>{{ $nfcCard->created_at->format('d/m/Y H:i') }}</dd></div>
                <div><dt>วันหมดอายุ</dt><dd>
                    @if($nfcCard->expires_at)
                        {{ $nfcCard->expires_at->format('d/m/Y') }} @if($nfcCard->expires_at->isPast())<span class="text-tr-danger"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> หมดอายุแล้ว</span>@endif
                    @else ไม่กำหนด @endif
                </dd></div>
                <div><dt>ใช้งานล่าสุด</dt><dd>{{ $nfcCard->last_used_at ? $nfcCard->last_used_at->format('d/m/Y H:i') : 'ยังไม่เคยใช้งาน' }}</dd></div>
            </dl>
            @if($nfcCard->notes)
                <p class="tr-label mt-3 mb-1"><i class="fas fa-note-sticky text-tr-gold-ink" aria-hidden="true"></i> หมายเหตุ</p>
                <p class="m-0 whitespace-pre-line">{{ $nfcCard->notes }}</p>
            @endif
        </x-royal.card>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="ผู้ถือบัตร" icon="fa-user">
                @if($nfcCard->user)
                    <div class="flex items-center gap-3 mb-3">
                        <span class="w-12 h-12 flex-none grid place-items-center rounded-full border border-tr-gold-line text-tr-gold-ink font-bold">{{ mb_strtoupper(mb_substr($nfcCard->user->name, 0, 1)) }}</span>
                        <span class="min-w-0"><b class="block truncate">{{ $nfcCard->user->name }}</b><span class="tr-hint block truncate">{{ $nfcCard->user->email }}</span></span>
                    </div>
                    <a href="{{ route('admin.users.show', $nfcCard->user) }}" class="tr-btn tr-btn-block"><i class="fas fa-eye" aria-hidden="true"></i> ดูโปรไฟล์ผู้ใช้</a>
                    @if($nfcCard->paired_at)<p class="tr-hint mb-0">จับคู่เมื่อ: {{ $nfcCard->paired_at->format('d/m/Y H:i') }}</p>@endif
                @else
                    <x-royal.empty icon="fa-user-slash" title="บัตรนี้ยังไม่ได้จับคู่กับผู้ใช้">
                        <a href="{{ route('admin.nfc-cards.pair-form', $nfcCard) }}" class="tr-btn"><i class="fas fa-link" aria-hidden="true"></i> จับคู่ตอนนี้</a>
                    </x-royal.empty>
                @endif
            </x-royal.card>

            @if($nfcCard->issuer)
                <x-royal.card title="ผู้ออกบัตร" icon="fa-user-tie">
                    <b class="block">{{ $nfcCard->issuer->name }}</b><span class="tr-hint block">{{ $nfcCard->issuer->email }}</span>
                </x-royal.card>
            @endif
        </div>

        <x-royal.card title="ข้อมูล NFC" icon="fa-wifi">
            <dl class="tr-dl">
                <div><dt>NFC UID</dt><dd>@if($nfcCard->nfc_uid)<span class="tr-code">{{ $nfcCard->nfc_uid }}</span>@else ยังไม่ได้เขียนลงบัตร @endif</dd></div>
                <div><dt>รหัสป้องกันปลอม</dt><dd>@if($nfcCard->anti_counterfeit_code)<x-royal.status tone="success" icon="fa-shield-halved" label="เขียนแล้ว" />@else<x-royal.status tone="neutral" icon="fa-circle-exclamation" label="ยังไม่ได้เขียน" />@endif</dd></div>
                @if($nfcCard->nfc_written_at)<div><dt>เขียนข้อมูลเมื่อ</dt><dd>{{ $nfcCard->nfc_written_at->format('d/m/Y H:i') }}</dd></div>@endif
                @if($nfcCard->card_type_detected)<div><dt>ชนิดชิป NFC</dt><dd>{{ $nfcCard->card_type_detected_label ?? $nfcCard->card_type_detected }}</dd></div>@endif
                <div><dt>สถานะล็อค</dt><dd>@if($nfcCard->is_locked)<x-royal.status tone="danger" icon="fa-lock" label="ล็อคแล้ว" />@else<x-royal.status tone="info" icon="fa-lock-open" label="ปลดล็อค" />@endif</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-clock-rotate-left" flush>
        @if($recentTransactions->isEmpty())
            <x-royal.empty icon="fa-receipt" title="ยังไม่มีธุรกรรม" text="บัตรนี้ยังไม่เคยมีการทำธุรกรรมใดๆ" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>วันที่</th><th>ประเภท</th><th class="num">จำนวน</th><th>สถานะ</th><th class="act">รายละเอียด</th></tr></thead>
                <tbody>
                    @foreach($recentTransactions as $transaction)
                        <tr>
                            <td data-label="วันที่">{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="ประเภท">{{ $transaction->type_label }}</td>
                            <td data-label="จำนวน" class="num">฿{{ number_format($transaction->amount, 2) }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$transaction->status" :label="$transaction->status_label" :tone="['completed' => 'success', 'pending' => 'warning', 'processing' => 'info', 'failed' => 'danger', 'cancelled' => 'neutral', 'refunded' => 'neutral'][$transaction->status] ?? 'neutral'" /></td>
                            <td class="act"><a href="{{ route('admin.nfc-transactions.show', $transaction) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>
</div>
@endsection
