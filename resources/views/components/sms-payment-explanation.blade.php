{{--
    คอมโพเนนต์อธิบายให้ลูกค้าเข้าใจว่าทำไมยอดโอนมีจุดทศนิยม
    ใช้ในหน้าชำระเงิน, หน้ายืนยันออเดอร์, และที่อื่นที่เกี่ยวข้อง

    การใช้งาน:
    @include('components.sms-payment-explanation')
    @include('components.sms-payment-explanation', ['compact' => true])
    @include('components.sms-payment-explanation', ['compact' => true, 'amount' => 500.37, 'originalAmount' => 500])
--}}

@php
    $explanation = config('smschecker.customer_explanation', []);
    $isCompact = $compact ?? false;
    $displayAmount = $amount ?? null;
    $displayOriginal = $originalAmount ?? null;
    $hasDecimalDiff = $displayAmount && $displayOriginal && $displayAmount != $displayOriginal;
@endphp

@if($isCompact)
    {{-- แบบกะทัดรัด สำหรับแสดงในฟอร์มชำระเงิน --}}
    <div class="tr-alert is-info text-sm">
        <i class="fas fa-lightbulb" aria-hidden="true"></i>
        <div>
            <p class="m-0 mb-1 font-semibold">{{ $explanation['title'] ?? 'ทำไมยอดโอนมีจุดทศนิยม?' }}</p>
            @if($hasDecimalDiff)
            <p class="m-0 mb-2">
                ยอดสินค้า <span class="font-semibold tr-num">฿{{ number_format($displayOriginal, 2) }}</span>
                → ยอดที่ต้องโอน <span class="font-bold text-base tr-num">฿{{ number_format($displayAmount, 2) }}</span>
            </p>
            @endif
            <p class="m-0">{{ $explanation['note'] ?? 'กรุณาโอนตามยอดที่แสดงทุกประการ (รวมจุดทศนิยม) เพื่อให้ระบบยืนยันอัตโนมัติ ไม่ต้องรอแอดมิน' }}</p>
        </div>
    </div>
@else
    {{-- แบบเต็ม สำหรับแสดงในหน้าชำระเงินหลัก --}}
    <div class="space-y-3">
        <h3 class="m-0 text-base font-semibold">{{ $explanation['title'] ?? 'ทำไมยอดโอนมีจุดทศนิยม?' }}</h3>
        <p class="m-0">{{ $explanation['message'] ?? 'ยอดเงินที่ท่านต้องโอนจะมีทศนิยม เพื่อให้ระบบตรวจสอบการชำระเงินได้อัตโนมัติและรวดเร็ว โดยไม่ต้องรอแอดมินยืนยัน' }}</p>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            {{-- ตัวอย่าง: ระบบอัตโนมัติ --}}
            <div class="tr-alert is-success">
                <i class="fas fa-bolt" aria-hidden="true"></i>
                <div>
                    <strong class="block">โอนยอดตรง (มีทศนิยม)</strong>
                    ระบบยืนยันอัตโนมัติ ไม่ต้องรอแอดมิน
                </div>
            </div>

            {{-- ตัวอย่าง: รอแอดมิน --}}
            <div class="tr-alert is-warning">
                <i class="fas fa-hourglass-half" aria-hidden="true"></i>
                <div>
                    <strong class="block">โอนยอดกลม (ไม่มีทศนิยม)</strong>
                    ต้องรอแอดมินตรวจสอบด้วยตนเอง
                </div>
            </div>
        </div>

        <div class="tr-alert is-warning">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
            <div>{{ $explanation['note'] ?? 'กรุณาโอนตามยอดที่แสดงทุกประการ (รวมจุดทศนิยม) หากโอนยอดไม่ตรง จะต้องรอแอดมินตรวจสอบด้วยตนเอง' }}</div>
        </div>
    </div>
@endif
