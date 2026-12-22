{{--
/**
 * หน้า Traffic Sources Analytics
 */
--}}

@extends('layouts.admin-v3')

@section('title', 'Traffic Sources')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <span class="text-3xl">🔗</span>
                แหล่งที่มาของ Traffic
            </h1>
            <p class="mt-2 text-tr-muted">
                วิเคราะห์ว่าผู้เข้าชมมาจากที่ใด
            </p>
        </div>

        <div class="mt-4 md:mt-0 flex items-center gap-4">
            <select onchange="window.location.href = '?period=' + this.value"
                    class="px-4 py-2 border border-tr-field rounded-lg bg-tr-surface">
                <option value="7days" {{ $period === '7days' ? 'selected' : '' }}>7 วันล่าสุด</option>
                <option value="30days" {{ $period === '30days' ? 'selected' : '' }}>30 วันล่าสุด</option>
            </select>

            <a href="{{ route('admin.analytics.page-views.index') }}"
               class="px-4 py-2 hover:bg-tr-sunken rounded-lg flex items-center gap-2 transition bg-tr-surface border border-tr-border text-tr-ink">
                <i class="fas fa-arrow-left"></i>
                <span>กลับ</span>
            </a>
        </div>
    </div>

    {{-- Direct vs Referral --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-8">
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <p class="text-lg opacity-90">Direct Traffic</p>
            <p class="text-4xl font-bold mt-2">{{ number_format($directVsReferral['direct']) }}</p>
            <p class="text-sm opacity-75 mt-1">ผู้เข้าชมโดยตรง</p>
        </div>
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <p class="text-lg opacity-90">Referral Traffic</p>
            <p class="text-4xl font-bold mt-2">{{ number_format($directVsReferral['referral']) }}</p>
            <p class="text-sm opacity-75 mt-1">จากเว็บอื่น/แคมเปญ</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Top Referrers --}}
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            <div class="p-6 border-b border-tr-border">
                <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                    <span>🌐</span>
                    Referrer Domains
                </h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-tr-sunken">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Domain</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">Visits</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line">
                        @forelse($referrers as $ref)
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-6 py-4 text-sm text-tr-ink">{{ $ref->referrer_domain }}</td>
                            <td class="px-6 py-4 text-right text-sm font-semibold text-tr-success">{{ number_format($ref->visits) }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="2" class="px-6 py-8 text-center text-tr-muted">ไม่มีข้อมูล</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- UTM Campaigns --}}
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            <div class="p-6 border-b border-tr-border">
                <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                    <span>🎯</span>
                    UTM Campaigns
                </h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-tr-sunken">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Source/Campaign</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">Visits</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line">
                        @forelse($campaigns as $campaign)
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-6 py-4">
                                <div class="text-sm text-tr-ink">{{ $campaign->utm_source }}</div>
                                <div class="text-xs text-tr-muted">{{ $campaign->utm_campaign ?? '-' }}</div>
                            </td>
                            <td class="px-6 py-4 text-right text-sm font-semibold text-tr-gold-ink">{{ number_format($campaign->visits) }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="2" class="px-6 py-8 text-center text-tr-muted">ไม่มี UTM tracking</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
