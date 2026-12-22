@extends('layouts.admin-royal')

@section('title', 'ประวัติการส่งอีเมล')

@section('content')
<x-royal.page-header title="ประวัติการส่งอีเมล" icon="fa-clock-rotate-left" sub="ตรวจสอบและติดตามสถานะการส่ง" :back="route('admin.email.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.card>
        <form method="GET" action="{{ route('admin.email.logs') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select w-full">
                    <option value="">ทั้งหมด</option>
                    <option value="sent" @selected(request('status') === 'sent')>ส่งแล้ว</option>
                    <option value="failed" @selected(request('status') === 'failed')>ล้มเหลว</option>
                    <option value="pending" @selected(request('status') === 'pending')>รอส่ง</option>
                    <option value="bounced" @selected(request('status') === 'bounced')>ตีกลับ</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-provider">ผู้ให้บริการ</label>
                <select id="f-provider" name="provider" class="tr-select w-full">
                    <option value="">ทั้งหมด</option>
                    <option value="gmail_api" @selected(request('provider') === 'gmail_api')>Gmail API</option>
                    <option value="gmail_smtp" @selected(request('provider') === 'gmail_smtp')>Gmail SMTP</option>
                    <option value="smtp" @selected(request('provider') === 'smtp')>SMTP</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" placeholder="อีเมล, เรื่อง..." class="tr-input w-full">
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-filter" aria-hidden="true"></i> กรอง</button>
        </form>
    </x-royal.card>

    <x-royal.card flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ถึง</th><th>เรื่อง</th><th>ผู้ให้บริการ</th><th>สถานะ</th><th class="num">ความพยายาม</th><th>เวลา</th><th class="num">ดู</th></tr></thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td data-label="ถึง"><span class="block break-all">{{ $log->to_email }}@if($log->user)<span class="sub">{{ $log->user->name }}</span>@endif</span></td>
                            <td data-label="เรื่อง">{{ Str::limit($log->subject, 50) }}</td>
                            <td data-label="ผู้ให้บริการ">{{ $log->provider }}</td>
                            <td data-label="สถานะ">@include('admin.email._log-status', ['status' => $log->status])</td>
                            <td data-label="ความพยายาม" class="num">{{ $log->retry_count }} / 3</td>
                            <td data-label="เวลา"><span class="block">{{ $log->created_at->format('d/m/Y H:i') }}<span class="sub">{{ $log->created_at->diffForHumans() }}</span></span></td>
                            <td data-label="ดู" class="num"><a href="{{ route('admin.email.logs.show', $log) }}" class="tr-btn tr-btn-sm" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty title="ไม่พบประวัติการส่งอีเมล" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
            <div class="p-4">{{ $logs->links('components.royal.pagination') }}</div>
        @endif
    </x-royal.card>
</div>
@endsection
