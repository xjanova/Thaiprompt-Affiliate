@extends('layouts.admin-royal')

@section('title', 'ธุรกรรม TPIX #'.$transaction->id)

@section('content')
@php($tx = $transaction)
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'ธุรกรรม #'.$tx->id" icon="fa-receipt" :back="route('admin.tpix.transactions')">
        @include('admin.tpix.partials.badges', ['part' => 'type'])
        @include('admin.tpix.partials.badges', ['part' => 'status'])
    </x-royal.page-header>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <x-royal.card class="xl:col-span-2" title="รายละเอียด" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>จำนวน</dt><dd class="tr-num">{{ number_format($tx->amount, 8) }} TPIX</dd></div>
                <div><dt>ค่าธรรมเนียม</dt><dd class="tr-num">{{ number_format((float) $tx->fee, 8) }} TPIX</dd></div>
                <div><dt>จากที่อยู่</dt><dd class="tr-code">{{ $tx->from_address ?: '-' }}</dd></div>
                <div><dt>ไปที่อยู่</dt><dd class="tr-code">{{ $tx->to_address ?: '-' }}</dd></div>
                <div><dt>TX Hash</dt><dd class="tr-code">{{ $tx->tx_hash ?: '-' }}</dd></div>
                @if($tx->error_message)<div><dt>หมายเหตุ/ข้อผิดพลาด</dt><dd>{{ $tx->error_message }}</dd></div>@endif
                <div><dt>สร้างเมื่อ</dt><dd>{{ $tx->created_at->format('d/m/Y H:i') }}</dd></div>
            </dl>
        </x-royal.card>
        <x-royal.card title="ผู้ใช้" icon="fa-user">
            <p class="text-lg font-semibold text-tr-ink">{{ $tx->user->name ?? '-' }}</p>
            <p class="text-tr-muted break-all">{{ $tx->user->email ?? '' }}</p>
            <p class="text-sm text-tr-muted mt-3">ข้อมูลบนเชน: {{ $blockchainData ? 'พบธุรกรรม' : 'ไม่มีข้อมูล' }}</p>
        </x-royal.card>
    </div>
</div>
@endsection
