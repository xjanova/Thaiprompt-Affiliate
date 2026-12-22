@extends('layouts.admin-v3')

@section('title', $pageTitle ?? 'จัดการผู้ให้บริการ')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="mb-6 p-6 rounded-xl flex justify-between items-center bg-tr-surface">
        <h1 class="text-2xl font-bold text-tr-ink">
            <i class="fas fa-user-hard-hat mr-3"></i>{{ $pageTitle ?? 'จัดการผู้ให้บริการ' }}
        </h1>
        <a href="{{ route('admin.service-providers.create') }}"
           class="px-4 py-2 text-white rounded-xl transition bg-tr-warning-fill">
            <i class="fas fa-plus mr-2"></i>เพิ่มผู้ให้บริการ
        </a>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
        <div class="p-4 rounded-xl bg-tr-surface">
            <p class="text-sm text-tr-muted">ทั้งหมด</p>
            <p class="text-2xl font-bold">{{ $stats['total'] ?? 0 }}</p>
        </div>
        <div class="p-4 rounded-xl bg-tr-surface">
            <p class="text-sm text-tr-muted">รอตรวจสอบ</p>
            <p class="text-2xl font-bold text-tr-warning">{{ $stats['pending'] ?? 0 }}</p>
        </div>
        <div class="p-4 rounded-xl bg-tr-surface">
            <p class="text-sm text-tr-muted">อนุมัติแล้ว</p>
            <p class="text-2xl font-bold text-tr-success">{{ $stats['approved'] ?? 0 }}</p>
        </div>
        <div class="p-4 rounded-xl bg-tr-surface">
            <p class="text-sm text-tr-muted">ปฏิเสธ</p>
            <p class="text-2xl font-bold text-tr-danger">{{ $stats['rejected'] ?? 0 }}</p>
        </div>
        <div class="p-4 rounded-xl bg-tr-surface">
            <p class="text-sm text-tr-muted">เปิดใช้งาน</p>
            <p class="text-2xl font-bold text-tr-info">{{ $stats['active'] ?? 0 }}</p>
        </div>
        <div class="p-4 rounded-xl bg-tr-surface">
            <p class="text-sm text-tr-muted">ปิดใช้งาน</p>
            <p class="text-2xl font-bold text-tr-muted">{{ $stats['inactive'] ?? 0 }}</p>
        </div>
    </div>

    {{-- Filters --}}
    <div class="mb-6 p-4 rounded-xl bg-tr-surface">
        <form method="GET" class="flex flex-wrap gap-4 items-end">
            <div class="flex-1 min-w-[200px]">
                <label class="block text-sm font-medium text-tr-ink mb-1">ค้นหา</label>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="ชื่อ, เบอร์โทร, อีเมล..."
                       class="w-full px-4 py-2 rounded-lg border border-tr-field focus:ring-2 focus:ring-tr-gold-line">
            </div>
            <div class="w-40">
                <label class="block text-sm font-medium text-tr-ink mb-1">สถานะการอนุมัติ</label>
                <select name="status" class="w-full px-4 py-2 rounded-lg border border-tr-field">
                    <option value="">ทั้งหมด</option>
                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>รอตรวจสอบ</option>
                    <option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>อนุมัติแล้ว</option>
                    <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>ปฏิเสธ</option>
                </select>
            </div>
            <div class="w-40">
                <label class="block text-sm font-medium text-tr-ink mb-1">สถานะใช้งาน</label>
                <select name="is_active" class="w-full px-4 py-2 rounded-lg border border-tr-field">
                    <option value="">ทั้งหมด</option>
                    <option value="1" {{ request('is_active') == '1' ? 'selected' : '' }}>เปิดใช้งาน</option>
                    <option value="0" {{ request('is_active') == '0' ? 'selected' : '' }}>ปิดใช้งาน</option>
                </select>
            </div>
            <button type="submit" class="px-6 py-2 text-white rounded-lg hover:opacity-90 transition bg-tr-warning-fill">
                <i class="fas fa-search mr-2"></i>ค้นหา
            </button>
        </form>
    </div>

    {{-- Table --}}
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <table class="min-w-full divide-y divide-tr-line">
            <thead class="bg-tr-sunken">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ให้บริการ</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ติดต่อ</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">คะแนน</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">งานทั้งหมด</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">สถานะ</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">จัดการ</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-tr-line">
                @forelse($providers as $provider)
                <tr class="hover:bg-tr-sunken">
                    <td class="px-6 py-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                {{ substr($provider->name ?? $provider->display_name ?? 'P', 0, 1) }}
                            </div>
                            <div>
                                <p class="font-semibold text-tr-ink">{{ $provider->name ?? $provider->display_name }}</p>
                                <p class="text-sm text-tr-muted">{{ $provider->user->name ?? 'N/A' }}</p>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-sm">
                        <p>{{ $provider->phone }}</p>
                        <p class="text-tr-muted">{{ $provider->email ?? $provider->user->email ?? '-' }}</p>
                    </td>
                    <td class="px-6 py-4">
                        <div class="flex items-center gap-1">
                            <i class="fas fa-star text-tr-warning"></i>
                            <span class="font-bold">{{ number_format($provider->average_rating ?? 0, 1) }}</span>
                            <span class="text-tr-muted text-sm">({{ $provider->total_reviews ?? 0 }})</span>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-sm font-bold">{{ $provider->total_bookings ?? 0 }}</td>
                    <td class="px-6 py-4">
                        @if($provider->verification_status == 'pending')
                            <span class="px-2 py-1 text-xs rounded-full text-tr-warning bg-tr-warning-soft">รอตรวจสอบ</span>
                        @elseif($provider->verification_status == 'approved')
                            @if($provider->is_active)
                                <span class="px-2 py-1 text-xs rounded-full text-tr-success bg-tr-success-soft">เปิดใช้งาน</span>
                            @else
                                <span class="px-2 py-1 text-xs rounded-full text-tr-ink bg-tr-sunken">ปิดใช้งาน</span>
                            @endif
                        @else
                            <span class="px-2 py-1 text-xs rounded-full text-tr-danger bg-tr-danger-soft">ปฏิเสธ</span>
                        @endif
                    </td>
                    <td class="px-6 py-4 text-right space-x-2">
                        <a href="{{ route('admin.service-providers.show', $provider) }}" class="text-tr-info hover:text-tr-info" title="ดูรายละเอียด">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="{{ route('admin.service-providers.edit', $provider) }}" class="text-tr-warning hover:text-tr-warning" title="แก้ไข">
                            <i class="fas fa-edit"></i>
                        </a>
                        @if($provider->verification_status == 'pending')
                            <form action="{{ route('admin.service-providers.verify', $provider) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="text-tr-success hover:text-tr-success" title="อนุมัติ" onclick="return confirm('อนุมัติผู้ให้บริการนี้?')">
                                    <i class="fas fa-check-circle"></i>
                                </button>
                            </form>
                        @endif
                        @if($provider->is_active)
                            <form action="{{ route('admin.service-providers.toggle-active', $provider) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="text-tr-muted hover:text-tr-ink" title="ปิดใช้งาน">
                                    <i class="fas fa-toggle-on"></i>
                                </button>
                            </form>
                        @else
                            <form action="{{ route('admin.service-providers.toggle-active', $provider) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="text-tr-muted hover:text-tr-ink" title="เปิดใช้งาน">
                                    <i class="fas fa-toggle-off"></i>
                                </button>
                            </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-6 py-12 text-center text-tr-muted">
                        <i class="fas fa-user-hard-hat text-4xl mb-4 opacity-50"></i>
                        <p>ไม่พบผู้ให้บริการ</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($providers->hasPages())
        <div class="mt-6">{{ $providers->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
