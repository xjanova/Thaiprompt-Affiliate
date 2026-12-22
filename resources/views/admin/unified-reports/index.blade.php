{{--
    ศูนย์รายงานรวม - หน้าหลัก
    แสดงรายการระบบทั้งหมดที่สามารถดูรายงานได้
--}}
@extends('layouts.admin-v3')

@section('title', $pageTitle ?? 'ศูนย์รายงานรวม')

@section('content')
<div class="">
    <div class="">
        {{-- Header --}}
        <div class="mb-8">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                        <div class="p-3 rounded-xl bg-tr-navy">
                            <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                        </div>
                        {{ $pageTitle ?? 'ศูนย์รายงานรวม' }}
                    </h1>
                    <p class="mt-2 text-tr-muted">
                        {{ $pageDescription ?? 'รายงานจากทุกระบบในที่เดียว พร้อมส่งออก Excel และกราฟวิเคราะห์' }}
                    </p>
                </div>

                {{-- Quick Actions --}}
                <div class="mt-4 md:mt-0 flex gap-3">
                    <a href="{{ route('admin.unified-reports.business-intelligence') }}"
                       class="inline-flex items-center px-4 py-2 font-medium rounded-lg transition-all duration-200 bg-tr-primary text-tr-on-primary">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                        Business Intelligence
                    </a>
                </div>
            </div>
        </div>

        {{-- System Cards Grid --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            @foreach($systems as $system)
                <a href="{{ route('admin.unified-reports.' . $system['id']) }}"
                   class="group relative rounded-xl transition-all duration-300 transform overflow-hidden border border-tr-border bg-tr-surface">
                    {{-- Gradient Top Border --}}
                    <div class="absolute top-0 left-0 right-0 h-1 bg-tr-navy"></div>

                    <div class="p-6">
                        {{-- Icon --}}
                        <div class="w-14 h-14 rounded-xl flex items-center justify-center mb-4 transition-transform duration-300 bg-tr-info-soft">
                            @switch($system['icon'])
                                @case('chart-bar')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                    </svg>
                                    @break
                                @case('users')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                                    </svg>
                                    @break
                                @case('shopping-cart')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                                    </svg>
                                    @break
                                @case('wallet')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                    </svg>
                                    @break
                                @case('robot')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                    </svg>
                                    @break
                                @case('building')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                                    </svg>
                                    @break
                                @case('cash-register')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                                    </svg>
                                    @break
                                @case('bitcoin')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    @break
                                @case('user-tie')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                    </svg>
                                    @break
                                @case('graduation-cap')
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 14l9-5-9-5-9 5 9 5z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/>
                                    </svg>
                                    @break
                                @default
                                    <svg class="w-7 h-7 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                            @endswitch
                        </div>

                        {{-- Title & Description --}}
                        <h3 class="text-lg font-semibold text-tr-ink mb-2">
                            {{ $system['name'] }}
                        </h3>
                        <p class="text-sm text-tr-muted mb-4">
                            {{ $system['description'] }}
                        </p>

                        {{-- Actions --}}
                        <div class="flex items-center justify-between">
                            <span class="text-xs text-tr-muted">
                                {{ $system['name_en'] }}
                            </span>
                            <span class="inline-flex items-center text-sm font-medium text-tr-info group-hover:text-tr-info">
                                ดูรายงาน
                                <svg class="w-4 h-4 ml-1 transform group-hover:translate-x-1 transition-transform"
                                     fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                </svg>
                            </span>
                        </div>
                    </div>

                    {{-- Status Badge --}}
                    @if($system['available'])
                        <div class="absolute top-4 right-4">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                พร้อมใช้งาน
                            </span>
                        </div>
                    @else
                        <div class="absolute top-4 right-4">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-muted bg-tr-sunken">
                                เร็วๆ นี้
                            </span>
                        </div>
                    @endif
                </a>
            @endforeach
        </div>

        {{-- Quick Stats Summary --}}
        <div class="mt-12 rounded-xl p-6 border border-tr-border bg-tr-surface">
            <h2 class="text-xl font-bold text-tr-ink mb-6 flex items-center gap-2">
                <svg class="w-6 h-6 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                เครื่องมือด่วน
            </h2>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                {{-- Export All --}}
                <a href="{{ route('admin.unified-reports.export', ['type' => 'executive']) }}"
                   class="flex flex-col items-center p-4 rounded-xl transition-all cursor-pointer bg-tr-raised">
                    <div class="w-12 h-12 rounded-full flex items-center justify-center mb-3 bg-tr-success-soft">
                        <svg class="w-6 h-6 text-tr-success" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                    </div>
                    <span class="text-sm font-medium text-tr-ink">ส่งออก Excel</span>
                    <span class="text-xs text-tr-muted">ภาพรวมทั้งหมด</span>
                </a>

                {{-- Compare Periods --}}
                <a href="{{ route('admin.unified-reports.business-intelligence') }}?compare=true"
                   class="flex flex-col items-center p-4 rounded-xl transition-all cursor-pointer bg-tr-raised">
                    <div class="w-12 h-12 rounded-full flex items-center justify-center mb-3 bg-tr-info-soft">
                        <svg class="w-6 h-6 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                        </svg>
                    </div>
                    <span class="text-sm font-medium text-tr-ink">เปรียบเทียบ</span>
                    <span class="text-xs text-tr-muted">ช่วงเวลา</span>
                </a>

                {{-- Scheduled Reports --}}
                <div class="flex flex-col items-center p-4 rounded-xl opacity-60 cursor-not-allowed bg-tr-raised">
                    <div class="w-12 h-12 rounded-full flex items-center justify-center mb-3 bg-tr-raised">
                        <svg class="w-6 h-6 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <span class="text-sm font-medium text-tr-ink">ตั้งเวลา</span>
                    <span class="text-xs text-tr-muted">เร็วๆ นี้</span>
                </div>

                {{-- Custom Report --}}
                <div class="flex flex-col items-center p-4 rounded-xl opacity-60 cursor-not-allowed bg-tr-raised">
                    <div class="w-12 h-12 rounded-full flex items-center justify-center mb-3 bg-tr-warning-soft">
                        <svg class="w-6 h-6 text-tr-warning" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M11 4a2 2 0 114 0v1a1 1 0 001 1h3a1 1 0 011 1v3a1 1 0 01-1 1h-1a2 2 0 100 4h1a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-1a2 2 0 10-4 0v1a1 1 0 01-1 1H7a1 1 0 01-1-1v-3a1 1 0 00-1-1H4a2 2 0 110-4h1a1 1 0 001-1V7a1 1 0 011-1h3a1 1 0 001-1V4z"/>
                        </svg>
                    </div>
                    <span class="text-sm font-medium text-tr-ink">สร้างรายงาน</span>
                    <span class="text-xs text-tr-muted">เร็วๆ นี้</span>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
