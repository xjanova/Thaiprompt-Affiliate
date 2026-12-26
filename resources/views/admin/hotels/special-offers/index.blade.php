@extends('layouts.admin-royal')

@section('title', 'จัดการโปรโมชั่นพิเศษ')

@section('content')
<x-royal.page-header title="โปรโมชั่นพิเศษ" icon="fa-tags" sub="ส่วนลดและโค้ดโปรโมชั่นของโรงแรม">
    <a href="{{ route('admin.hotels.special-offers.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างโปรโมชั่น</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">

<x-royal.stats :items="[
    ['label' => 'โปรโมชั่นทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-tags'],
    ['label' => 'เปิดใช้งาน', 'value' => number_format($stats['active']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ['label' => 'หมดอายุ', 'value' => number_format($stats['expired']), 'icon' => 'fa-hourglass-end', 'tone' => 'warning'],
]" />

<section class="tr-card">
    <x-royal.tabs label="สถานะโปรโมชั่น" :items="[
        ['label' => 'ทั้งหมด', 'href' => route('admin.hotels.special-offers.index'), 'active' => ! request()->filled('status'), 'count' => $stats['total'], 'icon' => 'fa-list'],
        ['label' => 'เปิดใช้งาน', 'href' => route('admin.hotels.special-offers.index', ['status' => 'active']), 'active' => request('status') === 'active', 'count' => $stats['active'], 'icon' => 'fa-circle-check'],
        ['label' => 'ปิดใช้งาน', 'href' => route('admin.hotels.special-offers.index', ['status' => 'inactive']), 'active' => request('status') === 'inactive', 'count' => $stats['total'] - $stats['active'], 'icon' => 'fa-circle-pause'],
    ]" />
    <x-royal.toolbar :action="route('admin.hotels.special-offers.index')" search="search" placeholder="ชื่อ โค้ด หรือคำอธิบาย" :keep="['status']">
        <select name="hotel_id" class="tr-select" aria-label="โรงแรม">
            <option value="">ทุกโรงแรม</option>
            @foreach($hotels as $hotel)
                <option value="{{ $hotel->id }}" @selected(request('hotel_id') == $hotel->id)>{{ $hotel->name }}</option>
            @endforeach
        </select>
    </x-royal.toolbar>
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
        <x-royal.empty title="ยังไม่มีโปรโมชั่น" icon="fa-tags">
            <a href="{{ route('admin.hotels.special-offers.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างโปรโมชั่น</a>
        </x-royal.empty>
    @endif
</section>

{{ $offers->links('components.royal.pagination') }}
</div>
@endsection
