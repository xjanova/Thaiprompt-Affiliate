@extends('layouts.admin-royal')

@section('title', 'แหล่งที่มาของผู้เข้าชม')

@section('content')
<x-royal.page-header title="แหล่งที่มาของผู้เข้าชม" icon="fa-link" sub="ผู้เข้าชมมาจากที่ใด">
    @include('admin.analytics.page-views._period')
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.analytics.page-views._tabs')

    <x-royal.stats :items="[
        ['label' => 'เข้าโดยตรง (Direct)', 'value' => number_format($directVsReferral['direct']), 'icon' => 'fa-arrow-right-to-bracket', 'note' => 'จำนวนครั้งที่ไม่มีเว็บต้นทาง'],
        ['label' => 'จากเว็บอื่น (Referral)', 'value' => number_format($directVsReferral['referral']), 'icon' => 'fa-share-nodes', 'tone' => 'info', 'note' => 'จำนวนครั้งที่มีเว็บต้นทาง'],
    ]" />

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
