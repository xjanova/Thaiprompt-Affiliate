@extends('layouts.admin-royal')

@section('title', 'กระเป๋าเงินทั้งหมด')

@section('content')
<x-royal.page-header title="กระเป๋าเงินทั้งหมด" icon="fa-wallet" sub="ภาพรวมกระเป๋าเงินทั้งหมดในระบบ" />

<div class="space-y-4 md:space-y-5">
    {{-- สถิติระบบ --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="กระเป๋าทั้งหมด" :value="number_format($systemStats['total_wallets'])" unit="กระเป๋า" icon="fa-wallet" tone="info" />
        <x-royal.kpi label="ยอดรวมทั้งหมด" :value="'฿'.number_format($systemStats['total_balance'], 2)" icon="fa-coins" />
        <x-royal.kpi label="ธุรกรรมวันนี้" :value="number_format($systemStats['today_transactions'])" unit="รายการ" icon="fa-chart-column" tone="info" />
        <x-royal.kpi label="ยอดประจำเดือน" :value="'฿'.number_format($systemStats['monthly_volume'], 2)" icon="fa-arrow-trend-up" />
    </div>
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="กระเป๋าใช้งานได้" :value="number_format($systemStats['active_wallets'] ?? 0)" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="กระเป๋าถูกล็อก" :value="number_format($systemStats['locked_wallets'] ?? 0)" icon="fa-lock" tone="danger" />
        <x-royal.kpi label="ยอดเฉลี่ย/กระเป๋า" :value="'฿'.number_format($systemStats['average_balance'] ?? 0, 2)" icon="fa-money-bill-wave" class="col-span-2 lg:col-span-1" />
    </div>

    {{-- กรองข้อมูล --}}
    <form method="GET" action="{{ route('admin.wallet.all') }}" class="tr-card tr-filter grid-cols-1 sm:grid-cols-2 lg:grid-cols-5" aria-label="กรองข้อมูล">
        <div>
            <label for="f_search" class="tr-label">ค้นหา</label>
            <input id="f_search" type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="ชื่อ, อีเมล, Wallet Address" class="tr-input">
        </div>
        <div>
            <label for="f_status" class="tr-label">สถานะ</label>
            <select id="f_status" name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="active" {{ ($filters['status'] ?? '') == 'active' ? 'selected' : '' }}>ใช้งานได้</option>
                <option value="locked" {{ ($filters['status'] ?? '') == 'locked' ? 'selected' : '' }}>ถูกล็อก</option>
                <option value="suspended" {{ ($filters['status'] ?? '') == 'suspended' ? 'selected' : '' }}>ระงับ</option>
            </select>
        </div>
        <div>
            <label for="f_min" class="tr-label">ยอดขั้นต่ำ</label>
            <input id="f_min" type="number" name="min_balance" value="{{ $filters['min_balance'] ?? '' }}" step="0.01" class="tr-input tr-num">
        </div>
        <div>
            <label for="f_max" class="tr-label">ยอดสูงสุด</label>
            <input id="f_max" type="number" name="max_balance" value="{{ $filters['max_balance'] ?? '' }}" step="0.01" class="tr-input tr-num">
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
    </form>

    <section class="tr-card">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ผู้ใช้</th><th>Wallet Address</th><th class="num">ยอดคงเหลือ</th><th>สถานะ</th><th>สร้างเมื่อ</th><th class="act">การจัดการ</th></tr></thead>
                <tbody>
                    @forelse($wallets as $wallet)
                        <tr>
                            <td data-label="ผู้ใช้">
                                <span class="flex items-center gap-3">
                                    <span class="hidden md:grid flex-none w-9 h-9 rounded-full place-items-center font-bold bg-tr-sunken text-tr-gold-ink" aria-hidden="true">{{ mb_substr($wallet->user->name, 0, 1) }}</span>
                                    <span>{{ $wallet->user->name }}<span class="sub">{{ $wallet->user->email }}</span></span>
                                </span>
                            </td>
                            <td data-label="Wallet Address"><span class="tr-code">{{ $wallet->wallet_address }}</span></td>
                            <td data-label="ยอดคงเหลือ" class="num"><b>{{ number_format($wallet->balance, 2) }} {{ $wallet->currency }}</b></td>
                            <td data-label="สถานะ">
                                @if($wallet->status == 'active') <x-royal.status tone="success" icon="fa-circle-check" label="ใช้งานได้" />
                                @elseif($wallet->status == 'locked') <x-royal.status tone="danger" icon="fa-lock" label="ถูกล็อก" />
                                @else <x-royal.status tone="warning" icon="fa-pause" label="ระงับ" />
                                @endif
                            </td>
                            <td data-label="สร้างเมื่อ" class="whitespace-nowrap">{{ $wallet->created_at->format('d/m/Y H:i') }}</td>
                            <td class="act"><a href="{{ route('admin.wallet.show', $wallet->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty icon="fa-wallet" title="ไม่พบกระเป๋าเงิน" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $wallets->links('components.royal.pagination') }}
</div>
@endsection
