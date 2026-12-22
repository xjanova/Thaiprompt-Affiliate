@extends('layouts.admin-royal')

@section('title', 'ประวัติการส่งอีเมล')

@section('content')
<x-royal.page-header title="ประวัติการส่งอีเมล" icon="fa-clock-rotate-left" sub="ตรวจสอบและติดตามสถานะการส่ง" :back="route('admin.email.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.card flush>
        <x-royal.toolbar :action="route('admin.email.logs')" search="search" placeholder="ค้นหาอีเมล เรื่อง">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach(['sent' => 'ส่งแล้ว', 'failed' => 'ล้มเหลว', 'pending' => 'รอส่ง', 'bounced' => 'ตีกลับ'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="provider" class="tr-select" aria-label="ผู้ให้บริการ">
                <option value="">ทุกผู้ให้บริการ</option>
                @foreach(['gmail_api' => 'Gmail API', 'gmail_smtp' => 'Gmail SMTP', 'smtp' => 'SMTP'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('provider') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>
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
    </x-royal.card>

    {{ $logs->links('components.royal.pagination') }}
</div>
@endsection
