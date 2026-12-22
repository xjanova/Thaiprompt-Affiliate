{{--
    หน้า Dashboard ระบบรับสมัครผ่าน LINE AI
    แสดงสถิติ, กราฟ, และการตั้งค่าต่างๆ
--}}
@extends('layouts.admin-v3')

@section('title', 'ระบบรับสมัครผ่าน LINE AI')

@section('content')
<div class="" x-data="recruitmentDashboard()">
    {{-- Header --}}
    <div class="bg-tr-navy">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-white flex items-center gap-3">
                        <svg class="w-8 h-8" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.627-.63h2.386c.349 0 .63.285.63.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.627-.63.349 0 .631.285.631.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.349 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.281.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"></path>
                        </svg>
                        ระบบรับสมัครผ่าน LINE AI
                    </h1>
                    <p class="mt-2 text-white/85">จัดการการสนทนาและตั้งค่าบอท AI สำหรับรับสมัครสมาชิก</p>
                </div>
                <div class="mt-4 md:mt-0 flex gap-3">
                    <a href="{{ route('admin.line-recruitment.settings') }}"
                       class="inline-flex items-center px-4 py-2 hover:bg-white/20 text-white rounded-lg transition bg-white/15">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        ตั้งค่า AI
                    </a>
                    <a href="{{ route('admin.line-recruitment.conversations') }}"
                       class="inline-flex items-center px-4 py-2 text-tr-success hover:bg-tr-success-soft rounded-lg transition font-medium bg-tr-surface">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                        </svg>
                        ดูการสนทนา
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        {{-- Stats Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            {{-- Total Conversations --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-tr-muted">การสนทนาทั้งหมด</p>
                        <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($stats['total_conversations']) }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-tr-info-soft">
                        <svg class="w-8 h-8 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"></path>
                        </svg>
                    </div>
                </div>
                <div class="mt-4 flex items-center text-sm">
                    <span class="text-tr-success font-medium">+{{ $stats['today_conversations'] }}</span>
                    <span class="text-tr-muted ml-2">วันนี้</span>
                </div>
            </div>

            {{-- Active Conversations --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-tr-muted">กำลังสนทนา</p>
                        <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($stats['active_conversations']) }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-tr-success-soft">
                        <svg class="w-8 h-8 text-tr-success" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.636 18.364a9 9 0 010-12.728m12.728 0a9 9 0 010 12.728m-9.9-2.829a5 5 0 010-7.07m7.072 0a5 5 0 010 7.07M13 12a1 1 0 11-2 0 1 1 0 012 0z"></path>
                        </svg>
                    </div>
                </div>
                <div class="mt-4">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                        <span class="w-2 h-2 rounded-full mr-1.5 animate-pulse bg-tr-success-fill"></span>
                        ออนไลน์
                    </span>
                </div>
            </div>

            {{-- Total Messages --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-tr-muted">ข้อความทั้งหมด</p>
                        <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($stats['total_messages']) }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-tr-raised">
                        <svg class="w-8 h-8 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"></path>
                        </svg>
                    </div>
                </div>
                <div class="mt-4 flex items-center text-sm">
                    <span class="text-tr-success font-medium">+{{ $stats['today_messages'] }}</span>
                    <span class="text-tr-muted ml-2">วันนี้</span>
                </div>
            </div>

            {{-- Blocked Topics --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-tr-muted">หัวข้อที่ถูกกรอง</p>
                        <p class="text-3xl font-bold text-tr-ink mt-2">{{ number_format($stats['blocked_topics_triggered']) }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-tr-danger-soft">
                        <svg class="w-8 h-8 text-tr-danger" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                        </svg>
                    </div>
                </div>
                <div class="mt-4">
                    <span class="text-sm text-tr-muted">ครั้งที่ถูกกรอง</span>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            {{-- Chart Section --}}
            <div class="lg:col-span-2">
                <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                    <h2 class="text-lg font-semibold text-tr-ink mb-4">การสนทนา 7 วันล่าสุด</h2>
                    {{-- กำหนด height แน่นอนเพื่อป้องกันกราฟยืดไม่หยุด --}}
                    <div class="relative" style="height: 300px;">
                        <canvas id="conversationsChart"></canvas>
                    </div>
                </div>
            </div>

            {{-- AI Settings List --}}
            <div class="lg:col-span-1">
                <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                    <h2 class="text-lg font-semibold text-tr-ink mb-4">AI Settings</h2>
                    <div class="space-y-4">
                        @forelse($aiSettings as $setting)
                            <div class="p-4 rounded-xl bg-tr-sunken">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-lg flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                            {{ strtoupper(substr($setting->provider, 0, 2)) }}
                                        </div>
                                        <div>
                                            <p class="font-medium text-tr-ink">{{ $setting->name }}</p>
                                            <p class="text-sm text-tr-muted">{{ $setting->provider }} - {{ $setting->model }}</p>
                                        </div>
                                    </div>
                                    <span class="flex items-center">
                                        @if($setting->is_active)
                                            <span class="w-2 h-2 rounded-full mr-1.5 bg-tr-success-fill"></span>
                                            <span class="text-xs text-tr-success">Active</span>
                                        @else
                                            <span class="w-2 h-2 rounded-full mr-1.5 bg-tr-border"></span>
                                            <span class="text-xs text-tr-muted">Inactive</span>
                                        @endif
                                    </span>
                                </div>
                                <div class="mt-3 flex gap-2">
                                    <a href="{{ route('admin.line-recruitment.topic-boundaries', $setting->id) }}"
                                       class="flex-1 text-center px-3 py-1.5 text-xs text-tr-info rounded-lg hover:bg-tr-info-soft transition bg-tr-info-soft">
                                        ขอบเขตหัวข้อ
                                    </a>
                                    <a href="{{ route('admin.line-recruitment.knowledge-base', $setting->id) }}"
                                       class="flex-1 text-center px-3 py-1.5 text-xs text-tr-gold-ink rounded-lg hover:bg-tr-raised transition bg-tr-raised">
                                        ข้อมูล
                                    </a>
                                </div>
                            </div>
                        @empty
                            <div class="text-center py-8 text-tr-muted">
                                <p>ยังไม่มี AI Settings สำหรับรับสมัคร</p>
                                <a href="{{ route('admin.line-recruitment.settings') }}" class="text-tr-success hover:underline mt-2 inline-block">
                                    สร้างใหม่
                                </a>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- Recent Conversations --}}
        <div class="mt-8">
            <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-semibold text-tr-ink">การสนทนาล่าสุด</h2>
                        <a href="{{ route('admin.line-recruitment.conversations') }}" class="text-sm text-tr-success hover:underline">
                            ดูทั้งหมด
                        </a>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead class="bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                    LINE User ID
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                    AI Setting
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                    สถานะ
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                    ข้อความ
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                    เวลา
                                </th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                                    จัดการ
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line bg-tr-surface">
                            @forelse($recentConversations as $conversation)
                                <tr class="hover:bg-tr-sunken transition">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="w-8 h-8 rounded-full flex items-center justify-center bg-tr-success-soft">
                                                <svg class="w-4 h-4 text-tr-success" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                                                </svg>
                                            </div>
                                            <span class="ml-3 text-sm font-medium text-tr-ink">
                                                {{ Str::limit($conversation->line_user_id, 15) }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                        {{ $conversation->aiSetting->name ?? 'N/A' }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($conversation->status === 'active')
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                                Active
                                            </span>
                                        @elseif($conversation->status === 'closed')
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-ink bg-tr-sunken">
                                                Closed
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-warning bg-tr-warning-soft">
                                                {{ $conversation->status }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                        {{ $conversation->message_count }} ข้อความ
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                        {{ $conversation->created_at->diffForHumans() }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <a href="{{ route('admin.line-recruitment.conversations.show', $conversation->id) }}"
                                           class="text-tr-success hover:text-tr-success">
                                            ดูรายละเอียด
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-12 text-center text-tr-muted">
                                        ยังไม่มีการสนทนา
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    function recruitmentDashboard() {
        return {
            init() {
                this.initChart();
            },
            initChart() {
                const ctx = document.getElementById('conversationsChart').getContext('2d');
                const isDark = document.documentElement.classList.contains('dark');

                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: @json($conversationsChart['labels']),
                        datasets: [{
                            label: 'การสนทนา',
                            data: @json($conversationsChart['values']),
                            borderColor: '#10B981',
                            backgroundColor: 'rgba(16, 185, 129, 0.1)',
                            tension: 0.4,
                            fill: true,
                            pointRadius: 4,
                            pointBackgroundColor: '#10B981',
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                grid: {
                                    color: isDark ? 'rgba(255, 255, 255, 0.1)' : 'rgba(0, 0, 0, 0.1)'
                                },
                                ticks: {
                                    color: isDark ? '#9CA3AF' : '#6B7280'
                                }
                            },
                            x: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    color: isDark ? '#9CA3AF' : '#6B7280'
                                }
                            }
                        }
                    }
                });
            }
        }
    }
</script>
@endpush
