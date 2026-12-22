@extends('layouts.admin-v3')

@section('title', 'Child HD Wallets')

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
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white mb-2" data-translate>Child HD Wallets</h1>
                    <p class="text-white/85" data-translate>กระเป๋าเงินลูกจาก Master Wallet</p>
                </div>
            </div>
        </div>

        <!-- Wallets Table -->
        <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
            <div class="px-8 py-6 bg-tr-navy">
                <h2 class="text-2xl font-bold text-white" data-translate>รายการ Child Wallets</h2>
            </div>

            <div class="p-6">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase">ID</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>Parent</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ที่อยู่</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ยอดคงเหลือ</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase">Path</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>สถานะ</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>สร้างเมื่อ</th>
                                <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase" data-translate>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line tr-card">
                            @forelse($childWallets ?? [] as $wallet)
                                <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-tr-ink">#{{ $wallet->id }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">{{ $wallet->parent_name ?? 'N/A' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <code class="px-3 py-1 text-tr-ink rounded-xl text-xs font-mono bg-tr-sunken">
                                            {{ Str::limit($wallet->address ?? 'N/A', 20) }}
                                        </code>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="w-8 h-8 rounded-xl flex items-center justify-center mr-2 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                                <span class="text-tr-gold-ink font-bold text-xs">₿</span>
                                            </div>
                                            <span class="text-sm font-semibold text-tr-ink">{{ $wallet->balance ?? '0' }} {{ $wallet->currency ?? 'BTC' }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <code class="text-xs text-tr-muted font-mono">{{ $wallet->derivation_path ?? 'N/A' }}</code>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold {{ ($wallet->status ?? 'active') == 'active' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-ink bg-tr-sunken' }}">
                                            {{ ucfirst($wallet->status ?? 'Active') }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                        {{ isset($wallet->created_at) ? $wallet->created_at->format('M d, Y') : 'N/A' }}
                                    </td>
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
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                </svg>
                                            </div>
                                            <p class="text-tr-muted text-lg font-medium" data-translate>ไม่พบ Child Wallets</p>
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
