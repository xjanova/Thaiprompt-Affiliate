@extends('layouts.app')

@section('title', 'รายงานรายได้')

@section('content')
<x-chatbot.page title="📊 รายงานรายได้" :back="route('owner-dashboard.index')" x-data="{}">
    <x-chatbot.flash />

    <div class="space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
            <x-chatbot.stat label="รายได้รวม (Gross)" :value="'฿'.number_format($summary['total_gross'], 2)" icon="fas fa-money-bill" tone="from-blue-500 to-purple-600" />
            <x-chatbot.stat label="ค่าคอมมิชชั่น" :value="'฿'.number_format($summary['total_commission'], 2)" icon="fas fa-percent" tone="from-red-500 to-orange-500" />
            <x-chatbot.stat label="รายได้สุทธิ (Net)" :value="'฿'.number_format($summary['total_net'], 2)" icon="fas fa-coins" tone="from-green-500 to-emerald-500" />
            <x-chatbot.stat label="รอจ่าย" :value="'฿'.number_format($summary['pending_payout'], 2)" icon="fas fa-hourglass-half" tone="from-amber-500 to-orange-500" />
        </div>

        <x-chatbot.card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <x-chatbot.field label="เดือน" name="month" :value="request('month')" :options="['' => 'เดือนปัจจุบัน'] + $availableMonths->mapWithKeys(fn ($month) => [$month => \Carbon\Carbon::parse($month.'-01')->format('F Y')])->all()" />
                <x-chatbot.field label="บอท" name="bot_id" :value="request('bot_id')" :options="['' => 'ทุกบอท'] + $bots->pluck('display_name', 'id')->all()" />
                <x-chatbot.field label="สถานะ" name="payout_status" :value="request('payout_status')" :options="['' => 'ทุกสถานะ', 'pending' => 'รอจ่าย', 'processing' => 'กำลังดำเนินการ', 'paid' => 'จ่ายแล้ว']" />
                <x-chatbot.button type="submit" icon="fas fa-filter">กรอง</x-chatbot.button>
            </form>
        </x-chatbot.card>

        @if($summary['pending_payout'] >= 100)
            <section class="flex flex-wrap items-center justify-between gap-4 p-6 rounded-2xl border bg-blue-50 dark:bg-blue-900/30 border-blue-200 dark:border-blue-800 text-blue-800 dark:text-blue-200">
                <div>
                    <p class="font-bold">คุณมีรายได้รอจ่าย ฿{{ number_format($summary['pending_payout'], 2) }}</p>
                    <p class="text-sm">ยอดขั้นต่ำสำหรับขอถอน: ฿100</p>
                </div>
                <x-chatbot.button tone="success" icon="fas fa-money-bill-wave" @click="$refs.payout.showModal()">ขอถอนเงิน</x-chatbot.button>
            </section>
        @endif

        <x-chatbot.card title="รายการรายได้">
            <x-slot:actions><x-chatbot.badge>{{ $earnings->total() }} รายการ</x-chatbot.badge></x-slot:actions>
            <x-chatbot.table :rows="$earnings" empty="ไม่มีรายการรายได้" :columns="['วันที่' => false, 'บอท' => false, 'รายละเอียด' => false, 'Gross' => true, 'Commission' => true, 'Net' => true, 'สถานะ' => false]">
                @foreach($earnings as $earning)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($earning->earning_date)->format('d/m/Y') }}</td>
                        <td>
                            <strong>{{ $earning->botProfile->display_name }}</strong>
                            @if($earning->rental)
                                <div class="text-gray-600 dark:text-gray-400">{{ $earning->rental->rental_type === 'monthly' ? 'รายเดือน' : 'ต่อข้อความ' }}</div>
                            @endif
                        </td>
                        <td>
                            {{ $earning->description }}
                            @if($earning->transaction)
                                <div class="text-gray-600 dark:text-gray-400">Ref: #{{ $earning->transaction->id }}</div>
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">฿{{ number_format($earning->gross_amount, 2) }}</td>
                        <td class="text-right whitespace-nowrap text-red-600 dark:text-red-400">
                            -฿{{ number_format($earning->commission, 2) }}
                            <div class="text-gray-600 dark:text-gray-400">({{ number_format($earning->commission_rate, 2) }}%)</div>
                        </td>
                        <td class="text-right whitespace-nowrap font-bold text-green-700 dark:text-green-400">฿{{ number_format($earning->net_amount, 2) }}</td>
                        <td>
                            <x-chatbot.badge :tone="$earning->payout_status_color">{{ $earning->payout_status_label }}</x-chatbot.badge>
                            @if($earning->payout_date)
                                <div class="mt-1 text-gray-600 dark:text-gray-400">{{ $earning->payout_date->format('d/m/Y') }}</div>
                            @endif
                        </td>
                    </tr>
                @endforeach

                <x-slot:foot>
                    <tr>
                        <th scope="row" colspan="3" class="text-right">รวม:</th>
                        <td class="text-right whitespace-nowrap">฿{{ number_format($earnings->sum('gross_amount'), 2) }}</td>
                        <td class="text-right whitespace-nowrap text-red-600 dark:text-red-400">-฿{{ number_format($earnings->sum('commission'), 2) }}</td>
                        <td class="text-right whitespace-nowrap text-green-700 dark:text-green-400">฿{{ number_format($earnings->sum('net_amount'), 2) }}</td>
                        <td></td>
                    </tr>
                </x-slot:foot>
            </x-chatbot.table>
        </x-chatbot.card>
    </div>

    @if($summary['pending_payout'] >= 100)
        <x-chatbot.dialog x-ref="payout" title="ขอถอนเงิน" :action="route('owner-dashboard.request-payout')" submit="ส่งคำขอ" tone="success">
            <x-chatbot.notice><strong>ยอดรอจ่ายปัจจุบัน:</strong> ฿{{ number_format($summary['pending_payout'], 2) }}</x-chatbot.notice>
            <x-chatbot.field label="จำนวนเงินที่ต้องการถอน" name="amount" type="number" min="100" :max="$summary['pending_payout']" step="0.01" required :value="old('amount')" help="ยอดขั้นต่ำ: ฿100" />
            <x-chatbot.field label="วิธีการจ่าย" name="payout_method" required :value="old('payout_method')" :options="['' => 'เลือกวิธีการ', 'bank_transfer' => 'โอนเข้าบัญชีธนาคาร', 'promptpay' => 'พร้อมเพย์']" />
            <x-chatbot.field label="เลขที่บัญชี/พร้อมเพย์" name="account_number" required :value="old('account_number')" />
            <x-chatbot.field label="ชื่อบัญชี" name="account_name" required :value="old('account_name')" />
        </x-chatbot.dialog>
    @endif
</x-chatbot.page>
@endsection
