@extends('layouts.admin-v3')

@section('title', 'จัดการ HD Wallets')

@section('content')
<div class="space-y-6">

    <!-- Page Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center">
                <i class="fas fa-wallet text-tr-success mr-3"></i>
                จัดการ HD Wallets
            </h1>
            <p class="text-tr-muted mt-1">ระบบจัดการกระเป๋าเงินดิจิทัลแบบ Hierarchical Deterministic</p>
        </div>
        <div class="flex items-center space-x-3">
            <button onclick="window.location.reload()" class="px-4 py-2 text-tr-ink transition-all tr-card">
                <i class="fas fa-sync-alt mr-2"></i>รีเฟรช
            </button>
            <a href="{{ route('admin.crypto.hd-wallets.export') }}" class="px-4 py-2 hover:bg-tr-primary-hover rounded-xl transition-all bg-tr-primary text-tr-on-primary">
                <i class="fas fa-download mr-2"></i>ส่งออกข้อมูล
            </a>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <!-- Total Master Wallets -->
        <div class="rounded-xl p-6 text-white relative overflow-hidden bg-tr-navy">
            <div class="absolute top-0 right-0 w-32 h-32 opacity-5 rounded-full -mr-16 -mt-16 tr-card" border border-white/20 dark:border-white/10></div>
            <div class="relative">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 flex items-center justify-center tr-card" border border-white/20 dark:border-white/10>
                        <i class="fas fa-wallet text-2xl"></i>
                    </div>
                    <span class="text-xs px-3 py-1 rounded-full tr-card">Master</span>
                </div>
                <p class="text-3xl font-bold mb-1">{{ number_format($stats['total_master_wallets']) }}</p>
                <p class="text-white/85 text-sm">Master Wallets ทั้งหมด</p>
            </div>
        </div>

        <!-- Total Child Wallets -->
        <div class="rounded-xl p-6 text-white relative overflow-hidden bg-tr-navy">
            <div class="absolute top-0 right-0 w-32 h-32 opacity-5 rounded-full -mr-16 -mt-16 tr-card" border border-white/20 dark:border-white/10></div>
            <div class="relative">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 flex items-center justify-center tr-card" border border-white/20 dark:border-white/10>
                        <i class="fas fa-layer-group text-2xl"></i>
                    </div>
                    <span class="text-xs px-3 py-1 rounded-full tr-card">Child</span>
                </div>
                <p class="text-3xl font-bold mb-1">{{ number_format($stats['total_child_wallets']) }}</p>
                <p class="text-white/85 text-sm">Child Wallets ทั้งหมด</p>
            </div>
        </div>

        <!-- Active Users -->
        <div class="rounded-xl p-6 text-white relative overflow-hidden bg-tr-navy">
            <div class="absolute top-0 right-0 w-32 h-32 opacity-5 rounded-full -mr-16 -mt-16 tr-card" border border-white/20 dark:border-white/10></div>
            <div class="relative">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 flex items-center justify-center tr-card" border border-white/20 dark:border-white/10>
                        <i class="fas fa-users text-2xl"></i>
                    </div>
                    <span class="text-xs px-3 py-1 rounded-full tr-card">Users</span>
                </div>
                <p class="text-3xl font-bold mb-1">{{ number_format($stats['total_users_with_wallets']) }}</p>
                <p class="text-white/85 text-sm">ผู้ใช้ที่มีกระเป๋า</p>
            </div>
        </div>

        <!-- Total Balance -->
        <div class="style="background: var(--arrow-x-warning-gradient)" rounded-2xl shadow-xl p-6 text-white relative overflow-hidden">
            <div class="absolute top-0 right-0 w-32 h-32 opacity-5 rounded-full -mr-16 -mt-16 tr-card" border border-white/20 dark:border-white/10></div>
            <div class="relative">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 flex items-center justify-center tr-card" border border-white/20 dark:border-white/10>
                        <i class="fas fa-coins text-2xl"></i>
                    </div>
                    <span class="text-xs px-3 py-1 rounded-full tr-card">THB</span>
                </div>
                <p class="text-3xl font-bold mb-1">฿{{ number_format($stats['total_balance_thb'], 2) }}</p>
                <p class="text-tr-warning text-sm">มูลค่ารวมในระบบ</p>
            </div>
        </div>
    </div>

    <!-- Status Overview -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="p-6 border-l-4 border-tr-success tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted mb-1">กระเป๋าที่ใช้งานอยู่</p>
                    <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['active_wallets']) }}</p>
                </div>
                <div class="w-16 h-16 rounded-full flex items-center justify-center bg-tr-success-soft">
                    <i class="fas fa-check-circle text-3xl text-tr-success"></i>
                </div>
            </div>
        </div>

        <div class="p-6 border-l-4 border-tr-warning tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted mb-1">กระเป๋าที่ถูกล็อก</p>
                    <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['locked_wallets']) }}</p>
                </div>
                <div class="w-16 h-16 rounded-full flex items-center justify-center bg-tr-warning-soft">
                    <i class="fas fa-lock text-3xl text-tr-warning"></i>
                </div>
            </div>
        </div>

        <div class="p-6 border-l-4 border-tr-danger tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted mb-1">กระเป๋าที่ระงับ</p>
                    <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['suspended_wallets']) }}</p>
                </div>
                <div class="w-16 h-16 rounded-full flex items-center justify-center bg-tr-danger-soft">
                    <i class="fas fa-ban text-3xl text-tr-danger"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10 x-data="{ showFilters: false }">
        <button @click="showFilters = !showFilters" class="w-full flex items-center justify-between mb-4">
            <h3 class="text-lg font-bold text-tr-ink flex items-center">
                <i class="fas fa-filter text-tr-success mr-2"></i>
                ตัวกรอง
            </h3>
            <i class="fas fa-chevron-down transition-transform" :class="{ 'rotate-180': showFilters }"></i>
        </button>

        <form method="GET" x-show="showFilters" x-collapse class="grid md:grid-cols-4 gap-4">
            <!-- Type Filter -->
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">ประเภท</label>
                <select name="type" class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="master" {{ request('type') === 'master' ? 'selected' : '' }}>Master Wallet</option>
                    <option value="child" {{ request('type') === 'child' ? 'selected' : '' }}>Child Wallet</option>
                </select>
            </div>

            <!-- Status Filter -->
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">สถานะ</label>
                <select name="status" class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>ใช้งานอยู่</option>
                    <option value="locked" {{ request('status') === 'locked' ? 'selected' : '' }}>ล็อกอยู่</option>
                    <option value="suspended" {{ request('status') === 'suspended' ? 'selected' : '' }}>ระงับ</option>
                </select>
            </div>

            <!-- Search -->
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">ค้นหา</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="ชื่อผู้ใช้, อีเมล..." class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
            </div>

            <!-- Submit -->
            <div class="flex items-end">
                <button type="submit" class="w-full text-white font-semibold py-2 px-4 rounded-xl transition-all bg-tr-success-fill">
                    <i class="fas fa-search mr-2"></i>ค้นหา
                </button>
            </div>
        </form>
    </div>

    <!-- Wallets Table -->
    <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="text-white bg-tr-navy">
                    <tr>
                        <th class="px-6 py-4 text-left text-sm font-semibold">ผู้ใช้</th>
                        <th class="px-6 py-4 text-left text-sm font-semibold">ประเภท</th>
                        <th class="px-6 py-4 text-left text-sm font-semibold">ชื่อกระเป๋า</th>
                        <th class="px-6 py-4 text-left text-sm font-semibold">Child Wallets</th>
                        <th class="px-6 py-4 text-left text-sm font-semibold">สถานะ</th>
                        <th class="px-6 py-4 text-left text-sm font-semibold">สร้างเมื่อ</th>
                        <th class="px-6 py-4 text-center text-sm font-semibold">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($wallets as $wallet)
                    <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50 transition-colors">
                        <!-- User -->
                        <td class="px-6 py-4">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                    {{ strtoupper(substr($wallet->user->name, 0, 1)) }}
                                </div>
                                <div>
                                    <p class="font-semibold text-tr-ink">{{ $wallet->user->name }}</p>
                                    <p class="text-xs text-tr-muted">{{ $wallet->user->email }}</p>
                                </div>
                            </div>
                        </td>

                        <!-- Type -->
                        <td class="px-6 py-4">
                            @if($wallet->is_master_wallet)
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                    <i class="fas fa-crown mr-1"></i> Master
                                </span>
                            @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-info bg-tr-info-soft">
                                    <i class="fas fa-sitemap mr-1"></i> Child
                                </span>
                            @endif
                        </td>

                        <!-- Name -->
                        <td class="px-6 py-4">
                            <p class="font-medium text-tr-ink">{{ $wallet->name }}</p>
                            @if($wallet->derivation_index !== null)
                                <p class="text-xs text-tr-muted">Index: {{ $wallet->derivation_index }}</p>
                            @endif
                        </td>

                        <!-- Child Wallets Count -->
                        <td class="px-6 py-4">
                            @if($wallet->is_master_wallet)
                                <div class="flex items-center space-x-2">
                                    <span class="text-lg font-bold text-tr-ink">{{ $wallet->derived_wallets_count }}</span>
                                    <span class="text-xs text-tr-muted">wallets</span>
                                </div>
                            @else
                                <span class="text-tr-muted">-</span>
                            @endif
                        </td>

                        <!-- Status -->
                        <td class="px-6 py-4">
                            @if($wallet->status === 'active')
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                    <i class="fas fa-check-circle mr-1"></i> ใช้งาน
                                </span>
                            @elseif($wallet->status === 'locked')
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-warning bg-tr-warning-soft">
                                    <i class="fas fa-lock mr-1"></i> ล็อก
                                </span>
                            @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-danger bg-tr-danger-soft">
                                    <i class="fas fa-ban mr-1"></i> ระงับ
                                </span>
                            @endif
                        </td>

                        <!-- Created At -->
                        <td class="px-6 py-4">
                            <p class="text-sm text-tr-ink">{{ $wallet->created_at->format('d/m/Y') }}</p>
                            <p class="text-xs text-tr-muted">{{ $wallet->created_at->format('H:i') }}</p>
                        </td>

                        <!-- Actions -->
                        <td class="px-6 py-4">
                            <div class="flex items-center justify-center space-x-2">
                                <a href="{{ route('admin.crypto.hd-wallets.show', $wallet->id) }}" class="p-2 hover:bg-tr-info-soft text-tr-info rounded-xl transition-colors bg-tr-info-soft" title="ดูรายละเอียด">
                                    <i class="fas fa-eye"></i>
                                </a>
                                @if($wallet->status === 'active')
                                    <button onclick="lockWallet({{ $wallet->id }})" class="p-2 hover:bg-tr-warning-soft text-tr-warning rounded-xl transition-colors bg-tr-warning-soft" title="ล็อกกระเป๋า">
                                        <i class="fas fa-lock"></i>
                                    </button>
                                @else
                                    <button onclick="unlockWallet({{ $wallet->id }})" class="p-2 hover:bg-tr-success-soft text-tr-success rounded-xl transition-colors bg-tr-success-soft" title="ปลดล็อก">
                                        <i class="fas fa-unlock"></i>
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center">
                            <i class="fas fa-wallet text-5xl text-tr-muted mb-4"></i>
                            <p class="text-tr-muted">ไม่พบข้อมูลกระเป๋าเงิน</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($wallets->hasPages())
        <div class="px-6 py-4 dark:bg-gray-800/50/50 border-t border-tr-border bg-tr-sunken">
            {{ $wallets->links('components.royal.pagination') }}
        </div>
        @endif
    </div>

</div>

@push('scripts')
<script>
function lockWallet(walletId) {
    if (confirm('คุณต้องการล็อกกระเป๋านี้หรือไม่?')) {
        fetch(`/admin/crypto/hd-wallets/${walletId}/lock`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ minutes: 30, reason: 'Locked by admin' })
        }).then(() => window.location.reload());
    }
}

function unlockWallet(walletId) {
    if (confirm('คุณต้องการปลดล็อกกระเป๋านี้หรือไม่?')) {
        fetch(`/admin/crypto/hd-wallets/${walletId}/unlock`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            }
        }).then(() => window.location.reload());
    }
}
</script>
@endpush
@endsection
