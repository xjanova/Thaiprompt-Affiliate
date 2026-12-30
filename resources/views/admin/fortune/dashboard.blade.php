@extends('layouts.admin-royal')

@section('title', 'ภาพรวมระบบดูดวง')

@section('content')
{{-- ภาพรวมดูดวง: ตัวเลขหลัก → กราฟ 7 วัน + รายได้ → หมวดหมู่ / ผู้ใช้บ่อย → คำทำนายล่าสุด --}}
@php
    $rSum = (int) array_sum($chartReadings);
    $rMax = max(1, (int) (count($chartReadings) ? max($chartReadings) : 0));
    $catTotal = $categoryStats->sum();
    $aiOn = $aiStatus['enabled'] ?? false;
    $typeLabels = ['basic' => 'พื้นฐาน', 'deep' => 'เชิงลึก', 'celtic_cross' => 'ไพ่เซลติก', 'free_card' => 'ไพ่ฟรี 1 ใบ'];
@endphp
<x-royal.page-header title="ภาพรวมดูดวง" icon="fa-gauge-high" :sub="'AI แม่หมอ: '.($aiStatus['provider'] ?? '—').' · '.($aiStatus['model'] ?? '—')">
    @if(! ($aiStatus['has_key'] ?? false))<x-royal.status tone="warning" icon="fa-triangle-exclamation" label="ยังไม่ตั้ง API Key" />@endif
    <x-royal.status :tone="$aiOn ? 'success' : 'danger'" :icon="$aiOn ? 'fa-circle-check' : 'fa-circle-xmark'" :label="$aiOn ? 'เปิดใช้งาน' : 'ปิดอยู่'" />
    <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn tr-btn-primary"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'คำทำนายวันนี้', 'value' => number_format($stats['today']), 'icon' => 'fa-wand-magic-sparkles', 'note' => 'ทั้งหมด '.number_format($stats['total'])],
        ['label' => 'ผู้ใช้ดูดวง', 'value' => number_format($stats['unique_users']), 'unit' => 'คน', 'icon' => 'fa-users', 'note' => 'คำทำนาย 7 วันนี้ '.number_format($stats['this_week'])],
        ['label' => 'รายได้เดือนนี้', 'value' => '฿'.number_format($stats['month_revenue'], 2), 'icon' => 'fa-coins', 'note' => 'วันนี้ ฿'.number_format($stats['today_revenue'], 2), 'tone' => 'success'],
        ['label' => 'ทักมาแล้วซื้อ', 'value' => $stats['conversion_rate'] === null ? '-' : $stats['conversion_rate'].'%', 'icon' => 'fa-gem', 'note' => '30 วัน ซื้อ '.number_format($stats['paying']).' จาก '.number_format($stats['chatted']).' คน'],
    ]" />

    <div class="tr-report">
        <x-royal.card title="คำทำนาย 7 วันล่าสุด" icon="fa-chart-column">
            <p class="tr-hero"><span>รวม 7 วัน</span><b>{{ number_format($rSum) }} ครั้ง</b></p>
            @if($rSum === 0)
                <x-royal.empty icon="fa-chart-column" title="7 วันนี้ยังไม่มีคำทำนาย" />
            @else
                <div class="tr-bars" role="img" aria-label="คำทำนายรายวัน 7 วันล่าสุด">
                    @foreach($chartLabels as $idx => $lbl)
                        <div class="tr-bar" tabindex="0">
                            <i style="height:{{ round($chartReadings[$idx] / $rMax * 100) }}%;"></i>
                            <span class="tip">{{ $lbl }} · {{ number_format($chartReadings[$idx]) }} ครั้ง</span>
                        </div>
                    @endforeach
                </div>
                <div class="tr-bars-x">@foreach($chartLabels as $lbl)<span>{{ $lbl }}</span>@endforeach</div>
            @endif
        </x-royal.card>

        <x-royal.card title="รายได้" icon="fa-sack-dollar">
            <dl class="tr-dl">
                <div><dt>วันนี้</dt><dd class="tr-num">฿{{ number_format($stats['today_revenue'], 2) }}</dd></div>
                <div><dt>7 วันล่าสุด</dt><dd class="tr-num">฿{{ number_format($stats['week_revenue'], 2) }}</dd></div>
                <div><dt>เดือนนี้</dt><dd class="tr-num">฿{{ number_format($stats['month_revenue'], 2) }}</dd></div>
            </dl>
            <div class="tr-total mt-3 mb-3"><span class="text-tr-muted">รายได้ทั้งหมด</span><b>฿{{ number_format($stats['total_revenue'], 2) }}</b></div>
            <dl class="tr-dl">
                <div><dt>คำทำนายที่จ่ายแล้ว</dt><dd class="tr-num">{{ number_format($stats['paid_count']) }}</dd></div>
                @foreach($stats['types'] as $type => $count)
                    <div><dt>{{ $typeLabels[$type] ?? 'พื้นฐาน' }}</dt><dd class="tr-num">{{ number_format($count) }}</dd></div>
                @endforeach
                <div><dt>โทเคนเฉลี่ยต่อคำทำนาย</dt><dd class="tr-num">{{ number_format($stats['avg_tokens']) }}</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <x-royal.card title="ถามเรื่องอะไรมากสุด" hint="90 วันล่าสุด" icon="fa-layer-group">
            @forelse($categoryStats as $name => $cnt)
                @php $pct = $catTotal > 0 ? round($cnt / $catTotal * 100) : 0; @endphp
                <div class="mb-3">
                    <div class="flex justify-between gap-3"><span class="truncate">{{ $name }}</span><b class="tr-num">{{ number_format($cnt) }} · {{ $pct }}%</b></div>
                    <div class="tr-share"><i style="--c:var(--tr-chart);width:{{ $pct }}%;"></i></div>
                </div>
            @empty
                <x-royal.empty icon="fa-layer-group" title="ยังไม่มีข้อมูลหมวดหมู่" />
            @endforelse
        </x-royal.card>

        <x-royal.card title="ผู้ใช้ดูดวงบ่อย 5 อันดับ" icon="fa-trophy" :flush="true">
            @if($topUsers->isEmpty())
                <x-royal.empty icon="fa-users" title="ยังไม่มีข้อมูล" />
            @else
                <ul class="tr-list">
                    @foreach($topUsers as $i => $u)
                        <li><a href="{{ route('admin.fortune.users.index', ['search' => $u->facebook_user_id]) }}">
                            <i class="fas fa-user" aria-hidden="true"></i>
                            <span>{{ $i + 1 }}. {{ $u->facebook_user_name ?: 'ไม่ทราบชื่อ' }}<small class="block tr-hint">ล่าสุด {{ \Carbon\Carbon::parse($u->last_reading)->diffForHumans() }}</small></span>
                            <b>{{ number_format($u->reading_count) }} ครั้ง</b><i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </a></li>
                    @endforeach
                </ul>
            @endif
        </x-royal.card>
    </div>

    <x-royal.card title="คำทำนายล่าสุด" icon="fa-clock-rotate-left" :flush="true">
        <x-slot:actions>
            <a href="{{ route('admin.fortune.readings.index') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </x-slot:actions>
        @if($recentReadings->isEmpty())
            <x-royal.empty title="ยังไม่มีคำทำนาย" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ลูกค้า</th><th>คำถาม</th><th>ประเภท</th><th>เวลา</th></tr></thead>
                    <tbody>
                        @foreach($recentReadings as $r)
                            <tr>
                                <td data-label="ลูกค้า"><a class="tr-link" href="{{ route('admin.fortune.readings.show', $r->id) }}">{{ $r->facebook_user_name ?: 'ไม่ทราบชื่อ' }}</a></td>
                                {{-- 🃏 (2026-09-01) primaryQuestion() — Celtic เก็บคำถามใน fortune_celtic_questions ไม่ใช่คอลัมน์ questions --}}
                                <td data-label="คำถาม">{{ \Illuminate\Support\Str::limit($r->primaryQuestion() ?: 'ไม่มีคำถาม', 60) }}</td>
                                <td data-label="ประเภท">{{ $typeLabels[$r->reading_type] ?? 'พื้นฐาน' }}</td>
                                <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $r->created_at->format('d/m/Y') }}<span class="sub">{{ $r->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>
</div>
@endsection
