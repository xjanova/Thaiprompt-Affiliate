<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>รายงานกะ - {{ $session->session_code }}</title>

    <!-- Tailwind CSS -->
    @vite('resources/css/app.css')

    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    {{-- Dark Mode System --}}
    <x-dark-mode-init />
    <x-dark-mode-styles />

    <style>
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: white !important;
            }
            .print-shadow {
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body class="bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100">
    <div class="min-h-screen p-4 md:p-8">
        <!-- Header (No Print) -->
        <div class="max-w-5xl mx-auto mb-6 no-print">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mb-2">
                        <i class="fas fa-file-alt text-green-600"></i>
                        {{ $session->isOpen() ? 'บิลของกะนี้ (ยังเปิดอยู่)' : 'รายงานกะการขาย' }}
                    </h1>
                    <p class="text-gray-600 dark:text-gray-400">{{ $session->session_code }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button onclick="window.print()"
                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-medium transition">
                        <i class="fas fa-print"></i>
                        พิมพ์
                    </button>
                    <button onclick="toggleDarkMode()"
                            class="px-4 py-2 bg-gray-600 hover:bg-gray-700 text-white rounded-lg font-medium transition">
                        <i class="fas fa-moon dark:hidden"></i>
                        <i class="fas fa-sun hidden dark:inline"></i>
                    </button>
                    @if($session->isOpen())
                    <a href="{{ route('pos.session.close', array_filter(['session' => $session, 'from' => $from])) }}"
                       class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg font-medium transition">
                        <i class="fas fa-lock"></i>
                        ปิดกะ
                    </a>
                    @endif
                    <a href="{{ $sellUrl }}"
                       class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg font-medium transition">
                        <i class="fas fa-cash-register"></i>
                        กลับไปขาย
                    </a>
                </div>
            </div>
        </div>

        <!-- Report Content -->
        <div class="max-w-5xl mx-auto">
            @include('pos.cashier.partials.flash')
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl print-shadow overflow-hidden">
                <!-- Report Header -->
                <div class="bg-gradient-to-r from-green-600 to-green-700 p-6 text-white">
                    <div class="text-center">
                        <h2 class="text-2xl font-bold mb-2">{{ $device?->store->store_name ?? 'ร้านค้า' }}</h2>
                        <p class="text-green-100">รายงานการขาย - {{ $device?->device_name ?? 'เครื่อง POS' }}</p>
                    </div>
                </div>

                <div class="p-6 md:p-8">
                    <!-- Session Info -->
                    <div class="mb-8 grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <p class="text-xs text-gray-600 dark:text-gray-400 mb-1">รหัสกะ</p>
                            <p class="font-bold text-gray-900 dark:text-white">{{ $session->session_code }}</p>
                        </div>
                        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <p class="text-xs text-gray-600 dark:text-gray-400 mb-1">แคชเชียร์</p>
                            <p class="font-bold text-gray-900 dark:text-white">{{ $session->user->name ?? '-' }}</p>
                            @if($session->openedStaff || $session->closedStaff)
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    @if($session->openedStaff)เปิดโดย {{ $session->openedStaff->staff_name_th }}@endif
                                    @if($session->closedStaff) ปิดโดย {{ $session->closedStaff->staff_name_th }}@endif
                                </p>
                            @endif
                        </div>
                        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <p class="text-xs text-gray-600 dark:text-gray-400 mb-1">เปิดกะ</p>
                            <p class="font-bold text-gray-900 dark:text-white">{{ $session->opened_at->locale('th')->isoFormat('DD MMM YY HH:mm') }}</p>
                        </div>
                        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <p class="text-xs text-gray-600 dark:text-gray-400 mb-1">ปิดกะ</p>
                            <p class="font-bold text-gray-900 dark:text-white">{{ $session->closed_at ? $session->closed_at->locale('th')->isoFormat('DD MMM YY HH:mm') : '-' }}</p>
                        </div>
                    </div>

                    <!-- Summary Cards -->
                    <div class="mb-8">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                            <i class="fas fa-chart-bar text-green-600"></i>
                            สรุปภาพรวม
                        </h3>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div class="p-6 bg-gradient-to-br from-blue-500 to-blue-600 rounded-xl text-white shadow-lg">
                                <div class="flex items-center justify-between mb-2">
                                    <i class="fas fa-receipt text-2xl opacity-80"></i>
                                </div>
                                <p class="text-3xl font-bold mb-1">{{ number_format($session->total_transactions) }}</p>
                                <p class="text-blue-100 text-sm">รายการทั้งหมด</p>
                            </div>

                            <div class="p-6 bg-gradient-to-br from-green-500 to-green-600 rounded-xl text-white shadow-lg">
                                <div class="flex items-center justify-between mb-2">
                                    <i class="fas fa-dollar-sign text-2xl opacity-80"></i>
                                </div>
                                <p class="text-3xl font-bold mb-1">฿{{ number_format($session->total_sales, 2) }}</p>
                                <p class="text-green-100 text-sm">ยอดขายรวม</p>
                            </div>

                            <div class="p-6 bg-gradient-to-br from-purple-500 to-purple-600 rounded-xl text-white shadow-lg">
                                <div class="flex items-center justify-between mb-2">
                                    <i class="fas fa-money-bill-wave text-2xl opacity-80"></i>
                                </div>
                                <p class="text-3xl font-bold mb-1">฿{{ number_format($session->total_cash_sales, 2) }}</p>
                                <p class="text-purple-100 text-sm">เงินสด</p>
                            </div>

                            <div class="p-6 bg-gradient-to-br from-orange-500 to-orange-600 rounded-xl text-white shadow-lg">
                                <div class="flex items-center justify-between mb-2">
                                    <i class="fas fa-undo text-2xl opacity-80"></i>
                                </div>
                                <p class="text-3xl font-bold mb-1">฿{{ number_format($report['refund_total'], 2) }}</p>
                                <p class="text-orange-100 text-sm">คืนเงินในกะนี้</p>
                            </div>
                        </div>
                    </div>

                    <!-- Cash Reconciliation -->
                    <div class="mb-8">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                            <i class="fas fa-money-check-alt text-green-600"></i>
                            รายงานการตรวจนับเงินสด
                        </h3>
                        <div class="bg-gray-50 dark:bg-gray-700 rounded-xl p-6">
                            @include('pos.cashier.partials.cash-lines')
                            <div class="space-y-3">
                                @if($session->isOpen())
                                <p class="pt-3 text-sm text-gray-600 dark:text-gray-400">กะยังเปิดอยู่ ยอดนับจริงจะแสดงหลังปิดกะ</p>
                                @elseif($session->closing_cash === null)
                                <p class="pt-3 text-sm text-gray-600 dark:text-gray-400">กะนี้ปิดโดยไม่ได้นับเงินสด</p>
                                @else
                                <div class="flex items-center justify-between py-3 border-b-2 border-gray-300 dark:border-gray-600">
                                    <span class="font-medium text-gray-700 dark:text-gray-300">เงินสดที่นับได้จริง</span>
                                    <span class="font-bold text-gray-900 dark:text-white text-xl">฿{{ number_format($session->closing_cash ?? 0, 2) }}</span>
                                </div>

                                @if($session->cash_difference != 0)
                                <div class="flex items-center justify-between py-3 rounded-lg px-4"
                                     style="background-color: {{ $session->cash_difference > 0 ? 'rgba(59, 130, 246, 0.1)' : 'rgba(239, 68, 68, 0.1)' }}">
                                    <span class="font-bold" style="color: {{ $session->cash_difference > 0 ? '#3b82f6' : '#ef4444' }}">
                                        <i class="fas fa-{{ $session->cash_difference > 0 ? 'arrow-up' : 'arrow-down' }}"></i>
                                        {{ $session->cash_difference > 0 ? 'เงินเกิน' : 'เงินขาด' }}
                                    </span>
                                    <span class="font-bold text-xl" style="color: {{ $session->cash_difference > 0 ? '#3b82f6' : '#ef4444' }}">
                                        ฿{{ number_format(abs($session->cash_difference), 2) }}
                                    </span>
                                </div>
                                @else
                                <div class="flex items-center justify-between py-3 bg-green-100 dark:bg-green-900/20 rounded-lg px-4">
                                    <span class="font-bold text-green-700 dark:text-green-300">
                                        <i class="fas fa-check-circle"></i>
                                        ถูกต้อง
                                    </span>
                                    <span class="font-bold text-green-700 dark:text-green-300 text-xl">฿0.00</span>
                                </div>
                                @endif
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Payment Method Breakdown -->
                    <div class="mb-8">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                            <i class="fas fa-chart-pie text-green-600"></i>
                            แยกตามช่องทางการชำระเงิน
                        </h3>
                        @include('pos.cashier.partials.payment-split')
                    </div>

                    <!-- ยอดขายรายพนักงาน -->
                    @if($report['by_staff']->isNotEmpty())
                    <div class="mb-8" data-testid="pos-staff-sales">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                            <i class="fas fa-users text-green-600"></i>
                            ยอดขายรายพนักงาน
                        </h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300">
                                    <tr>
                                        <th class="px-4 py-3 text-left font-medium">พนักงาน</th>
                                        <th class="px-4 py-3 text-right font-medium">บิล</th>
                                        <th class="px-4 py-3 text-right font-medium">ยอดขาย</th>
                                        <th class="px-4 py-3 text-right font-medium">เงินสดที่รับ</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 dark:divide-gray-700 text-gray-900 dark:text-white">
                                    @foreach($report['by_staff'] as $row)
                                    <tr>
                                        <td class="px-4 py-3">{{ $row['name'] }}</td>
                                        <td class="px-4 py-3 text-right">{{ number_format($row['count']) }}</td>
                                        <td class="px-4 py-3 text-right font-bold">฿{{ number_format($row['total'], 2) }}</td>
                                        <td class="px-4 py-3 text-right">฿{{ number_format($row['cash'], 2) }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @endif

                    <!-- เงินเข้า-ออกลิ้นชัก -->
                    @if($report['cash_movements']->isNotEmpty())
                    <div class="mb-8" data-testid="pos-cash-movements">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                            <i class="fas fa-exchange-alt text-green-600"></i>
                            เงินเข้า-ออกลิ้นชัก
                        </h3>
                        <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach($report['cash_movements'] as $move)
                            <li class="py-3 flex items-start justify-between gap-3 text-sm">
                                <span class="min-w-0 text-gray-700 dark:text-gray-300">
                                    <span class="font-medium">{{ $move->type_label }}</span> · {{ $move->reason }}
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $move->created_at->format('d/m/Y H:i') }} น. · {{ $move->staff?->staff_name_th ?? $move->user?->name ?? '-' }}</span>
                                </span>
                                <span class="font-bold whitespace-nowrap {{ $move->type === 'in' ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300' }}">{{ $move->type === 'in' ? '+' : '−' }}฿{{ number_format((float) $move->amount, 2) }}</span>
                            </li>
                            @endforeach
                        </ul>
                    </div>
                    @endif

                    <!-- บิลที่คืนเงินในกะนี้ -->
                    @if($report['refunds']->isNotEmpty())
                    <div class="mb-8" data-testid="pos-refunds">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                            <i class="fas fa-undo text-red-600"></i>
                            คืนเงินในกะนี้
                        </h3>
                        <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach($report['refunds'] as $refund)
                            <li class="py-3 flex items-start justify-between gap-3 text-sm">
                                <span class="min-w-0 text-gray-700 dark:text-gray-300">
                                    <span class="font-medium break-all">{{ $refund->receipt_number }}</span> · {{ \App\Models\PosTransaction::paymentLabel($refund->payment_method) }} · {{ $refund->refund_reason }}
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $refund->refunded_at?->format('d/m/Y H:i') }} น. · {{ $refund->refundStaff?->staff_name_th ?? $refund->approvedBy?->name ?? '-' }}</span>
                                </span>
                                <span class="font-bold whitespace-nowrap text-red-700 dark:text-red-300">−฿{{ number_format((float) $refund->total_amount, 2) }}</span>
                            </li>
                            @endforeach
                        </ul>
                    </div>
                    @endif

                    <!-- Transaction List -->
                    @if($session->transactions->count() > 0)
                    <div class="mb-8">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                            <i class="fas fa-list text-green-600"></i>
                            รายการขายทั้งหมด ({{ $session->transactions->count() }} รายการ)
                        </h3>
                        @if($refundConfirm && ! $canRefund)
                        <p class="mb-3 px-4 py-3 rounded-lg border text-sm bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-300 border-amber-300 dark:border-amber-700 no-print">คืนเงิน: {{ $refundConfirm['note'] }}</p>
                        @endif
                        <div class="overflow-x-auto" x-data="{ refund: null, busy: false }" @keydown.escape.window="if (!busy) refund = null">
                            <table class="w-full">
                                <thead class="bg-gray-100 dark:bg-gray-700">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-700 dark:text-gray-300">เลขที่</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-700 dark:text-gray-300">เวลา</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-700 dark:text-gray-300">ชำระผ่าน</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-700 dark:text-gray-300">คนขาย</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-700 dark:text-gray-300">ยอดเงิน</th>
                                        <th class="px-4 py-3 no-print"><span class="sr-only">จัดการ</span></th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                    @foreach($session->transactions as $transaction)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                        <td class="px-4 py-3 text-sm font-medium text-gray-900 dark:text-white">{{ $transaction->receipt_number }}</td>
                                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-400">{{ $transaction->created_at->format('H:i:s') }}</td>
                                        <td class="px-4 py-3 text-sm">
                                            <span class="px-2 py-1 rounded-full text-xs font-medium
                                                {{ $transaction->payment_method === 'cash' ? 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300' : '' }}
                                                {{ $transaction->payment_method === 'card' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300' : '' }}
                                                {{ !in_array($transaction->payment_method, ['cash', 'card']) ? 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300' : '' }}">
                                                {{ \App\Models\PosTransaction::paymentLabel($transaction->payment_method) }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-400">{{ $transaction->sellerName() }}</td>
                                        <td class="px-4 py-3 text-sm font-bold text-right whitespace-nowrap {{ $transaction->canBeRefunded() ? 'text-gray-900 dark:text-white' : 'line-through text-gray-400 dark:text-gray-500' }}">฿{{ number_format($transaction->total_amount, 2) }}</td>
                                        <td class="px-4 py-3 text-right text-sm whitespace-nowrap no-print">
                                            <a href="{{ route('pos.receipt', $transaction) }}" target="_blank" rel="noopener" class="inline-flex items-center min-h-[44px] px-2 text-blue-600 dark:text-blue-400 hover:underline">ใบเสร็จ</a>
                                            @if(! $transaction->canBeRefunded())
                                                <span class="px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300">คืนเงินแล้ว</span>
                                            @elseif($canRefund)
                                                <button type="button" class="min-h-[44px] px-2 text-red-600 dark:text-red-400 font-medium hover:underline"
                                                        @click="refund = @js(['url' => route('pos.transactions.refund', $transaction), 'receipt' => $transaction->receipt_number, 'total' => number_format((float) $transaction->total_amount, 2), 'cash' => $transaction->payment_method === 'cash', 'method' => \App\Models\PosTransaction::paymentLabel($transaction->payment_method)])">คืนเงิน</button>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>

                            @if($canRefund)
                            <template x-if="refund">
                                <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 no-print" role="dialog" aria-modal="true" aria-labelledby="pos-refund-title" @click.self="if (!busy) refund = null">
                                    <form method="POST" :action="refund.url" @submit="busy ? $event.preventDefault() : busy = true" class="w-full max-w-md rounded-2xl p-6 bg-white dark:bg-gray-800 shadow-2xl">
                                        @csrf
                                        @if($session->isOpen())<input type="hidden" name="session_id" value="{{ $session->id }}">@endif
                                        <h2 id="pos-refund-title" class="text-lg font-bold text-gray-900 dark:text-white">คืนเงินทั้งบิล</h2>
                                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400"><span x-text="refund.receipt"></span> ยอด ฿<span x-text="refund.total"></span></p>
                                        <p class="mt-3 text-sm text-gray-700 dark:text-gray-300" x-text="refund.cash ? 'หยิบเงินสดคืนลูกค้าจากลิ้นชัก ระบบหักยอดในลิ้นชักและคืนสต็อกให้' : 'คืนเงินลูกค้าทาง' + refund.method + 'เอง ระบบยกเลิกบิลและคืนสต็อกให้'"></p>
                                        <label for="pos-refund-reason" class="block mt-4 text-sm font-medium text-gray-700 dark:text-gray-300">เหตุผล</label>
                                        <input id="pos-refund-reason" name="reason" type="text" required minlength="3" maxlength="255" placeholder="เช่น คีย์ราคาผิด ลูกค้าคืนของ"
                                               class="mt-1 w-full min-h-[44px] px-4 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                        @if($refundConfirm['pin'] ?? false)
                                        <label for="pos-refund-pin" class="block mt-4 text-sm font-medium text-gray-700 dark:text-gray-300">PIN กระเป๋าเงินของเจ้าของร้าน</label>
                                        <input id="pos-refund-pin" name="pin" type="password" inputmode="numeric" autocomplete="off" required maxlength="20" aria-describedby="pos-refund-pin-note"
                                               class="mt-1 w-full min-h-[44px] px-4 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                        <p id="pos-refund-pin-note" class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $refundConfirm['note'] }}</p>
                                        @endif
                                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">คืนแล้วยกเลิกไม่ได้</p>
                                        <div class="mt-5 grid grid-cols-2 gap-2">
                                            <button type="button" @click="refund = null" :disabled="busy" class="min-h-[44px] rounded-xl font-medium bg-gray-200 dark:bg-gray-600 text-gray-900 dark:text-white">ไม่คืน</button>
                                            <button type="submit" :disabled="busy" class="min-h-[44px] rounded-xl font-bold bg-red-600 hover:bg-red-700 text-white disabled:opacity-50">ยืนยันคืนเงิน</button>
                                        </div>
                                    </form>
                                </div>
                            </template>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Notes -->
                    @if($session->opening_notes || $session->closing_notes)
                    <div class="mb-8">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">
                            <i class="fas fa-sticky-note text-green-600"></i>
                            หมายเหตุ
                        </h3>
                        <div class="space-y-3">
                            @if($session->opening_notes)
                            <div class="p-4 bg-blue-50 dark:bg-blue-900/20 rounded-lg">
                                <p class="text-sm font-medium text-blue-900 dark:text-blue-300 mb-1">หมายเหตุเปิดกะ:</p>
                                <p class="text-sm text-blue-800 dark:text-blue-200">{{ $session->opening_notes }}</p>
                            </div>
                            @endif

                            @if($session->closing_notes)
                            <div class="p-4 bg-red-50 dark:bg-red-900/20 rounded-lg">
                                <p class="text-sm font-medium text-red-900 dark:text-red-300 mb-1">หมายเหตุปิดกะ:</p>
                                <p class="text-sm text-red-800 dark:text-red-200">{{ $session->closing_notes }}</p>
                            </div>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Footer -->
                    <div class="mt-8 pt-6 border-t border-gray-200 dark:border-gray-700 text-center text-sm text-gray-500 dark:text-gray-400">
                        <p>พิมพ์เมื่อ: {{ now()->locale('th')->isoFormat('DD MMMM YYYY HH:mm') }} น.</p>
                        <p class="mt-1">ระบบ POS - {{ config('app.name') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @include('pos.cashier.partials.order-alert')

    <script>
        function toggleDarkMode() {
            const isDark = document.documentElement.classList.contains('dark');
            if (isDark) {
                document.documentElement.classList.remove('dark');
                localStorage.setItem('darkMode', 'light');
            } else {
                document.documentElement.classList.add('dark');
                localStorage.setItem('darkMode', 'dark');
            }
        }
    </script>
</body>
</html>
