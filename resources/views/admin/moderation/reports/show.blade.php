{{--
    แอดมิน: รายละเอียดรายงาน + ตัดสิน + แบน (admin.moderation.reports.show)
    ตัวแปร: report, targetReputation, reporterReputation, targetBanned, otherReports, defaultPoints
--}}
@extends('layouts.admin-royal')

@section('title', 'รายงาน #'.$report->id)

@section('own-errors', '1')

@section('content')
@php
    $modCatalog = \App\Services\Moderation\PartyCatalog::class;
    $modSourceUrl = match ($report->source_alias) {
        'shop' => \Illuminate\Support\Facades\Route::has('admin.ecommerce.orders.show') ? route('admin.ecommerce.orders.show', $report->source_id) : null,
        'rider-job' => \Illuminate\Support\Facades\Route::has('admin.rider-jobs.show') ? route('admin.rider-jobs.show', $report->source_id) : null,
        default => null,
    };
    $modSourceLabel = ['shop' => 'ออเดอร์ร้านค้า', 'fresh-market' => 'ออเดอร์ตลาดไทยพร้อม', 'rider-job' => 'งานไรเดอร์'][$report->source_alias] ?? 'ธุรกรรม';
@endphp
<div class="">
    @include('admin.moderation.partials.nav', ['heading' => 'รายงาน #'.$report->id, 'icon' => 'fa-flag'])

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- รายละเอียด --}}
        <div class="space-y-6 lg:col-span-2">
            <section class="tr-card p-4 md:p-6">
                <div class="mb-4 flex flex-wrap items-center gap-3">
                    @include('admin.moderation.partials.status-pill', ['status' => $report->status])
                    <span class="rounded-full px-3 py-1 text-sm font-semibold text-tr-danger bg-tr-danger-soft">{{ $report->category_label }}</span>
                    <span class="text-sm text-tr-muted">หัก {{ $report->penalty_points }} คะแนน</span>
                </div>

                <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-tr-muted">ผู้รายงาน ({{ $modCatalog::roleLabel($report->reporter_role) }})</dt>
                        <dd class="font-semibold text-tr-ink">
                            <a class="hover:underline" href="{{ route('admin.moderation.party', [$report->reporter_role, $report->reporter_user_id]) }}">{{ $report->reporter?->name ?? '#'.$report->reporter_user_id }}</a>
                            <span class="ml-1 text-xs font-normal text-tr-muted">ID {{ $report->reporter_user_id }}</span>
                        </dd>
                        <dd class="mt-1"><x-moderation.reputation-badge :summary="$reporterReputation" /></dd>
                    </div>
                    <div>
                        <dt class="text-tr-muted">ผู้ถูกรายงาน ({{ $modCatalog::roleLabel($report->target_role) }})</dt>
                        <dd class="font-semibold text-tr-ink">
                            <a class="hover:underline" href="{{ route('admin.moderation.party', [$report->target_role, $report->target_user_id]) }}">{{ $report->target?->name ?? '#'.$report->target_user_id }}</a>
                            <span class="ml-1 text-xs font-normal text-tr-muted">ID {{ $report->target_user_id }}</span>
                        </dd>
                        <dd class="mt-1"><x-moderation.reputation-badge :summary="$targetReputation" :detail="true" /></dd>
                    </div>
                    <div>
                        <dt class="text-tr-muted">ธุรกรรม</dt>
                        <dd class="text-tr-ink">
                            {{ $modSourceLabel }} #{{ $report->source_id }}
                            @if($modSourceUrl)<a href="{{ $modSourceUrl }}" class="ml-2 text-tr-info hover:underline">เปิดดู</a>@endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-tr-muted">ส่งเมื่อ</dt>
                        <dd class="text-tr-ink">{{ $report->created_at?->format('d/m/Y H:i') }}</dd>
                    </div>
                </dl>

                <div class="mt-5">
                    <p class="mb-1 text-sm text-tr-muted">รายละเอียดจากผู้รายงาน</p>
                    <p class="whitespace-pre-line rounded-lg p-3 text-sm text-tr-ink bg-tr-sunken">{{ $report->detail ?: '— ไม่ได้ระบุ —' }}</p>
                </div>

                @if(! empty($report->evidence))
                    <div class="mt-4">
                        <p class="mb-1 text-sm text-tr-muted">หลักฐาน</p>
                        <ul class="list-inside list-disc text-sm text-tr-ink">
                            @foreach($report->evidence as $modEvidence)
                                <li class="break-all">
                                    @if(preg_match('#^https?://#i', (string) $modEvidence))
                                        <a href="{{ $modEvidence }}" target="_blank" rel="noopener noreferrer" class="text-tr-info hover:underline">{{ $modEvidence }}</a>
                                    @else
                                        {{ $modEvidence }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if($report->resolved_at)
                    <div class="mt-4 rounded-lg p-3 text-sm text-tr-info bg-tr-info-soft">
                        ตัดสินโดย {{ $report->admin?->name ?? '-' }} เมื่อ {{ $report->resolved_at->format('d/m/Y H:i') }}
                        @if($report->admin_note)<br>บันทึก: {{ $report->admin_note }}@endif
                    </div>
                @endif
            </section>

            <section class="tr-card p-4 md:p-6">
                <h2 class="mb-3 text-lg font-bold text-tr-ink"><i class="fas fa-clock-rotate-left mr-2 text-tr-gold-ink" aria-hidden="true"></i>รายงานอื่นถึงคนนี้ (บทบาทเดียวกัน)</h2>
                @forelse($otherReports as $modOther)
                    <a href="{{ route('admin.moderation.reports.show', $modOther) }}" class="flex items-center justify-between border-b border-tr-border py-2 text-sm last:border-0 hover:bg-tr-sunken">
                        <span class="text-tr-ink">#{{ $modOther->id }} · {{ $modOther->category_label }} · {{ $modOther->created_at?->format('d/m/Y') }}</span>
                        @include('admin.moderation.partials.status-pill', ['status' => $modOther->status])
                    </a>
                @empty
                    <p class="text-sm text-tr-muted">ไม่มี</p>
                @endforelse
            </section>
        </div>

        {{-- ตัดสิน + แบน --}}
        <div class="space-y-6">
            <section class="tr-card p-4 md:p-6"
                     x-data="{ status: @js(old('status', $report->status === 'open' ? 'upheld' : $report->status)) }">
                <h2 class="mb-3 text-lg font-bold text-tr-ink"><i class="fas fa-gavel mr-2 text-tr-gold-ink" aria-hidden="true"></i>ตัดสินรายงาน</h2>
                <form method="POST" action="{{ route('admin.moderation.reports.resolve', $report) }}" class="space-y-3"
                      :data-confirm="status === 'upheld' ? false : (status === 'voided' ? 'ยืนยันปลดคะแนนของรายงานนี้?' : 'ยืนยันว่ารายงานนี้ไม่ผิด?')" data-once>
                    @csrf
                    <div class="grid grid-cols-1 gap-2">
                        @foreach(['upheld' => ['fa-circle-check', 'ยืนยัน (หักคะแนน)'], 'dismissed' => ['fa-circle-xmark', 'ไม่ผิด (ไม่หัก)'], 'voided' => ['fa-rotate-left', 'ปลดคะแนน']] as $modValue => [$modIcon, $modLabel])
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2 rounded-lg px-3 ring-1 ring-tr-border"
                                   :class="status === @js($modValue) ? 'ring-tr-gold-line bg-tr-info-soft' : ''">
                                <input type="radio" name="status" value="{{ $modValue }}" x-model="status" class="text-tr-info">
                                <span class="text-sm text-tr-ink"><i class="fas {{ $modIcon }} mr-1" aria-hidden="true"></i>{{ $modLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div x-show="status === 'upheld'">
                        <label class="mb-1 block text-sm text-tr-muted" for="mod-points">คะแนนที่หัก (ค่าเริ่มของหัวข้อ {{ $defaultPoints }})</label>
                        <input id="mod-points" type="number" name="penalty_points" min="0" max="100" value="{{ old('penalty_points', $report->penalty_points) }}"
                               class="tr-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm text-tr-muted" for="mod-note">บันทึกของแอดมิน (ไม่บังคับ)</label>
                        <textarea id="mod-note" name="admin_note" rows="3" maxlength="1000" class="tr-textarea">{{ old('admin_note', $report->admin_note) }}</textarea>
                    </div>
                    @if($errors->any())
                        <p class="rounded-lg p-2 text-sm text-tr-danger bg-tr-danger-soft">{{ $errors->first() }}</p>
                    @endif
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกผล</button>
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
