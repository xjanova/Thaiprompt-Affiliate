@extends('layouts.admin-royal')

@section('title', 'จัดการโปรโมชั่นพิเศษ')

@section('content')
<x-royal.page-header title="โปรโมชั่นพิเศษ" icon="fa-tags">
    <a href="{{ route('admin.hotels.special-offers.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างโปรโมชั่น</a>
</x-royal.page-header>

<div class="grid grid-cols-2 xl:grid-cols-3 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="โปรโมชั่นทั้งหมด" :value="number_format($stats['total'])" icon="fa-tags" />
    <x-royal.kpi label="เปิดใช้งาน" :value="number_format($stats['active'])" icon="fa-circle-check" tone="success" />
    <x-royal.kpi label="หมดอายุ" :value="number_format($stats['expired'])" icon="fa-hourglass-end" tone="warning" />
</div>

<div class="tr-card mb-5">
    <form method="GET" class="tr-filter md:grid-cols-[minmax(0,1fr)_280px_200px_auto]">
        <div>
            <label class="tr-label" for="so-search">ค้นหา</label>
            <input type="text" id="so-search" name="search" value="{{ request('search') }}" class="tr-input" placeholder="ชื่อ โค้ด หรือคำอธิบาย...">
        </div>
        <div>
            <label class="tr-label" for="so-hotel">โรงแรม</label>
            <select id="so-hotel" name="hotel_id" class="tr-select">
                <option value="">ทุกโรงแรม</option>
                @foreach($hotels as $hotel)
                    <option value="{{ $hotel->id }}" @selected(request('hotel_id') == $hotel->id)>{{ $hotel->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="tr-label" for="so-status">สถานะ</label>
            <select id="so-status" name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="active" @selected(request('status') === 'active')>เปิดใช้งาน</option>
                <option value="inactive" @selected(request('status') === 'inactive')>ปิดใช้งาน</option>
            </select>
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
    </form>
</div>

<x-royal.card flush class="overflow-hidden">
    @if($offers->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ชื่อ</th><th>โรงแรม</th><th>ส่วนลด</th><th>ระยะเวลา</th><th>สถานะ</th><th class="act">การจัดการ</th></tr></thead>
                <tbody>
                    @foreach($offers as $offer)
                        <tr>
                            <td data-label="ชื่อ"><span><b>{{ $offer->name }}</b><span class="sub"><span class="tr-code">{{ $offer->code }}</span></span></span></td>
                            <td data-label="โรงแรม">@if($offer->hotel)<a href="{{ route('admin.hotels.show', $offer->hotel_id) }}" class="tr-link">{{ $offer->hotel->name }}</a>@else - @endif</td>
                            <td data-label="ส่วนลด"><b>@include('admin.hotels.special-offers._value')</b></td>
                            <td data-label="ระยะเวลา"><span>{{ $offer->valid_from->format('d/m/Y') }}<span class="sub">ถึง {{ $offer->valid_until->format('d/m/Y') }}</span></span></td>
                            <td data-label="สถานะ">
                                <span>
                                    <x-royal.status :value="$offer->is_active ? 'active' : 'inactive'" :label="$offer->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                                    @if($offer->is_featured)<span class="tr-pill">แนะนำ</span>@endif
                                </span>
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.hotels.special-offers.show', $offer->id) }}" class="tr-btn tr-btn-sm" title="ดู" aria-label="ดู"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                <a href="{{ route('admin.hotels.special-offers.edit', $offer->id) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                <form action="{{ route('admin.hotels.special-offers.destroy', $offer->id) }}" method="POST" class="inline" data-confirm="ยืนยันการลบ?" data-confirm-tone="danger" data-confirm-ok="ลบ">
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
        <x-royal.empty title="ยังไม่มีโปรโมชั่น" icon="fa-tags" />
    @endif
</x-royal.card>

@if($offers->hasPages())
    <div class="mt-5">{{ $offers->links('components.royal.pagination') }}</div>
@endif
@endsection
