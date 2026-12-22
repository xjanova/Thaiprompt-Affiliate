@extends('layouts.admin-royal')

@section('title', 'จัดการ Virtual ID Card')

@section('content')
{{-- รายการการตั้งค่า Virtual ID Card แยกตามระดับ --}}
@php($defaultSetting = $settings->firstWhere('is_default', true))
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จัดการ Virtual ID Card" icon="fa-id-card" sub="ออกแบบบัตรประจำตัวเสมือนสำหรับสมาชิกแต่ละระดับ" class="!mb-0">
        <a href="{{ route('admin.id-card.designer') }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen-ruler" aria-hidden="true"></i> เปิด Designer</a>
    </x-royal.page-header>

    @if($ranks->isEmpty())
        <section class="tr-card"><x-royal.empty icon="fa-award" title="ยังไม่มีระดับสมาชิก" /></section>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
            @foreach($ranks as $rank)
                @php($setting = $settings->firstWhere('rank_level', $rank->level))
                <article class="tr-card overflow-hidden">
                    {{-- สีตัวอย่างคือสีจริงของบัตรระดับนั้น --}}
                    <div class="h-32 grid place-items-center text-white text-4xl" style="background: linear-gradient(to bottom right, {{ $setting?->background_gradient['from'] ?? $rank->color ?? '#8B5CF6' }}, {{ $setting?->background_gradient['to'] ?? '#EC4899' }});">
                        <i class="fas fa-id-card" aria-hidden="true"></i>
                    </div>
                    <div class="p-4">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="m-0 text-base font-semibold text-tr-ink">{{ $rank->name_th ?? $rank->name }}</h2>
                            <span class="tr-hint">Level {{ $rank->level }}</span>
                        </div>
                        <div class="flex flex-wrap gap-1 my-2 text-tr-gold-ink text-sm min-h-[1.25rem]" aria-label="{{ (int) $rank->stars }} ดาว">
                            @for($i = 0; $i < $rank->stars; $i++)<i class="fas fa-star" aria-hidden="true"></i>@endfor
                        </div>
                        <div class="mb-3">
                            @if($setting)<x-royal.status tone="success" icon="fa-circle-check" label="ตั้งค่าแล้ว" />@else<x-royal.status tone="warning" icon="fa-circle-info" label="ใช้ค่าเริ่มต้น" />@endif
                        </div>
                        <a href="{{ route('admin.id-card.designer', ['rank_level' => $rank->level]) }}" class="tr-btn tr-btn-block"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="การตั้งค่าเริ่มต้น" icon="fa-gear">
            <b class="block">{{ $defaultSetting?->name_th ?? $defaultSetting?->name ?? 'Default ID Card' }}</b>
            <p class="tr-hint">ใช้เมื่อไม่มีการตั้งค่าเฉพาะสำหรับระดับนั้นๆ</p>
            <a href="{{ route('admin.id-card.designer') }}" class="tr-btn"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข Default</a>
        </x-royal.card>
        <x-royal.card title="คำแนะนำ" icon="fa-circle-info">
            <ul class="m-0 pl-5 list-disc space-y-1">
                <li>ออกแบบบัตรให้สวยงามขึ้นตามระดับ เพื่อสร้างแรงจูงใจให้สมาชิก</li>
                <li>ใช้ Gradient หลากสีสำหรับระดับสูงๆ เช่น Diamond, Crown, Legend</li>
                <li>สามารถอัพโหลดภาพพื้นหลังที่กำหนดเองได้</li>
                <li>ลากจัดตำแหน่งข้อมูลบนบัตรได้ตามต้องการ</li>
            </ul>
        </x-royal.card>
    </div>
</div>
@endsection
