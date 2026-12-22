{{--
    หน้า Dashboard ระบบรับสมัครผ่าน LINE AI
    แสดงสถิติ, กราฟ, และการตั้งค่าต่างๆ
--}}
@extends('layouts.admin-royal')

@section('title', 'ระบบรับสมัครผ่าน LINE AI')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="รับสมัครผ่าน LINE" icon="fa-user-plus" sub="การสนทนาและการตั้งค่าบอท AI รับสมัครสมาชิก">
        <a href="{{ route('admin.line-bot.ai.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม AI ใหม่</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'การสนทนาทั้งหมด', 'value' => number_format($stats['total_conversations']), 'icon' => 'fa-comments', 'note' => '+'.$stats['today_conversations'].' วันนี้'],
        ['label' => 'กำลังสนทนา', 'value' => number_format($stats['active_conversations']), 'icon' => 'fa-clock', 'tone' => 'success'],
        ['label' => 'ข้อความทั้งหมด', 'value' => number_format($stats['total_messages']), 'icon' => 'fa-envelope', 'tone' => 'info', 'note' => '+'.$stats['today_messages'].' วันนี้'],
        ['label' => 'หัวข้อที่ถูกกรอง', 'value' => number_format($stats['blocked_topics_triggered']), 'icon' => 'fa-filter', 'tone' => 'warning', 'unit' => 'ครั้ง'],
    ]" />

    <section class="tr-card">
        @include('admin.line-recruitment._tabs', ['current' => 'index'])
    </section>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="การสนทนา 7 วันล่าสุด" icon="fa-chart-line" class="xl:col-span-2">
            <div class="h-72"><canvas id="conversationsChart" role="img" aria-label="กราฟการสนทนา 7 วันล่าสุด"></canvas></div>
        </x-royal.card>

        <x-royal.card title="AI สำหรับรับสมัคร" icon="fa-robot">
            <div class="space-y-3">
                @forelse($aiSettings as $setting)
                    <div class="rounded-xl border border-tr-border p-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="min-w-0"><b class="block truncate">{{ $setting->name }}</b><span class="tr-hint">{{ $setting->provider }} · {{ $setting->model }}</span></span>
                            @if($setting->is_active)<x-royal.status value="active" label="ใช้งาน" />@else<x-royal.status value="inactive" label="ปิด" />@endif
                        </div>
                        <div class="flex flex-wrap gap-2 mt-2">
                            <a href="{{ route('admin.line-recruitment.topic-boundaries', $setting->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-filter" aria-hidden="true"></i> ขอบเขตหัวข้อ</a>
                            <a href="{{ route('admin.line-recruitment.knowledge-base', $setting->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-book" aria-hidden="true"></i> แหล่งข้อมูล</a>
                        </div>
                    </div>
                @empty
                    <x-royal.empty icon="fa-robot" title="ยังไม่มี AI สำหรับรับสมัคร">
                        <a href="{{ route('admin.line-recruitment.settings') }}" class="tr-btn tr-btn-primary"><i class="fas fa-gear" aria-hidden="true"></i> ไปตั้งค่า</a>
                    </x-royal.empty>
                @endforelse
            </div>
        </x-royal.card>
    </div>

    <x-royal.card title="การสนทนาล่าสุด" icon="fa-clock-rotate-left" flush>
        <x-slot:actions><a href="{{ route('admin.line-recruitment.conversations') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด</a></x-slot:actions>
        @if($recentConversations->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>LINE User ID</th><th>AI</th><th>สถานะ</th><th class="num">ข้อความ</th><th>เวลา</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($recentConversations as $conversation)
                            <tr>
                                <td data-label="LINE ID"><span class="tr-code">{{ Str::limit($conversation->line_user_id, 15) }}</span></td>
                                <td data-label="AI">{{ $conversation->aiSetting->name ?? '—' }}</td>
                                <td data-label="สถานะ">@if($conversation->status === 'active')<x-royal.status value="active" label="กำลังคุย" />@elseif($conversation->status === 'closed')<x-royal.status value="closed" label="จบแล้ว" />@else<x-royal.status :value="$conversation->status" />@endif</td>
                                <td data-label="ข้อความ" class="num">{{ number_format($conversation->message_count) }}</td>
                                <td data-label="เวลา">{{ $conversation->created_at->diffForHumans() }}</td>
                                <td class="act"><a href="{{ route('admin.line-recruitment.conversations.show', $conversation->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-comments" title="ยังไม่มีการสนทนา" />
        @endif
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function () {
    const color = getComputedStyle(document.documentElement).getPropertyValue('--tr-chart').trim();
    new Chart(document.getElementById('conversationsChart'), {
        type: 'line',
        data: { labels: @js($conversationsChart['labels']), datasets: [{ label: 'การสนทนา', data: @js($conversationsChart['values']), borderColor: color, tension: 0.3 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } },
    });
})();
</script>
@endpush
