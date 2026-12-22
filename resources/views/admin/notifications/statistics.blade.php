@extends('layouts.admin-royal')

@section('title', 'สถิติการแจ้งเตือน')

@section('content')
<x-royal.page-header title="สถิติการแจ้งเตือน" icon="fa-chart-simple" sub="ภาพรวมการแจ้งเตือนในระบบ" :back="route('admin.notifications.index')" />

@php
    $share = fn ($n) => $stats['total'] > 0 ? round($n / $stats['total'] * 100, 1).'%' : null;
    $byType = $stats['by_type']->sortByDesc('count')->values();
    $byPriority = $stats['by_priority']->sortBy(fn ($i) => array_search($i->priority, ['low', 'normal', 'high', 'urgent']))->values();
@endphp

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="การแจ้งเตือนทั้งหมด" icon="fa-bell" :value="number_format($stats['total'])" />
        <x-royal.kpi label="ยังไม่ได้อ่าน" icon="fa-envelope" tone="warning" :value="number_format($stats['unread'])" :note="$share($stats['unread'])" />
        <x-royal.kpi label="อ่านแล้ว" icon="fa-envelope-open" tone="success" :value="number_format($stats['read'])" :note="'อัตราการอ่าน '.$stats['read_rate'].'%'" />
        <x-royal.kpi label="ประกาศทั่วไป" icon="fa-bullhorn" tone="info" :value="number_format($stats['broadcast'])" :note="$share($stats['broadcast'])" />
    </div>

    <div class="grid grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="วันนี้" icon="fa-clock" :value="number_format($stats['today'])" />
        <x-royal.kpi label="สัปดาห์นี้" icon="fa-calendar-week" :value="number_format($stats['this_week'])" />
        <x-royal.kpi label="เดือนนี้" icon="fa-calendar" :value="number_format($stats['this_month'])" />
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        @include('admin.unified-reports._chart', ['title' => 'การแจ้งเตือนตามประเภท', 'icon' => 'fa-shapes', 'cfg' => [
            'type' => 'bar', 'horizontal' => true,
            'labels' => $byType->map(fn ($i) => $i->type_label === 'ทั่วไป' ? $i->type : $i->type_label)->all(),
            'series' => [['label' => 'จำนวน', 'data' => $byType->pluck('count')->all(), 'color' => '--tr-chart']],
        ]])
        @include('admin.unified-reports._chart', ['title' => 'ระดับความสำคัญ', 'icon' => 'fa-flag', 'cfg' => [
            'type' => 'bar',
            'labels' => $byPriority->map(fn ($i) => $i->priority_label)->all(),
            'series' => [['label' => 'จำนวน', 'data' => $byPriority->pluck('count')->all(), 'color' => '--tr-gold-line']],
        ]])
    </div>

    <x-royal.card title="การแจ้งเตือนล่าสุด" icon="fa-clock-rotate-left" flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>หัวข้อ</th><th>ผู้รับ</th><th>สถานะ</th><th>เวลา</th></tr></thead>
                <tbody>
                    @forelse($stats['recent'] as $notification)
                        <tr>
                            <td data-label="หัวข้อ"><span class="block"><a href="{{ route('admin.notifications.show', $notification->id) }}" class="font-semibold underline">{{ $notification->title }}</a><span class="sub">{{ Str::limit($notification->message, 100) }}</span></span></td>
                            <td data-label="ผู้รับ">{{ $notification->user->name ?? 'ทุกคน' }}</td>
                            <td data-label="สถานะ"><span class="tr-pill {{ $notification->read_at ? 'is-success' : '' }}">{{ $notification->read_at ? 'อ่านแล้ว' : 'ยังไม่อ่าน' }}</span></td>
                            <td data-label="เวลา">{{ $notification->created_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="full"><x-royal.empty title="ยังไม่มีการแจ้งเตือน" icon="fa-bell-slash" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>
</div>
@endsection
