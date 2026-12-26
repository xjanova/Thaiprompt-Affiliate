@extends('layouts.admin-royal')

@section('title', 'กระเป๋า HD ของ '.$user->name)

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'กระเป๋า HD ของ '.$user->name" icon="fa-wallet" :sub="$user->email" :back="route('admin.crypto.hd-wallets.index')" class="!mb-0">
        <a href="{{ route('admin.users.show', $user->id) }}" class="tr-btn"><i class="fas fa-user" aria-hidden="true"></i> ดูผู้ใช้</a>
    </x-royal.page-header>

    @if($masterWallet)
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
            <x-royal.kpi label="กระเป๋าหลัก" :value="$masterWallet->name ?: '#'.$masterWallet->id" icon="fa-crown" :href="route('admin.crypto.hd-wallets.show', $masterWallet->id)" />
            <x-royal.kpi label="กระเป๋าย่อย" :value="number_format($statistics['total_child_wallets'])" icon="fa-sitemap" />
            <x-royal.kpi label="ยอดคงเหลือรวม" :value="'฿'.number_format($statistics['total_balance_thb'], 2)" icon="fa-coins" />
            <x-royal.kpi label="รายการทั้งหมด" :value="number_format($statistics['total_transactions'])" icon="fa-right-left" />
        </div>
        @include('admin.crypto.hd-wallets._children-table')
    @else
        <x-royal.card><x-royal.empty icon="fa-wallet" title="ผู้ใช้นี้ยังไม่มีกระเป๋า HD" /></x-royal.card>
    @endif
</div>
@endsection
