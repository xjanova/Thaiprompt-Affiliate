@extends('layouts.admin-v3')

@section('title', 'จัดการโปรโมชั่นพิเศษ')

@section('content')
<div class="">
    <!-- Header -->
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-tr-ink">
            <i class="fas fa-tags text-tr-info mr-2"></i>
            โปรโมชั่นพิเศษ
        </h1>
        <a href="{{ route('admin.hotels.special-offers.create') }}"
           class="px-6 py-3 rounded-lg font-medium transition bg-tr-primary text-tr-on-primary">
            <i class="fas fa-plus mr-2"></i>สร้างโปรโมชั่น
        </a>
    </div>

    <!-- Table -->
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-info-soft">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">ชื่อ</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">โรงแรม/ห้องพัก</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">ส่วนลด</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">ระยะเวลา</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">สถานะ</th>
                        <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase tracking-wider">การจัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @forelse($offers as $offer)
                        <tr class="hover:bg-tr-sunken transition">
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-tr-ink">{{ $offer->name }}</div>
                                <div class="text-sm text-tr-muted">{{ $offer->code }}</div>
                            </td>
                            <td class="px-6 py-4">
                                @if($offer->hotel)
                                    <a href="{{ route('admin.hotels.show', $offer->hotel_id) }}"
                                       class="text-tr-info hover:underline text-sm">
                                        {{ $offer->hotel->name }}
                                    </a>
                                @elseif($offer->roomType)
                                    <div class="text-sm text-tr-ink">{{ $offer->roomType->hotel->name }}</div>
                                    <div class="text-sm text-tr-muted">{{ $offer->roomType->name }}</div>
                                @else
                                    <span class="text-sm text-tr-muted">ทุกโรงแรม</span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <span class="text-sm font-semibold text-tr-success">
                                    @if($offer->discount_type == 'percentage')
                                        {{ $offer->discount_value }}%
                                    @else
                                        ฿{{ number_format($offer->discount_value) }}
                                    @endif
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm text-tr-ink">{{ $offer->valid_from->format('d/m/Y') }}</div>
                                <div class="text-sm text-tr-muted">ถึง {{ $offer->valid_until->format('d/m/Y') }}</div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex flex-wrap gap-2">
                                    @if($offer->is_active)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                            เปิดใช้งาน
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-ink bg-tr-sunken">
                                            ปิดใช้งาน
                                        </span>
                                    @endif
                                    @if($offer->is_featured)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-warning bg-tr-warning-soft">
                                            แนะนำ
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end space-x-2">
                                    <a href="{{ route('admin.hotels.special-offers.edit', $offer->id) }}"
                                       class="px-3 py-2 hover:bg-tr-primary-hover rounded-lg transition text-sm bg-tr-primary text-tr-on-primary">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form action="{{ route('admin.hotels.special-offers.destroy', $offer->id) }}" method="POST" class="inline"
                                          onsubmit="return confirm('ยืนยันการลบ?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="px-3 py-2 hover:opacity-90 text-white rounded-lg transition text-sm bg-tr-danger-fill">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-tr-muted">
                                <i class="fas fa-inbox text-4xl mb-3"></i>
                                <p>ยังไม่มีโปรโมชั่น</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($offers->hasPages())
            <div class="px-6 py-4 border-t border-tr-border bg-tr-sunken">
                {{ $offers->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
