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
    <x-royal.stats :items="[
        ['label' => 'การแจ้งเตือนทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-bell', 'note' => 'วันนี้ '.number_format($stats['today']).' · สัปดาห์นี้ '.number_format($stats['this_week']).' · เดือนนี้ '.number_format($stats['this_month'])],
        ['label' => 'ยังไม่ได้อ่าน', 'value' => number_format($stats['unread']), 'icon' => 'fa-envelope', 'note' => $share($stats['unread']), 'tone' => 'warning'],
        ['label' => 'อ่านแล้ว', 'value' => number_format($stats['read']), 'icon' => 'fa-envelope-open', 'note' => 'อัตราการอ่าน '.$stats['read_rate'].'%', 'tone' => 'success'],
        ['label' => 'ประกาศทั่วไป', 'value' => number_format($stats['broadcast']), 'icon' => 'fa-bullhorn', 'note' => $share($stats['broadcast']), 'tone' => 'info'],
    ]" />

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
