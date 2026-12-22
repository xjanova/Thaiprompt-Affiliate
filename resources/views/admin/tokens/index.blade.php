@extends('layouts.admin-v3')

@section('title', 'TPIX Token Management')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex justify-between items-center">
        <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
            <i class="fas fa-coins" style="color: var(--arrow-x-warning)"></i>
            TPIX Token Management
        </h1>
        <a href="{{ route('admin.tokens.import-cmc') }}"
           class="px-6 py-3 text-tr-ink rounded-xl transition-all"
           style="background: linear-gradient(to right, var(--arrow-x-info), var(--arrow-x-primary-end))">
            <i class="fas fa-download"></i> Import from CMC
        </a>
    </div>

    {{-- Statistics Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
        <div class="rounded-xl p-6 text-tr-ink" style="background: var(--arrow-x-primary-gradient)">
            <h6 class="text-sm opacity-80 mb-2">Total Tokens</h6>
            <h2 class="text-3xl font-bold">{{ $stats['total'] ?? 0 }}</h2>
        </div>
        <div class="rounded-xl p-6 text-tr-ink" style="background: linear-gradient(to bottom right, var(--arrow-x-success), var(--arrow-x-info))">
            <h6 class="text-sm opacity-80 mb-2">Active Tokens</h6>
            <h2 class="text-3xl font-bold">{{ $stats['active'] ?? 0 }}</h2>
        </div>
        <div class="rounded-xl p-6 text-tr-ink" style="background: linear-gradient(to bottom right, var(--arrow-x-warning), var(--arrow-x-accent))">
            <h6 class="text-sm opacity-80 mb-2">Pending Approval</h6>
            <h2 class="text-3xl font-bold">{{ $stats['pending'] ?? 0 }}</h2>
        </div>
        <div class="rounded-xl p-6 text-tr-ink" style="background: linear-gradient(to bottom right, var(--arrow-x-info), var(--arrow-x-primary-end))">
            <h6 class="text-sm opacity-80 mb-2">Total Market Cap</h6>
            <h2 class="text-3xl font-bold">{{ number_format($stats['total_market_cap'] ?? 0, 2) }} TPIX</h2>
        </div>
    </div>

    {{-- Filters --}}
    <div class="border border-tr-border rounded-xl p-6 bg-tr-surface">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
            {{-- Search Input --}}
            <div>
                <input type="text"
                       name="search"
                       class="w-full px-4 py-3 rounded-xl border-2 border-tr-field text-tr-ink placeholder:text-tr-muted focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface"
                       placeholder="Search tokens..."
                       value="{{ request('search') }}">
            </div>

            {{-- Status Select --}}
            <div>
                <select name="status"
                        class="w-full px-4 py-3 rounded-xl border-2 border-tr-field text-tr-ink focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">All Status</option>
                    <option value="draft" {{ request('status') == 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>Active</option>
                    <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>Rejected</option>
                </select>
            </div>

            {{-- Category Select --}}
            <div>
                <select name="category"
                        class="w-full px-4 py-3 rounded-xl border-2 border-tr-field text-tr-ink focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">All Categories</option>
                    <option value="defi" {{ request('category') == 'defi' ? 'selected' : '' }}>DeFi</option>
                    <option value="gamefi" {{ request('category') == 'gamefi' ? 'selected' : '' }}>GameFi</option>
                    <option value="meme" {{ request('category') == 'meme' ? 'selected' : '' }}>Meme</option>
                    <option value="utility" {{ request('category') == 'utility' ? 'selected' : '' }}>Utility</option>
                </select>
            </div>

            {{-- Sort Select --}}
            <div>
                <select name="sort"
                        class="w-full px-4 py-3 rounded-xl border-2 border-tr-field text-tr-ink focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="created_at" {{ request('sort') == 'created_at' ? 'selected' : '' }}>Newest First</option>
                    <option value="market_cap" {{ request('sort') == 'market_cap' ? 'selected' : '' }}>Market Cap</option>
                    <option value="holders" {{ request('sort') == 'holders' ? 'selected' : '' }}>Holders</option>
                    <option value="volume" {{ request('sort') == 'volume' ? 'selected' : '' }}>Volume</option>
                </select>
            </div>

            {{-- Filter Button --}}
            <div>
                <button type="submit"
                        class="w-full px-6 py-3 rounded-xl font-semibold transform transition-all duration-300 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-filter mr-2"></i> Filter
                </button>
            </div>
        </form>
    </div>

    {{-- Tokens Table --}}
    <div class="border border-tr-border rounded-xl overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-navy">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-white uppercase tracking-wider">
                            Token
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-white uppercase tracking-wider">
                            Creator
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-white uppercase tracking-wider">
                            Status
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-white uppercase tracking-wider">
                            Market Cap
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-white uppercase tracking-wider">
                            Holders
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-white uppercase tracking-wider">
                            24h Volume
                        </th>
                        <th class="px-6 py-4 text-right text-xs font-bold text-white uppercase tracking-wider">
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @forelse($tokens as $token)
                    <tr class="hover:bg-tr-sunken transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center gap-3">
                                @if($token->logo)
                                    <img src="{{ asset('storage/' . $token->logo) }}"
                                         class="w-10 h-10 rounded-full ring-2 ring-tr-gold-line"
                                         alt="{{ $token->name }}">
                                @else
                                    <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-sm ring-2 ring-tr-gold-line bg-tr-raised border border-tr-gold-line">
                                        {{ substr($token->symbol, 0, 1) }}
                                    </div>
                                @endif
                                <div>
                                    <div class="text-sm font-bold text-tr-ink">
                                        {{ $token->name }}
                                    </div>
                                    <div class="text-xs text-tr-muted">
                                        {{ $token->symbol }}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            @if($token->creator)
                                <div class="text-sm text-tr-ink">
                                    {{ $token->creator->name }}
                                </div>
                                <div class="text-xs text-tr-muted">
                                    {{ $token->creator->email }}
                                </div>
                            @else
                                <div class="text-sm text-tr-muted italic">
                                    ไม่ระบุผู้สร้าง
                                </div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold {{ $token->status == 'active' ? 'text-tr-success bg-tr-success-soft' : '' }}
                                         {{ $token->status == 'pending' ? 'text-tr-warning bg-tr-warning-soft' : '' }}
                                         {{ $token->status == 'rejected' ? 'text-tr-danger bg-tr-danger-soft' : '' }}
                                         {{ $token->status == 'draft' ? 'text-tr-ink bg-tr-sunken' : '' }}">
                                {{ ucfirst($token->status) }}
                            </span>
                            @if($token->is_verified)
                                <i class="fas fa-check-circle text-tr-success ml-1"
                                   title="Verified"></i>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-tr-ink">
                            {{ number_format($token->market_cap ?? 0, 2) }} TPIX
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                            {{ number_format($token->holders_count ?? 0) }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                            {{ number_format($token->volume_24h ?? 0, 2) }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('admin.tokens.show', $token->id) }}"
                                   class="px-3 py-2 rounded-lg hover:bg-tr-primary-hover transform transition-all bg-tr-primary text-tr-on-primary"
                                   title="ดูรายละเอียด">
                                    <i class="fas fa-eye"></i>
                                </a>
                                @if($token->status == 'pending')
                                <form action="{{ route('admin.tokens.approve', $token->id) }}"
                                      method="POST"
                                      class="inline-block">
                                    @csrf
                                    <button type="submit"
                                            class="px-3 py-2 rounded-lg hover:opacity-90 text-white transform transition-all bg-tr-success-fill"
                                            onclick="return confirm('Approve this token?')"
                                            title="อนุมัติ Token">
                                        <i class="fas fa-check"></i>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center justify-center gap-3">
                                <div class="text-6xl">🔍</div>
                                <div class="text-lg font-medium text-tr-muted">
                                    No tokens found
                                </div>
                                <div class="text-sm text-tr-muted">
                                    Try adjusting your search or filters
                                </div>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="px-6 py-4 border-t border-tr-border bg-tr-sunken">
            {{ $tokens->links('components.royal.pagination') }}
        </div>
    </div>
</div>
@endsection
