@extends('layouts.admin-royal')

@section('title', 'บทสนทนา AI Chatbot')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="บทสนทนา AI" icon="fa-comments" sub="ติดตามการสนทนากับลูกค้าผ่าน AI Chatbot" :back="route('admin.line-bot.ai.index')" />

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="บทสนทนาทั้งหมด" :value="number_format($stats['total_conversations'])" icon="fa-comments" />
        <x-royal.kpi label="บทสนทนาวันนี้" :value="number_format($stats['today_conversations'])" icon="fa-calendar-day" tone="info" />
        <x-royal.kpi label="กำลังดำเนินการ" :value="number_format($stats['active_conversations'])" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="ข้อความทั้งหมด" :value="number_format($stats['total_messages'])" icon="fa-envelope" tone="success" />
    </div>

    <section class="tr-card">
        @if($conversations->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th>AI</th><th class="num">ข้อความ</th><th>เริ่มเมื่อ</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($conversations as $conversation)
                            <tr>
                                <td data-label="ผู้ใช้"><span><b>{{ $conversation->user->name ?? 'ผู้ใช้ไม่ระบุชื่อ' }}</b><span class="sub break-all">{{ $conversation->user->email ?? $conversation->line_user_id }}</span></span></td>
                                <td data-label="AI">{{ $conversation->aiSetting->name ?? 'ไม่ระบุ AI' }}</td>
                                <td data-label="ข้อความ" class="num">{{ number_format($conversation->messages_count) }}</td>
                                <td data-label="เริ่มเมื่อ">{{ $conversation->created_at->diffForHumans() }}</td>
                                <td data-label="สถานะ">
                                    @if($conversation->status === 'active')<x-royal.status value="active" label="กำลังคุย" />@else<x-royal.status value="closed" label="จบแล้ว" />@endif
                                </td>
                                <td class="act"><a href="{{ route('admin.line-bot.ai.conversations.detail', $conversation->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-comments" title="ยังไม่มีบทสนทนา" text="เมื่อมีผู้ใช้สนทนากับ AI บทสนทนาจะแสดงที่นี่" />
        @endif
    </section>

    {{ $conversations->links('components.royal.pagination') }}
</div>
@endsection
