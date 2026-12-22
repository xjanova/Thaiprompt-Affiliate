{{-- รายงานบุคลากร (HRM) --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงานบุคลากร')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงานบุคลากร', 'icon' => 'fa-id-badge', 'sub' => 'พนักงาน การเข้างาน และเงินเดือน', 'type' => 'hrm'])

@php
    $s = $report['summary'] ?? [];
    $att = $report['attendance'] ?? [];
    $pay = $report['payroll'] ?? [];
    $netChange = $s['net_change'] ?? 0;
@endphp

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="พนักงานทั้งหมด" icon="fa-users" :value="number_format($s['total_employees'] ?? 0)" />
        <x-royal.kpi label="พนักงานใหม่" icon="fa-user-plus" tone="success" :value="number_format($s['new_employees'] ?? 0)" note="ในช่วงเวลานี้" />
        <x-royal.kpi label="พนักงานลาออก" icon="fa-user-minus" tone="danger" :value="number_format($s['left_employees'] ?? 0)" note="ในช่วงเวลานี้" />
        <x-royal.kpi label="เปลี่ยนแปลงสุทธิ" icon="fa-scale-balanced" :tone="$netChange >= 0 ? 'success' : 'danger'" :value="($netChange > 0 ? '+' : '').number_format($netChange)" />
    </div>

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5">
        <x-royal.card title="จำนวนพนักงานตามแผนก" icon="fa-sitemap" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แผนก</th><th class="num">คน</th></tr></thead>
                    <tbody>
                        {{-- แผนกมาจาก DB::table() จึงเป็น stdClass — อ่านด้วย data_get() --}}
                        @forelse(($report['departments'] ?? []) as $dept)
                            <tr>
                                <td data-label="แผนก">{{ data_get($dept, 'name') ?? '—' }}</td>
                                <td data-label="คน" class="num">{{ number_format(data_get($dept, 'count', 0)) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="สถิติการเข้างาน" icon="fa-clipboard-user">
            <dl class="tr-dl">
                <div><dt>มาทำงาน</dt><dd class="tr-num">{{ number_format($att['present'] ?? 0) }}</dd></div>
                <div><dt>ขาด</dt><dd class="tr-num">{{ number_format($att['absent'] ?? 0) }}</dd></div>
                <div><dt>สาย</dt><dd class="tr-num">{{ number_format($att['late'] ?? 0) }}</dd></div>
                <div><dt>ลา</dt><dd class="tr-num">{{ number_format($att['leave'] ?? 0) }}</dd></div>
                <div><dt>อัตราการมาทำงาน</dt><dd class="tr-num">{{ $att['attendance_rate'] ?? 0 }}%</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="เงินเดือน" icon="fa-money-bill-wave">
            <dl class="tr-dl">
                <div><dt>ยอดจ่ายรวม</dt><dd class="tr-num">฿{{ number_format($pay['total_payroll'] ?? 0, 2) }}</dd></div>
                <div><dt>พนักงานที่ได้รับ</dt><dd class="tr-num">{{ number_format($pay['employee_count'] ?? 0) }} คน</dd></div>
                <div><dt>เฉลี่ยต่อคน</dt><dd class="tr-num">฿{{ number_format($pay['average_salary'] ?? 0, 2) }}</dd></div>
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection
