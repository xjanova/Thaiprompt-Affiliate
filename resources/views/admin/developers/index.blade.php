@extends('layouts.admin-v3')

@section('title', 'จัดการนักพัฒนา')

@section('content')
<div class="container-fluid">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink mb-2">
                จัดการนักพัฒนา
            </h1>
            <p class="text-tr-muted">
                อนุมัติและจัดการบัญชีนักพัฒนาซอฟต์แวร์
            </p>
        </div>

        {{-- Stats Cards --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="rounded-lg p-4 text-white bg-tr-navy">
                <div class="text-2xl font-bold">{{ $stats['total'] ?? 0 }}</div>
                <div class="text-sm opacity-90">ทั้งหมด</div>
            </div>
            <div class="rounded-lg p-4 text-white bg-tr-navy">
                <div class="text-2xl font-bold">{{ $stats['pending'] ?? 0 }}</div>
                <div class="text-sm opacity-90">รออนุมัติ</div>
            </div>
            <div class="rounded-lg p-4 text-white bg-tr-navy">
                <div class="text-2xl font-bold">{{ $stats['approved'] ?? 0 }}</div>
                <div class="text-sm opacity-90">อนุมัติแล้ว</div>
            </div>
            <div class="rounded-lg p-4 text-white bg-tr-navy">
                <div class="text-2xl font-bold">{{ $stats['rejected'] ?? 0 }}</div>
                <div class="text-sm opacity-90">ปฏิเสธ</div>
            </div>
        </div>
    </div>

    {{-- Filters --}}
    <div class="rounded-lg p-6 mb-6 bg-tr-surface">
        <form method="GET" action="{{ route('admin.developers.index') }}" class="flex flex-col md:flex-row gap-4">
            <div class="flex-1">
                <input type="text"
                       name="search"
                       value="{{ request('search') }}"
                       placeholder="ค้นหาด้วยชื่อ, อีเมล, LINE ID..."
                       class="w-full px-4 py-2 rounded-lg border border-tr-field focus:ring-2 focus:ring-tr-gold-line">
            </div>

            <select name="status"
                    class="px-4 py-2 rounded-lg border border-tr-field focus:ring-2 focus:ring-tr-gold-line">
                <option value="">ทุกสถานะ</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>รออนุมัติ</option>
                <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>อนุมัติแล้ว</option>
                <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>ปฏิเสธ</option>
                <option value="suspended" {{ request('status') === 'suspended' ? 'selected' : '' }}>ระงับ</option>
            </select>

            <button type="submit"
                    class="px-6 py-2 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                🔍 ค้นหา
            </button>

            @if(request()->hasAny(['search', 'status']))
                <a href="{{ route('admin.developers.index') }}"
                   class="px-6 py-2 hover:bg-tr-sunken rounded-lg transition bg-tr-surface border border-tr-border text-tr-ink">
                    ล้างตัวกรอง
                </a>
            @endif
        </form>
    </div>

    {{-- Developers Table --}}
    <div class="rounded-lg overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            นักพัฒนา
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ข้อมูลติดต่อ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            สถานะ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            Commission
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            วันที่สมัคร
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @forelse($developers as $developer)
                        <tr class="hover:bg-tr-sunken transition">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    @if($developer->avatar_url)
                                        <img src="{{ $developer->avatar_url }}"
                                             alt="{{ $developer->display_name }}"
                                             class="w-12 h-12 rounded-full object-cover">
                                    @else
                                        <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-lg bg-tr-raised border border-tr-gold-line">
                                            {{ strtoupper(substr($developer->display_name, 0, 1)) }}
                                        </div>
                                    @endif

                                    <div>
                                        <div class="text-sm font-medium text-tr-ink">
                                            {{ $developer->display_name }}
                                        </div>
                                        <div class="text-xs text-tr-muted">
                                            {{ $developer->user->name }}
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <td class="px-6 py-4">
                                <div class="text-sm space-y-1">
                                    <div class="text-tr-ink">
                                        📧 {{ $developer->email }}
                                    </div>
                                    @if($developer->line_id)
                                        <div class="text-tr-muted">
                                            💬 {{ $developer->line_id }}
                                        </div>
                                    @endif
                                    @if($developer->phone)
                                        <div class="text-tr-muted">
                                            📱 {{ $developer->phone }}
                                        </div>
                                    @endif
                                </div>
                            </td>

                            <td class="px-6 py-4">
                                @php
                                    $statusClasses = [
                                        'pending' => 'text-tr-warning bg-tr-warning-soft',
                                        'approved' => 'text-tr-success bg-tr-success-soft',
                                        'rejected' => 'text-tr-danger bg-tr-danger-soft',
                                        'suspended' => 'text-tr-ink bg-tr-sunken',
                                    ];
                                    $statusTexts = [
                                        'pending' => '⏳ รออนุมัติ',
                                        'approved' => '✅ อนุมัติแล้ว',
                                        'rejected' => '❌ ปฏิเสธ',
                                        'suspended' => '⏸️ ระงับ',
                                    ];
                                @endphp

                                <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full {{ $statusClasses[$developer->status] ?? '' }}">
                                    {{ $statusTexts[$developer->status] ?? $developer->status }}
                                </span>
                            </td>

                            <td class="px-6 py-4 text-sm text-tr-ink">
                                {{ number_format($developer->commission_rate, 2) }}%
                            </td>

                            <td class="px-6 py-4 text-sm text-tr-muted">
                                {{ $developer->created_at->format('d/m/Y H:i') }}
                            </td>

                            <td class="px-6 py-4 text-right text-sm space-x-2">
                                <a href="{{ route('admin.developers.show', $developer) }}"
                                   class="inline-flex items-center px-3 py-1 hover:bg-tr-primary-hover rounded transition bg-tr-primary text-tr-on-primary">
                                    👁️ ดูรายละเอียด
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-tr-muted">
                                ไม่พบข้อมูลนักพัฒนา
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($developers->hasPages())
            <div class="px-6 py-4 bg-tr-sunken">
                {{ $developers->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
