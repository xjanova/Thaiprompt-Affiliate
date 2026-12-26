{{-- ศูนย์รายงานรวม - หน้าหลัก: รายการระบบทั้งหมดที่ดูรายงานได้ --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'ศูนย์รายงานรวม')

@section('content')
@php
    $icons = [
        'chart-bar' => 'fa-chart-column', 'users' => 'fa-people-group', 'shopping-cart' => 'fa-cart-shopping',
        'wallet' => 'fa-wallet', 'robot' => 'fa-robot', 'building' => 'fa-hotel', 'cash-register' => 'fa-cash-register',
        'bitcoin' => 'fa-coins', 'user-tie' => 'fa-id-badge', 'graduation-cap' => 'fa-graduation-cap',
    ];
@endphp

<x-royal.page-header :title="$pageTitle ?? 'ศูนย์รายงานรวม'" icon="fa-chart-pie" :sub="$pageDescription ?? 'รายงานจากทุกระบบในที่เดียว พร้อมส่งออก Excel และกราฟวิเคราะห์'">
    <a href="{{ route('admin.unified-reports.export', ['type' => 'executive']) }}" class="tr-btn">
        <i class="fas fa-file-excel" aria-hidden="true"></i> ส่งออกภาพรวม
    </a>
    <a href="{{ route('admin.unified-reports.business-intelligence') }}" class="tr-btn tr-btn-primary">
        <i class="fas fa-bolt" aria-hidden="true"></i> Business Intelligence
    </a>
</x-royal.page-header>

@include('admin.unified-reports._tabs')

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5 gap-3 md:gap-4">
    @foreach($systems as $system)
        <a href="{{ route('admin.unified-reports.' . $system['id']) }}" class="tr-card p-5 flex flex-col gap-3 min-w-0">
            <span class="tr-page-ic grid" aria-hidden="true"><i class="fas {{ $icons[$system['icon']] ?? 'fa-file-lines' }}"></i></span>
            <span class="block">
                <span class="block font-bold text-tr-ink">{{ $system['name'] }}</span>
                <span class="block text-sm text-tr-muted mt-1">{{ $system['description'] }}</span>
            </span>
            <span class="mt-auto flex items-center justify-between gap-2 text-sm">
                <span class="text-tr-muted text-xs">{{ $system['name_en'] }}</span>
                @if($system['available'])
                    <span class="text-tr-gold-ink font-semibold">ดูรายงาน <i class="fas fa-chevron-right text-xs" aria-hidden="true"></i></span>
                @else
                    <span class="text-tr-muted">เร็วๆ นี้</span>
                @endif
            </span>
        </a>
    @endforeach
</div>
@endsection
