@extends('layouts.admin-royal')

@section('title', 'ความจุระบบ')

{{-- หน้า: ความจุระบบ — ข้อมูลจาก AnalyticsController@capacity ($report) --}}
@section('content')
@php
    $now = $report['current_load'];
    $peak = $report['peak_24h'];
    $est = $report['capacity_estimates'];
    $num = fn ($v, $d = 0) => $v === null ? '—' : number_format((float) $v, $d);
    $severity = ['high' => ['is-danger', 'fa-triangle-exclamation'], 'medium' => ['is-warning', 'fa-circle-exclamation'], 'info' => ['is-info', 'fa-circle-info']];
@endphp

<x-royal.page-header title="ความจุระบบ" icon="fa-microchip" sub="ภาระปัจจุบันเทียบค่าสูงสุดใน 24 ชั่วโมง" :back="route('admin.analytics.index')" />

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ผู้ใช้งานขณะนี้" icon="fa-users" :value="$num($now['active_users'])" :note="'สูงสุด 24 ชม. '.$num($peak['active_users'])" />
        <x-royal.kpi label="คำขอต่อวินาที" icon="fa-bolt" :value="$num($now['request_rate'], 2)" :note="'สูงสุด 24 ชม. '.$num($peak['request_rate'], 2)" />
        <x-royal.kpi label="CPU" icon="fa-microchip" :tone="$now['cpu_usage'] > 70 ? 'danger' : 'gold'" :value="$num($now['cpu_usage'], 1).'%'" :note="'สูงสุด 24 ชม. '.$num($peak['cpu_usage'], 1).'%'" />
        <x-royal.kpi label="หน่วยความจำ" icon="fa-memory" :tone="$now['memory_usage'] > 80 ? 'danger' : 'gold'" :value="$num($now['memory_usage'], 1).'%'" :note="'สูงสุด 24 ชม. '.$num($peak['memory_usage'], 1).'%'" />
    </div>

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5">
        <x-royal.card title="ข้อแนะนำ" icon="fa-lightbulb" class="xl:col-span-2">
            <div class="space-y-3">
                @forelse($report['recommendations'] as $rec)
                    @php($tone = $severity[$rec['severity']] ?? $severity['info'])
                    <div class="tr-alert {{ $tone[0] }}">
                        <i class="fas {{ $tone[1] }}" aria-hidden="true"></i>
                        <div>{{ $rec['message'] }}</div>
                    </div>
                @empty
                    <x-royal.empty icon="fa-chart-line" title="ยังไม่มีสถิติระบบ" text="เมื่อระบบเก็บสถิติรอบแรกแล้วจะมีข้อแนะนำที่นี่" />
                @endforelse
            </div>
        </x-royal.card>

        <x-royal.card title="ค่าประเมินความจุ" hint="(ค่าคงที่ของระบบ)" icon="fa-gauge">
            <dl class="tr-dl">
                <div><dt>ผู้ใช้พร้อมกันสูงสุด (การตั้งค่าปัจจุบัน)</dt><dd class="tr-num">{{ number_format($est['max_users_current_config']) }}</dd></div>
                <div><dt>คำขอต่อวินาทีสูงสุด</dt><dd class="tr-num">{{ number_format($est['max_requests_per_second']) }}</dd></div>
                <div><dt>การเชื่อมต่อฐานข้อมูลที่ใช้ / สูงสุด</dt><dd class="tr-num">{{ number_format($now['db_connections']) }} / {{ number_format($est['database_connection_limit']) }}</dd></div>
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection
