@extends('layouts.admin-royal')

@section('title', 'สถิติแชทบอท AI')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="สถิติแชทบอท AI" icon="fa-chart-line" sub="การใช้งาน AI Chatbot" :back="route('admin.line-bot.ai.index')" />

    <x-royal.stats :items="[
        ['label' => 'การตั้งค่า AI', 'value' => number_format($stats['total_ai_settings']), 'icon' => 'fa-robot', 'note' => $stats['active_ai_settings'].' เปิดใช้งาน'],
        ['label' => 'ฐานความรู้', 'value' => number_format($stats['total_knowledge_bases']), 'icon' => 'fa-book', 'note' => 'แหล่งข้อมูลทั้งหมด', 'tone' => 'info'],
        ['label' => 'บทสนทนา', 'value' => number_format($stats['total_conversations']), 'icon' => 'fa-comments', 'note' => $stats['today_conversations'].' วันนี้', 'tone' => 'success'],
        ['label' => 'ข้อความ', 'value' => number_format($stats['total_messages']), 'icon' => 'fa-envelope', 'note' => $stats['today_messages'].' วันนี้', 'tone' => 'warning'],
    ]" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5">
        <x-royal.card title="บทสนทนาย้อนหลัง 7 วัน" icon="fa-chart-column" class="xl:col-span-2">
            <div class="h-64"><canvas id="conversationsChart" role="img" aria-label="กราฟจำนวนบทสนทนารายวัน"></canvas></div>
            @if($conversationsPerDay->isEmpty())<p class="tr-hint text-center mt-2 mb-0">ยังไม่มีบทสนทนาในช่วงนี้</p>@endif
        </x-royal.card>
        <x-royal.card title="ข้อความต่อ Provider" icon="fa-chart-pie">
            @if($messagesPerProvider->isEmpty())
                <x-royal.empty icon="fa-chart-pie" title="ยังไม่มีข้อความ" />
            @endif
            <div class="h-64 {{ $messagesPerProvider->isEmpty() ? 'hidden' : '' }}"><canvas id="providerChart" role="img" aria-label="กราฟข้อความแยกตาม Provider"></canvas></div>
        </x-royal.card>
    </div>

    <x-royal.card title="การตั้งค่า AI แต่ละชุด" icon="fa-robot">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
            @forelse($aiSettings as $setting)
                <div class="rounded-xl border border-tr-border p-4">
                    <div class="flex items-center justify-between gap-2">
                        <b class="truncate">{{ $setting->name }}</b>
                        @if($setting->is_active)<x-royal.status value="active" label="เปิด" />@else<x-royal.status value="inactive" label="ปิด" />@endif
                    </div>
                    <p class="tr-hint m-0 mt-2">{{ strtoupper($setting->provider) }} · ฐานความรู้ {{ $setting->knowledgeBases->count() }}</p>
                </div>
            @empty
                <div class="col-span-full"><x-royal.empty title="ยังไม่มีการตั้งค่า AI" icon="fa-robot" /></div>
            @endforelse
        </div>
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function () {
    const css = getComputedStyle(document.documentElement);
    const color = (name) => css.getPropertyValue(name).trim();

    new Chart(document.getElementById('conversationsChart'), {
        type: 'line',
        data: {
            labels: @js($conversationsPerDay->pluck('date')),
            datasets: [{ label: 'บทสนทนา', data: @js($conversationsPerDay->pluck('count')), borderColor: color('--tr-chart'), tension: 0.3 }],
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });

    new Chart(document.getElementById('providerChart'), {
        type: 'doughnut',
        data: {
            labels: @js($messagesPerProvider->pluck('provider')->map(fn ($p) => strtoupper($p))),
            datasets: [{ data: @js($messagesPerProvider->pluck('count')), backgroundColor: [color('--tr-chart'), color('--tr-gold'), color('--tr-success'), color('--tr-danger'), color('--tr-muted')], borderWidth: 0 }],
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
    });
})();
</script>
@endpush
