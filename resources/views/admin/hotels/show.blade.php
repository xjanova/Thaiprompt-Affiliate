@extends('layouts.admin-royal')

@section('title', 'รายละเอียดโรงแรม - ' . $hotel->name)

@section('content')
<x-royal.page-header :title="$hotel->name" icon="fa-hotel" :sub="trim($hotel->city.', '.$hotel->state, ', ')" :back="route('admin.hotels.index')">
    <a href="{{ route('admin.hotels.edit', $hotel->id) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
    <a href="{{ route('hotels.show', $hotel->slug) }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> ดูหน้าเว็บ</a>
</x-royal.page-header>

<x-royal.stats class="mb-4 md:mb-5" :items="[
    ['label' => 'จำนวนการดู', 'value' => number_format($hotel->view_count ?? 0), 'icon' => 'fa-eye'],
    ['label' => 'จำนวนการจอง', 'value' => number_format($hotel->bookings->count()), 'icon' => 'fa-calendar-check', 'tone' => 'info'],
    ['label' => 'รายได้รวม', 'value' => '฿'.number_format($hotel->bookings->where('status', 'completed')->sum('total_amount')), 'icon' => 'fa-coins', 'tone' => 'success'],
    ['label' => 'คะแนนรีวิว', 'value' => number_format($hotel->rating, 1).'/5.0', 'icon' => 'fa-star', 'note' => $hotel->reviews->count().' รีวิว', 'tone' => 'warning'],
]" />

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        @if($hotel->main_image || ($hotel->gallery_images && count($hotel->gallery_images) > 0))
            <x-royal.card title="รูปภาพ" icon="fa-images">
                @if($hotel->main_image)
                    <img src="{{ $hotel->main_image_url }}" alt="{{ $hotel->name }}" class="w-full max-h-96 object-cover rounded-lg">
                @endif
                @if($hotel->gallery_images && count($hotel->gallery_images) > 0)
                    <p class="tr-label mt-4">แกลเลอรี่ ({{ count($hotel->gallery_images) }} รูป)</p>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        @foreach($hotel->gallery_images as $image)
                            <img src="{{ Storage::url($image) }}" alt="รูปในแกลเลอรี่" loading="lazy" class="w-full h-32 object-cover rounded-lg">
                        @endforeach
                    </div>
                @endif
            </x-royal.card>
        @endif

        <x-royal.card title="รายละเอียด" icon="fa-align-left">
            <p class="m-0 whitespace-pre-line">{{ $hotel->description ?: 'ยังไม่มีรายละเอียด' }}</p>
        </x-royal.card>

        <x-royal.card :title="'ห้องพัก ('.$hotel->roomTypes->count().' ประเภท)'" icon="fa-bed" flush class="overflow-hidden">
            <x-slot:actions>
                <a href="{{ route('admin.hotels.rooms.create', $hotel->id) }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มห้องพัก</a>
            </x-slot:actions>
            @if($hotel->roomTypes->count() > 0)
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>ห้อง</th><th class="num">ราคา</th><th>จำนวน</th><th>สถานะ</th><th class="act">การจัดการ</th></tr></thead>
                        <tbody>
                            @foreach($hotel->roomTypes as $room)
                                <tr>
                                    <td data-label="ห้อง">
                                        <div class="flex items-center gap-3">
                                            @if($room->main_image)
                                                <img src="{{ $room->main_image_url }}" alt="" loading="lazy" class="flex-none w-14 h-14 rounded-lg object-cover">
                                            @else
                                                <span class="flex-none w-14 h-14 rounded-lg flex items-center justify-center bg-tr-sunken text-tr-muted"><i class="fas fa-bed" aria-hidden="true"></i></span>
                                            @endif
                                            <span><b class="block">{{ $room->name }}</b><span class="sub">{{ $room->size_sqm }} ตร.ม.</span></span>
                                        </div>
                                    </td>
                                    <td class="num" data-label="ราคา">
                                        <span>฿{{ number_format($room->base_price) }}
                                            @if($room->weekend_price)<span class="sub">วันหยุด: ฿{{ number_format($room->weekend_price) }}</span>@endif
                                        </span>
                                    </td>
                                    <td data-label="จำนวน">{{ $room->total_rooms }} ห้อง</td>
                                    <td data-label="สถานะ"><x-royal.status :value="$room->is_active ? 'active' : 'inactive'" :label="$room->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" /></td>
                                    <td class="act">
                                        <a href="{{ route('admin.hotels.rooms.show', [$hotel->id, $room->id]) }}" class="tr-btn tr-btn-sm" title="ดู" aria-label="ดู"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                        <a href="{{ route('admin.hotels.rooms.edit', [$hotel->id, $room->id]) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-royal.empty title="ยังไม่มีห้องพัก" icon="fa-bed" />
            @endif
        </x-royal.card>

        <x-royal.card title="สิ่งอำนวยความสะดวก" icon="fa-bell-concierge">
            @if($hotel->facilities->count() > 0)
                <div class="flex flex-wrap gap-2">
                    @foreach($hotel->facilities as $facility)
                        <span class="tr-pill">{{ $facility->name }}</span>
                    @endforeach
                </div>
            @else
                <p class="tr-hint m-0">ยังไม่ได้เพิ่มสิ่งอำนวยความสะดวก</p>
            @endif
        </x-royal.card>
    </div>

    <div class="grid gap-5 min-w-0">
        <x-royal.card title="การตั้งค่า" icon="fa-gear">
            <div class="grid gap-3 mb-4">
                <div class="flex items-center justify-between gap-3">
                    <span>สถานะโรงแรม</span>
                    <form method="POST" action="{{ route('admin.hotels.toggle-status', $hotel->id) }}" data-confirm="คุณต้องการเปลี่ยนสถานะโรงแรมนี้หรือไม่?">
                        @csrf
                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas {{ $hotel->is_active ? 'fa-toggle-on text-tr-success' : 'fa-toggle-off text-tr-muted' }}" aria-hidden="true"></i> {{ $hotel->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}</button>
                    </form>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <span>แนะนำพิเศษ</span>
                    <form method="POST" action="{{ route('admin.hotels.toggle-featured', $hotel->id) }}">
                        @csrf
                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas {{ $hotel->is_featured ? 'fa-toggle-on text-tr-success' : 'fa-toggle-off text-tr-muted' }}" aria-hidden="true"></i> {{ $hotel->is_featured ? 'แนะนำอยู่' : 'ไม่ได้แนะนำ' }}</button>
                    </form>
                </div>
            </div>
            <dl class="tr-dl">
                <div><dt>ระดับดาว</dt><dd>@if($hotel->star_rating)@for($i = 1; $i <= $hotel->star_rating; $i++)<i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i>@endfor <span class="tr-sr">{{ $hotel->star_rating }} ดาว</span>@else - @endif</dd></div>
                <div><dt>ค่าคอมมิชชั่น</dt><dd>{{ $hotel->commission_rate }}%</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="ที่อยู่" icon="fa-location-dot">
            <p class="m-0">{{ $hotel->address }}</p>
            <p class="m-0">{{ $hotel->city }}</p>
            <p class="m-0">{{ $hotel->state }} {{ $hotel->postal_code }}</p>
            <p class="m-0">{{ $hotel->country }}</p>
        </x-royal.card>

        <x-royal.card title="ติดต่อ" icon="fa-phone">
            <dl class="tr-dl">
                <div><dt>โทรศัพท์</dt><dd>{{ $hotel->phone ?: '-' }}</dd></div>
                <div><dt>อีเมล</dt><dd class="break-all">{{ $hotel->email ?: '-' }}</dd></div>
                <div><dt>เว็บไซต์</dt><dd class="break-all">@if($hotel->website && preg_match('#^https?://#i', $hotel->website))<a href="{{ $hotel->website }}" target="_blank" rel="noopener" class="tr-link">{{ $hotel->website }}</a>@else {{ $hotel->website ?: '-' }} @endif</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="นโยบาย" icon="fa-file-contract">
            <dl class="tr-dl">
                <div><dt>เช็คอิน</dt><dd>{{ $hotel->check_in_time?->format('H:i') ?? '-' }}</dd></div>
                <div><dt>เช็คเอาท์</dt><dd>{{ $hotel->check_out_time?->format('H:i') ?? '-' }}</dd></div>
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection
