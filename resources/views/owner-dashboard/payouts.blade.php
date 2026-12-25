@extends('layouts.app')

@section('title', 'ประวัติการจ่ายเงิน')

@section('content')
<x-chatbot.page title="💸 ประวัติการจ่ายเงิน" :back="route('owner-dashboard.index')">
    <div class="space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-6">
            <x-chatbot.stat label="จ่ายแล้ว" :value="'฿'.number_format($summary['total_paid'], 2)" icon="fas fa-check" tone="from-green-500 to-emerald-500" />
            <x-chatbot.stat label="กำลังดำเนินการ" :value="'฿'.number_format($summary['processing'], 2)" icon="fas fa-hourglass-half" tone="from-blue-500 to-purple-600" />
            <x-chatbot.stat label="รอจ่าย" :value="'฿'.number_format($summary['pending'], 2)" icon="fas fa-pause" tone="from-amber-500 to-orange-500" />
        </div>

        @if($summary['pending'] >= 100)
            <section class="flex flex-wrap items-center justify-between gap-4 p-6 rounded-2xl border bg-green-50 dark:bg-green-900/30 border-green-200 dark:border-green-800 text-green-800 dark:text-green-200">
                <div>
                    <p class="font-bold">🎉 คุณสามารถขอถอนเงินได้!</p>
                    <p class="text-sm">ยอดรอจ่ายปัจจุบัน: ฿{{ number_format($summary['pending'], 2) }}</p>
                </div>
                <x-chatbot.button :href="route('owner-dashboard.earnings')" tone="success" icon="fas fa-money-bill-wave">ขอถอนเงิน</x-chatbot.button>
            </section>
        @endif

        <x-chatbot.card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <x-chatbot.field label="สถานะ" name="status" hide-label :value="request('status')" :options="['' => 'ทุกสถานะ', 'processing' => 'กำลังดำเนินการ', 'paid' => 'จ่ายแล้ว']" />
                <x-chatbot.button type="submit" icon="fas fa-filter">กรอง</x-chatbot.button>
            </form>
        </x-chatbot.card>

        <x-chatbot.card title="รายการจ่ายเงิน">
            <x-slot:actions><x-chatbot.badge>{{ $payouts->total() }} รายการ</x-chatbot.badge></x-slot:actions>
            <x-chatbot.table :rows="$payouts" empty="ยังไม่มีประวัติการจ่ายเงิน" :columns="['วันที่' => false, 'บอท' => false, 'รายละเอียด' => false, 'วิธีการจ่าย' => false, 'Reference' => false, 'จำนวน' => true, 'สถานะ' => false]">
                @foreach($payouts as $payout)
                    <tr>
                        <td>
                            {{ ($payout->payout_date ?? $payout->created_at)->format('d/m/Y') }}
                            <div class="text-gray-600 dark:text-gray-400">{{ ($payout->payout_date ?? $payout->created_at)->format('H:i') }}</div>
                        </td>
                        <td class="font-bold">{{ $payout->botProfile->display_name }}</td>
                        <td>
                            {{ $payout->description }}
                            <div class="whitespace-nowrap text-gray-600 dark:text-gray-400">Earning Date: {{ \Carbon\Carbon::parse($payout->earning_date)->format('d/m/Y') }}</div>
                        </td>
                        <td>
                            @if($payout->payout_method === 'bank_transfer')
                                <x-chatbot.badge tone="primary"><i class="fas fa-university mr-1" aria-hidden="true"></i>Bank Transfer</x-chatbot.badge>
                            @elseif($payout->payout_method === 'promptpay')
                                <x-chatbot.badge tone="info"><i class="fas fa-mobile-alt mr-1" aria-hidden="true"></i>PromptPay</x-chatbot.badge>
                            @elseif($payout->payout_method)
                                <x-chatbot.badge>{{ $payout->payout_method }}</x-chatbot.badge>
                            @else
                                -
                            @endif
                        </td>
                        <td>
                            @if($payout->payout_reference)
                                <code class="text-xs whitespace-nowrap">{{ $payout->payout_reference }}</code>
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <strong class="text-green-700 dark:text-green-400">฿{{ number_format($payout->net_amount, 2) }}</strong>
                            <div class="text-gray-600 dark:text-gray-400">จาก ฿{{ number_format($payout->gross_amount, 2) }}</div>
                        </td>
                        <td><x-chatbot.badge :tone="$payout->payout_status_color">{{ $payout->payout_status_label }}</x-chatbot.badge></td>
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
