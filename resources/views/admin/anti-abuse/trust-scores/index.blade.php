{{--
    Trust Scores Index - รายการคะแนนความน่าเชื่อถือทั้งหมด
    แสดง User และ Provider Trust Scores พร้อมตัวกรอง
--}}
@extends('layouts.admin-v3')

@section('title', 'จัดการคะแนนความน่าเชื่อถือ')

@section('content')
<div class="" x-data="trustScoreManager()">
    {{-- Page Header --}}
    <div class="mb-8">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">
                    <i class="fas fa-shield-alt text-tr-info mr-3"></i>
                    จัดการคะแนนความน่าเชื่อถือ
                </h1>
                <p class="mt-2 text-tr-muted">
                    ดูและจัดการ Trust Score ของผู้ใช้และผู้ให้บริการ
                </p>
            </div>
            <a href="{{ route('admin.anti-abuse.dashboard') }}"
               class="inline-flex items-center px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                <i class="fas fa-arrow-left mr-2"></i>
                กลับไป Dashboard
            </a>
        </div>
    </div>

    {{-- Stats Summary --}}
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4 mb-8">
        @php
            $trustLevels = [
                'verified' => ['label' => 'ยืนยันแล้ว', 'color' => 'purple', 'icon' => 'fa-check-circle'],
                'trusted' => ['label' => 'น่าเชื่อถือ', 'color' => 'green', 'icon' => 'fa-thumbs-up'],
                'standard' => ['label' => 'ปกติ', 'color' => 'blue', 'icon' => 'fa-user'],
                'new' => ['label' => 'ใหม่', 'color' => 'gray', 'icon' => 'fa-user-plus'],
                'warning' => ['label' => 'เตือน', 'color' => 'yellow', 'icon' => 'fa-exclamation-triangle'],
                'restricted' => ['label' => 'จำกัด', 'color' => 'orange', 'icon' => 'fa-ban'],
            ];
        @endphp
        @foreach($trustLevels as $level => $config)
            <div class="rounded-xl p-4 border-l-4 bg-tr-surface border-{{ $config['color'] }}-500 ">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs text-tr-muted">{{ $config['label'] }}</p>
                        <p class="text-2xl font-bold text-tr-ink">
                            {{ $trustScores->where('trust_level', $level)->count() }}
                        </p>
                    </div>
                    <i class="fas {{ $config['icon'] }} text-2xl text-{{ $config['color'] }}-500 "></i>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Filters --}}
    <div class="rounded-xl p-6 mb-8 bg-tr-surface">
        <form method="GET" action="{{ route('admin.anti-abuse.trust-scores') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            {{-- Entity Type Filter --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">ประเภท</label>
                <select name="entity_type"
                        class="w-full rounded-lg border-tr-field focus:ring-tr-gold-line focus:border-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="user" {{ request('entity_type') === 'user' ? 'selected' : '' }}>ผู้ใช้</option>
                    <option value="provider" {{ request('entity_type') === 'provider' ? 'selected' : '' }}>ผู้ให้บริการ</option>
                </select>
            </div>

            {{-- Trust Level Filter --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">ระดับความน่าเชื่อถือ</label>
                <select name="trust_level"
                        class="w-full rounded-lg border-tr-field focus:ring-tr-gold-line focus:border-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    @foreach($trustLevels as $level => $config)
                        <option value="{{ $level }}" {{ request('trust_level') === $level ? 'selected' : '' }}>
                            {{ $config['label'] }}
                        </option>
                    @endforeach
                    <option value="suspended" {{ request('trust_level') === 'suspended' ? 'selected' : '' }}>ระงับชั่วคราว</option>
                    <option value="banned" {{ request('trust_level') === 'banned' ? 'selected' : '' }}>แบน</option>
                </select>
            </div>

            {{-- Score Range Filter --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">คะแนน</label>
                <select name="score_range"
                        class="w-full rounded-lg border-tr-field focus:ring-tr-gold-line focus:border-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="high" {{ request('score_range') === 'high' ? 'selected' : '' }}>สูง (80+)</option>
                    <option value="medium" {{ request('score_range') === 'medium' ? 'selected' : '' }}>กลาง (50-79)</option>
                    <option value="low" {{ request('score_range') === 'low' ? 'selected' : '' }}>ต่ำ (0-49)</option>
                </select>
            </div>

            {{-- Search & Buttons --}}
            <div class="flex items-end gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2 rounded-lg hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-search mr-2"></i>
                    ค้นหา
                </button>
                <a href="{{ route('admin.anti-abuse.trust-scores') }}"
                   class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <i class="fas fa-times"></i>
                </a>
            </div>
        </form>
    </div>

    {{-- Trust Scores Table --}}
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ผู้ใช้/ผู้ให้บริการ
                        </th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            Trust Score
                        </th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ระดับ
                        </th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            การจอง
                        </th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ข้อพิพาท
                        </th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ข้อจำกัด
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @forelse($trustScores as $score)
                        <tr class="hover:bg-tr-sunken transition">
                            {{-- User/Provider Info --}}
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10">
                                        @if($score->entity_type === 'user' && $score->user)
                                            {{-- ใช้ profile_picture_url ซึ่งเป็น accessor ที่ถูกต้องของ User model --}}
                                            <x-user-avatar :user="$score->user" size="md" :ring="false" />
                                        @elseif($score->entity_type === 'provider' && $score->provider)
                                            <img class="h-10 w-10 rounded-full object-cover"
                                                 src="{{ $score->provider->logo_url ?? 'https://ui-avatars.com/api/?name=' . urlencode($score->provider->name ?? 'P') }}"
                                                 alt="{{ $score->provider->name ?? 'Provider' }}">
                                        @else
                                            <div class="h-10 w-10 rounded-full flex items-center justify-center bg-tr-border">
                                                <i class="fas fa-user text-tr-muted"></i>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="ml-4">
                                        <div class="text-sm font-medium text-tr-ink">
                                            @if($score->entity_type === 'user' && $score->user)
                                                {{ $score->user->name }}
                                            @elseif($score->entity_type === 'provider' && $score->provider)
                                                {{ $score->provider->name ?? 'Provider #' . $score->provider_id }}
                                            @else
                                                ไม่พบข้อมูล
                                            @endif
                                        </div>
                                        <div class="text-xs text-tr-muted">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $score->entity_type === 'user' ? 'text-tr-info bg-tr-info-soft' : 'text-tr-gold-ink bg-tr-raised' }}">
                                                {{ $score->entity_type === 'user' ? 'ผู้ใช้' : 'ผู้ให้บริการ' }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- Trust Score --}}
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <div class="flex flex-col items-center">
                                    <div class="relative w-16 h-16">
                                        <svg class="w-16 h-16 transform -rotate-90">
                                            <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="4" fill="none"
                                                    class="text-tr-ink"/>
                                            <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="4" fill="none"
                                                    stroke-dasharray="{{ 176 * ($score->trust_score / 100) }} 176"
                                                    class="{{ $score->trust_score >= 80 ? 'text-tr-success' : ($score->trust_score >= 60 ? 'text-tr-info' : ($score->trust_score >= 40 ? 'text-tr-warning' : 'text-tr-danger')) }}"/>
                                        </svg>
                                        <span class="absolute inset-0 flex items-center justify-center text-sm font-bold text-tr-ink">
                                            {{ number_format($score->trust_score, 0) }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            {{-- Trust Level --}}
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                @php
                                    $levelColors = [
                                        'verified' => 'text-tr-gold-ink bg-tr-raised',
                                        'trusted' => 'text-tr-success bg-tr-success-soft',
                                        'standard' => 'text-tr-info bg-tr-info-soft',
                                        'new' => 'text-tr-ink bg-tr-sunken',
                                        'warning' => 'text-tr-warning bg-tr-warning-soft',
                                        'restricted' => 'text-tr-warning bg-tr-warning-soft',
                                        'suspended' => 'text-tr-danger bg-tr-danger-soft',
                                        'banned' => 'text-white bg-tr-navy',
                                    ];
                                @endphp
                                <span class="inline-flex px-3 py-1 rounded-full text-xs font-medium {{ $levelColors[$score->trust_level] ?? 'text-tr-ink bg-tr-sunken' }}">
                                    {{ $score->getTrustLevelLabel() }}
                                </span>
                            </td>

                            {{-- Bookings --}}
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <div class="text-sm text-tr-ink">
                                    {{ $score->completed_bookings ?? 0 }}/{{ $score->total_bookings ?? 0 }}
                                </div>
                                <div class="text-xs text-tr-muted">
                                    สำเร็จ/ทั้งหมด
                                </div>
                            </td>

                            {{-- Disputes --}}
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <div class="flex flex-col items-center space-y-1">
                                    @if(($score->dispute_count ?? 0) > 0)
                                        <span class="text-sm text-tr-danger font-medium">
                                            {{ $score->dispute_count }} ครั้ง
                                        </span>
                                        <span class="text-xs text-tr-muted">
                                            แพ้ {{ $score->dispute_lost_count ?? 0 }}
                                        </span>
                                    @else
                                        <span class="text-sm text-tr-success">
                                            ไม่มี
                                        </span>
                                    @endif
                                </div>
                            </td>

                            {{-- Restrictions --}}
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <div class="flex flex-col items-center space-y-1 text-xs">
                                    @if($score->requires_prepayment)
                                        <span class="text-tr-warning">
                                            <i class="fas fa-money-bill mr-1"></i>ต้องจ่ายล่วงหน้า
                                        </span>
                                    @endif
                                    @if($score->max_booking_value)
                                        <span class="text-tr-info">
                                            <i class="fas fa-tag mr-1"></i>วงเงินสูงสุด ฿{{ number_format($score->max_booking_value) }}
                                        </span>
                                    @endif
                                    @if($score->suspended_until && $score->suspended_until->isFuture())
                                        <span class="text-tr-danger">
                                            <i class="fas fa-clock mr-1"></i>ระงับถึง {{ $score->suspended_until->format('d/m/Y') }}
                                        </span>
                                    @endif
                                    @if($score->banned_at)
                                        <span class="text-tr-danger font-bold">
                                            <i class="fas fa-ban mr-1"></i>ถูกแบน
                                        </span>
                                    @endif
                                    @if(!$score->requires_prepayment && !$score->max_booking_value && !$score->banned_at && !($score->suspended_until && $score->suspended_until->isFuture()))
                                        <span class="text-tr-success">
                                            <i class="fas fa-check mr-1"></i>ไม่มีข้อจำกัด
                                        </span>
                                    @endif
                                </div>
                            </td>

                            {{-- Actions --}}
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <div class="flex items-center justify-end space-x-2">
                                    <a href="{{ route('admin.anti-abuse.trust-scores.show', $score) }}"
                                       class="text-tr-info hover:text-tr-info"
                                       title="ดูรายละเอียด">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    @if(!$score->banned_at)
                                        <button @click="openSuspendModal({{ $score->id }}, '{{ $score->entity_type }}', '{{ $score->entity_type === 'user' ? ($score->user->name ?? 'User') : ($score->provider->name ?? 'Provider') }}')"
                                                class="text-tr-warning hover:text-tr-warning"
                                                title="ระงับชั่วคราว">
                                            <i class="fas fa-pause-circle"></i>
                                        </button>
                                        <button @click="openBanModal({{ $score->id }}, '{{ $score->entity_type }}', '{{ $score->entity_type === 'user' ? ($score->user->name ?? 'User') : ($score->provider->name ?? 'Provider') }}')"
                                                class="text-tr-danger hover:text-tr-danger"
                                                title="แบน">
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    @else
                                        <form action="{{ route('admin.anti-abuse.trust-scores.unban', $score) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="text-tr-success hover:text-tr-success"
                                                    title="ปลดแบน"
                                                    onclick="return confirm('ยืนยันการปลดแบน?')">
                                                <i class="fas fa-unlock"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <div class="flex flex-col items-center">
                                    <i class="fas fa-shield-alt text-4xl text-tr-muted mb-4"></i>
                                    <p class="text-tr-muted">ไม่พบข้อมูล Trust Score</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($trustScores->hasPages())
            <div class="px-6 py-4 border-t border-tr-border">
                {{ $trustScores->appends(request()->query())->links('components.royal.pagination') }}
            </div>
        @endif
    </div>

    {{-- Suspend Modal --}}
    <div x-show="showSuspendModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="suspend-modal-title"
         role="dialog"
         aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div x-show="showSuspendModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-opacity-75 transition-opacity bg-tr-surface"
                 @click="showSuspendModal = false"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div x-show="showSuspendModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="inline-block align-bottom rounded-lg text-left overflow-hidden transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full bg-tr-surface">
                <form :action="'/admin/anti-abuse/trust-scores/' + suspendScoreId + '/suspend'" method="POST">
                    @csrf
                    <div class="px-4 pt-5 pb-4 sm:p-6 sm:pb-4 bg-tr-surface">
                        <div class="sm:flex sm:items-start">
                            <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full sm:mx-0 sm:h-10 sm:w-10 bg-tr-warning-soft">
                                <i class="fas fa-pause-circle text-tr-warning"></i>
                            </div>
                            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left flex-1">
                                <h3 class="text-lg leading-6 font-medium text-tr-ink" id="suspend-modal-title">
                                    ระงับการใช้งานชั่วคราว
                                </h3>
                                <p class="text-sm text-tr-muted mt-1" x-text="suspendUserName"></p>

                                <div class="mt-4 space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-1">
                                            ระยะเวลา (วัน) <span class="text-tr-danger">*</span>
                                        </label>
                                        <select name="days" required
                                                class="w-full rounded-lg border-tr-field focus:ring-tr-gold-line focus:border-tr-gold-line">
                                            <option value="1">1 วัน</option>
                                            <option value="3">3 วัน</option>
                                            <option value="7" selected>7 วัน</option>
                                            <option value="14">14 วัน</option>
                                            <option value="30">30 วัน</option>
                                            <option value="90">90 วัน</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-1">
                                            เหตุผล <span class="text-tr-danger">*</span>
                                        </label>
                                        <textarea name="reason" rows="3" required
                                                  class="w-full rounded-lg border-tr-field focus:ring-tr-gold-line focus:border-tr-gold-line"
                                                  placeholder="ระบุเหตุผลในการระงับ..."></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse bg-tr-sunken">
                        <button type="submit"
                                class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 text-base font-medium text-white hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-tr-gold-line sm:ml-3 sm:w-auto sm:text-sm bg-tr-warning-fill">
                            <i class="fas fa-pause-circle mr-2"></i>
                            ระงับการใช้งาน
                        </button>
                        <button type="button"
                                @click="showSuspendModal = false"
                                class="mt-3 w-full inline-flex justify-center rounded-md border border-tr-border shadow-sm px-4 py-2 text-base font-medium text-tr-ink hover:bg-tr-sunken focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-tr-gold-line sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm bg-tr-surface">
                            ยกเลิก
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Ban Modal --}}
    <div x-show="showBanModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="ban-modal-title"
         role="dialog"
         aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div x-show="showBanModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-opacity-75 transition-opacity bg-tr-surface"
                 @click="showBanModal = false"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div x-show="showBanModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="inline-block align-bottom rounded-lg text-left overflow-hidden transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full bg-tr-surface">
                <form :action="'/admin/anti-abuse/trust-scores/' + banScoreId + '/ban'" method="POST">
                    @csrf
                    <div class="px-4 pt-5 pb-4 sm:p-6 sm:pb-4 bg-tr-surface">
                        <div class="sm:flex sm:items-start">
                            <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full sm:mx-0 sm:h-10 sm:w-10 bg-tr-danger-soft">
                                <i class="fas fa-ban text-tr-danger"></i>
                            </div>
                            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left flex-1">
                                <h3 class="text-lg leading-6 font-medium text-tr-ink" id="ban-modal-title">
                                    แบนถาวร
                                </h3>
                                <p class="text-sm text-tr-muted mt-1" x-text="banUserName"></p>

                                <div class="mt-4 p-3 rounded-lg bg-tr-danger-soft">
                                    <p class="text-sm text-tr-danger">
                                        <i class="fas fa-exclamation-triangle mr-2"></i>
                                        <strong>คำเตือน:</strong> การแบนถาวรจะทำให้ผู้ใช้ไม่สามารถใช้งานระบบได้อีก สามารถปลดแบนได้ภายหลัง
                                    </p>
                                </div>

                                <div class="mt-4">
                                    <label class="block text-sm font-medium text-tr-ink mb-1">
                                        เหตุผล <span class="text-tr-danger">*</span>
                                    </label>
                                    <textarea name="reason" rows="3" required
                                              class="w-full rounded-lg border-tr-field focus:ring-tr-gold-line focus:border-tr-danger"
                                              placeholder="ระบุเหตุผลในการแบน..."></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse bg-tr-sunken">
                        <button type="submit"
                                class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 text-base font-medium text-white hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-tr-gold-line sm:ml-3 sm:w-auto sm:text-sm bg-tr-danger-fill">
                            <i class="fas fa-ban mr-2"></i>
                            ยืนยันแบน
                        </button>
                        <button type="button"
                                @click="showBanModal = false"
                                class="mt-3 w-full inline-flex justify-center rounded-md border border-tr-border shadow-sm px-4 py-2 text-base font-medium text-tr-ink hover:bg-tr-sunken focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-tr-gold-line sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm bg-tr-surface">
                            ยกเลิก
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
function trustScoreManager() {
    return {
        // Suspend Modal
        showSuspendModal: false,
        suspendScoreId: null,
        suspendUserName: '',

        // Ban Modal
        showBanModal: false,
        banScoreId: null,
        banUserName: '',

        openSuspendModal(scoreId, entityType, name) {
            this.suspendScoreId = scoreId;
            this.suspendUserName = (entityType === 'user' ? 'ผู้ใช้: ' : 'ผู้ให้บริการ: ') + name;
            this.showSuspendModal = true;
        },

        openBanModal(scoreId, entityType, name) {
            this.banScoreId = scoreId;
            this.banUserName = (entityType === 'user' ? 'ผู้ใช้: ' : 'ผู้ให้บริการ: ') + name;
            this.showBanModal = true;
        }
    }
}
</script>
@endpush
@endsection
