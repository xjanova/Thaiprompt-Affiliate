@extends('layouts.admin-v3')

@section('title', 'ระบบไพ่ทาโร่ต์')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8 gap-4">
        <div class="flex items-center gap-4">
            <div class="w-16 h-16 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-hand-sparkles text-tr-gold-ink text-2xl"></i>
            </div>
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">ระบบไพ่ทาโร่ต์</h1>
                <p class="text-tr-muted mt-1">จัดการระบบทำนายไพ่ทาโร่ต์ทั้งหมด</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('admin.tarot.analytics') }}"
               class="inline-flex items-center px-5 py-3 hover:bg-tr-primary-hover rounded-xl transition transform bg-tr-primary text-tr-on-primary">
                <i class="fas fa-chart-line mr-2"></i>
                Analytics
            </a>
            <a href="{{ route('admin.tarot.settings') }}"
               class="inline-flex items-center px-5 py-3 hover:bg-tr-sunken rounded-xl transition bg-tr-surface border border-tr-border text-tr-ink">
                <i class="fas fa-cog mr-2"></i>
                ตั้งค่า
            </a>
        </div>
    </div>

    {{-- Stats Grid --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
        {{-- Total Readings --}}
        <div class="p-5 transition-all duration-300 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-tr-muted text-sm font-medium">การทำนายทั้งหมด</p>
                    <p class="text-3xl font-bold text-tr-ink mt-1">{{ number_format($stats['total_readings']) }}</p>
                </div>
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-eye text-tr-gold-ink text-lg"></i>
                </div>
            </div>
        </div>

        {{-- Today Readings --}}
        <div class="p-5 transition-all duration-300 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-tr-muted text-sm font-medium">วันนี้</p>
                    <p class="text-3xl font-bold text-tr-ink mt-1">{{ number_format($stats['today_readings']) }}</p>
                </div>
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-calendar-day text-tr-gold-ink text-lg"></i>
                </div>
            </div>
        </div>

        {{-- Free vs Paid --}}
        <div class="p-5 transition-all duration-300 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-tr-muted text-sm font-medium">ฟรี / จ่าย</p>
                    <p class="text-2xl font-bold text-tr-ink mt-1">
                        <span class="text-tr-success">{{ number_format($stats['free_readings']) }}</span>
                        <span class="text-tr-muted mx-1">/</span>
                        <span class="text-tr-warning">{{ number_format($stats['paid_readings']) }}</span>
                    </p>
                </div>
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-coins text-tr-gold-ink text-lg"></i>
                </div>
            </div>
        </div>

        {{-- Total Revenue --}}
        <div class="p-5 transition-all duration-300 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-tr-muted text-sm font-medium">รายได้รวม</p>
                    <p class="text-2xl font-bold text-tr-ink mt-1">฿{{ number_format($stats['total_revenue'], 0) }}</p>
                </div>
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-baht-sign text-tr-gold-ink text-lg"></i>
                </div>
            </div>
        </div>
    </div>

    {{-- Quick Actions --}}
    <h2 class="text-xl font-bold text-tr-ink mb-4 flex items-center gap-2">
        <i class="fas fa-bolt text-tr-warning"></i>
        จัดการด่วน
    </h2>
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-8">
        {{-- Cards --}}
        <a href="{{ route('admin.tarot.cards.index') }}"
           class="group shadow p-5 hover:border-tr-gold-line transition-all duration-300 text-center tr-card">
            <div class="w-14 h-14 rounded-xl flex items-center justify-center mx-auto mb-3 transition-transform bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-cards text-tr-gold-ink text-xl"></i>
            </div>
            <h3 class="font-semibold text-tr-ink mb-1">ไพ่ทั้งหมด</h3>
            <p class="text-sm text-tr-gold-ink font-medium">{{ $stats['active_cards'] }}/{{ $stats['total_cards'] }} ใบ</p>
        </a>

        {{-- Card Backs --}}
        <a href="{{ route('admin.tarot.card-backs.index') }}"
           class="group shadow p-5 hover:border-tr-gold-line transition-all duration-300 text-center tr-card">
            <div class="w-14 h-14 rounded-xl flex items-center justify-center mx-auto mb-3 transition-transform bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-layer-group text-tr-gold-ink text-xl"></i>
            </div>
            <h3 class="font-semibold text-tr-ink mb-1">หลังไพ่</h3>
            <p class="text-sm text-tr-gold-ink font-medium">จัดการรูปหลังไพ่</p>
        </a>

        {{-- Interpretations --}}
        <a href="{{ route('admin.tarot.interpretations.index') }}"
           class="group shadow p-5 hover:border-tr-info transition-all duration-300 text-center tr-card">
            <div class="w-14 h-14 rounded-xl flex items-center justify-center mx-auto mb-3 transition-transform bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-book-open text-tr-gold-ink text-xl"></i>
            </div>
            <h3 class="font-semibold text-tr-ink mb-1">คำทำนาย</h3>
            <p class="text-sm text-tr-info font-medium">แก้ไขคำทำนาย</p>
        </a>

        {{-- Categories --}}
        <a href="{{ route('admin.tarot.categories.index') }}"
           class="group shadow p-5 hover:border-tr-info transition-all duration-300 text-center tr-card">
            <div class="w-14 h-14 rounded-xl flex items-center justify-center mx-auto mb-3 transition-transform bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-th-large text-tr-gold-ink text-xl"></i>
            </div>
            <h3 class="font-semibold text-tr-ink mb-1">หมวดหมู่</h3>
            <p class="text-sm text-tr-info font-medium">{{ $stats['categories_count'] }} หมวด</p>
        </a>

        {{-- Readings --}}
        <a href="{{ route('admin.tarot.readings.index') }}"
           class="group shadow p-5 hover:border-tr-success transition-all duration-300 text-center tr-card">
            <div class="w-14 h-14 rounded-xl flex items-center justify-center mx-auto mb-3 transition-transform bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-history text-tr-gold-ink text-xl"></i>
            </div>
            <h3 class="font-semibold text-tr-ink mb-1">ประวัติ</h3>
            <p class="text-sm text-tr-success font-medium">ดูการทำนาย</p>
        </a>

        {{-- Settings --}}
        <a href="{{ route('admin.tarot.settings') }}"
           class="group shadow p-5 hover:border-tr-border transition-all duration-300 text-center tr-card">
            <div class="w-14 h-14 rounded-xl flex items-center justify-center mx-auto mb-3 transition-transform bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-cog text-tr-gold-ink text-xl"></i>
            </div>
            <h3 class="font-semibold text-tr-ink mb-1">ตั้งค่า</h3>
            <p class="text-sm text-tr-muted font-medium">ตั้งค่าระบบ</p>
        </a>
    </div>

    {{-- Recent Readings --}}
    <div class="overflow-hidden tr-card">
        <div class="px-6 py-4 border-b border-tr-border flex items-center justify-between">
            <h2 class="text-lg font-bold text-tr-ink flex items-center gap-2">
                <i class="fas fa-clock text-tr-gold-ink"></i>
                การทำนายล่าสุด
            </h2>
            <a href="{{ route('admin.tarot.readings.index') }}"
               class="text-sm text-tr-gold-ink hover:text-tr-gold-ink font-medium">
                ดูทั้งหมด <i class="fas fa-arrow-right ml-1"></i>
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">ผู้ใช้</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">หมวดหมู่</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">รูปแบบ</th>
                        <th class="px-6 py-3 text-center text-xs font-semibold text-tr-muted uppercase tracking-wider">ประเภท</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">วันที่</th>
                        <th class="px-6 py-3 text-center text-xs font-semibold text-tr-muted uppercase tracking-wider">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($recent_readings as $reading)
                        <tr class="hover:bg-tr-sunken transition">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full flex items-center justify-center text-tr-gold-ink text-sm font-medium bg-tr-raised border border-tr-gold-line">
                                        {{ strtoupper(substr($reading->user->name ?? 'G', 0, 1)) }}
                                    </div>
                                    <span class="font-medium text-tr-ink">
                                        {{ $reading->user->name ?? 'Guest' }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full text-tr-gold-ink bg-tr-raised">
                                    {{ $reading->category->name_th ?? '-' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                {{ $reading->spreadType->name_th ?? '-' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                @if($reading->is_free)
                                    <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full text-tr-success bg-tr-success-soft">
                                        <i class="fas fa-gift mr-1"></i>ฟรี
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full text-tr-warning bg-tr-warning-soft">
                                        <i class="fas fa-coins mr-1"></i>฿{{ number_format($reading->amount_paid) }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                {{ $reading->created_at->diffForHumans() }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <a href="{{ route('admin.tarot.readings.show', $reading->id) }}"
                                   class="inline-flex items-center px-3 py-1.5 hover:bg-tr-primary-hover text-sm rounded-lg transition bg-tr-primary text-tr-on-primary">
                                    <i class="fas fa-eye mr-1"></i>ดู
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4 bg-tr-sunken">
                                    <i class="fas fa-inbox text-tr-muted text-2xl"></i>
                                </div>
                                <p class="text-tr-muted">ยังไม่มีการทำนาย</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
