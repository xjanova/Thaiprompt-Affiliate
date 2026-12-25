@extends('layouts.app')

@section('title', 'ประวัติการจ่ายเงิน')

@section('content')
<x-chatbot.page title="💸 ประวัติการจ่ายเงิน" :back="route('owner-dashboard.index')">
    <div class="space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-6">
            <x-chatbot.stat label="จ่ายแล้ว (ก่อนหักภาษี)" :value="'฿'.number_format($balance['paid'], 2)" icon="fas fa-check" tone="from-green-500 to-emerald-500" />
            <x-chatbot.stat label="กำลังดำเนินการ" :value="'฿'.number_format($balance['processing'], 2)" icon="fas fa-hourglass-half" tone="from-blue-500 to-purple-600" />
            <x-chatbot.stat label="ถอนได้" :value="'฿'.number_format($balance['available'], 2)" icon="fas fa-pause" tone="from-amber-500 to-orange-500" />
        </div>

        @if(! $kycVerified)
            <x-chatbot.notice tone="warning">
                {{ \App\Services\RentalService::KYC_REQUIRED_MESSAGE }}
                <a href="{{ route('user.kyc.index') }}" class="font-medium underline">ไปหน้ายืนยันตัวตน</a>
            </x-chatbot.notice>
        @elseif($balance['available'] >= \App\Services\RentalService::MIN_PAYOUT)
            <section class="flex flex-wrap items-center justify-between gap-4 p-6 rounded-2xl border bg-green-50 dark:bg-green-900/30 border-green-200 dark:border-green-800 text-green-800 dark:text-green-200">
                <div>
                    <p class="font-bold">🎉 คุณสามารถขอถอนเงินได้!</p>
                    <p class="text-sm">ยอดที่ถอนได้: ฿{{ number_format($balance['available'], 2) }}</p>
                </div>
                <x-chatbot.button :href="route('owner-dashboard.earnings')" tone="success" icon="fas fa-money-bill-wave">ขอถอนเงิน</x-chatbot.button>
            </section>
        @endif

        <x-chatbot.card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <x-chatbot.field label="สถานะ" name="status" hide-label :value="request('status')" :options="['' => 'ทุกสถานะ'] + \App\Models\OwnerPayout::STATUSES" />
                <x-chatbot.button type="submit" icon="fas fa-filter">กรอง</x-chatbot.button>
            </form>
        </x-chatbot.card>

        <x-chatbot.card title="รายการจ่ายเงิน">
            <x-slot:actions><x-chatbot.badge>{{ $payouts->total() }} รายการ</x-chatbot.badge></x-slot:actions>
            <x-chatbot.table :rows="$payouts" empty="ยังไม่มีคำขอถอนเงิน" :columns="['เลขที่คำขอ' => false, 'วันที่ขอ' => false, 'วิธีการจ่าย' => false, 'บัญชีปลายทาง' => false, 'ยอดที่ขอ' => true, 'ภาษี' => true, 'ยอดโอน' => true, 'สถานะ' => false]">
                @foreach($payouts as $payout)
                    <tr>
                        <td>#{{ $payout->id }}</td>
                        <td class="whitespace-nowrap">{{ $payout->created_at->format('d/m/Y H:i') }}</td>
                        <td>
                            @if($payout->payout_method === 'bank_transfer')
                                <x-chatbot.badge tone="primary"><i class="fas fa-university mr-1" aria-hidden="true"></i>โอนเข้าบัญชีธนาคาร</x-chatbot.badge>
                            @else
                                <x-chatbot.badge tone="info"><i class="fas fa-mobile-alt mr-1" aria-hidden="true"></i>พร้อมเพย์</x-chatbot.badge>
                            @endif
                        </td>
                        <td>
                            {{ $payout->account_label }}
                            <div class="text-gray-600 dark:text-gray-400">{{ $payout->account_name }}</div>
                        </td>
                        <td class="text-right whitespace-nowrap">฿{{ number_format($payout->amount, 2) }}</td>
                        @if($payout->status === 'cancelled')
                            {{-- ยกเลิกแล้วไม่มีการโอนและไม่ได้หักภาษี --}}
                            <td class="text-right">-</td>
                            <td class="text-right">-</td>
                        @else
                            <td class="text-right whitespace-nowrap text-red-600 dark:text-red-400">{{ $payout->tax > 0 ? '-' : '' }}฿{{ number_format($payout->tax, 2) }}</td>
                            <td class="text-right whitespace-nowrap font-bold text-green-700 dark:text-green-400">฿{{ number_format($payout->net_amount, 2) }}</td>
                        @endif
                        <td>
                            <x-chatbot.badge :tone="$payout->status_color">{{ \App\Models\OwnerPayout::STATUSES[$payout->status] ?? $payout->status }}</x-chatbot.badge>
                            @if($payout->reviewed_at)<div class="text-gray-600 dark:text-gray-400 whitespace-nowrap">{{ $payout->reviewed_at->format('d/m/Y H:i') }}</div>@endif
                            @if($payout->cancel_reason)<div class="text-gray-600 dark:text-gray-400">เหตุผล: {{ $payout->cancel_reason }}</div>@endif
                        </td>
                    </tr>
                @endforeach
            </x-chatbot.table>
        </x-chatbot.card>

        <x-chatbot.card title="ข้อมูลเกี่ยวกับการจ่ายเงิน" icon="fas fa-info-circle">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-gray-700 dark:text-gray-300">
                <div>
                    <h3 class="mb-2 font-bold text-gray-900 dark:text-white">เงื่อนไขการถอนเงิน:</h3>
                    <ul class="list-disc pl-5 space-y-1">
                        <li>ยอดขั้นต่ำสำหรับการถอนเงิน: <strong>฿100</strong></li>
                        <li>ระยะเวลาดำเนินการ: <strong>3-5 วันทำการ</strong></li>
                        <li>สามารถขอถอนเงินได้ทุกวัน</li>
                        <li>ต้องยืนยันตัวตน (KYC) ผ่านแล้ว</li>
                        @if($taxNote)<li>{{ $taxNote }}</li>@endif
                        <li>คำขอที่ถูกยกเลิก ยอดกลับมาถอนได้ทันที</li>
                    </ul>
                </div>
                <div>
                    <h3 class="mb-2 font-bold text-gray-900 dark:text-white">วิธีการจ่ายเงิน:</h3>
                    <ul class="list-disc pl-5 space-y-1">
                        <li><strong>Bank Transfer:</strong> โอนเข้าบัญชีธนาคารโดยตรง</li>
                        <li><strong>PromptPay:</strong> โอนผ่านระบบพร้อมเพย์</li>
                    </ul>
                </div>
            </div>
        </x-chatbot.card>
    </div>
</x-chatbot.page>
@endsection
