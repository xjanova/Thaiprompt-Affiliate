@extends('layouts.admin-v3')

@section('title', 'กระเป๋าเงินแพลตฟอร์ม')

@section('content')
<div class="">
    <div class="">
        {{-- Header --}}
        <div class="mb-8">
            <div class="flex justify-between items-center flex-wrap gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-white mb-2 flex items-center gap-3">
                        <i class="fas fa-wallet text-tr-gold"></i>
                        กระเป๋าเงินแพลตฟอร์ม
                    </h1>
                    <p class="text-white/60">จัดการกระเป๋าเงินพิเศษของ Platform - Fee, VAT, กองทุนสายงาน และอื่นๆ</p>
                </div>
                <div class="flex gap-3">
                    <a href="{{ route('admin.platform-revenue.index') }}"
                       class="px-4 py-2 border border-white/30 rounded-xl text-white hover:bg-white/20 transition bg-white/15">
                        <i class="fas fa-chart-pie mr-2"></i>Dashboard
                    </a>
                    <a href="{{ route('admin.platform-revenue.transactions') }}"
                       class="px-4 py-2 rounded-xl text-white hover:opacity-90 transition bg-tr-success-fill">
                        <i class="fas fa-list mr-2"></i>Transactions
                    </a>
                </div>
            </div>
        </div>

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
            <div class="rounded-xl p-6 border border-tr-success bg-tr-success-soft">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-success-soft">
                        <i class="fas fa-wallet text-tr-success"></i>
                    </div>
                    <span class="text-tr-muted text-sm">ยอดรวมทั้งหมด</span>
                </div>
                <div class="text-3xl font-bold text-tr-ink">฿{{ number_format($totals['total_balance'], 2) }}</div>
            </div>

            <div class="rounded-xl p-6 border border-white/20 bg-white/15">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-success-soft">
                        <i class="fas fa-arrow-up text-tr-success"></i>
                    </div>
                    <span class="text-white/60 text-sm">รายได้วันนี้</span>
                </div>
                <div class="text-2xl font-bold text-tr-gold">+฿{{ number_format($totals['today_income'], 2) }}</div>
            </div>

            <div class="rounded-xl p-6 border border-white/20 bg-white/15">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-danger-soft">
                        <i class="fas fa-arrow-down text-tr-danger"></i>
                    </div>
                    <span class="text-white/60 text-sm">จ่ายออกวันนี้</span>
                </div>
                <div class="text-2xl font-bold text-tr-gold">-฿{{ number_format($totals['today_expense'], 2) }}</div>
            </div>

            <div class="rounded-xl p-6 border border-white/20 bg-white/15">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-info-soft">
                        <i class="fas fa-calendar-alt text-tr-info"></i>
                    </div>
                    <span class="text-white/60 text-sm">รายได้เดือนนี้</span>
                </div>
                <div class="text-2xl font-bold text-tr-gold">+฿{{ number_format($totals['month_income'], 2) }}</div>
            </div>

            <div class="rounded-xl p-6 border border-white/20 bg-white/15">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-warning-soft">
                        <i class="fas fa-calendar-minus text-tr-warning"></i>
                    </div>
                    <span class="text-white/60 text-sm">จ่ายออกเดือนนี้</span>
                </div>
                <div class="text-2xl font-bold text-tr-gold">-฿{{ number_format($totals['month_expense'], 2) }}</div>
            </div>
        </div>

        {{-- Wallet Cards --}}
        <div class="mb-6">
            <h2 class="text-2xl font-bold text-white mb-4 flex items-center gap-2">
                <i class="fas fa-piggy-bank text-tr-gold"></i>
                รายการกระเป๋าเงินทั้งหมด
            </h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($wallets as $wallet)
            @php
                // กำหนดสีตาม wallet type
                $colors = [
                    'fee' => ['bg' => '', 'border' => 'blue', 'icon' => 'fa-coins'],
                    'vat' => ['bg' => '', 'border' => 'green', 'icon' => 'fa-receipt'],
                    'mlm_pool' => ['bg' => '', 'border' => 'purple', 'icon' => 'fa-users'],
                    'admin_shop' => ['bg' => '', 'border' => 'yellow', 'icon' => 'fa-store'],
                    'admin_services' => ['bg' => '', 'border' => 'indigo', 'icon' => 'fa-concierge-bell'],
                    'refund_pool' => ['bg' => '', 'border' => 'red', 'icon' => 'fa-undo'],
                ];
                $color = $colors[$wallet->slug] ?? ['bg' => '', 'border' => 'gray', 'icon' => 'fa-wallet'];
            @endphp
            <a href="{{ route('admin.platform-revenue.wallets.show', $wallet) }}"
               class="rounded-xl p-6 border border-white/20 bg-white/15 hover:border-{{ $color['border'] }}-400/50 transition-all duration-300 group">
                {{-- Header --}}
                <div class="flex items-center justify-between mb-4">
                    <div class="w-14 h-14 {{ $color['bg'] }} rounded-xl flex items-center justify-center">
                        <i class="fas {{ $color['icon'] }} text-white text-2xl"></i>
                    </div>
                    <i class="fas fa-arrow-right text-white/30 group-hover:text-white/60 group-hover:translate-x-1 transition-all"></i>
                </div>

                {{-- Wallet Name & Balance --}}
                <div class="mb-4">
                    <div class="text-white/60 text-sm mb-1">{{ $wallet->name }}</div>
                    <div class="text-3xl font-bold text-white">฿{{ number_format($wallet->balance, 2) }}</div>
                </div>

                {{-- Stats --}}
                <div class="grid grid-cols-2 gap-4 pt-4 border-t border-white/10">
                    <div>
                        <div class="text-white/40 text-xs mb-1">รายได้วันนี้</div>
                        <div class="text-tr-gold font-semibold">+฿{{ number_format($wallet->today_income, 2) }}</div>
                    </div>
                    <div>
                        <div class="text-white/40 text-xs mb-1">จ่ายออกวันนี้</div>
                        <div class="text-tr-gold font-semibold">-฿{{ number_format($wallet->today_expense, 2) }}</div>
                    </div>
                    <div>
                        <div class="text-white/40 text-xs mb-1">รายได้เดือนนี้</div>
                        <div class="text-tr-gold font-semibold">+฿{{ number_format($wallet->month_income, 2) }}</div>
                    </div>
                    <div>
                        <div class="text-white/40 text-xs mb-1">จ่ายออกเดือนนี้</div>
                        <div class="text-tr-gold font-semibold">-฿{{ number_format($wallet->month_expense, 2) }}</div>
                    </div>
                </div>

                {{-- Description --}}
                @if($wallet->description)
                <div class="mt-4 pt-4 border-t border-white/10">
                    <p class="text-white/50 text-sm">{{ $wallet->description }}</p>
                </div>
                @endif
            </a>
            @endforeach
        </div>

        {{-- Help Section --}}
        <div class="mt-8 rounded-xl p-6 border border-white/10 bg-white/15">
            <h3 class="text-xl font-bold text-white mb-4 flex items-center gap-2">
                <i class="fas fa-info-circle text-tr-gold"></i>
                คำอธิบายกระเป๋าเงินแต่ละประเภท
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div class="p-4 rounded-xl bg-white/15">
                    <div class="flex items-center gap-2 mb-2">
                        <i class="fas fa-coins text-tr-gold"></i>
                        <span class="text-white font-semibold">Platform Fee</span>
                    </div>
                    <p class="text-white/60 text-sm">ค่าธรรมเนียมที่แพลตฟอร์มเก็บจากทุกธุรกรรมการซื้อขาย</p>
                </div>
                <div class="p-4 rounded-xl bg-white/15">
                    <div class="flex items-center gap-2 mb-2">
                        <i class="fas fa-receipt text-tr-gold"></i>
                        <span class="text-white font-semibold">VAT</span>
                    </div>
                    <p class="text-white/60 text-sm">ภาษีมูลค่าเพิ่มที่เก็บจากธุรกรรม สำหรับนำส่งสรรพากร</p>
                </div>
                <div class="p-4 rounded-xl bg-white/15">
                    <div class="flex items-center gap-2 mb-2">
                        <i class="fas fa-users text-tr-gold"></i>
                        <span class="text-white font-semibold">กองทุนสายงาน</span>
                    </div>
                    <p class="text-white/60 text-sm">กองทุนสำหรับจ่าย Commission ให้สมาชิกสายงาน</p>
                </div>
                <div class="p-4 rounded-xl bg-white/15">
                    <div class="flex items-center gap-2 mb-2">
                        <i class="fas fa-store text-tr-gold"></i>
                        <span class="text-white font-semibold">Admin Shop</span>
                    </div>
                    <p class="text-white/60 text-sm">รายได้จากสินค้าที่แพลตฟอร์มขายเอง</p>
                </div>
                <div class="p-4 rounded-xl bg-white/15">
                    <div class="flex items-center gap-2 mb-2">
                        <i class="fas fa-concierge-bell text-tr-gold"></i>
                        <span class="text-white font-semibold">Admin Services</span>
                    </div>
                    <p class="text-white/60 text-sm">รายได้จากบริการต่างๆ เช่น โฆษณา, Premium features</p>
                </div>
                <div class="p-4 rounded-xl bg-white/15">
                    <div class="flex items-center gap-2 mb-2">
                        <i class="fas fa-undo text-tr-gold"></i>
                        <span class="text-white font-semibold">Refund Pool</span>
                    </div>
                    <p class="text-white/60 text-sm">กองทุนสำรองสำหรับการคืนเงินลูกค้า</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
