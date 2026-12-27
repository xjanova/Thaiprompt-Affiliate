{{-- รายงานสายงาน/Affiliate: สมาชิก คอมมิชชั่น ตำแหน่ง --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงานสายงาน/Affiliate')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงานสายงาน/Affiliate', 'icon' => 'fa-people-group', 'sub' => 'สมาชิก คอมมิชชั่น และตำแหน่ง', 'type' => 'mlm'])

@php
    $s = $report['summary'] ?? [];
    $ranks = collect($report['rank_distribution'] ?? []);
    // ค่าตรงกับ enum mlm_commissions.type
    $typeLabels = ['unilevel_direct' => 'ยูนิเลเวล (ชั้นตรง)', 'unilevel_indirect' => 'ยูนิเลเวล (ชั้นลึก)', 'unilevel_rollup' => 'ยูนิเลเวล (Roll-up)', 'binary_pair' => 'ไบนารี (จับคู่)', 'binary_matching' => 'ไบนารี (Matching)', 'sponsor_bonus' => 'โบนัสผู้แนะนำ', 'rank_bonus' => 'โบนัสตำแหน่ง', 'leadership_bonus' => 'โบนัสผู้นำ', 'matching_bonus' => 'Matching โบนัส', 'pool_bonus' => 'โบนัสกองกลาง'];
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'สมาชิกทั้งหมด', 'value' => number_format($s['total_affiliates'] ?? 0), 'icon' => 'fa-users', 'note' => '+'.number_format($s['new_affiliates'] ?? 0).' ใหม่'],
        ['label' => 'สมาชิก Active', 'value' => number_format($s['active_affiliates'] ?? 0), 'icon' => 'fa-user-check', 'tone' => 'success'],
        ['label' => 'คอมมิชชั่นรวม', 'value' => '฿'.number_format($s['total_commissions'] ?? 0, 2), 'icon' => 'fa-hand-holding-dollar'],
        ['label' => 'รอจ่าย', 'value' => '฿'.number_format($s['pending_commissions'] ?? 0, 2), 'icon' => 'fa-hourglass-half', 'tone' => 'warning'],
    ]" />

    <div class="tr-report">
        @include('admin.unified-reports._chart', ['title' => 'การกระจายตำแหน่ง (Rank)', 'icon' => 'fa-medal', 'cfg' => [
            'type' => 'bar', 'horizontal' => true,
            'labels' => $ranks->map(fn ($r) => data_get($r, 'name') ?? '—')->all(),
            'series' => [['label' => 'สมาชิก', 'data' => $ranks->map(fn ($r) => data_get($r, 'count', 0))->all(), 'color' => '--tr-chart']],
        ]])

        <x-royal.card title="คอมมิชชั่นตามประเภท" icon="fa-layer-group" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ประเภท</th><th class="num">รายการ</th><th class="num">ยอดรวม</th></tr></thead>
                    <tbody>
                        @forelse(($report['commission_by_type'] ?? []) as $row)
                            <tr>
                                <td data-label="ประเภท">{{ $typeLabels[data_get($row, 'type')] ?? data_get($row, 'type', '—') }}</td>
                                <td data-label="รายการ" class="num">{{ number_format(data_get($row, 'count', 0)) }}</td>
                                <td data-label="ยอดรวม" class="num">฿{{ number_format(data_get($row, 'total', 0), 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">

        <x-royal.card title="ผู้มีรายได้สูงสุด" icon="fa-trophy" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>ชื่อ</th><th class="num">รายได้</th></tr></thead>
                    <tbody>
                        @php \App\Services\Classroom\CourseHonours::prime(array_merge(array_column($report['top_earners'] ?? [], 'user_id'), array_column($report['top_recruiters'] ?? [], 'id'))); @endphp
                        @forelse(($report['top_earners'] ?? []) as $i => $earner)
                            <tr>
                                <td data-label="#">{{ $i + 1 }}</td>
                                <td data-label="ชื่อ">{{ data_get($earner, 'user.name') ?? '—' }} <x-course-honours :user="data_get($earner, 'user_id')" :size="20" /></td>
                                <td data-label="รายได้" class="num">฿{{ number_format(data_get($earner, 'total_earned', 0), 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="ผู้แนะนำสมาชิกสูงสุด" icon="fa-user-plus" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>ชื่อ</th><th class="num">จำนวน</th></tr></thead>
                    <tbody>
                        @forelse(($report['top_recruiters'] ?? []) as $i => $recruiter)
                            <tr>
                                <td data-label="#">{{ $i + 1 }}</td>
                                <td data-label="ชื่อ">{{ data_get($recruiter, 'name') ?? '—' }} <x-course-honours :user="data_get($recruiter, 'id')" :size="20" /></td>
                                <td data-label="จำนวน" class="num">{{ number_format(data_get($recruiter, 'referrals_count', 0)) }} คน</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection
