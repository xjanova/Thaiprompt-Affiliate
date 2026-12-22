@extends('layouts.admin-v3')

@section('title', 'จัดการ Virtual ID Card')

@section('content')
{{--
/**
 * Admin ID Card Settings Index
 *
 * หน้ารายการการตั้งค่า Virtual ID Card ทั้งหมด
 *
 * @version 1.0.0
 * @date 2025-11-26
 */
--}}

<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <i class="fas fa-id-card text-tr-gold-ink"></i>
                จัดการ Virtual ID Card
            </h1>
            <p class="text-tr-muted mt-1">
                ออกแบบและจัดการบัตรประจำตัวเสมือนสำหรับสมาชิกแต่ละระดับ
            </p>
        </div>
        <a href="{{ route('admin.id-card.designer') }}"
           class="inline-flex items-center gap-2 px-5 py-2.5 font-semibold rounded-xl transition-all duration-200 bg-tr-primary text-tr-on-primary">
            <i class="fas fa-paint-brush"></i>
            เปิด Designer
        </a>
    </div>

    {{-- Cards Grid --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        @foreach($ranks as $rank)
            @php
                $setting = $settings->firstWhere('rank_level', $rank->level);
            @endphp
            <div class="rounded-xl overflow-hidden transition-all duration-300 bg-tr-surface">
                {{-- Card Preview --}}
                <div class="h-40 relative overflow-hidden"
                     style="background: linear-gradient(to bottom right, {{ $setting?->background_gradient['from'] ?? $rank->color ?? '#8B5CF6' }}, {{ $setting?->background_gradient['to'] ?? '#EC4899' }});">
                    <div class="bg-black/20 absolute inset-0 flex items-center justify-center">
                        <span class="text-5xl">{{ $rank->badge_icon ?? '🏆' }}</span>
                    </div>
                    @if($setting)
                        <div class="absolute top-2 right-2 text-white text-xs px-2 py-0.5 rounded-full bg-tr-success-fill">
                            ตั้งค่าแล้ว
                        </div>
                    @else
                        <div class="absolute top-2 right-2 text-white text-xs px-2 py-0.5 rounded-full bg-tr-warning-fill">
                            ใช้ค่าเริ่มต้น
                        </div>
                    @endif
                </div>

                {{-- Card Info --}}
                <div class="p-4">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-lg font-bold text-tr-ink">
                            {{ $rank->name_th ?? $rank->name }}
                        </h3>
                        <span class="text-sm text-tr-muted">Level {{ $rank->level }}</span>
                    </div>

                    <div class="flex flex-wrap gap-1 mb-4">
                        @for($i = 0; $i < $rank->stars; $i++)
                            <i class="fas fa-star text-tr-warning text-sm"></i>
                        @endfor
                    </div>

                    <div class="flex gap-2">
                        <a href="{{ route('admin.id-card.designer', ['rank_level' => $rank->level]) }}"
                           class="flex-1 text-center px-3 py-2 text-tr-gold-ink rounded-lg hover:bg-tr-raised transition-colors text-sm font-medium bg-tr-raised">
                            <i class="fas fa-edit mr-1"></i>
                            แก้ไข
                        </a>
                        <a href="{{ route('admin.id-card.designer', ['rank_level' => $rank->level, 'preview' => 1]) }}"
                           class="px-3 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition-colors text-sm bg-tr-sunken"
                           title="ดูตัวอย่าง">
                            <i class="fas fa-eye"></i>
                        </a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Default Setting Card --}}
    <div class="mt-8">
        <h2 class="text-xl font-bold text-tr-ink mb-4">
            <i class="fas fa-cog mr-2 text-tr-muted"></i>
            การตั้งค่าเริ่มต้น
        </h2>

        @php
            $defaultSetting = $settings->firstWhere('is_default', true);
        @endphp

        <div class="rounded-xl p-6 bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-bold text-tr-ink">
                        {{ $defaultSetting?->name_th ?? $defaultSetting?->name ?? 'Default ID Card' }}
                    </h3>
                    <p class="text-sm text-tr-muted">
                        ใช้เมื่อไม่มีการตั้งค่าเฉพาะสำหรับระดับนั้นๆ
                    </p>
                </div>
                <a href="{{ route('admin.id-card.designer') }}"
                   class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition-colors text-sm font-medium bg-tr-sunken">
                    <i class="fas fa-edit mr-1"></i>
                    แก้ไข Default
                </a>
            </div>
        </div>
    </div>

    {{-- Quick Actions --}}
    <div class="mt-8 rounded-xl p-6 bg-tr-info-soft">
        <h3 class="text-lg font-bold text-tr-info mb-4">
            <i class="fas fa-lightbulb mr-2"></i>
            คำแนะนำ
        </h3>
        <ul class="space-y-2 text-sm text-tr-info">
            <li class="flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5 text-tr-success"></i>
                <span>ออกแบบบัตรให้สวยงามขึ้นตามระดับ เพื่อสร้างแรงจูงใจให้สมาชิก</span>
            </li>
            <li class="flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5 text-tr-success"></i>
                <span>ใช้ Gradient หลากสีสำหรับระดับสูงๆ เช่น Diamond, Crown, Legend</span>
            </li>
            <li class="flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5 text-tr-success"></i>
                <span>สามารถอัพโหลดภาพพื้นหลังที่กำหนดเองได้</span>
            </li>
            <li class="flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5 text-tr-success"></i>
                <span>ลากจัดตำแหน่งข้อมูลบนบัตรได้ตามต้องการ</span>
            </li>
        </ul>
    </div>
</div>
@endsection
