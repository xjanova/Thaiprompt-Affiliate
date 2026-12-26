<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>ปิดกะ - ขายหน้าร้าน</title>

    <!-- Tailwind CSS -->
    @vite('resources/css/app.css')

    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    {{-- Dark Mode System --}}
    <x-dark-mode-init />
    <x-dark-mode-styles />
</head>
<body class="bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100">
    <div class="min-h-screen flex items-center justify-center p-4" x-data="closeSession()">
        <div class="w-full max-w-2xl">
            <!-- Card -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl overflow-hidden">
                <!-- Header -->
                <div class="bg-gradient-to-r from-red-600 to-red-700 p-6 text-white">
                    <div class="text-center">
                        <div class="w-20 h-20 bg-white/20 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fas fa-sign-out-alt text-4xl"></i>
                        </div>
                        <h1 class="text-2xl font-bold mb-2">ปิดกะการขาย</h1>
                        <p class="text-red-100">{{ $session->posDevice->device_name ?? 'เครื่อง POS' }}</p>
                    </div>
                </div>

                <!-- Form -->
                <form method="POST" action="{{ route('pos.session.close.post', $session) }}" class="p-6" @submit="submitting ? $event.preventDefault() : submitting = true">
                    @csrf
                    @if($from)<input type="hidden" name="from" value="{{ $from }}">@endif
                    @include('pos.cashier.partials.flash')

                    <!-- Session Info -->
                    <div class="mb-6 grid grid-cols-2 gap-4">
                        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-1">รหัสกะ</p>
                            <p class="font-bold text-gray-900 dark:text-white">{{ $session->session_code }}</p>
                        </div>
                        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-1">แคชเชียร์</p>
                            <p class="font-bold text-gray-900 dark:text-white">{{ $session->user->name ?? auth()->user()->name }}</p>
                        </div>
                        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-1">เปิดกะเมื่อ</p>
                            <p class="font-bold text-gray-900 dark:text-white">{{ $session->opened_at->locale('th')->isoFormat('DD MMM YYYY HH:mm') }}</p>
                        </div>
                        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-1">ระยะเวลา</p>
                            <p class="font-bold text-gray-900 dark:text-white">{{ $session->opened_at->diffForHumans(null, true) }}</p>
                        </div>
                    </div>

                    <!-- Sales Summary -->
                    <div class="mb-6">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-1">
                            <i class="fas fa-chart-line text-green-600"></i>
                            สรุปยอดขาย
                        </h3>
                        <p class="mb-3 text-sm text-gray-600 dark:text-gray-400">
                            {{ number_format($session->total_transactions) }} บิล รวม ฿{{ number_format((float) $session->total_sales, 2) }}
                            @if($report['refund_total'] > 0) · คืนเงิน ฿{{ number_format($report['refund_total'], 2) }} @endif
                        </p>
                        @include('pos.cashier.partials.payment-split')
                    </div>

                    <!-- Cash Reconciliation -->
                    <div class="mb-6">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-2">
                            <i class="fas fa-money-check-alt text-green-600"></i>
                            เงินสดในลิ้นชัก
                        </h3>
                        @include('pos.cashier.partials.cash-lines')
                    </div>

                    <!-- Closing Cash Input -->
                    <div class="mb-6">
                        <label for="closing_cash" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                            <i class="fas fa-money-bill-wave text-green-600"></i>
                            จำนวนเงินสดที่นับได้จริง
                        </label>
                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 font-bold">฿</span>
                            <input type="number"
                                   name="closing_cash"
                                   id="closing_cash"
                                   step="0.01"
                                   min="0"
                                   required
                                   autofocus
                                   x-model.number="closingCash"
                                   @input="calculateDifference()"
                                   class="w-full pl-10 pr-4 py-4 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 focus:ring-2 focus:ring-red-500 focus:border-transparent text-2xl font-bold"
                                   placeholder="0.00">
                        </div>
                        @error('closing_cash')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror

                        <!-- Difference Display -->
                        <div x-show="closingCash !== null && closingCash !== ''" class="mt-4">
                            <div class="p-4 rounded-lg"
                                 :class="difference === 0 ? 'bg-green-50 dark:bg-green-900/20 border border-green-300 dark:border-green-700' :
                                         difference > 0 ? 'bg-blue-50 dark:bg-blue-900/20 border border-blue-300 dark:border-blue-700' :
                                         'bg-red-50 dark:bg-red-900/20 border border-red-300 dark:border-red-700'">
                                <div class="flex items-center justify-between">
                                    <span class="font-medium"
                                          :class="difference === 0 ? 'text-green-700 dark:text-green-300' :
                                                  difference > 0 ? 'text-blue-700 dark:text-blue-300' :
                                                  'text-red-700 dark:text-red-300'">
                                        <i class="fas" :class="difference === 0 ? 'fa-check-circle' :
                                                                difference > 0 ? 'fa-arrow-up' :
                                                                'fa-arrow-down'"></i>
                                        <span x-text="difference === 0 ? 'ถูกต้อง' : difference > 0 ? 'เงินเกิน' : 'เงินขาด'"></span>
                                    </span>
                                    <span class="text-2xl font-bold"
                                          :class="difference === 0 ? 'text-green-700 dark:text-green-300' :
                                                  difference > 0 ? 'text-blue-700 dark:text-blue-300' :
                                                  'text-red-700 dark:text-red-300'"
                                          x-text="'฿' + Math.abs(difference).toFixed(2)"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Closing Notes -->
                    <div class="mb-6">
                        <label for="closing_notes" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                            <i class="fas fa-sticky-note text-green-600"></i>
                            หมายเหตุ (ถ้ามี)
                        </label>
                        <textarea name="closing_notes"
                                  id="closing_notes"
                                  rows="3"
                                  maxlength="500"
                                  class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 focus:ring-2 focus:ring-red-500 focus:border-transparent resize-none"
                                  placeholder="บันทึกข้อมูลเพิ่มเติม เช่น สาเหตุของเงินเกิน/ขาด"></textarea>
                        @error('closing_notes')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Warning -->
                    <div class="mb-6 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 rounded-lg">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-exclamation-triangle text-red-600 dark:text-red-500 mt-1"></i>
                            <div class="text-sm text-red-800 dark:text-red-300">
                                <p class="font-medium mb-1">คำเตือน:</p>
                                <ul class="list-disc list-inside space-y-1 text-xs">
                                    <li>กรุณานับเงินสดให้ถูกต้องก่อนปิดกะ</li>
                                    <li>ปิดแล้วแก้ยอดที่นับไม่ได้ และขายต่อในกะนี้ไม่ได้</li>
                                    <li>หากมีเงินเกิน/ขาด กรุณาระบุเหตุผลในหมายเหตุ</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex gap-3">
                        <a href="{{ $sellUrl }}"
                           class="flex-1 py-3 bg-gray-300 hover:bg-gray-400 dark:bg-gray-600 dark:hover:bg-gray-500 text-gray-800 dark:text-white rounded-lg font-bold text-lg transition text-center">
                            <i class="fas fa-arrow-left"></i>
                            ยกเลิก
                        </a>
                        <button type="submit" :disabled="submitting"
                                class="flex-1 py-3 disabled:opacity-60 bg-red-600 hover:bg-red-700 text-white rounded-lg font-bold text-lg transition shadow-lg hover:shadow-xl">
                            <i class="fas fa-lock"></i>
                            ปิดกะ
                        </button>
                    </div>
                </form>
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

        function closeSession() {
            return {
                closingCash: null,
                expectedCash: @js($expectedCash),
                difference: 0,
                submitting: false,

                calculateDifference() {
                    if (this.closingCash !== null && this.closingCash !== '') {
                        this.difference = Math.round((parseFloat(this.closingCash) - this.expectedCash) * 100) / 100;
                    } else {
                        this.difference = 0;
                    }
                }
            }
        }
    </script>
</body>
</html>
