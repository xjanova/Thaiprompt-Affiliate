@extends('layouts.admin-v3')

@section('content')
<div class="">
    <div class="">

        <!-- Alpine.js Language Switcher -->
        <div x-data="{ open: false, currentLang: '🇹🇭 ไทย' }" class="flex justify-end mb-6">
            <div class="relative">
                <button @click="open = !open" class="flex items-center space-x-2 px-4 py-2 rounded-xl transition-all border border-tr-border bg-tr-surface">
                    <span class="text-sm font-medium text-tr-ink" x-text="currentLang"></span>
                    <svg class="w-4 h-4 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="open" @click.away="open = false" x-transition class="absolute right-0 mt-2 w-48 rounded-xl shadow-xl border border-tr-border py-2 z-50 bg-tr-surface">
                    <a href="#" @click.prevent="currentLang = '🇹🇭 ไทย'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-success-soft">🇹🇭 ไทย</a>
                    <a href="#" @click.prevent="currentLang = '🇬🇧 English'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-success-soft">🇬🇧 English</a>
                    <a href="#" @click.prevent="currentLang = '🇨🇳 中文'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-success-soft">🇨🇳 中文</a>
                    <a href="#" @click.prevent="currentLang = '🇯🇵 日本語'; open = false" class="block px-4 py-2 text-sm text-tr-ink hover:bg-tr-success-soft">🇯🇵 日本語</a>
                </div>
            </div>
        </div>

        <!-- Gradient Header -->
        <div class="relative overflow-hidden rounded-xl p-8 mb-8 bg-tr-navy">
            <div class="bg-black/10 absolute inset-0"></div>
            <div class="relative flex items-center justify-between">
                <div class="flex items-center">
                    <div class="w-16 h-16 rounded-xl flex items-center justify-center mr-4 bg-white/15">
                        <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-2" data-translate>จัดการโรงแรม</h1>
                        <p class="text-white/85" data-translate>ระบบจัดการโรงแรมและที่พัก</p>
                    </div>
                </div>
                <a href="{{ route('admin.hotels.create') }}"
                   class="relative overflow-hidden group px-8 py-3 hover:bg-white/20 rounded-xl transition-all text-white font-semibold flex items-center bg-white/15">
                    <div class="absolute inset-0 opacity-0 group-hover:opacity-100 transition-opacity bg-white/15"></div>
                    <div class="relative flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        <span data-translate>เพิ่มโรงแรมใหม่</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Hotels -->
            <div class="relative overflow-hidden rounded-xl p-6 text-white transform transition-all bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative">
                    <div class="flex items-center justify-between mb-2">
                        <div class="p-3 rounded-xl bg-white/15">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                            </svg>
                        </div>
                    </div>
                    <p class="text-white/85 text-sm mb-1" data-translate>โรงแรมทั้งหมด</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['total']) }}</p>
                </div>
            </div>

            <!-- Active Hotels -->
            <div class="relative overflow-hidden rounded-xl p-6 text-white transform transition-all bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative">
                    <div class="flex items-center justify-between mb-2">
                        <div class="p-3 rounded-xl bg-white/15">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </div>
                    </div>
                    <p class="text-white/85 text-sm mb-1" data-translate>เปิดใช้งาน</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['active']) }}</p>
                </div>
            </div>

            <!-- Featured Hotels -->
            <div class="relative overflow-hidden rounded-xl p-6 text-white transform transition-all bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative">
                    <div class="flex items-center justify-between mb-2">
                        <div class="p-3 rounded-xl bg-white/15">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/>
                            </svg>
                        </div>
                    </div>
                    <p class="text-white/85 text-sm mb-1" data-translate>แนะนำ</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['featured']) }}</p>
                </div>
            </div>

            <!-- Total Rooms -->
            <div class="relative overflow-hidden rounded-xl p-6 text-white transform transition-all bg-tr-navy">
                <div class="bg-black/10 absolute inset-0"></div>
                <div class="relative">
                    <div class="flex items-center justify-between mb-2">
                        <div class="p-3 rounded-xl bg-white/15">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/>
                            </svg>
                        </div>
                    </div>
                    <p class="text-white/85 text-sm mb-1" data-translate>ห้องทั้งหมด</p>
                    <p class="text-3xl font-bold">{{ number_format($stats['total_rooms']) }}</p>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="rounded-xl border border-tr-border p-6 mb-6 bg-tr-surface">
            <form method="GET" action="{{ route('admin.hotels.index') }}">
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <!-- Search -->
                    <div class="relative md:col-span-2">
                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                            <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                        <input type="text"
                               name="search"
                               value="{{ request('search') }}"
                               class="w-full pl-12 pr-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                               placeholder="ค้นหา..."
                               data-translate-placeholder>
                    </div>

                    <!-- Type Filter -->
                    <div class="relative">
                        <select name="type"
                                class="w-full px-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all appearance-none">
                            <option value="" data-translate>ประเภททั้งหมด</option>
                            <option value="hotel" {{ request('type') == 'hotel' ? 'selected' : '' }} data-translate>โรงแรม</option>
                            <option value="resort" {{ request('type') == 'resort' ? 'selected' : '' }} data-translate>รีสอร์ท</option>
                            <option value="hostel" {{ request('type') == 'hostel' ? 'selected' : '' }} data-translate>โฮสเทล</option>
                            <option value="villa" {{ request('type') == 'villa' ? 'selected' : '' }} data-translate>วิลล่า</option>
                        </select>
                    </div>

                    <!-- Status Filter -->
                    <div class="relative">
                        <select name="status"
                                class="w-full px-4 py-3 rounded-xl border-2 border-tr-field focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all appearance-none">
                            <option value="" data-translate>สถานะทั้งหมด</option>
                            <option value="active" {{ request('status') == 'active' ? 'selected' : '' }} data-translate>เปิดใช้งาน</option>
                            <option value="inactive" {{ request('status') == 'inactive' ? 'selected' : '' }} data-translate>ปิดใช้งาน</option>
                        </select>
                    </div>

                    <!-- Search Button -->
                    <button type="submit"
                            class="px-6 py-3 text-white font-semibold rounded-xl transition-all transform flex items-center justify-center bg-tr-success-fill">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <span data-translate>ค้นหา</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Hotels Table -->
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            <div class="px-8 py-6 bg-tr-navy">
                <h2 class="text-2xl font-bold text-white" data-translate>รายการโรงแรม</h2>
            </div>

            <div class="p-6">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead class="bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>รูปภาพ</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ชื่อโรงแรม</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ที่ตั้ง</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ประเภท</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>คะแนน</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>ห้องพัก</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase" data-translate>สถานะ</th>
                                <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase" data-translate>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line bg-tr-surface">
                            @forelse($hotels as $hotel)
                                <tr class="hover:bg-tr-sunken transition-colors">
                                    <!-- Image -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="w-20 h-16 rounded-lg overflow-hidden">
                                            <img src="{{ $hotel->main_image_url }}" alt="{{ $hotel->name }}"
                                                 class="w-full h-full object-cover">
                                        </div>
                                    </td>

                                    <!-- Name -->
                                    <td class="px-6 py-4">
                                        <div class="flex flex-col">
                                            <span class="text-sm font-semibold text-tr-ink">{{ $hotel->name }}</span>
                                            <div class="flex items-center mt-1 space-x-2">
                                                @if($hotel->is_featured)
                                                    <span class="inline-flex px-2 py-1 text-white text-xs font-bold rounded-lg bg-tr-navy">
                                                        ⭐ <span class="ml-1" data-translate>แนะนำ</span>
                                                    </span>
                                                @endif
                                                @if($hotel->star_rating)
                                                    <div class="flex items-center">
                                                        @for($i = 0; $i < $hotel->star_rating; $i++)
                                                            <svg class="w-4 h-4 text-tr-warning fill-current" viewBox="0 0 20 20">
                                                                <path d="M10 15l-5.878 3.09 1.123-6.545L.489 6.91l6.572-.955L10 0l2.939 5.955 6.572.955-4.756 4.635 1.123 6.545z"/>
                                                            </svg>
                                                        @endfor
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Location -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <svg class="w-4 h-4 text-tr-muted mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            </svg>
                                            <span class="text-sm text-tr-ink">{{ $hotel->city }}</span>
                                        </div>
                                    </td>

                                    <!-- Type -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex px-3 py-1 text-tr-success rounded-full text-xs font-semibold bg-tr-success-soft">
                                            {{ ucfirst($hotel->type) }}
                                        </span>
                                    </td>

                                    <!-- Rating -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($hotel->rating > 0)
                                            <div class="flex items-center">
                                                <span class="inline-flex px-3 py-1 text-tr-info rounded-full text-xs font-semibold bg-tr-info-soft">
                                                    {{ number_format($hotel->rating, 1) }}
                                                </span>
                                                <span class="ml-2 text-xs text-tr-muted">({{ $hotel->review_count }})</span>
                                            </div>
                                        @else
                                            <span class="text-xs text-tr-muted" data-translate>ไม่มีรีวิว</span>
                                        @endif
                                    </td>

                                    <!-- Rooms -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex flex-col">
                                            <span class="text-sm font-semibold text-tr-ink">{{ $hotel->roomTypes->count() }} <span data-translate>ประเภท</span></span>
                                            <span class="text-xs text-tr-muted">({{ $hotel->roomTypes->sum('total_rooms') }} <span data-translate>ห้อง</span>)</span>
                                        </div>
                                    </td>

                                    <!-- Status -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <label class="relative inline-flex items-center cursor-pointer">
                                            <input type="checkbox"
                                                   class="sr-only peer"
                                                   id="status{{ $hotel->id }}"
                                                   {{ $hotel->is_active ? 'checked' : '' }}
                                                   onchange="toggleStatus({{ $hotel->id }})">
                                            <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:left-[4px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all bg-tr-sunken"></div>
                                        </label>
                                    </td>

                                    <!-- Actions -->
                                    <td class="px-6 py-4 whitespace-nowrap text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <a href="{{ route('admin.hotels.show', $hotel->id) }}"
                                               class="p-2 text-tr-info rounded-lg hover:bg-tr-info-soft transition-colors bg-tr-info-soft"
                                               title="ดู">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                </svg>
                                            </a>
                                            <a href="{{ route('admin.hotels.edit', $hotel->id) }}"
                                               class="p-2 text-tr-warning rounded-lg hover:bg-tr-warning-soft transition-colors bg-tr-warning-soft"
                                               title="แก้ไข">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                </svg>
                                            </a>
                                            <a href="{{ route('admin.hotels.rooms.index', $hotel->id) }}"
                                               class="p-2 text-tr-success rounded-lg hover:bg-tr-success-soft transition-colors bg-tr-success-soft"
                                               title="ห้องพัก">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/>
                                                </svg>
                                            </a>
                                            <button onclick="deleteHotel({{ $hotel->id }})"
                                                    class="p-2 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition-colors bg-tr-danger-soft"
                                                    title="ลบ">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-6 py-12 text-center">
                                        <div class="flex flex-col items-center justify-center">
                                            <div class="w-16 h-16 rounded-full flex items-center justify-center mb-4 bg-tr-sunken">
                                                <svg class="w-8 h-8 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                                                </svg>
                                            </div>
                                            <p class="text-tr-muted text-lg font-medium" data-translate>ไม่พบข้อมูลโรงแรม</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="mt-6">
                    {{ $hotels->links('components.royal.pagination') }}
                </div>
            </div>
        </div>

    </div>
</div>


@push('scripts')
<script>
function toggleStatus(hotelId) {
    if (confirm('คุณต้องการเปลี่ยนสถานะโรงแรมนี้?')) {
        fetch(`/admin/hotels/${hotelId}/toggle-status`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            }
        });
    } else {
        location.reload();
    }
}

function deleteHotel(hotelId) {
    if (confirm('คุณแน่ใจหรือว่าต้องการลบโรงแรมนี้? การกระทำนี้ไม่สามารถย้อนกลับได้')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = `/admin/hotels/${hotelId}`;
        form.innerHTML = `
            @csrf
            @method('DELETE')
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>
@endpush
@endsection
