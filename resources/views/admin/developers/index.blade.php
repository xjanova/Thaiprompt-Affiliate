@extends('layouts.admin-royal')

@section('title', 'จัดการนักพัฒนา')

@section('content')
@php
    $statusTexts = ['pending' => 'รออนุมัติ', 'approved' => 'อนุมัติแล้ว', 'rejected' => 'ปฏิเสธ', 'suspended' => 'ระงับ'];
    $statusClasses = ['pending' => 'text-tr-warning bg-tr-warning-soft', 'approved' => 'text-tr-success bg-tr-success-soft', 'rejected' => 'text-tr-danger bg-tr-danger-soft', 'suspended' => 'text-tr-ink bg-tr-sunken'];
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จัดการนักพัฒนา" icon="fa-code" sub="อนุมัติและจัดการบัญชีนักพัฒนาซอฟต์แวร์" />

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ทั้งหมด" icon="fa-users" :value="number_format($stats['total'] ?? 0)" />
        <x-royal.kpi label="รออนุมัติ" icon="fa-hourglass-half" tone="warning" :value="number_format($stats['pending'] ?? 0)" />
        <x-royal.kpi label="อนุมัติแล้ว" icon="fa-circle-check" tone="success" :value="number_format($stats['approved'] ?? 0)" />
        <x-royal.kpi label="ปฏิเสธ" icon="fa-circle-xmark" tone="danger" :value="number_format($stats['rejected'] ?? 0)" />
    </div>

    <form method="GET" action="{{ route('admin.developers.index') }}" class="tr-card p-4 flex flex-col md:flex-row gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="ค้นหาด้วยชื่อ, อีเมล, LINE ID..." class="tr-input flex-1" aria-label="ค้นหา">
        <select name="status" class="tr-select md:w-48" aria-label="สถานะ">
            <option value="">ทุกสถานะ</option>
            @foreach($statusTexts as $value => $label)
                <option value="{{ $value }}" {{ request('status') === $value ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i>ค้นหา</button>
        @if(request()->hasAny(['search', 'status']))
            <a href="{{ route('admin.developers.index') }}" class="tr-btn">ล้างตัวกรอง</a>
        @endif
    </form>

    <div class="tr-card p-3 md:p-4">
        @if($developers->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>นักพัฒนา</th>
                        <th>ข้อมูลติดต่อ</th>
                        <th>สถานะ</th>
                        <th class="text-right">ส่วนแบ่ง</th>
                        <th>วันที่สมัคร</th>
                        <th class="text-right">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($developers as $developer)
                    <tr>
                        <td data-label="นักพัฒนา">
                            <div class="flex items-center gap-3">
                                @if($developer->avatar_url)
                                    <img src="{{ $developer->avatar_url }}" alt="{{ $developer->display_name }}" class="w-10 h-10 rounded-full object-cover">
                                @else
                                    <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line flex-shrink-0">{{ mb_strtoupper(mb_substr($developer->display_name, 0, 1)) }}</div>
                                @endif
                                <div class="min-w-0">
                                    <div class="font-medium">{{ $developer->display_name }}</div>
                                    <div class="text-xs text-tr-muted">{{ $developer->user?->name }}</div>
                                </div>
                            </div>
                        </td>
                        <td data-label="ข้อมูลติดต่อ">
                            <div class="text-sm">
                                <div class="break-all">{{ $developer->email }}</div>
                                @if($developer->line_id)<div class="text-tr-muted">LINE: {{ $developer->line_id }}</div>@endif
                                @if($developer->phone)<div class="text-tr-muted">โทร: {{ $developer->phone }}</div>@endif
                            </div>
                        </td>
                        <td data-label="สถานะ">
                            <span class="px-3 py-1 inline-flex text-xs font-semibold rounded-full {{ $statusClasses[$developer->status] ?? '' }}">{{ $statusTexts[$developer->status] ?? $developer->status }}</span>
                        </td>
                        <td data-label="ส่วนแบ่ง" class="text-right">{{ number_format($developer->commission_rate, 2) }}%</td>
                        <td data-label="วันที่สมัคร" class="text-tr-muted">{{ $developer->created_at?->format('d/m/Y H:i') }}</td>
                        <td data-label="จัดการ" class="text-right">
                            <a href="{{ route('admin.developers.show', $developer) }}" class="tr-btn tr-btn-primary"><i class="fas fa-eye" aria-hidden="true"></i>ดูรายละเอียด</a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($developers->hasPages())
            <div class="mt-4">{{ $developers->links('components.royal.pagination') }}</div>
        @endif
        @else
            <x-royal.empty icon="fa-code" title="ไม่พบข้อมูลนักพัฒนา" />
        @endif
    </div>
</div>
@endsection
