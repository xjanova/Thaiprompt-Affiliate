@extends('layouts.admin-royal')

@section('title', 'บัตรของ ' . $user->name)

@section('content')
{{--
/**
 * Admin View User ID Card
 *
 * หน้าดูบัตรประจำตัวของสมาชิกที่ระบุ
 *
 * @version 1.0.0
 * @date 2025-11-26
 */
--}}

@php
    $rankLevel = $currentRank?->level ?? 1;
    $rankName = $currentRank?->name ?? 'Bronze';
    $rankNameTh = $currentRank?->name_th ?? 'สำริด';
    $rankColor = $currentRank?->color ?? '#CD7F32';
    $rankBadge = $currentRank?->badge_icon ?? '🥉';
    $rankStars = $currentRank?->stars ?? 1;
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'บัตรประจำตัวของ '.$user->name" icon="fa-id-card" :sub="'ระดับ: '.$rankNameTh.' (Level '.$rankLevel.')'" :back="url()->previous()" class="!mb-0">
        <a href="{{ route('admin.id-card.designer', ['rank_level' => $rankLevel]) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen-ruler" aria-hidden="true"></i> แก้ไขดีไซน์</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'ระดับปัจจุบัน', 'value' => $rankNameTh, 'icon' => 'fa-award'],
        ['label' => 'คะแนนสะสม (Rank Points)', 'value' => number_format($user->rank_points ?? 0), 'icon' => 'fa-star'],
        ['label' => 'จำนวนวันที่เป็นสมาชิก', 'value' => number_format((int) $user->created_at->diffInDays(now())), 'icon' => 'fa-calendar', 'unit' => 'วัน'],
        ['label' => 'รหัสสมาชิก', 'value' => $user->member_number ?? 'TP'.str_pad($user->id, 6, '0', STR_PAD_LEFT), 'icon' => 'fa-id-badge', 'note' => $user->email],
    ]" />

    {{-- ID Card Display --}}
    <div class="flex justify-center overflow-hidden py-4" x-data="{ scale: 1 }" x-init="scale = Math.min(1, $el.clientWidth / 450)" @resize.window="scale = Math.min(1, $el.clientWidth / 450)">
        <div class="relative flex-none" id="id-card-container" :style="'zoom:' + scale">
            {{-- ID Card --}}
            <div id="virtual-id-card" class="relative w-[450px] h-[280px] rounded-xl overflow-hidden transform transition-all duration-500 {{ $rankLevel >= 8 ? 'animate-glow-legend' : '' }}
                {{ $rankLevel >= 6 ? 'ring-4 ring-tr-gold-line' : '' }}">

                {{-- Background ตามระดับ Rank --}}
                @include('user.partials.id-card-background', ['rankLevel' => $rankLevel, 'rankColor' => $rankColor])

                {{-- Card Content --}}
                <div class="absolute inset-0 p-6 flex flex-col justify-between z-10">
                    {{-- Header Section --}}
                    <div class="flex justify-between items-start">
                        {{-- Logo & Title --}}
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-white/20">
                                <img src="{{ asset('images/brand/thaiprompt-mark.png') }}" alt="Thai Prompt" class="w-8 h-8 object-contain"
                                     onerror="this.src='https://ui-avatars.com/api/?name=TP&background=8B5CF6&color=fff&bold=true'">
                            </div>
                            <div>
                                <div class="text-white/80 text-xs font-medium tracking-wider uppercase">Member ID Card</div>
                                <div class="text-white text-lg font-bold tracking-wide">Thai Prompt</div>
                            </div>
                        </div>

                        {{-- Rank Badge --}}
                        <div class="text-center">
                            <div class="text-4xl mb-1 {{ $rankLevel >= 5 ? 'animate-bounce-slow' : '' }}">
                                {{ $rankBadge }}
                            </div>
                            <div class="text-white text-xs font-bold tracking-wider uppercase {{ $rankLevel >= 8 ? 'animate-pulse' : '' }}">
                                {{ $rankName }}
                            </div>
                        </div>
                    </div>

                    {{-- Member Info --}}
                    <div class="flex items-end justify-between">
                        {{-- Profile & Name --}}
                        <div class="flex items-center gap-4">
                            {{-- Profile Picture with rank border --}}
                            <div class="relative">
                                <div class="w-20 h-20 rounded-xl overflow-hidden {{ $rankLevel >= 8 ? 'ring-4 ring-tr-gold-line animate-pulse-slow' : '' }}
                                    {{ $rankLevel >= 6 && $rankLevel < 8 ? 'ring-3 ring-tr-border' : '' }}
                                    {{ $rankLevel >= 4 && $rankLevel < 6 ? 'ring-2 ring-tr-border' : '' }}">
                                    {{-- ใช้ profile_picture_url accessor พร้อม onerror fallback --}}
                                    <img src="{{ $user->profile_picture_url }}"
                                         alt="{{ $user->name }}"
                                         class="w-full h-full object-cover"
                                         onerror="this.onerror=null; this.src='https://ui-avatars.com/api/?name={{ urlencode(substr($user->name, 0, 1)) }}&background=6366f1&color=fff&size=200';">
                                </div>
                                {{-- Stars badge --}}
                                <div class="bg-black/40 absolute -bottom-2 -right-2 backdrop-blur-md rounded-full px-2 py-0.5">
                                    <div class="flex text-tr-warning text-xs">
                                        @for($i = 0; $i < min($rankStars, 5); $i++)
                                            <i class="fas fa-star"></i>
                                        @endfor
                                        @if($rankStars > 5)
                                            <span class="ml-1 text-white">+{{ $rankStars - 5 }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            {{-- Name & Details --}}
                            <div class="space-y-1">
                                <div class="text-white font-bold text-xl tracking-wide drop-shadow-lg">
                                    {{ Str::limit($user->name, 20) }}
                                </div>
                                <div class="text-white/80 text-sm font-medium">
                                    <i class="fas fa-award mr-1"></i>
                                    ระดับ {{ $rankNameTh }}
                                </div>
                                @if($user->member_number)
                                <div class="text-white/80 text-xs font-mono tracking-widest">
                                    ID: {{ $user->member_number }}
                                </div>
                                @endif
                            </div>
                        </div>

                        {{-- QR Code & Member Since --}}
                        <div class="text-right">
                            <div class="rounded-lg p-1.5 inline-block mb-2 bg-white">
                                <div class="w-14 h-14 flex items-center justify-center text-xs bg-gray-100">
                                    <i class="fas fa-qrcode text-2xl text-gray-500"></i>
                                </div>
                            </div>
                            <div class="text-white/80 text-xs">
                                เป็นสมาชิกตั้งแต่
                            </div>
                            <div class="text-white/80 text-sm font-semibold">
                                {{ $user->created_at->locale('th')->translatedFormat('M Y') }}
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Decorative Elements ตามระดับ --}}
                @include('user.partials.id-card-decorations', ['rankLevel' => $rankLevel])

                {{-- Holographic Overlay (Platinum ขึ้นไป) --}}
                @if($rankLevel >= 4)
                <div class="absolute inset-0 pointer-events-none z-20 opacity-30 {{ $rankLevel >= 6 ? 'animate-holographic' : 'animate-shimmer-slow' }}">
                    <div class="absolute inset-0 from-transparent to-transparent transform -translate-x-full"></div>
                </div>
                @endif
            </div>

            {{-- Card Shadow --}}
            <div class="bg-black/20 absolute -bottom-4 left-1/2 -translate-x-1/2 w-[90%] h-8 blur-xl rounded-full {{ $rankLevel >= 6 ? 'w-[95%] h-10' : '' }}
                {{ $rankLevel >= 8 ? 'w-full h-12 animate-pulse-slow' : '' }}"></div>
        </div>
    </div>

</div>

<style>
    @keyframes shimmer {
        0% { transform: translateX(-100%); }
        100% { transform: translateX(100%); }
    }

    @keyframes glow-legend {
        0%, 100% { box-shadow: 0 0 30px rgba(236, 72, 153, 0.5), 0 0 60px rgba(139, 92, 246, 0.3); }
        50% { box-shadow: 0 0 50px rgba(236, 72, 153, 0.7), 0 0 100px rgba(139, 92, 246, 0.5); }
    }

    .animate-shimmer {
        animation: shimmer 3s infinite;
    }

    .animate-shimmer-slow {
        animation: shimmer 5s infinite;
    }

    .animate-glow-legend {
        animation: glow-legend 3s ease-in-out infinite;
    }

    .animate-bounce-slow {
        animation: float 3s ease-in-out infinite;
    }

    .animate-pulse-slow {
        animation: pulse 3s ease-in-out infinite;
    }

    @keyframes float {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-5px); }
    }
</style>
@endsection
