{{--
    Admin - รายละเอียดข้อร้องเรียน
--}}
@extends('layouts.admin-v3')

@section('title', 'ข้อร้องเรียน #' . $dispute->dispute_number)

@section('own-errors', '1')

@section('content')
<div class="space-y-6" x-data="{ showResolveModal: {{ $errors->any() ? 'true' : 'false' }}, resolution: @js(old('resolution', '')), submitting: false }">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-bold text-tr-ink">
                    ข้อร้องเรียน #{{ $dispute->dispute_number }}
                </h1>
                @switch($dispute->priority)
                    @case('critical')
                        <span class="px-3 py-1 text-sm font-bold text-tr-danger rounded-full animate-pulse bg-tr-danger-soft">
                            <i class="fas fa-fire mr-1"></i>วิกฤต
                        </span>
                        @break
                    @case('high')
                        <span class="px-3 py-1 text-sm font-bold text-tr-warning rounded-full bg-tr-warning-soft">
                            สูง
                        </span>
                        @break
                @endswitch
            </div>
            <p class="text-sm text-tr-muted mt-1">
                สร้างเมื่อ {{ $dispute->created_at->format('d/m/Y H:i') }}
            </p>
        </div>
        <div class="flex gap-3">
            <a href="{{ route('admin.anti-abuse.disputes') }}"
               class="inline-flex items-center gap-2 px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition-colors bg-tr-sunken">
                <i class="fas fa-arrow-left"></i>
                กลับ
            </a>
            @if($dispute->isOpen())
                <button @click="showResolveModal = true"
                        class="inline-flex items-center gap-2 px-4 py-2 hover:opacity-90 text-white rounded-lg font-medium transition-colors bg-tr-success-fill">
                    <i class="fas fa-gavel"></i>
                    ตัดสิน
                </button>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Content --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Dispute Details --}}
            <div class="rounded-xl p-6 bg-tr-surface">
                <h2 class="text-lg font-bold text-tr-ink mb-4">
                    <i class="fas fa-file-alt text-tr-gold-ink mr-2"></i>
                    รายละเอียดข้อร้องเรียน
                </h2>

                <div class="space-y-4">
                    <div>
                        <label class="text-sm text-tr-muted">หัวข้อ</label>
                        <p class="text-lg font-semibold text-tr-ink">{{ $dispute->title }}</p>
                    </div>

                    <div>
                        <label class="text-sm text-tr-muted">ประเภท</label>
                        <p class="text-tr-ink">{{ $dispute->getDisputeTypeLabel() }}</p>
                    </div>

                    <div>
                        <label class="text-sm text-tr-muted">รายละเอียด</label>
                        <div class="mt-1 p-4 rounded-lg bg-tr-sunken">
                            <p class="text-tr-ink whitespace-pre-wrap">{{ $dispute->description }}</p>
                        </div>
                    </div>

                    {{-- Evidence Files --}}
                    @if($dispute->evidence_files && count($dispute->evidence_files) > 0)
                        <div>
                            <label class="text-sm text-tr-muted">หลักฐาน ({{ count($dispute->evidence_files) }} ไฟล์)</label>
                            <div class="mt-2 grid grid-cols-2 md:grid-cols-4 gap-3">
                                @foreach($dispute->evidence_files as $file)
                                    <a href="{{ asset('storage/' . $file) }}" target="_blank"
                                       class="block aspect-square rounded-lg overflow-hidden hover:opacity-80 transition-opacity bg-tr-sunken">
                                        <img src="{{ asset('storage/' . $file) }}" alt="หลักฐาน" class="w-full h-full object-cover">
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Booking Info --}}
            @if($dispute->booking)
                <div class="rounded-xl p-6 bg-tr-surface">
                    <h2 class="text-lg font-bold text-tr-ink mb-4">
                        <i class="fas fa-calendar-check text-tr-info mr-2"></i>
                        ข้อมูลการจอง
                    </h2>

                    <div class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <label class="text-tr-muted">หมายเลข</label>
                            <p class="font-mono text-tr-ink">{{ $dispute->booking->booking_number }}</p>
                        </div>
                        <div>
                            <label class="text-tr-muted">บริการ</label>
                            <p class="text-tr-ink">{{ $dispute->booking->service?->name ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="text-tr-muted">สถานะ</label>
                            <p class="text-tr-ink">{{ $dispute->booking->getStatusLabel() ?? $dispute->booking->status }}</p>
                        </div>
                        <div>
                            <label class="text-tr-muted">ยอดรวม</label>
                            <p class="font-bold text-tr-gold-ink">฿{{ number_format($dispute->booking->total_amount, 2) }}</p>
                        </div>
                    </div>

                    @if($dispute->booking->customer_latitude && $dispute->booking->customer_longitude)
                        <div class="mt-4">
                            <a href="{{ route('admin.anti-abuse.location-history', $dispute->booking) }}"
                               class="inline-flex items-center gap-2 px-4 py-2 text-tr-info rounded-lg hover:bg-tr-info-soft transition-colors bg-tr-info-soft">
                                <i class="fas fa-map-marked-alt"></i>
                                ดูประวัติตำแหน่ง GPS
                            </a>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Resolution (if resolved) --}}
            @if($dispute->resolved_at)
                <div class="rounded-xl p-6 border border-tr-success bg-tr-success-soft">
                    <h2 class="text-lg font-bold text-tr-success mb-4">
                        <i class="fas fa-gavel mr-2"></i>
                        ผลการตัดสิน
                    </h2>

                    <div class="space-y-3">
                        <div>
                            <label class="text-sm text-tr-success">ผลการตัดสิน</label>
                            <p class="text-lg font-semibold text-tr-success">{{ $dispute->getStatusLabel() }}</p>
                        </div>

                        @if($dispute->resolution_notes)
                            <div>
                                <label class="text-sm text-tr-success">หมายเหตุ</label>
                                <p class="text-tr-success">{{ $dispute->resolution_notes }}</p>
                            </div>
                        @endif

                        <div class="grid grid-cols-2 gap-4">
                            @if($dispute->refund_amount > 0)
                                <div>
                                    <label class="text-sm text-tr-success">ยอดคืนเงิน</label>
                                    <p class="text-lg font-bold text-tr-success">฿{{ number_format($dispute->refund_amount, 2) }}</p>
                                </div>
                            @endif
                            @if($dispute->penalty_amount > 0)
                                <div>
                                    <label class="text-sm text-tr-success">ค่าปรับ</label>
                                    <p class="text-lg font-bold text-tr-warning">฿{{ number_format($dispute->penalty_amount, 2) }}</p>
                                </div>
                            @endif
                        </div>

                        <div class="text-sm text-tr-success">
                            ตัดสินโดย {{ $dispute->handler?->name ?? 'N/A' }} เมื่อ {{ $dispute->resolved_at->format('d/m/Y H:i') }}
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            {{-- Status --}}
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4">สถานะ</h3>

                <div class="flex items-center gap-3 mb-4">
                    @switch($dispute->status)
                        @case('pending')
                            <div class="p-3 rounded-full bg-tr-warning-soft">
                                <i class="fas fa-clock text-2xl text-tr-warning"></i>
                            </div>
                            <div>
                                <p class="font-semibold text-tr-warning">รอตรวจสอบ</p>
                                <p class="text-sm text-tr-muted">รอ Admin ตรวจสอบ</p>
                            </div>
                            @break
                        @case('investigating')
                            <div class="p-3 rounded-full bg-tr-info-soft">
                                <i class="fas fa-search text-2xl text-tr-info"></i>
                            </div>
                            <div>
                                <p class="font-semibold text-tr-info">กำลังสอบสวน</p>
                                <p class="text-sm text-tr-muted">อยู่ระหว่างการสอบสวน</p>
                            </div>
                            @break
                        @case('resolved_favor_reporter')
                        @case('resolved_favor_accused')
                        @case('resolved_mutual')
                            <div class="p-3 rounded-full bg-tr-success-soft">
                                <i class="fas fa-check-circle text-2xl text-tr-success"></i>
                            </div>
                            <div>
                                <p class="font-semibold text-tr-success">แก้ไขแล้ว</p>
                                <p class="text-sm text-tr-muted">ตัดสินเรียบร้อยแล้ว</p>
                            </div>
                            @break
                        @default
                            <div class="p-3 rounded-full bg-tr-sunken">
                                <i class="fas fa-folder text-2xl text-tr-muted"></i>
                            </div>
                            <div>
                                <p class="font-semibold text-tr-muted">{{ $dispute->getStatusLabel() }}</p>
                            </div>
                    @endswitch
                </div>

                @if($dispute->isOpen())
                    <form action="{{ route('admin.anti-abuse.disputes.status', $dispute) }}" method="POST">
                        @csrf
                        <select name="status" onchange="if (this.value) this.form.submit()"
                                class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink bg-tr-surface">
                            <option value="">-- เปลี่ยนสถานะ --</option>
                            <option value="investigating">กำลังสอบสวน</option>
                            <option value="awaiting_response">รอคำชี้แจง</option>
                        </select>
                    </form>
                @endif
            </div>

            {{-- Reporter --}}
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4">
                    <i class="fas fa-user-edit text-tr-info mr-2"></i>
                    ผู้ร้องเรียน
                </h3>

                @if($dispute->reporter_type === 'user' && $dispute->reporterUser)
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-lg bg-tr-raised border border-tr-gold-line">
                            {{ substr($dispute->reporterUser->name, 0, 1) }}
                        </div>
                        <div>
                            <p class="font-semibold text-tr-ink">{{ $dispute->reporterUser->name }}</p>
                            <p class="text-sm text-tr-muted">ลูกค้า</p>
                        </div>
                    </div>
                    @if($reporterTrustScore)
                        <div class="flex items-center justify-between p-3 rounded-lg bg-tr-sunken">
                            <span class="text-sm text-tr-muted">Trust Score</span>
                            <span class="font-bold {{ $reporterTrustScore->trust_score >= 60 ? 'text-tr-success' : 'text-tr-danger' }}">
                                {{ number_format($reporterTrustScore->trust_score, 0) }}
                            </span>
                        </div>
                    @endif
                @elseif($dispute->reporter_type === 'system')
                    <p class="text-tr-muted">ระบบสร้างอัตโนมัติ</p>
                @endif
            </div>

            {{-- Accused --}}
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="font-bold text-tr-ink mb-4">
                    <i class="fas fa-user-times text-tr-danger mr-2"></i>
                    ผู้ถูกร้องเรียน
                </h3>

                @if($dispute->accused_type === 'user' && $dispute->accusedUser)
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-lg bg-tr-raised border border-tr-gold-line">
                            {{ substr($dispute->accusedUser->name, 0, 1) }}
                        </div>
                        <div>
                            <p class="font-semibold text-tr-ink">{{ $dispute->accusedUser->name }}</p>
                            <p class="text-sm text-tr-muted">ลูกค้า</p>
                        </div>
                    </div>
                @elseif($dispute->accused_type === 'provider' && $dispute->accusedProvider)
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-lg bg-tr-raised border border-tr-gold-line">
                            {{ substr($dispute->accusedProvider->display_name, 0, 1) }}
                        </div>
                        <div>
                            <p class="font-semibold text-tr-ink">{{ $dispute->accusedProvider->display_name }}</p>
                            <p class="text-sm text-tr-muted">ผู้ให้บริการ</p>
                        </div>
                    </div>
                @endif

                @if($accusedTrustScore)
                    <div class="flex items-center justify-between p-3 rounded-lg mb-3 bg-tr-sunken">
                        <span class="text-sm text-tr-muted">Trust Score</span>
                        <span class="font-bold {{ $accusedTrustScore->trust_score >= 60 ? 'text-tr-success' : 'text-tr-danger' }}">
                            {{ number_format($accusedTrustScore->trust_score, 0) }}
                        </span>
                    </div>
                    <a href="{{ route('admin.anti-abuse.trust-scores.show', $accusedTrustScore) }}"
                       class="text-sm text-tr-gold-ink hover:text-tr-gold-ink">
                        ดูประวัติ Trust Score <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                @endif
            </div>
        </div>
    </div>

    {{-- Resolve Modal --}}
    <div x-show="showResolveModal" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100">
        <div class="flex items-center justify-center min-h-screen px-4">
            <div class="bg-black/50 fixed inset-0" @click="showResolveModal = false"></div>

            <div class="relative rounded-xl max-w-lg w-full p-6 bg-tr-surface">
                <h3 class="text-xl font-bold text-tr-ink mb-6">
                    <i class="fas fa-gavel text-tr-gold-ink mr-2"></i>
                    ตัดสินข้อร้องเรียน
                </h3>

                <form action="{{ route('admin.anti-abuse.disputes.resolve', $dispute) }}" method="POST" @submit="submitting = true">
                    @csrf

                    @if($errors->any())
                        <div class="mb-4 p-3 rounded-lg text-sm text-tr-danger bg-tr-danger-soft">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-1">ผลการตัดสิน</label>
                            <select name="resolution" required x-model="resolution"
                                    class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink bg-tr-surface">
                                <option value="">-- เลือกผลการตัดสิน --</option>
                                <option value="favor_reporter">ตัดสินให้ผู้ร้องเรียน (ผู้ถูกร้องผิด)</option>
                                <option value="favor_accused">ตัดสินให้ผู้ถูกร้อง (ผู้ร้องกล่าวเท็จ)</option>
                                <option value="mutual">ยอมความ/ไกล่เกลี่ย</option>
                                <option value="dismissed">ยกฟ้อง (หลักฐานไม่เพียงพอ)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-1">เหตุผลการตัดสิน</label>
                            <textarea name="resolution_notes" rows="3" required maxlength="2000"
                                      class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink bg-tr-surface"
                                      placeholder="บันทึกเหตุผลการตัดสิน...">{{ old('resolution_notes') }}</textarea>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-1">ยอดคืนเงิน (฿)</label>
                                <p class="text-xs text-tr-muted mb-1">บันทึกยอดเท่านั้น ต้องคืนเงินแยกต่างหาก</p>
                                <input type="number" name="refund_amount" step="0.01" min="0" value="{{ old('refund_amount', 0) }}"
                                       class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink bg-tr-surface">
                            </div>
                            <div x-show="resolution === 'favor_reporter'">
                                <label class="block text-sm font-medium text-tr-ink mb-1">ค่าปรับ (฿)</label>
                                <input type="number" name="penalty_amount" step="0.01" min="0" value="{{ old('penalty_amount', 0) }}"
                                       class="w-full px-4 py-2 rounded-lg border border-tr-field text-tr-ink bg-tr-surface">
                            </div>
                        </div>

                        <div class="flex items-center gap-2" x-show="resolution === 'favor_reporter'">
                            <input type="checkbox" name="resulted_in_ban" value="1" id="resulted_in_ban"
                                   class="w-4 h-4 text-tr-danger rounded border-tr-field focus:ring-tr-gold-line">
                            <label for="resulted_in_ban" class="text-sm text-tr-ink">
                                แบนผู้ถูกร้องเรียน
                            </label>
                        </div>
                    </div>

                    <div class="mt-6 flex gap-3 justify-end">
                        <button type="button" @click="showResolveModal = false"
                                class="px-4 py-2 text-tr-ink hover:bg-tr-sunken rounded-lg transition-colors">
                            ยกเลิก
                        </button>
                        <button type="submit" :disabled="submitting"
                                class="px-6 py-2 hover:opacity-90 disabled:opacity-50 text-white rounded-lg font-medium transition-colors bg-tr-success-fill">
                            <i class="fas fa-gavel mr-2"></i>
                            ยืนยันการตัดสิน
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
