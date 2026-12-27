@extends('layouts.admin-royal')

@section('title', "หนี้ของ {$user->name}")

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'หนี้ของ '.$user->name" icon="fa-user" :sub="$user->email" :back="route('admin.platform-revenue.debts.index')">
        <a href="{{ route('admin.wallet.member', $user->id) }}" class="tr-btn"><i class="fas fa-wallet" aria-hidden="true"></i>การเงินของสมาชิก</a>
        <a href="{{ route('admin.platform-revenue.debts.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i>สร้างหนี้ใหม่</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'ยอดหนี้คงค้าง', 'value' => '฿'.number_format($summary['total_debt'], 2), 'icon' => 'fa-triangle-exclamation', 'tone' => $summary['has_active_debt'] ? 'danger' : 'success'],
        ['label' => 'หนี้ที่ค้างชำระ', 'value' => number_format($summary['debt_count']), 'unit' => 'รายการ', 'icon' => 'fa-file-invoice-dollar', 'tone' => 'warning'],
        ['label' => 'หักชำระแล้วทั้งหมด', 'value' => '฿'.number_format($summary['total_paid'], 2), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ค้างตั้งแต่', 'value' => $summary['oldest_debt_date'] ? \Carbon\Carbon::parse($summary['oldest_debt_date'])->format('d/m/Y') : '-', 'icon' => 'fa-calendar'],
    ]" />

    <x-royal.card title="ประวัติหนี้ทั้งหมด" icon="fa-list" :flush="true">
        @if($summary['all_debts']->isEmpty())
            <x-royal.empty title="ผู้ใช้นี้ไม่มีประวัติหนี้" icon="fa-circle-check" />
        @else
            @include('admin.platform-revenue.debts._table', ['rows' => $summary['all_debts']->sortByDesc('created_at'), 'showUser' => false])
        @endif
    </x-royal.card>
</div>
@include('admin.platform-revenue.debts._waive')
@endsection
