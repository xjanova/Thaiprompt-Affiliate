{{-- รายงานการเรียนรู้: หลักสูตร การลงทะเบียน การเรียนจบ --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงานการเรียนรู้')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงานการเรียนรู้', 'icon' => 'fa-graduation-cap', 'sub' => 'หลักสูตรและการลงทะเบียน', 'type' => 'learning'])

@php
    $s = $report['summary'] ?? [];
    $enrollments = collect($report['enrollments'] ?? []);
@endphp

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="หลักสูตรทั้งหมด" icon="fa-book-open" :value="number_format($s['total_courses'] ?? 0)" note="หลักสูตรที่เปิดสอน" />
        <x-royal.kpi label="การลงทะเบียน" icon="fa-user-plus" tone="info" :value="number_format($s['total_enrollments'] ?? 0)" note="ในช่วงเวลานี้" />
        <x-royal.kpi label="เรียนจบ" icon="fa-circle-check" tone="success" :value="number_format($s['completions'] ?? 0)" note="ในช่วงเวลานี้" />
        <x-royal.kpi label="อัตราการเรียนจบ" icon="fa-percent" :value="($s['completion_rate'] ?? 0).'%'" />
    </div>

    @include('admin.unified-reports._chart', ['title' => 'แนวโน้มการลงทะเบียน', 'icon' => 'fa-chart-line', 'cfg' => [
        'type' => 'line',
        'labels' => $enrollments->pluck('date')->all(),
        'series' => [['label' => 'การลงทะเบียน', 'data' => $enrollments->pluck('count')->all(), 'color' => '--tr-chart']],
    ]])

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        <x-royal.card title="หลักสูตรยอดนิยม" icon="fa-ranking-star" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>หลักสูตร</th><th class="num">ผู้ลงทะเบียน</th></tr></thead>
                    <tbody>
                        @forelse(($report['courses'] ?? []) as $i => $course)
                            <tr>
                                <td data-label="#">{{ $i + 1 }}</td>
                                <td data-label="หลักสูตร">{{ data_get($course, 'title') ?? '—' }}</td>
                                <td data-label="ผู้ลงทะเบียน" class="num">{{ number_format(data_get($course, 'enrollments_count', 0)) }} คน</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="อัตราการเรียนจบรายหลักสูตร" icon="fa-percent" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>หลักสูตร</th><th class="num">จบ / ลงทะเบียน</th><th class="num">อัตรา</th></tr></thead>
                    <tbody>
                        @forelse(($report['completion_rate'] ?? []) as $course)
                            <tr>
                                <td data-label="หลักสูตร">{{ data_get($course, 'title') ?? '—' }}</td>
                                <td data-label="จบ / ลงทะเบียน" class="num">{{ number_format(data_get($course, 'completions', 0)) }} / {{ number_format(data_get($course, 'total_enrollments', 0)) }}</td>
                                <td data-label="อัตรา" class="num">{{ data_get($course, 'completion_rate', 0) }}%</td>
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
