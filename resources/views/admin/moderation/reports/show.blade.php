{{--
    แอดมิน: รายละเอียดรายงาน + ตัดสิน + แบน (admin.moderation.reports.show)
    ตัวแปร: report, targetReputation, reporterReputation, targetBanned, otherReports, defaultPoints
--}}
@extends('layouts.admin-v3')

@section('title', 'รายงาน #'.$report->id)

@section('content')
@php
    $modCatalog = \App\Services\Moderation\PartyCatalog::class;
    $modSourceUrl = match ($report->source_alias) {
        'shop' => \Illuminate\Support\Facades\Route::has('admin.ecommerce.orders.show') ? route('admin.ecommerce.orders.show', $report->source_id) : null,
        'rider-job' => \Illuminate\Support\Facades\Route::has('admin.rider-jobs.show') ? route('admin.rider-jobs.show', $report->source_id) : null,
        default => null,
    };
    $modSourceLabel = ['shop' => 'ออเดอร์ร้านค้า', 'fresh-market' => 'ออเดอร์ตลาดสด', 'rider-job' => 'งานไรเดอร์'][$report->source_alias] ?? 'ธุรกรรม';
@endphp
<div class="container mx-auto px-4 py-8">
    @include('admin.moderation.partials.nav', ['heading' => '🚩 รายงาน #'.$report->id])

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- รายละเอียด --}}
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                <div class="mb-4 flex flex-wrap items-center gap-3">
                    @include('admin.moderation.partials.status-pill', ['status' => $report->status])
                    <span class="rounded-full bg-rose-50 px-3 py-1 text-sm font-semibold text-rose-700 dark:bg-rose-900/30 dark:text-rose-200">{{ $report->category_label }}</span>
                    <span class="text-sm text-gray-500 dark:text-gray-400">หัก {{ $report->penalty_points }} คะแนน</span>
                </div>

                <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">ผู้รายงาน ({{ $modCatalog::roleLabel($report->reporter_role) }})</dt>
                        <dd class="font-semibold text-gray-900 dark:text-white">
                            <a class="hover:underline" href="{{ route('admin.moderation.party', [$report->reporter_role, $report->reporter_user_id]) }}">{{ $report->reporter?->name ?? '#'.$report->reporter_user_id }}</a>
                            <span class="ml-1 text-xs font-normal text-gray-500">ID {{ $report->reporter_user_id }}</span>
                        </dd>
                        <dd class="mt-1"><x-moderation.reputation-badge :summary="$reporterReputation" /></dd>
                    </div>
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">ผู้ถูกรายงาน ({{ $modCatalog::roleLabel($report->target_role) }})</dt>
                        <dd class="font-semibold text-gray-900 dark:text-white">
                            <a class="hover:underline" href="{{ route('admin.moderation.party', [$report->target_role, $report->target_user_id]) }}">{{ $report->target?->name ?? '#'.$report->target_user_id }}</a>
                            <span class="ml-1 text-xs font-normal text-gray-500">ID {{ $report->target_user_id }}</span>
                        </dd>
                        <dd class="mt-1"><x-moderation.reputation-badge :summary="$targetReputation" :detail="true" /></dd>
                    </div>
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">ธุรกรรม</dt>
                        <dd class="text-gray-900 dark:text-white">
                            {{ $modSourceLabel }} #{{ $report->source_id }}
                            @if($modSourceUrl)<a href="{{ $modSourceUrl }}" class="ml-2 text-indigo-600 hover:underline dark:text-indigo-400">เปิดดู</a>@endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">ส่งเมื่อ</dt>
                        <dd class="text-gray-900 dark:text-white">{{ $report->created_at?->format('d/m/Y H:i') }}</dd>
                    </div>
                </dl>

                <div class="mt-5">
                    <p class="mb-1 text-sm text-gray-500 dark:text-gray-400">รายละเอียดจากผู้รายงาน</p>
                    <p class="whitespace-pre-line rounded-lg bg-gray-50 p-3 text-sm text-gray-800 dark:bg-gray-900/50 dark:text-gray-100">{{ $report->detail ?: '— ไม่ได้ระบุ —' }}</p>
                </div>

                @if(! empty($report->evidence))
                    <div class="mt-4">
                        <p class="mb-1 text-sm text-gray-500 dark:text-gray-400">หลักฐาน</p>
                        <ul class="list-inside list-disc text-sm text-gray-800 dark:text-gray-100">
                            @foreach($report->evidence as $modEvidence)
                                <li class="break-all">
                                    @if(preg_match('#^https?://#i', (string) $modEvidence))
                                        <a href="{{ $modEvidence }}" target="_blank" rel="noopener noreferrer" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ $modEvidence }}</a>
                                    @else
                                        {{ $modEvidence }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if($report->resolved_at)
                    <div class="mt-4 rounded-lg bg-indigo-50 p-3 text-sm text-indigo-900 dark:bg-indigo-900/30 dark:text-indigo-100">
                        ตัดสินโดย {{ $report->admin?->name ?? '-' }} เมื่อ {{ $report->resolved_at->format('d/m/Y H:i') }}
                        @if($report->admin_note)<br>บันทึก: {{ $report->admin_note }}@endif
                    </div>
                @endif
            </section>

            <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                <h2 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">รายงานอื่นถึงคนนี้ (บทบาทเดียวกัน)</h2>
                @forelse($otherReports as $modOther)
                    <a href="{{ route('admin.moderation.reports.show', $modOther) }}" class="flex items-center justify-between border-b border-gray-100 py-2 text-sm last:border-0 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/50">
                        <span class="text-gray-800 dark:text-gray-100">#{{ $modOther->id }} · {{ $modOther->category_label }} · {{ $modOther->created_at?->format('d/m/Y') }}</span>
                        @include('admin.moderation.partials.status-pill', ['status' => $modOther->status])
                    </a>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">ไม่มี</p>
                @endforelse
            </section>
        </div>

        {{-- ตัดสิน + แบน --}}
        <div class="space-y-6">
            <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800"
                     x-data="{ status: @js(old('status', $report->status === 'open' ? 'upheld' : $report->status)), busy: false }">
                <h2 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">ตัดสินรายงาน</h2>
                <form method="POST" action="{{ route('admin.moderation.reports.resolve', $report) }}" class="space-y-3"
                      @submit="if (busy || (status !== 'upheld' && ! confirm(status === 'voided' ? 'ยืนยันปลดคะแนนของรายงานนี้?' : 'ยืนยันว่ารายงานนี้ไม่ผิด?'))) { $event.preventDefault(); return; } busy = true">
                    @csrf
                    <div class="grid grid-cols-1 gap-2">
                        @foreach(['upheld' => '✅ ยืนยัน (หักคะแนน)', 'dismissed' => '🙅 ไม่ผิด (ไม่หัก)', 'voided' => '♻️ ปลดคะแนน'] as $modValue => $modLabel)
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2 rounded-lg px-3 ring-1 ring-gray-200 dark:ring-gray-700"
                                   :class="status === @js($modValue) ? 'bg-indigo-50 ring-indigo-400 dark:bg-indigo-900/30' : ''">
                                <input type="radio" name="status" value="{{ $modValue }}" x-model="status" class="text-indigo-600">
                                <span class="text-sm text-gray-800 dark:text-gray-100">{{ $modLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div x-show="status === 'upheld'">
                        <label class="mb-1 block text-sm text-gray-600 dark:text-gray-300" for="mod-points">คะแนนที่หัก (ค่าเริ่มของหัวข้อ {{ $defaultPoints }})</label>
                        <input id="mod-points" type="number" name="penalty_points" min="0" max="100" value="{{ old('penalty_points', $report->penalty_points) }}"
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm text-gray-600 dark:text-gray-300" for="mod-note">บันทึกของแอดมิน (ไม่บังคับ)</label>
                        <textarea id="mod-note" name="admin_note" rows="3" maxlength="1000" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">{{ old('admin_note', $report->admin_note) }}</textarea>
                    </div>
                    @if($errors->any())
                        <p class="rounded-lg bg-rose-50 p-2 text-sm text-rose-700 dark:bg-rose-900/30 dark:text-rose-200">{{ $errors->first() }}</p>
                    @endif
                    <button type="submit" :disabled="busy" class="min-h-[44px] w-full rounded-lg bg-gradient-to-r from-indigo-600 to-purple-600 px-4 py-2 font-semibold text-white shadow-lg hover:from-indigo-700 hover:to-purple-700 disabled:opacity-60">บันทึกผล</button>
                </form>
            </section>

            @include('admin.moderation.partials.ban-form', [
                'banUserId' => $report->target_user_id,
                'banRole' => $report->target_role,
                'banName' => $report->target?->name,
                'isBanned' => $targetBanned,
                'banReason' => 'รายงาน #'.$report->id.': '.$report->category_label,
            ])
        </div>
    </div>
</div>
@endsection
