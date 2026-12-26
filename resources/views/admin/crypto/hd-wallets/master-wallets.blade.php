@extends('layouts.admin-royal')

@section('title', 'กระเป๋าหลัก (Master Wallets)')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="กระเป๋าหลัก (Master Wallets)" icon="fa-crown" sub="กระเป๋าหลักของผู้ใช้ที่ใช้สร้างกระเป๋าย่อย" :back="route('admin.crypto.hd-wallets.index')" class="!mb-0" />

    <section class="tr-card">
        <form method="GET" class="tr-filter grid-cols-1 sm:grid-cols-[1fr_auto]">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" class="tr-input" placeholder="ชื่อกระเป๋า ชื่อผู้ใช้ อีเมล...">
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>
    </section>

    <x-royal.card title="รายการกระเป๋าหลัก" icon="fa-crown" :hint="number_format($masterWallets->total()).' รายการ'" flush>
        @if($masterWallets->isEmpty())
            <x-royal.empty icon="fa-wallet" title="ไม่พบกระเป๋าหลัก" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ID</th><th>ผู้ใช้</th><th>ชื่อกระเป๋า</th><th class="num">กระเป๋าย่อย</th><th>สถานะ</th><th>สร้างเมื่อ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($masterWallets as $wallet)
                            <tr>
                                <td data-label="ID" class="tr-num">#{{ $wallet->id }}</td>
                                <td data-label="ผู้ใช้"><span>{{ $wallet->user->name ?? 'ไม่ระบุ' }}<span class="sub">{{ $wallet->user->email ?? '' }}</span></span></td>
                                <td data-label="ชื่อกระเป๋า">{{ $wallet->name ?? '-' }}</td>
                                <td data-label="กระเป๋าย่อย" class="num">{{ number_format($wallet->derived_wallets_count) }}</td>
                                <td data-label="สถานะ"><x-royal.status :value="$wallet->status" /></td>
                                <td data-label="สร้างเมื่อ" class="whitespace-nowrap">{{ $wallet->created_at?->format('d/m/Y H:i') }}</td>
                                <td class="act">
                                    <a href="{{ route('admin.crypto.hd-wallets.show', $wallet->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                    <a href="{{ route('admin.crypto.hd-wallets.master.children', $wallet->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-sitemap" aria-hidden="true"></i> กระเป๋าย่อย</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>

    {{ $masterWallets->appends(request()->query())->links('components.royal.pagination') }}
</div>
@endsection
