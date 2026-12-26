{{-- รายงาน AI Bot --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงาน AI Bot')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงาน AI Bot', 'icon' => 'fa-robot', 'sub' => 'จำนวนบอทและข้อความ', 'type' => 'ai_bot'])

@php
    $s = $report['summary'] ?? [];
    $bots = collect($report['popular_bots'] ?? []);
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'Bot ทั้งหมด', 'value' => number_format($s['total_bots'] ?? 0), 'icon' => 'fa-robot'],
        ['label' => 'Bot ที่ใช้งาน', 'value' => number_format($s['active_bots'] ?? 0), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ข้อความทั้งหมด', 'value' => number_format($s['total_messages'] ?? 0), 'icon' => 'fa-comments', 'tone' => 'info'],
    ]" />

    <div class="tr-report">
        @include('admin.unified-reports._chart', ['title' => 'ข้อความต่อบอท', 'icon' => 'fa-chart-bar', 'height' => 360, 'cfg' => [
            'type' => 'bar', 'horizontal' => true,
            'labels' => $bots->map(fn ($b) => data_get($b, 'name') ?? '—')->all(),
            'series' => [['label' => 'ข้อความ', 'data' => $bots->map(fn ($b) => data_get($b, 'messages_count', 0))->all(), 'color' => '--tr-chart']],
        ]])

        <x-royal.card title="Bot ยอดนิยม" icon="fa-ranking-star" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>ชื่อ Bot</th><th class="num">ข้อความ</th></tr></thead>
                    <tbody>
                        @forelse($bots as $i => $bot)
                            <tr>
                                <td data-label="#">{{ $i + 1 }}</td>
                                <td data-label="ชื่อ Bot">{{ data_get($bot, 'name') ?? '—' }}</td>
                                <td data-label="ข้อความ" class="num">{{ number_format(data_get($bot, 'messages_count', 0)) }}</td>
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
