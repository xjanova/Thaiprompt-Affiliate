@extends('layouts.admin-royal')

@section('title', 'จัดการ Ticket')

@section('content')
@php
    // สีป้ายความสำคัญ / สถานะ ตามธีม royal
    $prioTones = ['critical' => 'danger', 'high' => 'warning', 'medium' => 'info', 'low' => 'neutral'];
    $statusTones = ['open' => 'info', 'in_progress' => 'warning', 'waiting_customer' => 'neutral', 'resolved' => 'success', 'closed' => 'neutral'];
@endphp

<x-royal.page-header title="Ticket แจ้งปัญหา" icon="fa-headset" sub="รับเรื่อง มอบหมาย และตอบกลับ Ticket จากผู้ใช้งาน" />

<div class="space-y-4 md:space-y-5">

    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-ticket', 'href' => route('admin.tickets.index')],
        ['label' => 'รอทีมงานตอบ', 'value' => number_format($stats['awaiting_staff']), 'icon' => 'fa-reply', 'tone' => 'info', 'href' => route('admin.tickets.index', ['status' => 'awaiting_staff'])],
        ['label' => 'กำลังดำเนินการ', 'value' => number_format($stats['in_progress']), 'icon' => 'fa-spinner', 'tone' => 'warning', 'href' => route('admin.tickets.index', ['status' => 'in_progress'])],
        ['label' => 'วิกฤต', 'value' => number_format($stats['critical']), 'icon' => 'fa-triangle-exclamation', 'tone' => 'danger', 'href' => route('admin.tickets.index', ['priority' => 'critical'])],
        ['label' => 'ของฉัน', 'value' => number_format($stats['my_tickets']), 'icon' => 'fa-user', 'tone' => 'success'],
    ]" />

    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'index', 'openCount' => $stats['awaiting_staff']])
        <x-royal.toolbar :action="route('admin.tickets.index')" search="search" placeholder="หมายเลข หัวข้อ">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach(['awaiting_staff' => 'รอทีมงานตอบ', 'open' => 'เปิด', 'in_progress' => 'กำลังดำเนินการ', 'waiting_customer' => 'รอลูกค้า', 'resolved' => 'แก้ไขแล้ว', 'closed' => 'ปิด'] as $key => $label)
                    <option value="{{ $key }}" {{ $filters['status'] == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <select name="priority" class="tr-select" aria-label="ความสำคัญ">
                <option value="">ทุกความสำคัญ</option>
                @foreach(['low' => 'ต่ำ', 'medium' => 'ปานกลาง', 'high' => 'สูง', 'critical' => 'วิกฤต'] as $key => $label)
                    <option value="{{ $key }}" {{ $filters['priority'] == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <select name="category_id" class="tr-select" aria-label="หมวดหมู่">
                <option value="">ทุกหมวดหมู่</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ $filters['category_id'] == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                @endforeach
            </select>
            <select name="assigned_to" class="tr-select" aria-label="ผู้ดูแล">
                <option value="">ผู้ดูแลทุกคน</option>
                @foreach($staffUsers as $staff)
                    <option value="{{ $staff->id }}" {{ $filters['assigned_to'] == $staff->id ? 'selected' : '' }}>{{ $staff->name }}</option>
                @endforeach
            </select>
            <x-slot:actions>
                <a href="{{ route('admin.tickets.index', ['unassigned' => 1]) }}" class="tr-btn{{ $filters['unassigned'] ? ' tr-btn-primary' : '' }}">
                    <i class="fas fa-user-slash" aria-hidden="true"></i> ยังไม่มอบหมาย ({{ number_format($stats['unassigned']) }})
                </a>
            </x-slot:actions>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>หมายเลข</th><th>หัวข้อ</th><th>ผู้ใช้</th><th>หมวดหมู่</th><th>ความสำคัญ</th>
                        <th>สถานะ</th><th>ผู้ดูแล</th><th>สร้างเมื่อ</th><th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                        <tr>
                            <td data-label="หมายเลข"><span class="whitespace-nowrap font-semibold font-mono">{{ $ticket->ticket_number }}</span></td>
                            <td data-label="หัวข้อ">
                                <div class="font-semibold">{{ Str::limit($ticket->subject, 50) }}</div>
                                <div class="text-tr-muted text-xs">{{ Str::limit($ticket->description, 60) }}</div>
                            </td>
                            <td data-label="ผู้ใช้">
                                <div>{{ $ticket->user?->name ?: 'ไม่ระบุชื่อ' }}</div>
                                <div class="text-tr-muted text-xs">{{ $ticket->user?->email ?: '-' }}</div>
                            </td>
                            <td data-label="หมวดหมู่">
                                @if($ticket->category)
                                    <span class="tr-pill">
                                        <i class="{{ $ticket->category->icon ?: 'fas fa-circle' }}" style="color:{{ $ticket->category->color }};"></i>
                                        {{ $ticket->category->name }}
                                    </span>
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </td>
                            <td data-label="ความสำคัญ"><x-royal.status :value="$ticket->priority" :tone="$prioTones[$ticket->priority] ?? 'neutral'" icon="fa-flag" :label="$ticket->priority_label" /></td>
                            <td data-label="สถานะ"><x-royal.status :value="$ticket->status" :tone="$statusTones[$ticket->status] ?? 'neutral'" :label="$ticket->status_label" /></td>
                            <td data-label="ผู้ดูแล">
                                @if($ticket->assignedTo)
                                    {{ $ticket->assignedTo->name }}
                                @else
                                    <span class="text-tr-muted">ไม่ได้มอบหมาย</span>
                                @endif
                            </td>
                            <td data-label="สร้างเมื่อ"><span class="whitespace-nowrap">{{ $ticket->created_at->format('d/m/Y') }}<span class="sub">{{ $ticket->created_at->format('H:i') }} น.</span></span></td>
                            <td class="act act">
                                <a href="{{ route('admin.tickets.show', $ticket->id) }}" class="tr-btn tr-btn-sm tr-btn-primary">
                                    <i class="fas fa-eye"></i> ดู
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="full"><x-royal.empty title="ไม่พบ Ticket" icon="fa-ticket" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($tickets->hasPages())
        <div>{{ $tickets->appends(request()->query())->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
