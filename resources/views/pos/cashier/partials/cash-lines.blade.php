{{--
    เงินสดในลิ้นชักของกะ: เริ่มต้น + ขาย − คืน + ใส่เข้า − หยิบออก = ที่ควรมี
    ต้องมี: $session (PosSession), $report (PosShiftService::report)
--}}
@php
    $cashLines = [
        ['เงินสดเริ่มต้น', (float) $session->opening_cash, 'text-gray-700 dark:text-gray-300', true],
        ['+ ขายเงินสด', (float) $session->total_cash_sales, 'text-green-700 dark:text-green-300', true],
        ['− คืนเงินสด', (float) $session->total_refund_amount, 'text-red-700 dark:text-red-300', $session->total_refund_amount > 0],
        ['+ ใส่เงินเข้า', $report['cash_in'], 'text-green-700 dark:text-green-300', $report['cash_in'] > 0],
        ['− หยิบเงินออก', $report['cash_out'], 'text-red-700 dark:text-red-300', $report['cash_out'] > 0],
    ];
@endphp
<div class="space-y-1">
    @foreach($cashLines as [$label, $amount, $tone, $show])
        @if($show)
            <div class="flex items-center justify-between gap-3 py-2 border-b border-gray-200 dark:border-gray-600 {{ $tone }}">
                <span>{{ $label }}</span>
                <span class="font-bold">฿{{ number_format($amount, 2) }}</span>
            </div>
        @endif
    @endforeach
    <div class="flex items-center justify-between gap-3 py-3 border-b-2 border-blue-300 dark:border-blue-700 text-blue-700 dark:text-blue-300">
        <span class="font-medium">เงินสดที่ควรมี</span>
        <span class="font-bold text-xl">฿{{ number_format($report['expected_cash'], 2) }}</span>
    </div>
</div>
