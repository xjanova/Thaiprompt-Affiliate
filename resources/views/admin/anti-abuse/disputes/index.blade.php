{{--
    Admin - รายการข้อร้องเรียนทั้งหมด
--}}
@extends('layouts.admin-royal')

@section('title', 'จัดการข้อร้องเรียน')

@section('content')
<div class="space-y-6">
    <x-royal.page-header title="ข้อร้องเรียน" icon="fa-triangle-exclamation" sub="ตรวจสอบและแก้ไขข้อร้องเรียนจากผู้ใช้และผู้ให้บริการ" :back="route('admin.anti-abuse.dashboard')" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.anti-abuse.disputes')" search="search" placeholder="ค้นหาหมายเลข หัวข้อ">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach($statuses as $key => $label)
                    <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="dispute_type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                @foreach($disputeTypes as $key => $label)
                    <option value="{{ $key }}" @selected(request('dispute_type') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="priority" class="tr-select" aria-label="ความสำคัญ">
                <option value="">ทุกความสำคัญ</option>
                <option value="critical" @selected(request('priority') === 'critical')>วิกฤต</option>
                <option value="high" @selected(request('priority') === 'high')>สูง</option>
                <option value="medium" @selected(request('priority') === 'medium')>ปานกลาง</option>
                <option value="low" @selected(request('priority') === 'low')>ต่ำ</option>
            </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>หมายเลข</th>
                        <th>หัวข้อ</th>
                        <th>ประเภท</th>
                        <th>ผู้ร้อง</th>
                        <th>ผู้ถูกร้อง</th>
                        <th>ความสำคัญ</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($disputes as $dispute)
                        <tr>
                            <td data-label="หมายเลข">
                                <span class="font-mono text-sm text-tr-gold-ink">
                                    {{ $dispute->dispute_number }}
                                </span>
                                <p class="text-xs text-tr-muted">{{ $dispute->created_at->format('d/m/Y H:i') }}</p>
                            </td>
                            <td data-label="หัวข้อ">
                                <p class="text-sm font-medium text-tr-ink truncate max-w-xs">
                                    {{ $dispute->title }}
                                </p>
                                @if($dispute->booking)
                                    <p class="text-xs text-tr-muted">
                                        Booking: {{ $dispute->booking->booking_number }}
                                    </p>
                                @endif
                            </td>
                            <td data-label="ประเภท">
                                <span class="text-sm text-tr-muted">
                                    {{ $dispute->getDisputeTypeLabel() }}
                                </span>
                            </td>
                            <td data-label="ผู้ร้อง">
                                @if($dispute->reporter_type === 'user')
                                    <span class="text-sm text-tr-ink">{{ $dispute->reporterUser?->name ?? '-' }}</span>
                                    <span class="text-xs text-tr-muted ml-1">(ลูกค้า)</span>
                                @elseif($dispute->reporter_type === 'provider')
                                    <span class="text-sm text-tr-ink">{{ $dispute->reporterProvider?->display_name ?? '-' }}</span>
                                    <span class="text-xs text-tr-muted ml-1">(ผู้ให้บริการ)</span>
                                @else
                                    <span class="text-sm text-tr-muted">ระบบ</span>
                                @endif
                            </td>
                            <td data-label="ผู้ถูกร้อง">
                                @if($dispute->accused_type === 'user')
                                    <span class="text-sm text-tr-ink">{{ $dispute->accusedUser?->name ?? '-' }}</span>
                                    <span class="text-xs text-tr-muted ml-1">(ลูกค้า)</span>
                                @else
                                    <span class="text-sm text-tr-ink">{{ $dispute->accusedProvider?->display_name ?? '-' }}</span>
                                    <span class="text-xs text-tr-muted ml-1">(ผู้ให้บริการ)</span>
                                @endif
                            </td>
                            <td data-label="ความสำคัญ">
                                @switch($dispute->priority)
                                    @case('critical')
                                        <span class="px-2 py-1 text-xs font-bold text-tr-danger rounded-full bg-tr-danger-soft">
                                            <i class="fas fa-fire mr-1"></i>วิกฤต
                                        </span>
                                        @break
                                    @case('high')
                                        <span class="px-2 py-1 text-xs font-bold text-tr-warning rounded-full bg-tr-warning-soft">
                                            สูง
                                        </span>
                                        @break
                                    @case('medium')
                                        <span class="px-2 py-1 text-xs text-tr-warning rounded-full bg-tr-warning-soft">
                                            ปานกลาง
                                        </span>
                                        @break
                                    @default
                                        <span class="px-2 py-1 text-xs text-tr-ink rounded-full bg-tr-sunken">
                                            ต่ำ
                                        </span>
                                @endswitch
                            </td>
                            <td data-label="สถานะ">
                                @switch($dispute->status)
                                    @case('pending')
                                        <span class="px-2 py-1 text-xs text-tr-warning rounded-full bg-tr-warning-soft">
                                            รอตรวจสอบ
                                        </span>
                                        @break
                                    @case('investigating')
                                        <span class="px-2 py-1 text-xs text-tr-info rounded-full bg-tr-info-soft">
                                            กำลังสอบสวน
                                        </span>
                                        @break
                                    @case('resolved_favor_reporter')
                                    @case('resolved_favor_accused')
                                    @case('resolved_mutual')
                                        <span class="px-2 py-1 text-xs text-tr-success rounded-full bg-tr-success-soft">
                                            แก้ไขแล้ว
                                        </span>
                                        @break
                                    @case('dismissed')
                                        <span class="px-2 py-1 text-xs text-tr-ink rounded-full bg-tr-sunken">
                                            ยกฟ้อง
                                        </span>
                                        @break
                                    @default
                                        <span class="px-2 py-1 text-xs text-tr-ink rounded-full bg-tr-sunken">
                                            {{ $dispute->getStatusLabel() }}
                                        </span>
                                @endswitch
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.anti-abuse.disputes.show', $dispute) }}"
                                   class="inline-flex items-center gap-1 px-3 py-1 hover:bg-tr-primary-hover text-sm rounded-lg transition-colors bg-tr-primary text-tr-on-primary">
                                    <i class="fas fa-eye"></i>
                                    ดู
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="full">
                                <i class="fas fa-inbox text-4xl mb-2"></i>
                                <p>ไม่พบข้อร้องเรียน</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </section>

    @if($disputes->hasPages())
        <div class="mt-4">{{ $disputes->withQueryString()->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
