@extends('layouts.admin-royal')

@section('title', 'จัดการห้องพัก - ' . $hotel->name)

@section('content')
<x-royal.page-header title="จัดการห้องพัก" icon="fa-bed" :sub="$hotel->name.($hotel->city ? ' · '.$hotel->city : '')" :back="route('admin.hotels.index')">
    <a href="{{ route('admin.hotels.show', $hotel->id) }}" class="tr-btn"><i class="fas fa-hotel" aria-hidden="true"></i> ดูโรงแรม</a>
    <a href="{{ route('admin.hotels.rooms.create', $hotel->id) }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มห้องพัก</a>
</x-royal.page-header>

<x-royal.card flush class="overflow-hidden">
    @if($roomTypes->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ห้อง</th><th>ขนาด</th><th>ผู้เข้าพัก</th><th class="num">ราคา</th><th class="num">จำนวน</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($roomTypes as $room)
                        <tr>
                            <td data-label="ห้อง">
                                <div class="flex items-center gap-3">
                                    @if($room->main_image)
                                        <img src="{{ $room->main_image_url }}" alt="" loading="lazy" class="flex-none w-14 h-14 rounded-lg object-cover border border-tr-border">
                                    @else
                                        <span class="flex-none w-14 h-14 rounded-lg flex items-center justify-center bg-tr-sunken text-tr-muted"><i class="fas fa-bed" aria-hidden="true"></i></span>
                                    @endif
                                    <span>
                                        <b class="block">{{ $room->name }}</b>
                                        @if($room->is_popular)<span class="tr-pill">ยอดนิยม</span>@endif
                                        @if($room->view_type)<span class="sub">วิว: {{ ucfirst($room->view_type) }}</span>@endif
                                    </span>
                                </div>
                            </td>
                            <td data-label="ขนาด">{{ $room->size_sqm ? $room->size_sqm.' ตร.ม.' : '-' }}</td>
                            <td data-label="ผู้เข้าพัก">{{ $room->max_adults }} ผู้ใหญ่ · {{ $room->max_children }} เด็ก</td>
                            <td class="num" data-label="ราคา">
                                <span>฿{{ number_format($room->base_price) }}@if($room->weekend_price)<span class="sub">วันหยุด: ฿{{ number_format($room->weekend_price) }}</span>@endif</span>
                            </td>
                            <td class="num" data-label="จำนวน">{{ $room->total_rooms }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$room->is_active ? 'active' : 'inactive'" :label="$room->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" /></td>
                            <td class="act">
                                <a href="{{ route('admin.hotels.rooms.show', [$hotel->id, $room->id]) }}" class="tr-btn tr-btn-sm" title="ดู" aria-label="ดู"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                <a href="{{ route('admin.hotels.rooms.edit', [$hotel->id, $room->id]) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                <a href="{{ route('admin.hotels.rooms.availability', [$hotel->id, $room->id]) }}" class="tr-btn tr-btn-sm" title="ปฏิทิน" aria-label="ปฏิทิน"><i class="fas fa-calendar-days" aria-hidden="true"></i></a>
                                <form action="{{ route('admin.hotels.rooms.destroy', [$hotel->id, $room->id]) }}" method="POST" class="inline" data-confirm="คุณแน่ใจหรือว่าต้องการลบห้องพักนี้? การกระทำนี้ไม่สามารถย้อนกลับได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-royal.empty title="ยังไม่มีห้องพัก กรุณาเพิ่มห้องพัก" icon="fa-bed" />
    @endif
</x-royal.card>

@if($roomTypes->hasPages())
    <div class="mt-5">{{ $roomTypes->links('components.royal.pagination') }}</div>
@endif
@endsection
