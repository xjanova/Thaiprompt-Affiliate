@extends('layouts.admin-royal')

@section('title', 'รายละเอียดโปรโมชั่น - ' . $offer->name)

@section('content')
@php
    $roomTypes = $offer->room_type_ids ? \App\Models\RoomType::whereIn('id', $offer->room_type_ids)->get() : collect();
    $dayNames = ['monday' => 'จันทร์', 'tuesday' => 'อังคาร', 'wednesday' => 'พุธ', 'thursday' => 'พฤหัสบดี', 'friday' => 'ศุกร์', 'saturday' => 'เสาร์', 'sunday' => 'อาทิตย์'];
    $period = now()->lt($offer->valid_from) ? ['info', 'ยังไม่เริ่ม'] : (now()->gt($offer->valid_until) ? ['danger', 'หมดอายุ'] : ['success', 'กำลังใช้งาน']);
    $typeNames = ['percentage' => 'เปอร์เซ็นต์', 'fixed' => 'จำนวนเงินคงที่', 'free_night' => 'ฟรีจำนวนคืน'];
@endphp
<x-royal.page-header :title="$offer->name" icon="fa-tags" :back="route('admin.hotels.special-offers.index')">
    <a href="{{ route('admin.hotels.special-offers.edit', $offer->id) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
    <form action="{{ route('admin.hotels.special-offers.destroy', $offer->id) }}" method="POST" data-confirm="คุณแน่ใจหรือไม่ที่จะลบโปรโมชั่นนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
    </form>
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        @if($offer->banner_image)
            <img src="{{ Storage::url($offer->banner_image) }}" alt="{{ $offer->name }}" class="w-full max-h-80 object-cover rounded-lg border border-tr-border">
        @endif

        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>ชื่อโปรโมชั่น</dt><dd>{{ $offer->name }}</dd></div>
                <div><dt>โค้ดส่วนลด</dt><dd>
                    <code class="tr-code" id="offerCode">{{ $offer->code }}</code>
                    <button type="button" class="tr-btn tr-btn-sm ml-2" x-data @click="navigator.clipboard.writeText(@js($offer->code)).then(() => $dispatch('notify', { type: 'success', message: 'คัดลอกโค้ด ' + @js($offer->code) + ' เรียบร้อยแล้ว!' }))"><i class="fas fa-copy" aria-hidden="true"></i> คัดลอก</button>
                </dd></div>
                <div><dt>โรงแรม</dt><dd>@if($offer->hotel)<a href="{{ route('admin.hotels.show', $offer->hotel_id) }}" class="tr-link">{{ $offer->hotel->name }}</a>@else - @endif</dd></div>
            </dl>
            @if($offer->description)
                <p class="tr-label mt-4">คำอธิบาย</p>
                <p class="m-0 whitespace-pre-line">{{ $offer->description }}</p>
            @endif
        </x-royal.card>

        <div class="grid md:grid-cols-2 gap-5 items-start">
            <x-royal.card title="รายละเอียดส่วนลด" icon="fa-percent">
                <dl class="tr-dl">
                    <div><dt>ประเภทส่วนลด</dt><dd>{{ $typeNames[$offer->discount_type] ?? $offer->discount_type }}</dd></div>
                    <div><dt>มูลค่าส่วนลด</dt><dd><b>@include('admin.hotels.special-offers._value')</b></dd></div>
                    @if($offer->min_nights)<div><dt>จำนวนคืนขั้นต่ำ</dt><dd>{{ $offer->min_nights }} คืน</dd></div>@endif
                    @if($offer->min_amount)<div><dt>ยอดขั้นต่ำ</dt><dd class="tr-num">฿{{ number_format($offer->min_amount) }}</dd></div>@endif
                </dl>
            </x-royal.card>

            <x-royal.card title="ระยะเวลาใช้งาน" icon="fa-calendar-days">
                <dl class="tr-dl">
                    <div><dt>วันที่เริ่มต้น</dt><dd>{{ $offer->valid_from->format('d/m/Y') }}</dd></div>
                    <div><dt>วันที่สิ้นสุด</dt><dd>{{ $offer->valid_until->format('d/m/Y') }}</dd></div>
                    <div><dt>ช่วงเวลา</dt><dd><x-royal.status :tone="$period[0]" :label="$period[1]" /></dd></div>
                    <div><dt>วันที่ใช้ได้</dt><dd>{{ $offer->applicable_days ? implode(', ', array_map(fn ($d) => $dayNames[$d] ?? $d, $offer->applicable_days)) : 'ใช้ได้ทุกวัน' }}</dd></div>
                </dl>
            </x-royal.card>
        </div>

        <x-royal.card title="ห้องพักที่ใช้ได้" icon="fa-bed">
            @if(! $offer->room_type_ids)
                <p class="tr-hint m-0">ใช้ได้กับทุกห้องพัก</p>
            @elseif($roomTypes->isEmpty())
                <p class="tr-hint m-0">ไม่พบห้องพัก</p>
            @else
                <ul class="m-0 p-0 list-none grid md:grid-cols-2 gap-2">
                    @foreach($roomTypes as $room)
                        <li><i class="fas fa-bed text-tr-gold-ink mr-1" aria-hidden="true"></i> <a href="{{ route('admin.hotels.rooms.show', [$offer->hotel_id, $room->id]) }}" class="tr-link">{{ $room->name }}</a> <span class="text-tr-muted">(฿{{ number_format($room->base_price) }})</span></li>
                    @endforeach
                </ul>
            @endif
        </x-royal.card>
    </div>

    <div class="grid gap-5 min-w-0">
        <x-royal.card title="สถิติการใช้งาน" icon="fa-chart-simple">
            <dl class="tr-dl">
                <div><dt>จำนวนครั้งที่ใช้</dt><dd>{{ number_format($stats['total_uses']) }}@if($offer->max_usage) จาก {{ number_format($offer->max_usage) }} ครั้ง @endif</dd></div>
                <div><dt>ยอดส่วนลดรวม</dt><dd class="tr-num">฿{{ number_format($stats['total_savings']) }}</dd></div>
            </dl>
            @if($offer->max_usage)
                <div class="h-2 mt-3 rounded-full bg-tr-sunken overflow-hidden"><div class="h-full bg-tr-gold" style="width: {{ min(($stats['total_uses'] / $offer->max_usage) * 100, 100) }}%"></div></div>
            @endif
        </x-royal.card>

        <x-royal.card title="การดำเนินการ" icon="fa-gears">
            <div class="flex flex-wrap items-center gap-2 mb-4">
                <x-royal.status :value="$offer->is_active ? 'active' : 'inactive'" :label="$offer->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                @if($offer->is_featured)<span class="tr-pill">แนะนำ</span>@endif
            </div>
            <div class="grid gap-3">
                <form action="{{ route('admin.hotels.special-offers.toggle-status', $offer->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-power-off" aria-hidden="true"></i> {{ $offer->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}</button>
                </form>
                <form action="{{ route('admin.hotels.special-offers.toggle-featured', $offer->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-star" aria-hidden="true"></i> {{ $offer->is_featured ? 'ยกเลิกแนะนำ' : 'ตั้งเป็นแนะนำ' }}</button>
                </form>
            </div>
        </x-royal.card>

        <x-royal.card title="ข้อมูลเพิ่มเติม" icon="fa-clock">
            <dl class="tr-dl">
                <div><dt>สร้างเมื่อ</dt><dd>{{ $offer->created_at->format('d/m/Y H:i') }}</dd></div>
                <div><dt>แก้ไขล่าสุด</dt><dd>{{ $offer->updated_at->format('d/m/Y H:i') }}</dd></div>
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection
