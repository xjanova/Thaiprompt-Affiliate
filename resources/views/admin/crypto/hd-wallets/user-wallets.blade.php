@extends('layouts.admin-v3')

@section('title', 'User HD Wallets')

@section('content')
<div class="">
    <div class="">

        <!-- Alpine.js Language Switcher -->
        <div x-data="{ open: false, currentLang: '🇹🇭 ไทย' }" class="flex justify-end mb-6">
            <div class="relative">
                <button @click="open = !open" class="flex items-center space-x-2 px-4 py-2 transition-all tr-card">
                    <span class="text-sm font-medium text-tr-ink" x-text="currentLang"></span>
                    <svg class="w-4 h-4 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="open" @click.away="open = false" x-transition class="absolute right-0 mt-2 w-48 shadow-xl py-2 z-50 tr-card" border border-white/20 dark:border-white/10>
                    <a href="#" @click.prevent="currentLang = '🇹🇭 ไทย'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-warning-soft">🇹🇭 ไทย</a>
                    <a href="#" @click.prevent="currentLang = '🇬🇧 English'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-warning-soft">🇬🇧 English</a>
                    <a href="#" @click.prevent="currentLang = '🇨🇳 中文'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-warning-soft">🇨🇳 中文</a>
                    <a href="#" @click.prevent="currentLang = '🇯🇵 日本語'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-warning-soft">🇯🇵 日本語</a>
                </div>
            </div>
        </div>

        <!-- Gradient Header -->
        <div class="relative overflow-hidden rounded-xl p-8 mb-8 bg-tr-navy">
            <div class="bg-black/10 absolute inset-0"></div>
            <div class="relative flex items-center">
                <div class="w-16 h-16 flex items-center justify-center mr-4 tr-card" border border-white/20 dark:border-white/10>
                    <svg class="w-9 h-9 text-tr-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white mb-2" data-translate>User HD Wallets</h1>
                    <p class="text-white/85" data-translate>กระเป๋าเงิน HD ของผู้ใช้งาน</p>
                </div>
            </div>
        </div>

        <!-- Search and Filter Section -->
        <div class="p-6 mb-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Search Input -->
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>
                    <input type="text"
                           id="searchWallets"
                           class="w-full pl-12 pr-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                           placeholder="ค้นหากระเป๋าผู้ใช้..."
                           data-translate-placeholder>
                </div>

                <!-- Currency Filter -->
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                        </svg>
                    </div>
                    <select id="filterCurrency"
                            class="w-full pl-12 pr-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all appearance-none">
                        <option value="" data-translate>สกุลเงินทั้งหมด</option>
                        <option value="BTC">Bitcoin (BTC)</option>
                        <option value="ETH">Ethereum (ETH)</option>
                        <option value="USDT">Tether (USDT)</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Wallets Table -->
        <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
            <div class="px-8 py-6 bg-tr-navy">
                <h2 class="text-2xl font-bold text-white" data-translate>รายการกระเป๋าผู้ใช้</h2>
            </div>

            <div class="p-6">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ผู้ใช้</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ที่อยู่กระเป๋า</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>สกุลเงิน</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ยอดคงเหลือ</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ธุรกรรม</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>กิจกรรมล่าสุด</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>สถานะ</th>
                                <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase" data-translate>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line tr-card">
                            @forelse($userWallets ?? [] as $wallet)
                                <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50 transition-colors">
                                    <!-- User -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="w-10 h-10 rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                                <span class="text-tr-gold-ink font-bold text-sm">{{ substr($wallet->user_name ?? 'N', 0, 1) }}</span>
                                            </div>
                                            <span class="text-sm font-medium text-tr-ink">{{ $wallet->user_name ?? 'N/A' }}</span>
                                        </div>
                                    </td>

                                    <!-- Wallet Address -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <code class="px-3 py-1 text-tr-ink rounded-xl text-xs font-mono bg-tr-sunken">
                                            {{ Str::limit($wallet->address ?? 'N/A', 20) }}
                                        </code>
                                    </td>

                                    <!-- Currency -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex px-3 py-1 text-tr-warning rounded-full text-xs font-semibold bg-tr-warning-soft">
                                            {{ $wallet->currency ?? 'BTC' }}
                                        </span>
                                    </td>

                                    <!-- Balance -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="w-8 h-8 rounded-xl flex items-center justify-center mr-2 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                                <span class="text-tr-gold-ink font-bold text-xs">₿</span>
                                            </div>
                                            <span class="text-sm font-semibold text-tr-ink">{{ $wallet->balance ?? '0' }}</span>
                                        </div>
                                    </td>

                                    <!-- Transactions -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex px-3 py-1 text-tr-info rounded-full text-xs font-semibold bg-tr-info-soft">
                                            {{ $wallet->transactions_count ?? '0' }} <span class="ml-1" data-translate>รายการ</span>
                                        </span>
                                    </td>

                                    <!-- Last Activity -->
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                        {{ isset($wallet->last_activity) ? date('M d, Y', strtotime($wallet->last_activity)) : 'Never' }}
                                    </td>

                                    <!-- Status -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold {{ ($wallet->status ?? 'active') == 'active' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-ink bg-tr-sunken' }}">
                                            {{ ucfirst($wallet->status ?? 'Active') }}
                                        </span>
                                    </td>

                                    <!-- Actions -->
                                    <td class="px-6 py-4 whitespace-nowrap text-right">
                                        <button onclick="viewWallet({{ $wallet->id }})" class="inline-flex items-center px-3 py-2 rounded-xl transition-all transform bg-tr-primary text-tr-on-primary">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-6 py-12 text-center">
                                        <div class="flex flex-col items-center justify-center">
                                            <div class="w-16 h-16 rounded-full flex items-center justify-center mb-4 bg-tr-sunken">
                                                <svg class="w-8 h-8 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                                </svg>
                                            </div>
                                            <p class="text-tr-muted text-lg font-medium" data-translate>ไม่พบกระเป๋าผู้ใช้</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
function viewWallet(id) {
    console.log('Viewing wallet:', id);
}
</script>
@endsection
