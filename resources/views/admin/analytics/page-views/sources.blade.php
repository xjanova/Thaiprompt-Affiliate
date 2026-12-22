@extends('layouts.admin-royal')

@section('title', 'แหล่งที่มาของผู้เข้าชม')

@section('content')
<x-royal.page-header title="แหล่งที่มาของผู้เข้าชม" icon="fa-link" sub="ผู้เข้าชมมาจากที่ใด" :back="route('admin.analytics.page-views.index', ['period' => $period])">
    @include('admin.analytics.page-views._period')
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 gap-3 md:gap-4">
        <x-royal.kpi label="เข้าโดยตรง (Direct)" icon="fa-arrow-right-to-bracket" :value="number_format($directVsReferral['direct'])" note="จำนวนครั้งที่ไม่มีเว็บต้นทาง" />
        <x-royal.kpi label="จากเว็บอื่น (Referral)" icon="fa-share-nodes" tone="info" :value="number_format($directVsReferral['referral'])" note="จำนวนครั้งที่มีเว็บต้นทาง" />
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        <x-royal.card title="โดเมนต้นทาง" icon="fa-globe" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>โดเมน</th><th class="num">ครั้ง</th></tr></thead>
                    <tbody>
                        @forelse($referrers as $ref)
                            <tr>
                                <td data-label="โดเมน"><span class="break-all">{{ $ref->referrer_domain }}</span></td>
                                <td data-label="ครั้ง" class="num">{{ number_format($ref->visits) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="แคมเปญ UTM" icon="fa-bullseye" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แหล่ง / แคมเปญ</th><th>สื่อ</th><th class="num">ครั้ง</th><th class="num">ผู้เข้าชมไม่ซ้ำ</th></tr></thead>
                    <tbody>
                        @forelse($campaigns as $campaign)
                            <tr>
                                <td data-label="แหล่ง / แคมเปญ"><span class="block break-all">{{ $campaign->utm_source }}<span class="sub">{{ $campaign->utm_campaign ?? '—' }}</span></span></td>
                                <td data-label="สื่อ">{{ $campaign->utm_medium ?? '—' }}</td>
                                <td data-label="ครั้ง" class="num">{{ number_format($campaign->visits) }}</td>
                                <td data-label="ผู้เข้าชมไม่ซ้ำ" class="num">{{ number_format($campaign->unique_visitors) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="full"><x-royal.empty title="ยังไม่มีข้อมูล UTM" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection
