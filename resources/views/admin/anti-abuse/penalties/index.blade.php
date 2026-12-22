{{--
    Penalties Index - รายการค่าปรับ/บทลงโทษ
    แสดงรายการค่าปรับทั้งหมดพร้อมการจัดการ
--}}
@extends('layouts.admin-royal')

@section('title', 'จัดการค่าปรับ/บทลงโทษ')

@section('content')
<div class="" x-data="penaltyManager()">
    <x-royal.page-header title="ค่าปรับ / บทลงโทษ" icon="fa-gavel" sub="รายการค่าปรับและบทลงโทษจากการละเมิดกฎ" :back="route('admin.anti-abuse.dashboard')" />

    {{-- Summary Stats (นับทั้งระบบ) --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-5">
        <x-royal.kpi label="รอดำเนินการ" :value="number_format($statusCounts['pending'] ?? 0)" unit="รายการ" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="หักเงินแล้ว" :value="number_format($statusCounts['charged'] ?? 0)" unit="รายการ" icon="fa-money-bill-wave" tone="info" />
        <x-royal.kpi label="ชำระแล้ว" :value="number_format($statusCounts['paid'] ?? 0)" unit="รายการ" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ยอดรวมค่าปรับ" :value="'฿'.number_format($totalAmount, 0)" icon="fa-coins" tone="danger" />
    </div>

    {{-- Filters --}}
    <div class="tr-card tr-card-body mb-5">
        <form method="GET" action="{{ route('admin.anti-abuse.penalties') }}" class="grid grid-cols-1 md:grid-cols-5 gap-4">
            {{-- Status Filter --}}
            <div>
                <label class="tr-label">สถานะ</label>
                <select class="tr-select" name="status"
                       >
                    <option value="">ทั้งหมด</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>รอดำเนินการ</option>
                    <option value="charged" {{ request('status') === 'charged' ? 'selected' : '' }}>หักเงินแล้ว</option>
                    <option value="paid" {{ request('status') === 'paid' ? 'selected' : '' }}>ชำระแล้ว</option>
                    <option value="waived" {{ request('status') === 'waived' ? 'selected' : '' }}>ยกเว้น</option>
                </select>
            </div>

            {{-- Penalty Type Filter --}}
            <div>
                <label class="tr-label">ประเภทค่าปรับ</label>
                <select class="tr-select" name="penalty_type"
                       >
                    <option value="">ทั้งหมด</option>
                    @foreach(\App\Models\ServiceBookingPenalty::PENALTY_TYPES as $type => $label)
                        <option value="{{ $type }}" {{ request('penalty_type') === $type ? 'selected' : '' }}>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Penalized Type Filter --}}
            <div>
                <label class="tr-label">ผู้ถูกปรับ</label>
                <select class="tr-select" name="penalized_type"
                       >
                    <option value="">ทั้งหมด</option>
                    <option value="user" {{ request('penalized_type') === 'user' ? 'selected' : '' }}>ผู้ใช้</option>
                    <option value="provider" {{ request('penalized_type') === 'provider' ? 'selected' : '' }}>ผู้ให้บริการ</option>
                </select>
            </div>

            {{-- Date Range --}}
            <div>
                <label class="tr-label">ตั้งแต่วันที่</label>
                <input class="tr-input" type="date" name="date_from" value="{{ request('date_from') }}"
                      >
            </div>

            {{-- Search & Buttons --}}
            <div class="flex items-end gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2 text-white rounded-lg hover:opacity-90 transition bg-tr-danger-fill">
                    <i class="fas fa-search mr-2"></i>
                    ค้นหา
                </button>
                <a href="{{ route('admin.anti-abuse.penalties') }}"
                   class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <i class="fas fa-times"></i>
                </a>
            </div>
        </form>
    </div>

    {{-- Penalties Table --}}
    <div class="tr-card overflow-hidden">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>
                            ผู้ถูกปรับ
                        </th>
                        <th>
                            ประเภท
                        </th>
                        <th>
                            จำนวนเงิน
                        </th>
                        <th>
                            หักคะแนน
                        </th>
                        <th>
                            สถานะ
                        </th>
                        <th>
                            การจอง
                        </th>
                        <th>
                            วันที่
                        </th>
                        <th class="act">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($penalties as $penalty)
                        <tr>
                            {{-- Penalized User/Provider --}}
                            <td data-label="ผู้ถูกปรับ">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10">
                                        @if($penalty->penalized_type === 'user' && $penalty->user)
                                            {{-- ใช้ profile_picture_url ซึ่งเป็น accessor ที่ถูกต้องของ User model --}}
                                            <x-user-avatar :user="$penalty->user" size="md" :ring="false" />
                                        @elseif($penalty->penalized_type === 'provider' && $penalty->provider)
                                            <img class="h-10 w-10 rounded-full object-cover"
                                                 src="{{ $penalty->provider->logo_url ?? 'https://ui-avatars.com/api/?name=' . urlencode($penalty->provider->name ?? 'P') }}"
                                                 alt="{{ $penalty->provider->name ?? 'Provider' }}">
                                        @else
                                            <div class="h-10 w-10 rounded-full flex items-center justify-center bg-tr-border">
                                                <i class="fas fa-user text-tr-muted"></i>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="ml-4">
                                        <div class="text-sm font-medium text-tr-ink">
                                            @if($penalty->penalized_type === 'user' && $penalty->user)
                                                {{ $penalty->user->name }}
                                            @elseif($penalty->penalized_type === 'provider' && $penalty->provider)
                                                {{ $penalty->provider->name ?? 'Provider #' . $penalty->provider_id }}
                                            @else
                                                ไม่พบข้อมูล
                                            @endif
                                        </div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $penalty->penalized_type === 'user' ? 'text-tr-info bg-tr-info-soft' : 'text-tr-gold-ink bg-tr-raised' }}">
                                            {{ $penalty->penalized_type === 'user' ? 'ผู้ใช้' : 'ผู้ให้บริการ' }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            {{-- Penalty Type --}}
                            <td data-label="ประเภท">
                                <span class="text-sm text-tr-ink">
                                    {{ $penalty->getPenaltyTypeLabel() }}
                                </span>
                                @if($penalty->reason)
                                    <p class="text-xs text-tr-muted truncate max-w-xs" title="{{ $penalty->reason }}">
                                        {{ Str::limit($penalty->reason, 30) }}
                                    </p>
                                @endif
                            </td>

                            {{-- Amount --}}
                            <td data-label="จำนวนเงิน">
                                <span class="text-lg font-bold text-tr-danger">
                                    ฿{{ number_format($penalty->penalty_amount, 0) }}
                                </span>
                            </td>

                            {{-- Trust Score Deduction --}}
                            <td data-label="หักคะแนน">
                                @if($penalty->trust_score_deduction > 0)
                                    <span class="text-sm font-medium text-tr-warning">
                                        -{{ number_format($penalty->trust_score_deduction, 1) }}
                                    </span>
                                @else
                                    <span class="text-sm text-tr-muted">-</span>
                                @endif
                            </td>

                            {{-- Status --}}
                            <td data-label="สถานะ">
                                @php
                                    $statusConfig = [
                                        'pending' => ['label' => 'รอดำเนินการ', 'class' => 'text-tr-warning bg-tr-warning-soft'],
                                        'charged' => ['label' => 'หักเงินแล้ว', 'class' => 'text-tr-info bg-tr-info-soft'],
                                        'paid' => ['label' => 'ชำระแล้ว', 'class' => 'text-tr-success bg-tr-success-soft'],
                                        'waived' => ['label' => 'ยกเว้น', 'class' => 'text-tr-ink bg-tr-sunken'],
                                    ];
                                @endphp
                                <span class="inline-flex px-3 py-1 rounded-full text-xs font-medium {{ $statusConfig[$penalty->status]['class'] ?? 'text-tr-ink bg-tr-sunken' }}">
                                    {{ $statusConfig[$penalty->status]['label'] ?? $penalty->status }}
                                </span>
                            </td>

                            {{-- Booking --}}
                            <td data-label="การจอง">
                                @if($penalty->booking)
                                    <a href="{{ route('admin.service-bookings.show', $penalty->booking) }}"
                                       class="text-tr-info hover:text-tr-info">
                                        #{{ $penalty->service_booking_id }}
                                    </a>
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </td>

                            {{-- Date --}}
                            <td data-label="วันที่">
                                <div class="text-sm text-tr-ink">
                                    {{ $penalty->created_at->format('d/m/Y') }}
                                </div>
                                <div class="text-xs text-tr-muted">
                                    {{ $penalty->created_at->format('H:i') }}
                                </div>
                            </td>

                            {{-- Actions --}}
                            <td class="act">
                                <div class="flex items-center justify-end space-x-2">
                                    {{-- View Details --}}
                                    <button @click="showPenaltyDetail({{ $penalty->id }}, {{ json_encode([
                                        'type' => $penalty->getPenaltyTypeLabel(),
                                        'amount' => $penalty->penalty_amount,
                                        'trust_deduction' => $penalty->trust_score_deduction,
                                        'status' => ['pending' => 'รอดำเนินการ', 'charged' => 'หักเงินแล้ว', 'paid' => 'ชำระแล้ว', 'waived' => 'ยกเว้น'][$penalty->status] ?? $penalty->status,
                                        'reason' => $penalty->reason,
                                        'notes' => $penalty->notes,
                                        'charged_at' => $penalty->charged_at ? $penalty->charged_at->format('d/m/Y H:i') : null,
                                        'paid_at' => $penalty->paid_at ? $penalty->paid_at->format('d/m/Y H:i') : null,
                                        'payment_method' => $penalty->payment_method,
                                        'transaction_id' => $penalty->transaction_id,
                                    ]) }})"
                                            class="text-tr-muted hover:text-tr-ink"
                                            title="ดูรายละเอียด">
                                        <i class="fas fa-eye"></i>
                                    </button>

                                    @if($penalty->status === 'pending')
                                        {{-- Charge --}}
                                        <form action="{{ route('admin.anti-abuse.penalties.charge', $penalty) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="text-tr-info hover:text-tr-info"
                                                    title="หักเงิน"
                                                    data-confirm="ยืนยันการหักเงินค่าปรับ ฿{{ number_format($penalty->penalty_amount) }}?">
                                                <i class="fas fa-credit-card"></i>
                                            </button>
                                        </form>

                                        {{-- Waive --}}
                                        <button @click="openWaiveModal({{ $penalty->id }}, @js($penalty->getPenaltyTypeLabel()), {{ (float) $penalty->penalty_amount }})"
                                                class="text-tr-muted hover:text-tr-ink"
                                                title="ยกเว้น">
                                            <i class="fas fa-times-circle"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="full">
                                <div class="flex flex-col items-center">
                                    <i class="fas fa-gavel text-4xl text-tr-muted mb-4"></i>
                                    <p class="text-tr-muted">ไม่พบรายการค่าปรับ</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($penalties->hasPages())
            <div class="px-6 py-4 border-t border-tr-border">
                {{ $penalties->appends(request()->query())->links('components.royal.pagination') }}
            </div>
        @endif
    </div>

    {{-- Detail Modal --}}
    <div x-show="showDetailModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="detail-modal-title"
         role="dialog"
         aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div x-show="showDetailModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-black/50 transition-opacity"
                 @click="showDetailModal = false"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div x-show="showDetailModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="inline-block align-bottom rounded-lg text-left overflow-hidden transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full bg-tr-surface">
                <div class="px-4 pt-5 pb-4 sm:p-6 sm:pb-4 bg-tr-surface">
                    <h3 class="text-lg leading-6 font-medium text-tr-ink mb-4">
                        <i class="fas fa-info-circle text-tr-info mr-2"></i>
                        รายละเอียดค่าปรับ
                    </h3>

                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="text-xs text-tr-muted">ประเภท</label>
                                <p class="font-medium text-tr-ink" x-text="penaltyDetail.type"></p>
                            </div>
                            <div>
                                <label class="text-xs text-tr-muted">จำนวนเงิน</label>
                                <p class="font-bold text-tr-danger">
                                    ฿<span x-text="penaltyDetail.amount?.toLocaleString()"></span>
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="text-xs text-tr-muted">หักคะแนน Trust</label>
                                <p class="font-medium text-tr-warning" x-text="'-' + (penaltyDetail.trust_deduction || 0)"></p>
                            </div>
                            <div>
                                <label class="text-xs text-tr-muted">สถานะ</label>
                                <p class="font-medium text-tr-ink" x-text="penaltyDetail.status"></p>
                            </div>
                        </div>

                        <div x-show="penaltyDetail.reason">
                            <label class="text-xs text-tr-muted">เหตุผล</label>
                            <p class="text-sm text-tr-ink" x-text="penaltyDetail.reason"></p>
                        </div>

                        <div x-show="penaltyDetail.notes">
                            <label class="text-xs text-tr-muted">หมายเหตุ</label>
                            <p class="text-sm text-tr-ink" x-text="penaltyDetail.notes"></p>
                        </div>

                        <div class="grid grid-cols-2 gap-4" x-show="penaltyDetail.charged_at || penaltyDetail.paid_at">
                            <div x-show="penaltyDetail.charged_at">
                                <label class="text-xs text-tr-muted">หักเงินเมื่อ</label>
                                <p class="text-sm text-tr-ink" x-text="penaltyDetail.charged_at"></p>
                            </div>
                            <div x-show="penaltyDetail.paid_at">
                                <label class="text-xs text-tr-muted">ชำระเมื่อ</label>
                                <p class="text-sm text-tr-ink" x-text="penaltyDetail.paid_at"></p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4" x-show="penaltyDetail.payment_method || penaltyDetail.transaction_id">
                            <div x-show="penaltyDetail.payment_method">
                                <label class="text-xs text-tr-muted">วิธีชำระ</label>
                                <p class="text-sm text-tr-ink" x-text="penaltyDetail.payment_method"></p>
                            </div>
                            <div x-show="penaltyDetail.transaction_id">
                                <label class="text-xs text-tr-muted">Transaction ID</label>
                                <p class="text-sm text-tr-ink font-mono" x-text="penaltyDetail.transaction_id"></p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse bg-tr-sunken">
                    <button type="button"
                            @click="showDetailModal = false"
                            class="w-full inline-flex justify-center rounded-md border border-tr-border shadow-sm px-4 py-2 text-base font-medium text-tr-ink hover:bg-tr-sunken focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-tr-gold-line sm:w-auto sm:text-sm bg-tr-surface">
                        ปิด
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Waive Modal --}}
    <div x-show="showWaiveModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="waive-modal-title"
         role="dialog"
         aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div x-show="showWaiveModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-black/50 transition-opacity"
                 @click="showWaiveModal = false"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div x-show="showWaiveModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="inline-block align-bottom rounded-lg text-left overflow-hidden transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full bg-tr-surface">
                <form :action="'/admin/anti-abuse/penalties/' + waivePenaltyId + '/waive'" method="POST">
                    @csrf
                    <div class="px-4 pt-5 pb-4 sm:p-6 sm:pb-4 bg-tr-surface">
                        <h3 class="text-lg leading-6 font-medium text-tr-ink mb-4">
                            <i class="fas fa-times-circle text-tr-muted mr-2"></i>
                            ยกเว้นค่าปรับ
                        </h3>

                        <div class="mb-4 p-3 rounded-lg bg-tr-warning-soft">
                            <p class="text-sm text-tr-warning">
                                ค่าปรับ: <span class="font-medium" x-text="waivePenaltyType"></span>
                                <br>
                                จำนวน: <span class="font-bold text-tr-danger">฿<span x-text="waivePenaltyAmount?.toLocaleString()"></span></span>
                            </p>
                        </div>

                        <div>
                            <label class="tr-label">
                                เหตุผลในการยกเว้น <span class="text-tr-danger">*</span>
                            </label>
                            <textarea class="tr-textarea" name="reason" rows="3" required
                                     
                                      placeholder="ระบุเหตุผลที่ยกเว้นค่าปรับนี้..."></textarea>
                        </div>
                    </div>
                    <div class="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse bg-tr-sunken">
                        <button type="submit"
                                class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 text-base font-medium hover:bg-tr-sunken focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-tr-border sm:ml-3 sm:w-auto sm:text-sm bg-tr-surface border-tr-border text-tr-ink">
                            <i class="fas fa-times-circle mr-2"></i>
                            ยืนยันยกเว้น
                        </button>
                        <button type="button"
                                @click="showWaiveModal = false"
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
function penaltyManager() {
    return {
        // Detail Modal
        showDetailModal: false,
        penaltyDetail: {},

        // Waive Modal
        showWaiveModal: false,
        waivePenaltyId: null,
        waivePenaltyType: '',
        waivePenaltyAmount: 0,

        showPenaltyDetail(id, data) {
            this.penaltyDetail = data;
            this.showDetailModal = true;
        },

        openWaiveModal(id, type, amount) {
            this.waivePenaltyId = id;
            this.waivePenaltyType = type;
            this.waivePenaltyAmount = amount;
            this.showWaiveModal = true;
        }
    }
}
</script>
@endpush
@endsection
