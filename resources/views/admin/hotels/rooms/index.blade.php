@extends('layouts.admin-v3')

@section('content')
<div class="">
    <!-- Gradient Header -->
    <div class="relative overflow-hidden rounded-xl p-8 mb-8 bg-tr-navy">
        <div class="bg-black/10 absolute inset-0"></div>
        <div class="relative flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-white mb-2" data-translate>จัดการห้องพัก</h1>
                <p class="text-white/85">{{ $hotel->name }}</p>
                <p class="text-white/85 text-sm">{{ $hotel->city }}</p>
            </div>

            <div class="flex space-x-3">
                <a href="{{ route('admin.hotels.index') }}"
                   class="px-6 py-3 hover:bg-white/20 rounded-xl transition text-white font-semibold flex items-center bg-white/15">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    <span data-translate>กลับ</span>
                </a>
                <a href="{{ route('admin.hotels.rooms.create', $hotel->id) }}"
                   class="px-6 py-3 hover:bg-white/20 rounded-xl transition text-white font-semibold flex items-center bg-white/15">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span data-translate>เพิ่มห้องพัก</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Rooms Table -->
    <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-info-soft">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>รูปภาพ</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ชื่อห้อง</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ขนาด</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ผู้เข้าพัก</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ราคา</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-ink uppercase" data-translate>จำนวน</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-ink uppercase" data-translate>สถานะ</th>
                        <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase" data-translate>จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @forelse($roomTypes as $room)
                    <tr class="hover:bg-tr-sunken transition">
                        <td class="px-6 py-4">
                            @if($room->main_image_url)
                            <img src="{{ $room->main_image_url }}" alt="{{ $room->name }}" class="w-20 h-16 object-cover rounded-lg shadow">
                            @else
                            <div class="w-20 h-16 rounded-lg flex items-center justify-center bg-tr-sunken">
                                <svg class="w-8 h-8 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                                </svg>
                            </div>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            <div>
                                <p class="text-sm font-bold text-tr-ink">{{ $room->name }}</p>
                                @if($room->is_popular)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold text-tr-warning mt-1 bg-tr-warning-soft">
                                    ⭐ <span data-translate>ยอดนิยม</span>
                                </span>
                                @endif
                                @if($room->view_type)
                                <p class="text-xs text-tr-muted mt-1">วิว: {{ ucfirst($room->view_type) }}</p>
                                @endif
                            </div>
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-ink">
                            @if($room->size_sqm)
                            {{ $room->size_sqm }} ตร.ม.
                            @else
                            -
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            <p class="text-sm text-tr-ink">{{ $room->max_adults }} <span data-translate>ผู้ใหญ่</span></p>
                            <p class="text-xs text-tr-muted">{{ $room->max_children }} <span data-translate>เด็ก</span></p>
                        </td>
                        <td class="px-6 py-4">
                            <p class="text-sm font-bold text-tr-info">฿{{ number_format($room->base_price) }}</p>
                            @if($room->weekend_price)
                            <p class="text-xs text-tr-muted">วันหยุด: ฿{{ number_format($room->weekend_price) }}</p>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-center">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold text-tr-info bg-tr-info-soft">
                                {{ $room->total_rooms }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-center">
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" class="sr-only peer" {{ $room->is_active ? 'checked' : '' }} onchange="toggleStatus({{ $room->id }})">
                                <div class="w-11 h-6 peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-border"></div>
                            </label>
                        </td>
                        <td class="px-6 py-4 text-right space-x-2">
                            <a href="{{ route('admin.hotels.rooms.show', [$hotel->id, $room->id]) }}" class="inline-flex items-center px-3 py-1 hover:bg-tr-primary-hover rounded-lg text-xs font-semibold transition bg-tr-primary text-tr-on-primary" title="ดู">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                            </a>
                            <a href="{{ route('admin.hotels.rooms.edit', [$hotel->id, $room->id]) }}" class="inline-flex items-center px-3 py-1 hover:opacity-90 text-white rounded-lg text-xs font-semibold transition bg-tr-warning-fill" title="แก้ไข">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                            </a>
                            <a href="{{ route('admin.hotels.rooms.availability', [$hotel->id, $room->id]) }}" class="inline-flex items-center px-3 py-1 hover:opacity-90 text-white rounded-lg text-xs font-semibold transition bg-tr-success-fill" title="ปฏิทิน">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                            </a>
                            <button onclick="deleteRoom({{ $room->id }})" class="inline-flex items-center px-3 py-1 hover:opacity-90 text-white rounded-lg text-xs font-semibold transition bg-tr-danger-fill" title="ลบ">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-6 py-12 text-center">
                            <svg class="w-16 h-16 text-tr-muted mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                            </svg>
                            <p class="text-tr-muted" data-translate>ยังไม่มีห้องพัก กรุณาเพิ่มห้องพัก</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($roomTypes->hasPages())
        <div class="px-6 py-4 border-t border-tr-border">
            {{ $roomTypes->links('components.royal.pagination') }}
        </div>
        @endif
    </div>
</div>

<script>
/**
 * สลับสถานะห้องพัก
 */
function toggleStatus(roomId) {
    if (confirm('คุณต้องการเปลี่ยนสถานะห้องพักนี้?')) {
        fetch(`/admin/hotels/{{ $hotel->id }}/rooms/${roomId}/toggle-status`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('เปลี่ยนสถานะสำเร็จ');
            } else {
                location.reload();
            }
        })
        .catch(() => location.reload());
    } else {
        location.reload();
    }
}

/**
 * ลบห้องพัก
 */
function deleteRoom(roomId) {
    if (confirm('คุณแน่ใจหรือว่าต้องการลบห้องพักนี้? การกระทำนี้ไม่สามารถย้อนกลับได้')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = `/admin/hotels/{{ $hotel->id }}/rooms/${roomId}`;
        form.innerHTML = `
            @csrf
            @method('DELETE')
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>
@endsection
