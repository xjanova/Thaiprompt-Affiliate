@extends('layouts.admin-v3')

@section('title', 'จัดการ Crypto Wallets')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="relative z-10">
            <h1 class="text-2xl font-bold mb-2">💼 จัดการ Crypto Wallets</h1>
            <p class="text-white/85">จัดการและติดตามกระเป๋าเงินดิจิทัลของผู้ใช้ทั้งหมด</p>
        </div>
    </div>

    <!-- Filters -->
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <form method="GET" action="{{ route('admin.crypto.wallets') }}" class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <!-- Type Filter -->
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">ประเภท</label>
                <select name="type" class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="custodial" {{ request('type') == 'custodial' ? 'selected' : '' }}>Custodial (ระบบจัดการ)</option>
                    <option value="non-custodial" {{ request('type') == 'non-custodial' ? 'selected' : '' }}>Non-Custodial (ผู้ใช้จัดการ)</option>
                </select>
            </div>

            <!-- Status Filter -->
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">สถานะ</label>
                <select name="status" class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>Active</option>
                    <option value="locked" {{ request('status') == 'locked' ? 'selected' : '' }}>Locked</option>
                    <option value="suspended" {{ request('status') == 'suspended' ? 'selected' : '' }}>Suspended</option>
                </select>
            </div>

            <!-- User ID Filter -->
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">User ID</label>
                <div class="flex gap-2">
                    <input type="number" name="user_id" value="{{ request('user_id') }}"
                           class="flex-1 px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line"
                           placeholder="กรอก User ID">
                    <button type="submit" class="px-6 py-2 font-semibold rounded-xl transform transition duration-200 bg-tr-primary text-tr-on-primary">
                        ค้นหา
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Wallets Table -->
    <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-tr-raised">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">ID</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">ผู้ใช้</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">ประเภท</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">สถานะ</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">Addresses</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">สร้างเมื่อ</th>
                        <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase tracking-wider">การจัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($wallets as $wallet)
                    <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50 transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-tr-ink">
                            #{{ $wallet->id }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10">
                                    <div class="h-10 w-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                        {{ substr($wallet->user->name ?? 'U', 0, 1) }}
                                    </div>
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-tr-ink">
                                        {{ $wallet->user->name ?? 'Unknown' }}
                                    </div>
                                    <div class="text-sm text-tr-muted">
                                        ID: {{ $wallet->user_id }}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($wallet->type === 'custodial')
                                <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-info bg-tr-info-soft">
                                    🔐 Custodial
                                </span>
                            @else
                                <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-gold-ink bg-tr-raised">
                                    🔓 Non-Custodial
                                </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($wallet->status === 'active')
                                <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-success bg-tr-success-soft">
                                    ✓ Active
                                </span>
                            @elseif($wallet->status === 'locked')
                                <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-danger bg-tr-danger-soft">
                                    🔒 Locked
                                </span>
                            @else
                                <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-warning bg-tr-warning-soft">
                                    ⚠ {{ ucfirst($wallet->status) }}
                                </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold">{{ $wallet->cryptoAddresses->count() }}</span>
                                <span class="text-tr-muted">addresses</span>
                            </div>
                            @if($wallet->cryptoAddresses->isNotEmpty())
                                <div class="text-xs text-tr-muted mt-1">
                                    {{ $wallet->cryptoAddresses->pluck('currency.code')->unique()->take(3)->implode(', ') }}
                                </div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                            {{ $wallet->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <a href="{{ route('admin.users.index', ['user_id' => $wallet->user_id]) }}"
                               class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-xl transform transition duration-200 bg-tr-primary text-tr-on-primary">
                                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                ดูรายละเอียด
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <svg class="w-16 h-16 text-tr-muted mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
                                </svg>
                                <p class="text-tr-muted text-lg font-medium">ไม่พบกระเป๋าเงิน</p>
                                <p class="text-tr-muted text-sm mt-1">ลองปรับเปลี่ยนตัวกรองเพื่อค้นหา</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($wallets->hasPages())
        <div class="dark:bg-gray-800/50/50 px-6 py-4 border-t border-tr-border bg-tr-sunken">
            {{ $wallets->links('components.royal.pagination') }}
        </div>
        @endif
    </div>
</div>
@endsection
