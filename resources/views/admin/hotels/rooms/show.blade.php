@extends('layouts.admin-royal')

@section('title', 'รายละเอียดห้องพัก - ' . $roomType->name)

@section('content')
<x-royal.page-header :title="$roomType->name" icon="fa-bed" :sub="$hotel->name" :back="route('admin.hotels.rooms.index', $hotel->id)">
    <a href="{{ route('admin.hotels.rooms.edit', [$hotel->id, $roomType->id]) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
    <a href="{{ route('admin.hotels.rooms.availability', [$hotel->id, $roomType->id]) }}" class="tr-btn"><i class="fas fa-calendar-days" aria-hidden="true"></i> จัดการปฏิทิน</a>
    <form action="{{ route('admin.hotels.rooms.destroy', [$hotel->id, $roomType->id]) }}" method="POST" data-confirm="คุณแน่ใจหรือว่าต้องการลบห้องพักนี้? การกระทำนี้ไม่สามารถย้อนกลับได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบห้องพัก</button>
    </form>
</x-royal.page-header>

<x-royal.stats class="mb-4 md:mb-5" :items="[
    ['label' => 'จำนวนห้องทั้งหมด', 'value' => number_format($roomType->total_rooms), 'icon' => 'fa-door-closed'],
    ['label' => 'ผู้เข้าพักสูงสุด', 'value' => $roomType->max_occupancy, 'icon' => 'fa-users', 'tone' => 'info'],
    ['label' => 'การจองทั้งหมด', 'value' => number_format($stats['total_bookings']), 'icon' => 'fa-calendar-check', 'tone' => 'success'],
    ['label' => 'รายได้ที่ชำระแล้ว', 'value' => '฿'.number_format($stats['total_revenue']), 'icon' => 'fa-coins', 'tone' => 'success'],
]" />

@php($hasMedia = $roomType->main_image || $roomType->gallery_images || $roomType->description || $roomType->amenities)
<div class="grid xl:grid-cols-3 gap-5 items-start">
    @if($hasMedia)
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        @if($roomType->main_image || $roomType->gallery_images)
            <x-royal.card title="รูปภาพห้องพัก" icon="fa-images">
                @if($roomType->main_image)
                    <img src="{{ $roomType->main_image_url }}" alt="{{ $roomType->name }}" class="w-full max-h-96 object-cover rounded-lg">
                @endif
                @if($roomType->gallery_images)
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-3">
                        @foreach($roomType->gallery_images as $image)
                            <img src="{{ Storage::url($image) }}" alt="รูปในแกลเลอรี่" loading="lazy" class="w-full h-32 object-cover rounded-lg">
                        @endforeach
                    </div>
                @endif
            </x-royal.card>
        @endif

        @if($roomType->description)
            <x-royal.card title="คำอธิบาย" icon="fa-align-left">
                <p class="m-0 whitespace-pre-line">{{ $roomType->description }}</p>
            </x-royal.card>
        @endif

        @if($roomType->amenities)
            <x-royal.card title="สิ่งอำนวยความสะดวก" icon="fa-bell-concierge">
                <div class="flex flex-wrap gap-2">
                    @foreach($roomType->amenities as $amenity)
                        <span class="tr-pill">{{ $amenity }}</span>
                    @endforeach
                </div>
            </x-royal.card>
        @endif
    </div>
    @endif

    <div class="grid gap-5 min-w-0 {{ $hasMedia ? '' : 'xl:col-span-3 md:grid-cols-3 items-start' }}">
        <x-royal.card title="ข้อมูลห้องพัก" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>สถานะห้อง</dt><dd><x-royal.status :value="$roomType->is_active ? 'active' : 'inactive'" :label="$roomType->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />@if($roomType->is_popular) <span class="tr-pill">ห้องยอดนิยม</span>@endif</dd></div>
                <div><dt>ขนาดห้อง</dt><dd>{{ $roomType->size_sqm ? $roomType->size_sqm.' ตร.ม.' : '-' }}</dd></div>
                <div><dt>ผู้ใหญ่สูงสุด</dt><dd>{{ $roomType->max_adults }} คน</dd></div>
                <div><dt>เด็กสูงสุด</dt><dd>{{ $roomType->max_children }} คน</dd></div>
                @if($roomType->view_type)<div><dt>ประเภทวิว</dt><dd>{{ ucfirst($roomType->view_type) }}</dd></div>@endif
                @if($roomType->bed_types)
                    <div><dt>ประเภทเตียง</dt><dd>{{ collect($roomType->bed_types)->map(fn ($b) => is_array($b) ? ($b['type'] ?? '').' × '.($b['count'] ?? 1) : $b)->implode(', ') }}</dd></div>
                @endif
            </dl>
        </x-royal.card>

        <x-royal.card title="ราคา" icon="fa-tag">
            <dl class="tr-dl">
                <div><dt>ราคาปกติ/คืน</dt><dd class="tr-num">฿{{ number_format($roomType->base_price) }}</dd></div>
                @if($roomType->weekend_price)<div><dt>ราคาวันหยุด/คืน</dt><dd class="tr-num">฿{{ number_format($roomType->weekend_price) }}</dd></div>@endif
            </dl>
        </x-royal.card>

        <x-royal.card title="ข้อมูลเวลา" icon="fa-clock">
            <dl class="tr-dl">
                <div><dt>สร้างเมื่อ</dt><dd>{{ $roomType->created_at->format('d/m/Y H:i') }}</dd></div>
                <div><dt>อัพเดทล่าสุด</dt><dd>{{ $roomType->updated_at->format('d/m/Y H:i') }}</dd></div>
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection
