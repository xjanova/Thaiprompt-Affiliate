@extends('layouts.admin-v3')

@section('title', 'รายละเอียดสมาชิก MLM')

@section('content')
<div class="container mx-auto px-4 py-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:justify-between md:items-center mb-6 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-900 dark:text-white flex items-center gap-2">
                <i class="fas fa-user-circle text-purple-600 dark:text-purple-400"></i>
                รายละเอียดสมาชิก MLM
            </h1>
            <p class="text-gray-600 dark:text-gray-400 dark:text-gray-400 mt-1">{{ $member->user->name }} ({{ $member->member_code }})</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('admin.mlm.members.genealogy', $member) }}"
               class="bg-gradient-to-r from-purple-600 to-pink-600 hover:from-purple-700 hover:to-pink-700 dark:from-purple-500 dark:to-pink-500 dark:hover:from-purple-600 dark:hover:to-pink-600 text-white px-6 py-3 rounded-xl flex items-center gap-2 shadow-lg hover:shadow-xl transition-all duration-200">
                <i class="fas fa-sitemap"></i>
                ดูผังสายงาน
            </a>
            <a href="{{ route('admin.mlm.members.index') }}"
               class="bg-gray-600 hover:bg-gray-700 dark:bg-gray-500 dark:hover:bg-gray-600 text-white px-6 py-3 rounded-xl flex items-center gap-2 shadow-lg hover:shadow-xl transition-all duration-200">
                <i class="fas fa-arrow-left"></i>
                กลับ
            </a>
        </div>
    </div>

    <!-- Member Info Card -->
    <div class="glass-fusion dark:bg-gray-800 rounded-xl shadow-lg p-6 mb-6" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <div class="flex flex-col md:flex-row items-start md:justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-20 h-20 bg-gradient-to-br from-purple-500 to-pink-500 rounded-full flex items-center justify-center text-white text-2xl font-bold shadow-lg">
                    {{ strtoupper(substr($member->user->name, 0, 2)) }}
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $member->user->name }}</h2>
                    <p class="text-gray-600 dark:text-gray-400 dark:text-gray-400 flex items-center gap-2">
                        <i class="fas fa-envelope text-sm"></i>
                        {{ $member->user->email }}
                    </p>
                    <div class="flex items-center gap-3 mt-2 flex-wrap">
                        <span class="inline-flex items-center px-3 py-1 text-xs rounded-full bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-400 font-medium">
                            <i class="fas fa-layer-group mr-1"></i>
                            {{ $member->plan?->display_name ?? 'ไม่มีแผน' }}
                        </span>
                        <span class="inline-flex items-center px-3 py-1 text-xs rounded-full font-semibold
                            {{ $member->status === 'active' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400' : '' }}
                            {{ $member->status === 'inactive' ? 'bg-gray-100/50 dark:bg-gray-800/50 text-gray-900 dark:text-white dark:bg-gray-700 dark:text-gray-400' : '' }}
                            {{ $member->status === 'suspended' ? 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' : '' }}">
                            <i class="fas fa-circle text-xs mr-1"></i>
                            {{ ucfirst($member->status) }}
                        </span>
                        @if($member->is_qualified)
                            <span class="inline-flex items-center px-3 py-1 text-xs rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400 font-medium">
                                <i class="fas fa-check-circle mr-1"></i>
                                Qualified
                            </span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="text-left md:text-right">
                <p class="text-sm text-gray-600 dark:text-gray-400 dark:text-gray-400">Member Code</p>
                <p class="text-2xl font-bold text-purple-600 dark:text-purple-400">{{ $member->member_code }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400 dark:text-gray-500 dark:text-gray-400 mt-1 flex items-center gap-1 md:justify-end">
                    <i class="fas fa-calendar-alt"></i>
                    เข้าร่วมเมื่อ {{ $member->joined_at->format('d/m/Y') }}
                </p>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
        <div class="style="background: var(--arrow-x-primary-gradient)" dark:from-blue-600 dark:to-blue-700 rounded-xl shadow-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-blue-100 text-sm">PV รวม</p>
                    <h3 class="text-3xl font-bold mt-1">{{ number_format($member->total_pv, 2) }}</h3>
                    <p class="text-blue-100 text-xs mt-1">Point Value</p>
                </div>
                <div class="glass-fusion rounded-full p-3" border border-white/20 dark:border-white/10>
                    <i class="fas fa-chart-line text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-emerald-500 to-emerald-600 dark:from-emerald-600 dark:to-emerald-700 rounded-xl shadow-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    {{-- total_earnings = คอม PV (mlm_commissions) เท่านั้น ไม่รวมค่า GP --}}
                    <p class="text-emerald-100 text-sm">คอม PV สะสม</p>
                    <h3 class="text-3xl font-bold mt-1">฿{{ number_format($member->total_earnings, 2) }}</h3>
                    <p class="text-emerald-100 text-xs mt-1">ค่าบริหาร GP: ฿{{ number_format($gpIncome, 2) }}</p>
                </div>
                <div class="glass-fusion rounded-full p-3" border border-white/20 dark:border-white/10>
                    <i class="fas fa-dollar-sign text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="style="background: var(--arrow-x-accent-gradient)" dark:from-purple-600 dark:to-purple-700 rounded-xl shadow-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-purple-100 text-sm">ผู้แนะนำโดยตรง</p>
                    <h3 class="text-3xl font-bold mt-1">{{ number_format($directReferrals) }}</h3>
                    <p class="text-purple-100 text-xs mt-1">สมัครด้วยรหัสของสมาชิกนี้</p>
                </div>
                <div class="glass-fusion rounded-full p-3" border border-white/20 dark:border-white/10>
                    <i class="fas fa-user-plus text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-pink-500 to-pink-600 dark:from-pink-600 dark:to-pink-700 rounded-xl shadow-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-pink-100 text-sm">ทีมผังผู้บริโภค (5 ชั้น)</p>
                    <h3 class="text-3xl font-bold mt-1">{{ number_format($consumerTeamTotal) }}</h3>
                    <p class="text-pink-100 text-xs mt-1">
                        @foreach($consumerLevelCounts as $lv => $cnt)
                            ชั้น {{ $lv }}: {{ number_format($cnt) }}@if(! $loop->last) · @endif
                        @endforeach
                    </p>
                </div>
                <div class="glass-fusion rounded-full p-3" border border-white/20 dark:border-white/10>
                    <i class="fas fa-users text-2xl"></i>
                </div>
            </div>
        </div>
    </div>

    {{-- ผังผู้บริหาร: ประเภทสมาชิก + แม่ในผังผู้บริหาร (ManagementTreeService) --}}
    <div class="glass-fusion dark:bg-gray-800 rounded-xl shadow-lg p-6 mb-6 border border-gray-200 dark:border-gray-700"
         x-data="{ type: @js(old('member_type', $member->member_type ?: 'consumer')) }">
        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-2 flex items-center gap-2">
            <i class="fas fa-sitemap text-indigo-500"></i>
            ผังผู้บริหาร
            @if($member->isBusiness())
                <a href="{{ route('admin.mlm.reports.management', ['member' => $member->id]) }}"
                   class="ml-auto text-sm font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                    <i class="fas fa-crown"></i> ดูผังแบบพีระมิด
                </a>
            @endif
        </h3>
        <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
            ตอนนี้:
            <span class="font-semibold">{{ $member->isBusiness() ? 'นักธุรกิจ' : 'ผู้บริโภค' }}</span>
            @if($member->isBusiness())
                · เป็นนักธุรกิจเมื่อ {{ $member->business_since?->format('d/m/Y H:i') ?? '-' }}
                · แม่ในผัง: {{ $managementParent ? $managementParent->member_code.' '.($managementParent->user?->name ?? '') : 'ไม่มี (บนสุดของผัง)' }}
                · ลูกตรงนักธุรกิจ {{ number_format($managementChildrenCount) }} คน
            @else
                · ผู้รับค่าบริหาร GP ชั้น 1 จากยอดซื้อของคนนี้: {{ $managementParent ? $managementParent->member_code.' '.($managementParent->user?->name ?? '') : 'ไม่มี (เข้ากระเป๋ากลาง)' }}
            @endif
        </p>

        @if($errors->hasAny(['member_type', 'management_parent_code', 'management_top']))
            <div class="mb-4 p-3 rounded-lg bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 text-sm">
                @foreach($errors->only(['member_type', 'management_parent_code', 'management_top']) as $message)
                    <div>{{ $message }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('admin.mlm.members.management', $member) }}" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
            @csrf
            <div>
                <label for="mm-type" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">ประเภทสมาชิก</label>
                <select id="mm-type" name="member_type" x-model="type"
                        class="w-full min-h-[44px] rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white px-3">
                    <option value="consumer">ผู้บริโภค (ผังผู้บริโภคเท่านั้น)</option>
                    <option value="business">นักธุรกิจ (อยู่ในผังผู้บริหารด้วย)</option>
                </select>
            </div>
            <div x-show="type === 'business'">
                <label for="mm-parent" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">รหัสสมาชิกของแม่ในผังผู้บริหาร</label>
                <input id="mm-parent" type="text" name="management_parent_code" maxlength="64" value="{{ old('management_parent_code') }}"
                       placeholder="เว้นว่าง = ระบบหาให้ / คงแม่เดิม"
                       class="w-full min-h-[44px] rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white px-3">
                <label class="mt-2 flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                    <input type="hidden" name="management_top" value="0">
                    <input type="checkbox" name="management_top" value="1" class="rounded">
                    ไว้บนสุดของผัง (ไม่มีแม่)
                </label>
            </div>
            <div>
                <button type="submit"
                        onclick="return confirm('ยืนยันเปลี่ยนประเภท/ผังผู้บริหารของสมาชิกนี้? ถ้าเปลี่ยนเป็นผู้บริโภค ลูกในผังผู้บริหารจะย้ายไปอยู่ใต้แม่ของคนนี้')"
                        class="w-full md:w-auto min-h-[44px] px-6 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-600 text-white font-medium transition">
                    <i class="fas fa-save mr-1"></i> บันทึก
                </button>
            </div>
        </form>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-3">
            เปลี่ยนเป็นผู้บริโภค → ลูกนักธุรกิจของคนนี้ย้ายไปอยู่ใต้แม่ของคนนี้ (ผังไม่ขาด) · ผังผู้บริโภค (PV) ไม่เปลี่ยน
        </p>
    </div>

    <!-- Volume Retention Status -->
    <div class="glass-fusion dark:bg-gray-800 rounded-xl shadow-lg p-6 mb-6 border border-gray-200 dark:border-gray-700">
        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
            <i class="fas fa-heartbeat text-rose-500"></i>
            สถานะรักษายอด (Volume Retention)
        </h3>

        @if(!$retentionStatus['retention_enabled'])
            <div class="p-4 bg-gray-100 dark:bg-gray-700/50 rounded-xl text-center">
                <i class="fas fa-pause-circle text-gray-400 text-2xl mb-2"></i>
                <p class="text-sm text-gray-600 dark:text-gray-400">ระบบรักษายอดปิดอยู่ — สมาชิกทุกคนรับคอมมิชชั่นได้โดยไม่ต้องรักษายอด</p>
            </div>
        @else
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
                {{-- สถานะ --}}
                <div class="bg-gray-50 dark:bg-gray-900/50 rounded-xl p-4">
                    <div class="text-xs text-gray-600 dark:text-gray-400 mb-1">สถานะ</div>
                    <div class="flex items-center gap-2">
                        @if($retentionStatus['status'] === 'active')
                            <span class="w-3 h-3 bg-green-500 rounded-full animate-pulse"></span>
                            <span class="font-semibold text-green-600 dark:text-green-400">Active</span>
                        @elseif($retentionStatus['status'] === 'grace_period')
                            <span class="w-3 h-3 bg-yellow-500 rounded-full animate-pulse"></span>
                            <span class="font-semibold text-yellow-600 dark:text-yellow-400">Grace Period</span>
                        @else
                            <span class="w-3 h-3 bg-red-500 rounded-full"></span>
                            <span class="font-semibold text-red-600 dark:text-red-400">Inactive</span>
                        @endif
                    </div>
                </div>

                {{-- PV เดือนนี้ --}}
                <div class="bg-gray-50 dark:bg-gray-900/50 rounded-xl p-4">
                    <div class="text-xs text-gray-600 dark:text-gray-400 mb-1">PV เดือนนี้</div>
                    <div class="text-xl font-bold text-purple-600 dark:text-purple-400">
                        {{ number_format($retentionStatus['monthly_pv'], 1) }}
                        <span class="text-xs font-normal text-gray-500">/ {{ number_format($retentionStatus['required_pv'], 0) }}</span>
                    </div>
                </div>

                {{-- PV ที่เหลือ --}}
                <div class="bg-gray-50 dark:bg-gray-900/50 rounded-xl p-4">
                    <div class="text-xs text-gray-600 dark:text-gray-400 mb-1">PV ที่ต้องทำเพิ่ม</div>
                    <div class="text-xl font-bold {{ $retentionStatus['remaining_pv'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">
                        @if($retentionStatus['remaining_pv'] > 0)
                            {{ number_format($retentionStatus['remaining_pv'], 1) }} PV
                        @else
                            <i class="fas fa-check-circle"></i> ครบแล้ว
                        @endif
                    </div>
                </div>

                {{-- ซื้อล่าสุด --}}
                <div class="bg-gray-50 dark:bg-gray-900/50 rounded-xl p-4">
                    <div class="text-xs text-gray-600 dark:text-gray-400 mb-1">ซื้อล่าสุดเมื่อ</div>
                    <div class="text-xl font-bold text-gray-900 dark:text-white">
                        @if($retentionStatus['days_since_last_purchase'] !== null)
                            {{ $retentionStatus['days_since_last_purchase'] }}
                            <span class="text-xs font-normal text-gray-500">วันที่แล้ว</span>
                        @else
                            <span class="text-sm text-gray-400">ไม่เคยซื้อ</span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Progress Bar --}}
            <div>
                <div class="flex items-center justify-between text-sm mb-1">
                    <span class="text-gray-600 dark:text-gray-400">ความคืบหน้า PV</span>
                    <span class="font-semibold {{ $retentionStatus['pv_percentage'] >= 100 ? 'text-green-600' : 'text-rose-600' }}">{{ $retentionStatus['pv_percentage'] }}%</span>
                </div>
                <div class="h-3 bg-gray-200 dark:bg-gray-700 rounded-full overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-500 {{ $retentionStatus['pv_percentage'] >= 100 ? 'bg-gradient-to-r from-green-500 to-emerald-500' : ($retentionStatus['pv_percentage'] >= 50 ? 'bg-gradient-to-r from-yellow-500 to-orange-500' : 'bg-gradient-to-r from-red-500 to-rose-500') }}"
                         style="width: {{ min(100, $retentionStatus['pv_percentage']) }}%"></div>
                </div>
            </div>

            @if($retentionStatus['in_grace_period'])
                <div class="mt-3 p-3 bg-yellow-50 dark:bg-yellow-900/20 rounded-xl border border-yellow-200 dark:border-yellow-800">
                    <p class="text-xs text-yellow-700 dark:text-yellow-400 flex items-center gap-2">
                        <i class="fas fa-exclamation-triangle"></i>
                        สมาชิกอยู่ในช่วง Grace Period — ยังรับคอมมิชชั่นได้อีก {{ $retentionStatus['grace_days'] - ($retentionStatus['days_since_last_purchase'] ?? 0) }} วัน
                    </p>
                </div>
            @endif
        @endif
    </div>

    <!-- Relationship Info -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <!-- Unilevel Structure -->
        <div class="glass-fusion dark:bg-gray-800 rounded-xl shadow-lg p-6" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                <i class="fas fa-network-wired text-blue-600 dark:text-blue-400"></i>
                โครงสร้าง Unilevel
            </h3>
            <div class="space-y-3">
                @if($member->unilevelSponsor)
                    <div class="flex items-center justify-between p-4 bg-blue-50 dark:bg-blue-900/20 rounded-xl border border-blue-100 dark:border-blue-800">
                        <div>
                            <p class="text-sm text-gray-600 dark:text-gray-400 dark:text-gray-400">ผู้สนับสนุน</p>
                            <p class="font-semibold text-gray-900 dark:text-white">{{ $member->unilevelSponsor->user->name }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 dark:text-gray-500 dark:text-gray-400">{{ $member->unilevelSponsor->member_code }}</p>
                        </div>
                        <a href="{{ route('admin.mlm.members.show', $member->unilevelSponsor) }}"
                           class="px-3 py-2 bg-blue-600 hover:bg-blue-700 dark:bg-blue-500 dark:hover:bg-blue-600 text-white rounded-xl transition">
                            <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                @else
                    <div class="p-4 bg-gray-100/50 dark:bg-gray-800/50/50 dark:bg-gray-800/50 dark:bg-gray-700/50 rounded-xl border border-gray-200 dark:border-gray-700 dark:border-gray-600">
                        <p class="text-sm text-gray-500 dark:text-gray-400 dark:text-gray-400 italic flex items-center gap-2">
                            <i class="fas fa-info-circle"></i>
                            ไม่มีผู้สนับสนุน (Root Member)
                        </p>
                    </div>
                @endif

                <div class="p-4 bg-gradient-to-r from-blue-50 to-indigo-50 dark:from-blue-900/20 dark:to-indigo-900/20 rounded-xl border border-blue-100 dark:border-blue-800">
                    <p class="text-sm text-gray-600 dark:text-gray-400 dark:text-gray-400 mb-1">ระดับ Unilevel</p>
                    <p class="text-2xl font-bold text-blue-600 dark:text-blue-400 flex items-center gap-2">
                        <i class="fas fa-layer-group"></i>
                        Level {{ $member->unilevel_level }}
                    </p>
                </div>

                <div class="p-4 bg-gradient-to-r from-purple-50 to-pink-50 dark:from-purple-900/20 dark:to-pink-900/20 rounded-xl border border-purple-100 dark:border-purple-800">
                    <p class="text-sm text-gray-600 dark:text-gray-400 dark:text-gray-400 mb-1">ลูกทีมโดยตรง</p>
                    <p class="text-2xl font-bold text-purple-600 dark:text-purple-400 flex items-center gap-2">
                        <i class="fas fa-user-friends"></i>
                        {{ $member->unilevelChildren->count() }} คน
                    </p>
                </div>
            </div>
        </div>

        {{-- Binary = ระบบเดิม แสดงเฉพาะตอนเปิดใช้ binary_enabled --}}
        @if($binaryEnabled)
        <!-- Binary Structure -->
        <div class="glass-fusion dark:bg-gray-800 rounded-xl shadow-lg p-6" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                <i class="fas fa-code-branch text-purple-600 dark:text-purple-400"></i>
                โครงสร้าง Binary
            </h3>
            <div class="space-y-3">
                @if($member->binaryParent)
                    <div class="flex items-center justify-between p-4 bg-purple-50 dark:bg-purple-900/20 rounded-xl border border-purple-100 dark:border-purple-800">
                        <div>
                            <p class="text-sm text-gray-600 dark:text-gray-400 dark:text-gray-400">Parent</p>
                            <p class="font-semibold text-gray-900 dark:text-white">{{ $member->binaryParent->user->name }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 dark:text-gray-500 dark:text-gray-400">{{ $member->binaryParent->member_code }}</p>
                        </div>
                        <span class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-full {{ $member->binary_position === 'left' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400' : 'bg-pink-100 text-pink-800 dark:bg-pink-900/30 dark:text-pink-400' }}">
                            <i class="fas fa-{{ $member->binary_position === 'left' ? 'arrow-left' : 'arrow-right' }} mr-1"></i>
                            {{ ucfirst($member->binary_position) }}
                        </span>
                    </div>
                @else
                    <div class="p-4 bg-gray-100/50 dark:bg-gray-800/50/50 dark:bg-gray-800/50 dark:bg-gray-700/50 rounded-xl border border-gray-200 dark:border-gray-700 dark:border-gray-600">
                        <p class="text-sm text-gray-500 dark:text-gray-400 dark:text-gray-400 italic flex items-center gap-2">
                            <i class="fas fa-info-circle"></i>
                            ไม่มี Parent (Root Member)
                        </p>
                    </div>
                @endif

                <div class="grid grid-cols-2 gap-3">
                    <div class="p-4 bg-blue-50 dark:bg-blue-900/20 rounded-xl border border-blue-100 dark:border-blue-800">
                        <p class="text-xs text-gray-600 dark:text-gray-400 dark:text-gray-400 mb-1 flex items-center gap-1">
                            <i class="fas fa-arrow-left"></i>
                            Left Leg PV
                        </p>
                        <p class="text-xl font-bold text-blue-600 dark:text-blue-400">{{ number_format($member->left_leg_pv, 2) }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 dark:text-gray-500 dark:text-gray-400 mt-1">{{ $member->left_leg_members }} สมาชิก</p>
                    </div>
                    <div class="p-4 bg-pink-50 dark:bg-pink-900/20 rounded-xl border border-pink-100 dark:border-pink-800">
                        <p class="text-xs text-gray-600 dark:text-gray-400 dark:text-gray-400 mb-1 flex items-center gap-1">
                            <i class="fas fa-arrow-right"></i>
                            Right Leg PV
                        </p>
                        <p class="text-xl font-bold text-pink-600 dark:text-pink-400">{{ number_format($member->right_leg_pv, 2) }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 dark:text-gray-500 dark:text-gray-400 mt-1">{{ $member->right_leg_members }} สมาชิก</p>
                    </div>
                </div>

                @if($member->carried_left_pv > 0 || $member->carried_right_pv > 0)
                    <div class="p-4 bg-yellow-50 dark:bg-yellow-900/20 rounded-xl border border-yellow-200 dark:border-yellow-700">
                        <p class="text-sm text-gray-700 dark:text-gray-300 dark:text-gray-300 mb-2 flex items-center gap-2">
                            <i class="fas fa-forward text-yellow-600 dark:text-yellow-400"></i>
                            Carry Forward PV
                        </p>
                        <div class="flex justify-between text-sm text-gray-600 dark:text-gray-400 dark:text-gray-400">
                            <span>Left: <strong class="text-gray-900 dark:text-white">{{ number_format($member->carried_left_pv, 2) }}</strong></span>
                            <span>Right: <strong class="text-gray-900 dark:text-white">{{ number_format($member->carried_right_pv, 2) }}</strong></span>
                        </div>
                    </div>
                @endif
            </div>
        </div>
        @endif
    </div>

    <!-- Recent Commissions -->
    <div class="glass-fusion dark:bg-gray-800 rounded-xl shadow-lg mb-6" border border-white/20 dark:border-white/10>
        <div class="p-6 border-b border-gray-200 dark:border-gray-700 dark:border-gray-700">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center gap-2">
                    <i class="fas fa-money-bill-wave text-emerald-600 dark:text-emerald-400"></i>
                    คอมมิชชั่นล่าสุด
                </h3>
                <a href="{{ route('admin.mlm.commissions.index', ['member_id' => $member->id]) }}"
                   class="text-blue-600 dark:text-blue-400 hover:underline text-sm font-medium flex items-center gap-1">
                    ดูทั้งหมด
                    <i class="fas fa-arrow-right text-xs"></i>
                </a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gradient-to-r from-gray-50 to-gray-100 dark:from-gray-700 dark:to-gray-700">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-calendar mr-1"></i>วันที่
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-tag mr-1"></i>ประเภท
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-user mr-1"></i>จาก
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-dollar-sign mr-1"></i>จำนวน
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-info-circle mr-1"></i>สถานะ
                        </th>
                    </tr>
                </thead>
                <tbody class="glass-fusion dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($member->commissions as $commission)
                    <tr class="hover:bg-gray-100/50 dark:bg-gray-800/50/50 dark:bg-gray-800/50 dark:hover:bg-gray-700 transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
                            {{ $commission->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full
                                {{ $commission->type === 'unilevel' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400' : '' }}
                                {{ $commission->type === 'binary' ? 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-400' : '' }}
                                {{ $commission->type === 'direct_sponsor' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400' : '' }}">
                                {{ ucfirst($commission->type) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 dark:text-gray-400 dark:text-gray-400">
                            @if($commission->fromMember)
                                {{ $commission->fromMember->user->name }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-emerald-600 dark:text-emerald-400">
                            ฿{{ number_format($commission->commission_amount, 2) }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full
                                {{ $commission->status === 'pending' ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400' : '' }}
                                {{ $commission->status === 'approved' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400' : '' }}
                                {{ $commission->status === 'paid' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400' : '' }}">
                                {{ ucfirst($commission->status) }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400 dark:text-gray-400">
                            <i class="fas fa-inbox text-4xl mb-3"></i>
                            <p class="text-lg">ยังไม่มีคอมมิชชั่น</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent PV Transactions -->
    <div class="glass-fusion dark:bg-gray-800 rounded-xl shadow-lg" border border-white/20 dark:border-white/10>
        <div class="p-6 border-b border-gray-200 dark:border-gray-700 dark:border-gray-700">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center gap-2">
                <i class="fas fa-exchange-alt text-purple-600 dark:text-purple-400"></i>
                ธุรกรรม PV ล่าสุด
            </h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gradient-to-r from-gray-50 to-gray-100 dark:from-gray-700 dark:to-gray-700">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-calendar mr-1"></i>วันที่
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-tag mr-1"></i>ประเภท
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-chart-bar mr-1"></i>PV
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-dollar-sign mr-1"></i>ยอดขาย
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 dark:text-gray-300 dark:text-gray-300 uppercase tracking-wider">
                            <i class="fas fa-file-alt mr-1"></i>คำอธิบาย
                        </th>
                    </tr>
                </thead>
                <tbody class="glass-fusion dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($member->pvTransactions as $transaction)
                    <tr class="hover:bg-gray-100/50 dark:bg-gray-800/50/50 dark:bg-gray-800/50 dark:hover:bg-gray-700 transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
                            {{ $transaction->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full
                                {{ $transaction->transaction_type === 'purchase' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400' : '' }}
                                {{ $transaction->transaction_type === 'adjustment' ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400' : '' }}">
                                {{ ucfirst($transaction->transaction_type) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-purple-600 dark:text-purple-400">
                            {{ number_format($transaction->pv_amount, 2) }} PV
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900 dark:text-gray-100">
                            ฿{{ number_format($transaction->sales_amount, 2) }}
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400 dark:text-gray-400">
                            {{ $transaction->description }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400 dark:text-gray-400">
                            <i class="fas fa-inbox text-4xl mb-3"></i>
                            <p class="text-lg">ยังไม่มีธุรกรรม PV</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
