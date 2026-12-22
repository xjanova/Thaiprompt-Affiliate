@extends('layouts.admin-v3')

@section('title', "Wallet: {$wallet->name}")

@section('content')
<div class="">
    <div class="">
        {{-- Header --}}
        <div class="mb-8">
            <a href="{{ route('admin.platform-revenue.index') }}" class="text-tr-gold hover:text-white/85 mb-4 inline-block">
                <i class="fas fa-arrow-left mr-2"></i>กลับ Dashboard
            </a>
            <h1 class="text-2xl font-bold text-white flex items-center gap-3">
                <i class="fas fa-wallet text-tr-gold"></i>
                {{ $wallet->name }}
            </h1>
            <p class="text-white/60">{{ $wallet->description }}</p>
        </div>

        {{-- Stats Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="rounded-xl p-6 border border-tr-success bg-white/15">
                <div class="text-white/60 text-sm mb-1">ยอดคงเหลือ</div>
                <div class="text-3xl font-bold text-tr-gold">฿{{ number_format($stats['balance'], 2) }}</div>
            </div>
            <div class="rounded-xl p-6 border border-tr-success bg-white/15">
                <div class="text-white/60 text-sm mb-1">รายได้สะสม</div>
                <div class="text-3xl font-bold text-tr-gold">฿{{ number_format($stats['total_income'], 2) }}</div>
            </div>
            <div class="rounded-xl p-6 border border-tr-danger bg-white/15">
                <div class="text-white/60 text-sm mb-1">รายจ่ายสะสม</div>
                <div class="text-3xl font-bold text-tr-gold">฿{{ number_format($stats['total_expense'], 2) }}</div>
            </div>
            <div class="rounded-xl p-6 border border-tr-info bg-white/15">
                <div class="text-white/60 text-sm mb-1">รายได้วันนี้</div>
                <div class="text-3xl font-bold text-tr-gold">+฿{{ number_format($stats['today_income'], 2) }}</div>
            </div>
        </div>

        {{-- Transactions --}}
        <div class="rounded-xl border border-white/20 overflow-hidden bg-white/15">
            <div class="p-4 border-b border-white/10">
                <h2 class="text-xl font-bold text-white">ประวัติธุรกรรม</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-white/60 text-left text-sm bg-white/15">
                            <th class="p-4 font-medium">ID</th>
                            <th class="p-4 font-medium">ประเภท</th>
                            <th class="p-4 font-medium">จำนวน</th>
                            <th class="p-4 font-medium">ยอดหลัง</th>
                            <th class="p-4 font-medium">รายละเอียด</th>
                            <th class="p-4 font-medium">เวลา</th>
                        </tr>
                    </thead>
                    <tbody class="text-white">
                        @forelse($transactions as $tx)
                        <tr class="border-t border-white/10">
                            <td class="p-4 font-mono text-sm">#{{ $tx->id }}</td>
                            <td class="p-4">
                                <span class="px-2 py-1 rounded-lg text-sm {{ $tx->type === 'income' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-danger bg-tr-danger-soft' }}">
                                    {{ $tx->type }}
                                </span>
                            </td>
                            <td class="p-4 font-mono {{ $tx->type === 'income' ? 'text-tr-gold' : 'text-tr-gold' }}">
                                {{ $tx->type === 'income' ? '+' : '-' }}฿{{ number_format(abs($tx->amount), 2) }}
                            </td>
                            <td class="p-4 font-mono text-white/60">฿{{ number_format($tx->balance_after, 2) }}</td>
                            <td class="p-4 text-white/60 text-sm">{{ $tx->description }}</td>
                            <td class="p-4 text-white/40 text-sm">{{ $tx->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="p-8 text-center text-white/40">ไม่มีรายการ</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-white/10">
                {{ $transactions->links('components.royal.pagination') }}
            </div>
        </div>
    </div>
</div>
@endsection
