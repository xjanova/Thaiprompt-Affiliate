@extends('layouts.admin-v3')

@section('title', 'TPIX Transactions')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="rounded-xl p-8 text-tr-ink relative overflow-hidden" style="background: var(--arrow-x-primary-gradient)">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full tr-card"></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full tr-card"></div>
        <div class="relative z-10">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold mb-2 flex items-center gap-3">
                        <span class="text-5xl">💸</span>
                        <span>TPIX Transactions</span>
                    </h1>
                    <p class="opacity-80">ธุรกรรมทั้งหมดในระบบ TPIX Blockchain</p>
                </div>
                <a href="{{ route('admin.tpix.dashboard') }}" class="px-4 py-2 bg-opacity-20 hover:bg-opacity-30 text-sm font-semibold transition tr-card">
                    ← Dashboard
                </a>
            </div>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="p-5 tr-card">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-ink text-2xl" style="background: var(--arrow-x-primary-gradient)">
                    📊
                </div>
                <div>
                    <div class="text-xs text-tr-muted">Total Transactions</div>
                    <div class="text-2xl font-bold text-tr-ink">{{ number_format($stats['total_count']) }}</div>
                </div>
            </div>
        </div>

        <div class="p-5 tr-card">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-ink text-2xl" style="background: linear-gradient(to bottom right, var(--arrow-x-success), var(--arrow-x-info))">
                    ✅
                </div>
                <div>
                    <div class="text-xs text-tr-muted">Confirmed</div>
                    <div class="text-2xl font-bold text-tr-ink">{{ number_format($stats['confirmed_count']) }}</div>
                </div>
            </div>
        </div>

        <div class="p-5 tr-card">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-ink text-2xl" style="background: linear-gradient(to bottom right, var(--arrow-x-warning), var(--arrow-x-accent))">
                    ⏳
                </div>
                <div>
                    <div class="text-xs text-tr-muted">Pending</div>
                    <div class="text-2xl font-bold text-tr-ink">{{ number_format($stats['pending_count']) }}</div>
                </div>
            </div>
        </div>

        <div class="p-5 tr-card">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-ink text-2xl" style="background: linear-gradient(to bottom right, var(--arrow-x-accent), var(--arrow-x-primary-end))">
                    💰
                </div>
                <div>
                    <div class="text-xs text-tr-muted">Total Amount</div>
                    <div class="text-lg font-bold text-tr-ink">{{ number_format($stats['total_amount'], 2) }} TPIX</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Filters --}}
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <form method="GET" action="{{ route('admin.tpix.transactions') }}" class="grid grid-cols-1 md:grid-cols-6 gap-4">
            {{-- Type Filter --}}
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">ประเภท</label>
                <select name="type" class="w-full px-4 py-2 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card">
                    <option value="">ทั้งหมด</option>
                    <option value="deposit" {{ request('type') == 'deposit' ? 'selected' : '' }}>Deposit</option>
                    <option value="withdrawal" {{ request('type') == 'withdrawal' ? 'selected' : '' }}>Withdrawal</option>
                    <option value="transfer" {{ request('type') == 'transfer' ? 'selected' : '' }}>Transfer</option>
                    <option value="swap" {{ request('type') == 'swap' ? 'selected' : '' }}>Swap</option>
                </select>
            </div>

            {{-- Status Filter --}}
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">สถานะ</label>
                <select name="status" class="w-full px-4 py-2 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card">
                    <option value="">ทั้งหมด</option>
                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="confirmed" {{ request('status') == 'confirmed' ? 'selected' : '' }}>Confirmed</option>
                    <option value="failed" {{ request('status') == 'failed' ? 'selected' : '' }}>Failed</option>
                </select>
            </div>

            {{-- Date From --}}
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">จากวันที่</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="w-full px-4 py-2 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card">
            </div>

            {{-- Date To --}}
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">ถึงวันที่</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="w-full px-4 py-2 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card">
            </div>

            {{-- Search --}}
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">ค้นหา</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="TX Hash, ที่อยู่..." class="w-full px-4 py-2 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card">
            </div>

            {{-- Submit --}}
            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 px-6 py-2 font-semibold rounded-xl transition bg-tr-primary text-tr-on-primary">
                    ค้นหา
                </button>
                <a href="{{ route('admin.tpix.transactions') }}" class="px-4 py-2 hover:bg-tr-sunken text-tr-ink font-semibold rounded-xl transition bg-tr-sunken">
                    รีเซ็ต
                </a>
            </div>
        </form>
    </div>

    {{-- Transactions Table --}}
    <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
        <div class="p-6 border-b border-tr-border">
            <h2 class="text-2xl font-bold text-tr-ink flex items-center gap-2">
                <span>📋</span>
                <span>ธุรกรรม ({{ number_format($transactions->total()) }} รายการ)</span>
            </h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">TX Hash</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ประเภท</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ใช้</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">จำนวน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">เวลา</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line tr-card">
                    @forelse($transactions as $tx)
                    <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50 transition">
                        <td class="px-6 py-4">
                            @if($tx->tx_hash)
                            <div class="font-mono text-sm text-tr-ink">{{ Str::limit($tx->tx_hash, 16) }}</div>
                            @else
                            <span class="text-sm text-tr-muted">-</span>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            @php
                                $typeIcons = ['deposit' => '📥', 'withdrawal' => '📤', 'transfer' => '🔄', 'swap' => '💱'];
                                $typeColors = [
                                    'deposit' => 'text-tr-success bg-tr-success-soft',
                                    'withdrawal' => 'text-tr-danger bg-tr-danger-soft',
                                    'transfer' => 'text-tr-info bg-tr-info-soft',
                                    'swap' => 'text-tr-gold-ink bg-tr-raised',
                                ];
                            @endphp
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium {{ $typeColors[$tx->type] ?? '' }}">
                                <span>{{ $typeIcons[$tx->type] ?? '💸' }}</span>
                                <span>{{ ucfirst($tx->type) }}</span>
                            </span>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-sm font-semibold text-tr-ink">{{ $tx->user->name ?? '-' }}</div>
                            <div class="text-xs text-tr-muted">{{ $tx->user->email ?? '' }}</div>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="text-sm font-bold text-tr-ink">{{ number_format($tx->amount, 4) }}</div>
                            <div class="text-xs text-tr-muted">TPIX</div>
                        </td>
                        <td class="px-6 py-4">
                            @php
                                $statusColors = [
                                    'pending' => 'text-tr-warning bg-tr-warning-soft',
                                    'confirmed' => 'text-tr-success bg-tr-success-soft',
                                    'failed' => 'text-tr-danger bg-tr-danger-soft',
                                ];
                            @endphp
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$tx->status] ?? '' }}">
                                {{ ucfirst($tx->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            {{ $tx->created_at->format('d/m/Y H:i') }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center text-tr-muted">
                                <div class="text-6xl mb-4">💸</div>
                                <div class="text-lg font-semibold">ไม่พบธุรกรรม</div>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($transactions->hasPages())
        <div class="px-6 py-4 border-t border-tr-border">
            {{ $transactions->appends(request()->query())->links('components.royal.pagination') }}
        </div>
        @endif
    </div>
</div>
@endsection
