@extends('layouts.admin-royal')

@section('title', 'Cloudflare Analytics')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="Cloudflare Analytics" icon="fa-chart-column" sub="สถิติ 24 ชั่วโมงล่าสุด" :back="route('admin.cloudflare.index')" />

    @php
        // ใช้ closure แทนประกาศ function ในวิว (render ซ้ำแล้วไม่ชน "Cannot redeclare")
        $fmtBytes = function ($bytes, $precision = 2) {
            $units = ['B', 'KB', 'MB', 'GB', 'TB'];
            $bytes = max($bytes, 0);
            $pow = (int) min(floor(($bytes ? log($bytes) : 0) / log(1024)), count($units) - 1);

            return round($bytes / pow(1024, $pow), $precision).' '.$units[$pow];
        };
    @endphp
    @if(!$isConfigured)
    <div class="tr-alert is-warning">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>ยังไม่ได้ตั้งค่า Cloudflare API — <a href="{{ route('admin.cloudflare.settings') }}" class="underline font-medium">ไปหน้าตั้งค่า</a></div>
    </div>
    @endif

    @if($isConfigured && $analytics)
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Requests ทั้งหมด" icon="fa-arrow-trend-up" :value="number_format($analytics['totals']['requests']['all'] ?? 0)" />
        <x-royal.kpi label="Requests จาก Cache" icon="fa-check" tone="success" :value="number_format($analytics['totals']['requests']['cached'] ?? 0)"
            :note="($analytics['totals']['requests']['all'] ?? 0) > 0 ? round((($analytics['totals']['requests']['cached'] ?? 0) / $analytics['totals']['requests']['all']) * 100, 1).'% cache hit rate' : null" />
        <x-royal.kpi label="Bandwidth" icon="fa-download" tone="info" :value="$fmtBytes($analytics['totals']['bandwidth']['all'] ?? 0)" />
        <x-royal.kpi label="Threats ที่บล็อก" icon="fa-shield-halved" tone="danger" :value="number_format($analytics['totals']['threats']['all'] ?? 0)" />
    </div>

    <x-royal.card title="ผู้เข้าชมไม่ซ้ำ" icon="fa-users">
        <p class="text-4xl font-bold text-tr-ink">{{ number_format($analytics['totals']['uniques']['all'] ?? 0) }}</p>
        <p class="text-sm text-tr-muted mt-2">ผู้เข้าชมที่ไม่ซ้ำกันใน 24 ชั่วโมงที่ผ่านมา</p>
    </x-royal.card>
    @else
    <x-royal.card>
        <x-royal.empty icon="fa-chart-column" title="ไม่สามารถดึงข้อมูล Analytics ได้" text="อาจเป็นเพราะ API Token ไม่มีสิทธิ์ดูข้อมูล Analytics หรือยังไม่มีข้อมูล" />
    </x-royal.card>
    @endif
</div>
@endsection
