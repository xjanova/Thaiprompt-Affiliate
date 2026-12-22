{{--
    NFC Transactions - Admin Panel

    หน้าแสดงรายการธุรกรรมทั้งหมดของระบบ NFC
    - ตัวกรองขั้นสูง (บัตร, ผู้ใช้, ประเภท, สถานะ, วันที่)
    - ค้นหาธุรกรรม
    - ส่งออก CSV
    - Pagination

    @version 1.0.0
    @since 2025-11-22
--}}

@extends('layouts.admin-v3')

@section('title', 'ธุรกรรม NFC ทั้งหมด')

@section('content')
<div class="" x-data="nfcTransactions()">
    {{-- Header --}}
    <div class="mb-8">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">
                    📜 ธุรกรรม NFC ทั้งหมด
                </h1>
                <p class="text-tr-muted mt-2">
                    รายการธุรกรรมบัตร NFC Tap-to-Pay ทั้งหมดในระบบ
                </p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('admin.nfc.dashboard') }}"
                   class="px-6 py-3 text-tr-ink rounded-xl transition-all duration-300 border border-tr-border bg-tr-surface">
                    <i class="fas fa-arrow-left mr-2"></i>
                    กลับ Dashboard
                </a>
                <button @click="exportCSV()"
                        class="px-6 py-3 text-white rounded-xl transition-all duration-300 bg-tr-success-fill">
                    <i class="fas fa-file-export mr-2"></i>
                    ส่งออก CSV
                </button>
            </div>
        </div>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl p-6 mb-8 border border-tr-border bg-tr-surface">
        <div class="flex items-center justify-between mb-6">
            <h2 class="text-lg font-bold text-tr-ink">
                <i class="fas fa-filter text-tr-gold-ink mr-2"></i>
                ตัวกรอง
            </h2>
            <button @click="resetFilters()"
                    class="text-sm text-tr-info hover:underline">
                <i class="fas fa-redo mr-1"></i>
                รีเซ็ตตัวกรอง
            </button>
        </div>

        <form action="{{ route('admin.nfc.transactions') }}" method="GET" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                {{-- Search --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-search mr-1"></i>
                        ค้นหา
                    </label>
                    <input type="text"
                           name="search"
                           value="{{ request('search') }}"
                           placeholder="Transaction ID, สถานที่..."
                           class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface">
                </div>

                {{-- Type Filter --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-tag mr-1"></i>
                        ประเภทธุรกรรม
                    </label>
                    <select name="type"
                            class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface">
                        <option value="">ทั้งหมด</option>
                        <option value="payment" {{ request('type') === 'payment' ? 'selected' : '' }}>ชำระเงิน</option>
                        <option value="topup" {{ request('type') === 'topup' ? 'selected' : '' }}>เติมเงิน</option>
                        <option value="refund" {{ request('type') === 'refund' ? 'selected' : '' }}>คืนเงิน</option>
                        <option value="transfer" {{ request('type') === 'transfer' ? 'selected' : '' }}>โอนเงิน</option>
                        <option value="verification" {{ request('type') === 'verification' ? 'selected' : '' }}>ยืนยันบัตร</option>
                    </select>
                </div>

                {{-- Status Filter --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-info-circle mr-1"></i>
                        สถานะ
                    </label>
                    <select name="status"
                            class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface">
                        <option value="">ทั้งหมด</option>
                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>รอดำเนินการ</option>
                        <option value="processing" {{ request('status') === 'processing' ? 'selected' : '' }}>กำลังดำเนินการ</option>
                        <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>สำเร็จ</option>
                        <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>ล้มเหลว</option>
                        <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>ยกเลิก</option>
                        <option value="refunded" {{ request('status') === 'refunded' ? 'selected' : '' }}>คืนเงินแล้ว</option>
                    </select>
                </div>

                {{-- Date From --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-calendar-alt mr-1"></i>
                        วันที่เริ่มต้น
                    </label>
                    <input type="date"
                           name="date_from"
                           value="{{ request('date_from') }}"
                           class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface">
                </div>

                {{-- Date To --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        <i class="fas fa-calendar-check mr-1"></i>
                        วันที่สิ้นสุด
                    </label>
                    <input type="date"
                           name="date_to"
                           value="{{ request('date_to') }}"
                           class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface">
                </div>
            </div>

            {{-- Filter Actions --}}
            <div class="flex items-center justify-between pt-4 border-t border-tr-border">
                <p class="text-sm text-tr-muted">
                    <i class="fas fa-info-circle mr-1"></i>
                    พบธุรกรรม <strong class="text-tr-gold-ink">{{ number_format($transactions->total()) }}</strong> รายการ
                </p>
                <button type="submit"
                        class="px-8 py-3 rounded-xl transition-all duration-300 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-search mr-2"></i>
                    ค้นหา
                </button>
            </div>
        </form>
    </div>

    {{-- Transactions Table --}}
    <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
        @if($transactions->isEmpty())
            <div class="text-center py-16">
                <div class="inline-flex items-center justify-center w-20 h-20 rounded-full mb-4 bg-tr-sunken">
                    <i class="fas fa-receipt text-tr-muted text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold text-tr-ink mb-2">ไม่พบธุรกรรม</h3>
                <p class="text-tr-muted">ลองปรับเปลี่ยนตัวกรองหรือลองค้นหาใหม่</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-tr-line">
                    <thead class="bg-tr-raised">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">
                                Transaction ID
                            </th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">
                                บัตร / ผู้ใช้
                            </th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-tr-ink uppercase tracking-wider">
                                ประเภท
                            </th>
                            <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase tracking-wider">
                                จำนวนเงิน
                            </th>
                            <th class="px-6 py-4 text-right text-xs font-bold text-tr-ink uppercase tracking-wider">
                                ยอดคงเหลือ
                            </th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">
                                สถานที่
                            </th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-tr-ink uppercase tracking-wider">
                                สถานะ
                            </th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-tr-ink uppercase tracking-wider">
                                วันที่/เวลา
                            </th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-tr-ink uppercase tracking-wider">
                                จัดการ
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line bg-tr-surface">
                        @foreach($transactions as $transaction)
                            <tr class="hover:bg-tr-raised transition-colors duration-200">
                                {{-- Transaction ID --}}
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <div class="w-8 h-8 rounded-full flex items-center justify-center text-tr-gold-ink text-xs font-bold bg-tr-raised border border-tr-gold-line">
                                            <i class="fas fa-receipt"></i>
                                        </div>
                                        <div>
                                            <p class="text-sm font-mono font-semibold text-tr-ink">
                                                {{ Str::limit($transaction->transaction_id, 16) }}
                                            </p>
                                            <p class="text-xs text-tr-muted">
                                                ID: #{{ $transaction->id }}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                {{-- Card / User --}}
                                <td class="px-6 py-4">
                                    @if($transaction->card)
                                        <div>
                                            <p class="text-sm font-semibold text-tr-ink">
                                                <i class="fas fa-credit-card text-tr-gold-ink mr-1"></i>
                                                {{ $transaction->card->card_name }}
                                            </p>
                                            <p class="text-xs font-mono text-tr-muted">
                                                {{ $transaction->card->masked_card_number }}
                                            </p>
                                            @if($transaction->user)
                                                <p class="text-xs text-tr-muted mt-1">
                                                    <i class="fas fa-user text-tr-muted mr-1"></i>
                                                    {{ $transaction->user->name }}
                                                </p>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-sm text-tr-muted">-</span>
                                    @endif
                                </td>

                                {{-- Type --}}
                                <td class="px-6 py-4 text-center">
                                    @php
                                        $typeConfig = [
                                            'payment' => ['icon' => 'fa-shopping-cart', 'color' => 'blue', 'label' => 'ชำระเงิน'],
                                            'topup' => ['icon' => 'fa-plus-circle', 'color' => 'green', 'label' => 'เติมเงิน'],
                                            'refund' => ['icon' => 'fa-undo', 'color' => 'yellow', 'label' => 'คืนเงิน'],
                                            'transfer' => ['icon' => 'fa-exchange-alt', 'color' => 'purple', 'label' => 'โอนเงิน'],
                                            'verification' => ['icon' => 'fa-check-circle', 'color' => 'teal', 'label' => 'ยืนยันบัตร'],
                                        ];
                                        $config = $typeConfig[$transaction->type] ?? ['icon' => 'fa-question', 'color' => 'gray', 'label' => $transaction->type];
                                    @endphp
                                    <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold bg-{{ $config['color'] }}-100  dark:bg-{{ $config['color'] }}-900/30  text-{{ $config['color'] }}-700  dark:text-{{ $config['color'] }}-400 ">
                                        <i class="fas {{ $config['icon'] }}"></i>
                                        {{ $config['label'] }}
                                    </span>
                                </td>

                                {{-- Amount --}}
                                <td class="px-6 py-4 text-right">
                                    <span class="text-base font-bold {{ in_array($transaction->type, ['payment']) ? 'text-tr-danger' : 'text-tr-success' }}">
                                        {{ in_array($transaction->type, ['payment']) ? '-' : '+' }}฿{{ number_format($transaction->amount, 2) }}
                                    </span>
                                </td>

                                {{-- Balance After --}}
                                <td class="px-6 py-4 text-right">
                                    <div class="text-sm">
                                        <p class="text-tr-muted text-xs mb-1">ก่อน: ฿{{ number_format($transaction->balance_before, 2) }}</p>
                                        <p class="font-semibold text-tr-ink">หลัง: ฿{{ number_format($transaction->balance_after, 2) }}</p>
                                    </div>
                                </td>

                                {{-- Location --}}
                                <td class="px-6 py-4">
                                    @if($transaction->location)
                                        <p class="text-sm text-tr-ink">
                                            <i class="fas fa-map-marker-alt text-tr-danger mr-1"></i>
                                            {{ Str::limit($transaction->location, 30) }}
                                        </p>
                                    @else
                                        <span class="text-sm text-tr-muted">-</span>
                                    @endif
                                </td>

                                {{-- Status --}}
                                <td class="px-6 py-4 text-center">
                                    @php
                                        $statusConfig = [
                                            'pending' => ['color' => 'yellow', 'icon' => 'fa-clock', 'label' => 'รอดำเนินการ'],
                                            'processing' => ['color' => 'blue', 'icon' => 'fa-spinner', 'label' => 'กำลังดำเนินการ'],
                                            'completed' => ['color' => 'green', 'icon' => 'fa-check-circle', 'label' => 'สำเร็จ'],
                                            'failed' => ['color' => 'red', 'icon' => 'fa-times-circle', 'label' => 'ล้มเหลว'],
                                            'cancelled' => ['color' => 'gray', 'icon' => 'fa-ban', 'label' => 'ยกเลิก'],
                                            'refunded' => ['color' => 'purple', 'icon' => 'fa-undo-alt', 'label' => 'คืนเงินแล้ว'],
                                        ];
                                        $statusConf = $statusConfig[$transaction->status] ?? ['color' => 'gray', 'icon' => 'fa-question', 'label' => $transaction->status];
                                    @endphp
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-{{ $statusConf['color'] }}-100  dark:bg-{{ $statusConf['color'] }}-900/30  text-{{ $statusConf['color'] }}-700  dark:text-{{ $statusConf['color'] }}-400 ">
                                        <i class="fas {{ $statusConf['icon'] }}"></i>
                                        {{ $statusConf['label'] }}
                                    </span>
                                </td>

                                {{-- Date/Time --}}
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm">
                                        <p class="text-tr-ink font-medium">
                                            <i class="fas fa-calendar text-tr-muted mr-1"></i>
                                            {{ $transaction->created_at->format('d/m/Y') }}
                                        </p>
                                        <p class="text-xs text-tr-muted">
                                            <i class="fas fa-clock text-tr-muted mr-1"></i>
                                            {{ $transaction->created_at->format('H:i:s') }}
                                        </p>
                                    </div>
                                </td>

                                {{-- Actions --}}
                                <td class="px-6 py-4 text-center">
                                    <button @click="viewDetails({{ $transaction->id }})"
                                            class="text-tr-gold-ink hover:text-tr-gold-ink transition">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            <div class="px-6 py-4 border-t border-tr-border bg-tr-sunken">
                {{ $transactions->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
    /**
     * NFC Transactions - Alpine.js Component
     */
    function nfcTransactions() {
        return {
            /**
             * รีเซ็ตตัวกรองทั้งหมด
             */
            resetFilters() {
                window.location.href = '{{ route('admin.nfc.transactions') }}';
            },

            /**
             * ส่งออกข้อมูลเป็น CSV
             */
            exportCSV() {
                // Build URL with current filters
                const params = new URLSearchParams(window.location.search);
                params.set('export', 'csv');

                window.location.href = '{{ route('admin.nfc.transactions') }}?' + params.toString();
            },

            /**
             * ดูรายละเอียดธุรกรรม
             */
            viewDetails(transactionId) {
                // TODO: Implement modal or redirect to transaction details page
                alert('ดูรายละเอียดธุรกรรม ID: ' + transactionId);
            }
        };
    }
</script>
@endpush
@endsection
