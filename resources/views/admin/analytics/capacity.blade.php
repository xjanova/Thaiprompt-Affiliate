@extends('layouts.admin-royal')

@section('title', 'ความจุระบบ')

{{-- หน้า: ความจุระบบ — ข้อมูลจาก AnalyticsController@capacity ($report) --}}
@section('content')
@php
    $now = $report['current_load'];
    $peak = $report['peak_24h'];
    $est = $report['capacity_estimates'];
    $checkout = $report['checkout'];
    $time = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->format('d/m/Y H:i') : '—';
    $num = fn ($v, $d = 0) => $v === null ? '—' : number_format((float) $v, $d);
    $severity = ['high' => ['is-danger', 'fa-triangle-exclamation'], 'medium' => ['is-warning', 'fa-circle-exclamation'], 'info' => ['is-info', 'fa-circle-info']];
@endphp

<x-royal.page-header title="ความจุระบบ" icon="fa-microchip" sub="ภาระปัจจุบันเทียบค่าสูงสุดใน 24 ชั่วโมง" />

<div class="space-y-4 md:space-y-5">
    @include('admin.analytics._tabs')

    <x-royal.card title="คอขวดการรับออเดอร์ · ร้านค้าและตลาดสด" icon="fa-cart-shopping">
        @if($checkout)
            <x-royal.stats :items="[
                ['label' => 'ออเดอร์ใหม่ในนาทีล่าสุดที่จบแล้ว', 'value' => $checkout['total']['requests'] ? $num($checkout['total']['orders']) : '—', 'icon' => 'fa-bag-shopping', 'note' => $time($checkout['minute'])],
                ['label' => 'สูงสุดต่อนาทีใน 24 ชม.', 'value' => $num($checkout['peak_24h']), 'icon' => 'fa-chart-line', 'note' => $time($checkout['peak_at'])],
            ]" />
            @if($checkout['total']['requests'])
                <div class="overflow-x-auto my-4">
                    <table class="w-full text-right whitespace-nowrap">
                        <thead><tr>
                            @foreach(['ช่องทาง', 'คำขอ', 'ออเดอร์ใหม่', 'P95 (ms)', 'จำกัด 429', 'ผิดพลาด 5xx'] as $heading)
                                <th class="p-2 first:text-left" scope="col">{{ $heading }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach(['app' => 'แอป', 'web' => 'เว็บ', 'total' => 'รวม'] as $key => $label)
                                <tr class="tr-num">
                                    <th class="text-left p-2" scope="row">{{ $label }}</th>
                                    @foreach(['requests', 'orders', 'p95_ms', 'throttled', 'errors'] as $metric)
                                        <td class="p-2">{{ $num($checkout[$key][$metric]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="my-3">นาทีนี้ไม่มีตัวอย่างคำขอชำระเงิน จึงยังประเมินความเร็วไม่ได้</p>
            @endif
            <p class="text-sm">P95 คือเวลาที่ 95% ของคำขอตอบกลับภายในค่านี้ นับออเดอร์ใหม่เมื่อบันทึกแล้ว หนึ่งคำขออาจแยกหลายร้าน รวมออเดอร์ที่ยังไม่ชำระเงิน</p>
        @else
            <p>ยังไม่มีตารางเก็บสถิติ checkout ตรวจสถานะ migration</p>
        @endif
        <p class="text-sm mt-2">ยอดสูงสุดที่สังเกตได้ขึ้นอยู่กับจำนวนคำขอที่เข้ามา ต้องทดสอบโหลดพร้อมกันเพื่อยืนยันขีดจำกัดที่เสถียร</p>
    </x-royal.card>

    <p>สถิติระบบ ณ {{ $time($report['recorded_at']) }} · เก็บทุก 5 นาที</p>
    <x-royal.stats :items="[
        ['label' => 'ผู้ใช้งานล่าสุด', 'value' => $num($now['active_users']), 'icon' => 'fa-users', 'note' => 'สูงสุด 24 ชม. '.$num($peak['active_users'])],
        ['label' => 'โหลดต่อคอร์', 'value' => $num($now['cpu_usage'], 1).'%', 'icon' => 'fa-microchip', 'tone' => $now['cpu_usage'] > 70 ? 'danger' : 'gold', 'note' => 'สูงสุด 24 ชม. '.$num($peak['cpu_usage'], 1).'%'],
        ['label' => 'หน่วยความจำ', 'value' => $num($now['memory_usage'], 1).'%', 'icon' => 'fa-memory', 'tone' => $now['memory_usage'] > 80 ? 'danger' : 'gold', 'note' => 'สูงสุด 24 ชม. '.$num($peak['memory_usage'], 1).'%'],
    ]" />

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
                    <x-royal.empty icon="fa-chart-line" title="ยังไม่พบสัญญาณเตือนจากข้อมูลที่มี" text="ตรวจจำนวนตัวอย่างและเวลาที่เก็บก่อนสรุปผล" />
                @endforelse
            </div>
        </x-royal.card>

        <x-royal.card title="ฐานข้อมูลและคิว" icon="fa-gauge">
            <dl class="tr-dl">
                <div><dt>การเชื่อมต่อที่ใช้ / สูงสุด</dt><dd class="tr-num">{{ $num($now['db_connections']) }} / {{ $num($est['database_connection_limit']) }}</dd></div>
                <div><dt>งานรอในคิว</dt><dd class="tr-num">{{ $num($now['queue_pending']) }}</dd></div>
                <div><dt>งานล้มเหลววันนี้ (คิวฐานข้อมูล)</dt><dd class="tr-num">{{ $num($now['queue_failed']) }}</dd></div>
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection
