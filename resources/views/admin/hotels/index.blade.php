@extends('layouts.admin-royal')

@section('title', 'จัดการโรงแรม')

@section('content')
<x-royal.page-header title="จัดการโรงแรม" icon="fa-hotel" sub="ระบบจัดการโรงแรมและที่พัก">
    <a href="{{ route('admin.hotels.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มโรงแรมใหม่</a>
</x-royal.page-header>

<div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="โรงแรมทั้งหมด" :value="number_format($stats['total'])" icon="fa-hotel" />
    <x-royal.kpi label="เปิดใช้งาน" :value="number_format($stats['active'])" icon="fa-circle-check" tone="success" />
    <x-royal.kpi label="แนะนำ" :value="number_format($stats['featured'])" icon="fa-star" tone="warning" />
    <x-royal.kpi label="ห้องทั้งหมด" :value="number_format($stats['total_rooms'])" icon="fa-bed" tone="info" />
</div>

<div class="tr-card mb-5">
    <form method="GET" action="{{ route('admin.hotels.index') }}" class="tr-filter md:grid-cols-[minmax(0,1fr)_220px_220px_auto]">
        <div>
            <label class="tr-label" for="ht-search">ค้นหา</label>
            <input type="text" id="ht-search" name="search" value="{{ request('search') }}" placeholder="ชื่อโรงแรม เมือง หรือที่อยู่..." class="tr-input">
        </div>
        <div>
            <label class="tr-label" for="ht-type">ประเภท</label>
            <select id="ht-type" name="type" class="tr-select">
                <option value="">ประเภททั้งหมด</option>
                @foreach(['hotel' => 'โรงแรม', 'resort' => 'รีสอร์ท', 'hostel' => 'โฮสเทล', 'apartment' => 'อพาร์ทเมนท์', 'villa' => 'วิลล่า', 'guesthouse' => 'เกสต์เฮาส์'] as $value => $text)
                    <option value="{{ $value }}" @selected(request('type') === $value)>{{ $text }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="tr-label" for="ht-status">สถานะ</label>
            <select id="ht-status" name="status" class="tr-select">
                <option value="">สถานะทั้งหมด</option>
                <option value="active" @selected(request('status') === 'active')>เปิดใช้งาน</option>
                <option value="inactive" @selected(request('status') === 'inactive')>ปิดใช้งาน</option>
            </select>
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
    </form>
</div>

<x-royal.card title="รายการโรงแรม" icon="fa-list" flush class="overflow-hidden">
    @if($hotels->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>โรงแรม</th><th>ที่ตั้ง</th><th>ประเภท</th><th>คะแนน</th><th>ห้องพัก</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($hotels as $hotel)
                        <tr>
                            <td data-label="โรงแรม">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $hotel->main_image_url }}" alt="" loading="lazy" class="flex-none w-14 h-14 rounded-lg object-cover border border-tr-border">
                                    <span>
                                        <b class="block">{{ $hotel->name }}</b>
                                        @if($hotel->star_rating)
                                            <span class="sub" aria-label="{{ $hotel->star_rating }} ดาว">@for($i = 0; $i < $hotel->star_rating; $i++)<i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i>@endfor</span>
                                        @endif
                                        @if($hotel->is_featured)<span class="tr-pill">แนะนำ</span>@endif
                                    </span>
                                </div>
                            </td>
                            <td data-label="ที่ตั้ง">{{ $hotel->city }}</td>
                            <td data-label="ประเภท">{{ ucfirst($hotel->type) }}</td>
                            <td data-label="คะแนน">
                                @if($hotel->rating > 0)
                                    <span><b>{{ number_format($hotel->rating, 1) }}</b> <span class="text-tr-muted">({{ $hotel->review_count }})</span></span>
                                @else
                                    <span class="text-tr-muted">ไม่มีรีวิว</span>
                                @endif
                            </td>
                            <td data-label="ห้องพัก"><span>{{ $hotel->roomTypes->count() }} ประเภท <span class="text-tr-muted">({{ $hotel->roomTypes->sum('total_rooms') }} ห้อง)</span></span></td>
                            <td data-label="สถานะ">
                                <form method="POST" action="{{ route('admin.hotels.toggle-status', $hotel->id) }}" data-confirm="คุณต้องการเปลี่ยนสถานะโรงแรมนี้?">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm" title="กดเพื่อ{{ $hotel->is_active ? 'ปิด' : 'เปิด' }}ใช้งาน">
                                        <i class="fas {{ $hotel->is_active ? 'fa-toggle-on text-tr-success' : 'fa-toggle-off text-tr-muted' }}" aria-hidden="true"></i>
                                        {{ $hotel->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}
                                    </button>
                                </form>
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.hotels.show', $hotel->id) }}" class="tr-btn tr-btn-sm" title="ดู" aria-label="ดู"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                <a href="{{ route('admin.hotels.edit', $hotel->id) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                <a href="{{ route('admin.hotels.rooms.index', $hotel->id) }}" class="tr-btn tr-btn-sm" title="ห้องพัก" aria-label="ห้องพัก"><i class="fas fa-bed" aria-hidden="true"></i></a>
                                <form method="POST" action="{{ route('admin.hotels.destroy', $hotel->id) }}" class="inline"
                                      data-confirm="คุณแน่ใจหรือว่าต้องการลบโรงแรมนี้? การกระทำนี้ไม่สามารถย้อนกลับได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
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
        <x-royal.empty title="ไม่พบข้อมูลโรงแรม" icon="fa-hotel" />
    @endif
</x-royal.card>

@if($hotels->hasPages())
    <div class="mt-5">{{ $hotels->links('components.royal.pagination') }}</div>
@endif
@endsection
