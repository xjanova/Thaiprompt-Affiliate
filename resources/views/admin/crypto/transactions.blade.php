@extends('layouts.admin-v3')

@section('title', 'Crypto Transactions')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="relative z-10 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold mb-2">🔄 Crypto Transactions</h1>
                <p class="text-white/85">รายการธุรกรรมสกุลเงินดิจิทัล</p>
            </div>
            <a href="{{ route('admin.crypto.dashboard') }}" class="bg-opacity-20 hover:bg-opacity-30 px-6 py-3 transition font-semibold tr-card">
                ← กลับ Dashboard
            </a>
        </div>
    </div>

    <!-- Filters -->
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <h3 class="text-lg font-bold text-tr-ink mb-4">🔍 ตัวกรอง</h3>
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">ประเภท</label>
                <select name="type" class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="deposit" {{ request('type') == 'deposit' ? 'selected' : '' }}>📥 ฝากเงิน</option>
                    <option value="withdrawal" {{ request('type') == 'withdrawal' ? 'selected' : '' }}>📤 ถอนเงิน</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">สถานะ</label>
                <select name="status" class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>⏳ รอดำเนินการ</option>
                    <option value="confirmed" {{ request('status') == 'confirmed' ? 'selected' : '' }}>✅ ยืนยันแล้ว</option>
                    <option value="failed" {{ request('status') == 'failed' ? 'selected' : '' }}>❌ ล้มเหลว</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">สกุลเงิน</label>
                <select name="currency" class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    @foreach($currencies as $currency)
                        <option value="{{ $currency->code }}" {{ request('currency') == $currency->code ? 'selected' : '' }}>
                            {{ $currency->code }} - {{ $currency->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">TX Hash</label>
                <input type="text" name="tx_hash" value="{{ request('tx_hash') }}"
                    placeholder="ค้นหา TX Hash"
                    class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
            </div>

            <div class="md:col-span-4 flex gap-2">
                <button type="submit" class="px-6 py-2 rounded-xl transition font-semibold bg-tr-primary text-tr-on-primary">
                    🔍 ค้นหา
                </button>
                <a href="{{ route('admin.crypto.transactions') }}" class="px-6 py-2 hover:bg-tr-sunken text-tr-ink rounded-xl transition font-semibold bg-tr-sunken">
                    ล้างตัวกรอง
                </a>
            </div>
        </form>
    </div>

    <!-- Transactions Table -->
    <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
        <div class="px-6 py-4 border-b border-tr-border">
            <h3 class="text-lg font-bold text-tr-ink">
                📊 รายการธุรกรรม ({{ $transactions->total() }} รายการ)
            </h3>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ผู้ใช้</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ประเภท</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">จำนวน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">มูลค่า (THB)</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">TX Hash</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">วันที่</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">การกระทำ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line tr-card">
                    @forelse($transactions as $transaction)
                    <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50 transition">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div>
                                    <div class="text-sm font-medium text-tr-ink">
                                        {{ $transaction->user->name ?? 'ไม่ระบุ' }}
                                    </div>
                                    <div class="text-xs text-tr-muted">
                                        ID: {{ $transaction->user_id }}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <span class="text-2xl mr-2">{{ $transaction->type === 'deposit' ? '📥' : '📤' }}</span>
                                <span class="text-sm font-medium text-tr-ink">
                                    {{ $transaction->type === 'deposit' ? 'ฝากเงิน' : 'ถอนเงิน' }}
                                </span>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-bold {{ $transaction->type === 'deposit' ? 'text-tr-success' : 'text-tr-warning' }}">
                                {{ $transaction->amount }} {{ $transaction->currency->code ?? '' }}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-tr-ink">
                                ฿{{ number_format($transaction->amount_thb ?? 0, 2) }}
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-xs font-mono text-tr-muted max-w-xs truncate">
                                @if($transaction->tx_hash)
                                    <a href="#" class="hover:text-tr-info" title="{{ $transaction->tx_hash }}">
                                        {{ substr($transaction->tx_hash, 0, 10) }}...{{ substr($transaction->tx_hash, -8) }}
                                    </a>
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full {{ $transaction->status === 'pending' ? 'text-tr-warning bg-tr-warning-soft' : '' }}
                                {{ $transaction->status === 'confirmed' ? 'text-tr-success bg-tr-success-soft' : '' }}
                                {{ $transaction->status === 'failed' ? 'text-tr-danger bg-tr-danger-soft' : '' }}">
                                {{ ucfirst($transaction->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-tr-ink">
                                {{ $transaction->created_at->format('d/m/Y') }}
                            </div>
                            <div class="text-xs text-tr-muted">
                                {{ $transaction->created_at->format('H:i:s') }}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                            <a href="{{ route('admin.crypto.wallets', ['user_id' => $transaction->user_id]) }}"
                               class="text-tr-info hover:text-tr-info font-medium">
                                ดูกระเป๋า
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-6 py-12 text-center">
                            <div class="text-tr-muted">
                                <span class="text-4xl block mb-2">📭</span>
                                <p class="text-sm">ไม่พบธุรกรรม</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($transactions->hasPages())
        <div class="dark:bg-gray-800/50/50 px-6 py-4 bg-tr-sunken">
            {{ $transactions->appends(request()->query())->links('components.royal.pagination') }}
        </div>
        @endif
    </div>

    <!-- Summary Stats -->
    @if($transactions->count() > 0)
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="style="background: var(--arrow-x-success-gradient)" rounded-2xl shadow-xl p-6 text-white">
            <div class="text-3xl mb-2">📥</div>
            <p class="text-tr-ink text-opacity-80 text-sm mb-1">ฝากเงินในหน้านี้</p>
            <p class="text-3xl font-bold">{{ $transactions->where('type', 'deposit')->count() }}</p>
        </div>

        <div class="style="background: var(--arrow-x-warning-gradient)" rounded-2xl shadow-xl p-6 text-white">
            <div class="text-3xl mb-2">📤</div>
            <p class="text-tr-ink text-opacity-80 text-sm mb-1">ถอนเงินในหน้านี้</p>
            <p class="text-3xl font-bold">{{ $transactions->where('type', 'withdrawal')->count() }}</p>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="text-3xl mb-2">⏳</div>
            <p class="text-white text-opacity-80 text-sm mb-1">รอดำเนินการในหน้านี้</p>
            <p class="text-3xl font-bold">{{ $transactions->where('status', 'pending')->count() }}</p>
        </div>
    </div>
    @endif
</div>
@endsection
