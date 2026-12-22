@extends('layouts.admin-v3')

@section('title', 'จัดการอุปกรณ์ SMS Checker')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">
                📱 จัดการอุปกรณ์ SMS Checker
            </h1>
            <p class="text-tr-muted mt-1">
                ดูและจัดการอุปกรณ์ Android ที่ลงทะเบียนในระบบ
            </p>
        </div>
        <div class="flex items-center space-x-3">
            <a href="{{ route('admin.smschecker.index') }}"
               class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                ← กลับ
            </a>
            <a href="{{ route('admin.smschecker.device-create') }}"
               class="px-4 py-2 rounded-lg hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                + เพิ่มอุปกรณ์ใหม่
            </a>
        </div>
    </div>

    {{-- ตัวกรอง --}}
    <div class="rounded-xl p-6 bg-tr-surface">
        <form method="GET" action="{{ route('admin.smschecker.devices') }}" class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ค้นหา</label>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="ค้นหาชื่ออุปกรณ์ หรือ Device ID..."
                       class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">สถานะ</label>
                <select name="status"
                        class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>🟢 Active</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>⚪ Inactive</option>
                    <option value="blocked" {{ request('status') === 'blocked' ? 'selected' : '' }}>🔴 Blocked</option>
                </select>
            </div>
            <div class="flex items-end space-x-2">
                <button type="submit"
                        class="px-6 py-2 rounded-lg hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                    🔍 ค้นหา
                </button>
                <a href="{{ route('admin.smschecker.devices') }}"
                   class="px-6 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    รีเซ็ต
                </a>
            </div>
        </form>
    </div>

    {{-- Flash Message --}}
    @if(session('success'))
    <div class="border border-tr-success text-tr-success px-4 py-3 rounded-lg bg-tr-success-soft">
        ✅ {{ session('success') }}
    </div>
    @endif

    {{-- ตารางอุปกรณ์ --}}
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">อุปกรณ์</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Device ID</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">เจ้าของ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">สถานะ</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase">SMS</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Active ล่าสุด</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($devices as $device)
                    <tr class="hover:bg-tr-sunken transition">
                        <td class="px-6 py-4">
                            <a href="{{ route('admin.smschecker.device-show', $device) }}"
                               class="text-tr-info hover:underline font-medium">
                                {{ $device->device_name ?? 'ไม่มีชื่อ' }}
                            </a>
                            <div class="text-xs text-tr-muted mt-1">
                                {{ $device->platform }} {{ $device->app_version ? "v{$device->app_version}" : '' }}
                            </div>
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted font-mono">
                            {{ $device->device_id }}
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            @if($device->user)
                                {{ $device->user->name ?? 'User #' . $device->user_id }}
                            @else
                                <span class="text-tr-muted">-</span>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            @if($device->status === 'active')
                                <span class="px-2 py-1 text-xs font-medium text-tr-success rounded-full bg-tr-success-soft">🟢 Active</span>
                            @elseif($device->status === 'inactive')
                                <span class="px-2 py-1 text-xs font-medium text-tr-ink rounded-full bg-tr-sunken">⚪ Inactive</span>
                            @else
                                <span class="px-2 py-1 text-xs font-medium text-tr-danger rounded-full bg-tr-danger-soft">🔴 Blocked</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-center text-sm text-tr-muted">
                            {{ number_format($device->notifications_count) }}
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            {{ $device->last_active_at ? $device->last_active_at->diffForHumans() : 'ไม่เคย' }}
                        </td>
                        <td class="px-6 py-4 text-right">
                            <a href="{{ route('admin.smschecker.device-show', $device) }}"
                               class="text-tr-info hover:underline text-sm">
                                ดูรายละเอียด
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center text-tr-muted">
                            📱 ยังไม่มีอุปกรณ์ในระบบ
                            <br>
                            <a href="{{ route('admin.smschecker.device-create') }}"
                               class="text-tr-info hover:underline mt-2 inline-block">
                                + เพิ่มอุปกรณ์ใหม่
                            </a>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pagination --}}
    <div class="mt-6">
        {{ $devices->links('components.royal.pagination') }}
    </div>
</div>
@endsection
