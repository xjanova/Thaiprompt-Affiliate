@extends('layouts.admin-v3')

@section('title', 'TPIX Wallets Management')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="relative z-10">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold mb-2 flex items-center gap-3">
                        <span class="text-5xl">👛</span>
                        <span>TPIX Wallets Management</span>
                    </h1>
                    <p class="text-white/85">จัดการ Wallets ทั้งหมดในระบบ TPIX Blockchain</p>
                </div>
                <a href="{{ route('admin.tpix.dashboard') }}" class="px-4 py-2 bg-opacity-20 hover:bg-opacity-30 text-sm font-semibold transition tr-card">
                    ← Dashboard
                </a>
            </div>
        </div>
    </div>

    {{-- Filters --}}
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <form method="GET" action="{{ route('admin.tpix.wallets') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            {{-- Search --}}
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    🔍 ค้นหา
                </label>
                <input
                    type="text"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="ที่อยู่, ชื่อ, อีเมล..."
                    class="w-full px-4 py-2 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                >
            </div>

            {{-- Status Filter --}}
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    📊 สถานะ
                </label>
                <select
                    name="status"
                    class="w-full px-4 py-2 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                >
                    <option value="">ทั้งหมด</option>
                    <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ request('status') == 'inactive' ? 'selected' : '' }}>Inactive</option>
                    <option value="suspended" {{ request('status') == 'suspended' ? 'selected' : '' }}>Suspended</option>
                </select>
            </div>

            {{-- Sort --}}
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    📈 เรียงตาม
                </label>
                <select
                    name="sort"
                    class="w-full px-4 py-2 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                >
                    <option value="created_at" {{ request('sort') == 'created_at' ? 'selected' : '' }}>วันที่สร้าง</option>
                    <option value="balance" {{ request('sort') == 'balance' ? 'selected' : '' }}>ยอดคงเหลือ</option>
                    <option value="address" {{ request('sort') == 'address' ? 'selected' : '' }}>ที่อยู่</option>
                </select>
            </div>

            {{-- Submit --}}
            <div class="flex items-end gap-2">
                <button
                    type="submit"
                    class="flex-1 px-6 py-2 font-semibold rounded-xl transition bg-tr-primary text-tr-on-primary"
                >
                    ค้นหา
                </button>
                <a
                    href="{{ route('admin.tpix.wallets') }}"
                    class="px-4 py-2 hover:bg-tr-sunken text-tr-ink font-semibold rounded-xl transition bg-tr-sunken"
                >
                    รีเซ็ต
                </a>
            </div>
        </form>
    </div>

    {{-- Wallets Table --}}
    <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
        <div class="p-6 border-b border-tr-border">
            <div class="flex items-center justify-between">
                <h2 class="text-2xl font-bold text-tr-ink flex items-center gap-2">
                    <span>📋</span>
                    <span>รายการ Wallets ({{ number_format($wallets->total()) }} รายการ)</span>
                </h2>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ที่อยู่ Wallet
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            เจ้าของ
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ยอดคงเหลือ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            สถานะ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            สร้างเมื่อ
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line tr-card">
                    @forelse($wallets as $wallet)
                    <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50 transition">
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-xs bg-tr-raised border border-tr-gold-line">
                                    {{ strtoupper(substr($wallet->address, 2, 2)) }}
                                </div>
                                <div>
                                    <div class="text-sm font-mono font-semibold text-tr-ink">
                                        {{ Str::limit($wallet->address, 20) }}
                                    </div>
                                    <button
                                        onclick="copyToClipboard('{{ $wallet->address }}')"
                                        class="text-xs text-tr-info hover:text-tr-info"
                                    >
                                        📋 Copy
                                    </button>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            @if($wallet->user)
                            <div>
                                <div class="text-sm font-semibold text-tr-ink">
                                    {{ $wallet->user->name }}
                                </div>
                                <div class="text-xs text-tr-muted">
                                    {{ $wallet->user->email }}
                                </div>
                            </div>
                            @else
                            <span class="text-sm text-tr-muted">-</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="text-lg font-bold text-tr-ink">
                                {{ number_format($wallet->balance, 4) }}
                            </div>
                            <div class="text-xs text-tr-muted">
                                TPIX
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            @php
                                $statusColors = [
                                    'active' => 'text-tr-success bg-tr-success-soft',
                                    'inactive' => 'text-tr-ink bg-tr-sunken',
                                    'suspended' => 'text-tr-danger bg-tr-danger-soft',
                                ];
                            @endphp
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$wallet->status] ?? $statusColors['inactive'] }}">
                                {{ ucfirst($wallet->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                            {{ $wallet->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                            <button
                                onclick="viewWalletDetails({{ $wallet->id }})"
                                class="text-tr-info hover:text-tr-info font-medium"
                            >
                                ดูรายละเอียด →
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center justify-center text-tr-muted">
                                <div class="text-6xl mb-4">👛</div>
                                <div class="text-lg font-semibold mb-2">ไม่พบ Wallets</div>
                                <div class="text-sm">ลองปรับเกณฑ์การค้นหาใหม่</div>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($wallets->hasPages())
        <div class="px-6 py-4 border-t border-tr-border">
            {{ $wallets->appends(request()->query())->links('components.royal.pagination') }}
        </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(() => {
        alert('คัดลอกที่อยู่ไปยังคลิปบอร์ดแล้ว!');
    }).catch(err => {
        console.error('Failed to copy:', err);
    });
}

function viewWalletDetails(walletId) {
    // Navigate to wallet details page (implement as needed)
    alert('Wallet ID: ' + walletId + '\nรายละเอียดเต็มจะแสดงในเวอร์ชันถัดไป');
}
</script>
@endpush
@endsection
