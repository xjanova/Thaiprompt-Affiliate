{{--
    Admin - รายการข้อร้องเรียนทั้งหมด
--}}
@extends('layouts.admin-v3')

@section('title', 'จัดการข้อร้องเรียน')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">
                <i class="fas fa-exclamation-triangle text-tr-danger mr-2"></i>
                จัดการข้อร้องเรียน
            </h1>
            <p class="text-sm text-tr-muted">
                ตรวจสอบและแก้ไขข้อร้องเรียนจากผู้ใช้และผู้ให้บริการ
            </p>
        </div>
        <a href="{{ route('admin.anti-abuse.dashboard') }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition-colors bg-tr-sunken">
            <i class="fas fa-arrow-left"></i>
            กลับ Dashboard
        </a>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl p-6 bg-tr-surface">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ค้นหา</label>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="หมายเลข, หัวข้อ..."
                       class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">สถานะ</label>
                <select name="status" class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    <option value="">ทั้งหมด</option>
                    @foreach($statuses as $key => $label)
                        <option value="{{ $key }}" {{ request('status') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ประเภท</label>
                <select name="dispute_type" class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    <option value="">ทั้งหมด</option>
                    @foreach($disputeTypes as $key => $label)
                        <option value="{{ $key }}" {{ request('dispute_type') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ความสำคัญ</label>
                <select name="priority" class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    <option value="">ทั้งหมด</option>
                    <option value="critical" {{ request('priority') === 'critical' ? 'selected' : '' }}>วิกฤต</option>
                    <option value="high" {{ request('priority') === 'high' ? 'selected' : '' }}>สูง</option>
                    <option value="medium" {{ request('priority') === 'medium' ? 'selected' : '' }}>ปานกลาง</option>
                    <option value="low" {{ request('priority') === 'low' ? 'selected' : '' }}>ต่ำ</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 px-4 py-2 hover:bg-tr-primary-hover rounded-lg font-medium transition-colors bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-search mr-1"></i> ค้นหา
                </button>
                <a href="{{ route('admin.anti-abuse.disputes') }}" class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition-colors bg-tr-border">
                    <i class="fas fa-redo"></i>
                </a>
            </div>
        </form>
    </div>

    {{-- Disputes Table --}}
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">หมายเลข</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">หัวข้อ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ประเภท</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ร้อง</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ถูกร้อง</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase">ความสำคัญ</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase">สถานะ</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($disputes as $dispute)
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="font-mono text-sm text-tr-gold-ink">
                                    {{ $dispute->dispute_number }}
                                </span>
                                <p class="text-xs text-tr-muted">{{ $dispute->created_at->format('d/m/Y H:i') }}</p>
                            </td>
                            <td class="px-6 py-4">
                                <p class="text-sm font-medium text-tr-ink truncate max-w-xs">
                                    {{ $dispute->title }}
                                </p>
                                @if($dispute->booking)
                                    <p class="text-xs text-tr-muted">
                                        Booking: {{ $dispute->booking->booking_number }}
                                    </p>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="text-sm text-tr-muted">
                                    {{ $dispute->getDisputeTypeLabel() }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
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
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($dispute->accused_type === 'user')
                                    <span class="text-sm text-tr-ink">{{ $dispute->accusedUser?->name ?? '-' }}</span>
                                    <span class="text-xs text-tr-muted ml-1">(ลูกค้า)</span>
                                @else
                                    <span class="text-sm text-tr-ink">{{ $dispute->accusedProvider?->display_name ?? '-' }}</span>
                                    <span class="text-xs text-tr-muted ml-1">(ผู้ให้บริการ)</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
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
                            <td class="px-6 py-4 whitespace-nowrap text-center">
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
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <a href="{{ route('admin.anti-abuse.disputes.show', $dispute) }}"
                                   class="inline-flex items-center gap-1 px-3 py-1 hover:bg-tr-primary-hover text-sm rounded-lg transition-colors bg-tr-primary text-tr-on-primary">
                                    <i class="fas fa-eye"></i>
                                    ดู
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-tr-muted">
                                <i class="fas fa-inbox text-4xl mb-2"></i>
                                <p>ไม่พบข้อร้องเรียน</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($disputes->hasPages())
            <div class="px-6 py-4 border-t border-tr-border">
                {{ $disputes->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
