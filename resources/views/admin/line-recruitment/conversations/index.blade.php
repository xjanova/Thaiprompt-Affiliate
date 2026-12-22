{{--
    หน้ารายการการสนทนาทั้งหมด
    แสดงว่าบอทคุยอะไรกับผู้สมัคร
--}}
@extends('layouts.admin-royal')

@section('title', 'รายการการสนทนา - LINE Recruitment')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="การสนทนาของผู้สมัคร" icon="fa-comments" sub="บอทคุยอะไรกับผู้สมัคร">
        <a href="{{ route('admin.line-recruitment.conversations.export') }}" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i> Export CSV</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-comments'],
        ['label' => 'วันนี้', 'value' => number_format($stats['today']), 'icon' => 'fa-calendar-day', 'tone' => 'info'],
        ['label' => 'กำลังสนทนา', 'value' => number_format($stats['active']), 'icon' => 'fa-clock', 'tone' => 'success'],
        ['label' => 'ข้อความทั้งหมด', 'value' => number_format($stats['total_messages']), 'icon' => 'fa-envelope', 'tone' => 'warning'],
    ]" />

    <section class="tr-card">
        @include('admin.line-recruitment._tabs', ['current' => 'conversations'])
        <x-royal.toolbar :action="route('admin.line-recruitment.conversations')" search="search" placeholder="LINE User ID">
            <select name="ai_setting_id" class="tr-select" aria-label="AI">
                <option value="">ทุก AI</option>
                @foreach($aiSettings as $setting)<option value="{{ $setting->id }}" @selected(request('ai_setting_id') == $setting->id)>{{ $setting->name }}</option>@endforeach
            </select>
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                <option value="active" @selected(request('status') == 'active')>กำลังคุย</option>
                <option value="closed" @selected(request('status') == 'closed')>จบแล้ว</option>
                <option value="archived" @selected(request('status') == 'archived')>เก็บถาวร</option>
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        @if($conversations->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th>AI</th><th>สถานะ</th><th class="num">ข้อความ</th><th>ข้อความล่าสุด</th><th>เวลา</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($conversations as $conversation)
                            <tr>
                                <td data-label="ผู้ใช้"><span class="min-w-0"><b class="tr-code break-all">{{ Str::limit($conversation->line_user_id, 20) }}</b><span class="sub">Session: {{ Str::limit($conversation->session_id, 8) }}</span></span></td>
                                <td data-label="AI">{{ $conversation->aiSetting->name ?? '—' }}</td>
                                <td data-label="สถานะ">@if($conversation->status === 'active')<x-royal.status value="active" label="กำลังคุย" />@elseif($conversation->status === 'closed')<x-royal.status value="closed" label="จบแล้ว" />@else<x-royal.status :value="$conversation->status" />@endif</td>
                                <td data-label="ข้อความ" class="num">{{ number_format($conversation->message_count) }}</td>
                                <td data-label="ล่าสุด"><span class="break-all">{{ $conversation->messages->first() ? Str::limit($conversation->messages->first()->message, 50) : '—' }}</span></td>
                                <td data-label="เวลา">{{ $conversation->created_at->format('d/m/Y H:i') }}</td>
                                <td class="act">
                                    <a href="{{ route('admin.line-recruitment.conversations.show', $conversation->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                    <form action="{{ route('admin.line-recruitment.conversations.delete', $conversation->id) }}" method="POST" class="inline"
                                          data-confirm="ลบการสนทนานี้พร้อมข้อความทั้งหมด?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-comments" title="ไม่พบการสนทนา" />
        @endif
    </section>

    {{ $conversations->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
