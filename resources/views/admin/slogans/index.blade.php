@extends('layouts.admin-v3')

@section('title', 'จัดการคำขวัญ')

@section('content')
<div class="" x-data="sloganManager()">
    <!-- Header Section -->
    <div class="p-6 mb-6 tr-card">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-tr-ink">
                    💬 จัดการคำขวัญ
                </h2>
                <p class="text-sm text-tr-muted mt-1">
                    จัดการคำขวัญ/คำคมสำหรับแสดงใน Dashboard และส่วนต่างๆ ของระบบ
                </p>
            </div>
            <a href="{{ route('admin.slogans.create') }}"
               class="px-4 py-2 rounded-xl transition-all duration-200 flex items-center gap-2 w-fit bg-tr-primary text-tr-on-primary">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                เพิ่มคำขวัญใหม่
            </a>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="shadow p-4 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ทั้งหมด</p>
                    <p class="text-2xl font-bold text-tr-ink mt-1">{{ $stats['total'] ?? 0 }}</p>
                </div>
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-info-soft">
                    <span class="text-2xl">💬</span>
                </div>
            </div>
        </div>

        <div class="shadow p-4 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">เปิดใช้งาน</p>
                    <p class="text-2xl font-bold text-tr-success mt-1">{{ $stats['active'] ?? 0 }}</p>
                </div>
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-success-soft">
                    <span class="text-2xl">✅</span>
                </div>
            </div>
        </div>

        <div class="shadow p-4 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">ปิดใช้งาน</p>
                    <p class="text-2xl font-bold text-tr-muted mt-1">{{ $stats['inactive'] ?? 0 }}</p>
                </div>
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised">
                    <span class="text-2xl">⏸️</span>
                </div>
            </div>
        </div>

        <div class="shadow p-4 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted">แสดงรวม</p>
                    <p class="text-2xl font-bold text-tr-gold-ink mt-1">{{ number_format($stats['total_displays'] ?? 0) }}</p>
                </div>
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised">
                    <span class="text-2xl">👁️</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="p-4 mb-6 tr-card">
        <form action="{{ route('admin.slogans.index') }}" method="GET" class="flex flex-col md:flex-row gap-4">
            <div class="flex-1">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="ค้นหาคำขวัญหรือผู้แต่ง..."
                       class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
            </div>
            <div>
                <select name="category"
                        class="w-full md:w-48 px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                    <option value="">ทุกหมวดหมู่</option>
                    @foreach($categories as $key => $name)
                        <option value="{{ $key }}" {{ request('category') == $key ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <select name="status"
                        class="w-full md:w-36 px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                    <option value="">ทุกสถานะ</option>
                    <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>เปิดใช้งาน</option>
                    <option value="inactive" {{ request('status') == 'inactive' ? 'selected' : '' }}>ปิดใช้งาน</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit"
                        class="px-4 py-2 rounded-lg hover:bg-tr-sunken transition bg-tr-surface border border-tr-border text-tr-ink">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </button>
                <a href="{{ route('admin.slogans.index') }}"
                   class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    รีเซ็ต
                </a>
            </div>
        </form>
    </div>

    <!-- Slogans List -->
    <div class="overflow-hidden tr-card">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            คำขวัญ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            หมวดหมู่
                        </th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            Priority
                        </th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            แสดงแล้ว
                        </th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            สถานะ
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($slogans as $slogan)
                    <tr class="hover:bg-tr-sunken transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex items-start gap-3">
                                <span class="text-2xl flex-shrink-0">{{ $slogan->icon }}</span>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm text-tr-ink line-clamp-2">{{ $slogan->content }}</p>
                                    @if($slogan->author)
                                        <p class="text-xs text-tr-muted mt-1">— {{ $slogan->author }}</p>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 py-1 text-xs rounded-full text-tr-info bg-tr-info-soft">
                                {{ $slogan->category_name }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-center">
                            <div class="flex items-center justify-center gap-1">
                                @for($i = 1; $i <= 5; $i++)
                                    @if($i <= $slogan->priority / 2)
                                        <span class="text-tr-warning">★</span>
                                    @else
                                        <span class="text-tr-muted">★</span>
                                    @endif
                                @endfor
                            </div>
                            <span class="text-xs text-tr-muted">{{ $slogan->priority }}/10</span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-center">
                            <span class="text-sm text-tr-muted">{{ number_format($slogan->display_count) }}</span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-center">
                            <button @click="toggleActive({{ $slogan->id }})"
                                    class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-tr-gold-line focus:ring-offset-2"
                                    :class="activeStates[{{ $slogan->id }}] ?? {{ $slogan->is_active ? 'true' : 'false' }} ? 'bg-tr-success-fill' : 'bg-tr-border'"
                                    x-init="activeStates[{{ $slogan->id }}] = {{ $slogan->is_active ? 'true' : 'false' }}">
                                <span class="inline-block h-4 w-4 transform rounded-full transition-transform bg-tr-surface"
                                      :class="activeStates[{{ $slogan->id }}] ? 'translate-x-6' : 'translate-x-1'"></span>
                            </button>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('admin.slogans.edit', $slogan) }}"
                                   class="text-tr-info hover:text-tr-info">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                    </svg>
                                </a>
                                <form action="{{ route('admin.slogans.destroy', $slogan) }}" method="POST" class="inline-block"
                                      onsubmit="return confirm('คุณแน่ใจหรือไม่ว่าต้องการลบคำขวัญนี้?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-tr-danger hover:text-tr-danger">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <span class="text-6xl mb-4">💬</span>
                                <p class="text-tr-muted text-lg mb-2">ยังไม่มีคำขวัญในระบบ</p>
                                <p class="text-tr-muted text-sm mb-4">เริ่มต้นเพิ่มคำขวัญเพื่อสร้างแรงบันดาลใจ</p>
                                <a href="{{ route('admin.slogans.create') }}"
                                   class="px-4 py-2 rounded-xl transition-all duration-200 bg-tr-primary text-tr-on-primary">
                                    เพิ่มคำขวัญแรก
                                </a>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($slogans->hasPages())
        <div class="px-6 py-4 border-t border-tr-border">
            {{ $slogans->links('components.royal.pagination') }}
        </div>
        @endif
    </div>

    <!-- Category Stats -->
    @if(!empty($stats['by_category']))
    <div class="mt-6 p-6 tr-card">
        <h3 class="text-lg font-semibold text-tr-ink mb-4">📊 สถิติตามหมวดหมู่</h3>
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4">
            @foreach($stats['by_category'] as $cat => $count)
            <div class="p-3 rounded-lg text-center bg-tr-sunken">
                <p class="text-2xl font-bold text-tr-ink">{{ $count }}</p>
                <p class="text-xs text-tr-muted">{{ $categories[$cat] ?? $cat }}</p>
            </div>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function sloganManager() {
    return {
        activeStates: {},

        async toggleActive(id) {
            try {
                const response = await fetch(`{{ url('admin/slogans') }}/${id}/toggle-active`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                });

                const data = await response.json();

                if (data.success) {
                    this.activeStates[id] = data.is_active;
                    // แสดงข้อความสำเร็จ
                    this.showNotification(data.message, 'success');
                }
            } catch (error) {
                console.error('Error:', error);
                this.showNotification('เกิดข้อผิดพลาด', 'error');
            }
        },

        showNotification(message, type = 'success') {
            // สร้าง notification element
            const notification = document.createElement('div');
            notification.className = `fixed bottom-4 right-4 px-6 py-3 rounded-lg shadow-lg z-50 transform transition-all duration-300 ${
                type === 'success' ? 'text-white bg-tr-success-fill' : 'text-white bg-tr-danger-fill'
            }`;
            notification.textContent = message;

            document.body.appendChild(notification);

            // ลบ notification หลัง 3 วินาที
            setTimeout(() => {
                notification.classList.add('opacity-0', 'translate-y-2');
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }
    }
}
</script>
@endpush
