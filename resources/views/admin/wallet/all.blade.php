@extends('layouts.admin-royal')

@section('title', 'กระเป๋าเงินทั้งหมด')

@section('content')
<x-royal.page-header title="กระเป๋าเงินทั้งหมด" icon="fa-wallet" sub="ภาพรวมกระเป๋าเงินทั้งหมดในระบบ" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'กระเป๋าทั้งหมด', 'value' => number_format($systemStats['total_wallets']), 'unit' => 'กระเป๋า', 'icon' => 'fa-wallet', 'note' => 'ใช้งานได้ '.number_format($systemStats['active_wallets'] ?? 0).' · ล็อก '.number_format($systemStats['locked_wallets'] ?? 0)],
        ['label' => 'ยอดรวมทั้งหมด', 'value' => '฿'.number_format($systemStats['total_balance'], 2), 'icon' => 'fa-coins'],
        ['label' => 'ยอดเฉลี่ย/กระเป๋า', 'value' => '฿'.number_format($systemStats['average_balance'] ?? 0, 2), 'icon' => 'fa-money-bill-wave'],
        ['label' => 'ธุรกรรมวันนี้', 'value' => number_format($systemStats['today_transactions']), 'unit' => 'รายการ', 'icon' => 'fa-chart-column', 'tone' => 'info'],
        ['label' => 'ยอดประจำเดือน', 'value' => '฿'.number_format($systemStats['monthly_volume'], 2), 'icon' => 'fa-arrow-trend-up'],
    ]" />

    @php
        $status = (string) ($filters['status'] ?? '');
        $keepQuery = request()->except(['status', 'page']);
        $tabs = [['label' => 'ทั้งหมด', 'href' => route('admin.wallet.all', $keepQuery), 'active' => $status === '', 'count' => $statusCounts->sum(), 'icon' => 'fa-list']];
        foreach (['active' => ['ใช้งานได้', 'fa-circle-check'], 'locked' => ['ถูกล็อก', 'fa-lock'], 'suspended' => ['ระงับ', 'fa-pause']] as $key => $meta) {
            $tabs[] = ['label' => $meta[0], 'href' => route('admin.wallet.all', $keepQuery + ['status' => $key]), 'active' => $status === $key, 'count' => (int) ($statusCounts[$key] ?? 0), 'icon' => $meta[1]];
        }
    @endphp

    <section class="tr-card">
        <x-royal.tabs label="สถานะกระเป๋า" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.wallet.all')" search="search" placeholder="ชื่อ, อีเมล, Wallet Address" :keep="['status']">
            <input type="number" name="min_balance" value="{{ $filters['min_balance'] ?? '' }}" step="0.01" class="tr-input tr-num" placeholder="ยอดขั้นต่ำ" aria-label="ยอดขั้นต่ำ">
            <input type="number" name="max_balance" value="{{ $filters['max_balance'] ?? '' }}" step="0.01" class="tr-input tr-num" placeholder="ยอดสูงสุด" aria-label="ยอดสูงสุด">
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ผู้ใช้</th><th>Wallet Address</th><th class="num">ยอดคงเหลือ</th><th>สถานะ</th><th>สร้างเมื่อ</th><th class="act">การจัดการ</th></tr></thead>
                <tbody>
                    @forelse($wallets as $wallet)
                        <tr>
                            <td data-label="ผู้ใช้">
                                <span class="flex items-center gap-3">
                                    <span class="hidden md:grid flex-none w-9 h-9 rounded-full place-items-center font-bold bg-tr-sunken text-tr-gold-ink" aria-hidden="true">{{ mb_substr($wallet->user->name, 0, 1) }}</span>
                                    <span>{{ $wallet->user->name }}<span class="sub">{{ $wallet->type_label }} · {{ $wallet->user->email }}</span></span>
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
                            <td data-label="สร้างเมื่อ" class="whitespace-nowrap"><span>{{ $wallet->created_at->format('d/m/Y') }}<span class="sub">{{ $wallet->created_at->format('H:i') }} น.</span></span></td>
                            <td class="act"><a href="{{ route('admin.wallet.show', $wallet->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty icon="fa-wallet" title="ไม่พบกระเป๋าเงิน" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $wallets->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
