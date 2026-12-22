@extends('layouts.admin-royal')

@section('title', 'กระเป๋าย่อยของ '.($masterWallet->name ?: '#'.$masterWallet->id))

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'กระเป๋าย่อยของ '.($masterWallet->name ?: '#'.$masterWallet->id)" icon="fa-sitemap"
                         :sub="'เจ้าของ: '.($masterWallet->user->name ?? 'ไม่ระบุ')" :back="route('admin.crypto.hd-wallets.master')" class="!mb-0">
        <a href="{{ route('admin.crypto.hd-wallets.show', $masterWallet->id) }}" class="tr-btn"><i class="fas fa-crown" aria-hidden="true"></i> ดูกระเป๋าหลัก</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="กระเป๋าย่อย" :value="number_format($statistics['total_child_wallets'])" icon="fa-sitemap" />
        <x-royal.kpi label="ยอดคงเหลือรวม" :value="'฿'.number_format($statistics['total_balance_thb'], 2)" icon="fa-coins" />
        <x-royal.kpi label="รายการทั้งหมด" :value="number_format($statistics['total_transactions'])" icon="fa-right-left" />
        <x-royal.kpi label="ที่อยู่ทั้งหมด" :value="number_format($statistics['total_addresses'])" icon="fa-link" />
    </div>

    @include('admin.crypto.hd-wallets._children-table')
</div>
@endsection
